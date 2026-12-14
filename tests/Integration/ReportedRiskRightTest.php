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

use GlpiPlugin\Grcmanager\AuditorAccess;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\ReportedRiskTables;
use GlpiPlugin\Grcmanager\Profile as GrcProfile;
use Profile;
use ProfileRight;

/**
 * Issue #1511 : droit dédié au signalement de risques en libre-service.
 *
 * - créé une seule fois, avec lecture et création pour chaque profil existant, interface simplifiée
 *   comprise (la page était ouverte à toute session : personne ne perd l'accès) ;
 * - une mise à jour ne revient jamais sur le réglage de l'administrateur ;
 * - le droit reste dans la session d'un profil de l'interface simplifiée (GLPI retire les autres) ;
 * - l'onglet GRC Manager d'un profil simplifié ne propose que cette ligne ;
 * - l'entrée du menu simplifié suit le droit.
 * Aucun texte comparé : la CI tourne en anglais, l'instance de développement en français.
 */
final class ReportedRiskRightTest extends GrcmanagerIntegrationTestCase
{
    private function profile(string $interface): int
    {
        $id = (int) (new Profile())->add([
            'name' => 'Profil fictif 1511 ' . $interface . ' ' . mt_rand(100000, 999999), 'interface' => $interface,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @return array<int, int> droit de signalement de chaque profil */
    private function reportRights(): array
    {
        global $DB;

        $rights = [];
        $rows = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => Installer::REPORT_RISK_RIGHT]]);
        foreach ($rows as $row) {
            $rights[(int) $row['profiles_id']] = (int) $row['rights'];
        }

        return $rights;
    }

    /** Instance d'avant l'issue : le droit n'existe pas encore. */
    private function beforeTheUpgrade(): void
    {
        global $DB;

        $DB->delete('glpi_profilerights', ['name' => Installer::REPORT_RISK_RIGHT]);
        $this->assertSame([], $this->reportRights());
    }

    public function testEveryExistingProfileKeepsItsAccessWhenTheRightIsCreated(): void
    {
        global $DB;

        $central = $this->profile('central');
        $helpdesk = $this->profile('helpdesk');
        $this->beforeTheUpgrade();

        ReportedRiskTables::migrate(new \Migration('1.0.0'));

        $rights = $this->reportRights();
        $this->assertSame(READ | CREATE, $rights[$central] ?? null);
        $this->assertSame(READ | CREATE, $rights[$helpdesk] ?? null);
        $profiles = count(iterator_to_array($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_profiles']), false));
        $this->assertCount($profiles, $rights);
        $this->assertSame([READ | CREATE], array_values(array_unique($rights)));
    }

    public function testTheRightIsCreatedOnceAndKeepsTheAdministratorChoice(): void
    {
        $helpdesk = $this->profile('helpdesk');
        $this->beforeTheUpgrade();
        ReportedRiskTables::migrate(new \Migration('1.0.0'));

        ProfileRight::updateProfileRights($helpdesk, [Installer::REPORT_RISK_RIGHT => 0]);
        ReportedRiskTables::migrate(new \Migration('1.0.0'));

        $this->assertSame(0, $this->reportRights()[$helpdesk] ?? null);
    }

    public function testTheRightStaysInASimplifiedInterfaceSession(): void
    {
        $this->assertContains(Installer::REPORT_RISK_RIGHT, Profile::$helpdesk_rights);

        $helpdesk = $this->profile('helpdesk');
        ProfileRight::updateProfileRights($helpdesk, [Installer::REPORT_RISK_RIGHT => READ | CREATE]);
        $profile = new Profile();
        $this->assertTrue($profile->getFromDB($helpdesk));
        // Ce que GLPI fait à la connexion avant de remplir la session (Session::changeProfile()).
        $profile->cleanProfile();

        $this->assertSame(READ | CREATE, (int) ($profile->fields[Installer::REPORT_RISK_RIGHT] ?? 0));
        $this->assertArrayNotHasKey(Installer::RIGHT_NAME, $profile->fields);
    }

    public function testASimplifiedInterfaceProfileIsOfferedOnlyTheReportingRight(): void
    {
        $profile = new Profile();
        $this->assertTrue($profile->getFromDB($this->profile('helpdesk')));

        $this->assertNotSame('', (new GrcProfile())->getTabNameForItem($profile));
        ob_start();
        $shown = GrcProfile::displayTabContentForItem($profile);
        $html = (string) ob_get_clean();

        $this->assertTrue($shown);
        $this->assertStringContainsString('name="_' . Installer::REPORT_RISK_RIGHT . '[', $html);
        foreach ([Installer::RIGHT_NAME, Installer::SENSITIVE_RIGHT, Installer::GDPR_RIGHT] as $right) {
            $this->assertStringNotContainsString('name="_' . $right . '[', $html);
        }
        $this->assertSame(
            [Installer::REPORT_RISK_RIGHT],
            array_column(GrcProfile::getHelpdeskRightsMatrix(), 'field')
        );
    }

    public function testTheSimplifiedMenuEntryFollowsTheRight(): void
    {
        $saved = $_SESSION;
        // Compte fictif sans audit ni demande de preuves : seule l'entrée de signalement est en jeu.
        $_SESSION['glpiID'] = 999998;
        $_SESSION['glpiactiveprofile']['interface'] = 'helpdesk';
        try {
            $_SESSION['glpiactiveprofile'][Installer::REPORT_RISK_RIGHT] = READ | CREATE;
            $this->assertSame('/front/reportedrisk.mine.php', AuditorAccess::helpdeskMenuEntry());

            $_SESSION['glpiactiveprofile'][Installer::REPORT_RISK_RIGHT] = 0;
            $this->assertNull(AuditorAccess::helpdeskMenuEntry());
        } finally {
            $_SESSION = $saved;
        }
    }
}
