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

use CommonDBTM;
use CommonGLPI;
use Document;
use Glpi\Search\SearchOption;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\AccountActivity\AccountActivityRules as Rules;
use Log;
use PluginGrcmanagerSecurityIncident;
use Session;
use User;

/**
 * Issue #1823 : « Activité d'un compte », pour une enquête (incident de sécurité, compte compromis,
 * départ conflictuel) ou un audit de la journalisation (ISO/IEC 27001 A.8.15 et A.5.28).
 *
 * Sources lues telles quelles, sans copie ni réécriture :
 * - l'historique natif des éléments (glpi_logs), où GLPI écrit « Nom (id) » dans user_name ;
 * - le journal des événements du cœur (glpi_events, service « login » et « Impersonate ») :
 *   connexions réussies, refusées, prises d'identité ;
 * - les téléchargements notés par le plugin (DocumentAccess) : documents restreints, et tous les
 *   documents si l'option facultative est cochée (DocumentDownloadLog).
 *
 * Droits : la vue exige le droit des registres sensibles et la lecture du compte visé (entités).
 * Comme dans le cœur, une ligne d'historique n'est détaillée qu'avec le droit « Historique » (logs)
 * et la lecture de l'élément, une connexion qu'avec le droit « Journaux du système » (system_logs),
 * un téléchargement qu'avec la lecture du document : les autres lignes sont comptées sans être
 * nommées.
 *
 * Performance : période bornée (30 jours par défaut, 366 au plus), requêtes sur l'index date_mod de
 * glpi_logs (et date de glpi_events), pagination SQL, jamais de chargement complet.
 */
class AccountActivity extends CommonGLPI
{
    public const RIGHTNAME = Installer::SENSITIVE_RIGHT;

    /** Droits du cœur qui ouvrent l'historique des éléments et le journal des événements. */
    public const LOGS_RIGHT = 'logs';
    public const EVENTS_RIGHT = 'system_logs';

    private const LOGS_TABLE = 'glpi_logs';
    private const EVENTS_TABLE = 'glpi_events';
    private const NEWEST_ID = 'id DESC';

    /** @var array<string, CommonDBTM|null> */
    private static array $readable = [];

    /** @var array<string, array<mixed>> */
    private static array $searchOptions = [];

