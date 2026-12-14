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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\CertificationReadiness;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewAction;
use GlpiPlugin\Grcmanager\Maturity;
use GlpiPlugin\Grcmanager\Nis2Readiness;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Capa\GapStockRules;
use GlpiPlugin\Grcmanager\Services\Consistency\ConsistencyRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use ReflectionMethod;

/**
 * Issue #1598 : les calculs agrégés (score de maturité, préparation NIS2 et ISO 27001 qu'elle
 * reprend, contrôle de cohérence, stock des écarts) appliquent le filtre par norme de la session.
 * Un objet rattaché au seul SMSI n'est pas compté pour un profil qualité seul ; un objet sans
 * rattachement reste compté pour tout profil qui a au moins une norme.
 */
final class ItemStandardAggregatesTest extends GrcmanagerIntegrationTestCase
{
    private const PREFIX = 'PHPU-1598 ';

    /** @var array<string, mixed> */
    private array $profileBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBackup = $_SESSION['glpiactiveprofile'];
        ActiveStandards::reset();
        ItemStandard::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        // Toutes les règles de cohérence actives (réglage annulé avec la transaction du test).
        ConsistencyCheck::saveSettings(array_map(static fn (): array => ['enabled' => '1'], ConsistencyRules::RULES));
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profileBackup;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    /** Droits complets du plugin, avec la seule norme $standardRight. */
    private function sessionWith(string $standardRight): void
    {
        $rights = $this->profileBackup;
        foreach ([...StandardRights::names(), Installer::GDPR_RIGHT] as $right) {
            unset($rights[$right]);
        }
        $_SESSION['glpiactiveprofile'] = [$standardRight => READ] + $rights;
    }

