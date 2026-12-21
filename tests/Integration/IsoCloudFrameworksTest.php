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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Dashboard\PilotageCards;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1689 : ISO/IEC 27017 et ISO/IEC 27018, désactivés par défaut, visibles sur la fiche des mesures
 * et dans les taux par référentiel une fois activés, liés à la norme ISO 27001. Aucun libellé traduit
 * comparé : seuls les repères des catalogues (« ISO 27017 CLD.5.38 ») le sont.
 */
final class IsoCloudFrameworksTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
        FrameworkConfig::reset();
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save(array_keys(FrameworkSelection::FRAMEWORKS));
        ActiveStandards::reset();
        FrameworkConfig::reset();

        parent::tearDown();
    }

    private function controlForm(string $code): string
    {
        // Une mesure par entité peut exister : la première suffit.
        $rows = (new Control())->find(['code' => $code], ['id'], 1);
        $this->assertNotSame([], $rows, $code);
        $control = new Control();
        $this->assertTrue($control->getFromDB((int) array_key_first($rows)));
        ob_start();
        $control->showForm($control->getID());

        return (string) ob_get_clean();
    }

    public function testDisabledByDefaultThenShownOnTheControlsOnceEnabled(): void
    {
        global $DB;
        FrameworkConfig::save(array_keys(FrameworkSelection::FRAMEWORKS));
        $DB->delete('glpi_configs', [
            'context' => FrameworkConfig::CONFIG_CONTEXT,
            'name'    => [FrameworkConfig::CONFIG_KEY, FrameworkConfig::KNOWN_KEY],
        ]);
        FrameworkConfig::reset();
        $this->assertFalse(FrameworkConfig::isEnabled(FrameworkSelection::ISO27017));
        $this->assertFalse(FrameworkConfig::isEnabled(FrameworkSelection::ISO27018));
        $html = $this->controlForm('A.5.23');
        $this->assertStringNotContainsString('ISO 27017 ', $html);
        $this->assertStringNotContainsString('ISO 27018 ', $html);

        FrameworkConfig::setEnabled(FrameworkSelection::ISO27017, true);
        FrameworkConfig::setEnabled(FrameworkSelection::ISO27018, true);
        $this->assertTrue(FrameworkConfig::isEnabled(FrameworkSelection::ISO27017));
        $html = $this->controlForm('A.5.23');
        $this->assertStringContainsString('ISO 27017 CLD.5.38', $html);
        $this->assertStringContainsString('ISO 27017 CLD.8.36', $html);
        $this->assertStringContainsString('ISO 27018 PII.11', $this->controlForm('A.5.14'));
        $this->assertStringNotContainsString('ISO 27017 ', $this->controlForm('A.7.4'));
    }

    public function testRatesAreDeducedFromTheMappedAnnexAControls(): void
    {
        FrameworkConfig::save([FrameworkSelection::ISO27001, FrameworkSelection::ISO27017]);
        $controls = [
            'A.5.2'  => ['applicability' => 'yes', 'implementation_status' => 'implemented'],
            'A.5.23' => ['applicability' => 'yes', 'implementation_status' => 'implemented'],
            'A.8.22' => ['applicability' => 'yes', 'implementation_status' => 'not_started'],
            'A.5.14' => ['applicability' => 'yes', 'implementation_status' => 'implemented'],
        ];
        $rates = PilotageCards::frameworkRates($controls, FrameworkConfig::enabled());
        $this->assertArrayHasKey('ISO 27017', $rates);
        $this->assertArrayNotHasKey('ISO 27018', $rates, 'ISO 27018 désactivé : pas de taux.');
        $this->assertSame(66.7, $rates['ISO 27017'], 'A.5.14 ne relève pas d\'ISO 27017.');

        FrameworkConfig::save([FrameworkSelection::ISO27001, FrameworkSelection::ISO27018]);
        $rates = PilotageCards::frameworkRates($controls, FrameworkConfig::enabled());
        $this->assertArrayNotHasKey('ISO 27017', $rates);
        $this->assertSame(100.0, $rates['ISO 27018'], 'A.5.14 seule relève d\'ISO 27018 ici.');
    }

    public function testFollowTheIso27001Standard(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));
        $locked = FrameworkConfig::lockedByStandard();
        $this->assertSame(StandardRules::ISO27001, $locked[FrameworkSelection::ISO27017] ?? '');
        $this->assertSame(StandardRules::ISO27001, $locked[FrameworkSelection::ISO27018] ?? '');

        // Norme inactive : un formulaire forgé ne les active pas.
        FrameworkConfig::save([FrameworkSelection::ISO27001]);
        FrameworkConfig::saveSubmitted([FrameworkSelection::ISO27017, FrameworkSelection::ISO27018]);
        $this->assertFalse(FrameworkConfig::isEnabled(FrameworkSelection::ISO27017));
        $this->assertFalse(FrameworkConfig::isEnabled(FrameworkSelection::ISO27018));

        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertArrayNotHasKey(FrameworkSelection::ISO27017, FrameworkConfig::lockedByStandard());
        FrameworkConfig::saveSubmitted([FrameworkSelection::ISO27001, FrameworkSelection::ISO27017]);
        $this->assertTrue(FrameworkConfig::isEnabled(FrameworkSelection::ISO27017));
    }
}
