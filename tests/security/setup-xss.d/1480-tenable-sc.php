<?php

/**
 * Issue #1480 : hôte piégé lu dans Tenable Security Center (nom, système, NetBIOS), sans ordinateur
 * dans GLPI, dans l'entité A : listé par la carte Tenable Security Center de la page des rapports de
 * scanners. Rejouable : l'hôte est retrouvé par son uuid. Fragment inclus par tests/security/setup.php xss.
 */

$DB->updateOrInsert('glpi_plugin_grcmanager_tenableschosts', [
    'entities_id'  => (int) $ids['a'],
    'name'         => $canary,
    'ip'           => '192.0.2.99',
    'os'           => $canary,
    'netbios'      => $canary,
    'computers_id' => 0,
    'last_seen'    => date('Y-m-d H:i:s'),
], ['uuid' => '00000000-0000-4000-8000-000000001480']);
