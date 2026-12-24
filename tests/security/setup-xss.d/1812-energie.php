<?php

/**
 * Issue #1812 : usage énergétique, indicateur de performance énergétique et action énergie piégés de
 * l'entité A (textes libres). Fragment inclus par tests/security/setup.php xss, vérifié par
 * xss-check.d/1812-energie.sh (listes, fiches et page des exigences).
 */

$update('energyuses', [
    'name'                      => mb_substr($canary, 0, 255),
    'relevant_variables'        => $canary,
    'people_involved'           => $canary,
    'improvement_opportunities' => $canary,
    'comment'                   => $canary,
], (int) $ids['energy_use_A']);
$update('energyindicators', [
    'name'          => mb_substr($canary, 0, 255),
    'unit'          => mb_substr($canary, 0, 64),
    'normalisation' => $canary,
    'data_source'   => $canary,
    'comment'       => $canary,
], (int) $ids['energy_indicator_A']);
$update('energyactions', [
    'name'                => mb_substr($canary, 0, 255),
    'description'         => $canary,
    'verification_method' => $canary,
    'comment'             => $canary,
], (int) $ids['energy_action_A']);
$update('energyconsumptions', [
    'name'    => mb_substr($canary, 0, 255),
    'comment' => $canary,
], (int) $ids['energy_consumption_A']);
