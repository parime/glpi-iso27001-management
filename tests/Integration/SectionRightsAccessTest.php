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

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AccountHygiene;
use GlpiPlugin\Grcmanager\AdSecurityAudit;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\MfaCoverage;
use GlpiPlugin\Grcmanager\Navigation\Section\AccessReviewSection;
use GlpiPlugin\Grcmanager\PeriodicReview;
use GlpiPlugin\Grcmanager\PrivilegedVault;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\ShareAccess;

/**
 * Issue #1481 : droit de la rubrique « Accès et comptes ». Repris du droit commun à sa création ;
 * ensuite, les revues des accès et des comptes ne suivent plus que lui (avec, comme avant, la lecture
 * des utilisateurs pour les comptes et le registre sensible pour les partages).
 */
final class SectionRightsAccessTest extends GrcmanagerIntegrationTestCase
{
    use SectionRightMigrationChecks;

    private const OWN = [
        AccessReview::class, PeriodicReview::class, AccountHygiene::class, MfaCoverage::class,
        ShareAccess::class, PrivilegedVault::class,
    ];

    private const CARDS = ['accessReviewProgress', 'accessReviewLateReviewers', 'periodicReviewsOverdue'];

    /** @var array<string, mixed>|null */
    private ?array $activeProfile = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->activeProfile = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->activeProfile;
        parent::tearDown();
    }

    /** @return array<string, list<bool>> */
    private static function accessGrid(): array
    {
        $grid = ['cards' => array_map(SecuredDashboardCards::canShow(...), self::CARDS)];
        foreach (self::OWN as $class) {
            $grid[$class] = [(bool) $class::canView(), (bool) $class::canUpdate()];
        }

        return $grid;
    }

    public function testEveryProfileKeepsItsAccessAfterTheMigration(): void
    {
        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::ACCESS));
        $this->assertMigrationKeepsAccess(SectionRights::ACCESS, self::accessGrid(...));
    }

    public function testAccountsFollowTheSectionRightOnly(): void
    {
        $this->assertSame(SectionRights::ACCESS, AccessReviewSection::right());
        foreach (self::OWN as $class) {
            $this->assertSame(SectionRights::ACCESS, $class::RIGHTNAME, $class);
        }
        $this->assertSame(Installer::SENSITIVE_RIGHT, AdSecurityAudit::RIGHTNAME);

        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', 'user' => READ, SectionRights::ACCESS => READ,
        ];
        foreach ([AccessReview::class, PeriodicReview::class, AccountHygiene::class, MfaCoverage::class] as $class) {
            $this->assertTrue((bool) $class::canView(), $class);
        }
        $this->assertFalse(ShareAccess::canView(), 'Le registre sensible reste exigé.');
        foreach (self::CARDS as $card) {
            $this->assertTrue(SecuredDashboardCards::canShow($card), $card);
        }
        $_SESSION['glpiID'] ??= 2;
        $this->assertIsArray(\GlpiPlugin\Grcmanager\MySpace::getMenuContent());

        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', 'user' => READ, Installer::RIGHT_NAME => ALLSTANDARDRIGHT,
            SectionRights::CONTROL => ALLSTANDARDRIGHT, SectionRights::ACCESS => 0,
        ];
        foreach (self::OWN as $class) {
            $this->assertFalse((bool) $class::canView(), $class);
        }
        foreach (self::CARDS as $card) {
            $this->assertFalse(SecuredDashboardCards::canShow($card), $card);
        }
        $this->assertTrue((bool) \GlpiPlugin\Grcmanager\Control::canView());
    }
}
