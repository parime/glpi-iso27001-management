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
use GlpiPlugin\Grcmanager\Config\Block\EntraGraphConnectorBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\EndpointComplianceTables;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Endpoint\DefenderEndpointReader;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceRules as Rules;
use GlpiPlugin\Grcmanager\Services\Endpoint\IntuneDeviceReader;
use GlpiPlugin\Grcmanager\Services\Reconciliation\HostMatchRules;
use Html;
use Session;

/**
 * Issue #839 : conformité des postes de travail lue dans Microsoft Intune et Microsoft Defender for
 * Endpoint, en LECTURE SEULE, pour les mesures A.8.1 (terminaux), A.8.7 (protection contre les
 * logiciels malveillants), A.8.8 (vulnérabilités techniques) et A.8.24 (chiffrement).
 *
 * - Intune (Microsoft Graph) : état de conformité, chiffrement, dernière synchronisation de chaque
 *   appareil géré ; Defender for Endpoint : état du capteur, niveau d'exposition, score de risque et
 *   vulnérabilités par machine. Même application Entra ID que la couverture MFA (onglet Connecteurs,
 *   bloc « Microsoft Entra ID et Microsoft Graph »), pas de second jeu d'identifiants.
 * - Appareils rapprochés des ordinateurs GLPI : numéro de série, puis nom complet ou court (règles
 *   communes HostMatchRules) ; une machine Defender, sans numéro de série (la ressource n'en a pas),
 *   se rapproche aussi par l'identifiant d'appareil Entra ID de l'appareil Intune (« aadDeviceId » et
 *   « azureADDeviceId », tous deux documentés). Jamais par adresse IP (adresses dynamiques).
 * - Postes non gérés : ordinateurs GLPI qu'aucun appareil d'une source lue ne rapproche.
 *
 * Documentation officielle suivie (liens dans EntraGraphClient, IntuneDeviceReader,
 * DefenderEndpointReader et EndpointComplianceRules) :
 * - https://learn.microsoft.com/en-us/graph/api/intune-devices-manageddevice-list?view=graph-rest-1.0
 * - https://learn.microsoft.com/en-us/graph/api/resources/intune-devices-manageddevice?view=graph-rest-1.0
 * - https://learn.microsoft.com/en-us/defender-endpoint/api/get-machines
 * - https://learn.microsoft.com/en-us/defender-endpoint/api/get-all-vulnerabilities-by-machines
 *
 * Droits : droit du plugin et lecture native des ordinateurs, entités de la session ; modification
 * du plugin pour lire et effacer les lectures. Rien n'est lancé ni modifié dans Intune ou Defender,
 * et rien n'est créé ni modifié dans GLPI.
 */
