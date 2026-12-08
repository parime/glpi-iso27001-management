<?php

/**
 * Issue #840 : virtualisation lue dans Proxmox VE et vCenter. Fragment inclus par tests/security/setup.php
 * xss (données piégées).
 */

// Issue #840 : VM et hôte piégés (page Virtualisation, preuve A.8.14).
$DB->update(
    'glpi_plugin_grcmanager_virtualmachines',
    [
        'name' => mb_substr($canary, 0, 255), 'guest_os' => mb_substr($canary, 0, 255),
        'host' => mb_substr($canary, 0, 255), 'ha_state' => mb_substr($canary, 0, 64),
    ],
    ['vm_key' => 'qemu/9300001']
);
$DB->update(
    'glpi_plugin_grcmanager_virtualhosts',
    ['name' => mb_substr($canary, 0, 255), 'cluster' => mb_substr($canary, 0, 255)],
    ['host_key' => 'node/pve-securite-a']
);
$out['control_a814'] = (int) ($DB->request([
    'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_controls', 'WHERE' => ['code' => 'A.8.14'], 'LIMIT' => 1,
])->current()['id'] ?? 0);
