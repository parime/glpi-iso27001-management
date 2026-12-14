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

use GlpiPlugin\Grcmanager\CertificationReadiness;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\Dashboard;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Maturity;
use GlpiPlugin\Grcmanager\MaturityCampaign;
use GlpiPlugin\Grcmanager\Nis2Readiness;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;

/**
 * Issue #1481 : rubrique « Pilotage ». Ses pages suivent un droit repris du droit commun ; la page
 * du tableau de bord s'ouvre à tout profil qui a une rubrique, avec les seules cartes de ses
 * rubriques, ou un message quand aucune carte ne lui est permise.
 */
final class SectionRightsPilotageTest extends GrcmanagerIntegrationTestCase
{
    use SectionRightMigrationChecks;

    private const PAGES = [
        Maturity::class, MaturityCampaign::class, ComplianceEvent::class, ConsistencyCheck::class,
        CertificationReadiness::class, Nis2Readiness::class,
    ];

    private const CARDS = [
        'maturityScore', 'ismsConsistencyGaps', 'certificationReadinessScore', 'upcomingComplianceDeadlines',
    ];

    /** @var array<string, mixed>|null */
    private ?array $openedProfile = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openedProfile = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->openedProfile;
        parent::tearDown();
    }

    /** @return array<string, bool> */
    private static function steering(): array
    {
        $seen = ['dashboard' => Dashboard::canView()];
        foreach (self::PAGES as $page) {
            $seen[$page] = (bool) $page::canView();
        }
        foreach (self::CARDS as $card) {
            $seen[$card] = SecuredDashboardCards::canShow($card);
        }

        return $seen;
    }

    /** @param array<string, int> $rights */
    private static function only(array $rights): void
    {
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central', 'dashboard' => READ] + $rights;
    }

    public function testEveryProfileKeepsItsSteeringAccess(): void
    {
        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::PILOTAGE));
        $this->assertMigrationKeepsAccess(SectionRights::PILOTAGE, self::steering(...));
    }

    public function testTheSteeringPagesFollowTheirOwnRight(): void
    {
        foreach (self::PAGES as $page) {
            $this->assertSame(SectionRights::PILOTAGE, $page::RIGHTNAME, $page);
        }
        self::only([SectionRights::PILOTAGE => READ]);
        $this->assertTrue((bool) Maturity::canView());
        $this->assertTrue(SecuredDashboardCards::canShow('maturityScore'));
        $this->assertFalse(SecuredDashboardCards::canShow('obligationsByType'), 'Obligations : organisation.');

        self::only([Installer::RIGHT_NAME => ALLSTANDARDRIGHT, SectionRights::PILOTAGE => 0]);
        $this->assertFalse((bool) Maturity::canView());
        $this->assertFalse(SecuredDashboardCards::canShow('maturityScore'));
    }

    public function testTheDashboardShowsOnlyTheCardsOfTheProfileSections(): void
    {
        self::only([]);
        $this->assertFalse(Dashboard::canView(), 'Sans aucune rubrique, pas de tableau de bord.');

        // Une seule rubrique : la page s'ouvre, avec les seules cartes de cette rubrique.
        self::only([SectionRights::PEOPLE => READ, 'user' => READ]);
        $this->assertTrue(Dashboard::canView());
        $cards = Dashboard::visibleCards(DefaultDashboardService::KEY);
        $this->assertContains('grcmanager_training_completion_rate', $cards);
        $this->assertNotContains('grcmanager_soa_reviewed', $cards);
        $this->assertNotContains('grcmanager_open_risks', $cards);
        $this->assertSame([], array_filter($cards, static fn (string $card): bool => !str_contains($card, 'training')));

        // Une rubrique sans carte sur ce tableau de bord : la page affiche un message.
        self::only([SectionRights::REGULATION => READ]);
        $this->assertTrue(Dashboard::canView());
        $this->assertSame([], Dashboard::visibleCards(DefaultDashboardService::KEY));
        $this->assertSame([], Dashboard::visibleCards('grcmanager-no-such-dashboard'));
    }
}
