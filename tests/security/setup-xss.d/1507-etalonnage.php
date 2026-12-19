<?php

/**
 * Issue #1507 (lot 4) : étalonnage piégé (organisme, référence du certificat, commentaire) et
 * commentaire piégé du plan de l'ordinateur de A. Fragment inclus par tests/security/setup.php xss,
 * vérifié par xss-check.d/1507-etalonnage.sh (onglet « Étalonnage » et liste à échéance).
 */

$update('calibrationplans', ['comment' => $canary], (int) $ids['calibration_plan_A']);
$out['calibration_record'] = $insert('calibrationrecords', [
    'plugin_grcmanager_calibrationplans_id' => (int) $ids['calibration_plan_A'],
    'entities_id'                           => (int) $DB->request([
        'SELECT' => 'entities_id', 'FROM' => 'glpi_plugin_grcmanager_calibrationplans',
        'WHERE'  => ['id' => (int) $ids['calibration_plan_A']],
    ])->current()['entities_id'],
    'calibration_date'      => '2019-06-01',
    'due_date'              => '2020-06-01',
    'result'                => 'nonconforming',
    'performer'             => mb_substr($canary, 0, 255),
    'certificate_reference' => mb_substr($canary, 0, 255),
    'comment'               => $canary,
]);
