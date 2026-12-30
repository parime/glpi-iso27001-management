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
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use Glpi\Plugin\Hooks;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Access\AccountActivityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Export\Csv;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use Html;
use Log;
use Plugin;
use PluginGrcmanagerSecurityIncident;
use Session;
use User;

/**
 * Issue #1823 : activité d'un compte dans GLPI, pour une enquête (incident de sécurité, compte
 * compromis, départ conflictuel) ou un audit de la journalisation (ISO/IEC 27001, A.8.15 et A.5.28).
 *
 * Sources, lues telles quelles, sans copie ni réécriture :
 * - l'historique natif des éléments (glpi_logs) : créations, modifications, mises à la corbeille,
 *   liens, y compris sous une identité prise ; le détail est celui que GLPI affiche lui-même
 *   (Log::getHistoryData()) ;
 * - le journal des événements du cœur (glpi_events) : connexions réussies, refusées, prises
 *   d'identité, seulement pour un profil qui a le droit natif de lire les journaux ;
 * - les téléchargements des documents restreints du plugin (DocumentAccess) et, si le réglage est
 *   actif, de tous les documents (DocumentDownload).
 *
 * Réservé au droit des registres sensibles, avec la lecture native des utilisateurs. Seuls les
 * éléments que la personne qui consulte peut lire sont détaillés, les autres sont comptés sans être
 * nommés. Chaque consultation, chaque export et chaque extrait joint à un incident est inscrit au
 * journal d'audit du plugin. Rien n'est modifié.
 */
class AccountActivity extends CommonGLPI
{
    public const RIGHTNAME = Installer::SENSITIVE_RIGHT;

    /** Droit natif de lecture des journaux (Administration > Journaux). */
    public const EVENTS_RIGHT = 'logs';

    /** Incidents proposés au plus dans « Joindre à l'incident ». */
    private const INCIDENT_CHOICES = 200;

    public static function getTypeName($nb = 0)
    {
        return __('Account activity', 'grcmanager');
    }

    public static function getMenuName()
    {
        return self::getTypeName();
    }

