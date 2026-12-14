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

use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditChecklist;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewAction;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Navigation\Section\ImprovementSection;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\ObjectiveMeasurement;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\StandardRights;
use Profile;
use ProfileRight;

/**
 * Issue #1481 : droit de la rubrique « Non-conformités et amélioration ». Il reprend, à sa création,
 * le droit commun du SMSI que ces écrans exigeaient : aucun profil ne gagne ni ne perd un accès à
 * la mise à jour. Les non-conformités affichées ailleurs (constats d'un audit, listes de contrôle,
 * cartes du tableau de bord, recherche des tests de mesures) suivent ce droit.
 */
final class SectionRightsImprovementTest extends GrcmanagerIntegrationTestCase
{
    /** Droit commun et droit des registres sensibles d'avant la mise à jour, par profil. */
    private const VALUES = [
        'commun-seul'   => [ALLSTANDARDRIGHT, 0],
        'sensible-seul' => [0, ALLSTANDARDRIGHT],
        'lecteur'       => [READ, READ],
        'mixte'         => [READ | CREATE, ALLSTANDARDRIGHT],
        'sans-droit'    => [0, 0],
    ];

    /** Écrans de la rubrique, qui suivaient le droit commun du SMSI. */
    private const IMPROVEMENT_CLASSES = [
        Nonconformity::class, Objective::class, ObjectiveMeasurement::class, ManagementReview::class,
        ManagementReviewAction::class,
    ];

    /** Cartes du tableau de bord de la rubrique. */
    private const CARDS = [
        'openNonconformitiesCount', 'overdueCapaCount', 'objectivesByStatus', 'managementReviewsByStatus',
    ];

