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

namespace GlpiPlugin\Grcmanager\Services\Backup;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;

/**
 * Issue #838 : lecture SEULE de Veeam Backup & Replication par son API REST (port 9419 par défaut).
 *
 * - Jeton obtenu par POST /api/oauth2/token (compte de lecture, rôle « Veeam Backup Viewer »
 *   suffisant). C'est la seule requête POST ; toutes les autres sont des GET sur deux chemins :
 *   /api/v1/restorePoints (points de restauration récents, donc dernière sauvegarde réussie de
 *   chaque machine) et /api/v1/jobs/states (dernier résultat de chaque travail). Aucune sauvegarde
 *   n'est lancée, aucun travail ni réglage n'est modifié.
 * - Le mot de passe et le jeton ne sortent que dans le corps de la demande de jeton et dans
 *   l'en-tête Authorization : jamais dans une adresse, un message d'erreur ni un journal.
 * - Pages lues par skip/limit, au plus MAX_PAGES par liste ; une lecture incomplète est signalée
 *   et ne remplace rien (BackupCoverage::importFromVeeam()).
 * - Appels par Http::send() (#658 : proxy de GLPI, délai, redirections refusées, adresses internes
 *   refusées sauf autorisation de l'administrateur). Transport injectable pour les tests.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string,
 *     headers?: array<string, string>}
 * @phpstan-type Diagnostic array{status: int, configured: string, sent: string, supported: list<string>,
 *     deprecated: list<string>, answer: string, proxy: bool}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-type HostRow array{host: string, ip: string, job: string, last_success: ?string,
 *     last_attempt: ?string, last_result: string, computers_id: int, kind: string}
 * @phpstan-type JobRow array{name: string, type: string, last_run: ?string, last_result: string, objects: int}
 * @phpstan-type RunRow array{host: string, ip: string, computers_id: int, job: string, run_date: string,
 *     started_at: ?string, duration_seconds: ?int, result: string, size_bytes: ?int}
 */
final class VeeamClient
{
    public const DEFAULT_PORT = 9419;

    /**
     * Révisions de l'API proposées (en-tête x-api-version), de VBR 12 à VBR 13.
     *
     * Issue #1087, d'après la documentation officielle uniquement :
     * - table des révisions de VBR 12 (build d'introduction,
     *   https://helpcenter.veeam.com/archive/backup/120/vbr_rest/versioning.html) : 1.1-rev0 = 12.0.0.1420,
     *   1.1-rev1 = 12.1.0.2131, 1.1-rev2 = 12.2.0.334, 1.2-rev0 = 12.3.0.310, 1.2-rev1 = 12.3.1.1139 ;
     * - table des révisions de VBR 13 (section Versioning,
     *   https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev1/tag/SectionOverview) :
     *   1.3-rev0 = 13.0.0.4967, 1.3-rev1 = 13.0.1.180, 1.3-rev2 = 13.1.0.411, 1.3-rev3 = 13.2.0.193,
     *   toutes « Supported » ; 1.1-rev0
     *   à 1.2-rev1 y sont « Deprecated » (encore utilisables, à remplacer par une révision récente) ;
     * - « l'API REST est rétrocompatible » : une révision plus ancienne reste acceptée par un serveur
     *   plus récent, pas l'inverse.
     * Non vérifié contre un vrai serveur (produit payant) : à confirmer avec la VM du laboratoire.
     */
    public const API_VERSIONS = [
        '1.1-rev0', '1.1-rev1', '1.1-rev2', '1.2-rev0', '1.2-rev1', '1.3-rev0', '1.3-rev1', '1.3-rev2',
        '1.3-rev3',
    ];

    /** Révisions marquées « Deprecated » dans la documentation de VBR 13 (voir API_VERSIONS). */
    public const DEPRECATED_API_VERSIONS = ['1.1-rev0', '1.1-rev1', '1.1-rev2', '1.2-rev0', '1.2-rev1'];

