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
 * Issue #1225 : faux serveur de l'API publique de Mantra derrière le serveur intégré de PHP, pour
 * les essais dans le navigateur (données fictives, voir MockMantra) :
 *
 *   php -S 0.0.0.0:8098 tests/mock-mantra/router.php
 *
 * Adresse à régler dans le connecteur : http://<hôte>:8098/v1 (adresses internes autorisées).
 */

require_once dirname(__DIR__) . '/Unit/Mock/MockMantra.php';

$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = [];
parse_str((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
$headers = function_exists('getallheaders') ? (array) getallheaders() : [];

$response = (new \GlpiPlugin\Grcmanager\Tests\Mock\MockMantra())->handle(
    (string) $_SERVER['REQUEST_METHOD'],
    $path,
    $query,
    array_map('strval', $headers),
    (string) file_get_contents('php://input')
);
http_response_code($response['status']);
header('Content-Type: application/json');
echo $response['body'];

return true;
