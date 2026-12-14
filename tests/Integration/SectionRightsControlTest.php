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
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlBlocker;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\CoverageRule;
use GlpiPlugin\Grcmanager\DoraArrangement;
use GlpiPlugin\Grcmanager\DoraFunction;
use GlpiPlugin\Grcmanager\DoraProvider;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\EvidencePack;
use GlpiPlugin\Grcmanager\EvidenceSource;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Navigation\Section\ControlSection;
use GlpiPlugin\Grcmanager\OscalExport;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\SoaScoping;
use GlpiPlugin\Grcmanager\SoaVersion;
use GlpiPlugin\Grcmanager\Waiver;
use Profile;
use ProfileRight;

/**
 * Issue #1481 : droit de la rubrique « Mesures de sécurité (SoA) ». À sa création, chaque profil
 * reçoit la valeur de son droit commun du SMSI, que ces écrans exigeaient : ni perte ni gain d'accès.
 * Ensuite, la SoA, les tests et blocages des mesures, les dérogations, les preuves des mesures et le
 * registre DORA ne suivent plus que ce droit, cartes du tableau de bord comprises.
 */
final class SectionRightsControlTest extends GrcmanagerIntegrationTestCase
{
    /** Classes déclarant le droit de la rubrique. */
    private const SECTION = [
        Control::class, SoaScoping::class, ControlBlocker::class, ControlTest::class, SoaVersion::class,
        Waiver::class, Evidence::class, EvidencePack::class, CoverageRule::class, EvidenceSource::class,
        DoraArrangement::class, DoraFunction::class, DoraProvider::class,
    ];

    /** Cartes de la rubrique. */
    private const CONTROL_CARDS = [
        'soaReviewedCount', 'soaByApplicability', 'evidencesToRenewCount', 'overdueControlTests',
    ];

    /** @var array<string, mixed>|null */
    private ?array $profileBackup = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBackup = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profileBackup;
        parent::tearDown();
    }

    /**
     * Lecture, création, modification, corbeille et suppression permises sur chaque classe, et cartes.
     *
     * @return array<string, list<bool>>
     */
    private static function snapshot(): array
    {
        $grid = [];
        foreach (self::SECTION as $class) {
            $grid[$class] = [];
            foreach (['canView', 'canCreate', 'canUpdate', 'canDelete', 'canPurge'] as $method) {
                if (method_exists($class, $method)) {
                    $grid[$class][] = (bool) $class::$method();
                }
            }
        }
        $grid['cards'] = array_map(SecuredDashboardCards::canShow(...), self::CONTROL_CARDS);

        return $grid;
    }

    private static function useProfile(int $profileId, ?string $overrideControl = null): void
    {
        $rights = array_map('intval', ProfileRight::getProfileRights($profileId));
        if ($overrideControl !== null) {
            $rights[SectionRights::CONTROL] = $rights[$overrideControl] ?? 0;
        }
        $_SESSION['glpiactiveprofile'] = ['id' => $profileId, 'interface' => 'central'] + $rights;
    }

    public function testMigrationCopiesTheCommonRightOfEveryProfile(): void
    {
        global $DB;

        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::CONTROL));
        $values = [READ, READ | UPDATE, ALLSTANDARDRIGHT, 0, READ | CREATE | PURGE];
        $created = [];
        foreach ($values as $value) {
            $id = (int) (new Profile())->add([
                'name' => 'Mesures 1481 ' . $value . ' ' . mt_rand(), 'interface' => 'central',
            ]);
            $this->assertGreaterThan(0, $id);
            ProfileRight::updateProfileRights($id, [Installer::RIGHT_NAME => $value]);
            $created[$id] = $value;
        }
        $DB->delete('glpi_profilerights', ['name' => SectionRights::CONTROL]);

        // Accès d'avant : ceux que donnait le droit commun.
        $expected = [];
        foreach (array_keys($created) as $id) {
            self::useProfile($id, Installer::RIGHT_NAME);
            $expected[$id] = self::snapshot();
        }

        SectionRightsTables::migrate(new \Migration('1.0.0'));
        SectionRightsTables::migrate(new \Migration('1.0.0'));

        foreach ($created as $id => $value) {
            $stored = $DB->request([
                'SELECT' => ['rights'],
                'FROM'   => 'glpi_profilerights',
                'WHERE'  => ['profiles_id' => $id, 'name' => SectionRights::CONTROL],
            ])->current();
            $this->assertSame($value & ALLSTANDARDRIGHT, (int) ($stored['rights'] ?? -1));
            self::useProfile($id);
            $this->assertSame($expected[$id], self::snapshot(), 'profile value ' . $value);
        }
    }

    public function testControlsFollowOnlyTheirSectionRight(): void
    {
        $this->assertSame(SectionRights::CONTROL, ControlSection::right());
        $this->assertSame(SectionRights::CONTROL, OscalExport::RIGHTNAME);
        foreach (self::SECTION as $class) {
            $this->assertSame(SectionRights::CONTROL, $class::RIGHTNAME, $class);
        }

        $_SESSION['glpiactiveprofile'] = ['interface' => 'central', SectionRights::CONTROL => READ | UPDATE];
        $this->assertTrue((bool) Control::canView());
        $this->assertTrue(SoaScoping::canDecide());
        $this->assertTrue(EvidencePack::canGenerate());
        $this->assertFalse((bool) Waiver::canCreate());
        $this->assertFalse((bool) Audit::canView());
        $this->assertFalse((bool) Policy::canView());
        $this->assertTrue(SectionRights::can(SectionRights::CONTROL, UPDATE));
        $this->assertFalse(SectionRights::can(SectionRights::CONTROL, PURGE));
        foreach (self::CONTROL_CARDS as $card) {
            $this->assertTrue(SecuredDashboardCards::canShow($card), $card);
        }
        $_SESSION['glpiID'] ??= 2;
        $this->assertIsArray(MySpace::getMenuContent());

        // Droit commun complet, sans la rubrique : plus rien des mesures.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', Installer::RIGHT_NAME => ALLSTANDARDRIGHT, SectionRights::CONTROL => 0,
        ];
        foreach (self::SECTION as $class) {
            $this->assertFalse((bool) $class::canView(), $class);
        }
        foreach (self::CONTROL_CARDS as $card) {
            $this->assertFalse(SecuredDashboardCards::canShow($card), $card);
        }
        $this->assertFalse(SectionRights::can(SectionRights::CONTROL));
        $this->assertTrue(SecuredDashboardCards::isControlCard('soaImplementationByType'));
        $this->assertTrue(SecuredDashboardCards::isControlCard('complianceByFramework'));
        $this->assertFalse(SecuredDashboardCards::isControlCard('auditsByStatus'));
    }

    public function testGuardChecksTheItemWhenGiven(): void
    {
        $rows = (new Control())->find([], [], 1);
        $this->assertNotEmpty($rows);
        $control = new Control();
        $this->assertTrue($control->getFromDB((int) array_key_first($rows)));
        $this->assertTrue(SectionRights::can(SectionRights::CONTROL, READ, $control));
        $_SESSION['glpiactiveprofile'][SectionRights::CONTROL] = 0;
        $this->assertFalse(SectionRights::can(SectionRights::CONTROL, READ, $control));
    }
}
