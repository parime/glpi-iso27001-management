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

use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Delegation;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\Navigation\Section\IsmsOrganisationSection;
use GlpiPlugin\Grcmanager\OfficialContact;
use GlpiPlugin\Grcmanager\OfficialContactNotification;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\ResponsibilityExport;
use GlpiPlugin\Grcmanager\ResponsibilityVersion;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\TrustCenter;
use GlpiPlugin\Grcmanager\TrustCenterItem;
use GlpiPlugin\Grcmanager\TrustCenterToken;
use GlpiPlugin\Grcmanager\WhistleblowReport;

/**
 * Issue #1481 : droit de la rubrique « Organisation du SMSI », repris du droit commun. Les contacts
 * officiels montrés dans la continuité et la crise suivent désormais ce droit ; les signalements
 * gardent leur droit dédié.
 */
final class SectionRightsOrganisationTest extends GrcmanagerIntegrationTestCase
{
    use SectionRightMigrationChecks;

    private const OWN = [
        ContextItem::class, IsmsRequirement::class, ResponsibilityActivity::class, ResponsibilityExport::class,
        Delegation::class, OfficialContactNotification::class, ComplianceObligation::class, TrustCenter::class,
        TrustCenterItem::class, TrustCenterToken::class,
    ];

    /** @var array<string, mixed>|null */
    private ?array $profileBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBefore = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profileBefore;
        parent::tearDown();
    }

    /** @return array<string, bool> lecture puis modification de chaque écran, et les pages sans classe propre */
    private static function organisationAccess(): array
    {
        $seen = [
            OfficialContact::class => (bool) OfficialContact::canView(),
            ResponsibilityVersion::class => (bool) ResponsibilityVersion::canView(),
        ];
        foreach (self::OWN as $class) {
            $seen[$class] = (bool) $class::canView();
            // Le journal des délégations est en lecture seule pour tous.
            if (is_subclass_of($class, \CommonDBTM::class) && $class !== Delegation::class) {
                $seen[$class . ' update'] = (bool) $class::canUpdate();
            }
        }

        return $seen;
    }

    public function testEveryProfileKeepsItsOrganisationAccess(): void
    {
        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::ORGANISATION));
        $this->assertMigrationKeepsAccess(SectionRights::ORGANISATION, self::organisationAccess(...));
    }

    public function testTheOrganisationFollowsItsOwnRight(): void
    {
        $this->assertSame(SectionRights::ORGANISATION, IsmsOrganisationSection::right());
        foreach (self::OWN as $class) {
            $this->assertSame(SectionRights::ORGANISATION, $class::RIGHTNAME, $class);
        }
        $this->assertNotSame(SectionRights::ORGANISATION, WhistleblowReport::RIGHTNAME);

        // Issue #1505 : avec l'accès au SMSI, la norme des données de test.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', SectionRights::ORGANISATION => ALLSTANDARDRIGHT, StandardRights::ISO27001 => READ,
        ];
        $this->assertSame([], array_keys(self::organisationAccess(), false, true));
        $this->assertFalse((bool) WhistleblowReport::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Policy::canView());

        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', Installer::RIGHT_NAME => ALLSTANDARDRIGHT, SectionRights::ORGANISATION => 0,
        ];
        $this->assertSame([], array_keys(self::organisationAccess(), true, true));
    }
}
