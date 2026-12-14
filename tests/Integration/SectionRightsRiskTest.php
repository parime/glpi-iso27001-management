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

use GlpiPlugin\Grcmanager\CausalLink;
use GlpiPlugin\Grcmanager\EbiosStudy;
use GlpiPlugin\Grcmanager\ImpactAnalysis;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\LossEvent;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Navigation\Section\RiskAnalysisSection;
use GlpiPlugin\Grcmanager\Navigation\Section\RiskSection;
use GlpiPlugin\Grcmanager\ReportedRisk;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\RiskProfiles;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use Profile;
use ProfileRight;

/**
 * Issue #1481 : droit de la rubrique « Risques » (et « Analyses de risques »). Il reprend, à sa
 * création, le droit des registres sensibles que ces écrans exigeaient : aucun profil ne gagne ni ne
 * perd un accès aux risques à la mise à jour.
 */
final class SectionRightsRiskTest extends GrcmanagerIntegrationTestCase
{
    /** Droit commun et droit des registres sensibles d'avant la mise à jour, par profil. */
    private const VALUES = [
        'commun-seul'   => [ALLSTANDARDRIGHT, 0],
        'sensible-seul' => [0, ALLSTANDARDRIGHT],
        'lecteur'       => [READ, READ],
        'mixte'         => [ALLSTANDARDRIGHT, READ | UPDATE],
        'sans-droit'    => [0, 0],
    ];

