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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\StandardRightsTables;
use GlpiPlugin\Grcmanager\Profile;
use GlpiPlugin\Grcmanager\RiskProfiles;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SoaScoping;
use GlpiPlugin\Grcmanager\SoaVersion;
use GlpiPlugin\Grcmanager\StandardRights;
use Profile as GlpiProfile;
use ProfileRight;

/**
 * Issue #1529 : droits par norme. Le droit d'une norme est un périmètre (case « Accès ») : un écran
 * propre à une norme demande le droit de sa rubrique et l'accès à sa norme. La migration donne
 * l'accès au SMSI à chaque profil qui avait déjà un accès au module, et aucune autre norme : personne
 * ne gagne ni ne perd un accès.
 */
final class StandardRightsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $profileBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBackup = $_SESSION['glpiactiveprofile'];
        ActiveStandards::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profileBackup;
        parent::tearDown();
        ActiveStandards::reset();
    }

    /** @param array<string, int> $rights */
    private function session(array $rights): void
    {
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central'] + $rights;
    }

    private function rightOf(int $profile, string $right): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['rights'],
            'FROM'   => 'glpi_profilerights',
            'WHERE'  => ['profiles_id' => $profile, 'name' => $right],
        ])->current();

        return (int) ($row['rights'] ?? -1);
    }

    public function testEachStandardHasItsRight(): void
    {
        $this->assertSame(StandardRights::ISO27001, StandardRights::rightOf(StandardRules::ISO27001));
        $this->assertSame(Installer::GDPR_RIGHT, StandardRights::rightOf(StandardRules::GDPR));
        $this->assertSame('', StandardRights::rightOf('unknown'));
        $this->assertCount(6, StandardRights::names());
        $this->assertNotContains(Installer::GDPR_RIGHT, StandardRights::names());
        foreach (StandardRules::KNOWN as $standard) {
            $this->assertNotSame('', StandardRights::rightOf($standard), $standard);
        }
    }

    public function testMigrationGivesTheIsmsToProfilesThatAlreadyHadAccessOnly(): void
    {
        global $DB;

        $profiles = [];
        foreach (
            [
                'common'  => [Installer::RIGHT_NAME => READ],
                'section' => [SectionRights::AUDIT => READ | UPDATE],
                'none'    => [Installer::RIGHT_NAME => 0],
            ] as $key => $rights
        ) {
            $id = (int) (new GlpiProfile())->add([
                'name' => sprintf('1529 %s %d', $key, mt_rand()), 'interface' => 'central',
            ]);
            $this->assertGreaterThan(0, $id);
            ProfileRight::updateProfileRights($id, $rights);
            $profiles[$key] = $id;
        }
        $DB->delete('glpi_profilerights', ['name' => StandardRights::names()]);

        StandardRightsTables::migrate(new \Migration('1.0.0'));
        // Rejouée, la migration ne touche plus à rien.
        ProfileRight::updateProfileRights($profiles['none'], [StandardRights::ISO9001 => READ]);
        StandardRightsTables::migrate(new \Migration('1.0.0'));

        $this->assertSame(READ, $this->rightOf($profiles['common'], StandardRights::ISO27001));
        $this->assertSame(READ, $this->rightOf($profiles['section'], StandardRights::ISO27001));
        $this->assertSame(0, $this->rightOf($profiles['none'], StandardRights::ISO27001));
        $this->assertSame(READ, $this->rightOf($profiles['none'], StandardRights::ISO9001));
        $others = [StandardRights::ISO9001, StandardRights::ISO14001, StandardRights::TAPA, StandardRights::ISO50001];
        $others[] = StandardRights::ISO37301;
        $others[] = StandardRights::ISO37001;
        $others[] = StandardRights::SAPIN2;
        foreach ($others as $right) {
            $this->assertSame(0, $this->rightOf($profiles['common'], $right), $right);
        }
        $superAdmin = new GlpiProfile();
        if ($superAdmin->getFromDBByCrit(['name' => 'Super-Admin'])) {
            foreach (StandardRights::names() as $right) {
                $this->assertSame(READ, $this->rightOf((int) $superAdmin->getID(), $right), $right);
            }
        }
        $this->assertContains($profiles['common'], StandardRightsTables::profilesWithAccess());
        $this->assertNotContains($profiles['none'], StandardRightsTables::profilesWithAccess());
    }

    public function testAccessNeedsTheActiveStandardAndItsRight(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $this->session([StandardRights::ISO27001 => READ, StandardRights::ISO14001 => READ]);
        $this->assertTrue(StandardRights::has(StandardRules::ISO27001));
        $this->assertFalse(StandardRights::has(StandardRules::ISO9001));
        // Droit présent, norme inactive.
        $this->assertFalse(StandardRights::has(StandardRules::ISO14001));
        $this->assertFalse(StandardRights::has('unknown'));
        $this->assertSame([StandardRules::ISO27001], StandardRights::granted());

        $this->session([Installer::GDPR_RIGHT => READ]);
        $this->assertFalse(StandardRights::has(StandardRules::GDPR));
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::GDPR]));
        $this->assertTrue(StandardRights::has(StandardRules::GDPR));
    }

    public function testTheSoaNeedsTheIsmsRightOnTopOfTheControlSection(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $section = [SectionRights::CONTROL => ALLSTANDARDRIGHT];

        $this->session($section);
        $this->assertFalse((bool) SoaScoping::canView());
        $this->assertFalse(SoaScoping::canDecide());
        $this->assertFalse((bool) SoaVersion::canView());
        $this->assertFalse((bool) SoaVersion::canUpdate());
        $this->assertFalse(SecuredDashboardCards::canShow('soaReviewedCount'));
        try {
            ActiveStandards::checkFor(SoaVersion::class);
            $this->fail('La page de la SoA doit être refusée sans l\'accès au SMSI.');
        } catch (AccessDeniedHttpException) {
            $this->addToAssertionCount(1);
        }
        // Les mesures elles-mêmes restent ouvertes : elles sont communes à plusieurs référentiels.
        $this->assertTrue(SecuredDashboardCards::canShow('overdueControlTests'));

        $this->session($section + [StandardRights::ISO27001 => READ]);
        $this->assertTrue((bool) SoaScoping::canView());
        $this->assertTrue(SoaScoping::canDecide());
        $this->assertTrue((bool) SoaVersion::canView());
        $this->assertTrue((bool) SoaVersion::canUpdate());
        ActiveStandards::checkFor(SoaVersion::class);

        // L'accès au SMSI seul n'ouvre rien : les actions suivent la rubrique.
        $this->session([StandardRights::ISO27001 => READ]);
        $this->assertFalse((bool) SoaVersion::canView());
    }

    public function testProfileTabOffersOneAccessBoxPerActiveStandard(): void
    {
        $fields = static fn (): array => array_column(Profile::getRightsMatrix(), 'field');

        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertContains(StandardRights::ISO27001, $fields());
        $this->assertNotContains(StandardRights::ISO9001, $fields());

        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));
        $this->assertContains(StandardRights::ISO9001, $fields());
        $this->assertNotContains(StandardRights::ISO27001, $fields());

        foreach (StandardRights::profileRows() as $row) {
            $this->assertSame([READ], array_keys($row['rights']), $row['field']);
            $this->assertNotSame('', $row['label']);
        }
    }

    public function testReadyMadeProfilesGetTheIsms(): void
    {
        foreach (RiskProfiles::KEYS as $key) {
            $this->assertSame(READ, RiskProfiles::rights($key)[StandardRights::ISO27001] ?? 0, $key);
        }
    }
}
