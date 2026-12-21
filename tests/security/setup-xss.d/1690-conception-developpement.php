<?php

/**
 * Issue #1690 : dossier de conception piégé (produit ou service, planification, participants, éléments
 * d'entrée et de sortie) de l'entité A et sa revue piégée (compte rendu, participants, actions). Fragment
 * inclus par tests/security/setup.php xss, vérifié par xss-check.d/1690-conception-developpement.sh
 * (liste, fiche et onglet des enregistrements).
 */

$update('designprojects', [
    'name'           => mb_substr($canary, 0, 255),
    'planned_stages' => $canary,
    'participants'   => $canary,
    'inputs'         => $canary,
    'outputs'        => $canary,
], (int) $ids['design_A']);
$update('designprojectrecords', [
    'summary'      => $canary,
    'participants' => mb_substr($canary, 0, 255),
    'result'       => 'actions',
    'actions'      => $canary,
], (int) $ids['design_record_A']);
