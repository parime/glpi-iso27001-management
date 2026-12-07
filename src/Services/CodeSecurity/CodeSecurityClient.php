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

namespace GlpiPlugin\Grcmanager\Services\CodeSecurity;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityRules as Rules;

/**
 * Issue #858 : client en LECTURE SEULE des alertes de sécurité du code de GitHub et de GitLab.
 *
 * - GitHub (github.com ou GitHub Enterprise Server) : requêtes GET seulement, vers les trois listes
 *   d'alertes ouvertes d'un dépôt (« dependabot/alerts », « secret-scanning/alerts » avec
 *   hide_secret=true, « code-scanning/alerts »). Tout autre chemin ou méthode est refusé avant l'envoi.
 *   « Tester la connexion » (#1043) lit seulement « /rate_limit », qui ne renvoie aucune donnée.
 * - GitLab : une seule requête, la lecture GraphQL constante GITLAB_QUERY (vulnérabilités détectées
 *   ou confirmées d'un projet, et analyseurs activés), envoyée en POST comme l'exige GraphQL ; aucune
 *   autre requête ni mutation ne peut partir. « Tester la connexion » (#1043) lit seulement
 *   « /api/v4/version » (GET), qui exige un jeton valide et ne renvoie que la version du serveur.
 * - Forgejo ou Gitea (#1106, même API REST v1, documentée par https://forgejo.org/docs/latest/user/api-usage/
 *   et par le Swagger servi par chaque instance sous /api/swagger) : requêtes GET seulement, vers le
 *   dépôt (« repoGet ») et ses tickets ouverts portant une étiquette de sécurité (« issueListIssues »).
 *   Ces forges n'exposent ni alerte de dépendance vulnérable, ni détection de secret, ni analyse du
 *   code : ces trois familles restent « non disponibles », rien n'est déduit des fichiers du dépôt.
 *   Jeton dans l'en-tête « Authorization: token … » (securityDefinitions AuthorizationHeaderToken du
 *   Swagger), jamais dans l'adresse. « Tester la connexion » lit seulement « /api/v1/version ».
 *   Portées suffisantes : read:repository et read:issue (https://forgejo.org/docs/latest/user/token-scope/).
 *   Gitea : même API v1 (https://docs.gitea.com/development/api-usage).
 * - La valeur d'un secret exposé n'est jamais demandée, lue ni gardée : seuls son type, sa date et sa
 *   validité le sont.
 * - Jeton jamais dans l'adresse, un message d'erreur ni un journal. Appels par Http::send() (#658 :
 *   proxy de GLPI, délai, redirections refusées, adresses internes seulement si l'administrateur les
 *   a autorisées). Transport injectable pour les tests.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 */
final class CodeSecurityClient
{
    public const GITHUB_API = 'https://api.github.com';

    /** Alertes lues au plus par famille et par dépôt (une page). */
    public const PER_PAGE = 100;

    public const TIMEOUT = 30;

    /** Seuls chemins appelés chez GitHub, tous en lecture. */
    private const GITHUB_PATH = '#^/repos/[A-Za-z0-9_.\-]{1,100}/[A-Za-z0-9_.\-]{1,100}/'
        . '(dependabot|secret-scanning|code-scanning)/alerts$#';

    /** Famille d'alertes => chemin GitHub. */
    private const GITHUB_ENDPOINTS = [
        Rules::CATEGORY_DEPENDENCY => 'dependabot',
        Rules::CATEGORY_SECRET     => 'secret-scanning',
        Rules::CATEGORY_CODE       => 'code-scanning',
    ];

    /** Seule requête envoyée à GitLab : une lecture (query), jamais une mutation. */
    public const GITLAB_QUERY = 'query($fullPath: ID!) { project(fullPath: $fullPath) { '
        . 'securityScanners { enabled } '
        . 'vulnerabilities(state: [DETECTED, CONFIRMED], first: 100) { pageInfo { hasNextPage } '
        . 'nodes { id title severity reportType state detectedAt webUrl } } } }';

