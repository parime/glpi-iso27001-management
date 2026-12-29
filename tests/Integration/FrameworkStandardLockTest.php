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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Config\Block\FrameworksIsoBlock;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1564 : sans ISO 27001 active, l'Annexe A n'est plus proposée à l'activation dans l'onglet
 * Référentiels ; son état enregistré (et donc ses mesures) est gardé. Aucun libellé comparé.
 */
final class FrameworkStandardLockTest extends GrcmanagerIntegrationTestCase
{
    private const MARKER = 'data-grc-framework-standard-off="' . FrameworkSelection::ISO27001 . '"';

    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
        FrameworkConfig::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        // Réglages annulés avec la transaction : seuls les caches sont oubliés.
        ActiveStandards::reset();
        FrameworkConfig::reset();
    }

    /** @param list<string> $standards */
    private function activate(array $standards): void
    {
        $this->assertTrue(ActiveStandards::save($standards));
    }

    /** @return array<string, mixed> élément Annexe A de la famille ISO */
    private function annexA(array $data): array
    {
        foreach ($data['family']['items'] as $item) {
            if (($item['key'] ?? '') === FrameworkSelection::ISO27001) {
                return $item;
            }
        }
        $this->fail('Annex A missing from the ISO family');
    }

    private function render(array $data): string
    {
        return TemplateRenderer::getInstance()->render(
            FrameworksIsoBlock::template(),
            $data + ['csrf_token' => 'token', 'can_edit_config' => true]
        );
    }

    public function testWithoutIso27001AnnexAIsNoLongerOfferedAndKeepsItsState(): void
    {
        $this->activate([StandardRules::ISO9001]);

        $this->assertSame(
            [
                FrameworkSelection::ISO27001 => StandardRules::ISO27001,
                FrameworkSelection::HDS      => StandardRules::ISO27001,
                FrameworkSelection::ISO27017 => StandardRules::ISO27001,
                FrameworkSelection::ISO27018 => StandardRules::ISO27001,
                FrameworkSelection::SECNUMCLOUD => StandardRules::ISO27001,
            ],
            FrameworkConfig::lockedByStandard()
        );
        $data = FrameworksIsoBlock::data();
        $annex = $this->annexA($data);
        $this->assertFalse($annex['editable']);
        $this->assertNotSame('', $annex['standard']);
        $this->assertNotSame('', $annex['standard_url']);
        $this->assertContains(FrameworkSelection::ISO27001, $data['family']['hidden']);
        $html = $this->render($data);
        $this->assertStringContainsString(self::MARKER, $html);
        $this->assertStringContainsString((string) $annex['standard_url'], $html);

        // Formulaire sans l'Annexe A : elle reste activée, ses mesures restent comptées.
        FrameworkConfig::saveSubmitted([FrameworkSelection::NIS2]);
        $this->assertTrue(FrameworkConfig::isEnabled(FrameworkSelection::ISO27001));
        $this->assertTrue(FrameworkConfig::isEnabled(FrameworkSelection::NIS2));
        $this->assertFalse(FrameworkConfig::isEnabled(FrameworkSelection::DORA));

        // Désactivée avant : un formulaire forgé ne la réactive pas, NIS2 et DORA restent libres.
        FrameworkConfig::save([FrameworkSelection::NIS2]);
        FrameworkConfig::saveSubmitted([FrameworkSelection::ISO27001, FrameworkSelection::DORA, ['x']]);
        $this->assertFalse(FrameworkConfig::isEnabled(FrameworkSelection::ISO27001));
        $this->assertTrue(FrameworkConfig::isEnabled(FrameworkSelection::DORA));
        $this->assertFalse(FrameworkConfig::isEnabled(FrameworkSelection::NIS2));
        $this->assertNotSame('', $this->annexA(FrameworksIsoBlock::data())['standard']);
    }

    public function testWithIso27001ActiveNothingChanges(): void
    {
        $this->activate([StandardRules::ISO27001, StandardRules::ISO9001]);

        $this->assertSame([], FrameworkConfig::lockedByStandard());
        $data = FrameworksIsoBlock::data();
        $annex = $this->annexA($data);
        $this->assertTrue($annex['editable']);
        $this->assertSame('', $annex['standard']);
        $this->assertSame('', $annex['standard_url']);
        $this->assertStringNotContainsString(self::MARKER, $this->render($data));

        FrameworkConfig::saveSubmitted([FrameworkSelection::NIS2]);
        $this->assertFalse(FrameworkConfig::isEnabled(FrameworkSelection::ISO27001));
        FrameworkConfig::saveSubmitted([FrameworkSelection::ISO27001]);
        $this->assertTrue(FrameworkConfig::isEnabled(FrameworkSelection::ISO27001));
    }
}
