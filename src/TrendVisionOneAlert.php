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

use CronTask;
use GlpiPlugin\Grcmanager\Compat\Base\TrendVisionOneAlertBase;
use GlpiPlugin\Grcmanager\Install\TrendVisionOneTables;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrProposalWorkflow;
use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneClient;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneConfig;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneParser;
use Session;

/**
 * Issue #1918 : connecteur Trend Vision One en lecture seule, même circuit que SentinelOne,
 * CrowdStrike Falcon, Sophos Central et ESET PROTECT.
 *
 * La tâche automatique (désactivée par défaut) lit l'inventaire des postes, rapprochés des
 * ordinateurs GLPI, et les nouvelles alertes Workbench. Les alertes ne deviennent JAMAIS des
 * incidents d'elles-mêmes : elles sont proposées dans l'écran de l'import EDR (Assistance >
 * Incidents de sécurité), où l'analyste les transforme en incidents ou les écarte. Rien n'est
 * jamais écrit vers Trend Vision One.
 *
 * Sources de la documentation officielle : voir TrendVisionOneClient et TrendVisionOneParser.
 */
class TrendVisionOneAlert extends TrendVisionOneAlertBase
{
    use EdrProposalWorkflow;
    use EdrConnectorRun;

    public const RIGHTNAME = 'plugin_grcmanager_securityincident';

    public const VENDOR = 'Trend Vision One';

    public const STATUS_PENDING = 'pending';
    public const STATUS_IMPORTED = 'imported';
    public const STATUS_IGNORED = 'ignored';

    public const AGENTS_TABLE = TrendVisionOneTables::ENDPOINTS;

    public const CRON_NAME = 'trendvisionone';

    /** Propositions affichées au plus dans l'écran de vérification. */
    public const MAX_SHOWN = 200;

    /** Liste non lue pendant ce passage (la précédente l'a arrêté). */
    public const SKIPPED = 'skipped';

    /** Codes d'erreur affichables (bilan du dernier passage). */
    public const ERROR_CODES = [
        ...TrendVisionOneClient::BLOCKING_ERRORS,
        TrendVisionOneClient::ERROR_FORBIDDEN, TrendVisionOneClient::ERROR_NOT_FOUND,
        TrendVisionOneClient::ERROR_INVALID, TrendVisionOneClient::ERROR_TOO_LARGE,
        TrendVisionOneClient::ERROR_NEXT_LINK, TrendVisionOneClient::ERROR_STATUS, self::SKIPPED,
    ];

    /** Champs du poste enregistrés tels que lus par l'analyseur. */
    private const ENDPOINT_FIELDS = [
        'agent_guid', 'computer_name', 'serial', 'os', 'type', 'agent_version', 'sensor_status', 'isolation',
    ];

    public static function getTable($classname = null)
    {
        return TrendVisionOneTables::ALERTS;
    }

    public static function getTypeName($nb = 0)
    {
        return __('Trend Vision One alerts', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-search';
    }

    /** Les propositions ne se modifient pas à la main. */
    public function canUpdateItem(): bool
    {
        return false;
    }

    public static function defaultEntityId(): int
    {
        return TrendVisionOneConfig::entityId();
    }

    public static function importSource(): string
    {
        return self::VENDOR . ' API';
    }

    public static function cronName(): string
    {
        return self::CRON_NAME;
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __('Trend Vision One: reads the endpoints and new alerts (read only)', 'grcmanager')]
            : [];
    }

    public static function cronTrendvisionone(CronTask $task): int
    {
        return TrendVisionOneConfig::isEnabled() && TrendVisionOneConfig::isConfigured()
            ? self::logEdrSteps($task, self::VENDOR, self::synchronize(TrendVisionOneConfig::client()))
            : 0;
    }

    /**
     * Un passage complet : postes, puis alertes. Bilan par liste, gardé dans la configuration.
     *
     * @return array<string, array{items: int, new: int, complete: bool, error: string}>
     */
    public static function synchronize(TrendVisionOneClient $client): array
    {
        $steps = self::runEdrSteps([
            'endpoints' => static fn (): array => self::syncEndpoints($client),
            'alerts'    => static fn (): array => self::syncAlerts($client),
        ], TrendVisionOneClient::BLOCKING_ERRORS);
        TrendVisionOneConfig::setLastRun($steps);

        return $steps;
    }

