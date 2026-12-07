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
 * Issue #1284 : faux serveur LibreNMS derrière le serveur intégré de PHP, pour les essais dans le
 * navigateur (données fictives, voir MockLibreNms, écrit d'après la documentation officielle de l'API).
 *
 *   php -S 0.0.0.0:8099 tests/mock-librenms/router.php
 *
 * Dans GLPI : type de NMS « LibreNMS », hôte <hôte>, port 8099, case HTTP cochée (adresses internes
 * autorisées), jeton d'API mockviewertoken (fictif) ; 7|mockusertoken pour un jeton sans accès à
 * /system.
 */

require_once dirname(__DIR__) . '/Unit/Mock/MockLibreNms.php';

$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = [];
parse_str((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
$headers = function_exists('getallheaders') ? (array) getallheaders() : [];

$response = (new \GlpiPlugin\Grcmanager\Tests\Mock\MockLibreNms())->handle(
    (string) $_SERVER['REQUEST_METHOD'],
    $path,
    array_map('strval', array_filter($query, 'is_scalar')),
    array_map('strval', $headers)
);
http_response_code($response['status']);
header('Content-Type: application/json');
echo $response['body'];

return true;
