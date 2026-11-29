<?php

/**
 * Issue #1200 : projet piege (nom) et politique piegee (titre, $out['policy']) relies au risque de
 * A comme elements de son plan de traitement ; description d'action piegee. Fragment inclus par
 * tests/security/setup.php xss.
 */

$DB->insert('glpi_projects', [
    'name'          => $canary,
    'entities_id'   => (int) $ids['a'],
    'is_recursive'  => 0,
    'percent_done'  => 25,
    'date_creation' => date('Y-m-d H:i:s'),
]);
$out['project_1200'] = (int) $DB->insertId();
$linked1200 = ['Project' => $out['project_1200'], 'GlpiPlugin\\Grcmanager\\Policy' => (int) $out['policy']];
foreach ($linked1200 as $itemtype => $itemsId) {
    $insert('risktreatmentactions', [
        'plugin_grcmanager_risks_id' => (int) $ids['treatment_risk_A'],
        'entities_id'                => (int) $ids['a'],
        'itemtype'                   => $itemtype,
        'items_id'                   => $itemsId,
        'description'                => $canary,
        'users_id'                   => 2,
        'status'                     => 'planned',
        'date_creation'              => date('Y-m-d H:i:s'),
    ]);
}
