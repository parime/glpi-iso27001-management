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
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults as Snc;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudConfig;

/**
 * Issue #1813 : SecNumCloud désactivé par défaut, perspective prestataire par défaut et enregistrée,
 * badges des mesures de l'Annexe A selon la perspective. Seuls les repères du catalogue
 * (« SecNumCloud 19.6 ») sont comparés, jamais un libellé traduit.
 */
final class SecNumCloudFrameworkTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
        FrameworkConfig::reset();
        SecNumCloudConfig::reset();
    }

    protected function tearDown(): void
    {
        global $DB;
        FrameworkConfig::save(array_keys(FrameworkSelection::FRAMEWORKS));
        $DB->delete('glpi_configs', [
            'context' => FrameworkConfig::CONFIG_CONTEXT,
            'name'    => SecNumCloudConfig::CONFIG_KEY,
        ]);
        ActiveStandards::reset();
        FrameworkConfig::reset();
        SecNumCloudConfig::reset();

        parent::tearDown();
    }

    private function controlForm(string $code): string
    {
        $rows = (new Control())->find(['code' => $code], ['id'], 1);
        $this->assertNotSame([], $rows, $code);
        $control = new Control();
        $this->assertTrue($control->getFromDB((int) array_key_first($rows)));
        ob_start();
        $control->showForm($control->getID());

        return (string) ob_get_clean();
    }

    public function testPerspectiveDefaultsToProviderAndIsSaved(): void
    {
        global $DB;
        $DB->delete('glpi_configs', [
            'context' => FrameworkConfig::CONFIG_CONTEXT,
            'name'    => SecNumCloudConfig::CONFIG_KEY,
        ]);
        SecNumCloudConfig::reset();
        $this->assertSame(Snc::PERSPECTIVE_PROVIDER, SecNumCloudConfig::perspective());

        $this->assertSame(Snc::PERSPECTIVE_CUSTOMER, SecNumCloudConfig::save('customer'));
        SecNumCloudConfig::reset();
        $this->assertTrue(SecNumCloudConfig::isCustomer());

        // Valeur forgée : retour au prestataire.
        $this->assertSame(Snc::PERSPECTIVE_PROVIDER, SecNumCloudConfig::save('<b>x</b>'));
        SecNumCloudConfig::reset();
        $this->assertSame(Snc::PERSPECTIVE_PROVIDER, SecNumCloudConfig::perspective());
    }

    public function testBadgesOnTheControlsFollowThePerspective(): void
    {
        global $DB;
        FrameworkConfig::save(array_keys(FrameworkSelection::FRAMEWORKS));
        $DB->delete('glpi_configs', [
            'context' => FrameworkConfig::CONFIG_CONTEXT,
            'name'    => [FrameworkConfig::CONFIG_KEY, FrameworkConfig::KNOWN_KEY],
        ]);
        FrameworkConfig::reset();
        $this->assertFalse(FrameworkConfig::isEnabled(FrameworkSelection::SECNUMCLOUD), 'Désactivé par défaut.');
        $this->assertStringNotContainsString('SecNumCloud 19.6', $this->controlForm('A.5.23'));

        FrameworkConfig::setEnabled(FrameworkSelection::SECNUMCLOUD, true);
        SecNumCloudConfig::save(Snc::PERSPECTIVE_PROVIDER);
        $html = $this->controlForm('A.5.23');
        $this->assertStringContainsString('SecNumCloud 19.6', $html);
        $this->assertStringNotContainsString('SecNumCloud A2.b', $html);
        $this->assertStringContainsString('SecNumCloud 11.2.2', $this->controlForm('A.7.4'));

        SecNumCloudConfig::save(Snc::PERSPECTIVE_CUSTOMER);
        $html = $this->controlForm('A.5.23');
        $this->assertStringContainsString('SecNumCloud A2.b', $html);
        $this->assertStringNotContainsString('SecNumCloud 11.2.2', $this->controlForm('A.7.4'));
    }
}
