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

use Appliance;
use Computer;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\BackupWatchSettings;
use GlpiPlugin\Grcmanager\Config\Block;
use GlpiPlugin\Grcmanager\Config\ConfigScanWatchSettings;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityConfig;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackConfig;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconConfig;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConnections;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneConfig;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiConfig;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiRules;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScConfig;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections;
use Session;
use Software;

/**
 * État de la dernière lecture de chaque connecteur réglé, lu dans les bilans que chacun garde déjà :
 * tableau en tête de l'onglet Connecteurs, et lectures en échec annoncées en haut des pages
 * d'exploitation (idée reprise du plugin Docker Inventory). Rien n'est appelé ni enregistré ici ; ni
 * adresse, ni secret : nom, date, et raison d'un échec dans les mots du connecteur.
 *
 * Droits : ceux de la page où les données se lisent ; une connexion rattachée à une entité hors de
 * portée n'est pas montrée (rows()). Les lectures internes (read()) donnent l'entité sans rien filtrer :
 * seule l'action automatique de ConnectorAlert les lit ainsi, sans personne connectée (automaticReadings()).
 *
 * « automatic » : null si l'outil n'est lu que sur clic. « success » : date de la dernière lecture réussie,
 * vide quand le connecteur ne garde que la date de son dernier passage (« date »).
 *
 * « entity » : entité du connecteur, null s'il vaut pour toutes.
 *
 * @phpstan-type Source array{entity: int|null, name: string, anchor: string, automatic: bool|null, state: string, date: string,
 *     success: string, reasons: list<string>}
 * @phpstan-type Row array{key: string, group: string, page: string, entity: int|null, name: string,
 *     anchor: string, automatic: bool|null, state: string, date: string, success: string, reasons: list<string>}
 */
final class ConnectorHealth
{
    public const STATE_OK = 'ok';
    public const STATE_ERROR = 'error';
    public const STATE_NEVER = 'never';

    /** Étape non tentée après un refus de l'outil : ce n'est pas une raison d'échec. */
    private const SKIPPED = 'skipped';

    /**
     * Connecteurs dont dépend chaque page (clés de PageHelp). Zabbix, Uptime Kuma et la sécurité du
     * code annoncent déjà un échec dans leur propre page.
     */
    private const PAGES = [
        'assetsecurity'             => [
            'zabbix', 'kuma', 'code', 'dtrack', 'tenable', 'endpoint', 'virtualization', 'veeam',
            'backup_folder', 'scan_folder', 'logs',
        ],
        'parkvulnerability'         => ['dtrack', 'tenable', 'endpoint'],
        'scannerimport'             => ['tenable'],
        'endpointcompliance'        => ['endpoint'],
        'virtualization'            => ['virtualization'],
        'backupcoverage'            => ['veeam', 'backup_folder'],
        'configcompliance'          => ['scan_folder'],
        'logcoverage'               => ['logs'],
        'mantra'                    => ['mantra'],
        'securityincidentedrimport' => ['sentinelone', 'edr'],
        'edrcoverage'               => ['sentinelone', 'edr'],
    ];

    /** @return array<string, class-string<\CommonGLPI>> page où se lisent les données de chaque groupe */
    private static function groups(): array
    {
        return [
            'sentinelone'    => SecurityIncidentEdrImport::class,
            'edr'            => SecurityIncidentEdrImport::class,
            'zabbix'         => ZabbixMonitoring::class,
            'kuma'           => UptimeKumaMonitoring::class,
            'virtualization' => Virtualization::class,
            'endpoint'       => EndpointCompliance::class,
            'logs'           => LogCoverage::class,
            'veeam'          => BackupCoverage::class,
            'backup_folder'  => BackupCoverage::class,
            'scan_folder'    => ConfigurationCompliance::class,
            'code'           => CodeSecurity::class,
            'dtrack'         => ParkVulnerability::class,
            'tenable'        => ScannerImport::class,
            'mantra'         => MantraAwareness::class,
        ];
    }

