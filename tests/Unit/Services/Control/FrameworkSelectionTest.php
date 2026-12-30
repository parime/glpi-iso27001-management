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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Control;

use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use PHPUnit\Framework\TestCase;

final class FrameworkSelectionTest extends TestCase
{
    public function testMissingOrUnreadableSettingKeepsEverythingEnabled(): void
    {
        foreach ([null, '', 'pas du json', '"iso27001"', '{"a": 1}'] as $stored) {
            $this->assertSame([], FrameworkSelection::decode($stored));
            $this->assertSame(
                array_keys(FrameworkSelection::FRAMEWORKS),
                FrameworkSelection::enabled(FrameworkSelection::decode($stored))
            );
        }
    }

    public function testEncodeStoresTheUntickedFrameworks(): void
    {
        $stored = FrameworkSelection::encode([FrameworkSelection::NIS2, FrameworkSelection::ANSSI]);

        $this->assertSame(
            [FrameworkSelection::ISO27001, FrameworkSelection::NIST_CSF, FrameworkSelection::CIS_CONTROLS,
                FrameworkSelection::ISO27090, FrameworkSelection::DORA,
                FrameworkSelection::ISO27701, FrameworkSelection::ISO22301,
                FrameworkSelection::ISO27035,
                FrameworkSelection::ISO42001, FrameworkSelection::PCI_DSS,
                FrameworkSelection::SOC2, FrameworkSelection::AI_ACT, FrameworkSelection::HDS,
                FrameworkSelection::CARE,
                FrameworkSelection::TISAX,
                FrameworkSelection::ACN_IT, FrameworkSelection::MSS, FrameworkSelection::ETSI_319401,
                FrameworkSelection::SCF, FrameworkSelection::RECYF, FrameworkSelection::DL125_PT,
                FrameworkSelection::ENS_ES,
                FrameworkSelection::NIS2_2690, FrameworkSelection::MITRE_ATLAS,
                FrameworkSelection::ISO27017, FrameworkSelection::ISO27018, FrameworkSelection::CRA,
                FrameworkSelection::ISO20000, FrameworkSelection::BSI_C5, FrameworkSelection::IEC62443,
                FrameworkSelection::SECNUMCLOUD, FrameworkSelection::II901,
                FrameworkSelection::RGS, FrameworkSelection::ISO27036,
                FrameworkSelection::EN18031, FrameworkSelection::ISO23894, FrameworkSelection::CYBER_ESSENTIALS,
                FrameworkSelection::NIST_80053, FrameworkSelection::CMMC,
                FrameworkSelection::SWIFT_CSCF],
            FrameworkSelection::decode($stored)
        );
        $this->assertSame(
            [FrameworkSelection::NIS2, FrameworkSelection::ANSSI],
            FrameworkSelection::enabled(FrameworkSelection::decode($stored))
        );
    }

    public function testUnknownValuesAreIgnored(): void
    {
        // Formulaire forgé : valeur inconnue, tableau imbriqué, doublon.
        $stored = FrameworkSelection::encode(['nis2', 'nis2', '<script>', ['iso27001'], 42]);
        $this->assertSame(['nis2'], FrameworkSelection::enabled(FrameworkSelection::decode($stored)));

        $this->assertSame(['anssi'], FrameworkSelection::decode('["anssi", "inconnu", 3, null]'));
    }

    public function testAllTickedAndNoneTicked(): void
    {
        $this->assertSame('[]', FrameworkSelection::encode(array_keys(FrameworkSelection::FRAMEWORKS)));
        $this->assertSame([], FrameworkSelection::enabled(FrameworkSelection::decode(FrameworkSelection::encode([]))));
    }

    public function testCustomFrameworkKeysAreKnownOnlyWhenGiven(): void
    {
        // Issue #537 : les clés des référentiels personnalisés sont fournies par FrameworkConfig.
        $keys = array_merge(array_keys(FrameworkSelection::FRAMEWORKS), ['custom_3']);
        $stored = FrameworkSelection::encode(['iso27001', 'custom_3'], $keys);

        $this->assertNotContains('custom_3', FrameworkSelection::decode($stored, $keys));
        $enabled = FrameworkSelection::enabled(FrameworkSelection::decode($stored, $keys), $keys);
        $this->assertContains('custom_3', $enabled);
        $this->assertSame([], FrameworkSelection::decode('["custom_3"]'));
        $this->assertSame(['custom_3'], FrameworkSelection::decode('["custom_3", "custom_4"]', $keys));
    }

    public function testANationalImplementationIsActiveOnlyWithItsParent(): void
    {
        // Issue #1053 : ReCyF et ACN suivent NIS2 ; leur propre réglage est gardé.
        $parents = [
            FrameworkSelection::RECYF  => FrameworkSelection::NIS2,
            FrameworkSelection::ACN_IT => FrameworkSelection::NIS2,
        ];

        $this->assertSame(
            [FrameworkSelection::NIS2, FrameworkSelection::ACN_IT],
            FrameworkSelection::effective([FrameworkSelection::NIS2, FrameworkSelection::ACN_IT], $parents)
        );
        $this->assertSame(
            [FrameworkSelection::ANSSI],
            FrameworkSelection::effective(
                [FrameworkSelection::ACN_IT, FrameworkSelection::RECYF, FrameworkSelection::ANSSI],
                $parents
            )
        );
    }

    public function testReCyfIsOptional(): void
    {
        $this->assertContains(FrameworkSelection::RECYF, FrameworkSelection::OPTIONAL);
        $this->assertArrayHasKey(FrameworkSelection::RECYF, FrameworkSelection::FRAMEWORKS);
    }
}
