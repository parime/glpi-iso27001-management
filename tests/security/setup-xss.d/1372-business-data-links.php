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

// Issue #1372 : étude EBIOS RM et valeur métier piégées (entité A) citant la donnée piégée ; le
// traitement piégé cite aussi la donnée piégée.

$out['bd_study'] = $insert('ebiosstudies', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'scope' => $canary,
]);
$bdValue = $insert('ebiosvalues', [
    'plugin_grcmanager_ebiosstudies_id' => $out['bd_study'], 'name' => $canary, 'description' => $canary,
]);
$insert('businessdatas_ebiosvalues', [
    'plugin_grcmanager_businessdatas_id' => (int) $out['businessdata'],
    'plugin_grcmanager_ebiosvalues_id'   => $bdValue,
]);
$insert('processingactivities_items', [
    'plugin_grcmanager_processingactivities_id' => (int) $out['processing'],
    'itemtype'                                  => \GlpiPlugin\Grcmanager\BusinessData::class,
    'items_id'                                  => (int) $out['businessdata'],
]);
