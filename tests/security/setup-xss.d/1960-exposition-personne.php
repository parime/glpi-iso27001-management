<?php

/**
 * Issue #1960 : exposition dont la fuite, le site et un type de donnée inconnu du plugin sont piégés :
 * fiche, liste et onglet de la fiche utilisateur. Fragment inclus par tests/security/setup.php xss.
 */

$out['breach_exposure'] = $insert('breachexposures', [
    'users_id'      => 2,
    'email'         => '',
    'breach_name'   => 'xss-1960-' . bin2hex(random_bytes(4)),
    'breach_title'  => $canary,
    'breach_domain' => $canary,
    'data_classes'  => json_encode(['Passwords', $canary]),
    'status'        => 'new',
    'comment'       => $canary,
]);