    /**
     * Révision par défaut d'une nouvelle configuration : la plus ancienne révision « Supported » de
     * VBR 13, donc acceptée par tout serveur VBR 13. Une révision déjà enregistrée n'est pas changée
     * (un serveur VBR 12 garde la sienne). La version du serveur n'est pas lue pour choisir : le seul
     * point d'accès documenté qui la donne (GET /api/v1/serverInfo) est réservé au rôle « Veeam Backup
     * Administrator », alors que le connecteur se contente d'un compte « Veeam Backup Viewer ».
     */
    public const DEFAULT_API_VERSION = '1.3-rev0';

    public const TOKEN_PATH = '/api/oauth2/token';
    public const RESTORE_POINTS_PATH = '/api/v1/restorePoints';
    public const JOB_STATES_PATH = '/api/v1/jobs/states';
    /**
     * Issue #958 : sessions de tâche (une par machine et par exécution d'un travail), « Get All Task
     * Sessions », https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev2/tag/Sessions : GET
     * /api/v1/taskSessions, rôle Backup Viewer suffisant, filtres typeFilter (Backup…),
     * createdAfterFilter, orderColumn (CreationTime…), orderAsc ; chaque élément donne name (la
     * machine), creationTime, endTime, state, result { result: None, Success, Warning ou Failed,
     * message }, progress { duration « HH:MM:SS », transferredSize… }.
     */
    public const TASK_SESSIONS_PATH = '/api/v1/taskSessions';

    public const ERROR_CONFIG = 'not_configured';
    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_RATE_LIMITED = 'rate_limited';
    public const ERROR_UNREACHABLE = 'unreachable';
    public const ERROR_PRIVATE = 'private_address';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_STATUS = 'http_error';
    public const ERROR_TOO_LARGE = 'too_large';
    /** Issue #1718 : révision de l'API refusée par le serveur (absente des révisions qu'il annonce). */
    public const ERROR_API_VERSION = 'api_version';
    /**
     * Issue #1735 : réponse d'erreur du proxy réglé dans GLPI, pas de Veeam (le proxy n'a pas joint le
     * serveur, par exemple une adresse interne) : la révision de l'API n'est pas en cause.
     */
    public const ERROR_PROXY = 'proxy_error';

    /**
     * Issue #1718 : en-têtes de réponse où le serveur annonce les révisions qu'il accepte. Ils ne
     * figurent pas dans la liste des en-têtes de réponse de la documentation (Overview, Request and
     * Response Headers, https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev2/tag/SectionOverview) ;
     * ils ont été relevés sur la réponse d'un serveur VBR 13.1.2.57 (issue #1718) :
     * « api-supported-versions: 1.3-rev0, 1.3-rev1, 1.3-rev2 » et « api-deprecated-versions: 1.1-rev0,
     * 1.1-rev1, 1.1-rev2, 1.2-rev0, 1.2-rev1 ». Ils ne servent qu'à expliquer un refus et à proposer
     * une révision annoncée par le serveur lui-même ; leur absence ne change rien.
     */
    public const SUPPORTED_VERSIONS_HEADER = 'api-supported-versions';
    public const DEPRECATED_VERSIONS_HEADER = 'api-deprecated-versions';

    /** Longueur maximale de l'extrait de la réponse d'erreur gardé pour le diagnostic. */
    public const ANSWER_EXCERPT = 300;

    /** Pages lues au plus par liste (sur clic : la page web doit répondre). */
    public const MAX_PAGES = 50;
    public const PAGE_SIZE = 500;

    /** Points de restauration lus : ceux des derniers jours seulement. */
    public const LOOKBACK_DAYS = 31;

    public const TIMEOUT = 20;

    /** @var Transport */
    private Closure $transport;

    /** Révision envoyée (celle de la configuration, ou celle annoncée par le serveur après un refus). */
    private string $usedVersion;

