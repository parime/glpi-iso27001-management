<?php

/**
 * Issue #1508 (lot 2) : événement piégé (objet, unité de travail, référence, faits, analyse, actions) de
 * l'entité A. Fragment inclus par tests/security/setup.php xss, vérifié par
 * xss-check.d/1508-accidents-incidents.sh (liste et fiche).
 */

$update('workincidents', [
    'name'                  => mb_substr($canary, 0, 255),
    'work_unit'             => mb_substr($canary, 0, 255),
    'declaration_reference' => mb_substr($canary, 0, 255),
    'description'           => $canary,
    'analysis'              => $canary,
    'actions'               => $canary,
], (int) $ids['work_incident_A']);
