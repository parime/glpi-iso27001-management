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

namespace GlpiPlugin\Grcmanager\Tests\Navigation\Core;

use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/** Issue #1949 : configuration où toutes les normes, tous les référentiels et tous les modules sont actifs. */
class FakeConfig extends FakeItem
{
    /**
     * @param list<string> $names
     * @return array<string, string>
     */
    public static function getConfigurationValues(string $context, array $names = []): array
    {
        $values = [
            'active_standards'    => StandardRules::encode(StandardRules::KNOWN),
            'frameworks_disabled' => '[]',
            'frameworks_known'    => (string) json_encode(array_keys(FrameworkSelection::FRAMEWORKS)),
        ];

        return array_intersect_key($values, array_flip($names)) + array_fill_keys($names, '1');
    }
}
