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

use Document;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlBlocker;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\EvidenceBatch;
use GlpiPlugin\Grcmanager\EvidenceRecurrence;
use GlpiPlugin\Grcmanager\FormPreset;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Services\Consistency\ConsistencyRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;

/**
 * Lecture groupée des mesures bloquées, sur un jeu de données réaliste (BlockedControlsDataset) :
 * - les preuves expirées et récurrentes sont comparées à l'ancien calcul, une preuve à la fois, gardé
 *   ici comme référence, pour plusieurs sessions (entités, compte, droits) ;
 * - le nombre de requêtes ne dépend ni du nombre de mesures ni du nombre de preuves ;
 * - le nombre du titre de l'onglet est celui des blocages que l'onglet montre.
 */
final class ControlBlockerBatchTest extends GrcmanagerIntegrationTestCase
{
    private const TODAY = '2026-06-30';

    private BlockedControlsDataset $dataset;

    private int $visible;

    private int $hidden;

    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->visible = $this->createTestEntity(0, 'PHPU blocages visible');
        $this->hidden = $this->createTestEntity(0, 'PHPU blocages cachée');
        $this->useEntities([0, $this->visible]);
        ItemStandard::reset();
        EntityPerimeter::reset();
        $this->dataset = new BlockedControlsDataset(self::TODAY, $this->visible, $this->hidden);
        $this->dataset->seed(240, 60, 40);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        ItemStandard::reset();
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /** @param list<int> $entities */
    private function useEntities(array $entities): void
    {
        $_SESSION['glpiactive_entity'] = $entities[0];
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
        $_SESSION['glpiparententities'] = in_array(0, $entities, true) ? [] : [0];
    }