    /**
     * Forgejo, Gitea : tickets demandés par page. 50 est la valeur par défaut de MAX_RESPONSE_ITEMS
     * (GET /api/v1/settings/api, « max_response_items ») ; deux pages au plus, soit PER_PAGE tickets.
     */
    public const FORGEJO_PAGE = 50;

    public const FORGEJO_MAX_PAGES = 2;

    /** Seuls chemins appelés chez Forgejo ou Gitea, tous en lecture. */
    private const FORGEJO_PATH = '#^/api/v1/repos/[A-Za-z0-9_.\-]{1,100}/[A-Za-z0-9_.\-]{1,100}(/issues)?$#';

    public const ERROR_CONFIG = 'not_configured';
    public const ERROR_REFUSED = 'request_refused';
    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_UNREACHABLE = 'unreachable';
    public const ERROR_INTERNAL = 'internal_address';
    public const ERROR_RATE_LIMIT = 'rate_limited';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_STATUS = 'http_error';

    /** @var Transport */
    private Closure $transport;

    /**
     * @param string $githubApi adresse de l'API GitHub (https://api.github.com ou https://serveur/api/v3)
     * @param string $gitlabUrl adresse du serveur GitLab, déjà normalisée
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param string $forgejoUrl adresse du serveur Forgejo ou Gitea, déjà normalisée (#1106)
     * @param list<string> $forgejoLabels étiquettes de sécurité des tickets lus
     */
    public function __construct(
        private readonly string $githubApi,
        #[\SensitiveParameter] private readonly string $githubToken,
        private readonly string $gitlabUrl,
        #[\SensitiveParameter] private readonly string $gitlabToken,
        ?Closure $transport = null,
        private readonly string $forgejoUrl = '',
        #[\SensitiveParameter] private readonly string $forgejoToken = '',
        private readonly array $forgejoLabels = Rules::DEFAULT_SECURITY_LABELS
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

    public function hasProvider(string $provider): bool
    {
        return match ($provider) {
            Rules::PROVIDER_GITHUB => $this->githubApi !== '' && $this->githubToken !== '',
            Rules::PROVIDER_GITLAB => $this->gitlabUrl !== '' && $this->gitlabToken !== '',
            Rules::PROVIDER_FORGEJO => $this->forgejoUrl !== '' && $this->forgejoToken !== '',
            default                => false,
        };
    }

    /**
     * Issue #1043 : essai des jetons enregistrés, sans rien lire des dépôts. Fournisseur configuré
     * => code d'erreur (vide si la connexion répond). Rien n'est enregistré.
     *
     * @return array<string, string>
     */
    public function test(): array
    {
        $out = [];
        $calls = [
            Rules::PROVIDER_GITHUB => [$this->githubApi . '/rate_limit', [
                'Accept'               => 'application/vnd.github+json',
                'Authorization'        => 'Bearer ' . $this->githubToken,
                'X-GitHub-Api-Version' => '2022-11-28',
            ]],
            Rules::PROVIDER_GITLAB => [$this->gitlabUrl . '/api/v4/version', [
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . $this->gitlabToken,
            ]],
            // https://forgejo.org/docs/latest/user/api-usage/ ; Swagger : « getVersion ».
            Rules::PROVIDER_FORGEJO => [$this->forgejoUrl . '/api/v1/version', $this->forgejoHeaders()],
        ];
        foreach ($calls as $provider => [$url, $headers]) {
            if (!$this->hasProvider($provider)) {
                continue;
            }
            $response = $this->send('GET', $url, $headers, null);
            $status = $response['status'];
            $out[$provider] = match (true) {
                $response['error'] !== ''           => $response['error'],
                $status === 401 || $status === 403  => self::ERROR_UNAUTHORIZED,
                $status === 429                     => self::ERROR_RATE_LIMIT,
                $status < 200 || $status >= 300     => self::ERROR_STATUS,
                default                             => '',
            };
        }

        return $out;
    }

    public static function isGithubReadPath(string $path): bool
    {
        return preg_match(self::GITHUB_PATH, $path) === 1 && !str_contains($path, '..');
    }

    /**
     * Alertes ouvertes d'un dépôt. complete = false en cas d'erreur : rien n'est alors remplacé par
     * l'appelant. scans : famille => SCAN_OK ou SCAN_UNAVAILABLE (non activée ou non accessible).
     *
     * @return array{complete: bool, error: string, scans: array<string, string>, truncated: bool,
     *     alerts: list<array<string, string>>}
     */
    public function fetch(string $provider, string $path): array
    {
        $out = ['complete' => false, 'error' => '', 'scans' => [], 'truncated' => false, 'alerts' => []];
        if (!$this->hasProvider($provider)) {
            return ['error' => self::ERROR_CONFIG] + $out;
        }

        return match ($provider) {
            Rules::PROVIDER_GITHUB  => $this->fetchGithub($path),
            Rules::PROVIDER_FORGEJO => $this->fetchForgejo($path),
            default                 => $this->fetchGitlab($path),
        };
    }

    public static function isForgejoReadPath(string $path): bool
    {
        return preg_match(self::FORGEJO_PATH, $path) === 1 && !str_contains($path, '..');
    }

    /**
     * En-têtes de Forgejo et de Gitea : jeton « Authorization: token … » (Swagger de l'instance,
     * securityDefinitions « AuthorizationHeaderToken »).
     *
     * @return array<string, string>
     */
    private function forgejoHeaders(): array
    {
        return ['Accept' => 'application/json', 'Authorization' => 'token ' . $this->forgejoToken];
    }

    /**
     * @return array{status: int, body: string, error: string}
     */
    private function send(string $method, string $url, array $headers, ?string $body): array
    {
        $result = ($this->transport)($method, $url, $headers, $body);
        $status = (int) $result['status'];
        if ($status === 0) {
            $transportError = (string) ($result['error'] ?? '');

            return ['status' => 0, 'body' => '', 'error' => str_starts_with($transportError, Http::ERROR_INTERNAL)
                || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT)
                ? self::ERROR_INTERNAL : self::ERROR_UNREACHABLE];
        }

        return ['status' => $status, 'body' => (string) $result['body'], 'error' => ''];
    }

