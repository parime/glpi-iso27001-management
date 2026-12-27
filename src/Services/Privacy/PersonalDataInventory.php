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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

use Change;
use CommonDBTM;
use CommonITILActor;
use Document;
use Glpi\RichText\RichText;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\DataSubjectExecutionTables;
use Group;
use ITILFollowup;
use KnowbaseItem;
use Plugin;
use Problem;
use Profile;
use Reminder;
use Reservation;
use Ticket;
use User;
use UserEmail;

/**
 * Issue #1824 : inventaire des données d'une personne dans GLPI (droit d'accès, RGPD article 15, et
 * préalable à l'effacement). Pour chaque catégorie : un libellé, un compteur, un lien et, pour l'export,
 * les lignes elles-mêmes (plafonnées).
 *
 * Les données rattachées à une entité ne sont comptées que dans les entités de la session : un
 * gestionnaire limité à une entité ne voit rien d'une autre. Les données sans entité (fiche, adresses,
 * historique, notes personnelles) sont celles de la personne elle-même, dont l'accès a été vérifié
 * avant (droit de lire son compte).
 *
 * Lecture seule : rien n'est modifié ici. Requêtes par le constructeur de requêtes de GLPI.
 */
final class PersonalDataInventory
{
    /** Lignes au plus par catégorie dans l'export. */
    public const EXPORT_LIMIT = 1000;

    public const GROUP_GLPI = 'glpi';

    public const GROUP_GRC = 'grc';

    /** Tables du plugin propres à la demande elle-même, jamais comptées comme données de la personne. */
    private const OWN_TABLES = [
        'glpi_plugin_grcmanager_datasubjectrequests',
        DataSubjectExecutionTables::SUBJECTS,
        DataSubjectExecutionTables::EXECUTIONS,
    ];

    /**
     * Catégories, avec compteur. Les lignes ne sont lues que si $withRows est vrai (export).
     *
     * @return list<array{key: string, label: string, icon: string, group: string, url: string, count: int,
     *     rows: list<array<string, mixed>>, truncated: bool}>
     */
    public static function collect(int $usersId, bool $withRows = false): array
    {
        global $DB;

        $result = [];
        foreach (self::definitions($usersId) as $definition) {
            $count = (int) ($DB->request($definition['request'] + ['COUNT' => 'cpt'])->current()['cpt'] ?? 0);
            $rows = [];
            if ($withRows && $count > 0) {
                foreach (
                    $DB->request($definition['request'] + [
                        'SELECT' => $definition['select'],
                        'ORDER'  => $definition['order'],
                        'LIMIT'  => self::EXPORT_LIMIT,
                    ]) as $row
                ) {
                    $rows[] = self::cleanRow($definition['key'], $row);
                }
            }
            $result[] = [
                'key'       => $definition['key'],
                'label'     => $definition['label'],
                'icon'      => $definition['icon'],
                'group'     => $definition['group'],
                'url'       => $definition['url'],
                'count'     => $count,
                'rows'      => $rows,
                'truncated' => $count > count($rows) && $withRows,
            ];
        }

        return $result;
    }

    /**
     * Catégories non vides seulement, rangées par groupe (GLPI, puis plugin GRC).
     *
     * @param list<array<string, mixed>> $categories
     * @return array<string, list<array<string, mixed>>>
     */
    public static function grouped(array $categories): array
    {
        $groups = [self::GROUP_GLPI => [], self::GROUP_GRC => []];
        foreach ($categories as $category) {
            if ((int) $category['count'] > 0) {
                $groups[(string) $category['group']][] = $category;
            }
        }

        return $groups;
    }