    /** @var array<string, mixed>|null */
    private ?array $savedProfile = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        parent::tearDown();
    }

    private function profile(string $name, int $general, int $sensitive): int
    {
        $id = (int) (new Profile())->add([
            'name' => $name . '-1481i-' . mt_rand(100000, 999999), 'interface' => 'central',
        ]);
        $this->assertGreaterThan(0, $id);
        ProfileRight::updateProfileRights($id, [
            Installer::RIGHT_NAME      => $general,
            Installer::SENSITIVE_RIGHT => $sensitive,
        ]);

        return $id;
    }

    private function improvementRight(int $profileId): ?int
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => 'glpi_profilerights',
            'WHERE' => ['profiles_id' => $profileId, 'name' => SectionRights::IMPROVEMENT],
        ])->current();

        return $row === null ? null : (int) $row['rights'];
    }

    private function sessionOf(int $id): void
    {
        $_SESSION['glpiactiveprofile'] = ['id' => $id, 'interface' => 'central']
            + array_map('intval', ProfileRight::getProfileRights($id));
    }

    /** @return array<string, bool> */
    private static function access(string $class): array
    {
        $access = [];
        foreach (['view', 'create', 'update', 'delete', 'purge'] as $action) {
            $method = 'can' . ucfirst($action);
            if (method_exists($class, $method)) {
                $access[$action] = (bool) $class::$method();
            }
        }
        $access['dashboard'] = array_map(SecuredDashboardCards::canShow(...), self::CARDS);
        $access['gap_stock'] = [GapStockReport::canView(), GapStockReport::canArchive()];

        return $access;
    }

    public function testEveryProfileKeepsExactlyItsAccessToTheSection(): void
    {
        global $DB;

        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::IMPROVEMENT));
        $profiles = [];
        foreach (self::VALUES as $name => [$general, $sensitive]) {
            $profiles[$name] = $this->profile($name, $general, $sensitive);
        }
        $DB->delete('glpi_profilerights', ['name' => SectionRights::IMPROVEMENT]);

        $before = [];
        foreach ($profiles as $name => $id) {
            $this->sessionOf($id);
            $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT]
                = (int) ($_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] ?? 0);
            foreach (self::IMPROVEMENT_CLASSES as $class) {
                $before[$name][$class] = self::access($class);
            }
        }

        SectionRightsTables::migrate(new \Migration('1.0.0'));
        // Une seconde passe ne change rien (migration idempotente).
        SectionRightsTables::migrate(new \Migration('1.0.0'));

        foreach ($profiles as $name => $id) {
            $this->assertSame(self::VALUES[$name][0] & ALLSTANDARDRIGHT, $this->improvementRight($id), $name);
            $this->sessionOf($id);
            foreach (self::IMPROVEMENT_CLASSES as $class) {
                $this->assertSame($before[$name][$class], self::access($class), $name . ' : ' . $class);
            }
        }
    }

    public function testTheSectionFollowsItsOwnRightOnly(): void
    {
        $this->assertSame(SectionRights::IMPROVEMENT, ImprovementSection::right());
        foreach (self::IMPROVEMENT_CLASSES as $class) {
            $this->assertSame(SectionRights::IMPROVEMENT, constant($class . '::RIGHTNAME'), $class);
        }
        $this->assertSame(SectionRights::IMPROVEMENT, GapStockReport::RIGHTNAME);
        $this->assertArrayHasKey(SectionRights::IMPROVEMENT, SectionRights::all());

        // Droit de la rubrique seul : ses écrans et ses cartes, rien d'autre du plugin.
        // Issue #1529 : avec l'accès au SMSI, la norme des données de test.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', SectionRights::IMPROVEMENT => READ, StandardRights::ISO27001 => READ,
        ];
        foreach (self::IMPROVEMENT_CLASSES as $class) {
            $this->assertTrue((bool) $class::canView(), $class);
        }
        $this->assertFalse((bool) Nonconformity::canCreate());
        $this->assertTrue(GapStockReport::canView());
        $this->assertFalse(GapStockReport::canArchive());
        foreach (self::CARDS as $card) {
            $this->assertTrue(SecuredDashboardCards::canShow($card), $card);
        }
        $this->assertFalse((bool) Audit::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Control::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Risk::canView());
        $this->assertFalse(SecuredDashboardCards::canShow('soaReviewedCount'));
        $_SESSION['glpiID'] ??= 2;
        $this->assertIsArray(MySpace::getMenuContent());

        // Droit commun sans celui de la rubrique : plus aucune non-conformité, objectif ni revue.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', StandardRights::ISO27001 => READ,
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, SectionRights::IMPROVEMENT => 0,
            // Issue #1481 : les mesures de sécurité ont leur propre droit.
            SectionRights::CONTROL => ALLSTANDARDRIGHT,
        ];
        foreach (self::IMPROVEMENT_CLASSES as $class) {
            $this->assertFalse((bool) $class::canView(), $class);
        }
        $this->assertFalse(GapStockReport::canView());
        foreach (self::CARDS as $card) {
            $this->assertFalse(SecuredDashboardCards::canShow($card), $card);
        }
        $this->assertTrue(SecuredDashboardCards::canShow('soaReviewedCount'));
        $this->assertTrue((bool) \GlpiPlugin\Grcmanager\Control::canView());
    }

    /** @return list<int> identifiants des options de recherche des tests de mesures */
    private static function searchIds(): array
    {
        return array_values(array_filter(array_map(
            static fn (array $option): int => (int) ($option['id'] ?? 0),
            (new ControlTest())->rawSearchOptions()
        )));
    }

    public function testFindingsShownElsewhereFollowTheSectionRight(): void
    {
        $auditId = (int) (new Audit())->add(['title' => 'Audit 1481i', 'entities_id' => 0, 'status' => 'in_progress']);
        $this->assertGreaterThan(0, $auditId);
        $findingId = (int) (new Nonconformity())->add([
            'title'                       => 'Constat 1481i',
            'plugin_grcmanager_audits_id' => $auditId,
            'entities_id'                 => 0,
            'finding_type'                => 'nonconformity',
            'severity'                    => 'major',
            'status'                      => 'open',
        ]);
        $this->assertGreaterThan(0, $findingId);
        $ids = static fn (array $findings): array => array_map(static fn (array $f): int => $f['id'], $findings);
        $audit = new Audit();
        $this->assertTrue($audit->getFromDB($auditId));
        $this->assertStringContainsString('Constat 1481i', Audit::renderReport($audit));
        $this->assertArrayHasKey($findingId, AuditChecklist::auditFindings($auditId));
        $this->assertContains(8, self::searchIds());

        // Audits et droit commun, sans la rubrique : l'audit reste, ses constats disparaissent.
        $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT] = 0;
        $this->assertTrue((bool) Audit::canView());
        $this->assertStringNotContainsString('Constat 1481i', Audit::renderReport($audit));
        // L'espace de l'auditeur externe garde ses constats : il dépend de son accès à l'audit.
        $this->assertContains($findingId, $ids(Audit::getFindings($auditId)));
        $this->assertSame([], AuditChecklist::auditFindings($auditId));
        $this->assertNotContains(8, self::searchIds());
    }
}
