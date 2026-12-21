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

use CommonDBTM;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use ReflectionClass;

/**
 * Issue « Couverture des tests » : chaque critère de recherche « specific » des objets du plugin a sa
 * liste de choix (getSpecificValueToSelect) et un affichage pour chacune de ses valeurs
 * (getSpecificValueToDisplay), dans la recherche et les listes de GLPI.
 */
final class SearchOptionsTest extends GrcmanagerIntegrationTestCase
{
    public function testSpecificSearchOptionsRenderEveryValue(): void
    {
        $checked = 0;
        foreach (PluginClasses::all() as $class) {
            $reflection = new ReflectionClass($class);
            if (!$reflection->isSubclassOf(CommonDBTM::class)) {
                continue;
            }
            $ownSelect = $reflection->getMethod('getSpecificValueToSelect')->class === $class;
            $ownDisplay = $reflection->getMethod('getSpecificValueToDisplay')->class === $class;
            if (!$ownSelect && !$ownDisplay) {
                continue;
            }
            foreach ((new $class())->rawSearchOptions() as $option) {
                if (($option['datatype'] ?? '') !== 'specific' || !isset($option['field'])) {
                    continue;
                }
                $field = (string) $option['field'];
                $values = [''];
                if ($ownSelect) {
                    $html = $class::getSpecificValueToSelect(
                        $field,
                        'phpunit_field',
                        [$field => ''],
                        ['display' => false]
                    );
                    $this->assertIsString($html, $class . ' ' . $field);
                    preg_match_all('/<option[^>]*value="([^"]*)"/', $html, $matches);
                    $values = array_merge($values, array_slice($matches[1], 0, 25));
                }
                if ($ownDisplay) {
                    foreach (array_unique($values) as $value) {
                        $shown = $class::getSpecificValueToDisplay($field, [$field => html_entity_decode($value)]);
                        $this->assertIsString($shown, $class . ' ' . $field . ' ' . $value);
                    }
                }
                $checked++;
            }
        }
        $this->assertGreaterThan(30, $checked);
    }
}
