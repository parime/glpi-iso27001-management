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
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules as Rules;
use GlpiPlugin\Grcmanager\WhistleblowChannel;

// Issue #1441 : canal de signalement anonyme, sans session GLPI (Firewall::STRATEGY_NO_CHECK,
// setup.php), sur le modèle de la page de confiance (#874) et du lien fournisseur (#865).
// Désactivé par défaut : « introuvable » tant que l'administrateur ne l'a pas ouvert.
//
// Anonymat : aucune écriture ne garde l'adresse IP, le navigateur, un cookie ou la session ; pas
// d'entrée dans le journal d'audit du plugin (qui garde l'adresse IP) ni dans l'historique de GLPI.
// Le code de suivi ne circule que dans le corps des formulaires POST, jamais dans une adresse.
// Abus : débit limité par heure et par adresse (HMAC salé de l'adresse IP, sel effacé chaque heure),
// signalements « à modérer » au-dessus d'une limite commune, tailles maximales, aucune pièce jointe ;
// jeton CSRF contrôlé par GLPI (session anonyme, comme le lien fournisseur). Derrière un mandataire,
// l'adresse du visiteur se règle dans le serveur web (voir le tutoriel) : le code ne lit que REMOTE_ADDR.

header('Content-Security-Policy: default-src \'none\'; style-src \'self\'; img-src \'self\' data:; font-src \'self\'; '
    . 'form-action \'self\'; frame-ancestors \'none\'; base-uri \'none\'');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');

$settings = WhistleblowChannel::settings();
$render = static function (int $status, array $data) use ($settings): void {
    http_response_code($status);
    TemplateRenderer::getInstance()->display('@grcmanager/whistleblowing_public.html.twig', $data + [
        'state'      => 'form',
        'lang'       => substr((string) ($_SESSION['glpilanguage'] ?? 'en_GB'), 0, 2),
        'intro'      => $settings['intro'],
        'categories' => WhistleblowChannel::categoryLabels(),
        'max_subject' => Rules::MAX_SUBJECT,
        'max_text'   => Rules::MAX_TEXT,
        'values'     => ['category' => '', 'name' => '', 'content' => ''],
        'errors'     => [],
        'field_errors' => [],
        'notice'     => '',
        'follow_error' => false,
        'draft'      => '',
        'code'       => '',
    ]);
};

if (!$settings['enabled']) {
    $render(404, ['state' => 'disabled']);

    return;
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    $render(405, ['state' => 'invalid']);

    return;
}
if (!WhistleblowChannel::hitIp('request', Rules::LIMIT_IP_REQUESTS)) {
    $render(429, ['state' => 'limit']);

    return;
}
if ($method !== 'POST') {
    $render(200, []);

    return;
}

$action = (string) ($_POST['action'] ?? '');
if ($action === 'report') {
    $values = [
        'category' => is_string($_POST['category'] ?? null) ? $_POST['category'] : '',
        'name'     => Rules::cleanText($_POST['name'] ?? ''),
        'content'  => Rules::cleanText($_POST['content'] ?? ''),
    ];
    $result = WhistleblowChannel::receive($values);
    if ($result['status'] === 429) {
        $render(429, ['state' => 'limit']);

        return;
    }
    if ($result['error'] !== null) {
        $message = WhistleblowChannel::errorMessage($result['error']);
        $render(422, [
            'values'       => $values,
            'errors'       => [$message],
            'field_errors' => [Rules::errorField($result['error']) => $message],
        ]);

        return;
    }
    $render(200, ['state' => 'sent', 'code' => Rules::formatCode($result['code'])]);

    return;
}

if ($action === 'follow' || $action === 'message') {
    // Trop de codes faux depuis cette adresse : refusé avant toute recherche.
    if (!WhistleblowChannel::hitIp('bad-code', Rules::LIMIT_IP_BAD_CODE, false)) {
        $render(429, ['state' => 'limit']);

        return;
    }
    $report = WhistleblowChannel::findByCode($_POST['code'] ?? null);
    if ($report === null) {
        if (!WhistleblowChannel::hitIp('bad-code', Rules::LIMIT_IP_BAD_CODE)) {
            $render(429, ['state' => 'limit']);

            return;
        }
        $render(422, ['state' => 'form', 'follow_error' => true]);

        return;
    }
    $code = Rules::formatCode((string) Rules::normalizeCode($_POST['code']));
    $data = ['notice' => ''];
    if ($action === 'message') {
        if (!WhistleblowChannel::hit('code|' . (string) $report['code_hash'], Rules::LIMIT_CODE_MESSAGES)) {
            $render(429, ['state' => 'limit']);

            return;
        }
        $error = WhistleblowChannel::addReporterMessage($report, $_POST['content'] ?? '');
        if ($error !== null) {
            $message = WhistleblowChannel::errorMessage($error);
            $render(422, WhistleblowChannel::followUpData($report, $code) + [
                'errors'  => [$message],
                'field_errors' => [Rules::errorField($error) => $message],
                'draft'   => Rules::cleanText($_POST['content'] ?? ''),
            ]);

            return;
        }
        $data['notice'] = 'sent';
    }
    $render(200, WhistleblowChannel::followUpData($report, $code) + $data);

    return;
}

$render(400, ['state' => 'invalid']);
