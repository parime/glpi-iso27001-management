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
 * Issue #917 : lecture SEULE des facteurs d'authentification enregistrés dans Okta, par l'API de gestion.
 * Seules des requêtes GET sont envoyées ; rien n'est jamais écrit dans Okta.
 *
 * Sources (documentation officielle d'Okta, consultée le 07/12/2026) :
 * - Utilisateurs : GET /api/v1/users, paramètre limit (200 par défaut), utilisateurs DEPROVISIONED
 *   omis par défaut, curseur « after » tiré de l'en-tête Link ; étendue OAuth okta.users.read
 *   https://developer.okta.com/docs/api/openapi/okta-management/management/tags/user/other/listusers
 * - Facteurs : GET /api/v1/users/{userId}/factors, tableau de facteurs (id, factorType, provider, status…),
 *   statuts ACTIVE, DISABLED, ENROLLED, EXPIRED, INACTIVE, NOT_SETUP, PENDING_ACTIVATION, SUSPENDED ;
 *   seuls les facteurs « requis » ou « facultatifs » de la politique d'inscription la plus prioritaire
 *   de l'utilisateur sont rendus
 *   https://developer.okta.com/docs/api/openapi/okta-management/management/tags/userfactor/other/listfactors
 * - Pagination : curseur opaque, suivre l'en-tête Link rel="next" sans construire d'adresse
 *   https://developer.okta.com/docs/api/#pagination
 * - Jeton d'API : en-tête « Authorization: SSWS {jeton} », mêmes droits que l'administrateur qui l'a créé
 *   https://developer.okta.com/docs/guides/create-an-api-token/main/
 * - Limitation : réponse 429, en-tête X-Rate-Limit-Reset = heure de remise à zéro en secondes depuis
 *   l'époque UTC https://developer.okta.com/docs/reference/rl-best-practices/
 *
 * Le jeton ne sort que dans l'en-tête Authorization : jamais dans une adresse, un message ni un journal.
 * Pages suivantes seulement sur le domaine Okta réglé. Appels par Http::send() (proxy de GLPI, délai,
 * redirections refusées), transport injectable pour les tests (aucun appel réseau).
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, headers?: array<string, string>,
 *     error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 */
final class OktaMfaClient implements MfaDirectoryReader
{
    public const TIMEOUT = 20;

    /** Taille de page demandée (valeur par défaut documentée de limit). */
    public const PAGE_SIZE = 200;

    /** Comptes lus au plus sur clic : une requête de facteurs par compte, la page doit répondre. */
    public const MAX_USERS = 200;

    /** Comptes lus au plus par la tâche automatique. */
    public const MAX_USERS_SCHEDULED = 20000;

    /** Attente totale accordée à la tâche automatique sur des réponses 429 (secondes). */
    public const SCHEDULED_WAIT = 1800;

    /** Statuts d'utilisateur ignorés : comptes qui ne peuvent pas se connecter. */
    public const SKIPPED_STATUSES = ['DEPROVISIONED', 'SUSPENDED', 'STAGED'];

    /** Seul statut de facteur compté comme inscrit. */
    public const ACTIVE = 'ACTIVE';

    /** @var Transport */
    private Closure $transport;

    /** @var Closure(): int */
    private Closure $clock;

    private RetryBudget $budget;

    /** @var Closure(int): void|null */
    private ?Closure $sleep;

    private int $requests = 0;

    /**
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param Closure(int): void|null $sleep attente sur une réponse 429 (tests : aucune vraie attente)
     * @param Closure(): int|null $clock heure courante (secondes depuis l'époque)
     */
    public function __construct(
        private readonly string $domain,
        #[\SensitiveParameter] private readonly string $token,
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
            $responseHeaders = [];
            $response = Http::send($method, $url, $headers, $error, self::TIMEOUT, $body, true, $responseHeaders);

            return $response + ['headers' => $responseHeaders ?? [], 'error' => (string) $error];
        };
        $this->sleep = $sleep;
        $this->clock = $clock ?? static fn (): int => time();
        $this->budget = RetryBudget::none();
    }

    /**
     * Domaine de l'organisation Okta, sans « https:// » ni chemin (« exemple.okta.com » ou un domaine
     * personnalisé).
     */
    public static function isValidDomain(string $domain): bool
    {
        return preg_match('/^(?=.{3,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $domain) === 1;
    }

    public function provider(): string
    {
        return 'okta';
    }

    private function base(): string
    {
        return 'https://' . mb_strtolower($this->domain);
    }

    private function configured(): bool
    {
        return self::isValidDomain($this->domain) && $this->token !== '';
    }

    /** Essai : une seule requête, la liste des utilisateurs limitée à un compte. */
    public function test(): string
    {
        if (!$this->configured()) {
            return self::ERROR_CONFIG;
        }
        $result = $this->get($this->base() . '/api/v1/users?limit=1');
        $error = EntraGraphClient::errorOf($result['status']);
        if ($error !== '') {
            return $error;
        }

        return is_array(json_decode($result['body'], true)) ? '' : self::ERROR_INVALID;
    }

    public function readAccounts(bool $scheduled = false): array
    {
        $out = ['rows' => [], 'complete' => false, 'error' => '', 'notes' => []];
        if (!$this->configured()) {
            return ['error' => self::ERROR_CONFIG] + $out;
        }
        if ($scheduled) {
            $this->budget = new RetryBudget(self::SCHEDULED_WAIT, $this->sleep);
        }
        $maxUsers = $scheduled ? self::MAX_USERS_SCHEDULED : self::MAX_USERS;
        $users = [];
        $next = $this->base() . '/api/v1/users?limit=' . self::PAGE_SIZE;
        while ($next !== null) {
            $result = $this->get($next);
            $error = EntraGraphClient::errorOf($result['status']);
            if ($error !== '') {
                return ['error' => $error] + $out;
            }
            $page = json_decode($result['body'], true);
            if (!is_array($page) || !array_is_list($page)) {
                return ['error' => self::ERROR_INVALID] + $out;
            }
            foreach ($page as $user) {
                if (!is_array($user) || in_array((string) ($user['status'] ?? ''), self::SKIPPED_STATUSES, true)) {
                    continue;
                }
                if (count($users) >= $maxUsers) {
                    return ['error' => self::ERROR_TOO_LARGE] + $out;
                }
                $users[] = $user;
            }
            $next = $this->nextLink($result['headers'] ?? []);
        }

        foreach ($users as $user) {
            $id = is_string($user['id'] ?? null) ? $user['id'] : '';
            $profile = is_array($user['profile'] ?? null) ? $user['profile'] : [];
            $login = is_string($profile['login'] ?? null) ? mb_substr(trim($profile['login']), 0, 255) : '';
            $email = is_string($profile['email'] ?? null) ? mb_substr(trim($profile['email']), 0, 255) : '';
            if ($id === '' || ($login === '' && $email === '')) {
                continue;
            }
            $result = $this->get($this->base() . '/api/v1/users/' . rawurlencode($id) . '/factors');
            if ($result['status'] === 404) {
                // Compte supprimé entre les deux requêtes : ignoré.
                continue;
            }
            $error = EntraGraphClient::errorOf($result['status']);
            if ($error !== '') {
                return ['error' => $error] + $out;
            }
            $factors = json_decode($result['body'], true);
            if (!is_array($factors) || !array_is_list($factors)) {
                return ['error' => self::ERROR_INVALID] + $out;
            }
            $out['rows'][] = [
                'account'  => $login !== '' ? $login : $email,
                'email'    => $email !== '' ? $email : (str_contains($login, '@') ? $login : ''),
                'methods'  => self::methods($factors),
                // Okta ne dit pas « MFA inscrite » : le niveau vient des seuls facteurs actifs.
                'mfa'      => null,
                // Rôles d'administrateur : autre API (une requête de plus par compte), non lue.
                'admin'    => null,
                'remote'   => null,
                'excluded' => false,
                'reason'   => '',
            ];
        }
        $out['complete'] = true;

        return $out;
    }

    /**
     * Types des facteurs actifs (« push », « token:software:totp », « sms »…), sans doublon.
     *
     * @param list<mixed> $factors
     * @return list<string>
     */
    public static function methods(array $factors): array
    {
        $types = [];
        foreach ($factors as $factor) {
            if (!is_array($factor) || ($factor['status'] ?? null) !== self::ACTIVE) {
                continue;
            }
            $type = $factor['factorType'] ?? null;
            if (is_string($type) && $type !== '') {
                $types[] = mb_substr($type, 0, 64);
            }
        }

        return MfaCoverageRules::splitMethods(implode(',', $types));
    }

    /**
     * Page suivante : l'adresse de l'en-tête Link rel="next", seulement sur le domaine réglé.
     *
     * @param array<string, string> $headers
     */
    public function nextLink(array $headers): ?string
    {
        $link = (string) ($headers['link'] ?? '');
        if (preg_match_all('/<([^>]+)>\s*;\s*rel="?([a-z]+)"?/i', $link, $matches, PREG_SET_ORDER) === false) {
            return null;
        }
        foreach ($matches as $match) {
            if (strtolower($match[2]) === 'next' && str_starts_with($match[1], $this->base() . '/api/v1/users?')) {
                return $match[1];
            }
        }

        return null;
    }

    public function requests(): int
    {
        return $this->requests;
    }

    /**
     * GET avec le jeton dans l'en-tête ; sur 429, attente jusqu'à X-Rate-Limit-Reset si le budget le permet.
     *
     * @return array{status: int, body: string, retry_after: int, headers?: array<string, string>, error?: string}
     */
    private function get(string $url): array
    {
        $attempt = 0;
        do {
            $attempt++;
            $this->requests++;
            $result = ($this->transport)('GET', $url, [
                'Authorization' => 'SSWS ' . $this->token,
                'Accept'        => 'application/json',
            ], null);
            $retry = false;
            if ($result['status'] === 429) {
                $reset = (int) (($result['headers'] ?? [])['x-rate-limit-reset'] ?? 0);
                $wait = $reset > 0 ? $reset - ($this->clock)() + 1 : RetryBudget::backoff($attempt);
                $retry = $this->budget->wait($wait, $attempt);
            }
        } while ($retry);

        return $result;
    }
}
