<?php

/**
 * Issue #1871 : zones et conduits IEC 62443. Fragment inclus par tests/security/setup.php (jeu de données),
 * lu par access-matrix.d/1871-iec-62443-zones.sh ; référentiel déjà coché par 1871-iec-62443.php.
 * La zone de A contient aussi l'ordinateur et un risque de B : ils ne doivent pas être nommés à qui ne lit
 * que A. Rien n'est recréé au second passage.
 */

use GlpiPlugin\Grcmanager\Iec62443Zone;

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['iec62443_zone_' . $suffix] = $add(new Iec62443Zone(), [
        'name'            => 'Zone commande securite ' . $suffix,
        'entities_id'     => $entity,
        'kind'            => 'zone',
        'target_levels'   => array_fill(1, 7, 2),
        'achieved_levels' => array_fill(1, 7, 1),
    ]);
    $insertOnce('glpi_plugin_grcmanager_iec62443zones_items', [
        'plugin_grcmanager_iec62443zones_id' => $ids['iec62443_zone_A'],
        'itemtype'                           => 'Computer',
        'items_id'                           => $ids['computer_' . $suffix],
    ]);
    $insertOnce('glpi_plugin_grcmanager_risks_items', [
        'plugin_grcmanager_risks_id' => $ids['taxonomy_risk_' . $suffix],
        'itemtype'                   => Iec62443Zone::class,
        'items_id'                   => $ids['iec62443_zone_A'],
    ]);
}
$ids['iec62443_zone_A2'] = $add(new Iec62443Zone(), [
    'name' => 'Zone supervision securite A', 'entities_id' => $a, 'kind' => 'zone',
]);
$ids['iec62443_conduit_A'] = $add(new Iec62443Zone(), [
    'name'                                      => 'Conduit securite A',
    'entities_id'                               => $a,
    'kind'                                      => 'conduit',
    'protections'                               => 'Pare-feu fictif',
    'plugin_grcmanager_iec62443zones_id_first'  => $ids['iec62443_zone_A'],
    'plugin_grcmanager_iec62443zones_id_second' => $ids['iec62443_zone_A2'],
]);
