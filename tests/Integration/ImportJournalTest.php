<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ImportJournal;
use GlpiPlugin\Grcmanager\Install\ImportJournalTables as Tables;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRegisterImport;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\RiskRegisterCsv;
use GlpiPlugin\Grcmanager\Services\Risk\RiskRegisterSync;

/**
 * Annulation d'un import du registre des risques : ne retire que ce que l'import a créé et que personne n'a touché
 * depuis. Données fictives, assertions sur des identifiants et des codes.
 */
final class ImportJournalTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession;

    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->suffix = (string) random_int(100000, 999999);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /**
     * Importe des risques et en rend les identifiants, par lettre.
     *
     * @param list<string> $letters
     * @return array{run: ImportJournal, ids: array<string, int>}
     */
    private function import(array $letters, string $title = 'Risque fictif'): array
    {
        $csv = "reference;title;probability;impact;annex_a\n";
        foreach ($letters as $letter) {
            $csv .= "J-{$this->suffix}-{$letter};{$title} {$letter};2;2;A.5.1\n";
        }
        $parsed = RiskRegisterCsv::parse($csv, RiskRegisterImport::lookups(true), 4);
        $this->assertSame([], $parsed['errors']);
        $result = RiskRegisterImport::apply(
            RiskRegisterSync::plan(RiskRegisterImport::existing(), $parsed['rows'])['steps']
        );
        $id = ImportJournal::record(Risk::class, $result['created_ids'], $result['update'], 'registre.csv');
        $run = ImportJournal::accessible($id, Risk::class);
        $this->assertNotNull($run);
        $ids = [];
        foreach ($letters as $letter) {
            $risk = new Risk();
            $this->assertTrue($risk->getFromDBByCrit(['external_ref' => "J-{$this->suffix}-{$letter}"]));
            $ids[$letter] = (int) $risk->getID();
        }

        return ['run' => $run, 'ids' => $ids];
    }

    private function exists(int $id): bool
    {
        return countElementsInTable(Risk::getTable(), ['id' => $id]) === 1;
    }

    public function testOnlyUntouchedRisksAreDeleted(): void
    {
        global $DB;

        ['run' => $run, 'ids' => $ids] = $this->import(['a', 'b', 'c', 'd', 'e', 'f']);
        $other = (int) (new Risk())->add([
            'title' => 'Risque saisi à la main', 'probability' => 'rare', 'impact' => 'low',
        ]);
        $this->assertCount(6, $run->review()['removable']);

        $this->assertTrue((new Risk())->update(['id' => $ids['b'], 'title' => 'Titre corrigé']));
        (new RiskTreatmentAction())->add([
            'plugin_grcmanager_risks_id' => $ids['c'], 'description' => 'Action fictive', 'name' => 'Action fictive',
        ]);
        $this->assertGreaterThan(0, countElementsInTable(RiskTreatmentAction::getTable(), [
            'plugin_grcmanager_risks_id' => $ids['c'],
        ]));
        $document = (int) (new \Document())->add(['name' => 'Note fictive', 'entities_id' => 0]);
        $this->assertGreaterThan(0, (int) (new \Document_Item())->add([
            'documents_id' => $document, 'itemtype' => Risk::class, 'items_id' => $ids['d'],
        ]));
        // Une mesure retirée du risque, puis un risque déjà supprimé.
        $DB->delete('glpi_plugin_grcmanager_controls_risks', ['plugin_grcmanager_risks_id' => $ids['e']]);
        $this->assertTrue((new Risk())->delete(['id' => $ids['f']], true));

        $review = $run->review();
        $this->assertSame([$ids['a']], array_keys($review['removable']));
        $this->assertSame([
            $ids['b'] => ImportJournal::REASON_MODIFIED,
            $ids['c'] => ImportJournal::REASON_LINKED,
            $ids['d'] => ImportJournal::REASON_LINKED,
            $ids['e'] => ImportJournal::REASON_LINKED,
        ], array_map(static fn (array $entry): string => $entry['reason'], $review['kept']));
        $this->assertSame(1, $review['gone']);

        $this->assertSame(['deleted' => 1, 'kept' => 4], $run->undo());
        $this->assertFalse($this->exists($ids['a']));
        foreach (['b', 'c', 'd', 'e'] as $letter) {
            $this->assertTrue($this->exists($ids[$letter]), $letter);
        }
        $this->assertTrue($this->exists($other), 'Jamais un risque d\'une autre origine.');
        $this->assertSame(0, countElementsInTable('glpi_plugin_grcmanager_controls_risks', [
            'plugin_grcmanager_risks_id' => $ids['a'],
        ]), 'Aucun lien orphelin.');
        $this->assertSame(['deleted' => 0, 'kept' => 4], $run->undo(), 'Rejouable sans effet.');
        $latest = array_column(ImportJournal::latest(Risk::class), null, 'id')[$run->getID()];
        $this->assertSame(1, $latest['deleted']);
        $this->assertNotSame('', $latest['date_undo']);
    }

    public function testRisksUpdatedByTheImportAreNeverDeleted(): void
    {
        ['ids' => $ids] = $this->import(['a']);
        ['run' => $run] = $this->import(['a', 'b'], 'Titre du second fichier');

        $this->assertSame(1, (int) $run->fields['updated_count']);
        $this->assertCount(1, $run->review()['removable']);
        $run->undo();
        $this->assertTrue($this->exists($ids['a']));
    }

    public function testTheRightsOfEachRiskApply(): void
    {
        ['run' => $run, 'ids' => $ids] = $this->import(['a', 'b']);
        $rights = $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME];

        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = $rights & ~PURGE;
        $this->assertSame(
            [ImportJournal::REASON_RIGHT, ImportJournal::REASON_RIGHT],
            array_values(array_column($run->review()['kept'], 'reason'))
        );
        $this->assertSame(0, $run->undo()['deleted']);

        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = 0;
        $review = $run->review();
        $this->assertSame([[], [], 2], [$review['removable'], $review['kept'], $review['hidden']]);
        $this->assertSame(['deleted' => 0, 'kept' => 2], $run->undo());
        $this->assertTrue($this->exists($ids['a']));

        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = $rights;
        $entity = $this->createTestEntity(0, 'PhpUnitDemo ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$entity => $entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $this->assertNull(ImportJournal::accessible((int) $run->getID(), Risk::class), 'Import d\'une autre entité.');
        $this->assertNotContains((int) $run->getID(), array_column(ImportJournal::latest(Risk::class), 'id'));
    }

    public function testNothingIsRecordedForNothingAndOldImportsAreForgotten(): void
    {
        global $DB;

        $this->assertSame(0, ImportJournal::record(Risk::class, [], 0, 'vide.csv'));
        ['run' => $old] = $this->import(['a']);
        $this->assertNull(ImportJournal::accessible((int) $old->getID(), \Computer::class), 'Autre type d\'import.');
        $DB->update(Tables::RUNS, ['date_creation' => '2020-01-01 00:00:00'], ['id' => $old->getID()]);
        $this->import(['b']);
        $this->assertNull(ImportJournal::accessible((int) $old->getID(), Risk::class));
        $this->assertSame(0, countElementsInTable(Tables::ITEMS, [Tables::FK => $old->getID()]));
    }

    public function testThePageSaysWhatIsDeletedAndKeptAndAsksFirst(): void
    {
        ['run' => $run, 'ids' => $ids] = $this->import(['a', 'b'], '<b>Risque</b>');
        (new Risk())->update(['id' => $ids['b'], 'description' => 'Complété']);
        $twig = TemplateRenderer::getInstance();
        $html = $twig->render('@grcmanager/_import_undo.html.twig', ['undo' => $run->undoData(), 'page_url' => '/x']);
        $this->assertStringContainsString('data-grc-confirm=', $html);
        $this->assertStringContainsString('name="undo_import"', $html);
        $this->assertStringContainsString('data-grc-undo="removable"', $html);
        $this->assertStringContainsString('data-grc-undo="kept"', $html);
        $this->assertStringNotContainsString('<b>Risque', $html);

        (new Risk())->update(['id' => $ids['a'], 'description' => 'Complété']);
        $html = $twig->render('@grcmanager/_import_undo.html.twig', ['undo' => $run->undoData(), 'page_url' => '/x']);
        $this->assertStringNotContainsString('undo_import', $html, 'Rien à supprimer : aucun bouton.');

        $journal = ['imports' => ImportJournal::latest(Risk::class), 'page_url' => '/x'];
        $link = '?undo=' . $run->getID();
        $html = $twig->render('@grcmanager/_import_journal.html.twig', $journal + ['can_undo' => true]);
        $this->assertStringContainsString($link, $html);
        $html = $twig->render('@grcmanager/_import_journal.html.twig', $journal + ['can_undo' => false]);
        $this->assertStringNotContainsString($link, $html);
        foreach ([ImportJournal::REASON_MODIFIED, ImportJournal::REASON_LINKED, ImportJournal::REASON_RIGHT] as $code) {
            $this->assertNotSame($code, ImportJournal::reasonLabel($code));
        }
    }
}