    /**
     * @return array{complete: bool, error: string, scans: array<string, string>, truncated: bool,
     *     alerts: list<array<string, string>>}
     */
    private function fetchGithub(string $repository): array
    {
        $out = ['complete' => false, 'error' => '', 'scans' => [], 'truncated' => false, 'alerts' => []];
        foreach (self::GITHUB_ENDPOINTS as $category => $endpoint) {
            $path = '/repos/' . $repository . '/' . $endpoint . '/alerts';
            if (!self::isGithubReadPath($path)) {
                return ['error' => self::ERROR_REFUSED] + $out;
            }
            $query = ['state' => 'open', 'per_page' => self::PER_PAGE];
            if ($category === Rules::CATEGORY_SECRET) {
                // La valeur du secret n'est jamais demandée.
                $query['hide_secret'] = 'true';
            }
            $response = $this->send('GET', $this->githubApi . $path . '?' . http_build_query($query), [
                'Accept'               => 'application/vnd.github+json',
                'Authorization'        => 'Bearer ' . $this->githubToken,
                'X-GitHub-Api-Version' => '2022-11-28',
            ], null);
            if ($response['error'] !== '') {
                return ['error' => $response['error']] + $out;
            }
            $status = $response['status'];
            if ($status === 401) {
                return ['error' => self::ERROR_UNAUTHORIZED] + $out;
            }
            if (($status === 403 || $status === 429) && stripos($response['body'], 'rate limit') !== false) {
                return ['error' => self::ERROR_RATE_LIMIT] + $out;
            }
            if ($status === 403 || $status === 404) {
                // Analyse non activée, dépôt introuvable ou jeton sans accès à ces alertes.
                $out['scans'][$category] = Rules::SCAN_UNAVAILABLE;
                continue;
            }
            if ($status < 200 || $status >= 300) {
                return ['error' => self::ERROR_STATUS] + $out;
            }
            $rows = json_decode($response['body'], true);
            if (!is_array($rows) || !array_is_list($rows)) {
                return ['error' => self::ERROR_INVALID] + $out;
            }
            $out['scans'][$category] = Rules::SCAN_OK;
            $out['truncated'] = $out['truncated'] || count($rows) >= self::PER_PAGE;
            foreach ($rows as $row) {
                $alert = is_array($row) ? self::githubAlert($category, $row) : null;
                if ($alert !== null) {
                    $out['alerts'][] = $alert;
                }
            }
        }
        $out['complete'] = true;

        return $out;
    }

