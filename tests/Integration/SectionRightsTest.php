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

use GlpiPlugin\Grcmanager\Competence;
use GlpiPlugin\Grcmanager\CompetenceDeclaration;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\IsmsFunction;
use GlpiPlugin\Grcmanager\MantraAwareness;
use GlpiPlugin\Grcmanager\Navigation\Section\PeopleSection;
use GlpiPlugin\Grcmanager\PersonnelCompliance;
use GlpiPlugin\Grcmanager\PhishingCampaign;
use GlpiPlugin\Grcmanager\Profile as GrcProfile;
use GlpiPlugin\Grcmanager\ReleaseValidation;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\Training;
use Profile;
use ProfileRight;

/**
 * Issue #1478 : droits par rubrique. Migration (chaque profil existant garde exactement ses accès),
 * matrice des profils, et écrans de la rubrique « Personnes et sensibilisation » qui ne suivent
 * plus que leur propre droit. Données fictives ; aucun libellé comparé.
 */
final class SectionRightsTest extends GrcmanagerIntegrationTestCase
{
    /** Valeurs du droit commun d'avant la mise à jour, dont des bits propres au droit commun. */
    private const GENERAL_VALUES = [
        'sans-droit'  => 0,
        'lecteur'     => READ,
        'redacteur'   => READ | UPDATE | CREATE,
        'gestionnaire' => ALLSTANDARDRIGHT,
        'rssi'        => ALLSTANDARDRIGHT | READNOTE | UPDATENOTE | ReleaseValidation::DECIDE,
        'sans-lecture' => UPDATE | CREATE,
    ];

