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

/**
 * Onglet « GRC Manager » des profils : matrice des droits du plugin, protégée par le droit
 * « profile » du cœur et réservée aux profils en interface standard (interface simplifiée :
 * droit de signalement seul, issue #1511).
 */
final class ProfileRightsTabTest extends GrcmanagerIntegrationTestCase
{
    public function testTabShowsTheThreePluginRightsOnACentralProfile(): void
    {
        $profile = $this->profile('central');
        $tab = new \GlpiPlugin\Grcmanager\Profile();

        $this->assertNotSame('', $tab->getTabNameForItem($profile));

        ob_start();
        $shown = \GlpiPlugin\Grcmanager\Profile::displayTabContentForItem($profile);
        $html = (string) ob_get_clean();

        $this->assertTrue($shown);
        $rights = [
            Installer::RIGHT_NAME, Installer::CONTINUITY_RIGHT,
            Installer::SECURITY_INCIDENT_RIGHT, Installer::SECURITY_INCIDENT_RULE_RIGHT,
        ];
        foreach ($rights as $right) {
            $this->assertStringContainsString('name="_' . $right . '[', $html);
        }
        // Corbeille des dérogations et des incidents : la colonne doit exister pour le droit partagé.
        $this->assertStringContainsString('name="_' . Installer::RIGHT_NAME . '[' . DELETE . '_0]"', $html);
        // Issue #732 : droit dédié à la validation des bilans d'exercice, sur la continuité d'activité.
        $this->assertStringContainsString(
            'name="_' . Installer::CONTINUITY_RIGHT . '['
                . \GlpiPlugin\Grcmanager\CrisisExerciseReview::VALIDATE . '_0]"',
            $html
        );
    }

    /**
     * Issue #1511 : un profil de l'interface simplifiée a l'onglet, réduit au seul droit de
     * signalement (ReportedRiskRightTest) ; aucun autre droit du plugin ne lui est proposé.
     */
    public function testTabOffersOnlyTheReportingRightOnASimplifiedInterfaceProfile(): void
    {
        $profile = $this->profile('helpdesk');

        $this->assertNotSame('', (new \GlpiPlugin\Grcmanager\Profile())->getTabNameForItem($profile));
        ob_start();
        $shown = \GlpiPlugin\Grcmanager\Profile::displayTabContentForItem($profile);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('name="_' . Installer::REPORT_RISK_RIGHT . '[', $html);
        $this->assertStringNotContainsString('name="_' . Installer::RIGHT_NAME . '[', $html);
    }

    public function testTabIsHiddenWithoutTheCoreProfileRight(): void
    {
        $profile = $this->profile('central');
        $saved = $_SESSION['glpiactiveprofile']['profile'] ?? 0;
        $_SESSION['glpiactiveprofile']['profile'] = 0;
        try {
            $this->assertSame('', (new \GlpiPlugin\Grcmanager\Profile())->getTabNameForItem($profile));
            // ajax/common.tabs.php appelle directement le contenu : il doit refuser lui aussi.
            ob_start();
            $shown = \GlpiPlugin\Grcmanager\Profile::displayTabContentForItem($profile);
            $this->assertSame('', (string) ob_get_clean());
            $this->assertFalse($shown);
        } finally {
            $_SESSION['glpiactiveprofile']['profile'] = $saved;
        }
    }

    public function testTabIsHiddenWithoutAccessToThePlugin(): void
    {
        $profile = $this->profile('central');
        $saved = $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] ?? 0;
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = 0;
        try {
            $this->assertSame('', (new \GlpiPlugin\Grcmanager\Profile())->getTabNameForItem($profile));
            ob_start();
            $shown = \GlpiPlugin\Grcmanager\Profile::displayTabContentForItem($profile);
            $this->assertSame('', (string) ob_get_clean());
            $this->assertFalse($shown);
        } finally {
            $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = $saved;
        }
    }

    private function profile(string $interface): \Profile
    {
        $profile = new \Profile();
        $id = $profile->add(['name' => 'grcmanager-tab-' . $interface . '-' . mt_rand(), 'interface' => $interface]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($profile->getFromDB($id));

        return $profile;
    }
}