    /**
     * Une alerte GitHub au format commun ; null si elle n'est pas ouverte ou illisible. Pour un secret,
     * seuls le type, la date et la validité sont gardés (jamais la valeur).
     *
     * @param array<mixed> $row
     * @return array<string, string>|null
     */
    public static function githubAlert(string $category, array $row): ?array
    {
        $number = (string) ($row['number'] ?? '');
        if (preg_match('/^\d{1,20}$/', $number) !== 1 || (string) ($row['state'] ?? 'open') !== 'open') {
            return null;
        }
        $title = '';
        $detail = '';
        $severity = '';
        $validity = '';
        $reference = '';
        if ($category === Rules::CATEGORY_DEPENDENCY) {
            $advisory = is_array($row['security_advisory'] ?? null) ? $row['security_advisory'] : [];
            $vulnerability = is_array($row['security_vulnerability'] ?? null) ? $row['security_vulnerability'] : [];
            $package = is_array($row['dependency']['package'] ?? null) ? $row['dependency']['package'] : [];
            $title = (string) ($advisory['summary'] ?? '');
            $severity = (string) ($advisory['severity'] ?? $vulnerability['severity'] ?? '');
            $detail = trim((string) ($package['ecosystem'] ?? '') . ' ' . (string) ($package['name'] ?? ''));
            $reference = (string) ($advisory['cve_id'] ?? '') ?: (string) ($advisory['ghsa_id'] ?? '');
        } elseif ($category === Rules::CATEGORY_SECRET) {
            $title = (string) ($row['secret_type_display_name'] ?? '') ?: (string) ($row['secret_type'] ?? '');
            $severity = Rules::CRITICAL;
            $validity = Rules::normalizeValidity((string) ($row['validity'] ?? ''));
            $detail = !empty($row['push_protection_bypassed']) ? 'push_protection_bypassed' : '';
        } else {
            $rule = is_array($row['rule'] ?? null) ? $row['rule'] : [];
            $tool = is_array($row['tool'] ?? null) ? $row['tool'] : [];
            $location = is_array($row['most_recent_instance']['location'] ?? null)
                ? $row['most_recent_instance']['location'] : [];
            $title = (string) ($rule['description'] ?? '') ?: (string) ($rule['name'] ?? $rule['id'] ?? '');
            $severity = (string) ($rule['security_severity_level'] ?? '') ?: (string) ($rule['severity'] ?? '');
            $detail = trim(implode(' · ', array_filter([
                (string) ($tool['name'] ?? ''),
                (string) ($location['path'] ?? ''),
            ])));
        }

        return [
            'category'  => $category,
            'key'       => $number,
            'severity'  => Rules::normalizeSeverity($severity),
            'title'     => mb_substr(trim($title) !== '' ? trim($title) : '#' . $number, 0, 255),
            'detail'    => mb_substr($detail, 0, 255),
            'reference' => preg_match('/^[A-Za-z0-9\-]{1,64}$/', $reference) === 1 ? $reference : '',
            'validity'  => $validity,
            'url'       => Rules::webUrl((string) ($row['html_url'] ?? '')),
            'detected'  => Rules::parseDate((string) ($row['created_at'] ?? '')),
        ];
    }

