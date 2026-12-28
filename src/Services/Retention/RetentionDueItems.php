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

namespace GlpiPlugin\Grcmanager\Services\Retention;

use CommonDBTM;
use CommonITILObject;
use Document;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\DataSubjectExecution;
use GlpiPlugin\Grcmanager\Install\DataSubjectExecutionTables;
use GlpiPlugin\Grcmanager\Install\RetentionTables;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Privacy\RetentionPeriod;
use Html;
use Session;
use Ticket;
use User;

/**
 * Issue #1907 : données GLPI arrivées à échéance pour une ligne du référentiel. Lecture seule : aucune
 * donnée GLPI n'est modifiée, anonymisée ni supprimée ici.
 *
 * - Une seule page est lue à la fois (PAGE_SIZE lignes, plus une pour savoir s'il y en a d'autres), sur
 *   les colonnes de date indexées de GLPI. Aucun total n'est calculé.
 * - Entités de la session, limitées à celles de la ligne ; droit de lire tous les tickets, les
 *   utilisateurs ou les documents. Chaque élément est ensuite revérifié (can()) : celui que la personne ne
 *   peut pas lire n'est ni nommé ni signalé.
 */
final class RetentionDueItems
{
    public const PAGE_SIZE = 25;

    public const VIEW_DUE = 'due';

    public const VIEW_EXCEPTIONS = 'exceptions';

    public const NO_SOURCE = 'no_source';

    public const NO_PERIOD = 'no_period';

    public const NO_RIGHT = 'no_right';

    /** Pagination bornée : au-delà, traiter d'abord les plus anciennes. */
    private const MAX_START = 10000;

    /** Raison pour laquelle la liste n'existe pas, vide si elle est disponible. */
    public static function unavailable(RetentionRule $rule, string $view): string
    {
        $source = (string) $rule->fields['source'];
        if (!isset(RetentionPeriod::SOURCES[$source])) {
            return self::NO_SOURCE;
        }
        $canRead = match ($source) {
            'ticket' => (bool) Session::haveRight(Ticket::$rightname, Ticket::READALL),
            'user'   => (bool) User::canView(),
            default  => (bool) Document::canView(),
        };
        if (!$canRead) {
            return self::NO_RIGHT;
        }

        return $view === self::VIEW_DUE && $rule->fields['duration_value'] === null ? self::NO_PERIOD : '';
    }

    /**
     * Une page de la liste : données à échéance, les plus anciennes d'abord, ou éléments qui ont une
     * exception.
     *
     * @return array{rows: list<array<string, mixed>>, start: int, previous: int|null, next: int|null}
     */
    public static function page(RetentionRule $rule, string $view, int $start): array
    {
        global $DB;

        $start = intdiv(max(0, min($start, self::MAX_START)), self::PAGE_SIZE) * self::PAGE_SIZE;
        $page = [
            'rows' => [], 'start' => $start, 'next' => null,
            'previous' => $start > 0 ? $start - self::PAGE_SIZE : null,
        ];
        $criteria = self::unavailable($rule, $view) === '' ? self::criteria($rule, $view) : null;
        if ($criteria === null) {
            return $page;
        }
        $itemtype = RetentionPeriod::SOURCES[(string) $rule->fields['source']];
        $items = [];
        $read = 0;
        foreach ($DB->request($criteria + ['START' => $start, 'LIMIT' => self::PAGE_SIZE + 1]) as $row) {
            if (++$read > self::PAGE_SIZE) {
                $page['next'] = $start < self::MAX_START ? $start + self::PAGE_SIZE : null;
                break;
            }
            $item = RetentionExceptions::readable($itemtype, (int) $row['id']);
            if ($item !== null) {
                $items[(int) $row['id']] = [$item, substr((string) $row['start_date'], 0, 10)];
            }
        }
        $exceptions = RetentionExceptions::forItems($itemtype, array_keys($items));
        foreach ($items as $id => [$item, $startDate]) {
            $page['rows'][] = self::row($rule, $item, $startDate, $exceptions[$id] ?? null);
        }

        return $page;
    }

    /** Point de départ (AAAA-MM-JJ) d'un élément encore à échéance pour la ligne à cet instant, null sinon. */
    public static function startOf(RetentionRule $rule, int $itemsId): ?string
    {
        global $DB;

        $criteria = self::unavailable($rule, self::VIEW_DUE) === '' ? self::criteria($rule, self::VIEW_DUE) : null;
        if ($criteria === null) {
            return null;
        }
        $criteria['WHERE'][] = [$criteria['FROM'] . '.id' => $itemsId];
        $row = $DB->request($criteria)->current();

        return is_array($row) ? substr((string) $row['start_date'], 0, 10) : null;
    }