    /**
     * Crée un objet de $itemtype, rattaché aux normes $standards.
     *
     * @param class-string<\CommonDBTM> $itemtype
     * @param array<string, mixed> $fields
     * @param list<string> $standards
     */
    private function item(string $itemtype, array $fields, array $standards): int
    {
        $item = getItemForItemtype($itemtype);
        $this->assertInstanceOf(\CommonDBTM::class, $item);
        $id = (int) $item->add($fields + ['entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        ItemStandard::set($itemtype, $id, $standards);

        return $id;
    }

    /**
     * Audit terminé le $date.
     *
     * @param list<string> $standards
     */
    private function completedAudit(string $title, string $date, array $standards): int
    {
        return $this->item(Audit::class, [
            'title' => self::PREFIX . $title, 'status' => 'completed', 'planned_date' => $date, 'actual_date' => $date,
        ], $standards);
    }

    /**
     * Non-conformité ouverte, échue depuis dix jours.
     *
     * @param list<string> $standards
     */
    private function overdueFinding(string $title, array $standards): int
    {
        return $this->item(Nonconformity::class, [
            'title'        => self::PREFIX . $title,
            'finding_type' => 'nonconformity',
            'severity'     => 'minor',
            'status'       => 'open',
            'due_date'     => date('Y-m-d', strtotime('-10 days')),
        ], $standards);
    }

    /**
     * Action en retard d'une revue de direction.
     *
     * @param list<string> $standards
     * @return array{int, int} revue, action
     */
    private function reviewAction(string $title, array $standards): array
    {
        $review = $this->item(ManagementReview::class, [
            'title' => self::PREFIX . $title, 'status' => 'planned', 'review_date' => date('Y-m-d'),
        ], $standards);
        $action = (int) (new ManagementReviewAction())->add([
            'plugin_grcmanager_managementreviews_id' => $review,
            'description'                            => self::PREFIX . $title,
            'due_date'                               => date('Y-m-d', strtotime('-5 days')),
        ]);
        $this->assertGreaterThan(0, $action);

        return [$review, $action];
    }

    /** @return array{audits: int, capa: int} faits du score de maturité */
    private function maturity(): array
    {
        $collected = Maturity::collect();

        return [
            'audits' => $collected['facts']['audits_recent'],
            'capa'   => $collected['penalties']['capa_overdue'],
        ];
    }

    /**
     * Nombre de lignes d'un comptage privé (préparation NIS2 ou ISO 27001), limité aux objets du test.
     *
     * @param class-string $class
     * @param class-string<\CommonDBTM> $itemtype
     */
    private function counted(string $class, string $method, string $itemtype): int
    {
        $count = new ReflectionMethod($class, $method);

        $where = [$itemtype::getTable() . '.title' => ['LIKE', self::PREFIX . '%']];

        return (int) $count->invoke(null, $itemtype, $where);
    }

    /**
     * @param array<string, array<string, mixed>> $results
     * @return list<int>
     */
    private function gapIds(array $results, string $key): array
    {
        $this->assertTrue($results[$key]['evaluated'], $key);

        return array_map(static fn (array $gap): int => (int) $gap['id'], $results[$key]['gaps']);
    }

    /** @return array{findings: list<int>, actions: list<int>} identifiants du stock des écarts */
    private function gapStock(): array
    {
        $stock = ['findings' => [], 'actions' => []];
        foreach (GapStockReport::rows(GapStockReport::filters([])) as $row) {
            $stock[$row['kind'] === GapStockRules::KIND_REVIEW_ACTION ? 'actions' : 'findings'][] = (int) $row['id'];
        }

        return $stock;
    }

    public function testQualityOnlyProfileDoesNotCountIsmsObjectsInAggregates(): void
    {
        $this->sessionWith(StandardRights::ISO9001);
        $qualityBefore = $this->maturity();
        $this->sessionWith(StandardRights::ISO27001);
        $ismsBefore = $this->maturity();

        $recent = date('Y-m-d', strtotime('-1 month'));
        $this->completedAudit('audit SMSI', $recent, [StandardRules::ISO27001]);
        $this->completedAudit('audit commun', $recent, []);
        $ismsFinding = $this->overdueFinding('constat SMSI', [StandardRules::ISO27001]);
        $freeFinding = $this->overdueFinding('constat commun', []);
        [, $ismsAction] = $this->reviewAction('revue SMSI', [StandardRules::ISO27001]);
        [, $freeAction] = $this->reviewAction('revue commune', []);
        $ismsPolicy = $this->item(Policy::class, [
            'title' => self::PREFIX . 'politique SMSI', 'status' => 'draft', 'users_id' => 0,
        ], [StandardRules::ISO27001]);
        $freePolicy = $this->item(Policy::class, [
            'title' => self::PREFIX . 'politique commune', 'status' => 'draft', 'users_id' => 0,
        ], []);
        $only = ['policy_without_owner', 'nonconformity_overdue'];

        // Profil qualité seul : seuls les objets sans rattachement sont comptés.
        $this->sessionWith(StandardRights::ISO9001);
        $this->assertSame(
            ['audits' => $qualityBefore['audits'] + 1, 'capa' => $qualityBefore['capa'] + 1],
            $this->maturity()
        );
        $this->assertSame(1, $this->counted(Nis2Readiness::class, 'countOf', Audit::class));
        $this->assertSame(1, $this->counted(CertificationReadiness::class, 'count', Policy::class));
        $this->assertSame(1, $this->counted(CertificationReadiness::class, 'count', Nonconformity::class));
        $results = ConsistencyCheck::run(null, $only);
        $this->assertContains($freePolicy, $this->gapIds($results, 'policy_without_owner'));
        $this->assertNotContains($ismsPolicy, $this->gapIds($results, 'policy_without_owner'));
        $this->assertContains($freeFinding, $this->gapIds($results, 'nonconformity_overdue'));
        $this->assertNotContains($ismsFinding, $this->gapIds($results, 'nonconformity_overdue'));
        $stock = $this->gapStock();
        $this->assertContains($freeFinding, $stock['findings']);
        $this->assertNotContains($ismsFinding, $stock['findings']);
        $this->assertContains($freeAction, $stock['actions']);
        $this->assertNotContains($ismsAction, $stock['actions']);

        // Profil SMSI : l'objet du SMSI est compté avec l'objet sans rattachement.
        $this->sessionWith(StandardRights::ISO27001);
        $this->assertSame(
            ['audits' => $ismsBefore['audits'] + 2, 'capa' => $ismsBefore['capa'] + 2],
            $this->maturity()
        );
        $this->assertSame(2, $this->counted(Nis2Readiness::class, 'countOf', Audit::class));
        $this->assertSame(2, $this->counted(CertificationReadiness::class, 'count', Policy::class));
        $this->assertSame(2, $this->counted(CertificationReadiness::class, 'count', Nonconformity::class));
        $results = ConsistencyCheck::run(null, $only);
        $this->assertContains($ismsPolicy, $this->gapIds($results, 'policy_without_owner'));
        $this->assertContains($freePolicy, $this->gapIds($results, 'policy_without_owner'));
        $this->assertContains($ismsFinding, $this->gapIds($results, 'nonconformity_overdue'));
        $stock = $this->gapStock();
        $this->assertContains($ismsFinding, $stock['findings']);
        $this->assertContains($freeFinding, $stock['findings']);
        $this->assertContains($ismsAction, $stock['actions']);
        $this->assertContains($freeAction, $stock['actions']);
    }

    public function testRecentInternalAuditRuleIgnoresAnAuditOfAnotherStandard(): void
    {
        // Jour de référence lointain : seuls les audits du test sont assez récents.
        $today = '2100-06-01';
        $this->completedAudit('audit SMSI récent', '2100-03-01', [StandardRules::ISO27001]);

        $this->sessionWith(StandardRights::ISO9001);
        $quality = ConsistencyCheck::run($today, ['no_recent_internal_audit'])['no_recent_internal_audit'];
        $this->assertTrue($quality['evaluated']);
        $this->assertCount(1, $quality['gaps'], 'audit du SMSI invisible du profil qualité');

        $this->sessionWith(StandardRights::ISO27001);
        $isms = ConsistencyCheck::run($today, ['no_recent_internal_audit'])['no_recent_internal_audit'];
        $this->assertSame([], $isms['gaps']);

        // Cas témoin : un audit sans rattachement compte pour le profil qualité.
        $this->completedAudit('audit commun récent', '2100-02-01', []);
        $this->sessionWith(StandardRights::ISO9001);
        $quality = ConsistencyCheck::run($today, ['no_recent_internal_audit'])['no_recent_internal_audit'];
        $this->assertSame([], $quality['gaps']);
    }

    public function testSessionCriteriaOnlyFilterCommonObjectsInASession(): void
    {
        $this->sessionWith(StandardRights::ISO9001);
        $this->assertCount(1, ItemStandard::sessionCriteria(Audit::class));
        $this->assertEquals(
            [ItemStandard::criteria(Policy::class, 'alias')],
            ItemStandard::sessionCriteria(Policy::class, 'alias')
        );
        $this->assertSame([], ItemStandard::sessionCriteria(Risk::class));

        $entities = $_SESSION['glpiactiveentities'];
        unset($_SESSION['glpiactiveentities']);
        try {
            $this->assertSame([], ItemStandard::sessionCriteria(Audit::class));
        } finally {
            $_SESSION['glpiactiveentities'] = $entities;
        }
    }
}
