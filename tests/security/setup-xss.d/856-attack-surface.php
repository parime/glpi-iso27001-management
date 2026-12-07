<?php

/**
 * Issue #856 : surface d'attaque externe. Fragment inclus par tests/security/setup.php xss : nom
 * découvert, émetteur, commentaire de revue et service importé piégés (entité A).
 */

use GlpiPlugin\Grcmanager\Install\AttackSurfaceTables;

$DB->update(AttackSurfaceTables::HOSTS, [
    'issuer'         => mb_substr($canary, 0, 255),
    'review_comment' => mb_substr($canary, 0, 255),
], ['hostname' => 'oublie.surface-a.example']);
$DB->update(AttackSurfaceTables::SERVICES, [
    'service'   => mb_substr($canary, 0, 128),
    'product'   => mb_substr($canary, 0, 255),
    'hostnames' => $canary,
], ['ip' => '192.0.2.50', 'port' => 8443]);
// Mesure A.5.9 (preuve de la surface d'attaque externe).
$out['control_a59'] = (int) ($DB->request([
    'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_controls', 'WHERE' => ['code' => 'A.5.9'], 'LIMIT' => 1,
])->current()['id'] ?? 0);
