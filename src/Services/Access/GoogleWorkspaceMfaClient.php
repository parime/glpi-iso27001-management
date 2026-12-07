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
 * Issue #917 : lecture SEULE de l'inscription à la validation en deux étapes (2SV) des comptes Google
 * Workspace, par l'API Directory de l'Admin SDK. Seule requête POST : la demande de jeton à Google ;
 * la liste des utilisateurs est lue en GET. Rien n'est jamais écrit dans Google Workspace.
 *
 * Sources (documentation officielle de Google, consultée le 07/12/2026) :
 * - users.list : GET https://admin.googleapis.com/admin/directory/v1/users, paramètres customer
 *   (« my_customer » pour son propre compte), pageToken, viewType (admin_view), réponse users[] et
 *   nextPageToken ; étendue https://www.googleapis.com/auth/admin.directory.user.readonly
 *   https://developers.google.com/workspace/admin/directory/reference/rest/v1/users/list
 * - Champs : isEnrolledIn2Sv (« Is enrolled in 2-step verification »), isEnforcedIn2Sv (« Is 2-step
 *   verification enforced »), isAdmin (super administrateur), isDelegatedAdmin, suspended, archived,
 *   primaryEmail https://developers.google.com/workspace/admin/directory/reference/rest/v1/users
 * - 100 comptes par page par défaut, ordre alphabétique de l'adresse
 *   https://developers.google.com/workspace/admin/directory/v1/guides/manage-users
 * - Jeton : JWT signé RS256 (iss = adresse du compte de service, scope, aud =
 *   https://oauth2.googleapis.com/token, iat, exp au plus une heure après, sub = utilisateur dont le
 *   compte de service prend l'identité par délégation au niveau du domaine), envoyé en POST
 *   (grant_type urn:ietf:params:oauth:grant-type:jwt-bearer, assertion) ; erreurs invalid_grant et
 *   unauthorized_client https://developers.google.com/identity/protocols/oauth2/service-account
 * - Délégation au niveau du domaine (identifiant client du compte de service autorisé dans la console
 *   d'administration) https://developers.google.com/workspace/admin/directory/v1/guides/delegation
 * - Limites : 403 userRateLimitExceeded ou quotaExceeded, 429 rateLimitExceeded ; attendre environ
 *   1, 2, 4, 8, 16 secondes https://developers.google.com/workspace/admin/directory/v1/limits
 *
 * La clé privée ne sert qu'à signer la demande de jeton, en mémoire ; ni elle ni le jeton ne sortent
 * dans une adresse, un message ou un journal.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 */
final class GoogleWorkspaceMfaClient implements MfaDirectoryReader
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const USERS_URL = 'https://admin.googleapis.com/admin/directory/v1/users';
    public const SCOPE = 'https://www.googleapis.com/auth/admin.directory.user.readonly';
    public const GRANT_TYPE = 'urn:ietf:params:oauth:grant-type:jwt-bearer';

    /** Nom de méthode rangé pour un compte inscrit (Google ne détaille pas la méthode). */
    public const METHOD_2SV = 'Google 2SV';

    public const TIMEOUT = 20;

    /** Pages (100 comptes chacune) lues au plus sur clic. */
    public const MAX_PAGES = 50;

    /** Pages lues au plus par la tâche automatique. */
    public const MAX_PAGES_SCHEDULED = 2000;

    /** Attente totale accordée à la tâche automatique sur des limites atteintes (secondes). */
    public const SCHEDULED_WAIT = 600;

    /** Raisons d'un 403 qui signalent une limite, pas un refus (page des limites). */
    private const RATE_REASONS = ['userRateLimitExceeded', 'quotaExceeded', 'rateLimitExceeded'];

    /** @var Transport */
    private Closure $transport;

    /** @var Closure(): int */
    private Closure $clock;

    private RetryBudget $budget;

    /** @var Closure(int): void|null */
    private ?Closure $sleep;

    private int $requests = 0;

    /**
     * @param string $serviceAccount adresse du compte de service (client_email de la clé)
     * @param string $privateKey clé privée PEM du compte de service (private_key de la clé)
     * @param string $subject administrateur dont le compte de service prend l'identité
     * @param string $customer identifiant du compte Google Workspace, « my_customer » par défaut
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param Closure(int): void|null $sleep attente sur une limite atteinte (tests : aucune vraie attente)
     * @param Closure(): int|null $clock heure courante (secondes depuis l'époque)
     */
    public function __construct(
        private readonly string $serviceAccount,
        #[\SensitiveParameter] private readonly string $privateKey,
        private readonly string $subject,
        private readonly string $customer = 'my_customer',
        ?Closure $transport = null,
        ?Closure $sleep = null,
        ?Closure $clock = null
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
        $this->sleep = $sleep;
        $this->clock = $clock ?? static fn (): int => time();
        $this->budget = RetryBudget::none();
    }

    public static function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** « my_customer » ou un identifiant de compte (lettres et chiffres). */
    public static function isValidCustomer(string $customer): bool
    {
        return preg_match('/^[A-Za-z0-9_]{1,64}$/', $customer) === 1;
    }

    public function provider(): string
    {
        return 'google';
    }

    private function configured(): bool
    {
        return self::isValidEmail($this->serviceAccount) && self::isValidEmail($this->subject)
            && self::isValidCustomer($this->customer) && $this->privateKey !== '';
    }

    /** Essai : la demande de jeton puis une page d'un seul compte. */
    public function test(): string
    {
        if (!$this->configured()) {
            return self::ERROR_CONFIG;
        }
        $token = $this->token();
        if ($token['error'] !== '') {
            return $token['error'];
        }
        $result = $this->get(self::USERS_URL . '?' . http_build_query([
            'customer'   => $this->customer,
            'maxResults' => 1,
            'viewType'   => 'admin_view',
        ], '', '&', PHP_QUERY_RFC3986), $token['token']);

        return $this->errorOf($result);
    }

    public function readAccounts(bool $scheduled = false): array
    {
        $out = ['rows' => [], 'complete' => false, 'error' => '', 'notes' => ['not_enforced' => 0]];
        if (!$this->configured()) {
            return ['error' => self::ERROR_CONFIG] + $out;
        }
        if ($scheduled) {
            $this->budget = new RetryBudget(self::SCHEDULED_WAIT, $this->sleep);
        }
        $token = $this->token();
        if ($token['error'] !== '') {
            return ['error' => $token['error']] + $out;
        }
        $maxPages = $scheduled ? self::MAX_PAGES_SCHEDULED : self::MAX_PAGES;
        $pageToken = null;
        $pages = 0;
        do {
            if ($pages >= $maxPages) {
                return ['error' => self::ERROR_TOO_LARGE, 'rows' => []] + $out;
            }
            $query = ['customer' => $this->customer, 'viewType' => 'admin_view'];
            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }
            $url = self::USERS_URL . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
            $result = $this->get($url, $token['token']);
            $error = $this->errorOf($result);
            if ($error !== '') {
                return ['error' => $error, 'rows' => []] + $out;
            }
            $page = json_decode($result['body'], true);
            if (!is_array($page) || (isset($page['users']) && !is_array($page['users']))) {
                return ['error' => self::ERROR_INVALID, 'rows' => []] + $out;
            }
            $pages++;
            foreach ($page['users'] ?? [] as $user) {
                $row = is_array($user) ? self::row($user) : null;
                if ($row === null) {
                    continue;
                }
                $out['rows'][] = $row;
                if (($user['isEnforcedIn2Sv'] ?? null) === false) {
                    $out['notes']['not_enforced']++;
                }
            }
            $next = $page['nextPageToken'] ?? null;
            $pageToken = is_string($next) && $next !== '' ? $next : null;
        } while ($pageToken !== null);
        $out['complete'] = true;

        return $out;
    }

    /**
     * Ligne d'un compte au format de l'import CSV ; null pour un compte suspendu ou archivé (il ne peut
     * pas se connecter) ou sans adresse.
     *
     * @param array<mixed> $user
     * @return array{account: string, email: string, methods: list<string>, mfa: ?bool, admin: ?bool,
     *     remote: ?bool, excluded: bool, reason: string}|null
     */
    public static function row(array $user): ?array
    {
        $email = is_string($user['primaryEmail'] ?? null) ? mb_substr(trim($user['primaryEmail']), 0, 255) : '';
        if ($email === '' || ($user['suspended'] ?? false) === true || ($user['archived'] ?? false) === true) {
            return null;
        }
        $enrolled = is_bool($user['isEnrolledIn2Sv'] ?? null) ? $user['isEnrolledIn2Sv'] : null;
        $admin = null;
        if (is_bool($user['isAdmin'] ?? null) || is_bool($user['isDelegatedAdmin'] ?? null)) {
            $admin = ($user['isAdmin'] ?? false) === true || ($user['isDelegatedAdmin'] ?? false) === true;
        }

        return [
            'account'  => $email,
            'email'    => $email,
            // Google dit seulement « inscrit » ; la méthode (clé de sécurité, SMS…) n'est pas exposée.
            'methods'  => $enrolled === true ? [self::METHOD_2SV] : [],
            'mfa'      => $enrolled,
            'admin'    => $admin,
            'remote'   => null,
            'excluded' => false,
            'reason'   => '',
        ];
    }

    public function requests(): int
    {
        return $this->requests;
    }

    /**
     * Assertion JWT signée RS256 (en-tête, revendications, signature en base64url). null si la clé
     * est illisible ou si l'extension openssl manque.
     */
    public function assertion(int $now): ?string
    {
        if (!function_exists('openssl_sign') || !function_exists('openssl_pkey_get_private')) {
            return null;
        }
        $key = openssl_pkey_get_private($this->privateKey);
        if ($key === false) {
            return null;
        }
        $segments = [
            self::base64url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            self::base64url((string) json_encode([
                'iss'   => $this->serviceAccount,
                'scope' => self::SCOPE,
                'aud'   => self::TOKEN_URL,
                'iat'   => $now,
                'exp'   => $now + 3600,
                'sub'   => $this->subject,
            ], JSON_UNESCAPED_SLASHES)),
        ];
        $signature = '';
        if (!openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $segments[] = self::base64url($signature);

        return implode('.', $segments);
    }

    public static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * @return array{token: string, error: string}
     */
    private function token(): array
    {
        $assertion = $this->assertion(($this->clock)());
        if ($assertion === null) {
            return ['token' => '', 'error' => self::ERROR_KEY];
        }
        $this->requests++;
        $result = ($this->transport)(
            'POST',
            self::TOKEN_URL,
            ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'],
            http_build_query(['grant_type' => self::GRANT_TYPE, 'assertion' => $assertion], '', '&', PHP_QUERY_RFC3986)
        );
        // invalid_grant ou unauthorized_client : compte de service, clé, délégation ou administrateur refusés.
        if (in_array($result['status'], [400, 401], true)) {
            return ['token' => '', 'error' => self::ERROR_UNAUTHORIZED];
        }
        $error = EntraGraphClient::errorOf($result['status']);
        if ($error !== '') {
            return ['token' => '', 'error' => $error];
        }
        $data = json_decode($result['body'], true);
        $token = is_array($data) ? ($data['access_token'] ?? null) : null;

        return is_string($token) && $token !== ''
            ? ['token' => $token, 'error' => '']
            : ['token' => '', 'error' => self::ERROR_INVALID];
    }

    /**
     * GET avec le jeton dans l'en-tête ; sur une limite atteinte, attente exponentielle si le budget
     * le permet.
     *
     * @return array{status: int, body: string, retry_after: int, error?: string}
     */
    private function get(string $url, #[\SensitiveParameter] string $token): array
    {
        $attempt = 0;
        do {
            $attempt++;
            $this->requests++;
            $result = ($this->transport)('GET', $url, [
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'application/json',
            ], null);
            $retry = self::isRateLimit($result)
                && $this->budget->wait(RetryBudget::backoff($attempt), $attempt);
        } while ($retry);

        return $result;
    }

    /**
     * @param array{status: int, body: string} $result
     */
    private function errorOf(array $result): string
    {
        return self::isRateLimit($result) ? self::ERROR_RATE_LIMITED : EntraGraphClient::errorOf($result['status']);
    }

    /**
     * 429 (rateLimitExceeded), ou 403 dont le corps nomme une raison de limite (userRateLimitExceeded,
     * quotaExceeded). La page des limites donne ces raisons sans décrire la forme exacte du corps :
     * la raison est cherchée telle quelle dans le corps, sans supposer de structure.
     *
     * @param array{status: int, body: string} $result
     */
    public static function isRateLimit(array $result): bool
    {
        if ($result['status'] === 429) {
            return true;
        }
        if ($result['status'] !== 403) {
            return false;
        }
        foreach (self::RATE_REASONS as $reason) {
            if (str_contains($result['body'], '"' . $reason . '"')) {
                return true;
            }
        }

        return false;
    }
}