    /**
     * @return list<array{key: string, label: string, icon: string, group: string, url: string,
     *     request: array<string, mixed>, select: list<string>, order: string}>
     */
    private static function definitions(int $usersId): array
    {
        global $DB;

        $userUrl = User::getFormURLWithID($usersId);
        $definitions = [];
        // Une catégorie : clé, libellé, icône, lien, requête (FROM, jointure, WHERE), colonnes et tri de
        // l'export, groupe. Ignorée si sa table n'existe pas dans cette version de GLPI.
        $add = static function (array $category) use (&$definitions, $DB): void {
            if (!$DB->tableExists((string) $category['request']['FROM'])) {
                return;
            }
            $definitions[] = $category + ['group' => self::GROUP_GLPI, 'order' => 'id'];
        };
        $join = static fn(string $from, string $fromKey, string $to): array => [
            $to => ['ON' => [$from => $fromKey, $to => 'id']],
        ];

        $add([
            'key' => 'account', 'label' => User::getTypeName(1), 'icon' => 'ti ti-user', 'url' => $userUrl,
            'request' => ['FROM' => 'glpi_users', 'WHERE' => ['id' => $usersId]],
            'select' => ['glpi_users.*'],
        ]);
        $add([
            'key' => 'emails', 'label' => UserEmail::getTypeName(2), 'icon' => 'ti ti-mail', 'url' => $userUrl,
            'request' => ['FROM' => 'glpi_useremails', 'WHERE' => ['users_id' => $usersId]],
            'select' => ['id', 'email', 'is_default'],
        ]);
        $add([
            'key' => 'groups', 'label' => Group::getTypeName(2), 'icon' => 'ti ti-users-group',
            'url' => $userUrl . '&forcetab=Group_User$1',
            'request' => [
                'FROM'       => 'glpi_groups_users',
                'INNER JOIN' => $join('glpi_groups_users', 'groups_id', 'glpi_groups'),
                'WHERE'      => array_merge(['glpi_groups_users.users_id' => $usersId], self::entity('glpi_groups')),
            ],
            'select' => ['glpi_groups_users.id AS id', 'glpi_groups.completename AS name'],
            'order'  => 'glpi_groups.completename',
        ]);
        $add([
            'key' => 'profiles', 'label' => Profile::getTypeName(2), 'icon' => 'ti ti-id-badge-2',
            'url' => $userUrl . '&forcetab=Profile_User$1',
            'request' => [
                'FROM'       => 'glpi_profiles_users',
                'INNER JOIN' => $join('glpi_profiles_users', 'profiles_id', 'glpi_profiles'),
                'WHERE'      => array_merge(
                    ['glpi_profiles_users.users_id' => $usersId],
                    self::entity('glpi_profiles_users')
                ),
            ],
            'select' => [
                'glpi_profiles_users.id AS id', 'glpi_profiles.name AS name',
                'glpi_profiles_users.entities_id AS entities_id',
            ],
            'order'  => 'glpi_profiles_users.id',
        ]);

        $roles = [
            CommonITILActor::REQUESTER => [__('Requester'), 4, 'ti ti-user-question'],
            CommonITILActor::ASSIGN    => [__('Assigned to'), 5, 'ti ti-user-check'],
            CommonITILActor::OBSERVER  => [__('Observer'), 66, 'ti ti-eye'],
        ];
        foreach (self::itilTypes() as $itil => [$table, $linkTable, $fk, $taskTable]) {
            $typeName = $itil::getTypeName(2);
            $label = static fn(string $what): string => sprintf(__('%1$s: %2$s'), $typeName, $what);
            foreach ($roles as $role => [$roleLabel, $searchField, $icon]) {
                $add([
                    'key' => $table . '_' . $role, 'label' => $label($roleLabel), 'icon' => $icon,
                    'url' => self::searchUrl($itil, $searchField, $usersId),
                    'request' => [
                        'FROM'       => $linkTable,
                        'INNER JOIN' => $join($linkTable, $fk, $table),
                        'WHERE'      => array_merge(
                            [$linkTable . '.users_id' => $usersId, $linkTable . '.type' => $role],
                            self::entity($table)
                        ),
                    ],
                    'select' => [
                        "$table.id AS id", "$table.name AS name", "$table.date AS date", "$table.status AS status",
                    ],
                    'order'  => "$table.id",
                ]);
            }
            $add([
                'key' => $table . '_writer', 'label' => $label(__('Writer')), 'icon' => 'ti ti-pencil',
                'url' => self::searchUrl($itil, 22, $usersId),
                'request' => [
                    'FROM'  => $table,
                    'WHERE' => array_merge(['users_id_recipient' => $usersId], self::entity($table)),
                ],
                'select' => ['id', 'name', 'date'],
            ]);
            $add([
                'key' => $table . '_followups', 'label' => $label(ITILFollowup::getTypeName(2)),
                'icon' => 'ti ti-message', 'url' => $userUrl,
                'request' => [
                    'FROM'       => 'glpi_itilfollowups',
                    'INNER JOIN' => [
                        $table => [
                            'ON' => [
                                'glpi_itilfollowups' => 'items_id',
                                $table               => 'id',
                                ['AND' => ['glpi_itilfollowups.itemtype' => $itil]],
                            ],
                        ],
                    ],
                    'WHERE'      => array_merge(['glpi_itilfollowups.users_id' => $usersId], self::entity($table)),
                ],
                'select' => [
                    'glpi_itilfollowups.id AS id', 'glpi_itilfollowups.items_id AS item',
                    'glpi_itilfollowups.date AS date', 'glpi_itilfollowups.content AS content',
                ],
                'order'  => 'glpi_itilfollowups.id',
            ]);
            $taskType = (string) getItemTypeForTable($taskTable);
            $taskLabel = $taskType !== '' && class_exists($taskType)
                ? $taskType::getTypeName(2) : _n('Task', 'Tasks', 2);
            $add([
                'key' => $taskTable,
                'label' => $label($taskLabel),
                'icon' => 'ti ti-checkbox', 'url' => $userUrl,
                'request' => [
                    'FROM'       => $taskTable,
                    'INNER JOIN' => $join($taskTable, $fk, $table),
                    'WHERE'      => array_merge([
                        'OR' => [$taskTable . '.users_id' => $usersId, $taskTable . '.users_id_tech' => $usersId],
                    ], self::entity($table)),
                ],
                'select' => [
                    "$taskTable.id AS id", "$taskTable.$fk AS item", "$taskTable.date AS date",
                    "$taskTable.content AS content",
                ],
                'order'  => "$taskTable.id",
            ]);
        }

        $add([
            'key' => 'documents', 'label' => Document::getTypeName(2), 'icon' => 'ti ti-files', 'url' => $userUrl,
            'request' => [
                'FROM'  => 'glpi_documents',
                'WHERE' => array_merge(['users_id' => $usersId], self::entity('glpi_documents')),
            ],
            'select' => ['id', 'name', 'filename', 'date_creation AS date'],
        ]);

        foreach (self::assetTypes() as $assetType => $table) {
            $where = ['users_id' => $usersId];
            if ($DB->fieldExists($table, 'is_template')) {
                $where['is_template'] = 0;
            }
            $select = ['id'];
            foreach (['name', 'serial', 'otherserial'] as $field) {
                if ($DB->fieldExists($table, $field)) {
                    $select[] = $field;
                }
            }
            $add([
                'key' => 'asset_' . $table, 'label' => $assetType::getTypeName(2),
                'icon' => $assetType::getIcon() ?: 'ti ti-device-desktop', 'url' => $userUrl . '&forcetab=User$1',
                'request' => ['FROM' => $table, 'WHERE' => array_merge($where, self::entity($table))],
                'select' => $select,
            ]);
        }

        $add([
            'key' => 'reservations', 'label' => Reservation::getTypeName(2), 'icon' => 'ti ti-calendar-event',
            'url' => $userUrl . '&forcetab=Reservation$1',
            'request' => [
                'FROM'       => 'glpi_reservations',
                'INNER JOIN' => $join('glpi_reservations', 'reservationitems_id', 'glpi_reservationitems'),
                'WHERE'      => array_merge(
                    ['glpi_reservations.users_id' => $usersId],
                    self::entity('glpi_reservationitems')
                ),
            ],
            'select' => [
                'glpi_reservations.id AS id', 'glpi_reservationitems.itemtype AS itemtype',
                'glpi_reservationitems.items_id AS items_id', 'glpi_reservations.begin AS begin',
                'glpi_reservations.end AS end',
            ],
            'order'  => 'glpi_reservations.id',
        ]);
        $add([
            'key' => 'reminders', 'label' => Reminder::getTypeName(2), 'icon' => 'ti ti-note', 'url' => $userUrl,
            'request' => ['FROM' => 'glpi_reminders', 'WHERE' => ['users_id' => $usersId]],
            'select' => ['id', 'name', 'date'],
        ]);
        $add([
            'key' => 'knowbase', 'label' => KnowbaseItem::getTypeName(2), 'icon' => 'ti ti-lifebuoy', 'url' => $userUrl,
            'request' => ['FROM' => 'glpi_knowbaseitems', 'WHERE' => ['users_id' => $usersId]],
            'select' => ['id', 'name', 'date_creation AS date'],
        ]);
        $add([
            'key' => 'history_account', 'label' => __('History of the account', 'grcmanager'),
            'icon' => 'ti ti-history', 'url' => $userUrl . '&forcetab=Log$1',
            'request' => ['FROM' => 'glpi_logs', 'WHERE' => ['itemtype' => User::class, 'items_id' => $usersId]],
            'select' => ['id', 'date_mod AS date', 'old_value', 'new_value'],
        ]);
        $add([
            'key' => 'history_author', 'label' => __('Changes made by the person (history)', 'grcmanager'),
            'icon' => 'ti ti-history-toggle', 'url' => '',
            'request' => ['FROM' => 'glpi_logs', 'WHERE' => ['user_name' => ['LIKE', '% (' . $usersId . ')']]],
            'select' => ['id', 'date_mod AS date', 'itemtype', 'items_id'],
        ]);

        foreach (self::pluginTables() as $table => [$columns, $label, $icon, $url]) {
            $or = [];
            foreach ($columns as $column) {
                $or[$table . '.' . $column] = $usersId;
            }
            $select = [$table . '.id AS id'];
            foreach (['name', 'date_creation', 'date'] as $field) {
                if ($DB->fieldExists($table, $field)) {
                    $select[] = $table . '.' . $field . ' AS ' . $field;
                }
            }
            $add([
                'key' => 'grc_' . $table, 'label' => $label, 'icon' => $icon, 'url' => $url,
                'request' => ['FROM' => $table, 'WHERE' => array_merge(['OR' => $or], self::entity($table))],
                'select' => $select, 'order' => $table . '.id', 'group' => self::GROUP_GRC,
            ]);
        }

        return $definitions;
    }

