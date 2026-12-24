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

namespace GlpiPlugin\Grcmanager\Services\AccountActivity;

/**
 * Issue #1823 : règles pures de la vue « Activité d'un compte » (filtres, période bornée,
 * catégories d'actions de l'historique de GLPI, motifs de recherche, comptes techniques exclus,
 * durée de conservation des téléchargements). Sans accès à la base ni à la session.
 */
final class AccountActivityRules
{
    /** Période par défaut : les 30 derniers jours, jour courant compris. */
    public const DEFAULT_DAYS = 30;

    /** Période la plus longue lue d'un coup : glpi_logs peut compter des millions de lignes. */
    public const MAX_DAYS = 366;

    /** Lignes par page de chaque source. */
    public const PAGE_SIZE = 50;

    /** Dernière page atteignable (garde-fou contre un décalage démesuré). */
    public const MAX_PAGE = 2000;

    /** Lignes au plus par source dans l'extrait joint à un incident. */
    public const EXTRACT_MAX = 2000;

    /** Durée de conservation des téléchargements notés (jours), 0 : sans limite. */
    public const RETENTION_DEFAULT_DAYS = 365;
    public const RETENTION_MAX_DAYS = 3650;

    /** Comptes techniques exclus : nombre et longueur au plus. */
    public const EXCLUDED_MAX = 100;
    public const LOGIN_MAX_LENGTH = 255;

    public const SOURCE_ITEMS = 'items';
    public const SOURCE_EVENTS = 'events';
    public const SOURCE_DOWNLOADS = 'downloads';

    /**
     * Catégories d'actions de l'historique natif (glpi_logs.linked_action, constantes
     * Log::HISTORY_*) : 0 est la modification d'un champ.
     */
    private const ITEM_ACTIONS = [
        'create'  => [20],
        'update'  => [0, 2, 18, 21],
        'delete'  => [3, 13, 19],
        'restore' => [14],
        'link'    => [1, 4, 5, 6, 7, 15, 16, 17],
    ];

    /** Catégories du journal des événements (glpi_events) et des téléchargements. */
    private const OTHER_ACTIONS = ['login', 'impersonate', 'download'];

    /** Caractères qui peuvent faire partie d'un identifiant de connexion, autour du motif. */
    private const LOGIN_BOUNDARY = '[^[:alnum:]_.@-]';

    private const ITEMTYPE_PATTERN = '/^[A-Za-z_][A-Za-z0-9_\\\\]{0,99}$/';

    /**
     * Clés des catégories d'actions proposées dans le filtre, dans l'ordre de la liste.
     *
     * @return list<string>
     */
    public static function actionKeys(): array
    {
        return array_merge(array_keys(self::ITEM_ACTIONS), ['other'], self::OTHER_ACTIONS);
    }

    /**
     * Filtres lus dans la requête, normalisés : compte, période (Y-m-d) bornée, type d'élément,
     * catégorie d'action et page de chaque source (page_items, page_events, page_downloads). Une
     * valeur qui n'est pas un scalaire est ignorée.
     *
     * @param array<mixed> $input
     * @return array{
     *     users_id: int, from: string, to: string, itemtype: string, action: string, pages: array<string, int>
     * }
     */
    public static function normalizeFilters(array $input, string $today): array
    {
        $todayDate = self::date($today) ?? date('Y-m-d');
        $to = self::date(self::scalar($input['to'] ?? null)) ?? $todayDate;
        $from = self::date(self::scalar($input['from'] ?? null))
            ?? self::shift($to, -(self::DEFAULT_DAYS - 1));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $earliest = self::shift($to, -(self::MAX_DAYS - 1));
        if ($from < $earliest) {
            $from = $earliest;
        }
        $itemtype = trim(self::scalar($input['itemtype'] ?? null));
        $action = trim(self::scalar($input['action'] ?? null));
        $usersId = self::scalar($input['users_id'] ?? null);

        return [
            'users_id' => ctype_digit($usersId) ? (int) $usersId : 0,
            'from'     => $from,
            'to'       => $to,
            'itemtype' => preg_match(self::ITEMTYPE_PATTERN, $itemtype) === 1 ? $itemtype : '',
            'action'   => in_array($action, self::actionKeys(), true) ? $action : '',
            'pages'    => self::pages($input),
        ];
    }