    /**
     * @param array<string, mixed>|null $exception
     * @return array<string, mixed>
     */
    private static function row(RetentionRule $rule, CommonDBTM $item, string $startDate, ?array $exception): array
    {
        $value = $rule->fields['duration_value'];
        $due = $value === null || $startDate === ''
            ? null
            : RetentionPeriod::dueDate($startDate, (int) $value, (string) $rule->fields['duration_unit']);

        return [
            'id'        => (int) $item->getID(),
            'name'      => self::nameOf($item),
            'url'       => $item::getFormURLWithID((int) $item->getID()),
            'start'     => $startDate === '' ? '' : (string) Html::convDate($startDate),
            'due'       => $due === null ? '' : (string) Html::convDate($due),
            'exception' => $exception,
        ];
    }

    /** Nom d'un élément dont la lecture a été vérifiée. */
    public static function nameOf(CommonDBTM $item): string
    {
        $name = trim($item instanceof User ? (string) $item->getFriendlyName() : (string) $item->fields['name']);

        return ($name !== '' ? $name . ' ' : '') . '(' . (int) $item->getID() . ')';
    }

    /**
     * Requête de la liste, sans pagination ; null s'il ne peut rien y avoir.
     *
     * @return array<string, mixed>|null
     */
    private static function criteria(RetentionRule $rule, string $view): ?array
    {
        $source = (string) $rule->fields['source'];
        $table = getTableForItemType(RetentionPeriod::SOURCES[$source]);
        $date = $table . '.' . match ($source) {
            'ticket' => 'closedate',
            // GLPI ne garde pas la date de désactivation d'un compte : la dernière modification ne peut pas
            // la précéder, un compte n'est donc jamais annoncé trop tôt.
            'user'   => 'date_mod',
            default  => 'date_creation',
        };
        $where = self::entityCriteria($rule, $table, $source);
        if ($where === null) {
            return null;
        }
        $where[] = ["$table.is_deleted" => 0];
        $where[] = match ($source) {
            'ticket' => ["$table.status" => CommonITILObject::CLOSED],
            'user'   => ["$table.is_active" => 0],
            default  => ["$table.documentcategories_id" => (int) $rule->fields['documentcategories_id']],
        };
        $exceptions = ['itemtype' => RetentionPeriod::SOURCES[$source]];
        if ($view === self::VIEW_EXCEPTIONS) {
            $where[] = ["$table.id" => self::ids(RetentionTables::EXCEPTIONS, 'items_id', $exceptions)];
        } else {
            $latest = RetentionPeriod::latestDueStart(
                date('Y-m-d'),
                (int) $rule->fields['duration_value'],
                (string) $rule->fields['duration_unit']
            );
            if ($latest === null) {
                return null;
            }
            $where[] = ["$date" => ['<=', $latest . ' 23:59:59']];
            $where[] = ['NOT' => ["$table.id" => self::ids(
                RetentionTables::EXCEPTIONS,
                'items_id',
                $exceptions + RetentionExceptions::activeCriteria()
            )]];
            if ($source === 'user') {
                $where[] = ['NOT' => ["$table.id" => self::ids(
                    DataSubjectExecutionTables::EXECUTIONS,
                    'users_id_subject',
                    // Issue #1824 : compte déjà anonymisé, plus rien à traiter.
                    ['action' => DataSubjectExecution::ACTION_ERASURE]
                )]];
                $where[] = ['NOT' => ["$table.id" => self::ids(
                    RetentionTables::DISPOSAL_ITEMS,
                    'items_id',
                    ['itemtype' => 'User', 'result' => RetentionDisposal::DONE]
                )]];
            }
        }

        return [
            'SELECT' => ["$table.id", "$date AS start_date"],
            'FROM'   => $table,
            'WHERE'  => $where,
            'ORDER'  => ["$date ASC", "$table.id ASC"],
        ];
    }

    /**
     * Entités de la session où la ligne s'applique ; null si aucune.
     *
     * @return list<array<string, mixed>>|null
     */
    private static function entityCriteria(RetentionRule $rule, string $table, string $source): ?array
    {
        $entity = (int) $rule->fields['entities_id'];
        $recursive = (int) $rule->fields['is_recursive'] === 1;
        $scope = $recursive ? array_map('intval', getSonsOf('glpi_entities', $entity)) : [$entity];
        $active = array_map('intval', array_values(Session::getActiveEntities()));
        $entities = array_values(array_intersect($active, $scope));
        if ($entities === []) {
            return null;
        }
        if ($source !== 'user') {
            return [["$table.entities_id" => $entities]];
        }
        // Un compte appartient aux entités de ses habilitations. Sans habilitation, il n'est lisible que
        // par qui voit toutes les entités, et ne relève que d'une ligne valable partout.
        if ($entity === 0 && $recursive && Session::canViewAllEntities()) {
            return [];
        }

        return [["$table.id" => self::ids('glpi_profiles_users', 'users_id', ['entities_id' => $entities])]];
    }

    /**
     * @param array<string, mixed> $where
     */
    private static function ids(string $table, string $field, array $where): QuerySubQuery
    {
        return new QuerySubQuery(['SELECT' => $field, 'FROM' => $table, 'WHERE' => $where]);
    }
}