    /** @var Diagnostic */
    private array $diagnostic;

    /** Issue #1735 : les appels passent-ils par le proxy réglé dans GLPI ? */
    private readonly bool $throughProxy;

    /** Issue #1735 : la dernière réponse vient-elle visiblement du proxy ? */
    private bool $proxyAnswer = false;

    /**
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param bool $bypassProxy Issue #1735 : appel direct, sans le proxy réglé dans GLPI
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $username,
        #[\SensitiveParameter] private readonly string $password,
        private readonly string $apiVersion = self::DEFAULT_API_VERSION,
        ?Closure $transport = null,
        bool $bypassProxy = false
    ) {
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers,
            ?string $body
        ) use ($bypassProxy): array {
            $error = null;
            $responseHeaders = [];
            $response = Http::send(
                $method,
                $url,
                $headers,
                $error,
                self::TIMEOUT,
                $body,
                true,
                $responseHeaders,
                $bypassProxy
            );

            return $response + ['error' => (string) $error, 'headers' => $responseHeaders];
        };
        $this->throughProxy = !$bypassProxy && Http::proxyConfigured();
        $this->usedVersion = $apiVersion;
        $this->diagnostic = [
            'status'     => 0,
            'configured' => $apiVersion,
            'sent'       => $apiVersion,
            'supported'  => [],
            'deprecated' => [],
            'answer'     => '',
            'proxy'      => $this->throughProxy,
        ];
    }

    /** Révision de l'API utilisée par le dernier appel (issue #1718). */
    public function usedApiVersion(): string
    {
        return $this->usedVersion;
    }

    /**
     * Issue #1718 : de quoi comprendre le dernier échec, sans secret : code HTTP, révision demandée
     * par la configuration et révision envoyée, révisions annoncées par le serveur, extrait de sa
     * réponse d'erreur (le mot de passe et le jeton en sont retirés s'ils y figuraient).
     *
     * @return Diagnostic
     */
    public function diagnostic(): array
    {
        return $this->diagnostic;
    }

