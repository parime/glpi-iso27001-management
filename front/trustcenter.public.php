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
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules as Rules;
use GlpiPlugin\Grcmanager\TrustCenter;
use GlpiPlugin\Grcmanager\TrustCenterToken;

// Issue #874 : page de confiance publique, sans session GLPI (Firewall::STRATEGY_NO_CHECK, setup.php),
// sur le modèle du portail fournisseur (#865). Désactivée par défaut : « introuvable » tant que
// l'administrateur ne l'a pas ouverte. Elle ne montre que les éléments publiés ; le contenu d'un
// élément réservé (accord de confidentialité) seulement avec un jeton actif (32 octets, empreinte
// SHA-256 seule en base, comparaison en temps constant, expiration, révocation) dont les entités
// couvrent celle de l'élément. Téléchargements par clé aléatoire, jamais par identifiant. Lecture
// seule (GET), débit limité par adresse IP et par jeton, chaque consultation avec un jeton journalisée.

header('Content-Security-Policy: default-src \'none\'; style-src \'self\'; img-src \'self\' data:; font-src \'self\'; '
    . 'form-action \'none\'; frame-ancestors \'none\'; base-uri \'none\'');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');

$render = static function (int $status, array $data): void {
    http_response_code($status);
    TemplateRenderer::getInstance()->display('@grcmanager/trust_center_public.html.twig', $data + [
        'state' => 'invalid',
        'title' => TrustCenter::getTypeName(),
        'lang'  => substr((string) ($_SESSION['glpilanguage'] ?? 'en_GB'), 0, 2),
    ]);
};

if (!TrustCenter::isEnabled()) {
    $render(404, []);

    return;
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    $render(405, []);

    return;
}
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
if (!TrustCenter::hit('ip|' . $ip, TrustCenter::LIMIT_IP)) {
    $render(429, ['state' => 'limit']);

    return;
}

// Jeton facultatif : sans lui, seuls les éléments publics sont ouverts.
$token = null;
$tokenEntities = null;
$clearToken = '';
if (isset($_GET['t'])) {
    $token = TrustCenterToken::findByToken($_GET['t']);
    if ($token === null) {
        if (!TrustCenter::hit('bad|' . $ip, TrustCenter::LIMIT_BAD_TOKEN)) {
            $render(429, ['state' => 'limit']);

            return;
        }
        AuditLog::record('access_denied', TrustCenterToken::class, 0, 0, 'denied', [
            'reason' => 'unknown_token', 'public' => 1,
        ]);
        $render(404, []);

        return;
    }
    if (!TrustCenter::hit('token|' . (string) $token['token_hash'], TrustCenter::LIMIT_TOKEN)) {
        $render(429, ['state' => 'limit']);

        return;
    }
    $status = Rules::tokenStatus($token, date('Y-m-d H:i:s'));
    if ($status !== Rules::STATUS_ACTIVE) {
        AuditLog::record('access_denied', TrustCenterToken::class, (int) $token['id'], 0, 'denied', [
            'reason' => $status, 'public' => 1,
        ]);
        $render(410, ['state' => 'closed']);

        return;
    }
    $tokenEntities = TrustCenterToken::entities($token);
    $clearToken = (string) $_GET['t'];
}

if (isset($_GET['d'])) {
    $download = TrustCenter::download($_GET['d'], $tokenEntities);
    if ($download === null) {
        $render(404, []);

        return;
    }
    if ($token !== null && Rules::normalizeAudience($download['row']['audience']) === Rules::AUDIENCE_NDA) {
        TrustCenterToken::recordAccess($token, TrustCenterToken::EVENT_DOWNLOAD, (int) $download['row']['id']);
    }
    // Le fichier est servi en pièce jointe : jamais affiché ni interprété par le navigateur.
    header('Content-Security-Policy: default-src \'none\'; sandbox');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $download['name'] . '"');
    header('Content-Length: ' . (string) filesize($download['path']));
    readfile($download['path']);
    exit;
}

if ($token !== null) {
    TrustCenterToken::recordAccess($token, TrustCenterToken::EVENT_VIEW);
}
$render(200, TrustCenter::publicData($tokenEntities, $token, $clearToken));