    /** Écrans qui passent du droit des registres sensibles au droit de la rubrique. */
    private const RISK_CLASSES = [
        Risk::class, ReportedRisk::class, RiskAppetite::class, RiskIndicator::class, RiskTreatmentAction::class,
        CausalLink::class, EbiosStudy::class, ImpactAnalysis::class, LossEvent::class,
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
            'name' => $name . '-1481-' . mt_rand(100000, 999999), 'interface' => 'central',
        ]);
        $this->assertGreaterThan(0, $id);
        ProfileRight::updateProfileRights($id, [
            Installer::RIGHT_NAME      => $general,
            Installer::SENSITIVE_RIGHT => $sensitive,
        ]);

        return $id;
    }

    private function right(int $profileId, string $right): ?int
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => 'glpi_profilerights',
            'WHERE' => ['profiles_id' => $profileId, 'name' => $right],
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
            // Page sans objet (analyse d'impact) : seulement les actions qu'elle déclare.
            if (method_exists($class, $method)) {
                $access[$action] = (bool) $class::$method();
            }
        }

        return $access;
    }

    private function beforeTheUpgrade(): void
    {
        global $DB;

        $DB->delete('glpi_profilerights', ['name' => SectionRights::RISK]);
    }

    public function testEveryProfileKeepsExactlyItsAccessToTheRisks(): void
    {
        $this->assertSame(Installer::SENSITIVE_RIGHT, SectionRights::source(SectionRights::RISK));
        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::PEOPLE));
        $profiles = [];
        foreach (self::VALUES as $name => [$general, $sensitive]) {
            $profiles[$name] = $this->profile($name, $general, $sensitive);
        }
        $this->beforeTheUpgrade();

        // Avant la mise à jour, ces écrans suivaient le droit des registres sensibles.
        $before = [];
        foreach ($profiles as $name => $id) {
            $this->sessionOf($id);
            $_SESSION['glpiactiveprofile'][SectionRights::RISK]
                = (int) ($_SESSION['glpiactiveprofile'][Installer::SENSITIVE_RIGHT] ?? 0);
            foreach (self::RISK_CLASSES as $class) {
                $before[$name][$class] = self::access($class);
            }
        }

        SectionRightsTables::migrate(new \Migration('1.0.0'));

        foreach ($profiles as $name => $id) {
            $this->assertSame(self::VALUES[$name][1], $this->right($id, SectionRights::RISK), $name);
            $this->sessionOf($id);
            foreach (self::RISK_CLASSES as $class) {
                $this->assertSame($before[$name][$class], self::access($class), $name . ' : ' . $class);
            }
        }
        // Témoins : le droit commun seul n'ouvre pas les risques, le droit sensible seul les ouvre.
        $this->sessionOf($profiles['commun-seul']);
        $this->assertFalse((bool) Risk::canView());
        $this->sessionOf($profiles['sensible-seul']);
        $this->assertTrue((bool) Risk::canPurge());
        $this->sessionOf($profiles['mixte']);
        $this->assertTrue((bool) Risk::canUpdate());
        $this->assertFalse((bool) Risk::canCreate());
    }

    public function testWithoutTheSensitiveRightTheGeneralRightIsCopied(): void
    {
        global $DB;

        $id = $this->profile('ancien', READ | UPDATE, 0);
        $this->beforeTheUpgrade();
        // Mise à jour d'une version où les risques suivaient encore le droit commun.
        $DB->delete('glpi_profilerights', ['name' => Installer::SENSITIVE_RIGHT]);

        SectionRightsTables::create(SectionRights::RISK);

        $this->assertSame(READ | UPDATE, $this->right($id, SectionRights::RISK));
    }

    public function testTheMigrationKeepsTheAdministratorChoice(): void
    {
        $id = $this->profile('choix', 0, ALLSTANDARDRIGHT);
        $this->beforeTheUpgrade();
        SectionRightsTables::migrate(new \Migration('1.0.0'));
        ProfileRight::updateProfileRights($id, [SectionRights::RISK => READ]);

        SectionRightsTables::migrate(new \Migration('1.0.0'));

        $this->assertSame(READ, $this->right($id, SectionRights::RISK));
    }

    public function testTheRiskSectionsFollowTheirOwnRightOnly(): void
    {
        $this->assertSame(SectionRights::RISK, RiskSection::right());
        $this->assertSame(SectionRights::RISK, RiskAnalysisSection::right());
        $this->assertContains(SectionRights::RISK, SectionRights::names());
        $this->assertArrayHasKey(SectionRights::RISK, SectionRights::all());

        // Droit de la rubrique seul : risques et cartes des risques, rien d'autre du plugin.
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central', SectionRights::RISK => READ];
        foreach (self::RISK_CLASSES as $class) {
            $this->assertTrue((bool) $class::canView(), $class);
        }
        $this->assertFalse((bool) Risk::canCreate());
        $this->assertTrue(SecuredDashboardCards::canShow('openRisksCount'));
        $this->assertTrue(SecuredDashboardCards::canShow('overdueTreatmentActionsCount'));
        $this->assertTrue(SecuredDashboardCards::canShow('riskIndicatorsRedCount'));
        $this->assertFalse(SecuredDashboardCards::canShow('supplierRisksByLevel'));
        $this->assertFalse(SecuredDashboardCards::canShow('soaReviewedCount'));
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\SupplierRisk::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\ParkVulnerability::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Control::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Training::canView());
        $_SESSION['glpiID'] ??= 2;
        $this->assertIsArray(MySpace::getMenuContent());

        // Droit commun et registres sensibles sans celui de la rubrique : plus aucun risque.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central',
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, Installer::SENSITIVE_RIGHT => ALLSTANDARDRIGHT,
            // Issue #1481 : les mesures de sécurité ont leur propre droit.
            SectionRights::CONTROL => ALLSTANDARDRIGHT,
            SectionRights::SUPPLIER => ALLSTANDARDRIGHT, SectionRights::RISK => 0,
        ];
        foreach (self::RISK_CLASSES as $class) {
            $this->assertFalse((bool) $class::canView(), $class);
        }
        $this->assertFalse(SecuredDashboardCards::canShow('openRisksCount'));
        $this->assertFalse(SecuredDashboardCards::canShow('overdueTreatmentActionsCount'));
        $this->assertFalse(SecuredDashboardCards::canShow('monthlyTrend'));
        $this->assertSame(0, SecuredDashboardCards::openRisksCount()['number']);
        $this->assertTrue(SecuredDashboardCards::canShow('supplierRisksByLevel'));
        $this->assertTrue((bool) \GlpiPlugin\Grcmanager\SupplierRisk::canView());
        $this->assertTrue((bool) \GlpiPlugin\Grcmanager\Control::canView());
    }

    public function testReadyMadeRiskProfilesUseTheRightOfTheSection(): void
    {
        foreach (RiskProfiles::KEYS as $key) {
            $rights = RiskProfiles::rights($key);
            $this->assertArrayHasKey(SectionRights::RISK, $rights, $key);
            $this->assertArrayNotHasKey(Installer::SENSITIVE_RIGHT, $rights, $key);
            // Une ligne par droit du plugin, et la mention « rien d'autre ».
            $this->assertCount(3, RiskProfiles::rightsSummary($key), $key);
        }
        $this->assertSame(ALLSTANDARDRIGHT, RiskProfiles::rights('risk_manager')[SectionRights::RISK]);
        $this->assertSame(READ, RiskProfiles::rights('internal_audit')[SectionRights::RISK]);
    }
}