    /**
     * Adresse du serveur : https (http seulement si l'administrateur autorise les adresses
     * internes), nom ou adresse IP, port 9419 si aucun n'est donné ; sans chemin ni identifiants.
     * Null si l'adresse est refusée.
     */
    public static function normalizeUrl(string $url, bool $allowHttp = false): ?string
    {
        $url = trim($url);
        if ($url !== '' && !str_contains($url, '://')) {
            $url = 'https://' . $url;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || !($scheme === 'https' || ($scheme === 'http' && $allowHttp))) {
            return null;
        }
        if (preg_match('/^[a-z0-9.\-]+$|^\[[0-9a-f:.]+\]$/', $host) !== 1) {
            return null;
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : self::DEFAULT_PORT;

        return $scheme . '://' . $host . ':' . $port;
    }

    public static function isValidApiVersion(string $version): bool
    {
        return in_array($version, self::API_VERSIONS, true);
    }

    /** Révision dépréciée par Veeam (encore acceptée, à remplacer). */
    public static function isDeprecatedApiVersion(string $version): bool
    {
        return in_array($version, self::DEPRECATED_API_VERSIONS, true);
    }

    /**
     * Lit les points de restauration récents et l'état des travaux.
     *
     * Issue #958 : puis les sessions de tâche des mêmes jours, pour le résultat de chaque machine (échecs
     * compris) et ses exécutions (durée, taille). Lecture facultative : si elle échoue (serveur ou
     * révision qui ne la propose pas, droits), les points de restauration suffisent comme avant et
     * « sessions » vaut false.
     *
     * @return array{hosts: list<HostRow>, jobs: list<JobRow>, runs: list<RunRow>, points: int, complete: bool,
     *     error: string, sessions: bool, failures: int}
     */
    public function fetch(string $now, int $maxPages = self::MAX_PAGES): array
    {
        $out = [
            'hosts' => [], 'jobs' => [], 'runs' => [], 'points' => 0, 'complete' => false, 'error' => '',
            'sessions' => false, 'failures' => 0,
        ];
        if ($this->baseUrl === '' || trim($this->username) === '' || $this->password === '') {
            return ['error' => self::ERROR_CONFIG] + $out;
        }
        $token = $this->token();
        if ($token['error'] !== '') {
            return ['error' => $token['error']] + $out;
        }
        $since = gmdate('Y-m-d\TH:i:s\Z', (int) strtotime($now) - self::LOOKBACK_DAYS * 86400);
        $points = $this->list(self::RESTORE_POINTS_PATH, [
            'orderColumn'        => 'CreationTime',
            'orderAsc'           => 'false',
            'createdAfterFilter' => $since,
        ], $token['token'], $maxPages);
        if ($points['error'] !== '') {
            return ['error' => $points['error']] + $out;
        }
        $jobs = $this->list(self::JOB_STATES_PATH, [], $token['token'], $maxPages);
        if ($jobs['error'] !== '') {
            return ['error' => $jobs['error']] + $out;
        }

        $sessions = $this->list(self::TASK_SESSIONS_PATH, [
            'typeFilter'         => 'Backup',
            'orderColumn'        => 'CreationTime',
            'orderAsc'           => 'false',
            'createdAfterFilter' => $since,
        ], $token['token'], $maxPages);
        $read = $sessions['error'] === '';
        $hosts = self::hostRows($points['items']);
        $runs = self::runRows($points['items']);
        if ($read) {
            $byHost = [];
            foreach ($hosts as $row) {
                $byHost[mb_strtolower($row['host'])] = $row;
            }
            foreach (self::sessionHostRows($sessions['items']) as $row) {
                $key = mb_strtolower($row['host']);
                $byHost[$key] = BackupCoverageRules::merge($byHost[$key] ?? null, $row);
            }
            $hosts = array_values($byHost);
            // Une machine qui a des sessions tire d'elles seules ses exécutions (réussies ou non, durée et
            // taille) : ses points de restauration en doubleraient les réussites. Les autres gardent
            // celles de leurs points.
            $sessionRuns = self::sessionRunRows($sessions['items']);
            $withSessions = array_flip(array_map(
                static fn (array $run): string => mb_strtolower($run['host']),
                $sessionRuns
            ));
            $runs = array_merge($sessionRuns, array_values(array_filter(
                $runs,
                static fn (array $run): bool => !isset($withSessions[mb_strtolower($run['host'])])
            )));
        }

        return [
            'hosts'    => $hosts,
            'jobs'     => self::jobRows($jobs['items']),
            'runs'     => $runs,
            'points'   => count($points['items']),
            'complete' => true,
            'error'    => '',
            'sessions' => $read,
            'failures' => count(array_filter(
                $hosts,
                static fn (array $row): bool => $row['last_result'] === BackupCoverageRules::RESULT_FAILED
            )),
        ];
    }

    /**
     * Issue #958 : résultat de la dernière session de tâche de chaque machine (une session terminée,
     * résultat Success, Warning ou Failed ; « None » = en cours, ignorée). Dernière réussite : fin de
     * la dernière session réussie ou en avertissement. Les dates sans fuseau (exemple de la
     * documentation) sont lues en UTC, comme les autres dates sans fuseau du connecteur.
     *
     * @param list<array<string, mixed>> $items
     * @return list<HostRow>
     */
    public static function sessionHostRows(array $items): array
    {
        $hosts = [];
        foreach (self::finishedSessions($items) as $session) {
            $key = mb_strtolower($session['host']);
            $success = $session['result'] !== BackupCoverageRules::RESULT_FAILED ? $session['date'] : null;
            $hosts[$key] = BackupCoverageRules::merge($hosts[$key] ?? null, [
                'host'         => $session['host'],
                'ip'           => '',
                'job'          => '',
                'last_success' => $success,
                'last_attempt' => $session['date'],
                'last_result'  => $session['result'],
                'computers_id' => 0,
                // Issue #1618 : sessions lues = sauvegardes principales (bandes hors périmètre).
                'kind'         => BackupCoverageRules::KIND_BACKUP,
            ]);
        }

        return array_values($hosts);
    }

    /**
     * Issue #958 : une exécution par session de tâche terminée (échecs compris), avec début, durée
     * (progress.duration, sinon fin moins début) et taille transférée (progress.transferredSize).
     *
     * @param list<array<string, mixed>> $items
     * @return list<RunRow>
     */
    public static function sessionRunRows(array $items): array
    {
        $runs = [];
        foreach (self::finishedSessions($items) as $session) {
            foreach (
                BackupRunRules::fromRow(
                    $session['host'],
                    '',
                    0,
                    '',
                    $session['date'],
                    null,
                    $session['result'],
                    $session['started'],
                    $session['duration'],
                    $session['size']
                ) as $run
            ) {
                $runs[] = $run;
            }
        }

        return $runs;
    }

    /**
     * Sessions de tâche terminées et lisibles : machine, date de fin (ou de création), début, résultat
     * normalisé, durée et taille.
     *
     * @param list<array<string, mixed>> $items
     * @return list<array{host: string, date: string, started: ?string, result: string, duration: ?int,
     *     size: ?int}>
     */
    private static function finishedSessions(array $items): array
    {
        $sessions = [];
        foreach ($items as $item) {
            $name = is_string($item['name'] ?? null) ? mb_substr(trim($item['name']), 0, 255) : '';
            $raw = is_array($item['result'] ?? null) ? ($item['result']['result'] ?? null) : null;
            $result = BackupCoverageRules::normalizeResult($raw);
            $started = is_string($item['creationTime'] ?? null) ? EdrCsvImport::parseDate($item['creationTime']) : null;
            $ended = is_string($item['endTime'] ?? null) ? EdrCsvImport::parseDate($item['endTime']) : null;
            $date = $ended ?? $started;
            if ($name === '' || $date === null || $result === BackupCoverageRules::RESULT_UNKNOWN) {
                continue;
            }
            $progress = is_array($item['progress'] ?? null) ? $item['progress'] : [];
            $size = $progress['transferredSize'] ?? null;
            $sessions[] = [
                'host'     => $name,
                'date'     => $date,
                'started'  => $ended !== null ? $started : null,
                'result'   => $result,
                'duration' => is_string($progress['duration'] ?? null)
                    ? BackupRunRules::parseDuration($progress['duration'])
                    : null,
                'size'     => is_int($size) || (is_float($size) && $size >= 0) ? max(0, (int) $size) : null,
            ];
        }

        return $sessions;
    }

    /**
     * Essai de la connexion (issue #1042, bouton « Tester la connexion » de la configuration) :
     * demande d'un jeton d'accès avec le compte de lecture. Code d'erreur, vide si elle a réussi.
     */
    public function test(): string
    {
        if ($this->baseUrl === '' || trim($this->username) === '' || $this->password === '') {
            return self::ERROR_CONFIG;
        }

        return $this->token()['error'];
    }

    /**
     * @param array<string, string> $query
     * @return array{items: list<array<string, mixed>>, error: string}
     */
    private function list(string $path, array $query, string $token, int $maxPages): array
    {
        $items = [];
        $skip = 0;
        for ($page = 0; $page < $maxPages; $page++) {
            $url = $this->baseUrl . $path . '?' . http_build_query(
                ['skip' => (string) $skip, 'limit' => (string) self::PAGE_SIZE] + $query,
                '',
                '&',
                PHP_QUERY_RFC3986
            );
            $result = $this->call('GET', $url, [
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'application/json',
            ], null, $token);
            $error = self::errorOf($result['status'], (string) ($result['error'] ?? ''));
            if ($error !== '') {
                return ['items' => [], 'error' => match (true) {
                    $this->versionRefused() => self::ERROR_API_VERSION,
                    $this->proxyAnswer      => self::ERROR_PROXY,
                    default                 => $error,
                }];
            }
            $json = json_decode($result['body'], true);
            if (!is_array($json) || !isset($json['data']) || !is_array($json['data'])) {
                return ['items' => [], 'error' => self::ERROR_INVALID];
            }
            $count = 0;
            foreach ($json['data'] as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                    $count++;
                }
            }
            $skip += $count;
            $total = is_array($json['pagination'] ?? null) && is_numeric($json['pagination']['total'] ?? null)
                ? (int) $json['pagination']['total']
                : null;
            if ($count < self::PAGE_SIZE || ($total !== null && $skip >= $total)) {
                return ['items' => $items, 'error' => ''];
            }
        }

        return ['items' => [], 'error' => self::ERROR_TOO_LARGE];
    }

