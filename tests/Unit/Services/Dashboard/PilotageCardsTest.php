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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Dashboard;

use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Dashboard\PilotageCards;
use PHPUnit\Framework\TestCase;

final class PilotageCardsTest extends TestCase
{
    public function testFrameworkRatesIgnoreNonApplicableAndUnmappedControls(): void
    {
        // Une mesure liée à NIS2 et une qui ne l'est pas, trouvées dans le catalogue.
        $nis2 = null;
        $other = null;
        foreach (['A.5.1', 'A.5.2', 'A.5.7', 'A.5.24', 'A.7.4', 'A.7.13', 'A.8.7'] as $code) {
            if (Nis2CatalogDefaults::requirementsForControl($code) !== []) {
                $nis2 ??= $code;
            } else {
                $other ??= $code;
            }
        }
        $this->assertNotNull($nis2);
        $this->assertNotNull($other);

        $rates = PilotageCards::frameworkRates([
            $nis2    => ['applicability' => 'yes', 'implementation_status' => 'implemented'],
            $other   => ['applicability' => 'yes', 'implementation_status' => 'not_started'],
            'A.8.99' => ['applicability' => 'no', 'implementation_status' => 'not_started'],
        ]);
        $this->assertSame(50.0, $rates['ISO 27001'], 'Les mesures non applicables ne comptent pas.');
        $this->assertSame(100.0, $rates['NIS2'], 'Seules les mesures liées à NIS2 comptent.');
        $this->assertSame(
            [],
            array_diff(['ISO 27001', 'NIS2', 'ANSSI', 'NIST CSF 2.0', 'CIS Controls v8'], array_keys($rates))
        );
    }

    public function testFrameworkRatesWithoutControls(): void
    {
        $this->assertSame(
            [
                'ISO 27001' => null, 'NIS2' => null, 'ANSSI' => null, 'NIST CSF 2.0' => null,
                'CIS Controls v8' => null, 'DORA' => null, 'ISO 27701' => null,
                'ISO 22301' => null, 'ISO 42001' => null, 'PCI DSS' => null,
                'SOC 2' => null, 'AI Act' => null, 'HDS' => null,
                'MonServiceSécurisé' => null, 'ETSI EN 319 401' => null, 'SCF' => null,
                'NIS2 2024/2690' => null, 'ISO 27017' => null, 'ISO 27018' => null,
                'ISO 20000-1' => null, 'SecNumCloud' => null, 'ISO 23894' => null,
            ],
            PilotageCards::frameworkRates([])
        );
    }

    public function testCisControlsUseTheIndicativeMappingOnly(): void
    {
        // Issue #143 : A.8.13 (sauvegarde) relève du contrôle CIS 11 ; A.5.1 (politiques) d'aucun.
        $controls = [
            'A.8.13' => ['applicability' => 'yes', 'implementation_status' => 'implemented'],
            'A.8.8'  => ['applicability' => 'yes', 'implementation_status' => 'not_started'],
            'A.8.7'  => ['applicability' => 'no', 'implementation_status' => 'not_started'],
            'A.5.1'  => ['applicability' => 'yes', 'implementation_status' => 'not_started'],
        ];
        $rates = PilotageCards::frameworkRates($controls);
        $this->assertSame(50.0, $rates['CIS Controls v8'], 'A.5.1 non liée, A.8.7 non applicable.');

        // Issue #418 : désactivé, le score CIS disparaît ; seul actif, il reste.
        $this->assertArrayNotHasKey(
            'CIS Controls v8',
            PilotageCards::frameworkRates($controls, [FrameworkSelection::ISO27001, FrameworkSelection::NIS2])
        );
        $this->assertSame(
            ['CIS Controls v8' => 50.0],
            PilotageCards::frameworkRates($controls, [FrameworkSelection::CIS_CONTROLS])
        );
    }

    public function testOnlyEnabledFrameworksAreComputed(): void
    {
        // Issue #403 : un référentiel désactivé disparaît de la carte, les autres ne changent pas.
        $controls = ['A.5.1' => ['applicability' => 'yes', 'implementation_status' => 'implemented']];
        $rates = PilotageCards::frameworkRates($controls, [FrameworkSelection::NIS2, FrameworkSelection::NIST_CSF]);

        $this->assertSame(['NIS2', 'NIST CSF 2.0'], array_keys($rates));
        $this->assertSame(PilotageCards::frameworkRates($controls)['NIST CSF 2.0'], $rates['NIST CSF 2.0']);
        $this->assertSame([], PilotageCards::frameworkRates($controls, []));
    }

    public function testNistCsfUsesTheOfficialCrosswalkOnly(): void
    {
        // A.5.1 a une correspondance NIST publiée ; A.5.6 n'en a pas dans ControlCrosswalkDefaults.
        $rates = PilotageCards::frameworkRates([
            'A.5.1' => ['applicability' => 'yes', 'implementation_status' => 'implemented'],
            'A.5.6' => ['applicability' => 'yes', 'implementation_status' => 'not_started'],
        ]);
        $this->assertSame(100.0, $rates['NIST CSF 2.0']);
    }
}