    /**
     * Postes, rapprochés des ordinateurs GLPI. Liste complète : les postes disparus de la console
     * sont oubliés ; interrompue : rien n'est retiré. Un poste est actif si son agent de protection
     * ou son capteur (non arrêté) a joint la console dans les ACTIVE_DAYS derniers jours.
     *
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncEndpoints(TrendVisionOneClient $client): array
    {
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        $limit = date('Y-m-d H:i:s', (int) strtotime($now) - TrendVisionOneConfig::ACTIVE_DAYS * DAY_TIMESTAMP);
        $ids = [];
        $new = 0;
        $fetch = $client->fetchEndpoints(static function (array $page) use (&$ids, &$new, $now, $limit): void {
            foreach (array_filter(array_map([TrendVisionOneParser::class, 'endpoint'], $page)) as $endpoint) {
                $computerId = self::matchComputer($endpoint['computer_name'], $endpoint['serial']);
                $protectedAt = EdrCsvImport::parseDate($endpoint['protected_at']);
                $saved = self::upsertEdrAgent('agent_guid', array_intersect_key(
                    $endpoint,
                    array_flip(self::ENDPOINT_FIELDS)
                ) + [
                    'last_seen'    => EdrCsvImport::parseDate($endpoint['last_seen']),
                    'is_active'    => $protectedAt !== null && $protectedAt >= $limit ? 1 : 0,
                    'computers_id' => $computerId,
                    'entities_id'  => self::entityFor($computerId),
                    'date_mod'     => $now,
                ]);
                $ids[] = $saved['id'];
                $new += (int) $saved['new'];
            }
        });
        if ($fetch['complete']) {
            self::forgetUnseenAgents($ids);
        }

        return self::edrStepResult($fetch, $new);
    }

    /**
     * Nouvelles alertes, gardées comme propositions. Trend les donne de la plus ancienne à la plus
     * récente : une lecture interrompue reprend donc après la dernière alerte lue ; si l'ordre
     * n'est pas respecté, la date de reprise n'avance qu'après une lecture complète.
     *
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncAlerts(TrendVisionOneClient $client): array
    {
        $latest = '';
        $sorted = true;
        $new = 0;
        $fetch = $client->fetchAlerts(
            TrendVisionOneConfig::alertsFrom(),
            static function (array $page) use (&$latest, &$sorted, &$new): void {
                foreach (array_filter(array_map([TrendVisionOneParser::class, 'alert'], $page)) as $proposal) {
                    if ($proposal['detected_at'] !== '') {
                        $created = TrendVisionOneParser::apiDate($proposal['detected_at']);
                        $sorted = $sorted && $created >= $latest;
                        $latest = max($latest, $created);
                    }
                    $new += (int) self::propose($proposal);
                }
            }
        );
        if ($latest !== '' && ($fetch['complete'] || $sorted)) {
            TrendVisionOneConfig::setAlertsSince($latest);
        }

        return self::edrStepResult($fetch, $new);
    }

    /**
     * Enregistre une proposition si son identifiant est inconnu (ici ou dans l'import EDR).
     * Ordinateur : celui du poste de même identifiant dans l'inventaire, sinon de même nom exact.
     *
     * @param array<string, string> $proposal
     */
    public static function propose(array $proposal): bool
    {
        global $DB;

        $alertId = mb_substr($proposal['alert_id'], 0, 64);
        if (self::isKnownEdrAlert($alertId)) {
            return false;
        }
        $endpoint = $proposal['agent_id'] === '' ? null : $DB->request([
            'SELECT' => ['computers_id'],
            'FROM'   => self::AGENTS_TABLE,
            'WHERE'  => ['agent_guid' => $proposal['agent_id']],
        ])->current();
        $computerId = (int) ($endpoint['computers_id'] ?? 0)
            ?: self::matchComputer($proposal['hostname'], '');

        return self::storeEdrProposal($proposal, $alertId, self::VENDOR, $computerId);
    }

