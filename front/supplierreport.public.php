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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\SupplierReport;

// Issue #1445 : page publique du signalement par un fournisseur, sans session GLPI
// (Firewall::STRATEGY_NO_CHECK, setup.php). Désactivée par défaut (404). Elle s'autorise par le jeton
// du lien (SupplierReport : empreinte seule en base, un fournisseur, expiration, envois limités,
// révocable). Limitation de débit par adresse IP et par jeton ; jeton CSRF contrôlé par GLPI
// (session anonyme) ; aucune pièce jointe ; la déclaration reçue attend le tri du RSSI.

header('Content-Security-Policy: default-src \'none\'; style-src \'self\'; img-src \'self\' data:; font-src \'self\'; '
    . 'form-action \'self\'; frame-ancestors \'none\'; base-uri \'none\'');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');

$response = SupplierReport::portalResponse(
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    $_POST['t'] ?? $_GET['t'] ?? '',
    $_POST,
    (string) ($_SERVER['REMOTE_ADDR'] ?? '')
);
http_response_code($response['status']);
TemplateRenderer::getInstance()->display('@grcmanager/supplier_report_portal.html.twig', $response['data'] + [
    'state' => 'invalid',
    'lang'  => substr((string) ($_SESSION['glpilanguage'] ?? 'en_GB'), 0, 2),
]);