    /**
     * @return array{complete: bool, error: string, scans: array<string, string>, truncated: bool,
     *     alerts: list<array<string, string>>}
     */
    private function fetchGitlab(string $project): array
    {
        $out = ['complete' => false, 'error' => '', 'scans' => [], 'truncated' => false, 'alerts' => []];
        if (
            preg_match('#^[A-Za-z0-9_.\-]{1,100}(/[A-Za-z0-9_.\-]{1,100}){1,9}$#', $project) !== 1
            || str_contains($project, '..')
        ) {
            return ['error' => self::ERROR_REFUSED] + $out;
        }
        $body = (string) json_encode(['query' => self::GITLAB_QUERY, 'variables' => ['fullPath' => $project]]);
        $response = $this->send('POST', $this->gitlabUrl . '/api/graphql', [
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . $this->gitlabToken,
        ], $body);
        if ($response['error'] !== '') {
            return ['error' => $response['error']] + $out;
        }
        $status = $response['status'];
        if ($status === 401 || $status === 403) {
            return ['error' => self::ERROR_UNAUTHORIZED] + $out;
        }
        if ($status === 429) {
            return ['error' => self::ERROR_RATE_LIMIT] + $out;
        }
        if ($status < 200 || $status >= 300) {
            return ['error' => self::ERROR_STATUS] + $out;
        }
        $json = json_decode($response['body'], true);
        if (!is_array($json) || !array_key_exists('data', $json)) {
            return ['error' => self::ERROR_INVALID] + $out;
        }
        $project = is_array($json['data']['project'] ?? null) ? $json['data']['project'] : null;
        $vulnerabilities = is_array($project['vulnerabilities'] ?? null) ? $project['vulnerabilities'] : null;
        if ($project === null || $vulnerabilities === null) {
            // Projet introuvable, jeton sans accès, ou édition de GitLab sans tableau de vulnérabilités.
            // Tickets de sécurité (#1106) : propres à Forgejo et Gitea, non lus ici.
            $out['scans'] = array_fill_keys(
                [Rules::CATEGORY_DEPENDENCY, Rules::CATEGORY_SECRET, Rules::CATEGORY_CODE],
                Rules::SCAN_UNAVAILABLE
            );
            $out['complete'] = true;

            return $out;
        }
        $enabled = is_array($project['securityScanners']['enabled'] ?? null)
            ? array_map('strval', $project['securityScanners']['enabled']) : [];
        $dependencyScanners = ['DEPENDENCY_SCANNING', 'CONTAINER_SCANNING'];
        $out['scans'] = [
            Rules::CATEGORY_DEPENDENCY => array_intersect($enabled, $dependencyScanners) !== []
                ? Rules::SCAN_OK : Rules::SCAN_UNAVAILABLE,
            Rules::CATEGORY_SECRET     => in_array('SECRET_DETECTION', $enabled, true)
                ? Rules::SCAN_OK : Rules::SCAN_UNAVAILABLE,
            Rules::CATEGORY_CODE       => array_intersect($enabled, ['SAST', 'DAST']) !== []
                ? Rules::SCAN_OK : Rules::SCAN_UNAVAILABLE,
        ];
        $out['truncated'] = !empty($vulnerabilities['pageInfo']['hasNextPage']);
        foreach (is_array($vulnerabilities['nodes'] ?? null) ? $vulnerabilities['nodes'] : [] as $node) {
            $alert = is_array($node) ? self::gitlabAlert($node) : null;
            if ($alert !== null) {
                $out['alerts'][] = $alert;
                // Une alerte lue prouve que son analyse tourne, même si elle n'est plus déclarée.
                $out['scans'][$alert['category']] = Rules::SCAN_OK;
            }
        }
        $out['complete'] = true;

        return $out;
    }

