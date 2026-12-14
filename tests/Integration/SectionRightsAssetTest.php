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

use Appliance;
use Change;
use CommonDBTM;
use Computer;
use GlpiPlugin\Grcmanager\ApplicationSecurity;
use GlpiPlugin\Grcmanager\AssetSecurity;
use GlpiPlugin\Grcmanager\AssetSecurity360;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\CanonicalProduct;
use GlpiPlugin\Grcmanager\CloudSecurity;
use GlpiPlugin\Grcmanager\CodeSecurity;
use GlpiPlugin\Grcmanager\ComplianceAudit;
use GlpiPlugin\Grcmanager\ConfigurationCompliance;
use GlpiPlugin\Grcmanager\CpeReference;
use GlpiPlugin\Grcmanager\DependencyTrack;
use GlpiPlugin\Grcmanager\DiskEncryption;
use GlpiPlugin\Grcmanager\EndpointCompliance;
use GlpiPlugin\Grcmanager\ExternalAttackSurface;
use GlpiPlugin\Grcmanager\HardwareModelEol;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\LogCoverage;
use GlpiPlugin\Grcmanager\MailDomainSecurity;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\Navigation\Section\AssetSecuritySection;
use GlpiPlugin\Grcmanager\NetworkFlow;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\PatchCompliance;
use GlpiPlugin\Grcmanager\PhysicalSecurity;
use GlpiPlugin\Grcmanager\PhysicalSecurityAssessment;
use GlpiPlugin\Grcmanager\ProductAlias;
use GlpiPlugin\Grcmanager\ProductSbom;
use GlpiPlugin\Grcmanager\ReleaseValidation;
use GlpiPlugin\Grcmanager\ScannerImport;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\SecureDevelopment;
use GlpiPlugin\Grcmanager\ServerManagement;
use GlpiPlugin\Grcmanager\SoftwareLicenseCompliance;
use GlpiPlugin\Grcmanager\UptimeKumaMonitoring;
use GlpiPlugin\Grcmanager\Virtualization;
use GlpiPlugin\Grcmanager\ZabbixMonitoring;
use Software;

/**
 * Issue #1481 : droit de la rubrique « Sécurité du parc », repris du droit commun du SMSI avec la
 * décision de mise en production. Les écrans du parc ne suivent ensuite que lui, avec les droits de
 * GLPI qu'ils exigeaient déjà ; vulnérabilités du parc et flux réseau restent des registres sensibles.
 */
final class SectionRightsAssetTest extends GrcmanagerIntegrationTestCase
{
    use SectionRightMigrationChecks;

    /** Écrans du parc qui déclarent le droit de la rubrique. */
    private const DECLARING = [
        AssetSecurity::class, AssetSecurity360::class, BackupCoverage::class, CanonicalProduct::class,
        CpeReference::class, ProductAlias::class, ScannerImport::class, HardwareModelEol::class,
        PatchCompliance::class, ComplianceAudit::class, ConfigurationCompliance::class, CloudSecurity::class,
        DiskEncryption::class, EndpointCompliance::class, LogCoverage::class, ZabbixMonitoring::class,
        UptimeKumaMonitoring::class, Virtualization::class, ServerManagement::class, MailDomainSecurity::class,
        ExternalAttackSurface::class, PhysicalSecurityAssessment::class, CodeSecurity::class,
        ApplicationSecurity::class, ReleaseValidation::class,
    ];

    /** Écrans qui délèguent leur garde (page, onglet ou connecteur). */
    private const DELEGATING = [
        PhysicalSecurity::class, SecureDevelopment::class, ProductSbom::class, DependencyTrack::class,
    ];

    /** Droits de GLPI que les écrans du parc exigent en plus. */
    private const NATIVE = [
        'computer' => READ, 'appliance' => READ, 'software' => READ, 'license' => READ, 'change' => READ,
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

    /** @return array<string, array<string, bool>> */
    private static function parkAccess(): array
    {
        $grid = [];
        foreach ([...self::DECLARING, ...self::DELEGATING] as $class) {
            $grid[$class] = ['view' => (bool) $class::canView()];
            if (is_subclass_of($class, CommonDBTM::class)) {
                $grid[$class]['update'] = (bool) $class::canUpdate();
            }
        }
        $grid['release'] = ['decide' => ReleaseValidation::canDecide()];

        return $grid;
    }

    /** @param array<string, int> $rights */
    private static function useRights(array $rights): void
    {
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central'] + $rights + self::NATIVE;
    }

    public function testEveryProfileKeepsItsParkAccessAndReleaseDecision(): void
    {
        $this->assertSame(Installer::RIGHT_NAME, SectionRights::source(SectionRights::ASSET));
        $this->assertSame(ALLSTANDARDRIGHT | ReleaseValidation::DECIDE, SectionRights::bits(SectionRights::ASSET));
        $this->assertMigrationKeepsAccess(SectionRights::ASSET, self::parkAccess(...), self::NATIVE);
    }

    public function testTheParkFollowsItsOwnRight(): void
    {
        $this->assertSame(SectionRights::ASSET, AssetSecuritySection::right());
        foreach (self::DECLARING as $class) {
            $this->assertSame(SectionRights::ASSET, $class::RIGHTNAME, $class);
        }
        $this->assertSame(Installer::SENSITIVE_RIGHT, ParkVulnerability::RIGHTNAME);
        $this->assertSame(Installer::SENSITIVE_RIGHT, NetworkFlow::RIGHTNAME);

        // Le droit du parc seul ouvre tous ses écrans, et rien des autres rubriques.
        self::useRights([SectionRights::ASSET => ALLSTANDARDRIGHT | ReleaseValidation::DECIDE]);
        foreach (self::parkAccess() as $class => $access) {
            $this->assertNotContains(false, $access, $class);
        }
        $this->assertFalse((bool) SoftwareLicenseCompliance::canView(), 'Le registre sensible reste exigé.');
        $this->assertFalse((bool) \GlpiPlugin\Grcmanager\Control::canView());
        $_SESSION['glpiID'] ??= 2;
        $this->assertIsArray(MySpace::getMenuContent());

        // Le droit commun seul n'ouvre plus le parc.
        self::useRights([Installer::RIGHT_NAME => ALLSTANDARDRIGHT | ReleaseValidation::DECIDE]);
        foreach (self::parkAccess() as $class => $access) {
            $this->assertNotContains(true, $access, $class);
        }
        $this->assertTrue(Computer::canView() && Appliance::canView() && Change::canView() && Software::canView());
    }
}
