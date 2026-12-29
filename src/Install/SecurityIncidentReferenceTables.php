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

namespace GlpiPlugin\Grcmanager\Install;

use Migration;

/**
 * Issue #1947 : références d'incident en double, laissées par la copie d'un incident dans les versions
 * précédentes. Signalées dans le compte rendu de mise à jour, jamais modifiées : elles ont pu être
 * communiquées à l'extérieur. Le titre des incidents n'est pas cité. Aucune table créée ici.
 */
final class SecurityIncidentReferenceTables implements FeatureTables
{
    /** Incidents cités dans le message. */
    public const LISTED = 10;

    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        $message = self::message(self::duplicates());
        if ($message !== null) {
            $migration->addInfoMessage($message);
        }
    }

    /**
     * Incidents dont la référence est aussi celle d'un autre, corbeille comprise.
     *
     * @return list<array{id: int, reference: string}>
     */
    public static function duplicates(): array
    {
        global $DB;

        $table = SecurityIncidentOrphanTables::INCIDENTS;
        // Première installation, ou version sans référence : rien à signaler.
        if (!$DB->tableExists($table) || !$DB->fieldExists($table, 'reference', false)) {
            return [];
        }
        $references = [];
        foreach (
            $DB->request([
                'SELECT'  => ['reference'],
                'COUNT'   => 'number',
                'FROM'    => $table,
                'WHERE'   => ['NOT' => ['reference' => '']],
                'GROUPBY' => ['reference'],
                'HAVING'  => ['number' => ['>', 1]],
            ]) as $row
        ) {
            $references[] = (string) $row['reference'];
        }
        if ($references === []) {
            return [];
        }
        $incidents = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'reference'],
                'FROM'   => $table,
                'WHERE'  => ['reference' => $references],
                'ORDER'  => ['reference ASC', 'id ASC'],
            ]) as $row
        ) {
            $incidents[] = ['id' => (int) $row['id'], 'reference' => (string) $row['reference']];
        }

        return $incidents;
    }

    /**
     * @param list<array{id: int, reference: string}> $incidents
     * @return string|null null quand il n'y a rien à signaler
     */
    public static function message(array $incidents): ?string
    {
        if ($incidents === []) {
            return null;
        }
        ['shown' => $shown, 'others' => $others] = self::listed($incidents);
        if ($others > 0) {
            $shown[] = sprintf(__('and %d more', 'grcmanager'), $others);
        }

        return sprintf(
            __(
                'Security incidents sharing their reference with another one: %1$d (%2$s). Nothing was changed.',
                'grcmanager'
            ),
            count($incidents),
            implode(', ', $shown)
        );
    }

    /**
     * Référence et numéro des premiers incidents, et nombre des suivants. Logique pure.
     *
     * @param list<array{id: int, reference: string}> $incidents
     * @return array{shown: list<string>, others: int}
     */
    public static function listed(array $incidents): array
    {
        return [
            'shown'  => array_map(
                static fn (array $incident): string => sprintf(
                    '%s (#%d)',
                    (string) preg_replace('/[^A-Za-z0-9._-]/', '?', $incident['reference']),
                    $incident['id']
                ),
                array_slice($incidents, 0, self::LISTED)
            ),
            'others' => max(0, count($incidents) - self::LISTED),
        ];
    }

    public static function uninstall(Migration $migration): void
    {
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