    /**
     * Bornes de la période en date et heure, comprises.
     *
     * @param array{from: string, to: string} $filters
     * @return array{0: string, 1: string}
     */
    public static function period(array $filters): array
    {
        return [$filters['from'] . ' 00:00:00', $filters['to'] . ' 23:59:59'];
    }

    /** Décalage SQL de la page (0 pour la première). */
    public static function offset(int $page): int
    {
        return (max(1, min(self::MAX_PAGE, $page)) - 1) * self::PAGE_SIZE;
    }

    /** Nombre de pages pour un total de lignes (1 au moins). */
    public static function pageCount(int $total): int
    {
        return max(1, min(self::MAX_PAGE, (int) ceil($total / self::PAGE_SIZE)));
    }

    /**
     * Sources lues pour une catégorie d'action et un type d'élément : l'historique des éléments, le
     * journal des événements (connexions, prise d'identité), les téléchargements notés.
     *
     * @return list<string>
     */
    public static function sources(string $action, string $itemtype): array
    {
        if ($action === 'login' || $action === 'impersonate') {
            return [self::SOURCE_EVENTS];
        }
        if ($action === 'download') {
            return [self::SOURCE_DOWNLOADS];
        }
        if ($action !== '' || $itemtype !== '') {
            return [self::SOURCE_ITEMS];
        }

        return [self::SOURCE_ITEMS, self::SOURCE_EVENTS, self::SOURCE_DOWNLOADS];
    }

    /**
     * Critère sur glpi_logs.linked_action d'une catégorie : liste à inclure (IN) ou, pour « other »,
     * liste à exclure. Null : aucune restriction.
     *
     * @return array{in: bool, values: list<int>}|null
     */
    public static function linkedActionCriteria(string $action): ?array
    {
        if (isset(self::ITEM_ACTIONS[$action])) {
            return ['in' => true, 'values' => self::ITEM_ACTIONS[$action]];
        }
        if ($action === 'other') {
            return ['in' => false, 'values' => array_merge(...array_values(self::ITEM_ACTIONS))];
        }

        return null;
    }

    /** Catégorie d'une action de l'historique (create, update, delete, restore, link ou other). */
    public static function categoryOf(int $linkedAction): string
    {
        foreach (self::ITEM_ACTIONS as $category => $values) {
            if (in_array($linkedAction, $values, true)) {
                return $category;
            }
        }

        return 'other';
    }

    /**
     * Motif LIKE de glpi_logs.user_name pour un compte : GLPI y écrit « Nom (id) », suivi, pendant une
     * prise d'identité, de « ... (id de l'administrateur) ». Les parenthèses délimitent l'identifiant :
     * le compte 12 ne trouve pas le compte 112.
     */
    public static function logUserPattern(int $usersId): string
    {
        return '%(' . max(0, $usersId) . ')%';
    }

    /**
     * Expression régulière (PCRE de MariaDB) qui trouve l'identifiant de connexion, mot entier, dans le
     * message d'un événement de connexion ou de prise d'identité : « bob » ne trouve pas « bobby ».
     */
    public static function eventLoginRegex(string $login): string
    {
        return '(^|' . self::LOGIN_BOUNDARY . ')' . preg_quote($login) . '(' . self::LOGIN_BOUNDARY . '|$)';
    }

    /**
     * Nature d'un événement du cœur pour un compte : impersonate (prise d'identité), login_failure
     * (connexion refusée), login_success, ou login quand le message n'est dans aucune des langues
     * connues. Les gabarits sont ceux du cœur (%1$s : identifiant, %2$s : adresse IP), dans chaque
     * langue à reconnaître.
     *
     * @param list<string> $successTemplates
     * @param list<string> $failureTemplates
     */
    public static function eventKind(
        string $service,
        string $message,
        string $login,
        array $successTemplates,
        array $failureTemplates
    ): string {
        if (strcasecmp($service, 'impersonate') === 0) {
            return 'impersonate';
        }
        foreach ($failureTemplates as $template) {
            if (self::matchesTemplate($template, $message, $login)) {
                return 'login_failure';
            }
        }
        foreach ($successTemplates as $template) {
            if (self::matchesTemplate($template, $message, $login)) {
                return 'login_success';
            }
        }

        return 'login';
    }

