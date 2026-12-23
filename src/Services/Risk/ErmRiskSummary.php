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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #1198 : chiffres des risques d'entreprise du plugin ERM (daniellopez6/glpi-plugin-erm) pour
 * le rapport au comité des risques. Calcul pur sur les lignes déjà filtrées par les droits du plugin
 * ERM (ErmRiskProvider) : aucune lecture de base ici.
 *
 * Champs lus (table des risques du plugin ERM 2.9) : statut, niveau et score résiduels, date de
 * revue prévue, fin de validité de l'acceptation, date de création.
 */
final class ErmRiskSummary
{
    /** Champs du risque ERM utilisés par le rapport. */
    public const FIELDS = [
        'id', 'code', 'name', 'status', 'residual_level', 'residual_score',
        'review_date', 'acceptance_valid_until', 'date_creation',
    ];

    /** Statuts ERM d'un risque encore ouvert (ni accepté ni clos). */
    public const OPEN_STATUSES = ['identified', 'assessed', 'in_treatment'];

    /** Statut ERM d'un risque accepté. */
    public const STATUS_ACCEPTED = 'accepted';

    /** Niveaux ERM (Scale::levels()), du plus faible au plus fort. */
    public const LEVELS = ['low', 'medium', 'high', 'critical'];

    /** Clé des risques ouverts sans niveau résiduel. */
    public const NOT_ASSESSED = 'not_assessed';

    /** Nombre de risques ouverts listés, du score résiduel le plus fort au plus faible. */
    public const TOP = 5;

    /**
     * @param list<array<string, mixed>> $rows risques ERM visibles par la personne connectée
     * @param array{start: string, end: string}|null $bounds trimestre (dates incluses)
     * @return array{open: int, by_level: array<string, int>, identified: int, accepted: int,
     *     acceptance_expired: int, review_overdue: int, top: list<array<string, mixed>>}
     */
    public static function summarize(array $rows, string $today, ?array $bounds): array
    {
        $byLevel = array_fill_keys([...self::LEVELS, self::NOT_ASSESSED], 0);
        $open = [];
        $identified = 0;
        $accepted = 0;
        $acceptanceExpired = 0;
        $reviewOverdue = 0;
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            if ($bounds !== null && self::isWithin((string) ($row['date_creation'] ?? ''), $bounds)) {
                $identified++;
            }
            if ($status === self::STATUS_ACCEPTED) {
                $accepted++;
                $until = (string) ($row['acceptance_valid_until'] ?? '');
                if ($until !== '' && $until < $today) {
                    $acceptanceExpired++;
                }
                continue;
            }
            if (!in_array($status, self::OPEN_STATUSES, true)) {
                continue;
            }
            $open[] = $row;
            $level = (string) ($row['residual_level'] ?? '');
            $byLevel[in_array($level, self::LEVELS, true) ? $level : self::NOT_ASSESSED]++;
            $review = (string) ($row['review_date'] ?? '');
            if ($review !== '' && $review < $today) {
                $reviewOverdue++;
            }
        }

        return [
            'open'               => count($open),
            'by_level'           => $byLevel,
            'identified'         => $identified,
            'accepted'           => $accepted,
            'acceptance_expired' => $acceptanceExpired,
            'review_overdue'     => $reviewOverdue,
            'top'                => self::top($open),
        ];
    }

    /**
     * Risques ouverts au score résiduel le plus fort (à score égal : ordre du nom).
     *
     * @param list<array<string, mixed>> $open
     * @return list<array{id: int, code: string, name: string, level: string, score: int}>
     */
    private static function top(array $open): array
    {
        $top = array_map(static fn (array $row): array => [
            'id'    => (int) ($row['id'] ?? 0),
            'code'  => (string) ($row['code'] ?? ''),
            'name'  => (string) ($row['name'] ?? ''),
            'level' => in_array((string) ($row['residual_level'] ?? ''), self::LEVELS, true)
                ? (string) $row['residual_level'] : self::NOT_ASSESSED,
            'score' => (int) ($row['residual_score'] ?? 0),
        ], $open);
        usort($top, static fn (array $a, array $b): int => [$b['score'], $a['name'], $a['id']]
            <=> [$a['score'], $b['name'], $b['id']]);

        return array_slice($top, 0, self::TOP);
    }

    /**
     * @param array{start: string, end: string} $bounds
     */
    private static function isWithin(string $datetime, array $bounds): bool
    {
        if ($datetime === '') {
            return false;
        }
        $date = substr($datetime, 0, 10);

        return $date >= $bounds['start'] && $date <= $bounds['end'];
    }
}