    /**
     * Jeton d'accès (mot de passe du compte de lecture).
     *
     * @return array{token: string, error: string}
     */
    private function token(): array
    {
        $result = $this->requestToken();
        // Issue #1718 : révision refusée et absente de celles que le serveur annonce : un seul nouvel
        // essai, avec la plus récente des révisions annoncées que le connecteur connaît.
        $announced = $this->announcedVersion();
        if (($result['status'] < 200 || $result['status'] >= 300) && $announced !== null) {
            $this->usedVersion = $announced;
            $result = $this->requestToken();
        }
        if (($result['status'] < 200 || $result['status'] >= 300) && $this->versionRefused()) {
            return ['token' => '', 'error' => self::ERROR_API_VERSION];
        }
        if ($this->proxyAnswer) {
            return ['token' => '', 'error' => self::ERROR_PROXY];
        }
        // Compte ou mot de passe refusés : 400 ou 401 selon la version.
        if (in_array($result['status'], [400, 401], true)) {
            return ['token' => '', 'error' => self::ERROR_UNAUTHORIZED];
        }
        $error = self::errorOf($result['status'], (string) ($result['error'] ?? ''));
        if ($error !== '') {
            return ['token' => '', 'error' => $error];
        }
        $data = json_decode($result['body'], true);
        $token = is_array($data) ? ($data['access_token'] ?? null) : null;

        return is_string($token) && $token !== ''
            ? ['token' => $token, 'error' => '']
            : ['token' => '', 'error' => self::ERROR_INVALID];
    }

