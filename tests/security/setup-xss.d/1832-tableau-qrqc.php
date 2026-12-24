<?php

/**
 * Issue #1832 : tableau QRQC piégé (équipe, commentaires) de l'entité A, et action suivie piégée (problème,
 * action corrective du constat de A). Fragment inclus par tests/security/setup.php xss, vérifié par
 * xss-check.d/1832-tableau-qrqc.sh (liste, fiche et tableau).
 */

$update('qrqcboards', [
    'name'    => mb_substr($canary, 0, 255),
    'comment' => $canary,
], (int) $ids['qrqc_board_A']);
$update('nonconformities', [
    'title'             => mb_substr($canary, 0, 255),
    'corrective_action' => $canary,
], (int) $ids['nc_A']);
