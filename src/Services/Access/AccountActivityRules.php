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

/**
 * Issue #1823 : règles pures de la vue « Activité d'un compte » (filtres, catégories d'action de
 * l'historique de GLPI, lecture des noms d'auteur et des messages de connexion), sans accès à la
 * base, testées seules.
 */
final class AccountActivityRules
{
    /** Période proposée par défaut, en jours (jusqu'à aujourd'hui). */
    public const DEFAULT_DAYS = 30;

    /** Lignes lues au plus, par source (historique, connexions, téléchargements). */
    public const MAX_ROWS = 2000;

    /** Catégories des actions sur les éléments (historique natif de GLPI). */
    public const CREATE = 'create';
    public const UPDATE = 'update';
    public const TRASH = 'trash';
    public const RESTORE = 'restore';
    public const LINK_ADD = 'link_add';
    public const LINK_REMOVE = 'link_remove';
    public const OTHER = 'other';

    /** Catégories du journal des événements (connexions) et des téléchargements. */
    public const LOGIN = 'login';
    public const LOGIN_FAILED = 'login_failed';
    public const LOGIN_DENIED = 'login_denied';
    public const IMPERSONATION = 'impersonation';
    public const DOWNLOAD = 'download';

    /** Sources de chaque ligne. */
    public const SOURCE_HISTORY = 'history';
    public const SOURCE_EVENT = 'event';
    public const SOURCE_DOWNLOAD = 'download';

    /**
     * Valeurs de Log::HISTORY_* (cœur de GLPI, identiques en GLPI 11 et 12) par catégorie. Écrites
     * en clair pour que les règles se testent sans GLPI.
     */
    private const LINKED_ACTIONS = [
        // HISTORY_CREATE_ITEM.
        self::CREATE      => [20],
        // Modification d'un champ (0), d'un composant, d'un sous-élément, d'une relation ; message
        // simple ; verrouillages.
        self::UPDATE      => [0, 2, 12, 18, 21, 22, 23, 24, 25, 26, 27],
        // HISTORY_DELETE_ITEM : mise à la corbeille.
        self::TRASH       => [13],
        // HISTORY_RESTORE_ITEM.
        self::RESTORE     => [14],
        // Ajout d'un composant, d'un logiciel, d'une connexion, d'une relation, d'un sous-élément.
        self::LINK_ADD    => [1, 4, 7, 15, 17],
        // Retrait d'un composant, d'un logiciel, d'une connexion, d'une relation, d'un sous-élément.
        self::LINK_REMOVE => [3, 5, 6, 16, 19],
    ];

    /**
     * Catégories proposées dans le filtre « Type d'action », dans l'ordre d'affichage.
     *
     * @return list<string>
     */
    public static function actionKeys(): array
    {
        return [
            self::CREATE, self::UPDATE, self::TRASH, self::RESTORE, self::LINK_ADD, self::LINK_REMOVE,
            self::OTHER, self::LOGIN, self::LOGIN_FAILED, self::LOGIN_DENIED, self::IMPERSONATION,
            self::DOWNLOAD,
        ];
    }

    /** Catégorie d'une ligne de l'historique d'après son linked_action. */
    public static function historyCategory(int $linkedAction): string
    {
        foreach (self::LINKED_ACTIONS as $category => $actions) {
            if (in_array($linkedAction, $actions, true)) {
                return $category;
            }
        }

        return self::OTHER;
    }

    /**
     * Valeurs de linked_action d'une catégorie de l'historique ; null pour « autre » (tout ce qui
     * n'est dans aucune liste) ; liste vide pour une catégorie qui n'est pas de l'historique.
     *
     * @return list<int>|null
     */
    public static function linkedActionsOf(string $category): ?array
    {
        if ($category === self::OTHER) {
            return null;
        }

        return self::LINKED_ACTIONS[$category] ?? [];
    }

    /**
     * Toutes les valeurs connues de linked_action (pour exclure ce qui n'est pas « autre »).
     *
     * @return list<int>
     */
    public static function knownLinkedActions(): array
    {
        return array_values(array_merge(...array_values(self::LINKED_ACTIONS)));
    }

    /** La catégorie concerne-t-elle l'historique des éléments (ou toutes les sources si vide) ? */
    public static function wantsHistory(string $action): bool
    {
        return $action === '' || array_key_exists($action, self::LINKED_ACTIONS) || $action === self::OTHER;
    }

    public static function wantsEvents(string $action): bool
    {
        return in_array($action, ['', self::LOGIN, self::LOGIN_FAILED, self::LOGIN_DENIED, self::IMPERSONATION], true);
    }

    public static function wantsDownloads(string $action): bool
    {
        return in_array($action, ['', self::DOWNLOAD], true);
    }

