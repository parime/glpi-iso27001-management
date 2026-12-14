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

// Issue #1372 : une étude EBIOS RM par entité, dont la valeur métier cite la donnée métier de son
// entité ; la donnée de A est aussi citée par le traitement RGPD de A (sans être marquée « données
// personnelles »). Données fictives, retrouvées si le script est relancé.

use GlpiPlugin\Grcmanager\EbiosStudy;
use GlpiPlugin\Grcmanager\Install\BusinessDataTables;
use GlpiPlugin\Grcmanager\ProcessingActivity;

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['bd_study_' . $suffix] = $add(new EbiosStudy(), [
        'name'        => 'Etude donnees metier securite ' . $suffix,
        'entities_id' => $entity,
    ]);
    $ids['bd_value_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_ebiosvalues', [
        'plugin_grcmanager_ebiosstudies_id' => (int) $ids['bd_study_' . $suffix],
        'name'                              => 'Valeur donnee metier securite ' . $suffix,
    ]);
    $ids['bd_ebios_' . $suffix] = $insertOnce(BusinessDataTables::EBIOS_VALUES, [
        'plugin_grcmanager_businessdatas_id' => (int) $ids['businessdata_' . $suffix],
        'plugin_grcmanager_ebiosvalues_id'   => (int) $ids['bd_value_' . $suffix],
    ]);
}
$insertOnce(ProcessingActivity::ITEMS_TABLE, [
    'plugin_grcmanager_processingactivities_id' => (int) $ids['processing_A'],
    'itemtype'                                  => \GlpiPlugin\Grcmanager\BusinessData::class,
    'items_id'                                  => (int) $ids['businessdata_A'],
]);
