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

use Computer;
use GlpiPlugin\Grcmanager\KriAlert;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\RiskIndicatorSavedSearch;
use GlpiPlugin\Grcmanager\Services\Risk\RiskCommitteeRules;
use SavedSearch;

/**
 * Issue #1184 : KRI alimenté par une recherche enregistrée de GLPI. Le compteur ne révèle jamais
 * un résultat hors droits : recherche privée d'un autre refusée, type de plugin ou à visibilité
 * personnelle refusé, lecture complète du type exigée (y compris pour les critères « méta »),
 * comptage limité au périmètre du KRI, KRI caché à qui ne remplit plus ces conditions, relevé
 * refusé hors de la session de la personne qui mesure. Rapport au comité : comparaison avec le
 * trimestre précédent, KRI non visible écarté.
 */
final class RiskIndicatorSavedSearchTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    private string $tag = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->tag = 'zz1184-' . bin2hex(random_bytes(4));
        $_SESSION['glpiparententities'] ??= [];
        $_SESSION['glpiparententities_string'] ??= '';
        $_SESSION['glpi_currenttime'] ??= date('Y-m-d H:i:s');
        $_SESSION['glpiactiveprofile']['entities'] = [['id' => 0, 'name' => 'root', 'is_recursive' => 1]];
        // Toutes les entités de l'instance : un KRI de la racine mesure toute l'arborescence.
        $_SESSION['glpiactiveentities'] = array_values(array_map('intval', getSonsOf('glpi_entities', 0)));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        RiskIndicatorSavedSearch::$forceCommandLine = null;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        RiskIndicatorSavedSearch::$forceCommandLine = null;
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function savedSearch(string $itemtype, array $fields = [], string $query = ''): int
    {
        global $DB;

        $query = $query !== '' ? $query : http_build_query([
            'criteria' => [['field' => 1, 'searchtype' => 'contains', 'value' => $this->tag]],
        ]);
        $DB->insert(SavedSearch::getTable(), $fields + [
            'name'        => 'Recherche ' . $this->tag,
            'type'        => SavedSearch::SEARCH,
            'itemtype'    => $itemtype,
            'users_id'    => 2,
            'is_private'  => 1,
            'entities_id' => 0,
            'is_recursive' => 1,
            'query'       => $query,
        ]);

        return (int) $DB->insertId();
    }

    private function load(int $id): SavedSearch
    {
        $search = new SavedSearch();
        self::assertTrue($search->getFromDB($id));

        return $search;
    }

    public function testAnotherUsersPrivateSearchIsRefusedEvenForASuperAdmin(): void
    {
        $other = $this->createTestUser('Alice', 'Martin');
        $search = $this->load($this->savedSearch(Computer::class, ['users_id' => $other]));
        self::assertFalse(RiskIndicatorSavedSearch::canUseSavedSearch($search));

        $public = $this->load($this->savedSearch(Computer::class, ['users_id' => $other, 'is_private' => 0]));
        self::assertTrue(RiskIndicatorSavedSearch::canUseSavedSearch($public));
        $_SESSION['glpiactiveprofile'][SavedSearch::$rightname] = 0;
        self::assertFalse(RiskIndicatorSavedSearch::canUseSavedSearch($public), 'droit des recherches publiques');
    }

    public function testItemtypeMustBeACoreTypeReadInFull(): void
    {
        $own = $this->load($this->savedSearch(Computer::class));
        self::assertTrue(RiskIndicatorSavedSearch::canUseSavedSearch($own));
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        self::assertFalse(RiskIndicatorSavedSearch::canUseSavedSearch($own), 'sans la lecture des ordinateurs');

        self::assertFalse(RiskIndicatorSavedSearch::isAllowedItemtype(RiskIndicator::class), 'type de plugin');
        self::assertFalse(RiskIndicatorSavedSearch::isAllowedItemtype(\Reminder::class), 'visibilité personnelle');
        self::assertFalse(RiskIndicatorSavedSearch::isAllowedItemtype(\TicketTask::class), 'tâches privées');
        self::assertFalse(RiskIndicatorSavedSearch::isAllowedItemtype('AllAssets'), 'pas une classe');

        $tickets = $this->load($this->savedSearch(\Ticket::class));
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READMY;
        self::assertFalse(RiskIndicatorSavedSearch::canUseSavedSearch($tickets), 'READMY ne suffit pas');
        $_SESSION['glpiactiveprofile']['ticket'] = \Ticket::READALL;
        self::assertTrue(RiskIndicatorSavedSearch::canUseSavedSearch($tickets));
    }

    public function testMetaCriteriaRequireTheReadRightOfTheirType(): void
    {
        $query = http_build_query(['criteria' => [
            ['field' => 1, 'searchtype' => 'contains', 'value' => $this->tag],
            ['link' => 'AND', 'meta' => 1, 'itemtype' => \Software::class, 'field' => 1,
                'searchtype' => 'contains', 'value' => 'x'],
        ]]);
        $search = $this->load($this->savedSearch(Computer::class, [], $query));
        self::assertTrue(RiskIndicatorSavedSearch::canUseSavedSearch($search));
        $_SESSION['glpiactiveprofile']['software'] = 0;
        self::assertFalse(RiskIndicatorSavedSearch::canUseSavedSearch($search));
    }

    public function testCountStaysInThePerimeterAndViewersNeedTheSameRights(): void
    {
        $a = $this->createTestEntity(0, 'Entite A ' . $this->tag);
        $b = $this->createTestEntity(0, 'Entite B ' . $this->tag);
        foreach ([$a, $a, $b] as $i => $entity) {
            (new Computer())->add(['name' => $this->tag . '-' . $i, 'entities_id' => $entity]);
        }
        $searchId = $this->savedSearch(Computer::class);

        $kri = new RiskIndicator();
        $kriId = (int) $kri->add([
            'name'             => 'KRI ' . $this->tag,
            'entities_id'      => $a,
            'source'           => RiskIndicatorSavedSearch::SOURCE,
            'savedsearches_id' => $searchId,
            'threshold_warning'  => 1,
            'threshold_critical' => 5,
        ]);
        self::assertGreaterThan(0, $kriId);
        self::assertSame(['savedsearches_id' => $searchId, 'users_id' => 2], RiskIndicatorSavedSearch::linkOf($kriId));

        $activeBefore = $_SESSION['glpiactiveentities'];
        self::assertTrue($kri->getFromDB($kriId) && $kri->measure());
        self::assertSame($activeBefore, $_SESSION['glpiactiveentities'], 'session restaurée après le relevé');
        self::assertSame(2.0, (float) $kri->fields['last_value'], 'les ordinateurs de B ne sont pas comptés');

        self::assertTrue($kri->canViewItem());
        self::assertContains($kriId, RiskIndicatorSavedSearch::visibleKriIds());
        // Sans la lecture des ordinateurs : ni la fiche, ni la liste, ni le tableau de bord.
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        self::assertFalse($kri->canViewItem());
        self::assertNotContains($kriId, RiskIndicatorSavedSearch::visibleKriIds());
        $_SESSION['glpiactiveprofile']['computer'] = READ;
        // Sans accès à tout le périmètre (entité A retirée des entités actives).
        $_SESSION['glpiactiveentities'] = array_values(array_diff($activeBefore, [$a]));
        self::assertFalse($kri->canViewItem());
    }

    public function testMeasureIsRefusedOutsideTheMeasurersSession(): void
    {
        $searchId = $this->savedSearch(Computer::class);
        $kri = new RiskIndicator();
        $kriId = (int) $kri->add([
            'name' => 'KRI ' . $this->tag, 'entities_id' => 0,
            'source' => RiskIndicatorSavedSearch::SOURCE, 'savedsearches_id' => $searchId,
        ]);
        $other = $this->createTestUser('Bruno', 'Petit');
        RiskIndicatorSavedSearch::save($kriId, $searchId, $other);
        RiskIndicatorSavedSearch::$forceCommandLine = false;
        self::assertTrue($kri->getFromDB($kriId));
        self::assertNull(RiskIndicatorSavedSearch::measure($kri), 'page web : jamais la session d un autre');
    }

    public function testChoosingAnotherUsersPrivateSearchIsRefused(): void
    {
        $other = $this->createTestUser('Chloe', 'Durand');
        $searchId = $this->savedSearch(Computer::class, ['users_id' => $other]);
        $kri = new RiskIndicator();
        self::assertFalse($kri->add([
            'name' => 'KRI ' . $this->tag, 'entities_id' => 0,
            'source' => RiskIndicatorSavedSearch::SOURCE, 'savedsearches_id' => $searchId,
        ]));
        self::assertArrayNotHasKey($searchId, RiskIndicatorSavedSearch::choices());
    }

    public function testAlertRecipientsOfAPrivateSearchAreLimitedToItsOwner(): void
    {
        $searchId = $this->savedSearch(Computer::class);
        $kri = new RiskIndicator();
        $kriId = (int) $kri->add([
            'name' => 'KRI ' . $this->tag, 'entities_id' => 0,
            'source' => RiskIndicatorSavedSearch::SOURCE, 'savedsearches_id' => $searchId,
        ]);
        self::assertTrue($kri->getFromDB($kriId));
        $other = $this->createTestUser('David', 'Leroy');
        self::assertFalse(KriAlert::canReceive($other, $kri));
    }

    public function testCommitteeReportComparesWithThePreviousQuarter(): void
    {
        global $DB;

        $a = $this->createTestEntity(0, 'Entite C ' . $this->tag);
        $today = date('Y-m-d');
        $previous = RiskCommitteeRules::previousQuarter(RiskCommitteeRules::quarterOf($today));
        $DB->insert(\GlpiPlugin\Grcmanager\Install\RiskCommitteeTables::SNAPSHOTS, [
            'entities_id' => $a, 'quarter' => $previous, 'snapshot_date' => $today,
            'data' => json_encode(['risks' => ['open' => 5, 'by_level' => ['high' => 2]], 'overdue_actions' => 1]),
        ]);
        $DB->insert(\GlpiPlugin\Grcmanager\Risk::getTable(), [
            'title' => 'Risque ' . $this->tag, 'entities_id' => $a, 'status' => 'identified',
            'risk_level' => 'high', 'probability' => 'possible', 'impact' => 'major', 'category' => 'process',
        ]);
        $searchId = $this->savedSearch(Computer::class);
        $kri = new RiskIndicator();
        $kriId = (int) $kri->add([
            'name' => 'KRI ' . $this->tag, 'entities_id' => $a,
            'source' => RiskIndicatorSavedSearch::SOURCE, 'savedsearches_id' => $searchId,
        ]);
        self::assertGreaterThan(0, $kriId);

        $report = RiskCommitteeReport::report($a, RiskCommitteeRules::quarterOf($today), $today);
        self::assertTrue($report['has_previous']);
        self::assertSame(1, $report['risks']['open']['value']);
        self::assertSame(-4.0, $report['risks']['open']['delta']);
        self::assertSame(['KRI ' . $this->tag], array_column($report['kris'], 'name'));

        // Le KRI d'une recherche que la personne ne peut plus utiliser disparaît du rapport.
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        $report = RiskCommitteeReport::report($a, RiskCommitteeRules::quarterOf($today), $today);
        self::assertSame([], $report['kris']);
    }
}