    /**
     * Filtres saisis, nettoyés. Période par défaut : les DEFAULT_DAYS derniers jours ; dates
     * inversées remises dans l'ordre.
     *
     * @param array<string, mixed> $input
     * @return array{users_id: int, from: string, to: string, itemtype: string, action: string}
     */
    public static function normalizeFilters(array $input, string $today): array
    {
        $date = static function (mixed $value): string {
            $value = is_string($value) ? trim($value) : '';
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
                return '';
            }
            [$y, $m, $d] = array_map('intval', explode('-', $value));

            return checkdate($m, $d, $y) ? $value : '';
        };
        $to = $date($input['to'] ?? '');
        if ($to === '') {
            $to = $today;
        }
        $from = $date($input['from'] ?? '');
        if ($from === '') {
            $from = (new \DateTimeImmutable($to))->modify('-' . self::DEFAULT_DAYS . ' days')->format('Y-m-d');
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $itemtype = is_string($input['itemtype'] ?? null) ? trim($input['itemtype']) : '';
        if (preg_match('/^[A-Za-z][A-Za-z0-9_\\\\]{0,254}$/', $itemtype) !== 1) {
            $itemtype = '';
        }
        $action = is_string($input['action'] ?? null) ? $input['action'] : '';
        if (!in_array($action, self::actionKeys(), true)) {
            $action = '';
        }
        $usersId = is_numeric($input['users_id'] ?? null) ? (int) $input['users_id'] : 0;

        return [
            'users_id' => max(0, $usersId),
            'from'     => $from,
            'to'       => $to,
            'itemtype' => $itemtype,
            'action'   => $action,
        ];
    }

    /**
     * Auteur d'une ligne de l'historique : GLPI écrit « Nom (id) », ou « Nom (id) impersonated by
     * Autre (id2) » (texte traduit) quand une personne a pris l'identité d'une autre. Renvoie le
     * rôle du compte $usersId : « self » (auteur), « impersonated » (une autre personne a agi sous
     * son identité), « impersonator » (il a agi sous l'identité d'un autre), ou null (ni l'un ni
     * l'autre, par exemple « (12) » trouvé dans « (125) »).
     */
    public static function roleInUserName(string $userName, int $usersId): ?string
    {
        if ($usersId <= 0 || preg_match_all('/\((\d+)\)/', $userName, $matches) < 1) {
            return null;
        }
        $ids = array_map('intval', $matches[1]);
        if ($ids[0] === $usersId) {
            return count($ids) > 1 ? 'impersonated' : 'self';
        }
        if (count($ids) > 1 && $ids[count($ids) - 1] === $usersId) {
            return 'impersonator';
        }

        return null;
    }

    /**
     * Le message du journal des événements cite-t-il cet identifiant de connexion comme un mot
     * entier (« bob » ne doit pas trouver « bobby ») ?
     */
    public static function mentionsLogin(string $message, string $login): bool
    {
        if ($login === '') {
            return false;
        }

        return preg_match('/(?<![^\s])' . preg_quote($login, '/') . '(?![^\s])/u', $message) === 1;
    }

    /**
     * Expression régulière tirée d'un format sprintf de GLPI (« %1$s log in from IP %2$s ») : les
     * paramètres deviennent des groupes, le reste est littéral.
     */
    public static function formatToRegex(string $format): string
    {
        $parts = preg_split('/%(?:\d+\$)?s/', $format);

        return '/^' . implode('(.+?)', array_map(
            static fn (string $part): string => preg_quote($part, '/'),
            $parts === false ? [$format] : $parts
        )) . '$/u';
    }

    /**
     * Catégorie d'un événement de connexion. $formats : formats connus (anglais et langue de la
     * session) par catégorie : « login », « login_failed », « login_denied ». Les prises
     * d'identité ont leur propre service. Un message illisible reste une connexion (« login »)
     * plutôt que d'être perdu ; le texte brut est toujours montré.
     *
     * @param array<string, list<string>> $formats
     */
    public static function eventCategory(string $service, string $message, array $formats): string
    {
        if (strcasecmp($service, 'Impersonate') === 0) {
            return self::IMPERSONATION;
        }
        foreach ([self::LOGIN_DENIED, self::LOGIN_FAILED, self::LOGIN] as $category) {
            foreach ($formats[$category] ?? [] as $format) {
                if (preg_match(self::formatToRegex($format), $message) === 1) {
                    return $category;
                }
            }
        }

        return self::LOGIN;
    }

    /** Adresse IP en fin de message de connexion (« … from IP 192.0.2.10 »), sinon chaîne vide. */
    public static function ipOf(string $message): string
    {
        if (preg_match('/([0-9A-Fa-f:.]+)\s*$/', $message, $match) !== 1) {
            return '';
        }

        return filter_var($match[1], FILTER_VALIDATE_IP) !== false ? $match[1] : '';
    }

    /**
     * Texte de l'historique préparé par GLPI pour son propre affichage (HTML déjà échappé) ramené
     * à du texte brut, échappé ensuite par Twig ou neutralisé dans le CSV.
     */
    public static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Tri du plus récent au plus ancien, puis par source et identifiant pour un ordre stable.
     *
     * @param list<array{date: string, source: string, id: int}&array<string, mixed>> $entries
     * @return list<array{date: string, source: string, id: int}&array<string, mixed>>
     */
    public static function sortEntries(array $entries): array
    {
        usort($entries, static fn (array $a, array $b): int => [$b['date'], $b['source'], $b['id']]
            <=> [$a['date'], $a['source'], $a['id']]);

        return $entries;
    }

    /** Empreinte SHA-256 d'un extrait (contenu du CSV), recopiée dans le PDF. */
    public static function fingerprint(string $content): string
    {
        return hash('sha256', $content);
    }
}
