<?php

/**
 * Issue #1106 : une application de A et une de B dont le depot est sur un serveur Forgejo fictif,
 * lu avec un ticket de securite ouvert. Fragment inclus par tests/security/setup.php (rejouable :
 * $add et $insertOnce retrouvent les lignes existantes).
 */

foreach (['A' => $a, 'B' => $b] as $suffix1106 => $entity1106) {
    $appliance1106 = $add(new Appliance(), [
        'name' => 'Application Forgejo securite ' . $suffix1106, 'entities_id' => $entity1106,
    ]);
    $ids['appliance_forgejo_' . $suffix1106] = $appliance1106;
    $insertOnce('glpi_plugin_grcmanager_coderepositories', [
        'appliances_id' => $appliance1106, 'provider' => 'forgejo', 'repository' => 'demo/forgejo-' . $suffix1106,
        'status' => 'ok', 'dependency_scan' => 'unavailable', 'secret_scan' => 'unavailable',
        'code_scan' => 'unavailable', 'issue_scan' => 'ok',
        'date_read' => date('Y-m-d H:i:s'), 'date_attempt' => date('Y-m-d H:i:s'),
    ]);
    $insertOnce('glpi_plugin_grcmanager_codesecurityalerts', [
        'appliances_id' => $appliance1106, 'provider' => 'forgejo', 'category' => 'issue',
        'alert_key' => '1106', 'severity' => 'high', 'title' => 'Ticket Forgejo securite ' . $suffix1106,
        'detail' => 'Kind/Security', 'reference' => 'CVE-2026-1106',
        'url' => 'https://forgejo.example.test/demo/forgejo-' . $suffix1106 . '/issues/1',
        'date_detected' => date('Y-m-d H:i:s', time() - 10 * 86400), 'date_import' => date('Y-m-d H:i:s'),
    ]);
}