    /**
     * Une vulnérabilité GitLab au format commun ; null si elle est illisible ou d'un autre état.
     *
     * @param array<mixed> $node
     * @return array<string, string>|null
     */
    public static function gitlabAlert(array $node): ?array
    {
        $id = (string) ($node['id'] ?? '');
        if (preg_match('#(\d{1,20})$#', $id, $m) !== 1) {
            return null;
        }
        if (!in_array(strtoupper((string) ($node['state'] ?? 'DETECTED')), ['DETECTED', 'CONFIRMED'], true)) {
            return null;
        }
        $category = match (strtoupper((string) ($node['reportType'] ?? ''))) {
            'SECRET_DETECTION' => Rules::CATEGORY_SECRET,
            'DEPENDENCY_SCANNING', 'CONTAINER_SCANNING', 'CLUSTER_IMAGE_SCANNING' => Rules::CATEGORY_DEPENDENCY,
            default            => Rules::CATEGORY_CODE,
        };
        $title = trim((string) ($node['title'] ?? ''));

        return [
            'category'  => $category,
            'key'       => $m[1],
            'severity'  => $category === Rules::CATEGORY_SECRET
                ? Rules::CRITICAL : Rules::normalizeSeverity((string) ($node['severity'] ?? '')),
            'title'     => mb_substr($title !== '' ? $title : '#' . $m[1], 0, 255),
            'detail'    => mb_substr(strtolower((string) ($node['reportType'] ?? '')), 0, 255),
            'reference' => '',
            'validity'  => '',
            'url'       => Rules::webUrl((string) ($node['webUrl'] ?? '')),
            'detected'  => Rules::parseDate((string) ($node['detectedAt'] ?? '')),
        ];
    }

    /**
     * Issue #1106 : un dépôt Forgejo ou Gitea. Appels (Swagger de l'instance, /api/swagger) :
     * - GET /api/v1/repos/{owner}/{repo} (« repoGet ») : le dépôt existe, est lisible avec le jeton,
     *   et ses tickets sont activés (champ has_issues) ;
     * - GET /api/v1/repos/{owner}/{repo}/issues (« issueListIssues ») avec state=open, type=issues,
     *   labels (« Fetch only issues that have any of this labels ») et limit/page.
     * Une étiquette inconnue du dépôt est ignorée par le serveur (« Non existent labels are
     * discarded ») : tous les tickets reviennent alors. Les étiquettes de chaque ticket sont donc
     * vérifiées ici aussi.
     *
     * @return array{complete: bool, error: string, scans: array<string, string>, truncated: bool,
     *     alerts: list<array<string, string>>}
     */
    private function fetchForgejo(string $repository): array
    {
        $out = ['complete' => false, 'error' => '', 'scans' => [], 'truncated' => false, 'alerts' => []];
        $repoPath = '/api/v1/repos/' . $repository;
        if (!self::isForgejoReadPath($repoPath) || substr_count($repository, '/') !== 1) {
            return ['error' => self::ERROR_REFUSED] + $out;
        }
        // Aucune de ces analyses n'existe dans l'API de Forgejo ni de Gitea.
        $out['scans'] = [
            Rules::CATEGORY_DEPENDENCY => Rules::SCAN_UNAVAILABLE,
            Rules::CATEGORY_SECRET     => Rules::SCAN_UNAVAILABLE,
            Rules::CATEGORY_CODE       => Rules::SCAN_UNAVAILABLE,
            Rules::CATEGORY_ISSUE      => Rules::SCAN_UNAVAILABLE,
        ];
        $response = $this->send('GET', $this->forgejoUrl . $repoPath, $this->forgejoHeaders(), null);
        $error = self::forgejoError($response);
        if ($error !== '') {
            return ['error' => $error] + $out;
        }
        if ($response['status'] === 404) {
            // Dépôt introuvable ou invisible avec ce jeton : rien à lire.
            $out['complete'] = true;

            return $out;
        }
        $repo = json_decode($response['body'], true);
        if (!is_array($repo) || array_is_list($repo)) {
            return ['error' => self::ERROR_INVALID] + $out;
        }
        if (array_key_exists('has_issues', $repo) && empty($repo['has_issues'])) {
            // Tickets désactivés sur le dépôt.
            $out['complete'] = true;

            return $out;
        }
        $wanted = array_map('mb_strtolower', $this->forgejoLabels);
        $alerts = [];
        $pages = 0;
        for ($page = 1; $page <= self::FORGEJO_MAX_PAGES; $page++) {
            $query = http_build_query([
                'state'  => 'open',
                'type'   => 'issues',
                'labels' => implode(',', $this->forgejoLabels),
                'limit'  => self::FORGEJO_PAGE,
                'page'   => $page,
            ]);
            $response = $this->send(
                'GET',
                $this->forgejoUrl . $repoPath . '/issues?' . $query,
                $this->forgejoHeaders(),
                null
            );
            $error = self::forgejoError($response);
            if ($error !== '') {
                return ['error' => $error] + $out;
            }
            if ($response['status'] === 404) {
                // Tickets désactivés ou non lisibles avec ce jeton (portée « read:issue » absente).
                $out['complete'] = true;

                return $out;
            }
            $rows = json_decode($response['body'], true);
            if (!is_array($rows) || !array_is_list($rows)) {
                return ['error' => self::ERROR_INVALID] + $out;
            }
            $pages = $page;
            foreach ($rows as $row) {
                $alert = is_array($row) ? self::forgejoAlert($row, $wanted) : null;
                if ($alert !== null) {
                    $alerts[$alert['key']] = $alert;
                }
            }
            if ($rows === []) {
                break;
            }
        }
        $out['scans'][Rules::CATEGORY_ISSUE] = Rules::SCAN_OK;
        $out['alerts'] = array_values(array_slice($alerts, 0, self::PER_PAGE, true));
        // Dernière page lue pleine : il peut en rester d'autres.
        $out['truncated'] = count($alerts) >= self::PER_PAGE
            || ($pages === self::FORGEJO_MAX_PAGES && count($alerts) >= self::FORGEJO_PAGE);
        $out['complete'] = true;

        return $out;
    }