    /** @return HttpResult */
    private function requestToken(): array
    {
        return $this->call(
            'POST',
            $this->baseUrl . self::TOKEN_PATH,
            [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept'       => 'application/json',
            ],
            http_build_query([
                'grant_type' => 'password',
                'username'   => $this->username,
                'password'   => $this->password,
            ], '', '&', PHP_QUERY_RFC3986)
        );
    }

    /**
     * Un appel, avec l'en-tête x-api-version obligatoire sur chaque requête (« You must specify the
     * Veeam Backup & Replication REST API version and revision in each request », section Versioning
     * de la documentation). Le diagnostic garde le code, les révisions annoncées et, en cas d'échec,
     * un extrait de la réponse.
     *
     * @param array<string, string> $headers
     * @return HttpResult
     */
    private function call(string $method, string $url, array $headers, ?string $body, string $token = ''): array
    {
        $result = ($this->transport)($method, $url, $headers + ['x-api-version' => $this->usedVersion], $body);
        $responseHeaders = array_change_key_case($result['headers'] ?? [], CASE_LOWER);
        $failed = $result['status'] < 200 || $result['status'] >= 300;
        $this->diagnostic = [
            'status'     => $result['status'],
            'configured' => $this->apiVersion,
            'sent'       => $this->usedVersion,
            'supported'  => self::versionList((string) ($responseHeaders[self::SUPPORTED_VERSIONS_HEADER] ?? '')),
            'deprecated' => self::versionList((string) ($responseHeaders[self::DEPRECATED_VERSIONS_HEADER] ?? '')),
            'answer'     => $failed ? $this->excerpt($result['body'], $token) : '',
            'proxy'      => $this->throughProxy,
        ];
        $this->proxyAnswer = $failed && $this->throughProxy
            && self::isProxyAnswer($result['status'], $responseHeaders, $result['body']);

        return $result;
    }