class EndpointCompliance extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    public const CRON_NAME = 'endpointcompliance';

    /** Mesures dont la fiche affiche la preuve. */
    public const CONTROLS = ['A.8.1', 'A.8.7', 'A.8.8', 'A.8.24'];

    /** Lignes listées au plus par tableau (écarts d'abord). */
    public const MAX_ROWS = 300;

    /** @var array<string, array<string, mixed>> calculs de la requête, par périmètre */
    private static array $memo = [];

    public static function getTypeName($nb = 0)
    {
        return __('Workstation compliance', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-device-laptop';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/endpointcompliance.php';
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
     * Module actif : application Entra ID configurée et lecture d'Intune ou de Defender activée.
     * Sinon, ni entrée de menu, ni source de la vue 360°, ni preuve.
     */
    public static function isEnabled(): bool
    {
        return Settings::enabledSources() !== [];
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
        self::$memo = [];
    }

    // ------------------------------------------------------------------ Libellés.

    /**
     * États de conformité Intune (valeurs documentées de complianceState).
     *
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function complianceInfos(): array
    {
        return [
            'compliant'     => [
                'label' => __('Compliant', 'grcmanager'), 'color' => 'success', 'icon' => 'ti ti-circle-check',
            ],
            'noncompliant'  => [
                'label' => __('Not compliant', 'grcmanager'), 'color' => 'danger', 'icon' => 'ti ti-circle-x',
            ],
            'inGracePeriod' => [
                'label' => __('Not compliant (grace period)', 'grcmanager'), 'color' => 'orange',
                'icon'  => 'ti ti-hourglass',
            ],
            'conflict'      => [
                'label' => __('Conflicting policies', 'grcmanager'), 'color' => 'warning',
                'icon'  => 'ti ti-arrows-cross',
            ],
            'error'         => [
                'label' => __('Compliance error', 'grcmanager'), 'color' => 'warning',
                'icon'  => 'ti ti-alert-triangle',
            ],
            'unknown'       => [
                'label' => __('Compliance unknown', 'grcmanager'), 'color' => 'secondary',
                'icon'  => 'ti ti-help-circle',
            ],
            'configManager' => [
                'label' => __('Managed by Configuration Manager', 'grcmanager'), 'color' => 'azure',
                'icon'  => 'ti ti-building',
            ],
        ];
    }

    /**
     * Niveaux d'exposition de Defender (valeurs documentées de exposureLevel).
     *
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function exposureInfos(): array
    {
        return [
            'High'   => ['label' => __('High exposure', 'grcmanager'), 'color' => 'danger', 'icon' => 'ti ti-flame'],
            'Medium' => [
                'label' => __('Medium exposure', 'grcmanager'), 'color' => 'orange', 'icon' => 'ti ti-alert-triangle',
            ],
            'Low'    => [
                'label' => __('Low exposure', 'grcmanager'), 'color' => 'success', 'icon' => 'ti ti-shield-check',
            ],
            'None'   => [
                'label' => __('No exposure', 'grcmanager'), 'color' => 'success', 'icon' => 'ti ti-shield-check',
            ],
        ];
    }

    /**
     * Message d'une erreur de lecture (jamais le secret ni le jeton).
     */
    public static function errorMessage(string $code, string $source = Settings::SOURCE_INTUNE): string
    {
        $intune = $source === Settings::SOURCE_INTUNE;

        return match ($code) {
            'rights'                             => __('You are not allowed to read the workstations.', 'grcmanager'),
            EntraGraphClient::ERROR_CONFIG       => __(
                'Set up the Microsoft Entra ID application and enable the reading of Intune or Defender for '
                    . 'Endpoint first (configuration, Connectors tab).',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_UNAUTHORIZED => __(
                'Microsoft Entra ID refused the tenant, the application ID or the client secret.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_FORBIDDEN    => $intune
                ? __(
                    'Access refused by Microsoft Graph: grant the DeviceManagementManagedDevices.Read.All '
                        . 'application permission with admin consent; the tenant also needs an active Intune licence.',
                    'grcmanager'
                )
                : __(
                    'Access refused by Defender for Endpoint: grant the Machine.Read.All and Vulnerability.Read.All '
                        . 'application permissions of the WindowsDefenderATP API, with admin consent.',
                    'grcmanager'
                ),
            EntraGraphClient::ERROR_LICENSE      => __(
                'Defender for Endpoint answers that this feature is not enabled for your tenant: check your '
                    . 'Defender for Endpoint licence (vulnerability management is part of Plan 2).',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_RATE_LIMITED => __(
                'Microsoft asks to slow down: try again in a few minutes.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_TOO_LARGE    => __(
                'Too many devices to read in one click: enable the automatic reading instead.',
                'grcmanager'
            ),
            EntraGraphClient::ERROR_UNREACHABLE  => __(
                'Microsoft could not be reached: check the network access or the GLPI proxy.',
                'grcmanager'
            ),
            default                              => __('Microsoft returned an unexpected answer.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Lecteurs des sources activées.
     *
     * @return array<string, IntuneDeviceReader|DefenderEndpointReader>
     */
    private static function configuredReaders(bool $automatic): array
    {
        $readers = [];
        $client = null;
        foreach (Settings::enabledSources() as $source) {
            // Tâche automatique : attente permise sur les réponses 429 (Retry-After).
            $client ??= $automatic ? EntraGraphConfig::client()->allowWaiting() : EntraGraphConfig::client();
            $readers[$source] = $source === Settings::SOURCE_DEFENDER
                ? new DefenderEndpointReader($client->forDefender())
                : new IntuneDeviceReader($client);
        }

        return $readers;
    }

    /**
     * Lit chaque source activée et remplace sa photographie précédente. Lecture complète seulement :
     * une source en échec garde sa lecture précédente. Intune d'abord : Defender se rapproche aussi
     * par l'identifiant Entra ID des appareils Intune. $automatic : tâche automatique (sans session).
     *
     * @param array<string, IntuneDeviceReader|DefenderEndpointReader>|null $readers source => lecteur (tests)
     * @return array{error: string, sources: array<string, array{error: string, devices: int}>}
     */
    public static function read(?array $readers = null, bool $automatic = false): array
    {
        $result = ['error' => '', 'sources' => []];
        if (!$automatic && !self::canManage()) {
            return ['error' => 'rights'] + $result;
        }
        $readers ??= self::configuredReaders($automatic);
        if ($readers === []) {
            return ['error' => EntraGraphClient::ERROR_CONFIG] + $result;
        }
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        foreach (Settings::SOURCES as $source) {
            if (!isset($readers[$source])) {
                continue;
            }
            $fetch = $readers[$source]->read();
            if ($fetch['error'] !== '') {
                // Le bilan garde la date et le nombre de la dernière lecture réussie.
                Settings::saveLastRead(
                    $source,
                    ['error' => $fetch['error'], 'failed_at' => $now] + Settings::lastRead($source)
                );
                $result['sources'][$source] = ['error' => $fetch['error'], 'devices' => 0];
                $result['error'] = $result['error'] !== '' ? $result['error'] : $fetch['error'];
                continue;
            }
            self::store($source, $fetch['devices'], $now);
            if ($source === Settings::SOURCE_DEFENDER) {
                // Issue #1410 : couples machine et CVE versés dans le suivi des vulnérabilités du parc.
                DefenderVulnerability::store($fetch['findings'] ?? [], $now);
            }
            $count = count($fetch['devices']);
            $result['sources'][$source] = ['error' => '', 'devices' => $count];
            Settings::saveLastRead($source, ['date' => $now, 'error' => '', 'devices' => $count, 'failed_at' => '']);
            AuditLog::record('import', self::class, 0, 0, 'success', [
                'source'  => $automatic ? 'cron' : 'click',
                'tool'    => $source,
                'devices' => $count,
            ]);
        }
        self::reset();

        return $result;
    }

    /**
     * Remplace la photographie d'une source, appareils rapprochés des ordinateurs GLPI.
     *
     * @param list<array<string, mixed>> $devices
     */
    private static function store(string $source, array $devices, string $now): void
    {
        global $DB;

        $computers = self::allComputers();
        $index = HostMatchRules::index($computers);
        $byAad = $source === Settings::SOURCE_DEFENDER ? self::intuneComputersByAadId() : [];
        $DB->delete(EndpointComplianceTables::TABLE, ['source' => $source]);
        $cut = static fn (mixed $value, int $length = 255): string => mb_substr((string) $value, 0, $length);
        $seen = [];
        foreach ($devices as $device) {
            $key = $cut($device['key']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $match = HostMatchRules::match(
                HostMatchRules::usableSerial((string) $device['serial']),
                [(string) $device['name']],
                [],
                $index['serials'],
                $index['names'],
                []
            );
            $computer = $match !== null ? $computers[$match] : ($byAad[(string) $device['aad_id']] ?? null);
            $vulns = is_array($device['vulns']) ? $device['vulns'] : [];
            $DB->insert(EndpointComplianceTables::TABLE, [
                'entities_id'       => $computer['entities_id'] ?? 0,
                'is_recursive'      => 0,
                'source'            => $source,
                'device_key'        => $key,
                'name'              => $cut($device['name']),
                'serial'            => $cut($device['serial']),
                'aad_device_id'     => $cut($device['aad_id'], 64),
                'os'                => $cut($device['os']),
                'os_version'        => $cut($device['os_version']),
                'computers_id'      => $computer['id'] ?? 0,
                'compliance'        => $cut($device['compliance'], 32),
                'is_encrypted'      => $device['encrypted'] === null ? null : ((bool) $device['encrypted'] ? 1 : 0),
                'owner_type'        => $cut($device['owner'], 16),
                'date_last_sync'    => $device['last_sync'],
                'health_status'     => $cut($device['health'], 64),
                'exposure_level'    => $cut($device['exposure'], 16),
                'risk_score'        => $cut($device['risk'], 16),
                'onboarding_status' => $cut($device['onboarding'], 32),
                'vuln_total'        => (int) ($vulns['total'] ?? 0),
                'vuln_critical'     => (int) ($vulns['critical'] ?? 0),
                'vuln_high'         => (int) ($vulns['high'] ?? 0),
                'vuln_medium'       => (int) ($vulns['medium'] ?? 0),
                'vuln_low'          => (int) ($vulns['low'] ?? 0),
                'cves'              => $cut(implode(',', (array) ($vulns['cves'] ?? [])), 4000),
                'date_import'       => $now,
            ]);
        }
    }

    /**
     * Tous les ordinateurs actifs (rapprochement à la lecture, tâche automatique comprise).
     *
     * @return array<string, array{id: int, name: string, serial: string, entities_id: int}> par « Computer:id »
     */
    private static function allComputers(): array
    {
        global $DB;

        $computers = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'serial', 'entities_id'],
                'FROM'   => Computer::getTable(),
                'WHERE'  => ['is_deleted' => 0, 'is_template' => 0],
            ]) as $row
        ) {
            $computers[Computer::class . ':' . (int) $row['id']] = [
                'id'          => (int) $row['id'],
                'name'        => (string) $row['name'],
                'serial'      => (string) $row['serial'],
                'entities_id' => (int) $row['entities_id'],
            ];
        }

        return $computers;
    }

    /**
     * Ordinateurs rapprochés des appareils Intune, par identifiant d'appareil Entra ID.
     *
     * @return array<string, array{id: int, entities_id: int}>
     */
    private static function intuneComputersByAadId(): array
    {
        global $DB;

        $out = [];
        foreach (
            $DB->request([
                'SELECT' => ['aad_device_id', 'computers_id', 'entities_id'],
                'FROM'   => EndpointComplianceTables::TABLE,
                'WHERE'  => [
                    'source'       => Settings::SOURCE_INTUNE,
                    'computers_id' => ['>', 0],
                    'NOT'          => ['aad_device_id' => ''],
                ],
            ]) as $row
        ) {
            $out[(string) $row['aad_device_id']] = [
                'id'          => (int) $row['computers_id'],
                'entities_id' => (int) $row['entities_id'],
            ];
        }

        return $out;
    }

    /**
     * Efface toutes les lectures (rien n'est changé dans Intune ni dans Defender). Réservé à qui
     * voit l'entité racine, où sont rangés les appareils absents de GLPI.
     */
    public static function clear(): bool
    {
        global $DB;

        if (!self::canManage() || !Session::haveAccessToEntity(0)) {
            return false;
        }
        foreach (Settings::SOURCES as $source) {
            $DB->delete(EndpointComplianceTables::TABLE, ['source' => $source]);
            Settings::saveLastRead($source, []);
        }
        // Issue #1410 : la source Defender est aussi retirée du suivi des vulnérabilités du parc.
        DefenderVulnerability::withdraw();
        AuditLog::record('purge', self::class, 0, 0, 'success', []);
        self::reset();

        return true;
    }

    // ------------------------------------------------------------------ Calcul.

    /**
     * Appareils lus et ordinateurs non gérés, dans les entités de la session ou le périmètre donné.
     *
     * @param list<int>|null $entities
     * @return array{devices: list<array<string, mixed>>, unmanaged: array<string, list<array<string, mixed>>>,
     *     readings: bool, sources: list<string>}
     */
    private static function compute(?array $entities = null): array
    {
        global $DB;

        $memoKey = $entities === null ? 'session' : implode(',', $entities);
        if (isset(self::$memo[$memoKey])) {
            return self::$memo[$memoKey];
        }
        $today = substr((string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')), 0, 10);
        $table = EndpointComplianceTables::TABLE;
        $where = $entities === null
            ? getEntitiesRestrictCriteria($table, '', '', false)
            : [$table . '.entities_id' => $entities === [] ? [-1] : $entities];
        $devices = [];
        foreach ($DB->request(['FROM' => $table, 'WHERE' => $where, 'ORDER' => ['name']]) as $row) {
            $device = [
                'id'            => (int) $row['id'],
                'source'        => (string) $row['source'],
                'key'           => (string) $row['device_key'],
                'name'          => (string) $row['name'],
                'serial'        => (string) $row['serial'],
                'os'            => trim((string) $row['os'] . ' ' . (string) $row['os_version']),
                'computer_id'   => (int) $row['computers_id'],
                'compliance'    => (string) $row['compliance'],
                'encrypted'     => $row['is_encrypted'] === null ? null : (bool) $row['is_encrypted'],
                'owner'         => (string) $row['owner_type'],
                'last_sync'     => $row['date_last_sync'] !== null ? (string) $row['date_last_sync'] : null,
                'health'        => (string) $row['health_status'],
                'exposure'      => (string) $row['exposure_level'],
                'risk'          => (string) $row['risk_score'],
                'onboarding'    => (string) $row['onboarding_status'],
                'vuln_total'    => (int) $row['vuln_total'],
                'vuln_critical' => (int) $row['vuln_critical'],
                'vuln_high'     => (int) $row['vuln_high'],
                'cves'          => array_values(array_filter(explode(',', (string) ($row['cves'] ?? '')))),
            ];
            $device['stale'] = $device['source'] === Settings::SOURCE_INTUNE
                && Rules::isStale($device['last_sync'], $today);
            $device['status'] = Rules::status($device, $today);
            $devices[] = $device;
        }
        // Sources lues au moins une fois avec succès : leurs postes absents sont « non gérés ».
        $sources = array_values(array_filter(
            Settings::SOURCES,
            static fn (string $source): bool => Settings::isSourceEnabled($source)
                && Settings::lastRead($source)['date'] !== ''
        ));
        $unmanaged = [];
        if ($sources !== []) {
            $matched = [];
            foreach (
                $DB->request([
                    'SELECT' => ['source', 'computers_id'],
                    'FROM'   => $table,
                    'WHERE'  => ['computers_id' => ['>', 0]],
                ]) as $row
            ) {
                $matched[(string) $row['source']][(int) $row['computers_id']] = true;
            }
            $computers = self::visibleComputers($entities);
            foreach ($sources as $source) {
                $unmanaged[$source] = array_values(array_filter(
                    $computers,
                    static fn (array $computer): bool => !isset($matched[$source][$computer['id']])
                ));
            }
        }

        return self::$memo[$memoKey] = [
            'devices'   => $devices,
            'unmanaged' => $unmanaged,
            'readings'  => $devices !== [] || $sources !== [],
            'sources'   => $sources,
        ];
    }

    /**
     * Ordinateurs actifs des entités données ou de la session (états exclus de l'audit écartés).
     *
     * @param list<int>|null $entities
     * @return list<array{id: int, name: string, serial: string}>
     */
    private static function visibleComputers(?array $entities): array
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
        $computers = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'serial'],
                'FROM'   => $table,
                'WHERE'  => $where,
                'ORDER'  => ['name'],
            ]) as $row
        ) {
            $computers[] = [
                'id'     => (int) $row['id'],
                'name'   => (string) $row['name'],
                'serial' => (string) $row['serial'],
            ];
        }

        return $computers;
    }

    /**
     * Nombres de la page, des KRI et de la preuve.
     *
     * @param array<string, mixed>|null $data
     * @return array<string, int>
     */
    public static function summary(?array $data = null): array
    {
        $data ??= self::compute();
        $bySource = static fn (string $source): array => array_values(array_filter(
            $data['devices'],
            static fn (array $d): bool => $d['source'] === $source
        ));
        $intune = $bySource(Settings::SOURCE_INTUNE);
        $defender = $bySource(Settings::SOURCE_DEFENDER);
        $count = static fn (array $list, callable $filter): int => count(array_filter($list, $filter));

        return [
            'intune'             => count($intune),
            'non_compliant'      => $count(
                $intune,
                static fn (array $d): bool => Rules::isNonCompliant($d['compliance'])
            ),
            'compliant'          => $count($intune, static fn (array $d): bool => $d['compliance'] === 'compliant'),
            'unencrypted'        => $count($intune, static fn (array $d): bool => $d['encrypted'] === false),
            'stale'              => $count($intune, static fn (array $d): bool => $d['stale']),
            'unmanaged_intune'   => count($data['unmanaged'][Settings::SOURCE_INTUNE] ?? []),
            'defender'           => count($defender),
            'high_exposure'      => $count($defender, static fn (array $d): bool => $d['exposure'] === 'High'),
            'critical_vulns'     => $count($defender, static fn (array $d): bool => $d['vuln_critical'] > 0),
            'inactive'           => $count(
                $defender,
                static fn (array $d): bool => $d['health'] !== '' && $d['health'] !== Rules::HEALTH_ACTIVE
            ),
            'unmanaged_defender' => count($data['unmanaged'][Settings::SOURCE_DEFENDER] ?? []),
            'stale_days'         => Rules::STALE_DAYS,
        ];
    }

    // ------------------------------------------------------------------ KRI.

    /**
     * KRI « postes non conformes (Intune) », null sans lecture d'Intune.
     *
     * @param list<int> $perimeter
     */
    public static function nonCompliant(array $perimeter): ?float
    {
        $data = self::compute($perimeter);

        return in_array(Settings::SOURCE_INTUNE, $data['sources'], true)
            ? (float) self::summary($data)['non_compliant'] : null;
    }

    /**
     * KRI « postes non chiffrés (Intune) », null sans lecture d'Intune.
     *
     * @param list<int> $perimeter
     */
    public static function unencrypted(array $perimeter): ?float
    {
        $data = self::compute($perimeter);

        return in_array(Settings::SOURCE_INTUNE, $data['sources'], true)
            ? (float) self::summary($data)['unencrypted'] : null;
    }

    /**
     * KRI « postes avec une vulnérabilité critique (Defender) », null sans lecture de Defender.
     *
     * @param list<int> $perimeter
     */
    public static function criticalVulnerabilities(array $perimeter): ?float
    {
        $data = self::compute($perimeter);

        return in_array(Settings::SOURCE_DEFENDER, $data['sources'], true)
            ? (float) self::summary($data)['critical_vulns'] : null;
    }

    /**
     * Carte du tableau de bord : postes non conformes ou non chiffrés (Intune), dans les entités de
     * la personne ; 0 sans droit, sans module actif ou sans lecture.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function nonCompliantCard(array $params = []): array
    {
        $count = 0;
        if (self::isEnabled() && self::canView()) {
            $data = self::compute();
            $count = count(array_filter(
                $data['devices'],
                static fn (array $d): bool => $d['source'] === Settings::SOURCE_INTUNE
                    && (Rules::isNonCompliant($d['compliance']) || $d['encrypted'] === false)
            ));
        }

        return [
            'number' => $count,
            'url'    => self::isEnabled() && self::canView() ? self::getSearchURL() : '',
            'label'  => (string) ($params['label']
                ?? __('Workstations not compliant or not encrypted (Intune)', 'grcmanager')),
            'icon'   => 'ti ti-device-laptop',
        ];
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
                'Workstation compliance: reads Microsoft Intune and Defender for Endpoint (read only)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronEndpointcompliance(CronTask $task): int
    {
        if (!Settings::isAutoRead() || !self::isEnabled()) {
            return 0;
        }
        $result = self::read(null, true);
        $volume = 0;
        foreach ($result['sources'] as $source => $answer) {
            if ($answer['error'] !== '') {
                // Code d'erreur seulement : jamais le secret.
                $task->log($source . ': ' . $answer['error']);
            }
            $volume += $answer['devices'];
        }
        $task->addVolume($volume);

        return $volume > 0 ? 1 : 0;
    }

    /**
     * La tâche automatique suit l'interrupteur des réglages (désactivée par défaut).
     */
    public static function syncCronState(): void
    {
        $task = new CronTask();
        if ($task->getFromDBbyName(self::class, self::CRON_NAME)) {
            $enabled = Settings::isAutoRead();
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    // ------------------------------------------------------------------ Page.

    /**
     * @param array<string, mixed> $device
     * @return array<string, mixed>
     */
    private static function decorate(array $device): array
    {
        $device['source_name'] = Settings::SOURCE_NAMES[$device['source']] ?? $device['source'];
        $device['computer_url'] = $device['computer_id'] > 0
            ? Computer::getFormURLWithID((int) $device['computer_id']) : '';
        $device['sync_label'] = $device['last_sync'] !== null ? (string) Html::convDateTime($device['last_sync']) : '';

        return $device;
    }

    /**
     * @param array{id: int, name: string, serial: string} $computer
     * @return array<string, mixed>
     */
    private static function decorateComputer(array $computer): array
    {
        return $computer + ['url' => Computer::getFormURLWithID($computer['id'])];
    }

    /**
     * @return array<string, mixed>
     */
    public static function pageData(): array
    {
        $data = self::compute();
        $devices = $data['devices'];
        $order = [Rules::STATUS_CRITICAL => 0, Rules::STATUS_WARNING => 1, Rules::STATUS_OK => 2];
        $rank = static fn (array $d): array => [$order[$d['status']] ?? 3, mb_strtolower((string) $d['name'])];
        usort($devices, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));
        $issues = array_values(array_filter(
            $devices,
            static fn (array $d): bool => $d['status'] !== Rules::STATUS_OK || $d['computer_id'] === 0
        ));
        $sources = [];
        foreach (Settings::SOURCES as $source) {
            $last = Settings::lastRead($source);
            $sources[] = [
                'key'         => $source,
                'name'        => Settings::SOURCE_NAMES[$source],
                'enabled'     => Settings::isSourceEnabled($source) && EntraGraphConfig::isConfigured(),
                'date_label'  => $last['date'] !== '' ? (string) Html::convDateTime($last['date']) : '',
                'error_label' => $last['error'] !== '' ? self::errorMessage($last['error'], $source) : '',
                'devices'     => $last['devices'],
            ];
        }
        $unmanaged = [];
        foreach ($data['unmanaged'] as $source => $computers) {
            $unmanaged[] = [
                'key'       => $source,
                'name'      => Settings::SOURCE_NAMES[$source] ?? $source,
                'total'     => count($computers),
                'computers' => array_map(self::decorateComputer(...), array_slice($computers, 0, self::MAX_ROWS)),
            ];
        }

        return [
            'summary'          => self::summary($data),
            'compliance_infos' => self::complianceInfos(),
            'exposure_infos'   => self::exposureInfos(),
            'issues'           => array_map(self::decorate(...), array_slice($issues, 0, self::MAX_ROWS)),
            'total_issues'     => count($issues),
            'devices'          => array_map(self::decorate(...), array_slice($devices, 0, self::MAX_ROWS)),
            'total_devices'    => count($devices),
            'unmanaged'        => $unmanaged,
            'readings'         => $data['readings'],
            'sources'          => $sources,
            'any_enabled'      => self::isEnabled(),
            'auto'             => Settings::isAutoRead(),
            'can_manage'       => self::canManage(),
            'can_clear'        => self::canManage() && Session::haveAccessToEntity(0),
            'action'           => self::getSearchURL(),
            'connector_url'    => ConfigTabs::anchorUrl(EntraGraphConnectorBlock::ANCHOR),
        ];
    }

    public static function showPage(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/endpoint_compliance.html.twig', self::pageData());
    }

    // ------------------------------------------------------------------ Vue 360° et preuves.

    /**
     * Appareils rapprochés d'un ordinateur, pour la vue sécurité 360° (#837).
     *
     * @return list<array<string, mixed>>
     */
    public static function devicesOf(CommonDBTM $item): array
    {
        if (!$item instanceof Computer) {
            return [];
        }
        $id = (int) $item->getID();

        return array_map(self::decorate(...), array_values(array_filter(
            self::compute()['devices'],
            static fn (array $d): bool => $d['computer_id'] === $id
        )));
    }

    /**
     * Preuve des mesures A.8.1, A.8.7, A.8.8 et A.8.24. Null si la mesure n'est pas concernée, sans
     * les droits, sans module actif ou sans lecture.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::CONTROLS, true) || !self::isEnabled() || !self::canView()) {
            return null;
        }
        $data = self::compute();
        if (!$data['readings']) {
            return null;
        }
        $dates = [];
        foreach (Settings::SOURCES as $source) {
            $date = Settings::lastRead($source)['date'];
            if ($date !== '') {
                $dates[] = $date;
            }
        }

        return ['code' => $code, 'url' => self::getSearchURL()] + self::summary($data) + [
            'intune_read'   => in_array(Settings::SOURCE_INTUNE, $data['sources'], true),
            'defender_read' => in_array(Settings::SOURCE_DEFENDER, $data['sources'], true),
            'date'          => $dates !== [] ? (string) Html::convDateTime(max($dates)) : '',
        ];
    }
}