    /**
     * Connecteurs réglés que la personne peut voir, en échec d'abord.
     *
     * @param list<string>|null $only groupes voulus, tous par défaut
     * @return list<Row>
     */
    public static function rows(?array $only = null): array
    {
        $rows = [];
        foreach (self::groups() as $group => $page) {
            if (($only !== null && !in_array($group, $only, true)) || !self::canView($page)) {
                continue;
            }
            foreach (self::read($group) as $key => $row) {
                if ($row['entity'] === null || Session::haveAccessToEntity($row['entity'])) {
                    $rows[] = self::identified($group, $key, $page, $row);
                }
            }
        }
        $rank = [self::STATE_ERROR => 0, self::STATE_NEVER => 1, self::STATE_OK => 2];
        usort($rows, static fn (array $a, array $b): int => [$rank[$a['state']], mb_strtolower($a['name'])]
            <=> [$rank[$b['state']], mb_strtolower($b['name'])]);

        return $rows;
    }

    /**
     * Connecteurs lus automatiquement, de toutes les entités et sans droit vérifié : réservé à l'action
     * automatique ConnectorAlert, qui n'a pas de personne connectée et vérifie les droits de chaque
     * destinataire (pageRights()). Ne jamais montrer ce résultat dans une page : voir rows().
     *
     * @return array<string, Row> par clé de connecteur
     */
    public static function automaticReadings(): array
    {
        $rows = [];
        foreach (self::groups() as $group => $page) {
            foreach (self::read($group) as $key => $row) {
                if ($row['automatic'] === true) {
                    $rows[$key] = self::identified($group, $key, $page, $row);
                }
            }
        }

        return $rows;
    }

    /**
     * @param class-string<\CommonGLPI> $page
     * @param Source $row
     * @return Row
     */
    private static function identified(string $group, string $key, string $page, array $row): array
    {
        return [
            'key' => $key, 'group' => $group, 'page' => $page::getTypeName(Session::getPluralNumber()),
        ] + $row;
    }

    /**
     * Droits de lecture de la page d'un groupe (ceux de canView()), pour un destinataire de notification.
     *
     * @return array<string, int> vide pour un groupe inconnu : personne ne reçoit rien
     */
    public static function pageRights(string $group): array
    {
        return match (true) {
            !isset(self::groups()[$group]) => [],
            in_array($group, ['sentinelone', 'edr'], true) => [SecurityIncidentEdrImport::RIGHTNAME => READ],
            $group === 'code'   => [CodeSecurity::RIGHTNAME => READ, Appliance::$rightname => READ],
            $group === 'dtrack' => [ParkVulnerability::RIGHTNAME => READ, Software::$rightname => READ],
            $group === 'mantra' => [MantraAwareness::RIGHTNAME => READ],
            default             => [SectionRights::ASSET => READ, Computer::$rightname => READ],
        };
    }

    /** Chemin, sans la racine de GLPI, de la page où se lisent les données d'un groupe. */
    public static function pagePath(string $group): string
    {
        $page = self::groups()[$group] ?? null;

        return match (true) {
            $page === null                             => '',
            $page === SecurityIncidentEdrImport::class => '/plugins/grcmanager/front/securityincidentedrimport.php',
            default                                    => $page::getSearchURL(false),
        };
    }

    /** @param class-string<\CommonGLPI> $page */
    private static function canView(string $page): bool
    {
        // L'import des alertes est une page sans droit à elle : celui des incidents de sécurité.
        return $page === SecurityIncidentEdrImport::class
            ? (bool) Session::haveRight(SecurityIncidentEdrImport::RIGHTNAME, READ)
            : (bool) $page::canView();
    }

    /**
     * Lectures en échec, sans les connecteurs dont la lecture automatique est arrêtée : leurs
     * données ne sont plus attendues.
     *
     * @param list<string>|null $only
     * @return list<Row>
     */
    public static function failures(?array $only = null): array
    {
        return array_values(array_filter(
            self::rows($only),
            static fn (array $row): bool => $row['state'] === self::STATE_ERROR && $row['automatic'] !== false
        ));
    }