    /**
     * Issue #1735 : la réponse vient-elle visiblement d'un proxy, pas de Veeam ? En-tête X-Squid-Error
     * (page d'erreur de Squid), ou code 502, 503 ou 504 (passerelle) avec un en-tête Via (RFC 9110,
     * section 7.6.3, ajouté par un intermédiaire) ou une page HTML : l'API REST de Veeam répond en
     * JSON (en-tête Accept: application/json de la documentation).
     *
     * @param array<string, string> $headers noms en minuscules
     */
    public static function isProxyAnswer(int $status, array $headers, string $body): bool
    {
        if (isset($headers['x-squid-error'])) {
            return true;
        }
        if (!in_array($status, [502, 503, 504], true)) {
            return false;
        }
        $html = str_contains(strtolower($headers['content-type'] ?? ''), 'text/html')
            || str_starts_with(ltrim($body), '<');

        return isset($headers['via']) || $html;
    }

    /**
     * Révisions d'un en-tête « 1.3-rev0, 1.3-rev1 » (valeurs au format <version>-<revision> seulement).
     *
     * @return list<string>
     */
    public static function versionList(string $header): array
    {
        $versions = [];
        foreach (explode(',', $header) as $value) {
            $value = trim($value);
            if (preg_match('/^\d+\.\d+-rev\d+$/', $value) === 1 && !in_array($value, $versions, true)) {
                $versions[] = $value;
            }
        }

        return $versions;
    }

    /**
     * La révision envoyée est-elle refusée ? Seulement si le serveur a annoncé ses révisions et que
     * celle envoyée n'y est pas (ni acceptée ni dépréciée, une révision dépréciée restant utilisable).
     */
    private function versionRefused(): bool
    {
        $known = array_merge($this->diagnostic['supported'], $this->diagnostic['deprecated']);

        return $this->diagnostic['supported'] !== [] && !in_array($this->usedVersion, $known, true);
    }

    /**
     * Après un refus de la révision : la plus récente des révisions annoncées « supported » par le
     * serveur que le connecteur connaît (API_VERSIONS), si elle diffère de celle déjà essayée.
     */
    private function announcedVersion(): ?string
    {
        if (!$this->versionRefused()) {
            return null;
        }
        foreach (array_reverse(self::API_VERSIONS) as $version) {
            if (in_array($version, $this->diagnostic['supported'], true)) {
                return $version !== $this->usedVersion ? $version : null;
            }
        }

        return null;
    }