    /** Classes de la rubrique qui passent du droit commun au droit de la rubrique. */
    private const PEOPLE_CLASSES = [
        Training::class, PhishingCampaign::class, IsmsFunction::class, Competence::class,
        CompetenceDeclaration::class, PersonnelCompliance::class, MantraAwareness::class,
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

    private function profile(string $name, int $general): int
    {
        $id = (int) (new Profile())->add([
            'name' => $name . '-1478-' . mt_rand(100000, 999999), 'interface' => 'central',
        ]);
        $this->assertGreaterThan(0, $id);
        ProfileRight::updateProfileRights($id, [Installer::RIGHT_NAME => $general]);

        return $id;
    }

    /** @return array<int, int> droit $right de chaque profil, par profil */
    private function rights(string $right): array
    {
        global $DB;

        $rights = [];
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => $right]]) as $row) {
            $rights[(int) $row['profiles_id']] = (int) $row['rights'];
        }
        ksort($rights);

        return $rights;
    }

    /** Session du profil $id telle que GLPI la construit : tous ses droits, interface centrale. */
    private function sessionOf(int $id): void
    {
        // Lecture des utilisateurs en plus : la conformité du personnel et les déclarations l'exigent.
        $_SESSION['glpiactiveprofile'] = ['id' => $id, 'interface' => 'central']
            + array_map('intval', ProfileRight::getProfileRights($id));
        $_SESSION['glpiactiveprofile']['user'] = READ;
    }

    /**
     * Accès d'un écran de la rubrique, action par action.
     *
     * @return array<string, bool>
     */
    private static function access(string $class): array
    {
        return [
            'view'   => (bool) $class::canView(),
            'create' => (bool) $class::canCreate(),
            'update' => (bool) $class::canUpdate(),
            'delete' => (bool) $class::canDelete(),
            'purge'  => (bool) $class::canPurge(),
        ];
    }

    /** Instance d'avant l'issue : le droit de la rubrique n'existe pas encore. */
    private function beforeTheUpgrade(): void
    {
        global $DB;

        $DB->delete('glpi_profilerights', ['name' => SectionRights::names()]);
    }

    public function testEveryExistingProfileReceivesItsGeneralRight(): void
    {
        $profiles = [];
        foreach (self::GENERAL_VALUES as $name => $general) {
            $profiles[$name] = $this->profile($name, $general);
        }
        $this->beforeTheUpgrade();
        // Issue #1481 : chaque droit reprend le droit que sa rubrique suivait (SectionRights::source()).
        // Issue #1507 : un droit sans source (Qualité) n'est donné qu'au Super-Admin (test dédié).
        $copiedRights = array_values(array_filter(
            SectionRights::names(),
            static fn (string $right): bool => SectionRights::source($right) !== ''
        ));
        $sources = [];
        foreach ($copiedRights as $right) {
            $sources[$right] = $this->rights(SectionRights::source($right));
        }

        SectionRightsTables::migrate(new \Migration('1.0.0'));

        foreach ($copiedRights as $right) {
            $general = $sources[$right];
            $copied = $this->rights($right);
            foreach ($general as $profileId => $value) {
                $expected = $value & SectionRights::bits($right);
                $this->assertSame($expected, $copied[$profileId] ?? null, 'Profil ' . $profileId);
            }
            // Un profil sans ligne du droit commun n'obtient rien.
            foreach (array_diff_key($copied, $general) as $profileId => $value) {
                $this->assertSame(0, $value, 'Profil ' . $profileId);
            }
        }
        $this->assertSame(READ | UPDATE | CREATE, $this->rights(SectionRights::PEOPLE)[$profiles['redacteur']]);
        $this->assertSame(0, $this->rights(SectionRights::PEOPLE)[$profiles['sans-droit']]);
        $this->assertSame(ALLSTANDARDRIGHT, $this->rights(SectionRights::PEOPLE)[$profiles['rssi']]);
    }

    public function testEveryExistingProfileKeepsExactlyItsAccessToTheSection(): void
    {
        $profiles = [];
        foreach (self::GENERAL_VALUES as $name => $general) {
            $profiles[$name] = $this->profile($name, $general);
        }
        $this->beforeTheUpgrade();

        // Accès d'avant la mise à jour : ces écrans suivaient le droit commun du SMSI.
        $before = [];
        foreach ($profiles as $name => $id) {
            $this->sessionOf($id);
            $general = (int) ($_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] ?? 0);
            $_SESSION['glpiactiveprofile'][SectionRights::PEOPLE] = $general;
            foreach (self::PEOPLE_CLASSES as $class) {
                $before[$name][$class] = self::access($class);
            }
        }

        SectionRightsTables::migrate(new \Migration('1.0.0'));

        foreach ($profiles as $name => $id) {
            $this->sessionOf($id);
            foreach (self::PEOPLE_CLASSES as $class) {
                $this->assertSame($before[$name][$class], self::access($class), $name . ' : ' . $class);
            }
        }
        // Témoins : le lecteur lit sans écrire, le gestionnaire fait tout, le profil sans droit rien.
        $this->sessionOf($profiles['lecteur']);
        $this->assertSame(
            ['view' => true, 'create' => false, 'update' => false, 'delete' => false, 'purge' => false],
            self::access(Training::class)
        );
        $this->sessionOf($profiles['gestionnaire']);
        $this->assertSame(
            ['view' => true, 'create' => true, 'update' => true, 'delete' => true, 'purge' => true],
            self::access(Training::class)
        );
        $this->sessionOf($profiles['sans-droit']);
        $this->assertFalse((bool) Training::canView());
    }

    public function testTheMigrationRunsOnceAndKeepsTheAdministratorChoice(): void
    {
        $reader = $this->profile('lecteur', READ);
        $this->beforeTheUpgrade();
        SectionRightsTables::migrate(new \Migration('1.0.0'));
        $this->assertSame(READ, $this->rights(SectionRights::PEOPLE)[$reader]);

        ProfileRight::updateProfileRights($reader, [SectionRights::PEOPLE => 0]);
        SectionRightsTables::migrate(new \Migration('1.0.0'));
        $this->assertSame(0, $this->rights(SectionRights::PEOPLE)[$reader], 'Un droit retiré n\'est pas rendu.');

        // Le droit commun modifié ensuite ne change plus le droit de la rubrique.
        ProfileRight::updateProfileRights($reader, [Installer::RIGHT_NAME => ALLSTANDARDRIGHT]);
        SectionRightsTables::migrate(new \Migration('1.0.0'));
        $this->assertSame(0, $this->rights(SectionRights::PEOPLE)[$reader]);
    }

    public function testAFreshInstallGivesTheRightToTheSuperAdminOnly(): void
    {
        global $DB;

        $this->profile('autre', 0);
        $this->beforeTheUpgrade();
        // Première installation : le droit commun n'existe pas encore quand la migration passe.
        $DB->delete('glpi_profilerights', ['name' => Installer::RIGHT_NAME]);

        SectionRightsTables::migrate(new \Migration('1.0.0'));

        $superAdmin = (int) $DB->request([
            'SELECT' => ['id'], 'FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Super-Admin'],
        ])->current()['id'];
        $granted = array_filter($this->rights(SectionRights::PEOPLE));
        $this->assertSame([$superAdmin => ALLSTANDARDRIGHT], $granted);
    }

    public function testTheSectionFollowsItsOwnRightOnly(): void
    {
        $this->assertSame(SectionRights::PEOPLE, PeopleSection::right());
        foreach (self::PEOPLE_CLASSES as $class) {
            $this->assertSame(SectionRights::PEOPLE, $class::RIGHTNAME, $class);
        }
        $fields = array_column(GrcProfile::getRightsMatrix(), 'field');
        foreach (SectionRights::names() as $right) {
            // Issue #1507 : le droit d'une rubrique propre à une norme inactive n'est pas proposé.
            $standard = SectionRights::standard($right);
            if ($standard !== '' && !\GlpiPlugin\Grcmanager\ActiveStandards::isActive($standard)) {
                $this->assertNotContains($right, $fields);
                continue;
            }
            $this->assertContains($right, $fields);
        }
        $this->assertSame(SectionRights::names(), array_keys(SectionRights::all()));

        // Droit de la rubrique seul : ses écrans et ses cartes, rien du droit commun.
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central', 'user' => READ, SectionRights::PEOPLE => READ];
        $this->assertTrue((bool) Training::canView());
        $this->assertTrue(PersonnelCompliance::canView());
        $this->assertFalse((bool) Training::canCreate());
        $this->assertTrue(SecuredDashboardCards::canShow('trainingCompletionRate'));
        $this->assertFalse(SecuredDashboardCards::canShow('soaReviewedCount'));
        // Issue #1481 : le tableau de bord s'ouvre avec une rubrique, ses cartes restent filtrées.
        $this->assertTrue(\GlpiPlugin\Grcmanager\Dashboard::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Control::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Audit::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Policy::canView());

        // Droit commun sans celui de la rubrique : plus les formations.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', 'user' => READ,
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, SectionRights::PEOPLE => 0,
            // Issue #1481 : les mesures de sécurité ont leur propre droit.
            SectionRights::CONTROL => ALLSTANDARDRIGHT,
        ];
        $this->assertFalse((bool) Training::canView());
        $this->assertFalse(PersonnelCompliance::canView());
        $this->assertFalse(SecuredDashboardCards::canShow('trainingCompletionRate'));
        $this->assertFalse(SecuredDashboardCards::canShow('phishingTrend'));
        $this->assertTrue((bool) \GlpiPlugin\Grcmanager\Control::canView());
    }
}