    /** Annonce, en haut d'une page d'exploitation, les lectures en échec dont elle dépend. */
    public static function showFailures(string $page): void
    {
        $groups = self::PAGES[$page] ?? [];
        $failures = $groups === [] ? [] : self::failures($groups);
        if ($failures === []) {
            return;
        }
        $canConfigure = (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE);
        TemplateRenderer::getInstance()->display('@grcmanager/_failed_sources.html.twig', [
            'failures' => array_map(
                static fn (array $row): array => $row + [
                    'url' => $canConfigure ? ConfigTabs::anchorUrl($row['anchor']) : '',
                ],
                $failures
            ),
        ]);
    }

    /**
     * @return array<string, Source>
     */
    private static function read(string $group): array
    {
        return match ($group) {
            'sentinelone'    => self::sentinelOne(),
            'edr'            => self::edr(),
            'zabbix'         => self::zabbix(),
            'kuma'           => self::kuma(),
            'virtualization' => self::virtualization(),
            'endpoint'       => self::endpoint(),
            'logs'           => self::logs(),
            'veeam'          => self::veeam(),
            'backup_folder'  => self::backupFolder(),
            'scan_folder'    => self::scanFolder(),
            'code'           => self::code(),
            'dtrack'         => self::dependencyTrack(),
            'tenable'        => self::tenable(),
            'mantra'         => self::mantra(),
            default          => [],
        };
    }

    /**
     * @param list<string> $reasons
     * @return Source
     */
    private static function row(
        string $name,
        string $anchor,
        ?bool $automatic,
        string $date,
        array $reasons,
        string $success = '',
        ?int $entity = null
    ): array {
        return [
            'entity'    => $entity,
            'name'      => $name,
            'anchor'    => $anchor,
            'automatic' => $automatic,
            'state'     => match (true) {
                $reasons !== [] => self::STATE_ERROR,
                $date === ''    => self::STATE_NEVER,
                default         => self::STATE_OK,
            },
            'date'      => $date,
            'success'   => $success,
            'reasons'   => $reasons,
        ];
    }

    /**
     * Raisons d'échec du bilan d'un passage par étapes, sans doublon.
     *
     * @param array{date: string, steps: array<string, mixed>}|null $run
     * @param callable(string): string $label
     * @return list<string>
     */
    private static function stepReasons(?array $run, callable $label): array
    {
        $codes = [];
        foreach ($run['steps'] ?? [] as $step) {
            $code = is_array($step) ? (string) ($step['error'] ?? '') : '';
            if ($code !== '' && $code !== self::SKIPPED) {
                $codes[$code] = $label($code);
            }
        }

        return array_values(array_unique($codes));
    }

    /** @return list<string> */
    private static function reason(string $code, callable $label): array
    {
        return $code === '' ? [] : [(string) $label($code)];
    }

    /** @return array<string, Source> */
    private static function sentinelOne(): array
    {
        $rows = [];
        foreach (SentinelOneConnections::all() as $connection) {
            if (!SentinelOneConnections::isConfigured($connection)) {
                continue;
            }
            $run = SentinelOneConnections::lastRun($connection);
            $rows['sentinelone-' . $connection['id']] = self::row(
                'SentinelOne - ' . $connection['name'],
                'grc-sentinelone',
                SentinelOneConfig::isEnabled() && $connection['is_active'] === 1,
                (string) ($run['date'] ?? ''),
                self::stepReasons($run, SentinelOneAlert::errorLabel(...)),
                '',
                (int) $connection['entities_id']
            );
        }

        return $rows;
    }

    /** @return array<string, Source> */
    private static function edr(): array
    {
        $vendors = [
            'sophos' => [
                'Sophos Central', Block\SophosCentralBlock::ANCHOR, SophosCentralConfig::class,
                SophosCentralAlert::class,
            ],
            'eset'   => [
                'ESET PROTECT', Block\EsetProtectBlock::ANCHOR, EsetProtectConfig::class, EsetProtectAlert::class,
            ],
            'falcon' => [
                'CrowdStrike Falcon', Block\CrowdStrikeFalconBlock::ANCHOR, CrowdStrikeFalconConfig::class,
                CrowdStrikeFalconAlert::class,
            ],
            'trend'  => [
                'Trend Vision One', Block\TrendVisionOneBlock::ANCHOR, TrendVisionOneConfig::class,
                TrendVisionOneAlert::class,
            ],
        ];
        $rows = [];
        foreach ($vendors as $key => [$name, $anchor, $config, $alerts]) {
            if ($config::isConfigured()) {
                $run = $config::lastRun();
                $rows[$key] = self::row(
                    $name,
                    $anchor,
                    $config::isEnabled(),
                    (string) ($run['date'] ?? ''),
                    self::stepReasons($run, $alerts::errorLabel(...)),
                    '',
                    $config::entityId()
                );
            }
        }

        return $rows;
    }

