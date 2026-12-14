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
use GlpiPlugin\Grcmanager\CrisisMessageRecipient;
use GlpiPlugin\Grcmanager\CrisisMessageTemplate;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\SectionRights;
use Profile;
use ProfileRight;

/**
 * Issue #1600 : les modèles de messages de crise ont leur propre droit, repris du droit commun à la
 * mise à jour ; le droit commun, renommé, ne porte plus que les réglages et quelques écrans.
 */
final class CrisisTemplateRightTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedProfile = [];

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

    public function testUpgradeGivesEachProfileItsCommonRight(): void
    {
        global $DB;

        $values = ['gestion' => ALLSTANDARDRIGHT, 'lecture' => READ, 'aucun' => 0];
        $profiles = [];
        foreach ($values as $name => $common) {
            $id = (int) (new Profile())->add([
                'name' => "crise-1600-$name-" . mt_rand(1000, 9999), 'interface' => 'central',
            ]);
            ProfileRight::updateProfileRights($id, [Installer::RIGHT_NAME => $common]);
            $profiles[$id] = $common;
        }

        $DB->delete('glpi_profilerights', ['name' => SectionRights::CRISIS_TEMPLATE]);
        SectionRightsTables::create(SectionRights::CRISIS_TEMPLATE);

        foreach ($profiles as $id => $common) {
            $stored = ProfileRight::getProfileRights($id, [SectionRights::CRISIS_TEMPLATE]);
            $this->assertSame($common, (int) $stored[SectionRights::CRISIS_TEMPLATE], (string) $id);
        }
    }

    public function testTemplatesAndListsFollowTheirOwnRightOnly(): void
    {
        $this->assertSame(SectionRights::CRISIS_TEMPLATE, CrisisMessageTemplate::RIGHTNAME);
        $this->assertSame(SectionRights::CRISIS_TEMPLATE, CrisisMessageRecipient::RIGHTNAME);
        $this->assertContains(SectionRights::CRISIS_TEMPLATE, SectionRights::names());

        $_SESSION['glpiactiveprofile'] = ['interface' => 'central', SectionRights::CRISIS_TEMPLATE => READ];
        $this->assertTrue((bool) CrisisMessageTemplate::canView());
        $this->assertTrue((bool) CrisisMessageRecipient::canView());
        $this->assertFalse((bool) CrisisMessageTemplate::canCreate());

        // Le droit commun seul, même complet, n'ouvre plus la bibliothèque des modèles.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', Installer::RIGHT_NAME => ALLSTANDARDRIGHT, SectionRights::CRISIS_TEMPLATE => 0,
        ];
        $this->assertFalse((bool) CrisisMessageTemplate::canView());
    }

    public function testTheCommonRightIsNamedAfterWhatItStillCovers(): void
    {
        $this->assertSame(
            __('GRC plugin administration (settings)', 'grcmanager'),
            ActiveStandards::commonRightLabel()
        );
    }
}
