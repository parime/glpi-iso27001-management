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
use GlpiPlugin\Grcmanager\Config\Block\SensitiveNotificationsBlock;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1694 : le conseil du bloc « Registres sensibles » ne parle du RSSI qu'avec ISO 27001.
 * Aucun libellé comparé (CI en anglais, instance de dev en français) : le test compare les textes
 * obtenus avec et sans ISO 27001, qui doivent différer.
 */
final class IsmsWordingSensitiveRegistersTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
    }

    private function hintWith(string ...$standards): string
    {
        $this->assertTrue(ActiveStandards::save($standards));

        return (string) (SensitiveNotificationsBlock::data()['sensitive_right_hint'] ?? '');
    }

    public function testTheSensitiveRegistersHintFollowsIso27001(): void
    {
        $neutral = $this->hintWith(StandardRules::ISO9001);
        $isms = $this->hintWith(StandardRules::ISO27001, StandardRules::ISO9001);

        $this->assertNotSame('', $neutral);
        $this->assertNotSame('', $isms);
        $this->assertNotSame($isms, $neutral);
    }
}
