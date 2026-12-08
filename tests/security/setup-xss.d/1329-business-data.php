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

// Issue #1329 : donnée métier piégée (nom, description), liée au processus piégé et à l'ordinateur de
// A avec des commentaires piégés.

$out['businessdata'] = $insert('businessdatas', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'description' => $canary,
    'confidentiality' => 'high', 'rpo_hours' => 4,
]);
$insert('businessdatas_businessprocesses', [
    'plugin_grcmanager_businessdatas_id' => $out['businessdata'],
    'plugin_grcmanager_businessprocesses_id' => (int) $out['process'],
    'data_usage' => 'create', 'comment' => $canary,
]);
$insert('businessdatas_items', [
    'plugin_grcmanager_businessdatas_id' => $out['businessdata'],
    'itemtype' => 'Computer', 'items_id' => (int) $ids['computer_A'], 'role' => 'storage', 'comment' => $canary,
]);
