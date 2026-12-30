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

namespace GlpiPlugin\Grcmanager\Services\Monitoring;

use Closure;
use DateTimeImmutable;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #1969 : pilote Centreon du module « Supervision (NMS) », en LECTURE SEULE, par l'API REST v2.
 *
 * Écrit d'après la documentation officielle, sans instance réelle :
 * - spécification OpenAPI : chemins, paramètres, schémas Monitoring.HostMain, Monitoring.ResourceMain,
 *   Monitoring.ResourceStatus, Downtime.Host et Meta, en-tête X-AUTH-TOKEN, adresse « …/centreon »
 *   https://github.com/centreon/centreon/blob/develop/centreon/doc/API/centreon-api.yaml ;
 * - jeton d'API (type API, lié à un utilisateur, valable un temps donné) :
 *   https://docs.centreon.com/docs/24.10/api/api-tokens/ ;
 * - accès à l'API d'un utilisateur non administrateur (« Realtime API ») :
 *   https://docs.centreon.com/docs/monitoring/basic-objects/contacts-create/ ;
 * - états et types d'état (HARD = confirmé) :
 *   https://docs.centreon.com/docs/alerts-notifications/concepts/ ;
 * - « latest » accepté comme version de l'API, réponse de /platform/versions :
 *   https://docs.centreon.com/docs/api/rest-api-v2/.
 * Version la plus ancienne contrôlée dans cette documentation : 24.10.
 *
 * Règles :
 * - quatre chemins, tous en GET (liste fermée READ_PATHS). Se limiter à GET ne suffirait pas :
 *   GET /configuration/monitoring-servers/generate-and-reload recharge la configuration des
 *   collecteurs ;
 * - jeton dans l'en-tête X-AUTH-TOKEN, jamais dans l'adresse, un message d'erreur ni un journal ;
 *   chiffré avec la clé de GLPI. Le jeton de /login n'est pas utilisé : il est supprimé après une
 *   heure sans usage ;
 * - appels par Http::send() : proxy de GLPI, redirections refusées, adresses internes seulement si
 *   l'administrateur les a autorisées, certificat TLS vérifié.
 *
 * Correspondances :
 * - hôte : id, name, display_name, address_ip (adresse, ou nom DNS s'il ne s'agit pas d'une adresse).
 *   DOWN confirmé (state 1, state_type 1) = injoignable ; UNREACHABLE dépend d'un hôte parent en
 *   panne : jamais compté comme DOWN ; PENDING = pas encore contrôlé ;
 * - problème : ressource hôte ou service (states=resources_problems, status_types=hard), gravité par
 *   PROBLEM_SEVERITY ; is_acknowledged = acquitté ; is_in_downtime = en maintenance ;
 * - heure : last_status_change, dernier changement d'état (« au moins depuis ») ;
 * - maintenance d'un hôte : scheduled_downtime_depth, et sa période lue dans la liste des maintenances
 *   d'hôtes. /monitoring/hosts/downtimes est lu plutôt que /monitoring/downtimes : la documentation ne
 *   dit pas comment ce dernier distingue une maintenance d'hôte d'une maintenance de service.
 *
 * Points non documentés par la spécification, lus dans le code source publié par Centreon :
 * - resources_problems = tout état autre que UP, OK et PENDING, acquitté ou en maintenance compris
 *   (Core/Resources/Infrastructure/Repository/DbReadResourceRepository.php) ;
 * - une page au-delà de la dernière est vide (SqlRequestParametersTranslator, LIMIT) ; la lecture
 *   s'arrête à la première page sans ligne nouvelle, ce qui reste juste si le serveur renvoie des
 *   pages plus courtes que demandé ou répète la dernière ;
 * - les hôtes internes portent un nom en « _Module_ » (MonitoringRepositoryRDB::findHosts()) ;
 * - /platform/versions répond sans jeton (config/packages/security.yaml) : l'essai de la connexion lit
 *   donc aussi un hôte.
 *
 * Absents des appels lus : numéro de série, SLA, heure de retour à la normale, disponibilité mesurée
 * (étape 2 de l'issue) : capacités désactivées.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-type Window array{active: bool, from: int, until: int}
 * @phpstan-import-type FetchResult from MonitoringDriver
 * @phpstan-import-type HostRow from MonitoringDriver
 * @phpstan-import-type ProblemRow from MonitoringDriver
 */
final class CentreonDriver implements MonitoringDriver
{
    public const SOURCE = 'centreon';

    /** Chemin d'installation de la documentation (servers : {protocol}://{server}:{port}/centreon). */
    public const DEFAULT_PATH = '/centreon';

    public const PATH_VERSIONS = '/api/latest/platform/versions';
    public const PATH_HOSTS = '/api/latest/monitoring/hosts';
    public const PATH_RESOURCES = '/api/latest/monitoring/resources';
    public const PATH_DOWNTIMES = '/api/latest/monitoring/hosts/downtimes';

    /** Seuls appels envoyés : des lectures. */
    public const READ_PATHS = [
        self::PATH_VERSIONS, self::PATH_HOSTS, self::PATH_RESOURCES, self::PATH_DOWNTIMES,
    ];

    public const HEADER_TOKEN = 'X-AUTH-TOKEN';

    /** Problèmes confirmés des hôtes et des services (valeurs JSON documentées). */
    public const PROBLEM_FILTERS = [
        'types'        => '["host","service"]',
        'states'       => '["resources_problems"]',
        'status_types' => '["hard"]',
    ];

    /** Lignes par page (paramètre limit : au moins 1, aucun maximum documenté). */
    public const PAGE_SIZE = 500;

    /** Lignes lues au plus par liste, et pages au plus si le serveur en renvoie de plus courtes. */
    public const MAX_HOSTS = 10000;
    public const MAX_ALARMS = 5000;
    public const MAX_DOWNTIMES = 5000;
    public const MAX_PAGES = 120;

    public const TIMEOUT = 30;

    /** Gravité GRC (échelle de Zabbix) de chaque état en problème (Monitoring.ResourceStatus, name). */
    public const PROBLEM_SEVERITY = [
        'DOWN'        => ZabbixRules::SEVERITY_DISASTER,
        'UNREACHABLE' => ZabbixRules::SEVERITY_AVERAGE,
        'CRITICAL'    => ZabbixRules::SEVERITY_DISASTER,
        'WARNING'     => ZabbixRules::SEVERITY_AVERAGE,
        'UNKNOWN'     => ZabbixRules::SEVERITY_WARNING,
    ];
    private const NOT_A_PROBLEM = ['', 'UP', 'OK', 'PENDING'];

    /** États d'un hôte (Monitoring.HostMin, state) et type d'état (Monitoring.HostMain, state_type). */
    private const HOST_DOWN = 1;
    private const HOST_PENDING = 4;
    private const STATE_HARD = 1;

    /** Dernière date gardée, un jour avant la limite des colonnes timestamp (19/01/2038). */
    private const MAX_TIME = 2147483647 - 86400;

    /** Hôtes internes de Centreon (méta-services, activités métier) : aucun équipement derrière. */
    private const INTERNAL_HOST_PREFIX = '_Module_';

    /** État d'interface « indisponible » attendu par ZabbixRules::status(). */
    private const UNAVAILABLE = 2;

    /** @var Transport */
    private Closure $transport;

    /**
     * @param string $baseUrl adresse du serveur, déjà normalisée (normalizeBaseUrl())
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $token,
        ?Closure $transport = null
    ) {
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers,
            ?string $body
        ): array {
            $error = null;
            $response = Http::send($method, $url, $headers, $error, self::TIMEOUT, $body);

            return $response + ['error' => (string) $error];
        };
    }

    /**
     * Adresse du serveur Centreon, mêmes contrôles que les autres outils. Sans chemin saisi, celui de
     * la documentation (/centreon) est ajouté.
     */
    public static function normalizeBaseUrl(string $url, bool $allowHttp = false): ?string
    {
        $base = OpManagerDriver::normalizeBaseUrl($url, $allowHttp);
        if ($base === null) {
            return null;
        }

        return (string) parse_url($base, PHP_URL_PATH) === '' ? $base . self::DEFAULT_PATH : $base;
    }

    public static function isReadPath(string $path): bool
    {
        return in_array($path, self::READ_PATHS, true);
    }

    public function source(): string
    {
        return self::SOURCE;
    }

    public function capabilities(): array
    {
        return [
            self::CAPABILITY_SLA             => false,
            self::CAPABILITY_ACKNOWLEDGEMENT => true,
            self::CAPABILITY_SERIAL          => false,
            self::CAPABILITY_RECOVERY        => false,
            // Étape 2 de l'issue #1969 : la disponibilité reste estimée d'après les problèmes.
            self::CAPABILITY_HOST_AVAILABILITY => false,
        ];
    }

    /**
     * Un appel GET. Refuse tout chemin hors de READ_PATHS, avant l'envoi.
     *
     * @param array<string, string|int> $query
     * @return array{result: mixed, error: string, status: int}
     */
    public function get(string $path, array $query = []): array
    {
        $failed = static fn (string $error, int $status = 0): array
            => ['result' => null, 'error' => $error, 'status' => $status];
        if (!self::isReadPath($path)) {
            return $failed(ZabbixClient::ERROR_METHOD);
        }
        // Tout caractère hors de l'ASCII visible est refusé avant l'envoi (en-tête HTTP).
        if ($this->baseUrl === '' || preg_match('/^[\x21-\x7E]{1,255}$/D', $this->token) !== 1) {
            return $failed(ZabbixClient::ERROR_CONFIG);
        }
        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $headers = [self::HEADER_TOKEN => $this->token, 'Accept' => 'application/json'];
        $response = ($this->transport)('GET', $url, $headers, null);
        $status = (int) $response['status'];
        if ($status === 0) {
            $reason = (string) ($response['error'] ?? '');
            foreach ([Http::ERROR_INTERNAL, Http::ERROR_GLPI_CONTEXT] as $internal) {
                if (str_starts_with($reason, $internal)) {
                    return $failed(ZabbixClient::ERROR_INTERNAL);
                }
            }

            return $failed(ZabbixClient::ERROR_UNREACHABLE);
        }
        if ($status < 200 || $status >= 300) {
            // Réponses documentées : 401 Unauthorized, 403 Forbidden, 404 et 500.
            return $failed(match ($status) {
                401     => ZabbixClient::ERROR_UNAUTHORIZED,
                403     => ZabbixClient::ERROR_FORBIDDEN,
                default => ZabbixClient::ERROR_STATUS,
            }, $status);
        }
        $data = json_decode($response['body'], true);

        return is_array($data)
            ? ['result' => $data, 'error' => '', 'status' => $status]
            : $failed(ZabbixClient::ERROR_INVALID, $status);
    }

    /**
     * Essai de la connexion : la version, puis un hôte (la version se lit sans jeton). Rien n'est
     * enregistré.
     */
    public function test(): array
    {
        $version = $this->version();
        if ($version['error'] !== '') {
            return $version;
        }
        $hosts = $this->get(self::PATH_HOSTS, ['limit' => 1, 'page' => 1]);
        $error = $hosts['error'];
        if ($error === '' && !is_array($hosts['result']['result'] ?? null)) {
            $error = ZabbixClient::ERROR_INVALID;
        }

        return ['version' => $error === '' ? $version['version'] : '', 'error' => $error];
    }

    /**
     * @return FetchResult
     */
    public function fetch(int $periodDays, int $now): array
    {
        $out = [
            'version' => '', 'hosts' => [], 'problems' => [], 'services' => [], 'sla_supported' => false,
            'truncated' => false, 'complete' => false, 'error' => '',
        ];
        $version = $this->version();
        if ($version['error'] !== '') {
            return ['error' => $version['error']] + $out;
        }
        $rowId = static fn (array $row): string => self::identifier($row['id'] ?? '');
        // Un tri sur l'identifiant garde les pages stables si un état change pendant la lecture.
        $lists = [
            'hosts'     => [self::PATH_HOSTS, ['sort_by' => '{"host.id":"ASC"}'], $rowId, self::MAX_HOSTS],
            'problems'  => [
                self::PATH_RESOURCES,
                self::PROBLEM_FILTERS + ['sort_by' => '{"type":"ASC","id":"ASC","parent_name":"ASC"}'],
                self::resourceId(...),
                self::MAX_ALARMS,
            ],
            // Maintenances en cours ou à venir seulement (l'historique peut être très long). Recherche
            // par horodatage : même forme que l'exemple de Monitoring.ResourceLinks (downtimes).
            'downtimes' => [
                self::PATH_DOWNTIMES,
                [
                    'search'  => '{"$and":[{"end_time":{"$gt":' . $now . '}},{"is_cancelled":{"$neq":1}}]}',
                    'sort_by' => '{"id":"ASC"}',
                ],
                $rowId,
                self::MAX_DOWNTIMES,
            ],
        ];
        $rows = [];
        // Tout échec arrête la lecture : une liste partielle ne doit jamais faire croire qu'un
        // problème est revenu à la normale.
        foreach ($lists as $name => [$path, $query, $identify, $max]) {
            $list = $this->pages($path, $query, $identify, $max);
            if ($list['error'] !== '') {
                return ['error' => $list['error']] + $out;
            }
            $rows[$name] = $list['rows'];
            $out['truncated'] = $out['truncated'] || $list['truncated'];
        }

        return [
            'version'  => $version['version'],
            'hosts'    => self::hostRows($rows['hosts'], self::maintenanceWindows($rows['downtimes'], $now)),
            'problems' => self::problemRows($rows['problems'], $now),
            'complete' => true,
        ] + $out;
    }

    /**
     * Version de Centreon (web.version). Un refus (403) ou un chemin absent (404) n'empêche pas la
     * lecture : version vide, la liste des hôtes décide.
     *
     * @return array{version: string, error: string}
     */
    private function version(): array
    {
        $answer = $this->get(self::PATH_VERSIONS);
        if ($answer['error'] !== '') {
            return ['version' => '', 'error' => in_array($answer['status'], [403, 404], true) ? '' : $answer['error']];
        }
        $version = $answer['result']['web']['version'] ?? '';

        return ['version' => is_string($version) ? self::clean($version, 64) : '', 'error' => ''];
    }

    /**
     * Une liste, page par page, jusqu'à la première page qui n'apporte aucune ligne nouvelle ou
     * jusqu'à $max lignes. meta.total n'est pas lu : la documentation le plafonne à 1 000 pour les
     * ressources (meta.is_approximate).
     *
     * @param array<string, string> $query
     * @param Closure(array<string, mixed>): string $identify
     * @return array{rows: list<array<string, mixed>>, truncated: bool, error: string}
     */
    private function pages(string $path, array $query, Closure $identify, int $max): array
    {
        $rows = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $answer = $this->get($path, $query + ['limit' => self::PAGE_SIZE, 'page' => $page]);
            if ($answer['error'] !== '') {
                return ['rows' => [], 'truncated' => false, 'error' => $answer['error']];
            }
            $list = $answer['result']['result'] ?? null;
            if (!is_array($list) || !array_is_list($list)) {
                return ['rows' => [], 'truncated' => false, 'error' => ZabbixClient::ERROR_INVALID];
            }
            $before = count($rows);
            $readable = 0;
            foreach ($list as $row) {
                $id = is_array($row) ? $identify($row) : '';
                if ($id !== '') {
                    $readable++;
                    $rows['#' . $id] ??= $row;
                }
            }
            if ($list !== [] && $readable === 0) {
                // Aucune ligne reconnue : ce n'est pas la réponse documentée, ni une fin de liste.
                return ['rows' => [], 'truncated' => false, 'error' => ZabbixClient::ERROR_INVALID];
            }
            if (count($rows) > $max) {
                return ['rows' => array_slice(array_values($rows), 0, $max), 'truncated' => true, 'error' => ''];
            }
            if (count($rows) === $before) {
                return ['rows' => array_values($rows), 'truncated' => false, 'error' => ''];
            }
        }

        return ['rows' => array_values($rows), 'truncated' => true, 'error' => ''];
    }

    // ------------------------------------------------------------------ Mise en forme des réponses.

    private static function identifier(mixed $value): string
    {
        return is_int($value) || (is_string($value) && preg_match('/^\d{1,20}$/D', $value) === 1)
            ? (string) $value : '';
    }

    /**
     * Hôte d'une ressource : host_id, sinon l'hôte lui-même ou le parent du service.
     *
     * @param array<string, mixed> $row
     */
    private static function resourceHostId(array $row): string
    {
        $hostId = self::identifier($row['host_id'] ?? '');
        if ($hostId !== '') {
            return $hostId;
        }

        return self::identifier(($row['type'] ?? '') === 'host' ? $row['id'] ?? '' : $row['parent']['id'] ?? '');
    }

    /**
     * Identifiant d'une ressource, de la forme documentée pour uuid (« h13-s21 ») : hôte, puis service.
     *
     * @param array<string, mixed> $row
     */
    private static function resourceId(array $row): string
    {
        $hostId = self::resourceHostId($row);
        $type = $row['type'] ?? '';
        if ($hostId === '' || $type === 'host') {
            return $hostId === '' ? '' : 'h' . $hostId;
        }
        $serviceId = $type === 'service' ? self::identifier($row['service_id'] ?? $row['id'] ?? '') : '';

        return $serviceId === '' ? '' : 'h' . $hostId . '-s' . $serviceId;
    }

    /**
     * Texte non fiable (nom, résultat d'une sonde) : une ligne, sans caractère de contrôle, tronqué.
     * Les balises éventuelles restent du texte : elles sont échappées à l'affichage.
     */
    public static function clean(mixed $value, int $length = 255): string
    {
        $text = is_scalar($value) ? (string) $value : '';

        return mb_substr(trim((string) preg_replace('/[\p{Cc}\p{Cf}\s]+/u', ' ', $text)), 0, $length);
    }

    /**
     * Date ISO 8601 avec son fuseau (« All dates are in ISO 8601 format », format date-time) ; null
     * si elle est absente, illisible, sans fuseau ou hors de ce qu'une colonne timestamp peut garder.
     */
    public static function timestamp(mixed $value): ?int
    {
        $pattern = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:?\d{2})$/D';
        if (!is_string($value) || preg_match($pattern, $value) !== 1) {
            return null;
        }
        try {
            $time = (new DateTimeImmutable($value))->getTimestamp();
        } catch (\Exception) {
            return null;
        }

        return $time > 0 && $time <= self::MAX_TIME ? $time : null;
    }

    /**
     * Maintenance de chaque hôte : celle en cours (la plus longue à finir), sinon la prochaine.
     *
     * @param list<array<string, mixed>> $downtimes
     * @return array<string, Window>
     */
    public static function maintenanceWindows(array $downtimes, int $now): array
    {
        $windows = [];
        foreach ($downtimes as $downtime) {
            $hostId = self::identifier($downtime['host_id'] ?? '');
            $from = self::timestamp($downtime['start_time'] ?? null);
            $until = self::timestamp($downtime['end_time'] ?? null);
            if ($hostId === '' || $from === null || $until === null || ($downtime['is_cancelled'] ?? false) === true) {
                continue;
            }
            $active = ($downtime['is_started'] ?? false) === true;
            $actual = self::timestamp($downtime['actual_start_time'] ?? null);
            if ($active && ($downtime['is_fixed'] ?? true) === false && $actual !== null) {
                // Maintenance flexible : sa durée court depuis le début réel, pas depuis le début prévu.
                $from = $actual;
                $until = $actual + max(0, (int) ($downtime['duration'] ?? 0));
            }
            if ($until <= $now || $until > self::MAX_TIME) {
                continue;
            }
            $known = $windows[$hostId] ?? null;
            $better = $known === null
                || ($active && !$known['active'])
                || ($active && $until > $known['until'])
                || (!$active && !$known['active'] && $from < $known['from']);
            if ($better) {
                $windows[$hostId] = ['active' => $active, 'from' => $from, 'until' => $until];
            }
        }

        return $windows;
    }

    /**
     * Hôtes au format des lignes stockées.
     *
     * @param list<array<string, mixed>> $hosts
     * @param array<string, Window> $windows
     * @return list<HostRow>
     */
    public static function hostRows(array $hosts, array $windows = []): array
    {
        $rows = [];
        foreach ($hosts as $host) {
            $id = self::identifier($host['id'] ?? '');
            $host += ['name' => '', 'display_name' => '', 'address_ip' => '', 'state' => null, 'state_type' => null];
            $technical = self::clean($host['name']);
            if ($id === '' || str_starts_with($technical, self::INTERNAL_HOST_PREFIX)) {
                continue;
            }
            $visible = self::clean($host['display_name']);
            $address = self::clean($host['address_ip']);
            $isIp = filter_var($address, FILTER_VALIDATE_IP) !== false;
            $isName = !$isIp && str_contains($address, '.')
                && preg_match('/^[A-Za-z0-9.\-_]{1,253}$/D', $address) === 1;
            $window = $windows[$id] ?? null;
            $inMaintenance = (int) ($host['scheduled_downtime_depth'] ?? 0) > 0 || ($window['active'] ?? false);
            if ($window !== null && $window['active'] !== $inMaintenance) {
                // En maintenance, mais la seule période connue est une autre, à venir.
                $window = null;
            }
            $down = $host['state'] === self::HOST_DOWN && $host['state_type'] === self::STATE_HARD;
            $rows[] = [
                'hostid'            => $id,
                'host'              => $technical !== '' ? $technical : $id,
                'name'              => $visible !== '' ? $visible : ($technical !== '' ? $technical : $id),
                // Seuls les hôtes activés sont en supervision temps réel : un hôte désactivé est absent.
                'monitored'         => true,
                'ips'               => $isIp ? [$address] : [],
                'dns'               => $isName ? [$address] : [],
                'availability'      => $down ? [self::UNAVAILABLE] : [],
                'serial'            => '',
                'pending'           => $host['state'] === self::HOST_PENDING,
                'maintenance'       => $inMaintenance,
                'maintenance_from'  => $window['from'] ?? null,
                'maintenance_until' => $window['until'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * Ressource saturée (A.8.6), d'après le nom du service. Les connecteurs de supervision officiels
     * nomment leurs services Cpu, Load, Memory, Swap, Disk-… et Inodes-… ; Disk-IO mesure des accès,
     * pas une saturation :
     * https://docs.centreon.com/pp/integrations/plugin-packs/procedures/operatingsystems-linux-snmp/
     */
    public static function capacity(string $service): string
    {
        return match (true) {
            preg_match('/^disk-(?!io\b)/i', $service) === 1 => ZabbixRules::CAPACITY_STORAGE,
            preg_match('/^load$/i', $service) === 1         => ZabbixRules::CAPACITY_CPU,
            default                                         => (string) ZabbixRules::capacityKind($service),
        };
    }

    /**
     * Problèmes au format des lignes stockées : les plus graves d'abord, puis les plus récents. Un état
     * inconnu de la documentation est gardé, non classé.
     *
     * @param list<array<string, mixed>> $resources
     * @return list<ProblemRow>
     */
    public static function problemRows(array $resources, int $now): array
    {
        $rows = [];
        foreach ($resources as $resource) {
            $id = self::resourceId($resource);
            $status = strtoupper(self::clean($resource['status']['name'] ?? '', 32));
            if ($id === '' || in_array($status, self::NOT_A_PROBLEM, true)) {
                continue;
            }
            $isHost = $resource['type'] === 'host';
            // Un hôte porte déjà son nom dans sa colonne : son état sert d'intitulé.
            $title = $isHost ? $status : self::clean($resource['name'] ?? '');
            $output = self::clean($resource['information'] ?? '');
            $clock = self::timestamp($resource['last_status_change'] ?? null);
            $rows[] = [
                'eventid'      => $id,
                'hostid'       => self::resourceHostId($resource),
                'name'         => mb_substr(implode(': ', array_filter(
                    [$title, $output],
                    static fn (string $text): bool => $text !== ''
                )), 0, 255) ?: $id,
                'severity'     => self::PROBLEM_SEVERITY[$status] ?? ZabbixRules::SEVERITY_NOT_CLASSIFIED,
                'clock'        => min($clock ?? $now, $now),
                'r_clock'      => null,
                'is_open'      => true,
                'acknowledged' => ($resource['is_acknowledged'] ?? false) === true,
                // Une sonde en échec (UNKNOWN) ne prouve aucune saturation.
                'capacity'     => $isHost || $status === 'UNKNOWN' ? '' : self::capacity($title),
                'code'         => $id,
                'maintenance'  => ($resource['is_in_downtime'] ?? false) === true,
            ];
        }
        usort($rows, static fn (array $a, array $b): int
            => [$b['severity'], $b['clock']] <=> [$a['severity'], $a['clock']]);

        return $rows;
    }
}
