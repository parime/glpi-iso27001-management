<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * Portions Copyright (C) 2026 Teguh DHAMAR (NMS Integration)
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

/*
 * Issue #1284 : faux serveur Paessler PRTG (API classique) derrière le serveur intégré de PHP, pour
 * les essais dans le navigateur (données fictives, voir MockPrtg, écrit d'après la documentation
 * officielle).
 *
 *   php -S 0.0.0.0:8097 tests/mock-prtg/router.php
 *
 * Dans GLPI : type de NMS « Paessler PRTG », hôte <hôte>, port 8097, case HTTP cochée (adresses
 * internes autorisées), clé d'API mockprtgviewerkey (fictive).
 */

require_once dirname(__DIR__) . '/Unit/Mock/MockPrtg.php';

$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
// Chaîne de requête brute : filter_status peut revenir (OU), parse_str() n'en garderait qu'un.
$query = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY);
$headers = function_exists('getallheaders') ? (array) getallheaders() : [];

$response = (new \GlpiPlugin\Grcmanager\Tests\Mock\MockPrtg())->handle(
    (string) $_SERVER['REQUEST_METHOD'],
    $path,
    $query,
    array_map('strval', $headers)
);
http_response_code($response['status']);
header('Content-Type: application/json');
echo $response['body'];

return true;
