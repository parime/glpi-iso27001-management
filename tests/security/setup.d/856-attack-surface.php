<?php

/**
 * Issue #856 : surface d'attaque externe passive. Fragment inclus par tests/security/setup.php
 * (jeu de données) : par entité, un domaine surveillé non activé, un nom découvert inconnu de
 * l'inventaire et un service importé (aucune requête vers un service extérieur). Rejouable sans doublon.
 */

use GlpiPlugin\Grcmanager\Install\AttackSurfaceTables;

foreach (['a' => $a, 'b' => $b] as $suffix => $entity) {
    $surfaceDomain = ['entities_id' => $entity, 'name' => 'surface-' . $suffix . '.example'];
    if (countElementsInTable(AttackSurfaceTables::DOMAINS, $surfaceDomain) === 0) {
        $DB->insert(AttackSurfaceTables::DOMAINS, $surfaceDomain + [
            'is_active'     => 0,
            'date_creation' => date('Y-m-d H:i:s'),
            'date_mod'      => date('Y-m-d H:i:s'),
        ]);
    }
    $surfaceDomainId = (int) ($DB->request([
        'SELECT' => 'id', 'FROM' => AttackSurfaceTables::DOMAINS, 'WHERE' => $surfaceDomain, 'LIMIT' => 1,
    ])->current()['id'] ?? 0);
    $surfaceHost = ['entities_id' => $entity, 'hostname' => 'oublie.surface-' . $suffix . '.example'];
    if (countElementsInTable(AttackSurfaceTables::HOSTS, $surfaceHost) === 0) {
        $DB->insert(AttackSurfaceTables::HOSTS, $surfaceHost + [
            'plugin_grcmanager_attacksurfacedomains_id' => $surfaceDomainId,
            'sources'       => 'ct',
            'cert_count'    => 1,
            'first_seen'    => date('Y-m-d H:i:s', strtotime('-400 days')),
            'cert_expiry'   => date('Y-m-d H:i:s', strtotime('+40 days')),
            'issuer'        => 'Autorite fictive',
            'date_creation' => date('Y-m-d H:i:s'),
            'date_mod'      => date('Y-m-d H:i:s'),
        ]);
    }
    $ids['attack_surface_host_' . $suffix] = (int) ($DB->request([
        'SELECT' => 'id', 'FROM' => AttackSurfaceTables::HOSTS, 'WHERE' => $surfaceHost, 'LIMIT' => 1,
    ])->current()['id'] ?? 0);
    $surfaceService = [
        'entities_id' => $entity,
        'source'      => 'shodan',
        'ip'          => $suffix === 'a' ? '192.0.2.50' : '198.51.100.50',
        'port'        => 8443,
        'transport'   => 'tcp',
    ];
    if (countElementsInTable(AttackSurfaceTables::SERVICES, $surfaceService) === 0) {
        $DB->insert(AttackSurfaceTables::SERVICES, $surfaceService + [
            'product'     => 'Service fictif ' . strtoupper($suffix),
            'hostnames'   => 'oublie.surface-' . $suffix . '.example',
            'vulns'       => 'CVE-2026-0001',
            'observed_at' => date('Y-m-d H:i:s'),
            'date_import' => date('Y-m-d H:i:s'),
        ]);
    }
}
