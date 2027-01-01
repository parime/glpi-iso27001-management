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
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ImportJournal;
use GlpiPlugin\Grcmanager\ImportRecorder;
use GlpiPlugin\Grcmanager\ImportUndo\ImportedType;
use GlpiPlugin\Grcmanager\Install\ImportJournalTables as Tables;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRegisterImport;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\RiskRegisterCsv;
use GlpiPlugin\Grcmanager\Services\Risk\RiskRegisterSync;

/**
 * Annulation d'un import du registre des risques : ne retire que ce que l'import a créé et que personne n'a touché
 * depuis, et remet les valeurs qu'il a changées. Les autres imports : ImportUndoTypesTest. Données
 * fictives, assertions sur des identifiants et des codes.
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
    private function import(array $letters, string $title = 'Risque fictif', string $annexA = 'A.5.1'): array
    {
        $csv = "reference;title;probability;impact;annex_a\n";
        foreach ($letters as $letter) {
            $csv .= "J-{$this->suffix}-{$letter};{$title} {$letter};2;2;{$annexA}\n";
        }
        $parsed = RiskRegisterCsv::parse($csv, RiskRegisterImport::lookups(true), 4);
        $this->assertSame([], $parsed['errors']);
        $steps = RiskRegisterSync::plan(RiskRegisterImport::existing(), $parsed['rows'])['steps'];
        $updates = array_values(array_filter(array_column($steps, 'id')));
        $recorder = new ImportRecorder(Risk::class);
        $recorder->watch(Risk::class, $updates);
        $result = RiskRegisterImport::apply($steps);
        $recorder->collect(Risk::class, array_merge($updates, $result['created_ids']));
        $run = ImportJournal::accessible($recorder->save('registre.csv'));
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
        $this->assertSame([$ids['a']], array_column($review['removable'], 'id'));
        $this->assertSame([
            $ids['b'] => ImportJournal::REASON_MODIFIED,
            $ids['c'] => ImportJournal::REASON_LINKED,
            $ids['d'] => ImportJournal::REASON_LINKED,
            $ids['e'] => ImportJournal::REASON_LINKED,
        ], array_column($review['kept'], 'reason', 'id'));
        $this->assertSame(1, $review['gone']);

        $this->assertSame(['deleted' => 1, 'restored' => 0, 'kept' => 4], $run->undo());
        $this->assertFalse($this->exists($ids['a']));
        foreach (['b', 'c', 'd', 'e'] as $letter) {
            $this->assertTrue($this->exists($ids[$letter]), $letter);
        }
        $this->assertTrue($this->exists($other), 'Jamais un risque d\'une autre origine.');
        $this->assertSame(0, countElementsInTable('glpi_plugin_grcmanager_controls_risks', [
            'plugin_grcmanager_risks_id' => $ids['a'],
        ]), 'Aucun lien orphelin.');
        $this->assertSame(['deleted' => 0, 'restored' => 0, 'kept' => 4], $run->undo(), 'Rejouable sans effet.');
        $latest = array_column(ImportJournal::latest(Risk::class)['runs'], null, 'id')[$run->getID()];
        $this->assertSame(1, $latest['deleted']);
        $this->assertNotSame('', $latest['date_undo']);
    }

    public function testUpdatedRisksGetTheirOldValuesBackFieldByField(): void
    {
        ['run' => $first, 'ids' => $ids] = $this->import(['a', 'b']);
        ['run' => $run] = $this->import(['a', 'b', 'c'], 'Titre du second fichier', 'A.5.2');
        $this->assertSame(2, (int) $run->fields['updated_count']);
        $this->assertSame(
            [],
            $first->review()['removable'],
            'Le premier import ne peut plus supprimer ce que le second a modifié.'
        );

        // Titre corrigé depuis : gardé ; la mesure liée, elle, revient.
        $this->assertTrue((new Risk())->update(['id' => $ids['b'], 'title' => 'Titre corrigé']));
        $review = $run->review();
        $this->assertCount(1, $review['removable']);
        $restored = array_map('array_keys', array_column($review['restorable'], 'changes', 'id'));
        $this->assertEqualsCanonicalizing(['title', 'annex_a'], $restored[$ids['a']]);
        $this->assertSame(['annex_a'], $restored[$ids['b']]);
        $this->assertSame(
            [[$ids['b'], ImportedType::HELD_TOUCHED, ['title']]],
            array_map(static fn (array $entry): array => [
                $entry['id'], $entry['reason'], $entry['fields'],
            ], $review['kept'])
        );

        $this->assertSame(['deleted' => 1, 'restored' => 2, 'kept' => 1], $run->undo());
        $this->assertSame('Risque fictif a', $this->risk($ids['a'])->fields['title']);
        $this->assertSame('Titre corrigé', $this->risk($ids['b'])->fields['title']);
        $this->assertSame(['A.5.1'], $this->controls($ids['a']));
        $this->assertSame(['A.5.1'], $this->controls($ids['b']));
        $this->assertGreaterThan(0, countElementsInTable('glpi_logs', [
            'itemtype' => Risk::class, 'items_id' => $ids['a'], 'new_value' => ['LIKE', '%Risque fictif a%'],
        ]), 'La remise est dans l\'historique du risque.');
        $this->assertSame(['deleted' => 0, 'restored' => 0, 'kept' => 1], $run->undo(), 'Rejouable sans effet.');
    }

    public function testUpdatesNeedTheRightToUpdate(): void
    {
        ['ids' => $ids] = $this->import(['a']);
        ['run' => $run] = $this->import(['a'], 'Second');
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] &= ~UPDATE;

        $this->assertSame([ImportedType::HELD_RIGHT], array_column($run->review()['kept'], 'reason'));
        $this->assertSame(['deleted' => 0, 'restored' => 0, 'kept' => 1], $run->undo());
        $this->assertSame('Second a', $this->risk($ids['a'])->fields['title']);
    }

    /** Clore de nouveau un risque sans plan de traitement : le registre le refuserait, la valeur est gardée. */
    public function testValuesTheRegisterWouldRefuseAreKept(): void
    {
        global $DB;

        ['ids' => $ids] = $this->import(['a']);
        $DB->update(Risk::getTable(), ['status' => 'closed', 'treatment' => 'mitigate'], ['id' => $ids['a']]);
        $recorder = new ImportRecorder(Risk::class);
        $recorder->watch(Risk::class, [$ids['a']]);
        $DB->update(Risk::getTable(), ['status' => 'open'], ['id' => $ids['a']]);
        $recorder->collect(Risk::class, [$ids['a']]);
        $run = ImportJournal::accessible($recorder->save('registre.csv'));

        $this->assertSame([ImportedType::HELD_DECISION], array_column($run->review()['kept'], 'reason'));
        $this->assertSame(0, $run->undo()['restored']);
        $this->assertSame('open', $this->risk($ids['a'])->fields['status']);
    }

    public function testADeletedControlIsNotLinkedAgain(): void
    {
        global $DB;

        $control = (int) (new Control())->add([
            'code' => 'A.5.1', 'theme' => 'organizational',
            'entities_id' => $this->createTestEntity(0, 'PhpUnitDemo SoA ' . $this->suffix),
        ]);
        $this->assertGreaterThan(0, $control);
        ['ids' => $ids] = $this->import(['a']);
        $link = ['plugin_grcmanager_risks_id' => $ids['a'], 'plugin_grcmanager_controls_id' => $control];
        $DB->insert('glpi_plugin_grcmanager_controls_risks', $link);
        $recorder = new ImportRecorder(Risk::class);
        $recorder->watch(Risk::class, [$ids['a']]);
        $DB->delete('glpi_plugin_grcmanager_controls_risks', $link);
        $recorder->collect(Risk::class, [$ids['a']]);
        $run = ImportJournal::accessible($recorder->save('registre.csv'));
        $this->assertCount(1, $run->review()['restorable']);

        $DB->delete(Control::getTable(), ['id' => $control]);
        $this->assertSame([ImportedType::HELD_LINK], array_column($run->review()['kept'], 'reason'));
        $this->assertSame(0, $run->undo()['restored']);
    }

    private function risk(int $id): Risk
    {
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($id));

        return $risk;
    }

    /** @return list<string> codes des mesures liées */
    private function controls(int $riskId): array
    {
        global $DB;

        $codes = [];
        foreach (
            $DB->request([
                'SELECT'     => [Control::getTable() . '.code'],
                'FROM'       => Control::getTable(),
                'INNER JOIN' => ['glpi_plugin_grcmanager_controls_risks' => ['ON' => [
                    'glpi_plugin_grcmanager_controls_risks' => 'plugin_grcmanager_controls_id',
                    Control::getTable()                     => 'id',
                ]]],
                'WHERE'      => ['plugin_grcmanager_risks_id' => $riskId],
            ]) as $row
        ) {
            $codes[] = (string) $row['code'];
        }

        return $codes;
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
        $this->assertSame(['deleted' => 0, 'restored' => 0, 'kept' => 2], $run->undo());
        $this->assertTrue($this->exists($ids['a']));

        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = $rights;
        $entity = $this->createTestEntity(0, 'PhpUnitDemo ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$entity => $entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $this->assertNull(ImportJournal::accessible((int) $run->getID()), 'Import d\'une autre entité.');
        $this->assertNotContains((int) $run->getID(), array_column(ImportJournal::latest(Risk::class)['runs'], 'id'));
    }

    public function testNothingIsRecordedForNothingAndOldImportsAreForgotten(): void
    {
        global $DB;

        $this->assertSame(0, (new ImportRecorder(Risk::class))->save('vide.csv'));
        ['run' => $old] = $this->import(['a']);
        $DB->update(Tables::RUNS, ['date_creation' => '2020-01-01 00:00:00'], ['id' => $old->getID()]);
        $this->import(['b']);
        $this->assertNull(ImportJournal::accessible((int) $old->getID()));
        $this->assertSame(0, countElementsInTable(Tables::ITEMS, [Tables::FK => $old->getID()]));
    }

    public function testThePageSaysWhatIsDeletedAndKeptAndAsksFirst(): void
    {
        ['run' => $run, 'ids' => $ids] = $this->import(['a', 'b'], '<b>Risque</b>');
        (new Risk())->update(['id' => $ids['b'], 'description' => 'Complété']);
        $twig = TemplateRenderer::getInstance();
        $html = $twig->render('@grcmanager/import_undo.html.twig', ['undo' => $run->undoData()]);
        $this->assertStringContainsString('data-grc-confirm=', $html);
        $this->assertStringContainsString('name="undo_import"', $html);
        $this->assertStringContainsString('data-grc-undo="removable"', $html);
        $this->assertStringContainsString('data-grc-undo="kept"', $html);
        $this->assertStringNotContainsString('<b>Risque', $html);

        (new Risk())->update(['id' => $ids['a'], 'description' => 'Complété']);
        $html = $twig->render('@grcmanager/import_undo.html.twig', ['undo' => $run->undoData()]);
        $this->assertStringNotContainsString('undo_import', $html, 'Rien à supprimer : aucun bouton.');

        $journal = ImportJournal::latest(Risk::class);
        $link = 'importjournal.form.php?id=' . $run->getID();
        $html = $twig->render('@grcmanager/_import_journal.html.twig', ['journal' => $journal]);
        $this->assertStringContainsString($link, $html);
        $html = $twig->render('@grcmanager/_import_journal.html.twig', [
            'journal' => ['can_undo' => false] + $journal,
        ]);
        $this->assertStringNotContainsString($link, $html);
        $this->assertSame('', trim($twig->render('@grcmanager/_import_journal.html.twig', ['journal' => null])));

        ['run' => $second] = $this->import(['a'], '<b>Nouveau</b>');
        $html = $twig->render('@grcmanager/import_undo.html.twig', ['undo' => $second->undoData()]);
        $this->assertStringContainsString('data-grc-undo="restorable"', $html);
        $this->assertStringNotContainsString('<b>Nouveau', $html);
        foreach (
            [
                ImportJournal::REASON_MODIFIED, ImportJournal::REASON_LINKED, ImportJournal::REASON_RIGHT,
                ImportedType::HELD_RIGHT, ImportedType::HELD_TOUCHED, ImportedType::HELD_DEPENDENT,
                ImportedType::HELD_DECISION, ImportedType::HELD_LINK,
            ] as $code
        ) {
            $this->assertNotSame($code, ImportJournal::reasonLabel($code));
        }
    }
}
