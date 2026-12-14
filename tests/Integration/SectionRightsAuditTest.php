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
use GlpiPlugin\Grcmanager\AuditEvidenceRequest;
use GlpiPlugin\Grcmanager\AuditProgramme;
use GlpiPlugin\Grcmanager\CertificationFinding;
use GlpiPlugin\Grcmanager\CertificationSampling;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Navigation\Section\AuditSection;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\StandardRights;
use Profile;
use ProfileRight;

/**
 * Issue #1481 : droit de la rubrique « Audits et preuves ». Il reprend, à sa création, le droit
 * commun du SMSI que ces écrans exigeaient : aucun profil ne gagne ni ne perd un accès aux audits
 * à la mise à jour.
 */
final class SectionRightsAuditTest extends GrcmanagerIntegrationTestCase
{
    /** Droit commun et droit des registres sensibles d'avant la mise à jour, par profil. */
    private const VALUES = [
        'commun-seul'   => [ALLSTANDARDRIGHT, 0],
        'sensible-seul' => [0, ALLSTANDARDRIGHT],
        'lecteur'       => [READ, READ],
        'mixte'         => [READ | CREATE, ALLSTANDARDRIGHT],
        'sans-droit'    => [0, 0],
    ];

    /** Écrans des audits, qui suivaient le droit commun du SMSI. */
    private const AUDIT_CLASSES = [
        Audit::class, AuditEvidenceRequest::class, AuditProgramme::class, CertificationSampling::class,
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
            'name' => $name . '-1481a-' . mt_rand(100000, 999999), 'interface' => 'central',
        ]);
        $this->assertGreaterThan(0, $id);
        ProfileRight::updateProfileRights($id, [
            Installer::RIGHT_NAME      => $general,
            Installer::SENSITIVE_RIGHT => $sensitive,
        ]);

        return $id;
    }

    private function auditRight(int $profileId): ?int
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => 'glpi_profilerights',
            'WHERE' => ['profiles_id' => $profileId, 'name' => SectionRights::AUDIT],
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

        return $access;
    }

    public function testEveryProfileKeepsExactlyItsAccessToTheAudits(): void
    {
        global $DB;

        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::AUDIT));
        $profiles = [];
        foreach (self::VALUES as $name => [$general, $sensitive]) {
            $profiles[$name] = $this->profile($name, $general, $sensitive);
        }
        $DB->delete('glpi_profilerights', ['name' => SectionRights::AUDIT]);

        $before = [];
        foreach ($profiles as $name => $id) {
            $this->sessionOf($id);
            $_SESSION['glpiactiveprofile'][SectionRights::AUDIT]
                = (int) ($_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] ?? 0);
            foreach (self::AUDIT_CLASSES as $class) {
                $before[$name][$class] = self::access($class);
            }
        }

        SectionRightsTables::migrate(new \Migration('1.0.0'));

        foreach ($profiles as $name => $id) {
            $this->assertSame(self::VALUES[$name][0] & ALLSTANDARDRIGHT, $this->auditRight($id), $name);
            $this->sessionOf($id);
            foreach (self::AUDIT_CLASSES as $class) {
                $this->assertSame($before[$name][$class], self::access($class), $name . ' : ' . $class);
            }
        }
    }

    public function testTheAuditSectionFollowsItsOwnRightOnly(): void
    {
        $this->assertSame(SectionRights::AUDIT, AuditSection::right());
        $classes = [Audit::class, AuditEvidenceRequest::class, AuditProgramme::class, CertificationFinding::class];
        foreach ($classes as $class) {
            $this->assertSame(SectionRights::AUDIT, constant($class . '::RIGHTNAME'), $class);
        }
        $this->assertArrayHasKey(SectionRights::AUDIT, SectionRights::all());

        // Droit des audits seul : audits et leur carte, rien d'autre du plugin.
        // Issue #1529 : avec l'accès au SMSI, la norme des données de test.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', SectionRights::AUDIT => READ, StandardRights::ISO27001 => READ,
        ];
        foreach (self::AUDIT_CLASSES as $class) {
            $this->assertTrue((bool) $class::canView(), $class);
        }
        $this->assertFalse((bool) Audit::canCreate());
        // Constats de certification : audits et non-conformités (rubrique « Amélioration ») ensemble.
        $this->assertFalse(CertificationFinding::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Evidence::canView());
        $this->assertTrue(SecuredDashboardCards::canShow('auditsByStatus'));
        $this->assertFalse(SecuredDashboardCards::canShow('evidencesToRenewCount'));
        $this->assertFalse(SecuredDashboardCards::canShow('soaReviewedCount'));
        $this->assertFalse(SecuredDashboardCards::canShow('openRisksCount'));
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Control::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Policy::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Training::canView());
        $_SESSION['glpiID'] ??= 2;
        $this->assertIsArray(MySpace::getMenuContent());
        // Qualification des auditeurs : l'état, sans le détail des formations (rubrique Personnel).
        foreach (AuditProgramme::competences([2]) as $competence) {
            $this->assertSame([], $competence['trainings']);
        }

        // Droit commun sans celui des audits : plus aucun audit, les preuves des mesures restent.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', StandardRights::ISO27001 => READ,
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, SectionRights::AUDIT => 0,
            // Issue #1481 : les mesures de sécurité ont leur propre droit.
            SectionRights::CONTROL => ALLSTANDARDRIGHT,
        ];
        foreach (self::AUDIT_CLASSES as $class) {
            $this->assertFalse((bool) $class::canView(), $class);
        }
        $this->assertFalse(SecuredDashboardCards::canShow('auditsByStatus'));
        $this->assertFalse(CertificationFinding::canView());
        $this->assertTrue(SecuredDashboardCards::canShow('evidencesToRenewCount'));
        $this->assertTrue(SecuredDashboardCards::canShow('soaReviewedCount'));
        $this->assertTrue((bool) \GlpiPlugin\Grcmanager\Control::canView());
    }
}
