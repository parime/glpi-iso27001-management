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

// Issue #1329 : une donnée métier par entité, utilisée par le processus de son entité ; celle de A est
// stockée sur l'ordinateur de A. Données fictives, retrouvées si le script est relancé.

use GlpiPlugin\Grcmanager\BusinessData;
use GlpiPlugin\Grcmanager\Install\BusinessDataTables;

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['businessdata_' . $suffix] = $add(new BusinessData(), [
        'name'            => 'Donnee metier securite ' . $suffix,
        'entities_id'     => $entity,
        'is_recursive'    => 0,
        'confidentiality' => 'high',
        'rpo_hours'       => 4,
    ]);
    $ids['businessdataprocess_' . $suffix] = $insertOnce(BusinessDataTables::PROCESSES, [
        'plugin_grcmanager_businessdatas_id'     => (int) $ids['businessdata_' . $suffix],
        'plugin_grcmanager_businessprocesses_id' => (int) $ids['process_' . $suffix],
        'data_usage'                             => 'update',
        'comment'                                => 'Usage securite ' . $suffix,
    ]);
}
$ids['businessdataitem_A'] = $insertOnce(BusinessDataTables::ITEMS, [
    'plugin_grcmanager_businessdatas_id' => (int) $ids['businessdata_A'],
    'itemtype'                           => 'Computer',
    'items_id'                           => (int) $ids['computer_A'],
    'role'                               => 'storage',
    'comment'                            => 'Stockage securite A',
]);
