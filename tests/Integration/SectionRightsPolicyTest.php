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

use GlpiPlugin\Grcmanager\ApprovedApplication;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Navigation\Section\PolicySection;
use GlpiPlugin\Grcmanager\OperatingProcedure;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyTemplate;
use GlpiPlugin\Grcmanager\PolicyVersion;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\Waiver;
use Profile;
use ProfileRight;

/**
 * Issue #1481 : droit de la rubrique « Politiques et procédures ». Il reprend, à sa création, le
 * droit commun du SMSI que ces écrans exigeaient : aucun profil ne gagne ni ne perd un accès à la
 * mise à jour. Les politiques montrées ailleurs (cartes du tableau de bord, dérogations) suivent ce
 * droit.
 */
final class SectionRightsPolicyTest extends GrcmanagerIntegrationTestCase
{
    /** Droit commun et droit des registres sensibles d'avant la mise à jour, par profil. */
    private const VALUES = [
        'commun-seul'   => [ALLSTANDARDRIGHT, 0],
        'sensible-seul' => [0, ALLSTANDARDRIGHT],
        'lecteur'       => [READ, READ],
        'mixte'         => [READ | CREATE, ALLSTANDARDRIGHT],
        'sans-droit'    => [0, 0],
    ];

    /** Écrans de la rubrique, qui suivaient le droit commun du SMSI. */
    private const POLICY_CLASSES = [
        Policy::class, PolicyTemplate::class, PolicyVersion::class, OperatingProcedure::class,
        ApprovedApplication::class,
    ];

    /** Cartes du tableau de bord de la rubrique. */
    private const CARDS = ['policiesPendingReviewCount', 'policiesByStatus'];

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

    private function profile(string $name, int $general, int $sensitive): int
    {
        $id = (int) (new Profile())->add([
            'name' => $name . '-1481p-' . mt_rand(100000, 999999), 'interface' => 'central',
        ]);
        $this->assertGreaterThan(0, $id);
        ProfileRight::updateProfileRights($id, [
            Installer::RIGHT_NAME      => $general,
            Installer::SENSITIVE_RIGHT => $sensitive,
        ]);

        return $id;
    }

    private function policyRight(int $profileId): ?int
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => 'glpi_profilerights',
            'WHERE' => ['profiles_id' => $profileId, 'name' => SectionRights::POLICY],
        ])->current();

        return $row === null ? null : (int) $row['rights'];
    }

    private function sessionOf(int $id): void
    {
        $_SESSION['glpiactiveprofile'] = ['id' => $id, 'interface' => 'central']
            + array_map('intval', ProfileRight::getProfileRights($id));
    }

    /** @return array<string, mixed> */
    private static function access(string $class): array
    {
        $access = [];
        foreach (['view', 'create', 'update', 'delete', 'purge'] as $action) {
            $method = 'can' . ucfirst($action);
            if (method_exists($class, $method)) {
                $access[$action] = (bool) $class::$method();
            }
        }
        $access['dashboard'] = array_map(SecuredDashboardCards::canShow(...), self::CARDS);

        return $access;
    }

    public function testEveryProfileKeepsExactlyItsAccessToTheSection(): void
    {
        global $DB;

        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::POLICY));
        $profiles = [];
        foreach (self::VALUES as $name => [$general, $sensitive]) {
            $profiles[$name] = $this->profile($name, $general, $sensitive);
        }
        $DB->delete('glpi_profilerights', ['name' => SectionRights::POLICY]);

        $before = [];
        foreach ($profiles as $name => $id) {
            $this->sessionOf($id);
            $_SESSION['glpiactiveprofile'][SectionRights::POLICY]
                = (int) ($_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] ?? 0);
            foreach (self::POLICY_CLASSES as $class) {
                $before[$name][$class] = self::access($class);
            }
        }

        SectionRightsTables::migrate(new \Migration('1.0.0'));
        // Une seconde passe ne change rien (migration idempotente).
        SectionRightsTables::migrate(new \Migration('1.0.0'));

        foreach ($profiles as $name => $id) {
            $this->assertSame(self::VALUES[$name][0] & ALLSTANDARDRIGHT, $this->policyRight($id), $name);
            $this->sessionOf($id);
            foreach (self::POLICY_CLASSES as $class) {
                $this->assertSame($before[$name][$class], self::access($class), $name . ' : ' . $class);
            }
        }
    }

    public function testTheSectionFollowsItsOwnRightOnly(): void
    {
        $this->assertSame(SectionRights::POLICY, PolicySection::right());
        foreach (self::POLICY_CLASSES as $class) {
            $this->assertSame(SectionRights::POLICY, constant($class . '::RIGHTNAME'), $class);
        }
        $this->assertArrayHasKey(SectionRights::POLICY, SectionRights::all());

        // Droit de la rubrique seul : ses écrans et ses cartes, rien d'autre du plugin.
        // Issue #1529 : avec l'accès au SMSI, la norme des données de test.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', SectionRights::POLICY => READ, StandardRights::ISO27001 => READ,
        ];
        foreach (self::POLICY_CLASSES as $class) {
            $this->assertTrue((bool) $class::canView(), $class);
        }
        $this->assertFalse((bool) Policy::canCreate());
        foreach (self::CARDS as $card) {
            $this->assertTrue(SecuredDashboardCards::canShow($card), $card);
        }
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Control::canView());
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Nonconformity::canView());
        $this->assertFalse(SecuredDashboardCards::canShow('soaReviewedCount'));
        $_SESSION['glpiID'] ??= 2;
        $this->assertIsArray(MySpace::getMenuContent());

        // Droit commun sans celui de la rubrique : plus aucune politique.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', StandardRights::ISO27001 => READ,
            Installer::RIGHT_NAME => ALLSTANDARDRIGHT, SectionRights::POLICY => 0,
            // Issue #1481 : les mesures de sécurité ont leur propre droit.
            SectionRights::CONTROL => ALLSTANDARDRIGHT,
        ];
        foreach (self::POLICY_CLASSES as $class) {
            $this->assertFalse((bool) $class::canView(), $class);
        }
        foreach (self::CARDS as $card) {
            $this->assertFalse(SecuredDashboardCards::canShow($card), $card);
        }
        $this->assertTrue((bool) \GlpiPlugin\Grcmanager\Control::canView());
    }

    public function testPoliciesShownInWaiversFollowTheSectionRight(): void
    {
        $policyId = (int) (new Policy())->add(['title' => 'Politique 1481p', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $policyId);
        $searchIds = static fn (): array => array_map(
            static fn (array $option): int => (int) ($option['id'] ?? 0),
            (new Waiver())->rawSearchOptions()
        );
        $this->assertSame('Politique 1481p', Waiver::getPolicyChoices()[$policyId] ?? null);
        $this->assertContains(7, $searchIds());

        // Dérogations sans la rubrique : aucun titre, la politique liée reste choisie par son numéro.
        $_SESSION['glpiactiveprofile'][SectionRights::POLICY] = 0;
        $this->assertArrayNotHasKey($policyId, Waiver::getPolicyChoices());
        $choices = Waiver::getPolicyChoices($policyId);
        $this->assertArrayHasKey($policyId, $choices);
        $this->assertStringNotContainsString('Politique 1481p', $choices[$policyId]);
        $this->assertStringContainsString((string) $policyId, $choices[$policyId]);
        $this->assertNotContains(7, $searchIds());
    }
}
