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

// Issue #1896 : palier et commentaires piégés des ressources du processus piégé (onglet, plan en PDF).

$xssNeeds = ['plugin_grcmanager_businessprocesses_id' => (int) $out['process']];
$insert('recoverylevels', $xssNeeds + ['horizon_hours' => 4, 'activity_percent' => 30, 'description' => $canary]);
$DB->insert('glpi_locations', ['name' => $canary, 'completename' => $canary, 'entities_id' => (int) $ids['a']]);
foreach (
    ['Location' => (int) $DB->insertId(), 'Computer' => (int) $ids['computer_A'], 'User' => 2] as $type => $itemsId
) {
    $insert('recoveryresources', $xssNeeds + ['itemtype' => $type, 'items_id' => $itemsId, 'comment' => $canary]);
}
