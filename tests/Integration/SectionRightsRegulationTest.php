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

use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\AcnRequirement;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\C5Requirement;
use GlpiPlugin\Grcmanager\CareObjective;
use GlpiPlugin\Grcmanager\CeRequirement;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\Dl125Requirement;
use GlpiPlugin\Grcmanager\EnsRequirement;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Iec62443Requirement;
use GlpiPlugin\Grcmanager\Ii901Requirement;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Iso27035Requirement;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Navigation\Section\RegulationSection;
use GlpiPlugin\Grcmanager\RecyfRequirement;
use GlpiPlugin\Grcmanager\Referentials;
use GlpiPlugin\Grcmanager\RgsRequirement;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\SwiftRequirement;
use GlpiPlugin\Grcmanager\TisaxRequirement;

/**
 * Issue #1481 : droit de la rubrique « Réglementations » (référentiels, évaluation des autres
 * référentiels, registres nationaux de NIS2, référentiels personnalisés). Repris du droit commun à
 * sa création ; ensuite indépendant du droit des mesures et du droit commun.
 */
final class SectionRightsRegulationTest extends GrcmanagerIntegrationTestCase
{
    use SectionRightMigrationChecks;

    private const REGISTERS = [
        FrameworkAssessment::class, RecyfRequirement::class, AcnRequirement::class, Dl125Requirement::class,
        EnsRequirement::class,
        CareObjective::class,
        Ii901Requirement::class,
        RgsRequirement::class,
        CustomFramework::class, CustomRequirement::class, AiSystem::class, Accreditation::class,
        Iec62443Requirement::class,
        C5Requirement::class,
        CeRequirement::class,
        TisaxRequirement::class, SwiftRequirement::class,
        Iso27035Requirement::class,
    ];

    /** @var array<string, mixed>|null */
    private ?array $session = null;

    /** @var list<string> */
    private array $frameworks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION['glpiactiveprofile'];
        $this->frameworks = FrameworkConfig::storedEnabled();
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->session;
        FrameworkConfig::save($this->frameworks);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private static function regulationAccess(): array
    {
        $access = ['page' => Referentials::canView()];
        foreach (self::REGISTERS as $class) {
            $access[$class] = [
                (bool) $class::canView(),
                method_exists($class, 'canUpdate') && (bool) $class::canUpdate(),
            ];
        }

        return $access;
    }

    public function testEveryProfileKeepsItsAccessAfterTheMigration(): void
    {
        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::REGULATION));
        $this->assertMigrationKeepsAccess(SectionRights::REGULATION, self::regulationAccess(...));
    }

    public function testRegulationsNoLongerFollowTheControls(): void
    {
        $this->assertSame(SectionRights::REGULATION, RegulationSection::right());
        foreach (self::REGISTERS as $class) {
            $this->assertSame(SectionRights::REGULATION, $class::RIGHTNAME, $class);
        }
        $this->assertNotSame([], FrameworkConfig::enabled());

        // Réglementations seules : référentiels et évaluation, sans la SoA.
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central', SectionRights::REGULATION => READ];
        $this->assertTrue(Referentials::canView());
        $this->assertIsArray(Referentials::getMenuContent());
        $this->assertTrue(FrameworkAssessment::canView());
        $this->assertFalse(SectionRights::can(SectionRights::REGULATION, UPDATE));
        $this->assertFalse((bool) Control::canView());
        $_SESSION['glpiID'] ??= 2;
        $this->assertIsArray(MySpace::getMenuContent());

        // Mesures et droit commun sans les réglementations : plus de référentiels.
        $_SESSION['glpiactiveprofile'] = [
            'interface' => 'central', Installer::RIGHT_NAME => ALLSTANDARDRIGHT,
            SectionRights::CONTROL => ALLSTANDARDRIGHT, SectionRights::REGULATION => 0,
        ];
        $this->assertFalse(Referentials::canView());
        foreach (self::REGISTERS as $class) {
            $this->assertFalse((bool) $class::canView(), $class);
        }
        $this->assertTrue((bool) Control::canView());
    }
}