    /**
     * @return array<class-string, array{0: string, 1: string, 2: string, 3: string}> table, liens, clé, tâches
     */
    private static function itilTypes(): array
    {
        return [
            Ticket::class  => ['glpi_tickets', 'glpi_tickets_users', 'tickets_id', 'glpi_tickettasks'],
            Problem::class => ['glpi_problems', 'glpi_problems_users', 'problems_id', 'glpi_problemtasks'],
            Change::class  => ['glpi_changes', 'glpi_changes_users', 'changes_id', 'glpi_changetasks'],
        ];
    }

    /**
     * Matériel qui peut être attribué à un utilisateur (liste du cœur), avec un champ users_id.
     *
     * @return array<class-string<CommonDBTM>, string>
     */
    private static function assetTypes(): array
    {
        global $CFG_GLPI, $DB;

        $types = [];
        foreach ((array) ($CFG_GLPI['assignable_types'] ?? []) as $type) {
            if (!is_string($type) || !is_subclass_of($type, CommonDBTM::class)) {
                continue;
            }
            $table = $type::getTable();
            if ($DB->tableExists($table) && $DB->fieldExists($table, 'users_id')) {
                $types[$type] = $table;
            }
        }

        return $types;
    }

    /**
     * Tables du plugin qui désignent un utilisateur (users_id, users_id_xxx) : consultations et
     * accusés de lecture des politiques, formations, signalements, journal d'audit...
     *
     * @return array<string, array{0: list<string>, 1: string, 2: string, 3: string}> colonnes, libellé, icône, lien
     */
    private static function pluginTables(): array
    {
        global $DB;

        $tables = [];
        foreach ($DB->listTables('glpi\_plugin\_grcmanager\_%') as $row) {
            $table = (string) ($row['TABLE_NAME'] ?? reset($row));
            if (in_array($table, self::OWN_TABLES, true)) {
                continue;
            }
            $columns = PersonalDataErasureRules::userColumns(array_keys($DB->listFields($table) ?: []));
            if ($columns === []) {
                continue;
            }
            // Nul sous GLPI 12 quand la table n'a pas de classe.
            $itemtype = (string) getItemTypeForTable($table);
            $label = $table;
            $icon = 'ti ti-shield-check';
            $url = '';
            if ($itemtype !== '' && class_exists($itemtype) && is_subclass_of($itemtype, CommonDBTM::class)) {
                $label = (string) $itemtype::getTypeName(2);
                $icon = (string) ($itemtype::getIcon() ?: $icon);
                $url = self::pluginSearchUrl($itemtype);
            }
            $tables[$table] = [$columns, $label, $icon, $url];
        }

        return $tables;
    }

