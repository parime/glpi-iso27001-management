<?php

/**
 * Issue #1508 (lot 1) : risque professionnel piégé (risque, unité de travail, exposition, mesures,
 * actions) de l'entité A. Fragment inclus par tests/security/setup.php xss, vérifié par
 * xss-check.d/1508-risques-professionnels.sh (liste et fiche).
 */

$update('occupationalrisks', [
    'name'              => mb_substr($canary, 0, 255),
    'work_unit'         => mb_substr($canary, 0, 255),
    'exposure'          => $canary,
    'existing_measures' => $canary,
    'planned_actions'   => $canary,
], (int) $ids['occupational_risk_A']);