    /** @return array<string, Source> */
    private static function zabbix(): array
    {
        if (!ZabbixConfig::isConfigured()) {
            return [];
        }
        $read = ZabbixConfig::lastRead();

        return ['zabbix' => self::row(
            ZabbixConfig::typeName(),
            Block\ZabbixConnectorBlock::ANCHOR,
            ZabbixConfig::isEnabled(),
            $read['date'],
            self::reason($read['error'], ZabbixMonitoring::errorMessage(...)),
            $read['date'],
            ZabbixConfig::entity()
        )];
    }

    /** @return array<string, Source> */
    private static function kuma(): array
    {
        if (!UptimeKumaConfig::isConfigured()) {
            return [];
        }
        $read = UptimeKumaConfig::lastRead();

        return ['kuma' => self::row(
            'Uptime Kuma',
            Block\UptimeKumaConnectorBlock::ANCHOR,
            UptimeKumaConfig::isEnabled(),
            $read['date'],
            self::reason(
                $read['error'],
                static fn (string $code): string => UptimeKumaMonitoring::errorMessage($code, $read['page'])
            ),
            $read['date'],
            UptimeKumaConfig::entity()
        )];
    }

    /** @return array<string, Source> */
    private static function virtualization(): array
    {
        $rows = [];
        foreach (VirtualizationConnections::all() as $connection) {
            if (!VirtualizationConnections::isConfigured($connection)) {
                continue;
            }
            $read = VirtualizationConnections::lastRead($connection['id']);
            $rows['virtualization-' . $connection['id']] = self::row(
                VirtualizationConnections::productName($connection['source']) . ' - ' . $connection['name'],
                Block\VirtualizationConnectorBlock::ANCHOR,
                VirtualizationConfig::isEnabled(),
                $read['date'],
                self::reason(
                    $read['error'],
                    static fn (string $code): string => Virtualization::errorMessage($code, $connection['source'])
                ),
                $read['date'],
                VirtualizationConnections::entityOf($connection)
            );
        }

        return $rows;
    }

    /** @return array<string, Source> */
    private static function endpoint(): array
    {
        $rows = [];
        foreach (EndpointComplianceConfig::enabledSources() as $source) {
            $read = EndpointComplianceConfig::lastRead($source);
            $rows[$source] = self::row(
                EndpointComplianceConfig::SOURCE_NAMES[$source],
                Block\EntraGraphConnectorBlock::ANCHOR,
                EndpointComplianceConfig::isAutoRead(),
                $read['date'],
                self::reason(
                    $read['error'],
                    static fn (string $code): string => EndpointCompliance::errorMessage($code, $source)
                ),
                $read['date']
            );
        }

        return $rows;
    }

    /**
     * Lecture sur clic seulement : pas de lecture automatique à montrer.
     *
     * @return array<string, Source>
     */
    private static function logs(): array
    {
        $rows = [];
        foreach (LogApiRules::PLATFORMS as $platform) {
            $read = LogApiConfig::lastRead($platform);
            if (!LogApiConfig::isConfigured($platform)) {
                continue;
            }
            $rows['log-' . $platform] = self::row(
                LogCoverage::platformLabels()[$platform],
                Block\LogApiConnectorBlock::ANCHOR,
                null,
                $read['date'],
                self::reason(
                    $read['error'],
                    static fn (string $code): string => LogCoverage::apiErrorMessage($code, $platform)
                ),
                '',
                $read['date'] === '' ? null : (int) $read['entity']
            );
        }

        return $rows;
    }