    /**
     * L'inventaire des postes a déjà été lu : il peut servir de preuve. Le droit de le lire est
     * facultatif : sans lui, afficher un parc « couvert à 0 % » serait faux.
     */
    public static function hasData(): bool
    {
        global $DB;

        $step = TrendVisionOneConfig::lastRun()['steps']['endpoints'] ?? null;

        return $step !== null
            && TrendVisionOneConfig::isConfigured()
            && $DB->tableExists(self::AGENTS_TABLE)
            && ($step['error'] === '' || countElementsInTable(self::AGENTS_TABLE) > 0);
    }

    /**
     * Couverture du parc visible, d'après la dernière lecture : null si le connecteur n'a encore
     * rien lu. « sensor_off » : postes dont le capteur de détection et réponse est arrêté.
     *
     * @return array{agents: int, active: int, covered: int, computers: int, rate: float|null,
     *     inactive: int, updated: string, sensor_off: int}|null
     */
    public static function coverage(): ?array
    {
        return self::hasData() ? self::edrFleetCoverage() + [
            'sensor_off' => countElementsInTable(
                self::AGENTS_TABLE,
                ['sensor_status' => TrendVisionOneParser::SENSOR_DISABLED]
            ),
        ] : null;
    }

    /**
     * Carte de l'écran de vérification (import EDR).
     *
     * @return array<string, mixed>|null
     */
    public static function reviewData(): ?array
    {
        $labels = [
            'title'      => __('Trend Vision One alerts to review', 'grcmanager'),
            'empty'      => __('No Trend Vision One alert waiting for review.', 'grcmanager'),
            'intro'      => __(
                'Tick the alerts that deserve a security incident: each one becomes an incident with its computer '
                    . 'and the MITRE ATT&CK techniques given by Trend. An alert may affect several computers: '
                    . 'only the first one is kept, open the console to see the others. The alerts you do not '
                    . 'need can be set aside. Nothing is changed in Trend Vision One.',
                'grcmanager'
            ),
            'agent_name' => __('Endpoint name in Trend Vision One', 'grcmanager'),
        ];

        return self::edrReview(
            ['prefix' => 'trendv1', 'anchor' => 'grc-trendv1-review', 'vendor' => self::VENDOR, 'labels' => $labels],
            TrendVisionOneConfig::isConfigured(),
            TrendVisionOneConfig::isEnabled(),
            TrendVisionOneConfig::lastRun(),
            'grc-trend-vision-one'
        );
    }

    /** Message affiché tant que la clé n'est pas enregistrée. */
    public static function missingKeyMessage(): string
    {
        return __('Enter the Trend Vision One API key first.', 'grcmanager');
    }

