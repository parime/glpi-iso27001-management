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

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use CommonGLPI;
use Computer;
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\VirtualizationConnectorBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\VirtualizationTables;
use GlpiPlugin\Grcmanager\Services\Reconciliation\HostMatchRules;
use GlpiPlugin\Grcmanager\Services\Virtualization\ProxmoxClient;
use GlpiPlugin\Grcmanager\Services\Virtualization\VCenterClient;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;
use Html;
use Session;

/**
 * Issue #840 : virtualisation lue dans Proxmox VE et vCenter, en LECTURE SEULE, pour les mesures
 * A.5.9 (inventaire des actifs) et A.8.14 (redondance des moyens de traitement).
 *
 * - Lecture sur clic (ou par la tâche automatique, désactivée par défaut) des hôtes, clusters et VM
 *   de chaque hyperviseur configuré : état, système invité, identifiant SMBIOS, haute
 *   disponibilité, instantanés (Proxmox VE). Une lecture en échec ne remplace pas la précédente.
 * - VM rapprochées des ordinateurs de GLPI (identifiant SMBIOS, puis nom, nom d'hôte, adresse IP) ;
 *   VM absentes de GLPI listées ; instantanés plus anciens que le seuil signalés.
 * - VM critiques (classification élevée ou publication sur Internet de l'ordinateur) sans haute
 *   disponibilité, et VM d'un même processus métier ou critiques d'un même cluster concentrées sur
 *   un seul hôte.
 * - L'inventaire natif ESX de GLPI (agent, tâche d'inventaire ESX) n'est pas refait.
 * - Issue #1635 : plusieurs connexions (serveurs Proxmox VE ou vCenter non liés) ; chaque hôte et
 *   chaque VM portent leur connexion, si bien qu'une VM de même nom ou de même identifiant sur deux
 *   serveurs ne remplace pas l'autre. Rapprochement et contrôles couvrent toutes les connexions.
 *
 * Droits : droit du plugin et lecture native des ordinateurs, dans les entités de la session ;
 * modification du plugin pour lire et effacer les lectures. Rien n'est lancé ni modifié dans les
 * hyperviseurs, et rien n'est créé dans GLPI.
 */
