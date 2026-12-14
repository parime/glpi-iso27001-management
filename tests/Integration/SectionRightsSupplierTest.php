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

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Navigation\Section\SupplierSecuritySection;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\SupplierEvaluation;
use GlpiPlugin\Grcmanager\SupplierPosture;
use GlpiPlugin\Grcmanager\SupplierQuestionnaireTemplate;
use GlpiPlugin\Grcmanager\SupplierReport;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\SupplierSecurityTab;
use Profile;
use ProfileRight;

/**
 * Issue #1481 : droit de la rubrique « Sécurité des fournisseurs ». Il reprend, à sa création, le
 * droit des registres sensibles que ces écrans exigeaient : aucun profil ne gagne ni ne perd un accès
 * aux fournisseurs à la mise à jour.
 */
final class SectionRightsSupplierTest extends GrcmanagerIntegrationTestCase
{
    /** Droit commun et droit des registres sensibles d'avant la mise à jour, par profil. */
    private const VALUES = [
        'commun-seul'   => [ALLSTANDARDRIGHT, 0],
        'sensible-seul' => [0, ALLSTANDARDRIGHT],
        'lecteur'       => [READ, READ],
        'mixte'         => [ALLSTANDARDRIGHT, READ | CREATE],
    ];

    /** Écrans de la rubrique, qui suivent le droit du registre des risques fournisseurs. */
    private const SUPPLIER_CLASSES = [
        SupplierRisk::class, SupplierEvaluation::class, SupplierPosture::class,
        SupplierQuestionnaireTemplate::class, SupplierReport::class,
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
            'name' => $name . '-1481f-' . mt_rand(100000, 999999), 'interface' => 'central',
        ]);
        $this->assertGreaterThan(0, $id);
        ProfileRight::updateProfileRights($id, [
            Installer::RIGHT_NAME      => $general,
            Installer::SENSITIVE_RIGHT => $sensitive,
        ]);

        return $id;
    }

    private function supplierRight(int $profileId): ?int
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => 'glpi_profilerights',
            'WHERE' => ['profiles_id' => $profileId, 'name' => SectionRights::SUPPLIER],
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

    public function testEveryProfileKeepsExactlyItsAccessToTheSuppliers(): void
    {
        global $DB;

        $this->assertSame(Installer::SENSITIVE_RIGHT, SectionRights::source(SectionRights::SUPPLIER));
        $profiles = [];
        foreach (self::VALUES as $name => [$general, $sensitive]) {
            $profiles[$name] = $this->profile($name, $general, $sensitive);
        }
        $DB->delete('glpi_profilerights', ['name' => SectionRights::SUPPLIER]);

        $before = [];
        foreach ($profiles as $name => $id) {
            $this->sessionOf($id);
            $_SESSION['glpiactiveprofile'][SectionRights::SUPPLIER]
                = (int) ($_SESSION['glpiactiveprofile'][Installer::SENSITIVE_RIGHT] ?? 0);
            foreach (self::SUPPLIER_CLASSES as $class) {
                $before[$name][$class] = self::access($class);
            }
        }

        SectionRightsTables::migrate(new \Migration('1.0.0'));

        foreach ($profiles as $name => $id) {
            $this->assertSame(self::VALUES[$name][1], $this->supplierRight($id), $name);
            $this->sessionOf($id);
            foreach (self::SUPPLIER_CLASSES as $class) {
                $this->assertSame($before[$name][$class], self::access($class), $name . ' : ' . $class);
            }
        }
    }

    public function testTheSupplierSectionFollowsItsOwnRightOnly(): void
    {
        $this->assertSame(SectionRights::SUPPLIER, SupplierSecuritySection::right());
        foreach (self::SUPPLIER_CLASSES as $class) {
            $this->assertSame(SectionRights::SUPPLIER, constant($class . '::RIGHTNAME'), $class);
        }
        $this->assertArrayHasKey(SectionRights::SUPPLIER, SectionRights::all());

        // Droit de la rubrique seul : fournisseurs et leurs cartes, rien d'autre du plugin.
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central', SectionRights::SUPPLIER => READ];
        foreach (self::SUPPLIER_CLASSES as $class) {
            $this->assertTrue((bool) $class::canView(), $class);
        }
        $this->assertTrue(SupplierSecurityTab::canView());
        $this->assertTrue(SecuredDashboardCards::canShow('supplierRisksByLevel'));
        $this->assertTrue(SecuredDashboardCards::canShow('criticalSuppliersWithoutAssessment'));
        $this->assertFalse(SecuredDashboardCards::canShow('openRisksCount'));
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Risk::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\ParkVulnerability::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Control::canView());
        $_SESSION['glpiID'] ??= 2;
        $this->assertIsArray(MySpace::getMenuContent());

        // Tous les autres droits du plugin sans celui de la rubrique : plus aucun fournisseur.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central',
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, Installer::SENSITIVE_RIGHT => ALLSTANDARDRIGHT,
            SectionRights::RISK => ALLSTANDARDRIGHT, SectionRights::SUPPLIER => 0,
        ];
        foreach (self::SUPPLIER_CLASSES as $class) {
            $this->assertFalse((bool) $class::canView(), $class);
        }
        $this->assertFalse(SecuredDashboardCards::canShow('supplierRisksByLevel'));
        $this->assertFalse(SecuredDashboardCards::canShow('supplierQuestionnaireAverage'));
        $this->assertSame(0, SecuredDashboardCards::suppliersWithHighRiskCount()['number']);
        $this->assertTrue(SecuredDashboardCards::canShow('openRisksCount'));
    }
}