    /** Liste du plugin si elle existe et si la personne peut la lire, sinon pas de lien. */
    private static function pluginSearchUrl(string $itemtype): string
    {
        try {
            if (!(bool) $itemtype::canView()) {
                return '';
            }
            $url = (string) $itemtype::getSearchURL();
            $dir = Plugin::getPhpDir('grcmanager');
            $file = is_string($dir) ? $dir . '/front/' . basename((string) parse_url($url, PHP_URL_PATH)) : '';

            return $file !== '' && is_file($file) ? $url : '';
        } catch (\Throwable) {
            return '';
        }
    }

    private static function searchUrl(string $itemtype, int $field, int $usersId): string
    {
        return $itemtype::getSearchURL() . '?' . http_build_query([
            'criteria' => [['field' => $field, 'searchtype' => 'equals', 'value' => $usersId]],
            'reset'    => 'reset',
        ]);
    }

    /**
     * @return list<array<mixed>>
     */
    private static function entity(string $table): array
    {
        global $DB;

        if (!$DB->fieldExists($table, 'entities_id')) {
            return [];
        }

        return EntityPerimeter::criteria($table, $DB->fieldExists($table, 'is_recursive'));
    }

    /**
     * Ligne exportée : fiche réduite aux champs autorisés, textes riches rendus en texte.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function cleanRow(string $key, array $row): array
    {
        if ($key === 'account') {
            return PersonalDataErasureRules::exportedAccount($row);
        }
        if (array_key_exists('content', $row)) {
            $text = RichText::getTextFromHtml((string) ($row['content'] ?? ''), true, false, false, true, true);
            $row['content'] = trim($text);
        }

        return $row;
    }
}
