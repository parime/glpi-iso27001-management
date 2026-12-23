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

namespace GlpiPlugin\Grcmanager;

use CronTask;
use GlpiPlugin\Grcmanager\Compat\Base\SentinelOneAlertBase;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrProposalWorkflow;
use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneClient;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConnections;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneParser;
use Session;

/**
 * Issue #707 : connecteur SentinelOne en lecture seule.
 *
 * La tâche automatique (désactivée par défaut) lit les agents, les nouvelles menaces et alertes et
 * les vulnérabilités applicatives. Les menaces et alertes ne deviennent JAMAIS des incidents
 * d'elles-mêmes : elles sont gardées ici comme propositions (statut « pending »), revues dans
 * l'écran de l'import EDR, puis créées par SecurityIncidentEdrImport::import() comme une ligne de
 * fichier CSV (même anti-doublon par identifiant d'alerte), ou écartées. Rien n'est jamais écrit
 * vers SentinelOne.
 *
 * Cloisonnement par entité : une proposition prend l'entité de l'ordinateur GLPI reconnu, sinon
 * l'entité choisie dans la configuration ; on ne voit et ne traite que celles de ses entités.
 *
 * Issue #1797 : plusieurs connexions (une par site, chacune sa clé d'API et son entité). Chacune est
 * lue à son tour ; une connexion en échec, même sur une exception, n'empêche pas les suivantes.
 * Agents, vulnérabilités et propositions gardent leur connexion : une liste complète d'un site ne
 * retire que les lignes de ce site.
 */
class SentinelOneAlert extends SentinelOneAlertBase
{
    // Issue #850 : revue, import et écart des propositions, rapprochement des postes, communs aux EDR.
    use EdrProposalWorkflow;

    public const RIGHTNAME = 'plugin_grcmanager_securityincident';

    public const STATUS_PENDING = 'pending';
    public const STATUS_IMPORTED = 'imported';
    public const STATUS_IGNORED = 'ignored';

    public const AGENTS_TABLE = 'glpi_plugin_grcmanager_sentineloneagents';
    public const VULNERABILITIES_TABLE = 'glpi_plugin_grcmanager_sentinelonevulnerabilities';

    /** Codes d'erreur affichables (bilan du dernier passage). */
    public const ERROR_CODES = [
        SentinelOneClient::ERROR_UNAUTHORIZED, SentinelOneClient::ERROR_FORBIDDEN, SentinelOneClient::ERROR_NOT_FOUND,
        SentinelOneClient::ERROR_RATE_LIMITED, SentinelOneClient::ERROR_UNREACHABLE, SentinelOneClient::ERROR_INTERNAL,
        SentinelOneClient::ERROR_INVALID, SentinelOneClient::ERROR_STATUS, self::SKIPPED,
    ];

    /** Liste non lue pendant ce passage (une liste précédente l'a arrêté). */
    public const SKIPPED = 'skipped';

    /** Propositions affichées au plus dans l'écran de vérification. */
    public const MAX_SHOWN = 200;

    /** Listes lues à chaque passage, dans cet ordre. */
    public const LISTS = ['agents', 'threats', 'alerts', 'vulnerabilities'];

    /**
     * Issue #1797 : connexion en cours de lecture (entité par défaut, reprise, rattachement des
     * lignes) ; null hors lecture.
     *
     * @var array{id: int, name: string, url: string, api_token: string, entities_id: int,
     *     is_active: int, threats_since: string, alerts_since: string, last_run: string,
     *     checks: string}|null
     */
    private static ?array $connection = null;

