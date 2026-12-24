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

use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as IndicatorRules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;

/**
 * Issue #1812 : règles des plans d'action énergie (ISO 50001:2018, exigence 6.2 : objectifs, cibles
 * énergétiques et plans d'action pour les atteindre), sans accès à la base.
 *
 * Mêmes statuts que les autres plans d'action du plugin (TreatmentPlanRules : prévue, en cours,
 * faite), repris des plans de traitement des risques et des actions de revue de direction. S'y
 * ajoutent les gains attendus et constatés (kWh par an, positifs) et la vérification du résultat, que
 * la norme demande de prévoir. Aucun texte de norme n'est repris.
 */
final class EnergyActionRules
{
    public const STATE_PLANNED = 'planned';
    public const STATE_OVERDUE = 'overdue';
    public const STATE_DONE_TO_VERIFY = 'done_to_verify';
    public const STATE_VERIFIED = 'verified';

    public const ERROR_NEGATIVE = 'negative';
    public const ERROR_OUT_OF_RANGE = 'out_of_range';

    public static function status(mixed $value): string
    {
        return is_string($value) && in_array($value, TreatmentPlanRules::ALLOWED_STATUSES, true)
            ? $value
            : TreatmentPlanRules::STATUS_PLANNED;
    }

    /**
     * État de l'action : faite et vérifiée (gain constaté), faite à vérifier, en retard, prévue.
     *
     * @param array<string, mixed> $fields
     */
    public static function state(array $fields, string $today): string
    {
        if (self::status($fields['status'] ?? '') === TreatmentPlanRules::STATUS_DONE) {
            return IndicatorRules::number($fields['verified_savings'] ?? null) === null
                ? self::STATE_DONE_TO_VERIFY
                : self::STATE_VERIFIED;
        }
        $due = IndicatorRules::date($fields['due_date'] ?? null);

        return $due !== null && $due < $today ? self::STATE_OVERDUE : self::STATE_PLANNED;
    }

    /**
     * Erreur de saisie, ou chaîne vide : gains positifs et dans les bornes des colonnes.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields): string
    {
        foreach (['expected_savings', 'verified_savings'] as $field) {
            $number = IndicatorRules::number($fields[$field] ?? null);
            if ($number !== null && $number < 0) {
                return self::ERROR_NEGATIVE;
            }
            if ($number !== null && $number > IndicatorRules::MAX_ABS) {
                return self::ERROR_OUT_OF_RANGE;
            }
        }

        return '';
    }

    /** @return array{color: string, icon: string} */
    public static function stateStyle(string $state): array
    {
        return match ($state) {
            self::STATE_OVERDUE        => ['color' => 'red', 'icon' => 'ti-alarm'],
            self::STATE_DONE_TO_VERIFY => ['color' => 'yellow', 'icon' => 'ti-zoom-check'],
            self::STATE_VERIFIED       => ['color' => 'green', 'icon' => 'ti-circle-check'],
            default                    => ['color' => 'blue', 'icon' => 'ti-calendar-event'],
        };
    }
}