    public static function getIcon()
    {
        return 'ti ti-user-scan';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/accountactivity.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ) && (bool) Session::haveRight(User::$rightname, READ);
    }

    public static function canReadConnections(): bool
    {
        return (bool) Session::haveRight(self::EVENTS_RIGHT, READ);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getMenuName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function categories(): array
    {
        return [
            Rules::CREATE => [
                'label' => __('Creation', 'grcmanager'),
                'color' => 'green',
                'icon'  => 'ti-plus',
            ],
            Rules::UPDATE => [
                'label' => __('Modification', 'grcmanager'),
                'color' => 'blue',
                'icon'  => 'ti-pencil',
            ],
            Rules::TRASH => [
                'label' => __('Moved to the trash', 'grcmanager'),
                'color' => 'red',
                'icon'  => 'ti-trash',
            ],
            Rules::RESTORE => [
                'label' => __('Restoration', 'grcmanager'),
                'color' => 'teal',
                'icon'  => 'ti-restore',
            ],
            Rules::LINK_ADD => [
                'label' => __('Link or sub-item added', 'grcmanager'),
                'color' => 'cyan',
                'icon'  => 'ti-link',
            ],
            Rules::LINK_REMOVE => [
                'label' => __('Link or sub-item removed', 'grcmanager'),
                'color' => 'orange',
                'icon'  => 'ti-unlink',
            ],
            Rules::OTHER => [
                'label' => __('Other action', 'grcmanager'),
                'color' => 'secondary',
                'icon'  => 'ti-dots',
            ],
            Rules::LOGIN => [
                'label' => __('Successful login', 'grcmanager'),
                'color' => 'green',
                'icon'  => 'ti-login',
            ],
            Rules::LOGIN_FAILED => [
                'label' => __('Failed login', 'grcmanager'),
                'color' => 'red',
                'icon'  => 'ti-lock-x',
            ],
            Rules::LOGIN_DENIED => [
                'label' => __('Login denied by the rules', 'grcmanager'),
                'color' => 'red',
                'icon'  => 'ti-ban',
            ],
            Rules::IMPERSONATION => [
                'label' => __('Impersonation', 'grcmanager'),
                'color' => 'orange',
                'icon'  => 'ti-masks-theater',
            ],
            Rules::DOWNLOAD => [
                'label' => __('Document download', 'grcmanager'),
                'color' => 'purple',
                'icon'  => 'ti-download',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function roleLabels(): array
    {
        return [
            'impersonated' => __('Done by another person who took the identity of this account', 'grcmanager'),
            'impersonator' => __('Done by this account while impersonating another account', 'grcmanager'),
        ];
    }

    /**
     * Compte choisi, s'il existe et si la personne qui consulte peut le lire (entités).
     *
     * @return array{id: int, login: string, name: string}|null
     */
    public static function account(int $usersId): ?array
    {
        $user = new User();
        if ($usersId <= 0 || !self::canRead($user, $usersId)) {
            return null;
        }

        return [
            'id'    => $usersId,
            'login' => (string) $user->fields['name'],
            'name'  => formatUserName(
                $usersId,
                (string) $user->fields['name'],
                (string) $user->fields['realname'],
                (string) $user->fields['firstname']
            ),
        ];
    }

    /**
     * Activité du compte sur la période, filtrée, du plus récent au plus ancien.
     *
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     * @param array{id: int, login: string, name: string} $account
     * @return array{
     *     entries: list<array<string, mixed>>, hidden: int, truncated: bool,
     *     counts: array<string, int>, connections_allowed: bool, types: array<string, string>
     * }
     */
    public static function collect(array $filters, array $account): array
    {
        $visibility = [];
        $hidden = 0;
        $truncated = false;
        $entries = [];

        if (Rules::wantsHistory($filters['action'])) {
            [$rows, $more] = self::historyEntries($filters, $account['id'], $visibility, $hidden);
            $entries = array_merge($entries, $rows);
            $truncated = $more;
        }
        $connectionsAllowed = self::canReadConnections();
        if ($connectionsAllowed && $filters['itemtype'] === '' && Rules::wantsEvents($filters['action'])) {
            [$rows, $more] = self::eventEntries($filters, $account['login']);
            $entries = array_merge($entries, $rows);
            $truncated = $truncated || $more;
        }
        if (
            Rules::wantsDownloads($filters['action'])
            && in_array($filters['itemtype'], ['', Document::class], true)
        ) {
            [$rows, $more] = self::downloadEntries($filters, $account['id'], $visibility, $hidden);
            $entries = array_merge($entries, $rows);
            $truncated = $truncated || $more;
        }

        $entries = Rules::sortEntries($entries);
        if (count($entries) > Rules::MAX_ROWS) {
            $entries = array_slice($entries, 0, Rules::MAX_ROWS);
            $truncated = true;
        }
        $counts = [];
        foreach ($entries as $entry) {
            $counts[$entry['category']] = ($counts[$entry['category']] ?? 0) + 1;
        }

        return [
            'entries'             => $entries,
            'hidden'              => $hidden,
            'truncated'           => $truncated,
            'counts'              => $counts,
            'connections_allowed' => $connectionsAllowed,
            'types'               => self::itemtypes($filters, $account['id']),
        ];
    }

    /**
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     * @return array<int|string, mixed>
     */
    private static function historyCriteria(array $filters, int $usersId, bool $withTypeAndAction): array
    {
        // « Nom (id) » : l'identifiant, entier, est le seul élément variable du motif.
        $where = [
            'user_name' => ['LIKE', '%(' . $usersId . ')%'],
            ['date_mod' => ['>=', $filters['from'] . ' 00:00:00']],
            ['date_mod' => ['<=', $filters['to'] . ' 23:59:59']],
        ];
        if (!$withTypeAndAction) {
            return $where;
        }
        if ($filters['itemtype'] !== '') {
            $where['itemtype'] = $filters['itemtype'];
        }
        if ($filters['action'] !== '') {
            $actions = Rules::linkedActionsOf($filters['action']);
            if ($actions === null) {
                $where[] = ['NOT' => ['linked_action' => Rules::knownLinkedActions()]];
            } else {
                $where['linked_action'] = $actions === [] ? [-1] : $actions;
            }
        }

        return $where;
    }

    /**
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     * @param array<string, array{
     *     readable: bool, label: string, url: string, type: string, item: ?CommonDBTM
     * }> $visibility
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private static function historyEntries(array $filters, int $usersId, array &$visibility, int &$hidden): array
    {
        global $DB;

        $rows = iterator_to_array($DB->request([
            'SELECT' => ['id', 'itemtype', 'items_id', 'linked_action', 'user_name', 'date_mod'],
            'FROM'   => 'glpi_logs',
            'WHERE'  => self::historyCriteria($filters, $usersId, true),
            'ORDER'  => 'id DESC',
            'LIMIT'  => Rules::MAX_ROWS + 1,
        ]), false);
        $more = count($rows) > Rules::MAX_ROWS;
        $rows = array_slice($rows, 0, Rules::MAX_ROWS);

        // Lignes retenues, regroupées par élément pour lire leur détail en une fois.
        $byItem = [];
        $kept = [];
        foreach ($rows as $row) {
            $role = Rules::roleInUserName((string) $row['user_name'], $usersId);
            if ($role === null) {
                continue;
            }
            $key = $row['itemtype'] . ':' . $row['items_id'];
            $info = $visibility[$key] ??= self::itemInfo((string) $row['itemtype'], (int) $row['items_id']);
            if (!$info['readable']) {
                $hidden++;
                continue;
            }
            $byItem[$key][] = (int) $row['id'];
            $kept[] = $row + ['role' => $role, 'key' => $key];
        }

        $details = [];
        foreach ($byItem as $key => $ids) {
            $item = $visibility[$key]['item'];
            if ($item === null) {
                continue;
            }
            foreach (Log::getHistoryData($item, 0, 0, ['id' => $ids]) as $data) {
                $field = Rules::plainText((string) ($data['field'] ?? ''));
                $change = Rules::plainText((string) ($data['change'] ?? ''));
                $details[(int) $data['id']] = trim($field . ($field !== '' && $change !== '' ? ' : ' : '') . $change);
            }
        }

        $entries = [];
        foreach ($kept as $row) {
            $info = $visibility[$row['key']];
            $entries[] = [
                'date'      => (string) $row['date_mod'],
                'source'    => Rules::SOURCE_HISTORY,
                'id'        => (int) $row['id'],
                'category'  => Rules::historyCategory((int) $row['linked_action']),
                'type'      => $info['type'],
                'item'      => $info['label'],
                'url'       => $info['url'],
                'detail'    => $details[(int) $row['id']] ?? '',
                'ip'        => '',
                'role'      => $row['role'] === 'self' ? '' : $row['role'],
                'author'    => $row['role'] === 'self' ? '' : (string) $row['user_name'],
            ];
        }

        return [$entries, $more];
    }

    /**
     * Formats des messages de connexion du cœur, en anglais et dans la langue de la session : le
     * message est écrit dans la langue active au moment de la connexion.
     *
     * @return array<string, list<string>>
     */
    private static function loginFormats(): array
    {
        $formats = [
            Rules::LOGIN        => ['%1$s log in from IP %2$s', __('%1$s log in from IP %2$s')],
            Rules::LOGIN_FAILED => ['Failed login for %1$s from IP %2$s', __('Failed login for %1$s from IP %2$s')],
            Rules::LOGIN_DENIED => [
                'Login for %1$s denied by authorization rules from IP %2$s',
                __('Login for %1$s denied by authorization rules from IP %2$s'),
            ],
        ];

        return array_map(static fn (array $list): array => array_values(array_unique($list)), $formats);
    }

    /**
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private static function eventEntries(array $filters, string $login): array
    {
        global $DB;

        if ($login === '') {
            return [[], false];
        }
        $rows = iterator_to_array($DB->request([
            'SELECT' => ['id', 'date', 'service', 'message'],
            'FROM'   => 'glpi_events',
            'WHERE'  => [
                'type'    => 'system',
                'service' => ['login', 'Impersonate'],
                // Jokers de LIKE neutralisés ; le mot exact est vérifié ensuite (mentionsLogin()).
                'message' => ['LIKE', '%' . addcslashes($login, '%_\\') . '%'],
                ['date' => ['>=', $filters['from'] . ' 00:00:00']],
                ['date' => ['<=', $filters['to'] . ' 23:59:59']],
            ],
            'ORDER'  => 'id DESC',
            'LIMIT'  => Rules::MAX_ROWS + 1,
        ]), false);
        $more = count($rows) > Rules::MAX_ROWS;
        $formats = self::loginFormats();
        $entries = [];
        foreach (array_slice($rows, 0, Rules::MAX_ROWS) as $row) {
            $message = (string) $row['message'];
            if (!Rules::mentionsLogin($message, $login)) {
                continue;
            }
            $category = Rules::eventCategory((string) $row['service'], $message, $formats);
            if ($filters['action'] !== '' && $filters['action'] !== $category) {
                continue;
            }
            $entries[] = [
                'date'     => (string) $row['date'],
                'source'   => Rules::SOURCE_EVENT,
                'id'       => (int) $row['id'],
                'category' => $category,
                'type'     => '',
                'item'     => '',
                'url'      => '',
                'detail'   => $message,
                'ip'       => Rules::ipOf($message),
                'role'     => '',
                'author'   => '',
            ];
        }

        return [$entries, $more];
    }

    /**
     * Téléchargements des documents restreints (toujours notés) et des autres documents (journal
     * facultatif).
     *
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     * @param array<string, array{
     *     readable: bool, label: string, url: string, type: string, item: ?CommonDBTM
     * }> $visibility
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private static function downloadEntries(array $filters, int $usersId, array &$visibility, int &$hidden): array
    {
        global $DB;

        $sources = [
            [DocumentAccess::TABLE, 'date_access', null],
            [DocumentDownload::getTable(), 'date_download', 'ip'],
        ];
        $entries = [];
        $more = false;
        foreach ($sources as [$table, $dateField, $ipField]) {
            if (!$DB->tableExists($table)) {
                continue;
            }
            $rows = iterator_to_array($DB->request([
                'SELECT' => array_values(array_filter(['id', 'documents_id', $dateField, $ipField])),
                'FROM'   => $table,
                'WHERE'  => [
                    'users_id' => $usersId,
                    [$dateField => ['>=', $filters['from'] . ' 00:00:00']],
                    [$dateField => ['<=', $filters['to'] . ' 23:59:59']],
                ],
                'ORDER'  => 'id DESC',
                'LIMIT'  => Rules::MAX_ROWS + 1,
            ]), false);
            $more = $more || count($rows) > Rules::MAX_ROWS;
            foreach (array_slice($rows, 0, Rules::MAX_ROWS) as $row) {
                $key = Document::class . ':' . $row['documents_id'];
                $info = $visibility[$key] ??= self::itemInfo(Document::class, (int) $row['documents_id']);
                if (!$info['readable']) {
                    $hidden++;
                    continue;
                }
                $entries[] = [
                    'date'     => (string) $row[$dateField],
                    'source'   => Rules::SOURCE_DOWNLOAD,
                    'id'       => (int) $row['id'] * 2 + ($ipField === null ? 0 : 1),
                    'category' => Rules::DOWNLOAD,
                    'type'     => $info['type'],
                    'item'     => $info['label'],
                    'url'      => $info['url'],
                    'detail'   => $ipField === null ? __('Restricted document', 'grcmanager') : '',
                    'ip'       => $ipField === null ? '' : (string) $row[$ipField],
                    'role'     => '',
                    'author'   => '',
                ];
            }
        }

        return [$entries, $more];
    }

    /**
     * Ce que la personne qui consulte peut savoir d'un élément : nom et lien s'il le lit ; type et
     * numéro d'un élément supprimé définitivement, s'il lit ce type ; rien sinon (compté seulement).
     *
     * @return array{readable: bool, label: string, url: string, type: string, item: ?CommonDBTM}
     */
    private static function itemInfo(string $itemtype, int $itemsId): array
    {
        $hiddenInfo = ['readable' => false, 'label' => '', 'url' => '', 'type' => '', 'item' => null];
        if (!is_a($itemtype, CommonDBTM::class, true)) {
            return $hiddenInfo;
        }
        $item = getItemForItemtype($itemtype);
        if (!$item instanceof CommonDBTM) {
            return $hiddenInfo;
        }
        $type = (string) $item::getTypeName(1);
        if (!$item->getFromDB($itemsId)) {
            return (bool) $item::canView()
                ? [
                    'readable' => true,
                    'label'    => sprintf(__('#%d (deleted)', 'grcmanager'), $itemsId),
                    'url'      => '',
                    'type'     => $type,
                    'item'     => null,
                ]
                : $hiddenInfo;
        }
        if (!self::canRead($item, $itemsId)) {
            return $hiddenInfo;
        }
        $name = trim((string) $item->getName());

        return [
            'readable' => true,
            'label'    => $name !== '' && $name !== NOT_AVAILABLE ? $name : sprintf('#%d', $itemsId),
            'url'      => (string) $item->getLinkURL(),
            'type'     => $type,
            'item'     => $item,
        ];
    }

    /**
     * Lecture d'un élément comme CommonDBTM::can(READ) : contrôle des plugins (Hooks::ITEM_CAN, par
     * exemple les documents restreints), droit sur le type et droit sur l'élément (entités). Sans la
     * réauthentification de GLPI 12, qui protège l'ouverture de la fiche d'un utilisateur : ici seul
     * son nom est montré, à une personne qui a déjà le droit des registres sensibles.
     */
    private static function canRead(CommonDBTM $item, int $itemsId): bool
    {
        if (!$item->getFromDB($itemsId)) {
            return false;
        }
        $allowed = self::rightAfterPlugins($item, READ) === READ;

        // Droit du type vérifié sur la même ligne, sans réauthentification (voir ci-dessus).
        // nosemgrep: glpi-item-method-without-can, glpi-item-right-without-can, glpi-visibility-from-canviewitem-only
        return $allowed && (bool) $item::canView() && (bool) $item->canViewItem();
    }

    /**
     * Droit laissé par les plugins (Hooks::ITEM_CAN) sur un élément : un plugin peut le retirer, par
     * exemple sur un document restreint.
     */
    private static function rightAfterPlugins(CommonDBTM $item, int $right): mixed
    {
        $item->right = $right;
        Plugin::doHook(Hooks::ITEM_CAN, $item);
        $granted = $item->right;
        $item->right = null;

        return $granted;
    }

    /**
     * Types d'éléments touchés par le compte sur la période (filtre « Type d'élément »), limités aux
     * types que la personne qui consulte peut lire.
     *
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     * @return array<string, string>
     */
    private static function itemtypes(array $filters, int $usersId): array
    {
        global $DB;

        $types = [];
        foreach (
            $DB->request([
                'SELECT'  => ['itemtype'],
                'DISTINCT' => true,
                'FROM'    => 'glpi_logs',
                'WHERE'   => self::historyCriteria($filters, $usersId, false),
                'LIMIT'   => 200,
            ]) as $row
        ) {
            $itemtype = (string) $row['itemtype'];
            if (is_a($itemtype, CommonDBTM::class, true) && (bool) $itemtype::canView()) {
                $types[$itemtype] = (string) $itemtype::getTypeName(1);
            }
        }
        if ((bool) Document::canView()) {
            $types[Document::class] = (string) Document::getTypeName(1);
        }
        // Deux types au même nom (plusieurs sortes de règles, de gabarits...) : le nom de la classe
        // les distingue.
        $counts = array_count_values($types);
        foreach ($types as $itemtype => $label) {
            if ($counts[$label] > 1) {
                $types[$itemtype] = $label . ' (' . substr((string) strrchr('\\' . $itemtype, '\\'), 1) . ')';
            }
        }
        asort($types, SORT_NATURAL | SORT_FLAG_CASE);

        return $types;
    }

    /**
     * @return list<string>
     */
    public static function csvHeaders(): array
    {
        return [
            __('Date', 'grcmanager'),
            __('Action', 'grcmanager'),
            __('Item type', 'grcmanager'),
            __('Item', 'grcmanager'),
            __('Detail', 'grcmanager'),
            __('IP address', 'grcmanager'),
            __('Identity', 'grcmanager'),
        ];
    }

    /**
     * @param array<string, mixed> $entry
     * @return list<string>
     */
    public static function csvRow(array $entry): array
    {
        $categories = self::categories();
        $roles = self::roleLabels();

        return [
            (string) $entry['date'],
            $categories[$entry['category']]['label'] ?? (string) $entry['category'],
            (string) $entry['type'],
            (string) $entry['item'],
            (string) $entry['detail'],
            (string) $entry['ip'],
            $entry['role'] === '' ? '' : ($roles[$entry['role']] ?? '') . ' (' . $entry['author'] . ')',
        ];
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    public static function csv(array $entries): string
    {
        $out = fopen('php://temp', 'w+');
        if ($out === false) {
            return '';
        }
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, Csv::neutralizeRow(self::csvHeaders()), ';', '"', '');
        foreach ($entries as $entry) {
            fputcsv($out, Csv::neutralizeRow(self::csvRow($entry)), ';', '"', '');
        }
        rewind($out);
        $content = (string) stream_get_contents($out);
        fclose($out);

        return $content;
    }

    /**
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     * @param array{id: int, login: string, name: string} $account
     * @param array{
     *     entries: list<array<string, mixed>>, hidden: int, truncated: bool,
     *     counts: array<string, int>, connections_allowed: bool, types: array<string, string>
     * } $result
     */
    public static function pdf(array $filters, array $account, array $result, string $fingerprint): string
    {
        $categories = self::categories();

        return PdfRenderer::renderHtmlToPdf(TemplateRenderer::getInstance()->render(
            '@grcmanager/pdf/account_activity.html.twig',
            [
                'report_title'       => sprintf(__('Account activity: %s', 'grcmanager'), $account['name']),
                'generated_at_label' => sprintf(
                    __('Generated on %1$s by %2$s', 'grcmanager'),
                    Html::convDateTime(date('Y-m-d H:i:s')),
                    getUserName((int) Session::getLoginUserID())
                ),
                'account'            => $account,
                'filters'            => $filters,
                'type_label'         => $filters['itemtype'] === ''
                    ? ''
                    : ($result['types'][$filters['itemtype']] ?? $filters['itemtype']),
                'action_label'       => $categories[$filters['action']]['label'] ?? '',
                'result'             => $result,
                'categories'         => $categories,
                'roles'              => self::roleLabels(),
                'fingerprint'        => $fingerprint,
            ]
        ), 'landscape');
    }

    /**
     * Nom de fichier de l'extrait, sans extension.
     *
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     * @param array{id: int, login: string, name: string} $account
     */
    public static function fileBase(array $filters, array $account): string
    {
        return sprintf('activite-compte-%d-%s-%s', $account['id'], $filters['from'], $filters['to']);
    }

    /**
     * Incidents ouverts que la personne peut modifier (« Joindre à l'incident »), du plus récent au
     * plus ancien. Vide si le module des incidents est désactivé ou sans droit de modification.
     *
     * @return array<int, string>
     */
    public static function incidentChoices(): array
    {
        global $DB;

        if (
            !(bool) SecurityIncidentModuleConfig::load()['securityincident_enabled']
            || !(bool) Session::haveRight(PluginGrcmanagerSecurityIncident::RIGHTNAME, UPDATE)
        ) {
            return [];
        }
        $table = PluginGrcmanagerSecurityIncident::getTable();
        $choices = [];
        $incident = new PluginGrcmanagerSecurityIncident();
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'reference'],
                'FROM'   => $table,
                'WHERE'  => [
                    'is_deleted' => 0,
                    'NOT'        => ['status' => PluginGrcmanagerSecurityIncident::getClosedStatusArray()],
                ] + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER'  => 'id DESC',
                'LIMIT'  => self::INCIDENT_CHOICES,
            ]) as $row
        ) {
            if ($incident->can((int) $row['id'], UPDATE)) {
                $reference = trim((string) $row['reference']);
                $choices[(int) $row['id']] = ($reference !== '' ? $reference : '#' . $row['id']) . ' - ' . $row['name'];
            }
        }

        return $choices;
    }

    /**
     * Joint l'extrait figé (CSV et PDF portant l'empreinte du CSV) à l'incident : les deux documents
     * sont scellés au registre des preuves (SecurityIncidentEvidence, empreinte SHA-256) et réservés
     * aux lecteurs de l'incident. Renvoie le nombre de documents joints.
     *
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     * @param array{id: int, login: string, name: string} $account
     */
    public static function attachToIncident(int $incidentId, array $filters, array $account): int
    {
        $incident = new PluginGrcmanagerSecurityIncident();
        if (!array_key_exists($incidentId, self::incidentChoices()) || !$incident->getFromDB($incidentId)) {
            return 0;
        }
        $result = self::collect($filters, $account);
        $csv = self::csv($result['entries']);
        $fingerprint = Rules::fingerprint($csv);
        $base = self::fileBase($filters, $account) . '-' . date('Ymd-His');
        $title = sprintf(
            __('Account activity of %1$s from %2$s to %3$s', 'grcmanager'),
            $account['name'],
            Html::convDate($filters['from']),
            Html::convDate($filters['to'])
        );
        $files = [
            $base . '.csv' => [$csv, $title . ' (CSV)'],
            $base . '.pdf' => [self::pdf($filters, $account, $result, $fingerprint), $title . ' (PDF)'],
        ];
        $attached = 0;
        foreach ($files as $fileName => [$content, $name]) {
            if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $content) === false) {
                continue;
            }
            // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
            $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
            $documentsId = (int) (new Document())->add([
                'name'          => $name,
                'entities_id'   => (int) $incident->fields['entities_id'],
                'is_recursive'  => 0,
                '_filename'     => [$fileName],
                '_tag_filename' => [$fileName],
            ]);
            $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;
            if ($documentsId <= 0) {
                continue;
            }
            // Inscrit et scellé au registre des preuves par SecurityIncidentEvidence::onDocumentLinked().
            (new Document_Item())->add([
                'documents_id' => $documentsId,
                'itemtype'     => PluginGrcmanagerSecurityIncident::class,
                'items_id'     => $incidentId,
            ]);
            RestrictedDocument::register($documentsId, $incident);
            $attached++;
        }
        AuditLog::record('export', self::class, $account['id'], $incidentId, 'success', [
            'filters'     => array_filter($filters),
            'entries'     => count($result['entries']),
            'hidden'      => $result['hidden'],
            'csv_sha256'  => $fingerprint,
            'documents'   => $attached,
        ]);

        return $attached;
    }

    /**
     * Inscrit la consultation (ou l'export) de l'activité d'un compte au journal d'audit du plugin.
     *
     * @param array{users_id: int, from: string, to: string, itemtype: string, action: string} $filters
     */
    public static function recordConsultation(string $action, array $filters, string $result = 'success'): void
    {
        AuditLog::record($action, self::class, $filters['users_id'], 0, $result, ['filters' => array_filter($filters)]);
    }
}
