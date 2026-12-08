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

namespace GlpiPlugin\Grcmanager\Services\Access;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #852 : lecture SEULE du rapport « détails de l'inscription des utilisateurs » de Microsoft
 * Entra ID par Microsoft Graph (reports/authenticationMethods/userRegistrationDetails).
 *
 * - Jeton d'application obtenu par le flux « client credentials » (identifiant et secret d'une
 *   application inscrite dans le locataire, permission d'application AuditLog.Read.All). Seule
 *   requête POST : celle du jeton, vers login.microsoftonline.com ; toutes les autres sont des GET
 *   sur graph.microsoft.com (ce rapport, et pour #846 les sites, OneDrive et équipes Teams avec
 *   leurs droits). Rien n'est jamais écrit dans Entra ID ni dans Microsoft 365.
 * - Le secret et le jeton ne sortent que dans le corps de la demande de jeton et dans l'en-tête
 *   Authorization : jamais dans une adresse, un message d'erreur ni un journal.
 * - Pages suivies par @odata.nextLink, seulement si le lien reste sur graph.microsoft.com ; au plus
 *   MAX_PAGES pages par lecture.
 * - Appels par Http::send() (#658 : proxy de GLPI, délai, redirections refusées). Transport
 *   injectable pour les tests (aucun appel réseau).
 *
 * Documentation officielle suivie (#1086, Microsoft Graph v1.0) :
 * - rapport des inscriptions, permission d'application AuditLog.Read.All :
 *   https://learn.microsoft.com/en-us/graph/api/authenticationmethodsroot-list-userregistrationdetails?view=graph-rest-1.0
 * - licence Microsoft Entra ID P1 ou P2 exigée pour ce rapport :
 *   https://learn.microsoft.com/en-us/graph/api/resources/authenticationmethods-usage-insights-overview?view=graph-rest-1.0
 * - sans licence, erreur « Authentication_RequestFromNonPremiumTenantOrB2CTenant » (le statut HTTP
 *   n'y est pas donné : on lit le code d'erreur du corps, quel que soit le statut d'échec) :
 *   https://learn.microsoft.com/en-us/troubleshoot/entra/entra-id/users-groups-entra-apis/b2c-or-tenant-premium-license-sign-in-activities
 * - format des erreurs (objet « error » avec « code ») : https://learn.microsoft.com/en-us/graph/errors
 * - pagination par @odata.nextLink : https://learn.microsoft.com/en-us/graph/paging
 * - limitation : statut 429, attendre « Retry-After » (secondes), sinon attente exponentielle :
 *   https://learn.microsoft.com/en-us/graph/throttling
 * - jeton d'application (client credentials, portée « /.default ») :
 *   https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 */
final class EntraGraphClient implements MfaDirectoryReader
{
    public const LOGIN_BASE = 'https://login.microsoftonline.com/';
    public const GRAPH_BASE = 'https://graph.microsoft.com/';
    public const REPORT_URL = self::GRAPH_BASE . 'v1.0/reports/authenticationMethods/userRegistrationDetails';
    public const SCOPE = 'https://graph.microsoft.com/.default';

    /**
     * #1086 : code d'erreur de Graph quand le locataire n'a pas de licence Microsoft Entra ID P1/P2
     * (https://learn.microsoft.com/en-us/troubleshoot/entra/entra-id/users-groups-entra-apis/b2c-or-tenant-premium-license-sign-in-activities).
     */
    public const NON_PREMIUM_CODE = 'Authentication_RequestFromNonPremiumTenantOrB2CTenant';

    public const V1 = self::GRAPH_BASE . 'v1.0/';

    /**
     * Groupes qui portent une équipe Teams, filtre documenté (encodé pour l'adresse) :
     * GET /groups?$filter=resourceProvisioningOptions/Any(x:x eq 'Team')
     * (https://learn.microsoft.com/en-us/graph/teams-list-all-teams).
     */
    public const TEAM_FILTER = 'resourceProvisioningOptions%2FAny(x%3Ax%20eq%20%27Team%27)';

    /**
     * #1086 : prérequis du connecteur, chacun avec la requête qui en dépend, la permission
     * d'application la moins privilégiée qui l'autorise d'après la page de la requête, et le besoin
     * d'une licence Entra ID P1/P2. « feature » : mfa (couverture MFA) ou shares (droits Microsoft 365).
     * - rapport : https://learn.microsoft.com/en-us/graph/api/authenticationmethodsroot-list-userregistrationdetails?view=graph-rest-1.0
     * - organisation (domaines vérifiés) :
     *   https://learn.microsoft.com/en-us/graph/api/organization-get?view=graph-rest-1.0
     * - sites : https://learn.microsoft.com/en-us/graph/api/site-getallsites?view=graph-rest-1.0
     * - comptes : https://learn.microsoft.com/en-us/graph/api/user-list?view=graph-rest-1.0
     * - équipes : https://learn.microsoft.com/en-us/graph/teams-list-all-teams et
     *   https://learn.microsoft.com/en-us/graph/api/group-list-members?view=graph-rest-1.0
     *
     * @var array<string, array{url: string, permission: string, license: bool, feature: string}>
     */
    public const PREREQUISITES = [
        'mfa_report'   => [
            'url' => self::REPORT_URL, 'permission' => 'AuditLog.Read.All', 'license' => true, 'feature' => 'mfa',
        ],
        'organization' => [
            'url'        => self::V1 . 'organization?$select=verifiedDomains',
            'permission' => 'Organization.Read.All', 'license' => false, 'feature' => 'shares',
        ],
        'sites'        => [
            'url' => self::V1 . 'sites/getAllSites', 'permission' => 'Sites.Read.All', 'license' => false,
            'feature' => 'shares',
        ],
        'users'        => [
            'url' => self::V1 . 'users?$select=id&$top=1', 'permission' => 'User.Read.All', 'license' => false,
            'feature' => 'shares',
        ],
        'groups'       => [
            'url'        => self::V1 . 'groups?$filter=' . self::TEAM_FILTER . '&$select=id&$top=1',
            'permission' => 'GroupMember.Read.All', 'license' => false, 'feature' => 'shares',
        ],
    ];

    /** Permission sans requête d'essai (il faut connaître une bibliothèque) : Files.Read.All. */
    public const UNCHECKED_PERMISSIONS = ['Files.Read.All'];

    // Codes d'erreur : ceux de MfaDirectoryReader (ERROR_CONFIG, ERROR_RATE_LIMITED, ERROR_TOO_LARGE…).

    /** Pages lues au plus par lecture (sur clic : la page web doit répondre). */
    public const MAX_PAGES = 100;

    /** #917 : pages lues au plus par la tâche automatique, qui n'a pas de page à servir. */
    public const MAX_PAGES_SCHEDULED = 2000;

    /** #917 : attente totale accordée à la tâche automatique sur des réponses 429 (secondes). */
    public const SCHEDULED_WAIT = 600;

    public const TIMEOUT = 20;

    private const GUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** @var Transport */
    private Closure $transport;

    /** Jeton gardé pendant une lecture (jamais écrit ailleurs). */
    private ?string $token = null;

    private int $requests = 0;

    /** #917 : attente permise sur une réponse 429 (aucune sur clic). */
    private RetryBudget $budget;

    /** @var Closure(int): void|null */
    private ?Closure $sleep;

    /**
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param Closure(int): void|null $sleep attente sur une réponse 429 (tests : aucune vraie attente)
     */
    public function __construct(
        private readonly string $tenant,
        private readonly string $clientId,
        #[\SensitiveParameter] private readonly string $secret,
        ?Closure $transport = null,
        ?Closure $sleep = null
    ) {
        $this->budget = RetryBudget::none();
        $this->sleep = $sleep;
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
     * Locataire valide : identifiant GUID ou nom de domaine (« exemple.onmicrosoft.com »).
     */
    public static function isValidTenant(string $tenant): bool
    {
        return preg_match(self::GUID, $tenant) === 1
            || preg_match('/^(?=.{3,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $tenant) === 1;
    }

    /** Identifiant d'application (client) : GUID. */
    public static function isValidClientId(string $clientId): bool
    {
        return preg_match(self::GUID, $clientId) === 1;
    }

    /**
     * Issue #1043 : essai de la connexion enregistrée, par la seule demande d'un jeton d'application.
     * Rien n'est lu dans Entra ID ni enregistré. Renvoie le code d'erreur, vide si le jeton est obtenu.
     */
    public function test(): string
    {
        if (!self::isValidTenant($this->tenant) || !self::isValidClientId($this->clientId) || $this->secret === '') {
            return self::ERROR_CONFIG;
        }

        return $this->token()['error'];
    }

    public function provider(): string
    {
        return 'entra';
    }

    /**
     * #917 : comptes du rapport des inscriptions, pour un clic ou pour la tâche automatique (plus de
     * pages, attente sur les réponses 429 dans la limite de SCHEDULED_WAIT).
     */
    public function readAccounts(bool $scheduled = false): array
    {
        if ($scheduled) {
            $this->budget = new RetryBudget(self::SCHEDULED_WAIT, $this->sleep);
        }
        $fetch = $this->fetchRegistrationDetails($scheduled ? self::MAX_PAGES_SCHEDULED : self::MAX_PAGES);
        $error = $fetch['error'];
        if ($error === '' && !$fetch['complete']) {
            $error = self::ERROR_TOO_LARGE;
        }

        return [
            'rows'     => $error === '' ? self::rows($fetch['items']) : [],
            'complete' => $error === '',
            'error'    => $error,
            'notes'    => [],
        ];
    }

    /**
     * Lit tout le rapport (complete = false si la limite de pages est atteinte ou en cas d'erreur).
     *
     * @return array{items: list<array<string, mixed>>, pages: int, complete: bool, error: string}
     */
    public function fetchRegistrationDetails(int $maxPages = self::MAX_PAGES): array
    {
        return $this->fetchCollection(self::REPORT_URL, $maxPages);
    }

    /**
     * Lit une collection Graph (GET seulement, page par page). $url doit commencer par GRAPH_BASE.
     * #846 : réutilisé pour SharePoint, OneDrive et Teams ; le jeton est gardé pour la lecture.
     *
     * @param array<string, string> $headers en-têtes ajoutés (ConsistencyLevel par exemple)
     * @return array{items: list<array<string, mixed>>, pages: int, complete: bool, error: string}
     */
    public function fetchCollection(string $url, int $maxPages = self::MAX_PAGES, array $headers = []): array
    {
        $out = ['items' => [], 'pages' => 0, 'complete' => false, 'error' => ''];
        $ready = $this->ready($url);
        if ($ready !== '') {
            return ['error' => $ready] + $out;
        }
        $next = $url;
        while ($next !== null) {
            if ($out['pages'] >= $maxPages) {
                return $out;
            }
            $result = $this->get($next, $headers);
            if ($result['error'] !== '') {
                return ['error' => $result['error']] + $out;
            }
            $page = json_decode($result['body'], true);
            if (!is_array($page) || !isset($page['value']) || !is_array($page['value'])) {
                return ['error' => self::ERROR_INVALID] + $out;
            }
            $out['pages']++;
            foreach ($page['value'] as $item) {
                if (is_array($item)) {
                    $out['items'][] = $item;
                }
            }
            $link = $page['@odata.nextLink'] ?? null;
            // Page suivante : seulement sur Graph, jamais vers un autre hôte.
            $next = is_string($link) && str_starts_with($link, self::GRAPH_BASE) ? $link : null;
        }
        $out['complete'] = true;

        return $out;
    }

    /**
     * #1086 : lit un seul objet Graph (par exemple GET /users/{id}?$select=…). $url doit commencer
     * par GRAPH_BASE. 404 : ERROR_NOT_FOUND (« If a user with the ID doesn't exist, this method
     * returns a 404 Not Found error code », https://learn.microsoft.com/en-us/graph/api/user-get?view=graph-rest-1.0).
     *
     * @return array{item: array<string, mixed>, error: string}
     */
    public function fetchEntity(string $url): array
    {
        $ready = $this->ready($url);
        if ($ready !== '') {
            return ['item' => [], 'error' => $ready];
        }
        $result = $this->get($url, []);
        if ($result['error'] !== '') {
            return ['item' => [], 'error' => $result['error']];
        }
        $item = json_decode($result['body'], true);

        return is_array($item) ? ['item' => $item, 'error' => ''] : ['item' => [], 'error' => self::ERROR_INVALID];
    }

    /**
     * #1086 : vérifie chaque prérequis par une seule page de la requête qui en dépend (permission
     * d'application, licence). Rien n'est enregistré ni écrit dans Microsoft 365. Renvoie, pour
     * chaque clé de PREREQUISITES, le code d'erreur (vide si la requête a répondu). Files.Read.All
     * n'a pas de requête d'essai sans connaître une bibliothèque : il n'est pas vérifié ici.
     *
     * @return array<string, string>
     */
    public function checkPrerequisites(): array
    {
        $out = [];
        foreach (self::PREREQUISITES as $key => $prerequisite) {
            $out[$key] = $this->fetchCollection($prerequisite['url'], 1)['error'];
            if (in_array($out[$key], [self::ERROR_CONFIG, self::ERROR_UNAUTHORIZED, self::ERROR_UNREACHABLE], true)) {
                // Jeton refusé ou Graph injoignable : inutile d'essayer les suivants.
                return array_fill_keys(array_keys(self::PREREQUISITES), $out[$key]);
            }
        }

        return $out;
    }

    /**
     * Configuration, adresse et jeton prêts : code d'erreur, vide sinon.
     */
    private function ready(string $url): string
    {
        if (!self::isValidTenant($this->tenant) || !self::isValidClientId($this->clientId) || $this->secret === '') {
            return self::ERROR_CONFIG;
        }
        if (!str_starts_with($url, self::GRAPH_BASE)) {
            return self::ERROR_INVALID;
        }
        if ($this->token === null) {
            $token = $this->token();
            if ($token['error'] !== '') {
                return $token['error'];
            }
            $this->token = $token['token'];
        }

        return '';
    }

    /**
     * Une requête GET, redemandée après une réponse 429 si le budget d'attente le permet.
     *
     * @param array<string, string> $headers
     * @return array{body: string, error: string}
     */
    private function get(string $url, array $headers): array
    {
        $attempt = 0;
        do {
            $attempt++;
            $this->requests++;
            $result = ($this->transport)('GET', $url, [
                'Authorization' => 'Bearer ' . $this->token,
                'Accept'        => 'application/json',
            ] + $headers, null);
            // 429 : attendre Retry-After (secondes), sinon une attente exponentielle, puis
            // redemander la même page (https://learn.microsoft.com/en-us/graph/throttling).
            $retry = $result['status'] === 429 && $this->budget->wait(
                $result['retry_after'] > 0 ? $result['retry_after'] : RetryBudget::backoff($attempt),
                $attempt
            );
        } while ($retry);
        $error = self::errorOf($result['status']);
        if ($error !== '' && self::graphErrorCode($result['body']) === self::NON_PREMIUM_CODE) {
            $error = self::ERROR_LICENSE;
        }

        return ['body' => $result['body'], 'error' => $error];
    }

    /**
     * Code de l'objet « error » d'une réponse d'échec de Graph
     * (https://learn.microsoft.com/en-us/graph/errors), vide s'il est absent.
     */
    public static function graphErrorCode(string $body): string
    {
        $data = json_decode($body, true);
        $error = is_array($data) && is_array($data['error'] ?? null) ? $data['error'] : [];

        return is_string($error['code'] ?? null) ? $error['code'] : '';
    }

    /** Requêtes GET envoyées depuis la création du client (budget d'une lecture sur clic). */
    public function requests(): int
    {
        return $this->requests;
    }

    /**
     * Jeton d'application (client credentials).
     *
     * @return array{token: string, error: string}
     */
    private function token(): array
    {
        $result = ($this->transport)(
            'POST',
            self::LOGIN_BASE . rawurlencode($this->tenant) . '/oauth2/v2.0/token',
            ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'],
            http_build_query([
                'grant_type'    => 'client_credentials',
                'client_id'     => $this->clientId,
                'client_secret' => $this->secret,
                'scope'         => self::SCOPE,
            ], '', '&', PHP_QUERY_RFC3986)
        );
        // Locataire, identifiant ou secret refusés : 400 ou 401 selon l'erreur OAuth.
        if (in_array($result['status'], [400, 401], true)) {
            return ['token' => '', 'error' => self::ERROR_UNAUTHORIZED];
        }
        $error = self::errorOf($result['status']);
        if ($error !== '') {
            return ['token' => '', 'error' => $error];
        }
        $data = json_decode($result['body'], true);
        $token = is_array($data) ? ($data['access_token'] ?? null) : null;

        return is_string($token) && $token !== ''
            ? ['token' => $token, 'error' => '']
            : ['token' => '', 'error' => self::ERROR_INVALID];
    }

    public static function errorOf(int $status): string
    {
        return match (true) {
            $status >= 200 && $status < 300 => '',
            $status === 0                   => self::ERROR_UNREACHABLE,
            $status === 401                 => self::ERROR_UNAUTHORIZED,
            $status === 403                 => self::ERROR_FORBIDDEN,
            $status === 404                 => self::ERROR_NOT_FOUND,
            $status === 429                 => self::ERROR_RATE_LIMITED,
            default                         => self::ERROR_STATUS,
        };
    }

    /**
     * Comptes du rapport au format des lignes d'import CSV (MfaCoverageRules::parseCsv()).
     *
     * @param list<array<string, mixed>> $items
     * @return list<array{account: string, email: string, methods: list<string>, mfa: ?bool,
     *     admin: ?bool, remote: ?bool, excluded: bool, reason: string}>
     */
    public static function rows(array $items): array
    {
        $rows = [];
        foreach ($items as $item) {
            $upn = is_string($item['userPrincipalName'] ?? null) ? $item['userPrincipalName'] : '';
            $upn = mb_substr(trim($upn), 0, 255);
            if ($upn === '') {
                continue;
            }
            $methods = [];
            foreach (is_array($item['methodsRegistered'] ?? null) ? $item['methodsRegistered'] : [] as $method) {
                if (is_string($method)) {
                    $methods[] = $method;
                }
            }
            $rows[] = [
                'account'  => $upn,
                'email'    => str_contains($upn, '@') ? $upn : '',
                'methods'  => MfaCoverageRules::splitMethods(implode(',', $methods)),
                'mfa'      => is_bool($item['isMfaRegistered'] ?? null) ? $item['isMfaRegistered'] : null,
                'admin'    => is_bool($item['isAdmin'] ?? null) ? $item['isAdmin'] : null,
                'remote'   => null,
                'excluded' => false,
                'reason'   => '',
            ];
        }

        return $rows;
    }
}