    /** Erreurs qui arrêtent le passage (les autres listes ne répondraient pas mieux). */
    private const BLOCKING_ERRORS = [
        SentinelOneClient::ERROR_UNAUTHORIZED,
        SentinelOneClient::ERROR_RATE_LIMITED,
        SentinelOneClient::ERROR_UNREACHABLE,
        SentinelOneClient::ERROR_INTERNAL,
        SentinelOneClient::ERROR_INVALID,
    ];

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_sentinelonealerts';
    }

    public static function getTypeName($nb = 0)
    {
        return __('SentinelOne alerts', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-search';
    }

    /** Entité de la connexion en cours de lecture, sinon celle de la première connexion. */
    public static function defaultEntityId(): int
    {
        $connection = self::$connection ?? (SentinelOneConnections::all()[0] ?? null);

        return $connection['entities_id'] ?? 0;
    }

    public static function importSource(): string
    {
        return 'SentinelOne API';
    }

    public static function cronName(): string
    {
        return 'sentinelone';
    }

    /** Les propositions ne se modifient pas à la main. */
    public function canUpdateItem(): bool
    {
        return false;
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === 'sentinelone'
            ? ['description' => __(
                'SentinelOne: reads new threats, alerts and application vulnerabilities (read only)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronSentinelone(CronTask $task): int
    {
        if (!SentinelOneConfig::isEnabled()) {
            return 0;
        }
        $volume = 0;
        foreach (self::synchronizeAll() as $run) {
            foreach ($run['steps'] as $name => $step) {
                $volume += $step['items'];
                if ($step['error'] !== '') {
                    // Nom du site, code d'erreur et libellé seulement : ni clé, ni adresse complète.
                    $task->log(sprintf(
                        'SentinelOne [%s] %s: %s',
                        $run['name'],
                        $name,
                        self::errorLabel($step['error'])
                    ));
                }
            }
        }
        $task->addVolume($volume);

        return $volume > 0 ? 1 : 0;
    }

    /**
     * Issue #1797 : lit chaque connexion active, l'une après l'autre. Une erreur (même une exception)
     * sur une connexion est notée dans son bilan et n'arrête pas les autres. Le suivi des
     * vulnérabilités du parc est recalculé une fois, à la fin.
     *
     * @param (\Closure(array<string, mixed>): SentinelOneClient)|null $clientOf client d'une connexion
     *     (SentinelOneConnections::client() par défaut ; injectable pour les tests)
     * @return array<int, array{name: string, steps: array<string, array{items: int, new: int,
     *     complete: bool, error: string}>}>
     */
    public static function synchronizeAll(?\Closure $clientOf = null): array
    {
        $clientOf ??= static fn (array $connection): SentinelOneClient => SentinelOneConnections::client($connection);
        $runs = [];
        foreach (SentinelOneConnections::active() as $connection) {
            try {
                $steps = self::synchronize($clientOf($connection), $connection['id'], false);
            } catch (\Throwable $e) {
                // Message de l'exception jamais repris : il pourrait contenir une adresse.
                $steps = array_fill_keys(
                    self::LISTS,
                    ['items' => 0, 'new' => 0, 'complete' => false, 'error' => SentinelOneClient::ERROR_STATUS]
                );
                SentinelOneConnections::setLastRun($connection['id'], $steps);
                self::$connection = null;
            }
            $runs[$connection['id']] = ['name' => $connection['name'], 'steps' => $steps];
        }
        if ($runs !== []) {
            SentinelOneConfig::setLastRun(self::mergeSteps(array_column($runs, 'steps')));
            EndpointVulnerability::sync();
        }

        return $runs;
    }

    /**
     * Un passage complet d'une connexion : agents, menaces, alertes, vulnérabilités. Bilan par
     * liste, gardé dans la connexion (affiché sur la page de configuration). Sans connexion
     * indiquée, la première.
     *
     * @param bool $refresh recalcule le suivi du parc et le bilan global (lecture d'une seule connexion)
     * @return array<string, array{items: int, new: int, complete: bool, error: string}>
     */
    public static function synchronize(SentinelOneClient $client, int $connectionId = 0, bool $refresh = true): array
    {
        self::$connection = $connectionId > 0
            ? SentinelOneConnections::find($connectionId)
            : (SentinelOneConnections::all()[0] ?? null);
        try {
            $steps = [];
            $stop = false;
            foreach (self::LISTS as $list) {
                if ($stop) {
                    $steps[$list] = ['items' => 0, 'new' => 0, 'complete' => false, 'error' => self::SKIPPED];
                    continue;
                }
                $steps[$list] = match ($list) {
                    'agents'          => self::syncAgents($client),
                    'vulnerabilities' => self::syncVulnerabilities($client),
                    default           => self::syncProposals($client, $list),
                };
                $stop = in_array($steps[$list]['error'], self::BLOCKING_ERRORS, true);
            }
            if (self::$connection !== null) {
                SentinelOneConnections::setLastRun(self::$connection['id'], $steps);
            }
        } finally {
            self::$connection = null;
        }
        if ($refresh) {
            SentinelOneConfig::setLastRun($steps);
            // Issue #1206 : suivi des vulnérabilités dans « Vulnérabilités du parc » (première
            // détection, échéance, correction) à partir de la liste qui vient d'être lue.
            EndpointVulnerability::sync();
        }

        return $steps;
    }

    /**
     * Bilan global de plusieurs connexions : éléments et nouveautés additionnés, liste complète si
     * elle l'est partout, première erreur rencontrée.
     *
     * @param list<array<string, array{items: int, new: int, complete: bool, error: string}>> $runs
     * @return array<string, array{items: int, new: int, complete: bool, error: string}>
     */
    public static function mergeSteps(array $runs): array
    {
        $merged = [];
        foreach (self::LISTS as $list) {
            $merged[$list] = ['items' => 0, 'new' => 0, 'complete' => true, 'error' => ''];
            foreach ($runs as $steps) {
                $step = $steps[$list] ?? ['items' => 0, 'new' => 0, 'complete' => false, 'error' => ''];
                $merged[$list]['items'] += $step['items'];
                $merged[$list]['new'] += $step['new'];
                $merged[$list]['complete'] = $merged[$list]['complete'] && $step['complete'];
                if ($merged[$list]['error'] === '' && $step['error'] !== '') {
                    $merged[$list]['error'] = $step['error'];
                }
            }
        }

        return $merged;
    }

    /** Rattachement à la connexion en cours (colonne de connexion), vide hors lecture. */
    private static function connectionScope(): array
    {
        return self::$connection === null ? [] : [SentinelOneConnections::FIELD => self::$connection['id']];
    }

    /**
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncAgents(SentinelOneClient $client): array
    {
        $seen = [];
        $new = 0;
        $onItems = static function (array $items) use (&$seen, &$new): void {
            foreach ($items as $item) {
                $agent = SentinelOneParser::agent($item);
                if ($agent === null) {
                    continue;
                }
                $computerId = self::matchComputer($agent['computer_name'], $agent['serial']);
                $saved = self::upsertEdrAgent('agent_id', [
                    'agent_id'      => $agent['agent_id'],
                    'uuid'          => $agent['uuid'],
                    'computer_name' => $agent['computer_name'],
                    'serial'        => $agent['serial'],
                    'os'            => $agent['os'],
                    'is_active'     => $agent['is_active'] ? 1 : 0,
                    'last_active'   => EdrCsvImport::parseDate($agent['last_active']),
                    'computers_id'  => $computerId,
                    'entities_id'   => self::entityFor($computerId),
                    'date_mod'      => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                ] + self::connectionScope());
                $seen[] = $saved['id'];
                $new += $saved['new'] ? 1 : 0;
            }
        };
        $fetch = $client->fetchAll('agents', ['limit' => '1000'], $onItems);
        // Liste complète : les agents disparus de la console sont oubliés.
        // Issue #1797 : seulement ceux de cette connexion.
        if ($fetch['complete']) {
            self::forgetUnseenAgents($seen, self::connectionScope());
        }

        return self::edrStepResult($fetch, $new);
    }

    /**
     * Nouvelles menaces ou alertes depuis la dernière lecture, gardées comme propositions. Une
     * alerte déjà connue (proposée, importée par l'API ou par un fichier CSV) n'est pas reprise.
     *
     * @param 'threats'|'alerts' $list
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncProposals(SentinelOneClient $client, string $list): array
    {
        $since = SentinelOneConnections::since(self::$connection, $list);
        $latest = $since;
        $ordered = true;
        $new = 0;
        $console = self::$connection === null ? '' : SentinelOneConnections::url(self::$connection);
        $fetch = $client->fetchAll(
            $list,
            ['createdAt__gt' => $since, 'sortBy' => SentinelOneClient::SORT_BY_CREATED[$list], 'sortOrder' => 'asc'],
            static function (array $items) use ($list, $console, &$latest, &$ordered, &$new): void {
                foreach ($items as $item) {
                    $proposal = $list === 'alerts'
                        ? SentinelOneParser::alert($item, $console)
                        : SentinelOneParser::threat($item, $console);
                    if ($proposal === null) {
                        continue;
                    }
                    $created = $proposal['detected_at'] !== ''
                        ? SentinelOneParser::apiDate($proposal['detected_at'])
                        : '';
                    if ($created !== '') {
                        $ordered = $ordered && strcmp($created, $latest) >= 0;
                        $latest = strcmp($created, $latest) > 0 ? $created : $latest;
                    }
                    $new += self::propose($proposal) ? 1 : 0;
                }
            }
        );
        // Reprise : la date avance si la liste est complète, ou si elle arrive triée (une lecture
        // interrompue reprend alors après la dernière alerte lue, sans en sauter).
        if ($latest !== $since && ($fetch['complete'] || $ordered) && self::$connection !== null) {
            SentinelOneConnections::setSince(self::$connection['id'], $list, $latest);
        }

        return self::edrStepResult($fetch, $new);
    }

    /**
     * Enregistre une proposition si son identifiant est inconnu. Renvoie true si elle est nouvelle.
     *
     * @param array<string, string> $proposal
     */
    public static function propose(array $proposal): bool
    {
        $alertId = mb_substr($proposal['alert_id'], 0, 64);
        if (self::isKnownEdrAlert($alertId)) {
            return false;
        }
        $computerId = self::computerOfAgent($proposal['agent_id']);
        if ($computerId === 0) {
            // #1084 : une alerte ne donne pas l'identifiant de l'agent, seulement son UUID.
            $computerId = self::computerOfAgentUuid((string) ($proposal['agent_uuid'] ?? ''));
        }
        if ($computerId === 0) {
            $computerId = self::matchComputer($proposal['hostname'], '');
        }

        return self::storeEdrProposal(
            $proposal,
            $alertId,
            'SentinelOne',
            $computerId,
            $proposal['kind'] === 'alert' ? 'alert' : 'threat',
            self::connectionScope()
        );
    }

    /**
     * Vulnérabilités applicatives (si la licence les expose). Liste complète : elle remplace la
     * précédente ; interrompue : les lignes lues sont ajoutées ou mises à jour, rien n'est retiré.
     *
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncVulnerabilities(SentinelOneClient $client): array
    {
        global $DB;

        $seen = [];
        $new = 0;
        $minSeverity = SentinelOneConfig::minSeverity();
        $scope = self::connectionScope();
        $onItems = static function (array $items) use (&$seen, &$new, $DB, $minSeverity, $scope): void {
            foreach ($items as $item) {
                $finding = SentinelOneParser::vulnerability($item);
                if ($finding === null) {
                    continue;
                }
                // Issue #1498 : clé d'unicité des vulnérabilités déjà importées (colonne unicity),
                // pas une empreinte de sécurité ; la changer dupliquerait les lignes existantes.
                $key = sha1(implode('|', [ // NOSONAR : clé de dédoublonnage
                    $finding['cve'], $finding['endpoint_id'], $finding['endpoint_name'],
                    $finding['application'], $finding['version'],
                ]));
                if (!SentinelOneParser::meetsMinSeverity($finding, $minSeverity)) {
                    // Issue #1160 : sous le seuil, rien n'est écrit. Une ligne déjà importée (seuil
                    // relevé depuis) est gardée telle quelle tant que SentinelOne la signale :
                    // relever le seuil n'efface rien.
                    $kept = $DB->request([
                        'SELECT' => ['id'],
                        'FROM'   => self::VULNERABILITIES_TABLE,
                        'WHERE'  => ['unicity' => $key],
                    ])->current();
                    if ($kept !== null) {
                        $seen[] = (int) $kept['id'];
                    }
                    continue;
                }
                $computerId = self::computerOfAgent($finding['endpoint_id']);
                if ($computerId === 0) {
                    $computerId = self::matchComputer($finding['endpoint_name'], '');
                }
                $row = [
                    'unicity'       => $key,
                    'cve_id'        => $finding['cve'],
                    'endpoint_id'   => $finding['endpoint_id'],
                    'endpoint_name' => $finding['endpoint_name'],
                    'application'   => $finding['application'],
                    'version'       => $finding['version'],
                    'score'         => $finding['score'],
                    'severity'      => $finding['severity'],
                    'computers_id'  => $computerId,
                    'date_mod'      => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
                ] + $scope;
                $existing = $DB->request([
                    'SELECT' => ['id'],
                    'FROM'   => self::VULNERABILITIES_TABLE,
                    'WHERE'  => ['unicity' => $key],
                ])->current();
                if ($existing !== null) {
                    $DB->update(self::VULNERABILITIES_TABLE, $row, ['id' => (int) $existing['id']]);
                    $seen[] = (int) $existing['id'];
                } else {
                    $DB->insert(self::VULNERABILITIES_TABLE, $row);
                    $seen[] = (int) $DB->insertId();
                    $new++;
                }
            }
        };
        $fetch = $client->fetchAll('vulnerabilities', ['limit' => '1000'], $onItems);
        // Issue #1797 : une liste complète ne retire que les lignes de cette connexion.
        if ($fetch['complete']) {
            $DB->delete(
                self::VULNERABILITIES_TABLE,
                $scope + ($seen === [] ? ['id' => ['>', 0]] : ['NOT' => ['id' => $seen]])
            );
        }

        return self::edrStepResult($fetch, $new);
    }

    private static function computerOfAgent(string $agentId): int
    {
        global $DB;

        if ($agentId === '') {
            return 0;
        }
        $row = $DB->request([
            'SELECT' => ['computers_id'],
            'FROM'   => self::AGENTS_TABLE,
            'WHERE'  => ['agent_id' => $agentId],
        ])->current();

        return (int) ($row['computers_id'] ?? 0);
    }

    /** Issue #1084 : ordinateur d'un agent retrouvé par son UUID (champ « uuid » des agents). */
    private static function computerOfAgentUuid(string $uuid): int
    {
        global $DB;

        if ($uuid === '') {
            return 0;
        }
        $row = $DB->request([
            'SELECT' => ['computers_id'],
            'FROM'   => self::AGENTS_TABLE,
            'WHERE'  => ['uuid' => $uuid],
            'LIMIT'  => 1,
        ])->current();

        return (int) ($row['computers_id'] ?? 0);
    }

    /**
     * Données de l'écran de vérification (import EDR) : null si le connecteur n'est pas configuré
     * et que rien n'attend.
     *
     * @return array<string, mixed>|null
     */
    public static function reviewData(): ?array
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return null;
        }
        $pending = self::pendingForCurrentUser();
        if (!SentinelOneConfig::isConfigured() && $pending['total'] === 0) {
            return null;
        }
        $rows = self::reviewRows($pending['rows']);
        $run = SentinelOneConfig::lastRun();
        $canEditConfig = (bool) Session::haveRight(
            \GlpiPlugin\Grcmanager\Install\Installer::RIGHT_NAME,
            UPDATE
        );

        return [
            // Issue #850 : carte commune aux EDR (_edr_vendor_review.html.twig), noms des champs gardés.
            'prefix'     => 's1',
            'anchor'     => 'grc-sentinelone-review',
            'vendor'     => 'SentinelOne',
            'labels'     => [
                'title'      => __('SentinelOne alerts to review', 'grcmanager'),
                'empty'      => __('No SentinelOne alert waiting for review.', 'grcmanager'),
                'intro'      => __(
                    'Tick the alerts that deserve a security incident: each one becomes an incident with its '
                        . 'indicators, MITRE ATT&CK techniques and computer. The others can be set aside. Nothing '
                        . 'is changed in SentinelOne.',
                    'grcmanager'
                ),
                'agent_name' => __('Computer name in SentinelOne', 'grcmanager'),
            ],
            'rows'       => $rows,
            'total'      => $pending['total'],
            'enabled'    => SentinelOneConfig::isEnabled(),
            'last_run'   => $run['date'] ?? '',
            'kinds'      => self::getKindLabels(),
            'severities' => \PluginGrcmanagerSecurityIncident::getSeverities(),
            'can_import' => SecurityIncidentEdrImport::canImport(),
            'config_url' => $canEditConfig
                ? \GlpiPlugin\Grcmanager\Config\ConfigTabs::anchorUrl('grc-sentinelone') : '',
            // Issue #1041 : lecture à la demande et résultat de la dernière lecture, sortis de la
            // configuration (même droit qu'avant : modifier la configuration du plugin).
            // Issue #1797 : lecture des connexions actives.
            'can_fetch'    => $canEditConfig && SentinelOneConfig::isEnabled(),
            'steps'        => is_array($run['steps'] ?? null) ? $run['steps'] : [],
            'step_labels'  => self::getStepLabels(),
            'error_labels' => self::errorLabels(),
            'agents'       => $DB->tableExists(self::AGENTS_TABLE)
                ? self::unmatchedAgents() : ['rows' => [], 'total' => 0, 'agents' => 0],
        ];
    }

    /**
     * Issue #1041 : lecture de SentinelOne demandée depuis « Assistance > Incidents de sécurité >
     * Import des alertes EDR » (auparavant depuis la configuration). Même passage que la tâche
     * automatique ; le résultat est donné en messages. Droit vérifié par l'appelant.
     */
    public static function fetchNow(): void
    {
        if (!SentinelOneConfig::isEnabled()) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Add a SentinelOne connection with its console address and API key, and turn it on, first.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $runs = self::synchronizeAll();
        $steps = self::mergeSteps(array_column($runs, 'steps'));
        // Issue #1797 : bilan de toutes les connexions, puis chaque erreur une fois par connexion
        // nommée (les autres connexions ont été lues).
        $problems = [];
        foreach ($runs as $run) {
            foreach (array_unique(array_filter(array_column($run['steps'], 'error'))) as $error) {
                if ($error !== self::SKIPPED) {
                    $problems[] = sprintf(
                        __('Connection "%1$s": %2$s', 'grcmanager'),
                        $run['name'],
                        self::errorLabel($error)
                    );
                }
            }
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __(
                'SentinelOne read: %1$d new alert(s) to review, %2$d agent(s), %3$d '
                    . 'application vulnerabilities.',
                'grcmanager'
            ),
            $steps['threats']['new'] + $steps['alerts']['new'],
            $steps['agents']['items'],
            $steps['vulnerabilities']['items']
        )), false, $problems === [] ? INFO : WARNING);
        foreach ($problems as $problem) {
            Session::addMessageAfterRedirect(htmlescape($problem), false, WARNING);
        }
    }

    /**
     * Message lisible d'un code d'erreur (jamais le jeton ni l'adresse complète).
     */
    public static function errorLabel(string $error): string
    {
        return match ($error) {
            SentinelOneClient::ERROR_UNAUTHORIZED => __(
                'SentinelOne refused the API token (401): check that it is valid and has '
                    . 'not expired.',
                'grcmanager'
            ),
            SentinelOneClient::ERROR_FORBIDDEN    => __(
                'The API token is not allowed to read this information (403): give it the '
                    . 'Viewer role on the accounts or sites to read, or check the licence.',
                'grcmanager'
            ),
            SentinelOneClient::ERROR_NOT_FOUND    => __(
                'This information is not available on this console (404): it may not be '
                    . 'included in the licence.',
                'grcmanager'
            ),
            SentinelOneClient::ERROR_RATE_LIMITED => __(
                'SentinelOne limits the number of requests (429): the next run resumes '
                    . 'where this one stopped.',
                'grcmanager'
            ),
            SentinelOneClient::ERROR_UNREACHABLE  => __(
                'The SentinelOne console could not be reached: check its address, the '
                    . 'GLPI proxy and, for an internal address, the setting that allows them.',
                'grcmanager'
            ),
            SentinelOneClient::ERROR_INTERNAL     => __(
                'The console address is an internal address, refused by default: an '
                    . 'administrator can allow internal addresses in this configuration page.',
                'grcmanager'
            ),
            SentinelOneClient::ERROR_INVALID      => __(
                'The SentinelOne console sent an unexpected answer: check the console '
                    . 'address.',
                'grcmanager'
            ),
            self::SKIPPED            => __('Not read during this run: an earlier step stopped it.', 'grcmanager'),
            ''                       => '',
            default                  => __('The SentinelOne console returned an error.', 'grcmanager'),
        };
    }

    /**
     * Données de la carte de configuration. Le jeton n'y figure jamais : seulement sa présence.
     *
     * @return array<string, mixed>
     */
    public static function configData(): array
    {
        $task = new CronTask();
        $hasTask = $task->getFromDBbyName(self::class, 'sentinelone');

        return [
            'enabled'      => SentinelOneConfig::isEnabled(),
            'configured'   => SentinelOneConfig::isConfigured(),
            // Issue #1797 : une ligne par connexion (site), sans clé d'API, seulement sa présence.
            'connections'  => array_map([SentinelOneConnections::class, 'view'], SentinelOneConnections::all()),
            // Prérequis d'une nouvelle connexion : tout « non vérifié ».
            'new_checks'   => SentinelOneConnections::checks(null),
            'allow_private' => \GlpiPlugin\Grcmanager\Compat\Http::allowsPrivateNetworks(),
            'min_severity' => SentinelOneConfig::minSeverity(),
            'min_severity_labels' => self::minSeverityLabels(),
            // Issue #1206 : délai d'attente des requêtes et ses bornes.
            'timeout'      => SentinelOneConfig::timeout(),
            'timeout_min'  => SentinelOneClient::MIN_TIMEOUT,
            'timeout_max'  => SentinelOneClient::MAX_TIMEOUT,
            'timeout_default' => SentinelOneClient::TIMEOUT,
            'last_run'     => SentinelOneConfig::lastRun(),
            'cron_url'     => $hasTask ? CronTask::getFormURLWithID($task->getID()) : '',
            'cron_active'  => $hasTask && (int) $task->fields['state'] !== CronTask::STATE_DISABLE,
            'step_labels'  => self::getStepLabels(),
            'error_labels' => self::errorLabels(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getStepLabels(): array
    {
        return [
            'agents'          => __('Agents', 'grcmanager'),
            'threats'         => __('Threats', 'grcmanager'),
            'alerts'          => __('Alerts', 'grcmanager'),
            'vulnerabilities' => __('Application vulnerabilities', 'grcmanager'),
        ];
    }

    /**
     * Issue #1160 : choix de la criticité minimale des vulnérabilités importées.
     *
     * @return array<string, string>
     */
    public static function minSeverityLabels(): array
    {
        return [
            ''         => __('All (no filter)', 'grcmanager'),
            'low'      => __('Low and above', 'grcmanager'),
            'medium'   => __('Medium and above', 'grcmanager'),
            'high'     => __('High and critical', 'grcmanager'),
            'critical' => __('Critical only', 'grcmanager'),
        ];
    }

    /**
     * Libellés des deux sortes de propositions.
     *
     * @return array<string, string>
     */
    public static function getKindLabels(): array
    {
        return [
            'threat' => __('Threat', 'grcmanager'),
            'alert'  => __('Alert', 'grcmanager'),
        ];
    }
}
