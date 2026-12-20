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
 * Issue #1635 : faux serveur Proxmox VE (API REST, GET seulement) derrière le serveur intégré de PHP,
 * pour les essais dans le navigateur de plusieurs connexions. Réponses fictives des fichiers
 * tests/fixtures/virtualization/<nom>-api-example-test.json, bâties sur le schéma officiel
 * (https://pve.proxmox.com/pve-docs/api-viewer/) et l'enveloppe « data » et l'en-tête
 * « Authorization: PVEAPIToken=USER@REALM!TOKENID=UUID » (https://pve.proxmox.com/wiki/Proxmox_VE_API).
 *
 *   MOCK_PROXMOX_FIXTURE=proxmox-site-b php -S 0.0.0.0:8098 tests/mock-proxmox/router.php
 *
 * Dans GLPI : nouvelle connexion Proxmox VE, hôte <hôte>, port 8098, case HTTP cochée (adresses
 * internes autorisées), identifiant de jeton audit@pve!grc et un secret quelconque (fictif).
 */

$fixture = preg_replace('/[^a-z0-9\-]/', '', (string) (getenv('MOCK_PROXMOX_FIXTURE') ?: 'proxmox'));
$answers = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/fixtures/virtualization/' . $fixture . '-api-example-test.json'),
    true
);
$headers = function_exists('getallheaders') ? array_change_key_case((array) getallheaders()) : [];
header('Content-Type: application/json;charset=UTF-8');
if (!str_starts_with((string) ($headers['authorization'] ?? ''), 'PVEAPIToken=')) {
    http_response_code(401);
    echo '{"data":null}';

    return true;
}
if ((string) $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(501);
    echo '{"data":null}';

    return true;
}
$uri = (string) $_SERVER['REQUEST_URI'];
$path = substr((string) parse_url($uri, PHP_URL_PATH), strlen('/api2/json'));
$query = (string) parse_url($uri, PHP_URL_QUERY);
$key = $path . ($query !== '' ? '?' . $query : '');
if (!is_array($answers) || !isset($answers[$key])) {
    http_response_code(404);
    echo '{"data":null}';

    return true;
}
echo json_encode($answers[$key]);

return true;