    public static function getTypeName($nb = 0)
    {
        return __('Account activity', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-user-search';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/accountactivity.php';
    }

    /**
     * Compte qu'on peut examiner : il existe et la personne qui consulte peut le lire (droit
     * « Utilisateurs » et entités). Null sinon.
     */
    public static function investigable(int $usersId): ?User
    {
        $user = new User();
        if ($usersId <= 0 || !$user->can($usersId, READ)) {
            return null;
        }

        return $user;
    }

    /** Vide les caches de lecture (tests, changement de session). */
    public static function resetCache(): void
    {
        self::$readable = [];
        self::$searchOptions = [];
    }

    /**
     * Critères de l'historique natif pour un compte et des filtres.
     *
     * @param array{from: string, to: string, itemtype: string, action: string} $filters
     * @return array<mixed>
     */
    public static function itemCriteria(int $usersId, array $filters): array
    {
        [$from, $to] = Rules::period($filters);
        $where = [
            ['date_mod' => ['>=', $from]],
            ['date_mod' => ['<=', $to]],
            'user_name' => ['LIKE', Rules::logUserPattern($usersId)],
        ];
        if ($filters['itemtype'] !== '') {
            $where['itemtype'] = $filters['itemtype'];
        }
        $actions = Rules::linkedActionCriteria($filters['action']);
        if ($actions !== null) {
            $where[] = $actions['in']
                ? ['linked_action' => $actions['values']]
                : ['NOT' => ['linked_action' => $actions['values']]];
        }

        return $where;
    }

    /**
     * Critères du journal des événements : connexions et prises d'identité qui citent l'identifiant.
     *
     * @param array{from: string, to: string, action: string} $filters
     * @return array<mixed>
     */
    public static function eventCriteria(string $login, array $filters): array
    {
        [$from, $to] = Rules::period($filters);
        $services = match ($filters['action']) {
            'login'       => ['login'],
            'impersonate' => ['Impersonate'],
            default       => ['login', 'Impersonate'],
        };

        return [
            'type'    => 'system',
            'service' => $services,
            ['date' => ['>=', $from]],
            ['date' => ['<=', $to]],
            'message' => ['REGEXP', Rules::eventLoginRegex($login)],
        ];
    }

    /**
     * Critères des téléchargements notés d'un compte.
     *
     * @param array{from: string, to: string} $filters
     * @return array<mixed>
     */
    public static function downloadCriteria(int $usersId, array $filters): array
    {
        [$from, $to] = Rules::period($filters);

        return [
            'users_id' => $usersId,
            ['date_access' => ['>=', $from]],
            ['date_access' => ['<=', $to]],
        ];
    }

    /**
     * Une page de chaque source demandée : total, lignes détaillées, lignes non détaillées.
     *
     * @param array{
     *     from: string, to: string, itemtype: string, action: string, pages: array<string, int>
     * } $filters
     * @return array<string, array{total: int, rows: list<array<string, mixed>>, hidden: int, page: int, pages: int}>
     */
    public static function pages(User $user, array $filters): array
    {
        $result = [];
        foreach (Rules::sources($filters['action'], $filters['itemtype']) as $source) {
            $page = $filters['pages'][$source] ?? 1;
            $read = self::read($source, $user, $filters, Rules::offset($page), Rules::PAGE_SIZE);
            $result[$source] = $read + ['page' => $page, 'pages' => Rules::pageCount($read['total'])];
        }

        return $result;
    }

    /**
     * Lit une source : total des lignes du filtre, puis la tranche demandée, chaque ligne détaillée
     * seulement si la personne qui consulte peut la lire.
     *
     * @param array{from: string, to: string, itemtype: string, action: string} $filters
     * @return array{total: int, rows: list<array<string, mixed>>, hidden: int}
     */
    public static function read(string $source, User $user, array $filters, int $offset, int $limit): array
    {
        global $DB;

        $usersId = (int) $user->getID();
        [$table, $where, $order, $present] = match ($source) {
            Rules::SOURCE_EVENTS => [
                self::EVENTS_TABLE,
                self::eventCriteria((string) $user->fields['name'], $filters),
                ['date DESC', self::NEWEST_ID],
                static fn (array $row): ?array => self::presentEvent($row, (string) $user->fields['name']),
            ],
            Rules::SOURCE_DOWNLOADS => [
                DocumentAccess::TABLE,
                self::downloadCriteria($usersId, $filters),
                ['date_access DESC', self::NEWEST_ID],
                static fn (array $row): ?array => self::presentDownload($row),
            ],
            default => [
                self::LOGS_TABLE,
                self::itemCriteria($usersId, $filters),
                ['date_mod DESC', self::NEWEST_ID],
                static fn (array $row): ?array => self::presentItem($row),
            ],
        };
        $total = (int) countElementsInTable($table, $where);
        $rows = [];
        $hidden = 0;
        if ($total > $offset) {
            foreach (
                $DB->request([
                    'FROM'  => $table,
                    'WHERE' => $where,
                    'ORDER' => $order,
                    'START' => $offset,
                    'LIMIT' => $limit,
                ]) as $row
            ) {
                $line = $present($row);
                if ($line === null) {
                    $hidden++;
                } else {
                    $rows[] = $line;
                }
            }
        }

        return ['total' => $total, 'rows' => $rows, 'hidden' => $hidden];
    }

    /**
     * Ligne de l'historique d'un élément, ou null si la personne qui consulte ne peut pas la lire.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    public static function presentItem(array $row): ?array
    {
        if (!Session::haveRight(self::LOGS_RIGHT, READ)) {
            return null;
        }
        $itemtype = (string) $row['itemtype'];
        $item = self::readableItem($itemtype, (int) $row['items_id']);
        if ($item === null) {
            return null;
        }
        $linkedAction = (int) $row['linked_action'];
        $category = Rules::categoryOf($linkedAction);

        return [
            'source'   => Rules::SOURCE_ITEMS,
            'date'     => (string) $row['date_mod'],
            'category' => $category,
            'action'   => self::actionLabel($linkedAction, (string) $row['itemtype_link']),
            'type'     => (string) $item::getTypeName(1),
            'name'     => (string) $item->getNameID(['forceid' => true]),
            'url'      => (string) $item::getFormURLWithID((int) $row['items_id']),
            'field'    => $linkedAction === 0 ? self::fieldLabel($itemtype, (int) $row['id_search_option']) : '',
            'old'      => (string) ($row['old_value'] ?? ''),
            'new'      => (string) ($row['new_value'] ?? ''),
            'account'  => (string) ($row['user_name'] ?? ''),
        ];
    }

    /**
     * Événement de connexion ou de prise d'identité, ou null sans le droit du cœur sur ce journal.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    public static function presentEvent(array $row, string $login): ?array
    {
        if (!Session::haveRight(self::EVENTS_RIGHT, READ)) {
            return null;
        }
        $kind = Rules::eventKind(
            (string) $row['service'],
            (string) $row['message'],
            $login,
            self::coreTemplates(['%1$s log in from IP %2$s']),
            self::coreTemplates([
                'Failed login for %1$s from IP %2$s',
                'Login for %1$s denied by authorization rules from IP %2$s',
            ])
        );

        return [
            'source'   => Rules::SOURCE_EVENTS,
            'date'     => (string) $row['date'],
            'category' => $kind === 'impersonate' ? 'impersonate' : 'login',
            'kind'     => $kind,
            'action'   => self::eventKindLabels()[$kind],
            'message'  => (string) ($row['message'] ?? ''),
        ];
    }

    /**
     * Téléchargement noté, ou null si la personne qui consulte ne peut pas lire le document.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    public static function presentDownload(array $row): ?array
    {
        $document = self::readableItem(Document::class, (int) $row['documents_id']);
        if (!$document instanceof Document) {
            return null;
        }
        $sourceType = (string) $row['itemtype'];
        $source = $sourceType !== '' && $sourceType !== Document::class && class_exists($sourceType)
            && is_a($sourceType, CommonGLPI::class, true)
            ? (string) $sourceType::getTypeName(1)
            : '';

        return [
            'source'   => Rules::SOURCE_DOWNLOADS,
            'date'     => (string) $row['date_access'],
            'category' => 'download',
            'action'   => __('Document downloaded', 'grcmanager'),
            'name'     => (string) $document->getNameID(['forceid' => true]),
            'url'      => (string) Document::getFormURLWithID((int) $row['documents_id']),
            'restricted_source' => $source,
        ];
    }

    /**
     * Types d'éléments présents dans l'historique du compte sur la période (filtre), avec leur
     * libellé. Lecture bornée par la période et limitée.
     *
     * @param array{from: string, to: string} $filters
     * @return array<string, string>
     */
    public static function itemtypes(int $usersId, array $filters): array
    {
        global $DB;

        $types = [];
        foreach (
            $DB->request([
                'SELECT'   => ['itemtype'],
                'DISTINCT' => true,
                'FROM'     => self::LOGS_TABLE,
                'WHERE'    => self::itemCriteria($usersId, ['itemtype' => '', 'action' => ''] + $filters),
                'LIMIT'    => 200,
            ]) as $row
        ) {
            $itemtype = (string) $row['itemtype'];
            if (class_exists($itemtype) && is_a($itemtype, CommonGLPI::class, true)) {
                $types[$itemtype] = (string) $itemtype::getTypeName(1);
            }
        }
        asort($types, SORT_NATURAL | SORT_FLAG_CASE);

        return $types;
    }

    /** @return array<string, string> */
    public static function actionLabels(): array
    {
        return [
            'create'      => __('Creation', 'grcmanager'),
            'update'      => __('Modification', 'grcmanager'),
            'delete'      => __('Deletion or trash', 'grcmanager'),
            'restore'     => __('Restoration', 'grcmanager'),
            'link'        => __('Link added or removed', 'grcmanager'),
            'other'       => __('Other action', 'grcmanager'),
            'login'       => __('Logins', 'grcmanager'),
            'impersonate' => __('Impersonation', 'grcmanager'),
            'download'    => __('Document downloads', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function eventKindLabels(): array
    {
        return [
            'login_success' => __('Successful login', 'grcmanager'),
            'login_failure' => __('Refused login', 'grcmanager'),
            'login'         => __('Login event', 'grcmanager'),
            'impersonate'   => __('Impersonation', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function sourceLabels(): array
    {
        return [
            Rules::SOURCE_ITEMS     => __('Actions on items', 'grcmanager'),
            Rules::SOURCE_EVENTS    => __('Logins and impersonations', 'grcmanager'),
            Rules::SOURCE_DOWNLOADS => __('Document downloads', 'grcmanager'),
        ];
    }

    /**
     * Paramètres d'adresse des filtres (pagination, retour après un envoi), sans valeur vide.
     *
     * @param array{
     *     users_id: int, from: string, to: string, itemtype: string, action: string, pages?: array<string, int>
     * } $filters
     * @param array<string, int> $pages
     * @return array<string, int|string>
     */
    public static function query(array $filters, array $pages = []): array
    {
        $query = [
            'users_id' => $filters['users_id'],
            'from'     => $filters['from'],
            'to'       => $filters['to'],
            'itemtype' => $filters['itemtype'],
            'action'   => $filters['action'],
        ];
        foreach ($pages as $source => $page) {
            $query['page_' . $source] = $page;
        }

        return array_filter($query, static fn (int|string $value): bool => $value !== '' && $value !== 0);
    }

    /**
     * Variables du gabarit de la vue.
     *
     * @param array{
     *     users_id: int, from: string, to: string, itemtype: string, action: string, pages: array<string, int>
     * } $filters
     * @return array<string, mixed>
     */
    public static function viewData(?User $user, array $filters): array
    {
        $results = $user === null ? [] : self::pages($user, $filters);
        $links = [];
        foreach ($results as $source => $result) {
            foreach (['previous' => $result['page'] - 1, 'next' => $result['page'] + 1] as $direction => $page) {
                $links[$source][$direction] = $page >= 1 && $page <= $result['pages']
                    ? self::getSearchURL() . '?' . http_build_query(self::query(
                        $filters,
                        [$source => $page] + array_diff_key($filters['pages'], [$source => true])
                    ))
                    : '';
            }
        }

        return [
            'action_url'   => self::getSearchURL(),
            'filters'      => $filters,
            'account'      => $user === null ? null : [
                'id'    => (int) $user->getID(),
                'login' => (string) $user->fields['name'],
                'name'  => (string) $user->getFriendlyName(),
            ],
            'results'      => $results,
            'links'        => $links,
            'itemtypes'    => $user === null ? [] : self::itemtypes((int) $user->getID(), $filters),
            'actions'      => self::actionLabels(),
            'sources'      => self::sourceLabels(),
            'can_logs'     => (bool) Session::haveRight(self::LOGS_RIGHT, READ),
            'can_events'   => (bool) Session::haveRight(self::EVENTS_RIGHT, READ),
            'incidents'    => $user === null ? [] : self::attachableIncidents(),
            'max_days'     => Rules::MAX_DAYS,
            'extract_max'  => Rules::EXTRACT_MAX,
            'csrf_token'   => Compat\Csrf::token(),
        ];
    }

    /**
     * Incidents de sécurité auxquels la personne qui consulte peut joindre un extrait (droit de
     * modifier l'incident), les plus récents d'abord.
     *
     * @return array<int, string>
     */
    public static function attachableIncidents(): array
    {
        global $DB;

        if (!class_exists(PluginGrcmanagerSecurityIncident::class) || !PluginGrcmanagerSecurityIncident::canUpdate()) {
            return [];
        }
        $table = PluginGrcmanagerSecurityIncident::getTable();
        $incidents = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'reference'],
                'FROM'   => $table,
                'WHERE'  => ['is_deleted' => 0] + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER'  => ['date_mod DESC', self::NEWEST_ID],
                'LIMIT'  => 100,
            ]) as $row
        ) {
            $incident = new PluginGrcmanagerSecurityIncident();
            if ($incident->can((int) $row['id'], UPDATE)) {
                $reference = (string) ($row['reference'] ?? '');
                $incidents[(int) $row['id']] = ($reference !== '' ? $reference : '#' . (int) $row['id'])
                    . ' - ' . (string) $row['name'];
            }
        }

        return $incidents;
    }

    /**
     * Élément lisible par la personne qui consulte, ou null (type inconnu, élément supprimé
     * définitivement, autre entité, pas de droit).
     */
    private static function readableItem(string $itemtype, int $itemsId): ?CommonDBTM
    {
        $key = $itemtype . ':' . $itemsId;
        if (!array_key_exists($key, self::$readable)) {
            $item = $itemsId > 0 && class_exists($itemtype) && is_a($itemtype, CommonDBTM::class, true)
                ? getItemForItemtype($itemtype)
                : null;
            self::$readable[$key] = $item instanceof CommonDBTM && $item->can($itemsId, READ) ? $item : null;
        }

        return self::$readable[$key];
    }

    private static function actionLabel(int $linkedAction, string $linkedItemtype): string
    {
        if ($linkedAction === 0) {
            return __('Field modified', 'grcmanager');
        }
        $label = (string) (Log::getLinkedActionLabel($linkedAction) ?? '');
        if ($label === '') {
            $label = self::actionLabels()[Rules::categoryOf($linkedAction)];
        }
        if ($linkedItemtype !== '' && class_exists($linkedItemtype) && is_a($linkedItemtype, CommonGLPI::class, true)) {
            $label .= ' (' . $linkedItemtype::getTypeName(1) . ')';
        }

        return $label;
    }

    private static function fieldLabel(string $itemtype, int $searchOption): string
    {
        if (!isset(self::$searchOptions[$itemtype])) {
            try {
                self::$searchOptions[$itemtype] = SearchOption::getOptionsForItemtype($itemtype);
            } catch (\Throwable) {
                self::$searchOptions[$itemtype] = [];
            }
        }
        $option = self::$searchOptions[$itemtype][$searchOption] ?? null;

        return is_array($option) ? (string) ($option['name'] ?? '') : '';
    }

    /**
     * Gabarits d'un message du cœur, en anglais et dans la langue de la session.
     *
     * @param list<string> $templates
     * @return list<string>
     */
    private static function coreTemplates(array $templates): array
    {
        $all = [];
        foreach ($templates as $template) {
            $all[] = $template;
            // Chaîne du cœur (domaine glpi), traduite dans la langue de la session.
            // phpcs:ignore
            $all[] = (string) __($template);
        }

        return array_values(array_unique($all));
    }
}