    /** Extrait d'une réponse d'erreur sur une ligne, sans le mot de passe ni le jeton. */
    private function excerpt(string $body, string $token): string
    {
        $secrets = array_values(array_filter([$this->password, $token], static fn (string $s): bool => $s !== ''));
        $text = str_replace($secrets, '***', $body);
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $text));

        return mb_substr($text, 0, self::ANSWER_EXCERPT);
    }

    /**
     * Code d'erreur d'une réponse (vide si elle a réussi). Code 0 : appel refusé par Http::send()
     * (adresse interne non autorisée) ou serveur injoignable.
     */
    public static function errorOf(int $status, string $transportError = ''): string
    {
        $refused = str_starts_with($transportError, Http::ERROR_INTERNAL)
            || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT);
        if ($status === 0 && $refused) {
            return self::ERROR_PRIVATE;
        }

        return match (true) {
            $status >= 200 && $status < 300 => '',
            $status === 0                   => self::ERROR_UNREACHABLE,
            $status === 401                 => self::ERROR_UNAUTHORIZED,
            $status === 403                 => self::ERROR_FORBIDDEN,
            $status === 429                 => self::ERROR_RATE_LIMITED,
            default                         => self::ERROR_STATUS,
        };
    }

    /**
     * Dernière sauvegarde réussie de chaque machine, d'après ses points de restauration (un point
     * n'existe que pour une sauvegarde réussie ou en avertissement).
     *
     * @param list<array<string, mixed>> $items
     * @return list<HostRow>
     */
    public static function hostRows(array $items): array
    {
        $hosts = [];
        foreach ($items as $item) {
            $name = is_string($item['name'] ?? null) ? mb_substr(trim($item['name']), 0, 255) : '';
            $created = is_string($item['creationTime'] ?? null)
                ? EdrCsvImport::parseDate($item['creationTime'])
                : null;
            if ($name === '' || $created === null) {
                continue;
            }
            $key = mb_strtolower($name);
            $hosts[$key] = BackupCoverageRules::merge($hosts[$key] ?? null, [
                'host'         => $name,
                'ip'           => '',
                'job'          => '',
                'last_success' => $created,
                'last_attempt' => $created,
                'last_result'  => BackupCoverageRules::RESULT_SUCCESS,
                'computers_id' => 0,
                // Issue #1618 : points de restauration lus = sauvegardes principales (bandes hors périmètre).
                'kind'         => BackupCoverageRules::KIND_BACKUP,
            ]);
        }

        return array_values($hosts);
    }

    /**
     * Issue #1637 : une exécution réussie par point de restauration (nom de la machine et date de
     * création, seuls champs lus, comme hostRows()). Le point de restauration documenté (« Get All
     * Restore Points », https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev1/tag/Restore-Points)
     * ne donne ni durée ni taille : elles restent vides.
     *
     * @param list<array<string, mixed>> $items
     * @return list<RunRow>
     */
    public static function runRows(array $items): array
    {
        $runs = [];
        foreach ($items as $item) {
            $name = is_string($item['name'] ?? null) ? mb_substr(trim($item['name']), 0, 255) : '';
            $created = is_string($item['creationTime'] ?? null)
                ? EdrCsvImport::parseDate($item['creationTime'])
                : null;
            if ($name === '' || $created === null) {
                continue;
            }
            $runs[] = [
                'host'             => $name,
                'ip'               => '',
                'computers_id'     => 0,
                'job'              => '',
                'run_date'         => $created,
                'started_at'       => null,
                'duration_seconds' => null,
                'result'           => BackupCoverageRules::RESULT_SUCCESS,
                'size_bytes'       => null,
            ];
        }

        return $runs;
    }

    /**
     * État de chaque travail : nom, type, dernier lancement et son résultat, nombre d'objets.
     *
     * @param list<array<string, mixed>> $items
     * @return list<JobRow>
     */
    public static function jobRows(array $items): array
    {
        $jobs = [];
        foreach ($items as $item) {
            $name = is_string($item['name'] ?? null) ? mb_substr(trim($item['name']), 0, 255) : '';
            if ($name === '') {
                continue;
            }
            $lastRun = is_string($item['lastRun'] ?? null) ? EdrCsvImport::parseDate($item['lastRun']) : null;
            $result = is_string($item['lastResult'] ?? null) ? $item['lastResult'] : '';
            $jobs[] = [
                'name'        => $name,
                'type'        => is_string($item['type'] ?? null) ? mb_substr($item['type'], 0, 64) : '',
                'last_run'    => $lastRun,
                'last_result' => BackupCoverageRules::normalizeResult($result),
                'objects'     => is_numeric($item['objectsCount'] ?? null) ? max(0, (int) $item['objectsCount']) : 0,
            ];
        }

        return $jobs;
    }
}
