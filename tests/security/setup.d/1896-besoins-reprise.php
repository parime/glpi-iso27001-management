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

// Issue #1896 : niveau minimal d'activité et ressources de reprise d'un processus par entité. Le site de
// repli de A sert aussi au processus de B (compté, jamais nommé, pour un profil limité à A).

use GlpiPlugin\Grcmanager\Install\RecoveryNeedsTables;

$ids['recovery_site'] = $add(new Location(), ['name' => 'Repli securite A', 'entities_id' => $a]);
foreach (['A', 'B'] as $suffix) {
    $fk = ['plugin_grcmanager_businessprocesses_id' => (int) $ids['process_' . $suffix]];
    $insertOnce(RecoveryNeedsTables::LEVELS, $fk + [
        'horizon_hours' => 4, 'activity_percent' => 30, 'min_staff' => 5,
        'description' => 'Palier securite ' . $suffix,
    ]);
    $ids['recoverysite_' . $suffix] = $insertOnce(RecoveryNeedsTables::RESOURCES, $fk + [
        'itemtype' => 'Location', 'items_id' => (int) $ids['recovery_site'],
        'from_hours' => 4, 'comment' => 'Site securite ' . $suffix,
    ]);
    $ids['recoveryitem_' . $suffix] = $insertOnce(RecoveryNeedsTables::RESOURCES, $fk + [
        'itemtype' => 'Computer', 'items_id' => (int) $ids['computer_' . $suffix],
        'from_hours' => 4, 'comment' => 'Poste securite ' . $suffix,
    ]);
}
$insertOnce(RecoveryNeedsTables::SITES, ['locations_id' => (int) $ids['recovery_site'], 'capacity' => 2]);