    /**
     * Lecture demandée depuis « Assistance > Incidents de sécurité > Import des alertes EDR ».
     * Même passage que la tâche automatique ; résultat en messages. Droit vérifié par l'appelant.
     */
    public static function fetchNow(): void
    {
        if (!TrendVisionOneConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(self::missingKeyMessage()), false, ERROR);

            return;
        }
        $steps = self::synchronize(TrendVisionOneConfig::client());
        self::reportEdrRun($steps, sprintf(
            __('Trend Vision One read: %1$d new alert(s) to review, %2$d endpoint(s).', 'grcmanager'),
            $steps['alerts']['new'],
            $steps['endpoints']['items']
        ), self::SKIPPED);
    }

    /** Message lisible d'un code d'erreur (jamais la clé). */
    public static function errorLabel(string $error): string
    {
        return match ($error) {
            ''                                       => '',
            self::SKIPPED                            => __(
                'Not read during this run: an earlier step stopped it.',
                'grcmanager'
            ),
            TrendVisionOneClient::ERROR_REGION       => __('Choose the region of your Trend Vision One.', 'grcmanager'),
            TrendVisionOneClient::ERROR_UNAUTHORIZED => __(
                'Trend Vision One refused the API key: check the key, its expiry date and the region.',
                'grcmanager'
            ),
            TrendVisionOneClient::ERROR_FORBIDDEN    => __(
                'The role of the Trend Vision One API key does not allow this reading (403): give it the '
                    . 'permissions shown in the settings.',
                'grcmanager'
            ),
            TrendVisionOneClient::ERROR_NOT_FOUND    => __(
                'This information is not available for this Trend Vision One account (404).',
                'grcmanager'
            ),
            TrendVisionOneClient::ERROR_RATE_LIMITED => __(
                'Trend Vision One limits the number of requests (429): the next run resumes the reading.',
                'grcmanager'
            ),
            TrendVisionOneClient::ERROR_UNREACHABLE  => __(
                'Trend Vision One could not be reached: check the outgoing connections of the GLPI server '
                    . '(HTTPS, port 443) and its proxy.',
                'grcmanager'
            ),
            TrendVisionOneClient::ERROR_INTERNAL     => __(
                'The address of Trend Vision One was refused as an internal address: check the DNS of the '
                    . 'GLPI server.',
                'grcmanager'
            ),
            TrendVisionOneClient::ERROR_UNAVAILABLE  => __(
                'Trend Vision One is unavailable: the next run tries again.',
                'grcmanager'
            ),
            TrendVisionOneClient::ERROR_TOO_LARGE    => __(
                'Trend Vision One sent more data than expected at once: the reading was stopped.',
                'grcmanager'
            ),
            TrendVisionOneClient::ERROR_INVALID,
            TrendVisionOneClient::ERROR_NEXT_LINK    => __(
                'Trend Vision One sent an unexpected answer: the reading was stopped.',
                'grcmanager'
            ),
            default                                  => __('Trend Vision One returned an error.', 'grcmanager'),
        };
    }

    /**
     * Régions proposées et leur libellé, dans l'ordre de TrendVisionOneClient::REGIONS.
     *
     * @return array<string, string>
     */
    public static function regionLabels(): array
    {
        return [
            'eu'    => __('Europe (Germany)', 'grcmanager'),
            'uk'    => __('United Kingdom', 'grcmanager'),
            'us'    => __('United States', 'grcmanager'),
            'ca'    => __('Canada', 'grcmanager'),
            'au'    => __('Australia', 'grcmanager'),
            'in'    => __('India', 'grcmanager'),
            'id'    => __('Indonesia', 'grcmanager'),
            'jp'    => __('Japan', 'grcmanager'),
            'sg'    => __('Singapore', 'grcmanager'),
            'mea'   => __('United Arab Emirates', 'grcmanager'),
            'za'    => __('South Africa', 'grcmanager'),
            'usgov' => __('United States (government)', 'grcmanager'),
        ];
    }

    /**
     * Données du bloc de réglage. La clé n'y figure jamais : seulement sa présence.
     *
     * @return array<string, mixed>
     */
    public static function configData(): array
    {
        return self::edrTaskData() + [
            'enabled'         => TrendVisionOneConfig::isEnabled(),
            'configured'      => TrendVisionOneConfig::isConfigured(),
            'region'          => TrendVisionOneConfig::region(),
            'regions'         => self::regionLabels(),
            'hosts'           => TrendVisionOneClient::REGIONS,
            'entities_id'     => TrendVisionOneConfig::entityId(),
            'timeout'         => TrendVisionOneConfig::timeout(),
            'timeout_min'     => TrendVisionOneClient::MIN_TIMEOUT,
            'timeout_max'     => TrendVisionOneClient::MAX_TIMEOUT,
            'timeout_default' => TrendVisionOneClient::TIMEOUT,
            'active_days'     => TrendVisionOneConfig::ACTIVE_DAYS,
            'last_run'        => TrendVisionOneConfig::lastRun(),
            'checks'          => TrendVisionOneConfig::checks(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getStepLabels(): array
    {
        return ['endpoints' => __('Endpoints', 'grcmanager'), 'alerts' => __('Alerts', 'grcmanager')];
    }
}
