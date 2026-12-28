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

namespace GlpiPlugin\Grcmanager\Services\Incident;

/**
 * Issue #1877 : mesures du processus de gestion des incidents, calculées sur les champs déjà saisis
 * dans le registre des incidents (dates des phases, origine, cause, retour d'expérience, dates de
 * notification). PHP pur : la lecture est dans Itsm\Iso27035IncidentEvidence.
 */
final class IncidentProcessMetrics
{
    /**
     * @param list<array<string, mixed>> $incidents champs des incidents
     * @param list<int> $closedStatuses statuts « clos »
     * @return array{total: int, sourced: int, acknowledged: int, acknowledge_hours: float|null,
     *     contained: int, contain_hours: float|null, closed: int, lessons: int, causes: int}
     */
    public static function compute(array $incidents, array $closedStatuses): array
    {
        $closed = array_filter(
            $incidents,
            static fn (array $row): bool => in_array((int) ($row['status'] ?? 0), $closedStatuses, true)
        );

        return [
            'total'             => count($incidents),
            'sourced'           => self::filled($incidents, 'source'),
            'acknowledged'      => self::filled($incidents, 'acknowledged_at'),
            'acknowledge_hours' => self::meanHours($incidents, 'acknowledged_at'),
            'contained'         => self::filled($incidents, 'contained_at'),
            'contain_hours'     => self::meanHours($incidents, 'contained_at'),
            'closed'            => count($closed),
            'lessons'           => self::filled($closed, 'lessons_learned'),
            'causes'            => self::filled($closed, 'root_cause'),
        ];
    }

    /**
     * Notifications obligatoires (NIS2, RGPD, DORA, CRA) arrivées à échéance ou faites, et celles
     * faites dans les délais. Une notification encore dans les temps ne compte pas.
     *
     * @param list<array<string, mixed>> $incidents champs passés par regulatoryFieldsList()
     * @return array{due: int, met: int}
     */
    public static function notifications(array $incidents, ?int $now = null): array
    {
        $due = 0;
        $met = 0;
        foreach ($incidents as $fields) {
            foreach (RegulatoryDeadlines::compute($fields, $now) as $row) {
                $done = (string) ($row['done_at'] ?? '') !== '';
                // Sans objet, pas encore à faire : ni tenue, ni manquée.
                $counted = $done
                    ? $row['status'] !== RegulatoryDeadlines::STATUS_NOT_APPLICABLE
                    : $row['status'] === RegulatoryDeadlines::STATUS_OVERDUE;
                if (!$counted) {
                    continue;
                }
                $due++;
                $outcome = PostMortem::outcomeOf($row['status'], $row['done_at'], $row['due']);
                $met += $outcome === PostMortem::DEADLINE_MET ? 1 : 0;
            }
        }

        return ['due' => $due, 'met' => $met];
    }

    /**
     * Champ renseigné. Un texte riche vide (« <p></p> ») ne compte pas.
     *
     * @param array<array<string, mixed>> $incidents
     */
    private static function filled(array $incidents, string $field): int
    {
        return count(array_filter(
            $incidents,
            static fn (array $row): bool => trim(html_entity_decode(
                strip_tags((string) ($row[$field] ?? '')),
                ENT_QUOTES | ENT_HTML5
            ), " \n\r\t\v\0\u{A0}") !== ''
        ));
    }

    /**
     * Délai moyen, en heures, entre la détection et la date $field ; une date antérieure à la
     * détection (faute de saisie) est écartée.
     *
     * @param list<array<string, mixed>> $incidents
     */
    private static function meanHours(array $incidents, string $field): ?float
    {
        $hours = [];
        foreach ($incidents as $row) {
            $value = PostMortem::hoursBetween(
                isset($row['date']) ? (string) $row['date'] : null,
                isset($row[$field]) ? (string) $row[$field] : null
            );
            if ($value !== null && $value >= 0) {
                $hours[] = $value;
            }
        }

        return $hours === [] ? null : round(array_sum($hours) / count($hours), 1);
    }
}
