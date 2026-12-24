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

namespace GlpiPlugin\Grcmanager\Services\Energy;

use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules;

/**
 * Issue #1812 : règles du registre des usages énergétiques significatifs (revue énergétique,
 * ISO 50001:2018, exigence 6.3), sans accès à la base.
 *
 * Aucun texte de norme n'est repris : seul le numéro de l'exigence est cité. Les familles d'énergie
 * et d'usage proposées sont des choix du plugin, inspirés des usages courants d'un site tertiaire ou
 * industriel (bâtiments, procédés, informatique, flotte). Un usage est dit significatif par
 * l'organisation, selon ses propres critères ; le plugin propose les deux raisons habituelles : une
 * consommation importante, un potentiel d'amélioration notable. La revue énergétique est refaite à
 * intervalles choisis par l'organisation : 12 mois par défaut, 36 au plus (choix du plugin).
 */
final class EnergyUseRules
{
    public const ENERGY_ELECTRICITY = 'electricity';
    public const ENERGY_GAS = 'natural_gas';
    public const ENERGY_FUEL = 'fuel';
    public const ENERGY_HEAT = 'heat_network';
    public const ENERGY_RENEWABLE = 'renewable';
    public const ENERGY_OTHER = 'other';

    public const ENERGIES = [
        self::ENERGY_ELECTRICITY, self::ENERGY_GAS, self::ENERGY_FUEL, self::ENERGY_HEAT,
        self::ENERGY_RENEWABLE, self::ENERGY_OTHER,
    ];

    public const USE_IT = 'it';
    public const USE_HVAC = 'hvac';
    public const USE_LIGHTING = 'lighting';
    public const USE_PROCESS = 'process';
    public const USE_COMPRESSED_AIR = 'compressed_air';
    public const USE_TRANSPORT = 'transport';
    public const USE_BUILDING = 'building';
    public const USE_OTHER = 'other';

    public const USES = [
        self::USE_IT, self::USE_HVAC, self::USE_LIGHTING, self::USE_PROCESS, self::USE_COMPRESSED_AIR,
        self::USE_TRANSPORT, self::USE_BUILDING, self::USE_OTHER,
    ];

    public const REASON_NONE = '';
    public const REASON_CONSUMPTION = 'consumption';
    public const REASON_POTENTIAL = 'potential';
    public const REASON_BOTH = 'both';

    public const REASONS = [self::REASON_CONSUMPTION, self::REASON_POTENTIAL, self::REASON_BOTH];

    public const STATE_NOT_SIGNIFICANT = 'not_significant';
    public const STATE_NEVER_REVIEWED = 'never_reviewed';
    public const STATE_REVIEW_OVERDUE = 'review_overdue';
    public const STATE_REVIEWED = 'reviewed';

    /** Périodicité de la revue énergétique, en mois. */
    public const DEFAULT_REVIEW_MONTHS = 12;
    public const MAX_REVIEW_MONTHS = 36;

    /** Borne de la consommation annuelle estimée (colonne decimal(14,3)). */
    public const MAX_ABS = EnvironmentalIndicatorRules::MAX_ABS;

    public const ERROR_REVIEW_FUTURE = 'review_future';
    public const ERROR_NEGATIVE = 'negative';
    public const ERROR_OUT_OF_RANGE = 'out_of_range';
    public const ERROR_SIGNIFICANT_WITHOUT_REASON = 'significant_without_reason';

    public static function energy(mixed $value): string
    {
        return is_string($value) && in_array($value, self::ENERGIES, true) ? $value : self::ENERGY_OTHER;
    }

    public static function useCategory(mixed $value): string
    {
        return is_string($value) && in_array($value, self::USES, true) ? $value : self::USE_OTHER;
    }

    public static function reason(mixed $value): string
    {
        return is_string($value) && in_array($value, self::REASONS, true) ? $value : self::REASON_NONE;
    }

    /** Périodicité de 1 à 36 mois ; vide ou illisible : 12. */
    public static function reviewMonths(mixed $value): int
    {
        if (!is_numeric($value) || (int) $value <= 0) {
            return self::DEFAULT_REVIEW_MONTHS;
        }

        return min((int) $value, self::MAX_REVIEW_MONTHS);
    }

    /** Prochaine revue : dernière revue + périodicité ; null sans revue. */
    public static function nextReview(?string $last, int $months): ?string
    {
        $date = $last === null ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', $last);
        if ($date === false) {
            return null;
        }

        return $date->modify(sprintf('+%d months', self::reviewMonths($months)))->format('Y-m-d');
    }

    /**
     * État de l'usage : non significatif, significatif jamais revu, revue en retard, revu.
     *
     * @param array<string, mixed> $fields
     */
    public static function state(array $fields, string $today): string
    {
        if ((int) ($fields['is_significant'] ?? 0) !== 1) {
            return self::STATE_NOT_SIGNIFICANT;
        }
        $next = self::nextReview(
            EnvironmentalIndicatorRules::date($fields['last_review_date'] ?? null),
            self::reviewMonths($fields['review_months'] ?? null)
        );
        if ($next === null) {
            return self::STATE_NEVER_REVIEWED;
        }

        return $next < $today ? self::STATE_REVIEW_OVERDUE : self::STATE_REVIEWED;
    }

    /**
     * Erreur de saisie, ou chaîne vide : revue pas dans le futur, consommation positive et dans les
     * bornes, raison donnée pour un usage significatif.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $consumption = EnvironmentalIndicatorRules::number($fields['annual_consumption'] ?? null);
        $review = EnvironmentalIndicatorRules::date($fields['last_review_date'] ?? null);

        if ($consumption !== null && $consumption < 0) {
            return self::ERROR_NEGATIVE;
        }
        if ($consumption !== null && $consumption > self::MAX_ABS) {
            return self::ERROR_OUT_OF_RANGE;
        }
        if ($review !== null && $review > $today) {
            return self::ERROR_REVIEW_FUTURE;
        }
        $significant = (int) ($fields['is_significant'] ?? 0) === 1;

        return $significant && self::reason($fields['significance_reason'] ?? '') === self::REASON_NONE
            ? self::ERROR_SIGNIFICANT_WITHOUT_REASON
            : '';
    }

    /** @return array{color: string, icon: string} */
    public static function stateStyle(string $state): array
    {
        return match ($state) {
            self::STATE_REVIEW_OVERDUE => ['color' => 'orange', 'icon' => 'ti-calendar-exclamation'],
            self::STATE_NEVER_REVIEWED => ['color' => 'yellow', 'icon' => 'ti-zoom-question'],
            self::STATE_REVIEWED       => ['color' => 'green', 'icon' => 'ti-bolt'],
            default                    => ['color' => 'secondary', 'icon' => 'ti-bolt-off'],
        };
    }
}
