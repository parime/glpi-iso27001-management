<?php

/**
 * Issue #840 : virtualisation lue dans Proxmox VE et vCenter. Fragment inclus par tests/security/setup.php
 * (jeu de données) : un hyperviseur Proxmox VE fictif configuré (le module n'est actif qu'ainsi ; aucune
 * lecture n'est lancée, la lecture automatique reste désactivée) et, par entité, un hôte et une VM absente
 * de GLPI avec un instantané ancien. Rejouable sans doublon.
 *
 * Nommé « 0840 » pour passer avant 1037-menu-sections.php : le menu relevé par ce fragment doit
 * déjà compter l'onglet Virtualisation (visible seulement avec un hyperviseur configuré), sinon la
 * première et la deuxième exécution du script ne relèvent pas les mêmes pages.
 */

use GlpiPlugin\Grcmanager\Install\VirtualizationTables;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections;

// Issue #1635 : connexions multiples ; celle du jeu de données est retrouvée par son nom.
$virtConnection = 0;
foreach (VirtualizationConnections::all() as $connection) {
    if ($connection['name'] === 'Proxmox securite') {
        $virtConnection = $connection['id'];
    }
}
if ($virtConnection === 0) {
    $virtConnection = VirtualizationConnections::save(0, [
        'name'       => 'Proxmox securite',
        'source'     => 'proxmox',
        'url'        => 'https://pve-securite.example.test:8006',
        'identity'   => 'audit@pve!securite',
        'secret'     => 'secret-fictif-securite',
        'verify_tls' => true,
    ])['id'];
}
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $vmKey = 'qemu/' . ('A' === $suffix ? '9300001' : '9300002');
    if (countElementsInTable(VirtualizationTables::VMS, ['vm_key' => $vmKey]) === 0) {
        $now = date('Y-m-d H:i:s');
        $DB->insert(VirtualizationTables::HOSTS, [
            'entities_id' => $entity, 'is_recursive' => 0, 'source' => 'proxmox',
            VirtualizationTables::CONNECTION_FK => $virtConnection,
            'host_key' => 'node/pve-securite-' . strtolower($suffix), 'name' => 'pve-securite-' . strtolower($suffix),
            'cluster' => '', 'state' => 'online', 'date_import' => $now,
        ]);
        $DB->insert(VirtualizationTables::VMS, [
            'entities_id' => $entity, 'is_recursive' => 0, 'source' => 'proxmox', 'vm_key' => $vmKey,
            VirtualizationTables::CONNECTION_FK => $virtConnection,
            'name' => 'VM virt securite ' . $suffix, 'guest_type' => 'qemu',
            'host' => 'pve-securite-' . strtolower($suffix), 'cluster' => '', 'power_state' => 'running',
            'guest_os' => 'Linux', 'guest_hostname' => '', 'guest_ips' => '', 'bios_uuid' => '',
            'is_template' => 0, 'ha' => 'none', 'ha_state' => '', 'snapshot_count' => 1,
            'date_snapshot_oldest' => date('Y-m-d H:i:s', time() - 90 * DAY_TIMESTAMP), 'date_import' => $now,
        ]);
    }
}
