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

use GlpiPlugin\Grcmanager\Install\InitialRights;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\StandardRightsTables;
use GlpiPlugin\Grcmanager\StandardRights;
use ProfileRight;

/**
 * Issue #1717 : à leur création, les droits du plugin vont au profil d'id 4 (même renommé) et au
 * profil actif de la personne qui installe, session comprise ; une mise à jour ne réécrit jamais un
 * droit qui existe déjà. Assertions sur les valeurs des droits seulement.
 */
final class InitialRightsTest extends GrcmanagerIntegrationTestCase
{
    private const ADMIN_PROFILE    = 3;
    private const OBSERVER_PROFILE = 2;

    private const MAIN_RIGHTS = [
        Installer::RIGHT_NAME,
        Installer::SENSITIVE_RIGHT,
        Installer::CONTINUITY_RIGHT,
        Installer::GDPR_RIGHT,
        Installer::SECURITY_INCIDENT_RIGHT,
        Installer::SECURITY_INCIDENT_RULE_RIGHT,
    ];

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
        // Ces tests suppriment puis recréent des droits dans une transaction annulée : le cache des
        // droits possibles de GLPI, calculé pendant le test, est vidé pour que les tests suivants le
        // relisent dans la base restaurée (sinon la matrice des profils tente de recréer un droit
        // présent : « Duplicate entry » dans SecureDevelopmentTest en CI).
        ProfileRight::cleanAllPossibleRights();
    }

    /** @return array<int, int> profiles_id => rights */
    private static function rightsOf(string $right): array
    {
        global $DB;
        $rights = [];
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => $right]]) as $row) {
            $rights[(int) $row['profiles_id']] = (int) $row['rights'];
        }
        return $rights;
    }

    /** Base où le plugin n'a jamais été installé, pour ces droits (annulé après le test). */
    private static function forget(array $rights): void
    {
        global $DB;
        $DB->delete('glpi_profilerights', ['name' => $rights]);
    }

    public function testFirstInstallFromTheInterfaceGrantsSuperAdminAndTheInstallerOnly(): void
    {
        self::forget(self::MAIN_RIGHTS);
        $_SESSION['glpiactiveprofile']['id'] = self::ADMIN_PROFILE;

        InitialRights::installMainRights();

        $main = self::rightsOf(Installer::RIGHT_NAME);
        $this->assertSame($main[InitialRights::SUPER_ADMIN_PROFILE], $main[self::ADMIN_PROFILE]);
        $this->assertSame(ALLSTANDARDRIGHT, $main[self::ADMIN_PROFILE] & ALLSTANDARDRIGHT);
        $this->assertSame(READNOTE | UPDATENOTE, $main[self::ADMIN_PROFILE] & (READNOTE | UPDATENOTE));
        foreach (self::MAIN_RIGHTS as $right) {
            $rights = self::rightsOf($right);
            $this->assertGreaterThan(0, $rights[InitialRights::SUPER_ADMIN_PROFILE], $right);
            $this->assertSame($rights[InitialRights::SUPER_ADMIN_PROFILE], $rights[self::ADMIN_PROFILE], $right);
            $this->assertSame(0, $rights[self::OBSERVER_PROFILE], $right . ' : les autres profils restent sans droit.');
            $session = $_SESSION['glpiactiveprofile'][$right];
            $this->assertSame($rights[self::ADMIN_PROFILE], $session, $right . ' : session à jour.');
        }
    }

    public function testCommandLineInstallWithoutSessionGrantsSuperAdminOnly(): void
    {
        self::forget(self::MAIN_RIGHTS);
        unset($_SESSION['glpiactiveprofile']['id']);

        InitialRights::installMainRights();

        foreach (self::MAIN_RIGHTS as $right) {
            $rights = self::rightsOf($right);
            $this->assertGreaterThan(0, $rights[InitialRights::SUPER_ADMIN_PROFILE], $right);
            $this->assertSame(0, $rights[self::ADMIN_PROFILE], $right);
        }
    }

    public function testARenamedSuperAdminProfileStillGetsTheRights(): void
    {
        global $DB;
        self::forget(self::MAIN_RIGHTS);
        unset($_SESSION['glpiactiveprofile']['id']);
        $DB->update(
            'glpi_profiles',
            ['name' => 'Administration generale 1717'],
            ['id' => InitialRights::SUPER_ADMIN_PROFILE]
        );

        InitialRights::installMainRights();

        $this->assertGreaterThan(0, self::rightsOf(Installer::RIGHT_NAME)[InitialRights::SUPER_ADMIN_PROFILE]);
    }

    public function testAnUpdateKeepsTheRightsAlreadySetEvenARestrictedSuperAdmin(): void
    {
        global $DB;
        $restricted = [InitialRights::SUPER_ADMIN_PROFILE => READ, self::ADMIN_PROFILE => 0];
        foreach ($restricted as $profile => $value) {
            $where = ['name' => self::MAIN_RIGHTS, 'profiles_id' => $profile];
            $DB->update('glpi_profilerights', ['rights' => $value], $where);
        }
        $before = array_map(self::rightsOf(...), self::MAIN_RIGHTS);
        $_SESSION['glpiactiveprofile']['id'] = self::ADMIN_PROFILE;

        InitialRights::installMainRights();

        $this->assertSame($before, array_map(self::rightsOf(...), self::MAIN_RIGHTS));
        $this->assertSame(READ, self::rightsOf(Installer::RIGHT_NAME)[InitialRights::SUPER_ADMIN_PROFILE]);
    }

    public function testANewStandardRightGoesToSuperAdminAndTheInstaller(): void
    {
        $right = StandardRights::names()[0];
        self::forget([$right]);
        $_SESSION['glpiactiveprofile']['id'] = self::ADMIN_PROFILE;

        StandardRightsTables::create($right);

        $rights = self::rightsOf($right);
        $this->assertSame(READ, $rights[InitialRights::SUPER_ADMIN_PROFILE]);
        $this->assertSame(READ, $rights[self::ADMIN_PROFILE]);
        $this->assertSame(READ, $_SESSION['glpiactiveprofile'][$right]);
    }
}
