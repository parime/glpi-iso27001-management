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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Coverage;

use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use ReflectionClass;

/**
 * Issue « Couverture des tests » : chaque tâche planifiée du plugin enregistrée dans GLPI a sa
 * description (cronInfo), sans quoi l'écran des actions automatiques affiche une ligne vide.
 */
final class CronInfoTest extends GrcmanagerIntegrationTestCase
{
    public function testEveryPluginTaskIsDescribed(): void
    {
        global $DB;

        $checked = 0;
        foreach (PluginClasses::all() as $class) {
            $reflection = new ReflectionClass($class);
            if (!$reflection->hasMethod('cronInfo') || $reflection->getMethod('cronInfo')->class !== $class) {
                continue;
            }
            foreach ($DB->request(['FROM' => 'glpi_crontasks', 'WHERE' => ['itemtype' => $class]]) as $task) {
                $info = $class::cronInfo((string) $task['name']);
                $this->assertIsArray($info, $class . ' ' . $task['name']);
                $this->assertNotSame('', (string) ($info['description'] ?? ''), $class . ' ' . $task['name']);
                $checked++;
            }
        }
        $this->assertGreaterThan(20, $checked);
    }
}