    private static function queryCounter(): int
    {
        global $DB;

        return (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_assoc()['Value'];
    }

    private static function queries(callable $run): int
    {
        $before = self::queryCounter();
        $run();

        // La seconde lecture du compteur se compte elle-même.
        return self::queryCounter() - $before - 1;
    }

    /** @return array<string, mixed> résultat de la règle des preuves expirées */
    private static function expired(): array
    {
        return ConsistencyCheck::run(self::TODAY, ['evidence_expired'])['evidence_expired'];
    }

    // ------------------------------------------------------------------ Ancien calcul (référence).

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function oldGap(array $row, string $detail): array
    {
        $itemtype = (string) $row['itemtype'];
        $parent = Evidence::loadParent($itemtype, (int) $row['items_id']);
        self::assertNotNull($parent);
        $name = $parent instanceof Control
            ? $parent->fields['code'] . ' ' . Control::getControlTitle((string) $parent->fields['code'])
            : $parent->getName();

        return [
            'itemtype'   => $itemtype,
            'type_label' => $itemtype::getTypeName(1),
            'id'         => (int) $row['items_id'],
            'name'       => $name . ': ' . FormPreset::linkName(Document::class, (int) $row['documents_id']),
            'url'        => $itemtype::getFormURLWithID((int) $row['items_id']),
            'detail'     => $detail,
        ];
    }

    /** @param array<string, mixed> $row */
    private static function oldLinked(array $row): bool
    {
        return Evidence::isDocumentLinked(
            (string) $row['itemtype'],
            (int) $row['items_id'],
            (int) $row['documents_id']
        );
    }

    /** @return array{total: int, stale: list<array<string, mixed>>} */
    private static function oldStale(): array
    {
        global $DB;

        $r = EvidenceRecurrence::getTable();
        $e = Evidence::getTable();
        $rows = $DB->request([
            'SELECT'     => [
                "$r.*", "$e.itemtype", "$e.items_id", "$e.documents_id", 'glpi_documents.date_mod AS document_date',
            ],
            'FROM'       => $r,
            'INNER JOIN' => [
                $e               => ['FKEY' => [$r => 'plugin_grcmanager_evidences_id', $e => 'id']],
                'glpi_documents' => ['FKEY' => [$e => 'documents_id', 'glpi_documents' => 'id']],
            ],
            'WHERE'      => ['glpi_documents.is_deleted' => 0, ['NOT' => ["$r.period_unit" => '']]]
                + getEntitiesRestrictCriteria($e, '', '', true),
        ]);
        $result = ['total' => 0, 'stale' => []];
        foreach ($rows as $row) {
            if (!self::oldLinked($row)) {
                continue;
            }
            $result['total']++;
            $state = EvidenceRecurrence::describe($row, $row['document_date'], self::TODAY);
            $evidence = new Evidence();
            if ($state['status'] === 'stale' && $evidence->can((int) $row['plugin_grcmanager_evidences_id'], READ)) {
                $result['stale'][] = [
                    'itemtype'     => (string) $row['itemtype'],
                    'items_id'     => (int) $row['items_id'],
                    'documents_id' => (int) $row['documents_id'],
                    'next_due'     => (string) $state['next_due'],
                ];
            }
        }

        return $result;
    }

    /** @return array{total: int, gaps: list<array<string, mixed>>} */
    private static function oldExpired(): array
    {
        global $DB;

        $table = Evidence::getTable();
        $where = [['NOT' => ["$table.valid_until" => null]]] + getEntitiesRestrictCriteria($table, '', '', true);
        $total = 0;
        $gaps = [];
        foreach ($DB->request(['FROM' => $table, 'WHERE' => $where, 'ORDER' => 'valid_until']) as $row) {
            if (!self::oldLinked($row)) {
                continue;
            }
            $total++;
            $evidence = new Evidence();
            if (
                ConsistencyRules::isExpired($row['valid_until'], self::TODAY)
                && $evidence->can((int) $row['id'], READ)
            ) {
                $gaps[] = self::oldGap(
                    $row,
                    sprintf(__('Valid until %s', 'grcmanager'), Html::convDate((string) $row['valid_until']))
                );
            }
        }
        $stale = self::oldStale();
        foreach ($stale['stale'] as $row) {
            $gaps[] = self::oldGap(
                $row,
                sprintf(__('Recurring renewal due on %s', 'grcmanager'), Html::convDate($row['next_due']))
            );
        }

        return ['total' => $total + $stale['total'], 'gaps' => $gaps];
    }

    // ------------------------------------------------------------------ Résultats identiques.

    public function testEvidenceGapsAreTheSameAsReadingEachEvidence(): void
    {
        $base = $_SESSION;
        $both = [0, $this->visible];
        $sessions = [
            'deux entités'   => [$both, 2, ''],
            'racine'         => [[0], 2, ''],
            'visible seule'  => [[$this->visible], 2, ''],
            'cachée seule'   => [[$this->hidden], 2, ''],
            'autre compte'   => [$both, 999999, ''],
            'sans documents' => [$both, 2, Document::$rightname],
            'sans politique' => [$both, 2, Policy::$rightname],
        ];
        $seen = [];
        foreach ($sessions as $name => [$entities, $user, $removed]) {
            $_SESSION = $base;
            $this->useEntities($entities);
            $_SESSION['glpiID'] = $user;
            if ($removed !== '') {
                $_SESSION['glpiactiveprofile'][$removed] = 0;
            }
            $old = self::oldExpired();
            $new = self::expired();

            $this->assertTrue($new['evaluated'], $name);
            $this->assertSame($old['total'], $new['total'], $name);
            $this->assertSame($old['gaps'], $new['gaps'], $name);
            $this->assertSame(self::oldStale(), EvidenceRecurrence::staleForSession(self::TODAY), $name);
            $seen[$name] = count($new['gaps']);
        }
        $this->assertGreaterThan(30, $seen['deux entités'], 'Jeu de données utile.');
        $this->assertGreaterThan($seen['racine'], $seen['deux entités']);
        $this->assertLessThan($seen['deux entités'], $seen['autre compte'], 'Documents d\'audit réservés.');
        $this->assertLessThan($seen['deux entités'], $seen['sans politique']);
        $this->assertSame(0, $seen['sans documents']);

        // Sans le droit de lire les preuves : règle non évaluée.
        $_SESSION = $base;
        $_SESSION['glpiactiveprofile'][Evidence::$rightname] = 0;
        $this->assertFalse(self::expired()['evaluated']);
        $this->assertSame(['total' => 0, 'stale' => []], EvidenceRecurrence::staleForSession(self::TODAY));
    }

    public function testAnEvidenceOfAHiddenEntityIsNeverListed(): void
    {
        global $DB;

        $names = array_map(
            static fn (array $gap): string => explode(': ', (string) $gap['name'])[1] ?? '',
            self::expired()['gaps']
        );
        $this->assertNotSame([], $names);
        $hidden = iterator_to_array($DB->request([
            'SELECT' => 'name',
            'FROM'   => Document::getTable(),
            'WHERE'  => ['entities_id' => $this->hidden, ['NOT' => ['name' => '']]],
        ]), false);
        $this->assertNotSame([], $hidden);
        $this->assertSame([], array_intersect($names, array_column($hidden, 'name')));
    }

    public function testReadableRowsKeepsOnlyWhatCanBeReadOneByOne(): void
    {
        global $DB;

        $ids = array_column(iterator_to_array($DB->request([
            'SELECT' => 'id', 'FROM' => Policy::getTable(), 'ORDER' => 'id DESC', 'LIMIT' => 60,
        ]), false), 'id');
        ItemStandard::set(Policy::class, (int) $ids[0], [StandardRules::ISO27001, StandardRules::ISO9001]);
        ItemStandard::set(Policy::class, (int) $ids[2], [StandardRules::ISO9001]);
        $rows = iterator_to_array($DB->request(['FROM' => Policy::getTable(), 'WHERE' => ['id' => $ids]]), false);
        $expected = [];
        foreach ($rows as $row) {
            ItemStandard::reset();
            if ((new Policy())->can((int) $row['id'], READ)) {
                $expected[] = $row;
            }
        }
        ItemStandard::reset();

        $this->assertSame($expected, EntityPerimeter::readableRows(new Policy(), $rows));
        $this->assertNotSame([], $expected);
        $this->assertLessThan(count($rows), count($expected), 'Politiques d\'une entité cachée retirées.');
        $this->assertSame([], EntityPerimeter::readableRows(new Policy(), []));
        $this->assertSame([], EvidenceBatch::linkedRows([]));
        $this->assertSame([], (new EvidenceBatch())->readableIds([]));
    }

    public function testAnItemOutsideTheBatchIsReadFromTheDatabase(): void
    {
        global $DB;

        $batch = new EvidenceBatch();
        $id = EntityPerimeter::controlIdsByCode()['A.5.9'];
        $this->assertSame('A.5.9', $batch->parent(Control::class, $id)?->fields['code']);
        $this->assertNull($batch->parent(Nonconformity::class, $id), 'Type sans preuves.');

        $DB->insert(Document::getTable(), ['name' => 'PHPU hors lot', 'entities_id' => 0]);
        $documentsId = (int) $DB->insertId();
        $this->assertTrue($batch->canReadDocument($documentsId));
        $this->assertSame('PHPU hors lot', $batch->documentName($documentsId));
        $this->assertFalse($batch->canReadDocument(99999999));
    }

    public function testTheWholeViewAgreesWithEachControl(): void
    {
        $all = ControlBlocker::collect(null, self::TODAY);
        $this->assertCount(93, $all);
        $this->assertGreaterThan(100, array_sum(array_map(
            static fn (array $entry): int => count($entry['blockers']),
            $all
        )));
        foreach (array_slice(array_keys($all), 0, 12) as $id) {
            $this->assertSame($all[$id], ControlBlocker::collect($id, self::TODAY)[$id]);
        }
    }

    // ------------------------------------------------------------------ Nombre de requêtes.

    public function testTheNumberOfQueriesDependsNeitherOnControlsNorOnEvidence(): void
    {
        global $DB;

        $collect = static fn (): array => ControlBlocker::collect(null, self::TODAY);
        // Premier passage : ce que GLPI lit une fois par processus (structure des tables...).
        $collect();
        $reference = self::queries($collect);
        // Dont une par document d'audit expiré (équipe de l'audit, AuditTeam) ; l'ancien calcul en
        // faisait une dizaine par preuve, soit plus de mille.
        $this->assertLessThan(120, $reference);

        $before = count(self::expired()['gaps']);
        $this->dataset->addExpiredEvidences(120);
        // Source des nouveaux documents : lue en une requête, au premier passage seulement.
        $this->assertLessThanOrEqual($reference + 2, self::queries($collect), 'Preuves ajoutées.');
        $this->assertLessThanOrEqual($reference, self::queries($collect));
        $this->assertGreaterThan($before + 20, count(self::expired()['gaps']));

        // Dix mesures au lieu de 93 : seules les requêtes propres à certaines mesures (contrôles
        // techniques du parc) disparaissent, jamais une requête par mesure.
        $few = array_slice(array_values(EntityPerimeter::controlIdsByCode()), 0, 10);
        $DB->delete(Control::getTable(), ['NOT' => ['id' => $few]]);
        $this->assertCount(10, $collect());
        $this->assertLessThanOrEqual(self::queries($collect) + 25, $reference, 'Mesures ajoutées.');
    }

    // ------------------------------------------------------------------ Intitulés et onglet.

    public function testControlTitlesFollowTheLanguage(): void
    {
        global $TRANSLATE;

        $language = $TRANSLATE->getLocale();
        $source = 'Inventory of information and other associated assets';
        try {
            foreach (['en_GB', 'fr_FR', 'en_GB', 'de_DE'] as $locale) {
                Session::loadLanguage($locale);
                $this->assertSame(__($source, 'grcmanager'), Control::getControlTitle('A.5.9'), $locale);
            }
        } finally {
            Session::loadLanguage($language);
        }
        $this->assertCount(93, Control::getControlTitles());
        $this->assertSame('X.1', Control::getControlTitle('X.1'), 'Code inconnu.');
    }

    public function testTheTabTitleCountsWhatTheTabShows(): void
    {
        $_SESSION['glpishow_count_on_tabs'] = 1;
        $_SESSION['glpi_currenttime'] = self::TODAY . ' 10:00:00';
        $base = $_SESSION;
        $counts = [];
        foreach (['deux' => [0, $this->visible], 'racine' => [0]] as $name => $entities) {
            $_SESSION = $base;
            $this->useEntities($entities);
            foreach (['A.5.1', 'A.5.7', 'A.5.9'] as $code) {
                [$count, $shown] = $this->tab($this->control($code));
                $this->assertSame($shown, $count, "$name $code");
                $counts[$name][$code] = $count;
            }
        }
        $this->assertGreaterThan(0, $counts['racine']['A.5.1']);
        $this->assertGreaterThan($counts['racine']['A.5.1'], $counts['deux']['A.5.1'], 'Entités de la personne.');

        // Compteurs d'onglets désactivés dans GLPI : le titre seul.
        $_SESSION['glpishow_count_on_tabs'] = 0;
        $control = $this->control('A.5.1');
        $title = strip_tags((string) (new ControlBlocker())->getTabNameForItem($control));
        $this->assertStringContainsString(__('What blocks this control', 'grcmanager'), $title);
        $this->assertDoesNotMatchRegularExpression('/\d/', $title);

        // Sans le droit de lire la SoA : ni onglet, ni nombre.
        $_SESSION['glpishow_count_on_tabs'] = 1;
        $_SESSION['glpiactiveprofile'][Control::$rightname] = 0;
        $this->assertSame('', (new ControlBlocker())->getTabNameForItem($control));
    }

    private function control(string $code): Control
    {
        $control = new Control();
        $this->assertTrue($control->getFromDB(EntityPerimeter::controlIdsByCode()[$code]));

        return $control;
    }

    /** @return array{0: int, 1: int} nombre du titre, blocages de la mesure listés par l'onglet */
    private function tab(Control $control): array
    {
        $title = strip_tags((string) (new ControlBlocker())->getTabNameForItem($control));
        ob_start();
        try {
            $this->assertTrue(ControlBlocker::displayTabContentForItem($control));
        } finally {
            $html = (string) ob_get_clean();
        }

        return [
            preg_match('/(\d+)\s*$/', $title, $found) === 1 ? (int) $found[1] : 0,
            // Première liste : la mesure ; la seconde (titre h3) concerne toute la SoA.
            (int) preg_match_all('/data-severity=/', explode('<h3', $html)[0]),
        ];
    }
}
