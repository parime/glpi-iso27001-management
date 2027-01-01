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

use CommonDBTM;
use PluginGrcmanagerSecurityIncident;
use ReflectionClass;
use Search;

/** Chaque colonne proposée par une liste s'affiche et se trie : une colonne sans champ donne une page d'erreur. */
final class EveryListTest extends GrcmanagerIntegrationTestCase
{
    public function testEveryColumnCanBeDisplayedAndSorted(): void
    {
        $lists = self::lists();
        $this->assertGreaterThan(60, count($lists));
        foreach ($lists as $class) {
            $options = array_filter(Search::getOptions($class), 'is_numeric', ARRAY_FILTER_USE_KEY);
            $ids = array_keys(array_filter($options, static fn (array $option): bool => isset($option['table'])));
            // Par paquets : MariaDB joint 61 tables au plus.
            foreach (array_chunk($ids, 15) as $chunk) {
                $data = Search::getDatas($class, [
                    'sort'       => $chunk,
                    'order'      => array_fill(0, count($chunk), 'ASC'),
                    'list_limit' => 1,
                    'reset'      => 'reset',
                ], $chunk);
                $this->assertArrayHasKey('rows', $data['data'], $class . ' : ' . implode(', ', $chunk));
            }
        }
    }

    /** @return list<class-string<CommonDBTM>> */
    private static function lists(): array
    {
        global $DB;

        $lists = [PluginGrcmanagerSecurityIncident::class];
        foreach (glob(dirname(__DIR__, 2) . '/src/*.php') ?: [] as $file) {
            $class = 'GlpiPlugin\\Grcmanager\\' . basename($file, '.php');
            if (
                class_exists($class) && is_subclass_of($class, CommonDBTM::class)
                && !(new ReflectionClass($class))->isAbstract()
                && method_exists($class, 'rawSearchOptions') && $DB->tableExists($class::getTable())
            ) {
                $lists[] = $class;
            }
        }

        return $lists;
    }
}
