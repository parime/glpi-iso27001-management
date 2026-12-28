<?php

/**
 * Issue #1902 : variable, référence validée (nom figé dans le modèle, commentaire, changement majeur)
 * piégées de l'indicateur énergétique de l'entité A. Fragment inclus par tests/security/setup.php xss,
 * vérifié par xss-check.d/1902-reference-energie.sh.
 */

$update('energyvariables', [
    'name' => mb_substr($canary, 0, 100),
    'unit' => mb_substr($canary, 0, 64),
], (int) $ids['energy_variable_A']);
$row1902 = $DB->request([
    'FROM'  => 'glpi_plugin_grcmanager_energybaselines',
    'WHERE' => ['id' => (int) $ids['energy_baseline_A']],
])->current();
$model1902 = json_decode((string) $row1902['model'], true);
$model1902['variables'][0]['name'] = $canary;
$model1902['variables'][0]['unit'] = $canary;
$update('energybaselines', [
    'model'          => (string) json_encode($model1902, JSON_PRESERVE_ZERO_FRACTION),
    'comment'        => $canary,
    'change_date'    => '2026-02-01',
    'change_comment' => $canary,
], (int) $ids['energy_baseline_A']);
