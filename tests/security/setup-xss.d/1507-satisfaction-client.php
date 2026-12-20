<?php

/**
 * Issue #1507 (lot 6) : retour client piégé (objet, client, description, analyse) de l'entité A.
 * Fragment inclus par tests/security/setup.php xss, vérifié par xss-check.d/1507-satisfaction-client.sh
 * (liste et fiche).
 */

$update('customerfeedbacks', [
    'name'        => mb_substr($canary, 0, 255),
    'customer'    => mb_substr($canary, 0, 255),
    'description' => $canary,
    'analysis'    => $canary,
], (int) $ids['customer_feedback_A']);