class Virtualization extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    public const CRON_NAME = 'virtualization';

    /** Mesures dont la fiche affiche la preuve. */
    public const CONTROLS = ['A.5.9', 'A.8.14'];

    /** Lignes listées au plus par tableau (écarts d'abord). */
    public const MAX_ROWS = 300;

    /** @var array<string, mixed>|null calcul de la requête (session) */
    private static ?array $memo = null;

    public static function getTypeName($nb = 0)
    {
        return __('Virtualization', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-server-2';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/virtualization.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ)
            && (bool) Session::haveRight(Computer::$rightname, READ);
    }

    /** Lecture sur clic et effacement des lectures. */
    public static function canManage(): bool
    {
        return self::canView() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    /**
     * Module actif : au moins un hyperviseur configuré (onglet Connecteurs de la configuration).
     * Sinon, ni entrée de menu ni onglet sur les ordinateurs.
     */
    public static function isEnabled(): bool
    {
        return VirtualizationConfig::configuredSources() !== [];
    }

    public static function getMenuContent()
    {
        if (!self::isEnabled() || !self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public static function reset(): void
    {
        self::$memo = null;
    }

    // ------------------------------------------------------------------ Libellés.

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function haInfos(): array
    {
        return [
            Rules::HA_PROTECTED => [
                'label' => __('High availability', 'grcmanager'),
                'color' => 'success',
                'icon'  => 'ti ti-shield-check',
            ],
            Rules::HA_NONE      => [
                'label' => __('No high availability', 'grcmanager'),
                'color' => 'orange',
                'icon'  => 'ti ti-shield-off',
            ],
            Rules::HA_UNKNOWN   => [
                'label' => __('High availability unknown', 'grcmanager'),
                'color' => 'secondary',
                'icon'  => 'ti ti-help-hexagon',
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function powerInfos(): array
    {
        return [
            'running'   => [
                'label' => __('Running', 'grcmanager'), 'color' => 'success', 'icon' => 'ti ti-player-play',
            ],
            'stopped'   => [
                'label' => __('Stopped', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti ti-player-stop',
            ],
            'suspended' => [
                'label' => __('Suspended', 'grcmanager'), 'color' => 'warning', 'icon' => 'ti ti-player-pause',
            ],
        ];
    }

    /**
     * Message d'une erreur de lecture (jamais le secret ni l'adresse complète).
     */
    public static function errorMessage(string $code, string $source = Rules::SOURCE_PROXMOX): string
    {
        $name = VirtualizationConfig::SOURCE_NAMES[$source] ?? $source;

        return match ($code) {
            ProxmoxClient::ERROR_CONFIG       => $source === Rules::SOURCE_VCENTER
                ? __('Enter the address of vCenter, a read-only user and its password first.', 'grcmanager')
                : __('Enter the address of Proxmox VE, the API token ID and its secret first.', 'grcmanager'),
            ProxmoxClient::ERROR_UNAUTHORIZED => $source === Rules::SOURCE_VCENTER
                ? __('vCenter refused the user name or the password.', 'grcmanager')
                : __('Proxmox VE refused the API token: check its ID, its secret and its expiry date.', 'grcmanager'),
            ProxmoxClient::ERROR_FORBIDDEN    => $source === Rules::SOURCE_VCENTER
                ? __('vCenter refused access: give the user the "Read-only" role on the inventory.', 'grcmanager')
                : __('Proxmox VE refused access: give the token the PVEAuditor role on "/".', 'grcmanager'),
            ProxmoxClient::ERROR_INTERNAL     => sprintf(__(
                '%s has an internal address, refused by default: allow internal addresses in the plugin '
                    . 'configuration (Outgoing connections).',
                'grcmanager'
            ), $name),
            ProxmoxClient::ERROR_UNREACHABLE  => sprintf(__(
                '%s could not be reached: check the address, the network access, the GLPI proxy or the '
                    . 'certificate of the server.',
                'grcmanager'
            ), $name),
            ProxmoxClient::ERROR_REFUSED      => sprintf(
                __('Refused: the connector only reads from %s.', 'grcmanager'),
                $name
            ),
            'rights'                          => __('You are not allowed to do this.', 'grcmanager'),
            default                           => sprintf(__('%s returned an unexpected answer.', 'grcmanager'), $name),
        };
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Lit chaque connexion et remplace sa photographie précédente dans son entité de rangement.
     * Lecture complète seulement : une connexion en échec garde sa lecture précédente. $automatic :
     * tâche automatique (sans session, pas de contrôle de droits).
     *
     * @param array<int, ProxmoxClient|VCenterClient>|null $clients identifiant de connexion => client (tests)
     * @return array{error: string, sources: array<int, array{name: string, source: string, error: string,
     *     hosts: int, vms: int, truncated: bool}>}
     */
    public static function read(?array $clients = null, bool $automatic = false): array
    {
        $result = ['error' => '', 'sources' => []];
        if (!$automatic && !self::canManage()) {
            return ['error' => 'rights'] + $result;
        }
        $connections = [];
        foreach (VirtualizationConnections::configured() as $connection) {
            $connections[$connection['id']] = $connection;
        }
        if ($clients !== null) {
            $connections = array_intersect_key(
                array_column(VirtualizationConnections::all(), null, 'id'),
                $clients
            );
        }
        if ($connections === []) {
            return ['error' => ProxmoxClient::ERROR_CONFIG] + $result;
        }
        $nowDate = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        foreach ($connections as $id => $connection) {
            $fetch = ($clients[$id] ?? VirtualizationConnections::client($connection))->fetch();
            $previous = VirtualizationConnections::lastRead($id);
            $answer = ['name' => $connection['name'], 'source' => $connection['source']];
            if ($fetch['error'] !== '' || !$fetch['complete']) {
                $error = $fetch['error'] !== '' ? $fetch['error'] : ProxmoxClient::ERROR_INVALID;
                // Le bilan garde la date et les nombres de la dernière lecture réussie.
                VirtualizationConnections::saveLastRead($id, ['error' => $error, 'failed_at' => $nowDate] + $previous);
                $result['sources'][$id] = $answer + ['error' => $error, 'hosts' => 0, 'vms' => 0, 'truncated' => false];
                $result['error'] = $result['error'] !== '' ? $result['error'] : $error;
                continue;
            }
            self::store($connection, $fetch['hosts'], $fetch['vms'], $nowDate);
            $result['sources'][$id] = $answer + [
                'error'     => '',
                'hosts'     => count($fetch['hosts']),
                'vms'       => count($fetch['vms']),
                'truncated' => $fetch['truncated'],
            ];
            VirtualizationConnections::saveLastRead($id, [
                'date'      => $nowDate,
                'version'   => $fetch['version'],
                'error'     => '',
                'hosts'     => count($fetch['hosts']),
                'vms'       => count($fetch['vms']),
                'truncated' => $fetch['truncated'],
            ]);
            AuditLog::record('import', self::class, 0, 0, 'success', [
                'source'     => $automatic ? 'cron' : 'click',
                'tool'       => $connection['source'],
                'connection' => $id,
                'hosts'      => count($fetch['hosts']),
                'vms'        => count($fetch['vms']),
            ]);
        }
        self::reset();

        return $result;
    }

    /**
     * Remplace la photographie d'une connexion (quelle que soit l'entité où elle était rangée).
     *
     * @param array{id: int, source: string, use_common_entity: bool, entities_id: int} $connection
     * @param list<array<string, mixed>> $hosts
     * @param list<array<string, mixed>> $vms
     */
    private static function store(array $connection, array $hosts, array $vms, string $now): void
    {
        global $DB;

        $entity = VirtualizationConnections::entityOf($connection);
        $source = $connection['source'];
        $link = [VirtualizationTables::CONNECTION_FK => $connection['id']];
        foreach ([VirtualizationTables::HOSTS, VirtualizationTables::VMS] as $table) {
            $DB->delete($table, $link);
        }
        $cut = static fn (mixed $value, int $length = 255): string => mb_substr((string) $value, 0, $length);
        foreach ($hosts as $host) {
            $DB->insert(VirtualizationTables::HOSTS, $link + [
                'entities_id'  => $entity,
                'is_recursive' => 1,
                'source'       => $source,
                'host_key'     => $cut($host['key']),
                'name'         => $cut($host['name']),
                'cluster'      => $cut($host['cluster']),
                'state'        => $cut($host['state'], 64),
                'ha_enabled'   => $host['ha_enabled'] === null ? null : ((bool) $host['ha_enabled'] ? 1 : 0),
                'date_import'  => $now,
            ]);
        }
        foreach ($vms as $vm) {
            $DB->insert(VirtualizationTables::VMS, $link + [
                'entities_id'          => $entity,
                'is_recursive'         => 1,
                'source'               => $source,
                'vm_key'               => $cut($vm['key']),
                'name'                 => $cut($vm['name']),
                'guest_type'           => $cut($vm['type'], 16),
                'host'                 => $cut($vm['host']),
                'cluster'              => $cut($vm['cluster']),
                'power_state'          => $cut($vm['power'], 32),
                'guest_os'             => $cut($vm['os']),
                'guest_hostname'       => $cut($vm['hostname']),
                'guest_ips'            => $cut(implode(',', (array) $vm['ips']), 60000),
                'bios_uuid'            => $cut($vm['uuid'], 64),
                'is_template'          => (bool) $vm['is_template'] ? 1 : 0,
                'ha'                   => $cut($vm['ha'], 16),
                'ha_state'             => $cut($vm['ha_state'], 64),
                'snapshot_count'       => $vm['snapshot_count'] === null ? null : (int) $vm['snapshot_count'],
                'date_snapshot_oldest' => $vm['snapshot_oldest'] === null
                    ? null : date('Y-m-d H:i:s', (int) $vm['snapshot_oldest']),
                'date_import'          => $now,
            ]);
        }
    }

    /**
     * Efface les lectures des entités de rangement accessibles (entité commune et entités propres
     * des connexions ; rien n'est changé dans les hyperviseurs).
     */
    public static function clear(): bool
    {
        global $DB;

        if (!self::canManage()) {
            return false;
        }
        $entities = [VirtualizationConfig::entity()];
        foreach (VirtualizationConnections::all() as $connection) {
            $entities[] = VirtualizationConnections::entityOf($connection);
        }
        $entities = array_values(array_filter(
            array_unique($entities),
            static fn (int $entity): bool => (bool) Session::haveAccessToEntity($entity)
        ));
        if ($entities === []) {
            return false;
        }
        foreach ([VirtualizationTables::HOSTS, VirtualizationTables::VMS] as $table) {
            $DB->delete($table, ['entities_id' => $entities]);
        }
        AuditLog::record('purge', self::class, 0, 0, 'success', []);
        self::reset();

        return true;
    }

    // ------------------------------------------------------------------ Calcul.

    /**
     * Lignes des lectures visibles : entités de la session (et lectures récursives des entités
     * parentes), ou périmètre donné (KRI, tâche automatique).
     *
     * @param list<int>|null $entities
     * @return array<mixed>
     */
    private static function readingsWhere(string $table, ?array $entities): array
    {
        if ($entities === null) {
            return getEntitiesRestrictCriteria($table, '', '', true);
        }
        if ($entities === []) {
            return ['entities_id' => -1];
        }
        $ancestors = [];
        foreach ($entities as $entity) {
            foreach (getAncestorsOf('glpi_entities', $entity) as $ancestor) {
                $ancestors[(int) $ancestor] = (int) $ancestor;
            }
        }
        $or = [['entities_id' => $entities]];
        if ($ancestors !== []) {
            $or[] = ['entities_id' => array_values($ancestors), 'is_recursive' => 1];
        }

        return ['OR' => $or];
    }

    /**
     * Ordinateurs des entités données, ou de la session.
     *
     * @param list<int>|null $entities
     * @return array<string, array<string, mixed>> par clé « Computer:id »
     */
    private static function computers(?array $entities): array
    {
        global $DB;

        $table = Computer::getTable();
        $where = ['is_deleted' => 0, 'is_template' => 0]
            + ($entities === null
                ? getEntitiesRestrictCriteria($table, '', '', true)
                : [$table . '.entities_id' => $entities === [] ? [-1] : $entities]);
        $excluded = ComplianceAudit::getExcludedStateIds();
        if ($excluded !== []) {
            $where[] = ['NOT' => ['states_id' => $excluded]];
        }
        // Issue #1818 : parc actif.
        $where = ActiveFleet::restrict($where, $table);
        $assets = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'serial', 'uuid', 'entities_id'],
                'FROM'   => $table,
                'WHERE'  => $where,
            ]) as $row
        ) {
            $assets[Computer::class . ':' . (int) $row['id']] = [
                'id'          => (int) $row['id'],
                'name'        => (string) $row['name'],
                'serial'      => (string) $row['serial'],
                'uuid'        => Rules::normalizeUuid((string) $row['uuid']),
                'entities_id' => (int) $row['entities_id'],
            ];
        }

        return $assets;
    }

    /**
     * Adresses IP des ordinateurs : adresse => clé.
     *
     * @param array<string, array<string, mixed>> $assets
     * @return array<string, string>
     */
    private static function addresses(array $assets): array
    {
        global $DB;

        if ($assets === []) {
            return [];
        }
        $addresses = [];
        foreach (
            $DB->request([
                'SELECT' => ['mainitems_id', 'name'],
                'FROM'   => 'glpi_ipaddresses',
                'WHERE'  => [
                    'mainitemtype' => Computer::class,
                    'mainitems_id' => array_column($assets, 'id'),
                    'is_deleted'   => 0,
                ],
            ]) as $row
        ) {
            $addresses[(string) $row['name']] ??= Computer::class . ':' . (int) $row['mainitems_id'];
        }

        return $addresses;
    }

    /**
     * Ordinateurs critiques parmi $keys : classification C/I/D élevée ou publication sur Internet
     * (même définition que la supervision, la sauvegarde et la journalisation).
     *
     * @param list<string> $keys
     * @return array<string, bool>
     */
    private static function critical(array $keys): array
    {
        global $DB;

        $ids = array_map(static fn (string $key): int => (int) substr($key, strlen(Computer::class) + 1), $keys);
        if ($ids === []) {
            return [];
        }
        $levels = [];
        foreach (
            $DB->request([
                'SELECT' => ['items_id', 'confidentiality', 'integrity', 'availability'],
                'FROM'   => AssetClassification::getTable(),
                'WHERE'  => ['itemtype' => Computer::class, 'items_id' => $ids],
            ]) as $row
        ) {
            $levels[(int) $row['items_id']] = $row;
        }
        $exposed = [];
        foreach (
            $DB->request([
                'SELECT' => ['destination_items_id'],
                'FROM'   => NetworkFlow::getTable(),
                'WHERE'  => [
                    'flow_type'            => 'internet_publication',
                    'is_active'            => 1,
                    'destination_itemtype' => Computer::class,
                    'destination_items_id' => $ids,
                ],
            ]) as $row
        ) {
            $exposed[(int) $row['destination_items_id']] = true;
        }
        $critical = [];
        foreach ($ids as $id) {
            $level = $levels[$id] ?? [];
            $critical[Computer::class . ':' . $id] = HostMatchRules::isCritical(
                (string) ($level['confidentiality'] ?? ''),
                (string) ($level['integrity'] ?? ''),
                (string) ($level['availability'] ?? ''),
                isset($exposed[$id])
            );
        }

        return $critical;
    }

    /**
     * Processus métier qui dépendent des ordinateurs, lisibles par la personne ; aucun sans session.
     *
     * @param list<string> $keys
     * @return array<string, list<array{id: int, name: string}>>
     */
    private static function processes(array $keys, bool $session): array
    {
        global $DB;

        if (!$session || $keys === [] || !BusinessProcess::canView()) {
            return [];
        }
        $ids = array_map(static fn (string $key): int => (int) substr($key, strlen(Computer::class) + 1), $keys);
        $links = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    BusinessProcessItem::getTable() . '.items_id',
                    BusinessProcess::getTable() . '.id',
                    BusinessProcess::getTable() . '.name',
                ],
                'FROM'       => BusinessProcessItem::getTable(),
                'INNER JOIN' => [
                    BusinessProcess::getTable() => ['ON' => [
                        BusinessProcessItem::getTable() => 'plugin_grcmanager_businessprocesses_id',
                        BusinessProcess::getTable()     => 'id',
                    ]],
                ],
                'WHERE'      => [
                    BusinessProcessItem::getTable() . '.itemtype' => Computer::class,
                    BusinessProcessItem::getTable() . '.items_id' => $ids,
                ] + getEntitiesRestrictCriteria(BusinessProcess::getTable(), '', '', true),
            ]) as $row
        ) {
            $links[Computer::class . ':' . (int) $row['items_id']][] = [
                'id'   => (int) $row['id'],
                'name' => (string) $row['name'],
            ];
        }

        return $links;
    }

    /**
     * Calcul complet : VM visibles et leur rapprochement, hôtes, concentrations. Sans session (KRI,
     * tâche), passer le périmètre.
     *
     * @param list<int>|null $entities
     * @return array{vms: list<array<string, mixed>>, hosts: list<array<string, mixed>>,
     *     concentrations: list<array<string, mixed>>, readings: bool}
     */
    private static function compute(?array $entities): array
    {
        global $DB;

        $session = $entities === null;
        $settings = VirtualizationConfig::settings();
        $connections = VirtualizationConnections::names();
        // Clé de la connexion d'une ligne : identifiant, ou produit pour une lecture antérieure (#1635).
        $origin = static fn (array $row): string => (int) $row[VirtualizationTables::CONNECTION_FK] > 0
            ? (string) (int) $row[VirtualizationTables::CONNECTION_FK] : (string) $row['source'];
        $label = static fn (array $row): string => $connections[(int) $row[VirtualizationTables::CONNECTION_FK]]['name']
            ?? (VirtualizationConfig::SOURCE_NAMES[(string) $row['source']] ?? (string) $row['source']);
        $nowDate = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $now = (int) strtotime($nowDate);
        $assets = self::computers($entities);
        $index = HostMatchRules::index($assets, self::addresses($assets));
        $byUuid = [];
        $duplicates = [];
        foreach ($assets as $key => $asset) {
            if ($asset['uuid'] !== '') {
                if (isset($byUuid[$asset['uuid']])) {
                    $duplicates[$asset['uuid']] = true;
                }
                $byUuid[$asset['uuid']] = $key;
            }
        }
        foreach (array_keys($duplicates) as $uuid) {
            unset($byUuid[$uuid]);
        }
        $visible = static fn (int $entity): bool => $session
            ? Session::haveAccessToEntity($entity)
            : in_array($entity, (array) $entities, true);
        $match = static function (string $uuid, array $names, array $ips) use ($byUuid, $index): ?string {
            if ($uuid !== '' && isset($byUuid[$uuid])) {
                return $byUuid[$uuid];
            }

            return HostMatchRules::match('', $names, $ips, [], $index['names'], $index['ips']);
        };

        // Hôtes lus.
        $hosts = [];
        foreach (
            $DB->request([
                'FROM'  => VirtualizationTables::HOSTS,
                'WHERE' => self::readingsWhere(VirtualizationTables::HOSTS, $entities),
                'ORDER' => ['source', 'name'],
            ]) as $row
        ) {
            $key = $match('', [(string) $row['name']], []);
            if ($key === null && !$visible((int) $row['entities_id'])) {
                continue;
            }
            $hosts[$origin($row) . '|' . (string) $row['name']] = [
                'source'      => (string) $row['source'],
                'origin'      => $origin($row),
                'source_name' => $label($row),
                'name'        => (string) $row['name'],
                'cluster'     => (string) $row['cluster'],
                'state'       => (string) $row['state'],
                'ha_enabled'  => $row['ha_enabled'] === null ? null : (bool) $row['ha_enabled'],
                'asset_key'   => $key,
                'computer_id' => $key !== null ? $assets[$key]['id'] : 0,
                'vms'         => 0,
                'critical'    => 0,
            ];
        }

        // VM lues, rapprochées.
        $vms = [];
        foreach (
            $DB->request([
                'FROM'  => VirtualizationTables::VMS,
                'WHERE' => self::readingsWhere(VirtualizationTables::VMS, $entities),
                'ORDER' => ['source', 'name'],
            ]) as $row
        ) {
            $ips = array_values(array_filter(explode(',', (string) $row['guest_ips'])));
            $key = $match(
                (string) $row['bios_uuid'],
                array_values(array_filter([(string) $row['name'], (string) $row['guest_hostname']])),
                $ips
            );
            // VM sans ordinateur : seulement dans l'entité même des lectures.
            if ($key === null && !$visible((int) $row['entities_id'])) {
                continue;
            }
            $oldest = $row['date_snapshot_oldest'] !== null
                ? (int) strtotime((string) $row['date_snapshot_oldest']) : null;
            $vms[] = [
                'id'              => (int) $row['id'],
                'source'          => (string) $row['source'],
                'origin'          => $origin($row),
                'source_name'     => $label($row),
                'key'             => (string) $row['vm_key'],
                'name'            => (string) $row['name'],
                'type'            => (string) $row['guest_type'],
                'host'            => (string) $row['host'],
                'cluster'         => (string) $row['cluster'],
                'power'           => (string) $row['power_state'],
                'os'              => (string) $row['guest_os'],
                'hostname'        => (string) $row['guest_hostname'],
                'uuid'            => (string) $row['bios_uuid'],
                'is_template'     => (bool) $row['is_template'],
                'ha'              => (string) $row['ha'],
                'ha_state'        => (string) $row['ha_state'],
                'snapshot_count'  => $row['snapshot_count'] === null ? null : (int) $row['snapshot_count'],
                'snapshot_oldest' => $oldest,
                'snapshot_old'    => Rules::isSnapshotOld($oldest, $now, $settings['snapshot_days']),
                'asset_key'       => $key,
                'computer_id'     => $key !== null ? $assets[$key]['id'] : 0,
                'computer_name'   => $key !== null ? $assets[$key]['name'] : '',
                'critical'        => false,
                'processes'       => [],
            ];
        }
        $keys = array_values(array_unique(array_filter(array_column($vms, 'asset_key'))));
        $critical = self::critical($keys);
        $processes = self::processes($keys, $session);

        $groups = [];
        foreach ($vms as $i => $vm) {
            if ($vm['asset_key'] === null) {
                continue;
            }
            $isCritical = $critical[$vm['asset_key']] ?? false;
            $vms[$i]['critical'] = $isCritical;
            $vms[$i]['processes'] = $processes[$vm['asset_key']] ?? [];
            $hostKey = $vm['origin'] . '|' . $vm['host'];
            if (isset($hosts[$hostKey])) {
                $hosts[$hostKey]['vms']++;
                $hosts[$hostKey]['critical'] += $isCritical ? 1 : 0;
            }
            $entry = ['key' => $vm['origin'] . '|' . $vm['key'], 'host' => $hostKey];
            foreach ($vms[$i]['processes'] as $process) {
                $groups['process|' . $process['id'] . '|' . $process['name']][] = $entry;
            }
            if ($isCritical) {
                $cluster = $vm['cluster'] !== '' ? $vm['cluster'] : $vm['host'];
                $groups['cluster|' . $vm['origin'] . '|' . $cluster][] = $entry;
            }
        }
        foreach ($vms as $vm) {
            if ($vm['asset_key'] === null && isset($hosts[$vm['origin'] . '|' . $vm['host']])) {
                $hosts[$vm['origin'] . '|' . $vm['host']]['vms']++;
            }
        }
        $names = [];
        $originNames = [];
        foreach ($vms as $vm) {
            $names[$vm['origin'] . '|' . $vm['key']] = $vm['name'];
            $originNames[$vm['origin']] = $vm['source_name'];
        }
        $concentrations = [];
        foreach (Rules::concentrations($groups) as $alert) {
            [$kind, $first, $groupLabel] = explode('|', $alert['group'], 3);
            [$hostOrigin, $host] = explode('|', $alert['host'], 2);
            $concentrations[] = [
                'kind'        => $kind,
                'process_id'  => $kind === 'process' ? (int) $first : 0,
                'label'       => $groupLabel,
                'source_name' => $originNames[$hostOrigin] ?? $hostOrigin,
                'host'        => $host,
                'vms'        => array_map(static fn (string $key): string => $names[$key] ?? $key, $alert['vms']),
            ];
        }

        return [
            'vms'            => $vms,
            'hosts'          => array_values($hosts),
            'concentrations' => $concentrations,
            'readings'       => $vms !== [] || $hosts !== [],
        ];
    }

    /**
     * @return array{vms: list<array<string, mixed>>, hosts: list<array<string, mixed>>,
     *     concentrations: list<array<string, mixed>>, readings: bool}
     */
    private static function data(): array
    {
        if (!self::canView()) {
            return ['vms' => [], 'hosts' => [], 'concentrations' => [], 'readings' => false];
        }
        /** @var array{vms: list<array<string, mixed>>, hosts: list<array<string, mixed>>,
         *     concentrations: list<array<string, mixed>>, readings: bool} $memo */
        $memo = self::$memo ??= self::compute(null);

        return $memo;
    }

    /** VM à suivre : ni modèle ni rapprochée d'un ordinateur. */
    private static function isMissing(array $vm): bool
    {
        return $vm['asset_key'] === null && !$vm['is_template'];
    }

    /** VM critique sans haute disponibilité établie. */
    private static function lacksHa(array $vm): bool
    {
        return $vm['critical'] && $vm['ha'] !== Rules::HA_PROTECTED && !$vm['is_template'];
    }

    /**
     * Synthèse : VM, absentes de GLPI, instantanés anciens, critiques sans haute disponibilité,
     * concentrations.
     *
     * @param array{vms: list<array<string, mixed>>, hosts: list<array<string, mixed>>,
     *     concentrations: list<array<string, mixed>>, readings: bool}|null $data
     * @return array<string, int>
     */
    public static function summary(?array $data = null): array
    {
        $data ??= self::data();
        $vms = $data['vms'];
        $count = static fn (callable $filter): int => count(array_filter($vms, $filter));

        return [
            'vms'            => $count(static fn (array $vm): bool => !$vm['is_template']),
            'hosts'          => count($data['hosts']),
            'missing'        => $count(self::isMissing(...)),
            'old_snapshots'  => $count(static fn (array $vm): bool => $vm['snapshot_old']),
            'critical'       => $count(static fn (array $vm): bool => $vm['critical']),
            'critical_no_ha' => $count(self::lacksHa(...)),
            'concentrations' => count($data['concentrations']),
            'snapshot_days'  => VirtualizationConfig::settings()['snapshot_days'],
        ];
    }

    // ------------------------------------------------------------------ KRI.

    /**
     * KRI « VM absentes de GLPI », null sans lecture.
     *
     * @param list<int> $perimeter
     */
    public static function missingVms(array $perimeter): ?float
    {
        $data = self::compute($perimeter);

        return $data['readings'] ? (float) self::summary($data)['missing'] : null;
    }

    /**
     * KRI « VM avec un instantané ancien », null sans lecture.
     *
     * @param list<int> $perimeter
     */
    public static function oldSnapshots(array $perimeter): ?float
    {
        $data = self::compute($perimeter);

        return $data['readings'] ? (float) self::summary($data)['old_snapshots'] : null;
    }

    /**
     * KRI « VM critiques sans haute disponibilité », null sans lecture.
     *
     * @param list<int> $perimeter
     */
    public static function criticalWithoutHa(array $perimeter): ?float
    {
        $data = self::compute($perimeter);

        return $data['readings'] ? (float) self::summary($data)['critical_no_ha'] : null;
    }

    // ------------------------------------------------------------------ Tâche automatique.

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'Virtualization: reads the hosts and VMs of Proxmox VE and vCenter (read only)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronVirtualization(CronTask $task): int
    {
        if (!VirtualizationConfig::isEnabled() || !self::isEnabled()) {
            return 0;
        }
        $result = self::read(null, true);
        $volume = 0;
        foreach ($result['sources'] as $answer) {
            if ($answer['error'] !== '') {
                // Nom de la connexion et code d'erreur seulement : jamais le secret.
                $task->log($answer['name'] . ': ' . $answer['error']);
            }
            $volume += $answer['vms'];
        }
        $task->addVolume($volume);

        return $volume > 0 ? 1 : 0;
    }

    /**
     * La tâche automatique suit l'interrupteur des réglages (désactivée par défaut).
     */
    public static function syncCronState(bool $enabled): void
    {
        $task = new CronTask();
        if ($task->getFromDBbyName(self::class, self::CRON_NAME)) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    // ------------------------------------------------------------------ Page.

    /**
     * Libellés d'affichage d'une VM.
     *
     * @param array<string, mixed> $vm
     * @return array<string, mixed>
     */
    private static function decorate(array $vm): array
    {
        $vm['computer_url'] = $vm['computer_id'] > 0 ? Computer::getFormURLWithID((int) $vm['computer_id']) : '';
        $vm['snapshot_label'] = $vm['snapshot_oldest'] !== null
            ? (string) Html::convDateTime(date('Y-m-d H:i:s', (int) $vm['snapshot_oldest'])) : '';
        foreach ($vm['processes'] as &$process) {
            $process['url'] = BusinessProcess::getFormURLWithID($process['id']);
        }
        unset($process);

        return $vm;
    }

    /**
     * @return array<string, mixed>
     */
    public static function pageData(): array
    {
        $data = self::data();
        $vms = $data['vms'];
        // Écarts d'abord : critiques sans HA, instantanés anciens, absentes, puis par nom.
        $rank = static fn (array $vm): array => [
            !self::lacksHa($vm), !$vm['snapshot_old'], !self::isMissing($vm), !$vm['critical'],
            mb_strtolower((string) $vm['name']),
        ];
        usort($vms, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));
        $missing = array_values(array_filter($vms, self::isMissing(...)));
        $old = array_values(array_filter($vms, static fn (array $vm): bool => $vm['snapshot_old']));
        $hosts = array_map(static function (array $host): array {
            $host['computer_url'] = $host['computer_id'] > 0
                ? Computer::getFormURLWithID((int) $host['computer_id']) : '';

            return $host;
        }, $data['hosts']);
        $concentrations = array_map(static function (array $alert): array {
            $alert['url'] = $alert['process_id'] > 0 ? BusinessProcess::getFormURLWithID($alert['process_id']) : '';

            return $alert;
        }, $data['concentrations']);
        $sources = [];
        foreach (VirtualizationConnections::all() as $connection) {
            $last = VirtualizationConnections::lastRead($connection['id']);
            $sources[] = [
                'name'        => $connection['name'],
                'product'     => VirtualizationConnections::productName($connection['source']),
                'configured'  => VirtualizationConnections::isConfigured($connection),
                'date_label'  => $last['date'] !== '' ? (string) Html::convDateTime($last['date']) : '',
                'error_label' => $last['error'] !== '' ? self::errorMessage($last['error'], $connection['source']) : '',
                'hosts'       => $last['hosts'],
                'vms'         => $last['vms'],
                'truncated'   => $last['truncated'],
                'version'     => $last['version'],
            ];
        }

        return [
            'summary'        => self::summary($data),
            'ha_infos'       => self::haInfos(),
            'power_infos'    => self::powerInfos(),
            'vms'            => array_map(self::decorate(...), array_slice($vms, 0, self::MAX_ROWS)),
            'total_vms'      => count($vms),
            'missing'        => array_map(self::decorate(...), array_slice($missing, 0, self::MAX_ROWS)),
            'total_missing'  => count($missing),
            'old_snapshots'  => array_map(self::decorate(...), array_slice($old, 0, self::MAX_ROWS)),
            'hosts'          => array_slice($hosts, 0, self::MAX_ROWS),
            'concentrations' => $concentrations,
            'readings'       => $data['readings'],
            'sources'        => $sources,
            'any_configured' => self::isEnabled(),
            'auto'           => VirtualizationConfig::isEnabled(),
            'can_manage'     => self::canManage(),
            'action'         => self::getSearchURL(),
            'connector_url'  => ConfigTabs::anchorUrl(VirtualizationConnectorBlock::ANCHOR),
            'computer_add_url' => Computer::canCreate() ? Computer::getFormURL() : '',
        ];
    }

    public static function showPage(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/virtualization.html.twig', self::pageData());
    }

    // ------------------------------------------------------------------ Onglet de l'ordinateur.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::isEnabled() || !$item instanceof Computer || $item->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(1), 0, $item::class, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !self::isEnabled() || !$item instanceof Computer || $item->isNewItem()
            || !self::canView() || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@grcmanager/_virtualization_item_tab.html.twig',
            self::tabData($item)
        );

        return true;
    }

    /**
     * L'ordinateur vu comme VM (sa ou ses VM rapprochées) et comme hôte (VM qu'il fait tourner).
     *
     * @return array<string, mixed>
     */
    public static function tabData(CommonDBTM $item): array
    {
        $data = self::data();
        $key = $item::class . ':' . (int) $item->getID();
        $asVm = array_values(array_filter($data['vms'], static fn (array $vm): bool => $vm['asset_key'] === $key));
        $hostKeys = [];
        foreach ($data['hosts'] as $host) {
            if ($host['asset_key'] === $key) {
                $hostKeys[$host['origin'] . '|' . $host['name']] = true;
            }
        }
        $guests = array_values(array_filter(
            $data['vms'],
            static fn (array $vm): bool => isset($hostKeys[$vm['origin'] . '|' . $vm['host']])
        ));

        return [
            'readings'      => $data['readings'],
            'as_vm'         => array_map(self::decorate(...), $asVm),
            'is_host'       => $hostKeys !== [],
            'guests'        => array_map(self::decorate(...), array_slice($guests, 0, self::MAX_ROWS)),
            'ha_infos'      => self::haInfos(),
            'power_infos'   => self::powerInfos(),
            'snapshot_days' => VirtualizationConfig::settings()['snapshot_days'],
            'page_url'      => self::getSearchURL(),
        ];
    }

    // ------------------------------------------------------------------ Vue 360° et preuves.

    /**
     * VM rapprochées d'un ordinateur, pour la vue sécurité 360° (#837).
     *
     * @return list<array<string, mixed>>
     */
    public static function vmsOf(CommonDBTM $item): array
    {
        $key = $item::class . ':' . (int) $item->getID();

        return array_values(array_filter(
            self::data()['vms'],
            static fn (array $vm): bool => $vm['asset_key'] === $key
        ));
    }

    /**
     * Preuve des mesures A.5.9 (VM absentes de GLPI) et A.8.14 (haute disponibilité, concentration).
     * Null si la mesure n'est pas concernée, sans les droits, sans module actif ou sans lecture.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::CONTROLS, true) || !self::isEnabled() || !self::canView()) {
            return null;
        }
        $data = self::data();
        if (!$data['readings']) {
            return null;
        }
        $dates = [];
        foreach (VirtualizationConnections::all() as $connection) {
            $date = VirtualizationConnections::lastRead($connection['id'])['date'];
            if ($date !== '') {
                $dates[] = $date;
            }
        }

        return ['code' => $code, 'url' => self::getSearchURL()] + self::summary($data) + [
            'date' => $dates !== [] ? (string) Html::convDateTime(max($dates)) : '',
        ];
    }
}