    /**
     * Le bilan gardé est celui de la lecture planifiée ; une lecture sur clic donne au moins sa date.
     *
     * @return array<string, Source>
     */
    private static function veeam(): array
    {
        $entity = VeeamConfig::scheduleEntity();
        if (!VeeamConfig::isConfigured()) {
            return [];
        }
        $run = VeeamConfig::lastScheduledRun();
        $planned = VeeamConfig::scheduleEnabled();
        $success = BackupCoverage::lastVeeamRead();

        return ['veeam' => self::row(
            'Veeam Backup & Replication',
            Block\VeeamConnectorBlock::ANCHOR,
            $planned,
            max($run['date'], $success),
            $planned ? self::reason($run['error'], Block\VeeamConnectorBlock::scheduleError(...)) : [],
            $success,
            $entity >= 0 ? $entity : null
        )];
    }

    /** @return array<string, Source> */
    private static function backupFolder(): array
    {
        $entity = BackupWatchSettings::entityId();
        if (BackupWatchSettings::relativeDir() === '') {
            return [];
        }
        $run = BackupWatchSettings::lastRun();

        return ['backup_folder' => self::row(
            __('Backup coverage: watched folder', 'grcmanager'),
            Block\BackupWatchBlock::ANCHOR,
            BackupWatchSettings::isEnabled(),
            $run['date'],
            self::reason($run['error'], BackupWatchSettings::folderErrorMessage(...)),
            '',
            $entity >= 0 ? $entity : null
        )];
    }

    /** @return array<string, Source> */
    private static function scanFolder(): array
    {
        if (ConfigScanWatchSettings::relativeDir() === '') {
            return [];
        }
        $run = ConfigScanWatchSettings::lastRun();

        return ['scan_folder' => self::row(
            __('Configuration compliance: watched folder', 'grcmanager'),
            Block\ConfigScanImportBlock::ANCHOR,
            ConfigScanWatchSettings::isEnabled(),
            $run['date'],
            self::reason($run['error'], ConfigScanWatchSettings::folderErrorMessage(...))
        )];
    }

    /** @return array<string, Source> */
    private static function code(): array
    {
        if (!CodeSecurityConfig::isConfigured()) {
            return [];
        }
        $read = CodeSecurityConfig::lastRead();

        return ['code' => self::row(
            CodeSecurity::getTypeName(),
            Block\CodeHostingConnectorBlock::ANCHOR,
            CodeSecurityConfig::isEnabled(),
            $read['date'],
            self::reason($read['error'], CodeSecurity::errorMessage(...))
        )];
    }

    /** @return array<string, Source> */
    private static function dependencyTrack(): array
    {
        if (!DependencyTrackConfig::isConfigured()) {
            return [];
        }
        $run = DependencyTrackConfig::lastRun();

        return ['dtrack' => self::row(
            'Dependency-Track',
            Block\DependencyTrackBlock::ANCHOR,
            DependencyTrackConfig::isEnabled(),
            (string) ($run['date'] ?? ''),
            self::reason((string) ($run['steps']['error'] ?? ''), DependencyTrack::errorLabel(...))
        )];
    }

    /** @return array<string, Source> */
    private static function tenable(): array
    {
        if (!TenableScConfig::isConfigured()) {
            return [];
        }
        $run = TenableScConfig::lastRun();

        return ['tenable' => self::row(
            'Tenable Security Center',
            Block\TenableScBlock::ANCHOR,
            TenableScConfig::isEnabled(),
            (string) ($run['date'] ?? ''),
            self::reason((string) ($run['steps']['error'] ?? ''), TenableSc::errorLabel(...)),
            '',
            TenableScConfig::entity()
        )];
    }

    /** @return array<string, Source> */
    private static function mantra(): array
    {
        if (!MantraConfig::isConfigured()) {
            return [];
        }
        $run = MantraConfig::lastRun();

        return ['mantra' => self::row(
            'Mantra',
            Block\MantraConnectorBlock::ANCHOR,
            MantraConfig::isEnabled(),
            (string) ($run['date'] ?? ''),
            self::stepReasons($run, MantraAwareness::errorLabel(...)),
            '',
            MantraConfig::entityId()
        )];
    }
}
