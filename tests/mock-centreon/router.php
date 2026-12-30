<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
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
 * Issue #1969 : faux serveur Centreon derrière le serveur intégré de PHP, pour les essais dans le
 * navigateur (données fictives, voir MockCentreon, écrit d'après la spécification OpenAPI officielle).
 *
 *   php -S 0.0.0.0:8096 tests/mock-centreon/router.php
 *
 * Dans GLPI : type de NMS « Centreon », hôte <hôte>, port 8096, case HTTP cochée (adresses internes
 * autorisées), jeton d'API mockcentreonviewertoken (fictif).
 */

require_once dirname(__DIR__) . '/Unit/Mock/MockCentreon.php';

$uri = (string) $_SERVER['REQUEST_URI'];
$response = (new \GlpiPlugin\Grcmanager\Tests\Mock\MockCentreon())->handle(
    (string) $_SERVER['REQUEST_METHOD'],
    (string) parse_url($uri, PHP_URL_PATH),
    (string) parse_url($uri, PHP_URL_QUERY),
    array_map('strval', function_exists('getallheaders') ? (array) getallheaders() : [])
);
http_response_code($response['status']);
header('Content-Type: application/json');
echo $response['body'];

return true;
