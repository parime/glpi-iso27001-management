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
 * Issue #1254 : faux serveur ManageEngine OpManager derrière le serveur intégré de PHP, pour les
 * essais dans le navigateur (données fictives, voir MockOpManager, écrit d'après la documentation
 * officielle de l'API REST).
 *
 *   php -S 0.0.0.0:8098 tests/mock-opmanager/router.php
 *
 * Dans GLPI : type de NMS « ManageEngine OpManager », adresse http://<hôte>:8098 (adresses internes
 * autorisées), clé d'API mockviewerkey (fictive) ; mockhistorykey pour une lecture tronquée (historique
 * au-delà de la limite de lecture du pilote, issue #1281).
 */

require_once dirname(__DIR__) . '/Unit/Mock/MockOpManager.php';

$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = [];
parse_str((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
$headers = function_exists('getallheaders') ? (array) getallheaders() : [];

$response = (new \GlpiPlugin\Grcmanager\Tests\Mock\MockOpManager())->handle(
    (string) $_SERVER['REQUEST_METHOD'],
    $path,
    array_map('strval', array_filter($query, 'is_scalar')),
    array_map('strval', $headers)
);
http_response_code($response['status']);
header('Content-Type: application/json');
if ($response['retry_after'] > 0) {
    header('Retry-After: ' . $response['retry_after']);
}
echo $response['body'];

return true;
