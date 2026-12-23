<?php

/**
 * Issue #1797 : nom de site piege sur une connexion SentinelOne (onglet Connecteurs de la
 * configuration, filtre par site des vulnerabilites du parc). Fragment inclus par
 * tests/security/setup.php xss.
 */

$update('sentineloneconnections', ['name' => $canary], (int) $ids['s1_connection_A']);
