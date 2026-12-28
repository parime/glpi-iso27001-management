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
use Document;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Install\RetentionTables;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Privacy\DataBreachRules;
use GlpiPlugin\Grcmanager\Services\Privacy\RetentionPeriod;
use Html;
use Session;
use Ticket;
use User;

/**
 * Issue #1907 : exceptions justifiées à la conservation (contentieux, gel légal, obligation légale) sur un
 * ticket, un compte ou un document. Une exception par élément, valable pour toutes les lignes du
 * référentiel ; elle suspend l'échéance jusqu'à sa date de fin, si elle en a une.
 *
 * L'élément n'est jamais modifié. Un élément que la personne ne peut pas lire n'a, pour elle, ni
 * exception ni nom. Les appelants vérifient le droit de modifier le registre RGPD.
 */
final class RetentionExceptions
{
    /** Élément que la personne peut lire (droit du type, entité, cloisonnement du plugin), null sinon. */
    public static function readable(string $itemtype, int $itemsId): ?CommonDBTM
    {
        $item = match ($itemtype) {
            'Ticket'   => new Ticket(),
            'User'     => new User(),
            'Document' => new Document(),
            default    => null,
        };

        return $item !== null && $itemsId > 0 && $item->can($itemsId, READ) ? $item : null;
    }

    /**
     * @return array<string, string>
     */
    public static function reasonTypes(): array
    {
        return [
            'litigation'       => __('Litigation', 'grcmanager'),
            'legal_hold'       => __('Legal hold', 'grcmanager'),
            'legal_obligation' => __('Longer legal obligation', 'grcmanager'),
            'other'            => __('Other, to be explained', 'grcmanager'),
        ];
    }

    /**
     * Enregistre l'exception d'un élément (la remplace si elle existe).
     *
     * @return string message d'erreur, vide si l'exception est enregistrée
     */
    public static function save(string $itemtype, int $itemsId, mixed $type, mixed $reason, mixed $dateEnd): string
    {
        global $DB;

        if (self::readable($itemtype, $itemsId) === null) {
            return __('This item cannot be found or you cannot read it.', 'grcmanager');
        }
        $reason = is_string($reason) ? trim($reason) : '';
        if ($reason === '') {
            return __('Give the justification of the exception.', 'grcmanager');
        }
        $end = DataBreachRules::normalizeDate($dateEnd);
        if ($end === null && is_string($dateEnd) && trim($dateEnd) !== '') {
            return __('The end date of the exception is not valid.', 'grcmanager');
        }
        if ($end !== null && $end < date('Y-m-d')) {
            return __('The end date of the exception is already past.', 'grcmanager');
        }
        $key = ['itemtype' => $itemtype, 'items_id' => $itemsId];
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $exists = countElementsInTable(RetentionTables::EXCEPTIONS, $key) > 0;
        $DB->updateOrInsert(RetentionTables::EXCEPTIONS, [
            'reason_type' => RetentionPeriod::oneOf($type, RetentionPeriod::EXCEPTION_REASONS, 'other'),
            'reason'      => $reason,
            'date_end'    => $end,
            'users_id'    => (int) Session::getLoginUserID(),
            'date_mod'    => $now,
        ] + ($exists ? [] : ['date_creation' => $now]), $key);
        self::audit($exists ? 'update' : 'create', $key);

        return '';
    }

    /** Retire l'exception d'un élément lisible : son échéance s'applique de nouveau. */
    public static function remove(string $itemtype, int $itemsId): bool
    {
        global $DB;

        $key = ['itemtype' => $itemtype, 'items_id' => $itemsId];
        if (
            self::readable($itemtype, $itemsId) === null
            || countElementsInTable(RetentionTables::EXCEPTIONS, $key) === 0
        ) {
            return false;
        }
        $DB->delete(RetentionTables::EXCEPTIONS, $key);
        self::audit('delete', $key);

        return true;
    }

    /**
     * Le motif n'est pas recopié au journal : il peut nommer une personne ou un contentieux.
     *
     * @param array{itemtype: string, items_id: int} $key
     */
    private static function audit(string $action, array $key): void
    {
        AuditLog::record($action, RetentionRule::class, 0, 0, 'success', ['exception' => $key]);
    }

    /** L'élément a-t-il une exception en cours ? */
    public static function isActive(string $itemtype, int $itemsId): bool
    {
        return countElementsInTable(
            RetentionTables::EXCEPTIONS,
            ['itemtype' => $itemtype, 'items_id' => $itemsId] + self::activeCriteria()
        ) > 0;
    }

    /**
     * @return array<string, mixed>
     */
    public static function activeCriteria(): array
    {
        return ['OR' => [['date_end' => null], ['date_end' => ['>=', date('Y-m-d')]]]];
    }

    /**
     * Exceptions des éléments d'une page déjà limitée à ce que la personne peut lire.
     *
     * @param list<int> $itemsIds
     * @return array<int, array{type: string, type_label: string, reason: string, end: string, end_label: string,
     *     is_active: bool, author: string}>
     */
    public static function forItems(string $itemtype, array $itemsIds): array
    {
        global $DB;

        if ($itemsIds === []) {
            return [];
        }
        $types = self::reasonTypes();
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => RetentionTables::EXCEPTIONS,
                'WHERE' => ['itemtype' => $itemtype, 'items_id' => $itemsIds],
            ]) as $row
        ) {
            $end = (string) $row['date_end'];
            $author = (int) $row['users_id'];
            $rows[(int) $row['items_id']] = [
                'type'       => (string) $row['reason_type'],
                'type_label' => $types[(string) $row['reason_type']] ?? '',
                'reason'     => (string) $row['reason'],
                'end'        => $end,
                'end_label'  => $end === '' ? '' : (string) Html::convDate($end),
                'is_active'  => $end === '' || $end >= date('Y-m-d'),
                'author'     => $author > 0 ? (string) getUserName($author) : '',
            ];
        }

        return $rows;
    }

    /** Hooks::ITEM_PURGE : l'élément supprimé définitivement emporte son exception. */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if ($DB->tableExists(RetentionTables::EXCEPTIONS)) {
            $DB->delete(
                RetentionTables::EXCEPTIONS,
                ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]
            );
        }
    }
}