    /** Le message est-il ce gabarit, écrit pour ce compte (adresse IP quelconque) ? */
    public static function matchesTemplate(string $template, string $message, string $login): bool
    {
        if ($template === '' || !str_contains($template, '%1$s')) {
            return false;
        }
        $pattern = strtr(preg_quote($template, '/'), [
            preg_quote('%1$s', '/') => preg_quote($login, '/'),
            preg_quote('%2$s', '/') => '.*',
        ]);

        return preg_match('/^' . $pattern . '$/su', $message) === 1;
    }

    /**
     * Comptes techniques exclus de la traçabilité des téléchargements : identifiants de connexion,
     * un par ligne (ou séparés par des virgules), sans doublon, dans l'ordre saisi.
     *
     * @return list<string>
     */
    public static function parseExcluded(mixed $text): array
    {
        if (is_array($text)) {
            $text = implode("\n", array_filter($text, 'is_string'));
        }
        if (!is_string($text)) {
            return [];
        }
        $logins = [];
        foreach (preg_split('/[\r\n,;]+/', $text) ?: [] as $login) {
            $login = trim($login);
            if ($login === '' || mb_strlen($login) > self::LOGIN_MAX_LENGTH) {
                continue;
            }
            $logins[mb_strtolower($login)] ??= $login;
        }

        return array_slice(array_values($logins), 0, self::EXCLUDED_MAX);
    }

    /**
     * Le compte est-il exclu (casse ignorée) ?
     *
     * @param list<string> $excluded
     */
    public static function isExcluded(string $login, array $excluded): bool
    {
        $login = mb_strtolower(trim($login));
        if ($login === '') {
            return false;
        }
        foreach ($excluded as $entry) {
            if (mb_strtolower($entry) === $login) {
                return true;
            }
        }

        return false;
    }

    /**
     * Durée de conservation saisie ou enregistrée, bornée entre 0 (sans limite) et le maximum ; une
     * valeur absente ou non numérique donne la durée par défaut.
     */
    public static function normalizeRetention(mixed $days): int
    {
        if (is_string($days)) {
            $days = trim($days);
        }
        if (!is_numeric($days)) {
            return self::RETENTION_DEFAULT_DAYS;
        }

        return max(0, min(self::RETENTION_MAX_DAYS, (int) $days));
    }

    /**
     * Instant avant lequel un téléchargement noté a dépassé la durée de conservation ; null sans
     * limite (0) ou si l'instant courant est illisible.
     */
    public static function retentionLimit(int $days, string $now): ?string
    {
        $days = self::normalizeRetention($days);
        if ($days === 0 || strtotime($now) === false) {
            return null;
        }

        return (new \DateTimeImmutable($now))->modify('-' . $days . ' days')->format('Y-m-d H:i:s');
    }

    /**
     * Page demandée de chaque source (page_items, page_events, page_downloads), 1 par défaut.
     *
     * @param array<mixed> $input
     * @return array<string, int>
     */
    private static function pages(array $input): array
    {
        $pages = [];
        foreach ([self::SOURCE_ITEMS, self::SOURCE_EVENTS, self::SOURCE_DOWNLOADS] as $source) {
            $page = self::scalar($input['page_' . $source] ?? null);
            $pages[$source] = ctype_digit($page) ? max(1, min(self::MAX_PAGE, (int) $page)) : 1;
        }

        return $pages;
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** Date Y-m-d valide tirée du début de la valeur, sinon null. */
    private static function date(string $value): ?string
    {
        $value = substr(trim($value), 0, 10);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    private static function shift(string $date, int $days): string
    {
        return (new \DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }
}