    /**
     * Code d'erreur d'une réponse de Forgejo ou de Gitea ('' : réponse exploitable, 404 compris).
     *
     * @param array{status: int, body: string, error: string} $response
     */
    private static function forgejoError(array $response): string
    {
        $status = $response['status'];

        return match (true) {
            $response['error'] !== ''          => $response['error'],
            $status === 401 || $status === 403 => self::ERROR_UNAUTHORIZED,
            $status === 429                    => self::ERROR_RATE_LIMIT,
            $status === 404                    => '',
            $status < 200 || $status >= 300    => self::ERROR_STATUS,
            default                            => '',
        };
    }

    /**
     * Un ticket Forgejo ou Gitea au format commun ; null s'il n'est pas ouvert, est une demande de
     * fusion, ou ne porte aucune des étiquettes de sécurité. Champs du modèle « Issue » du Swagger :
     * number, title, state, labels[].name, html_url, created_at, pull_request. La gravité vient des
     * étiquettes (Rules::labelSeverity()), la référence d'un identifiant CVE écrit dans le titre.
     *
     * @param array<mixed> $row
     * @param list<string> $wanted étiquettes de sécurité, en minuscules
     * @return array<string, string>|null
     */
    public static function forgejoAlert(array $row, array $wanted): ?array
    {
        $number = (string) ($row['number'] ?? '');
        if (
            preg_match('/^\d{1,20}$/', $number) !== 1 || (string) ($row['state'] ?? '') !== 'open'
            || !empty($row['pull_request'])
        ) {
            return null;
        }
        $labels = [];
        foreach (is_array($row['labels'] ?? null) ? $row['labels'] : [] as $label) {
            $name = is_array($label) ? trim((string) ($label['name'] ?? '')) : '';
            if ($name !== '') {
                $labels[] = $name;
            }
        }
        $matching = array_values(array_filter(
            $labels,
            static fn (string $name): bool => in_array(mb_strtolower($name), $wanted, true)
        ));
        if ($matching === []) {
            return null;
        }
        $title = trim((string) ($row['title'] ?? ''));
        $reference = preg_match('/\bCVE-\d{4}-\d{4,7}\b/i', $title, $m) === 1 ? strtoupper($m[0]) : '';
        $severity = Rules::labelSeverity($labels);

        return [
            'category'  => Rules::CATEGORY_ISSUE,
            'key'       => $number,
            'severity'  => $severity !== '' ? $severity : Rules::MEDIUM,
            'title'     => mb_substr($title !== '' ? $title : '#' . $number, 0, 255),
            'detail'    => mb_substr(implode(' · ', $labels), 0, 255),
            'reference' => $reference,
            'validity'  => '',
            'url'       => Rules::webUrl((string) ($row['html_url'] ?? '')),
            'detected'  => Rules::parseDate((string) ($row['created_at'] ?? '')),
        ];
    }
}
