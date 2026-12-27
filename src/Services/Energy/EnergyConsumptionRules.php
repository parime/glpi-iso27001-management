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

use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as NumberRules;

/**
 * Issue #1812, lot 3 : règles des relevés de consommation d'énergie par période (collecte des
 * données énergétiques, ISO 50001:2018, exigence 6.6), sans accès à la base.
 *
 * Un relevé couvre une période (début et fin, 366 jours au plus, choix du plugin pour garder des
 * relevés comparables), une énergie, une quantité et son unité. Les unités d'énergie sont converties
 * en kWh par les facteurs physiques (1 kWh = 3,6 MJ) ; les autres unités (m3 de gaz, litres de fioul,
 * kg de granulés) demandent la valeur en kWh, lue sur la facture du fournisseur, car leur pouvoir
 * calorifique dépend du produit : le plugin ne le devine pas.
 */
final class EnergyConsumptionRules
{
    public const UNIT_KWH = 'kwh';
    public const UNIT_WH = 'wh';
    public const UNIT_MWH = 'mwh';
    public const UNIT_GWH = 'gwh';
    public const UNIT_GJ = 'gj';
    public const UNIT_M3 = 'm3';
    public const UNIT_LITRE = 'litre';
    public const UNIT_KG = 'kg';
    public const UNIT_TONNE = 'tonne';
    public const UNIT_OTHER = 'other';

    /** Unités d'énergie : facteur vers le kWh (1 GJ = 10^9 J / 3,6.10^6 J = 277,78 kWh). */
    public const KWH_FACTORS = [
        self::UNIT_WH  => 0.001,
        self::UNIT_KWH => 1.0,
        self::UNIT_MWH => 1000.0,
        self::UNIT_GWH => 1000000.0,
        self::UNIT_GJ  => 1000.0 / 3.6,
    ];

    public const UNITS = [
        self::UNIT_KWH, self::UNIT_WH, self::UNIT_MWH, self::UNIT_GWH, self::UNIT_GJ, self::UNIT_M3,
        self::UNIT_LITRE, self::UNIT_KG, self::UNIT_TONNE, self::UNIT_OTHER,
    ];

    /** Écritures courantes d'une unité (fichiers CSV, exports de fournisseurs). */
    private const UNIT_ALIASES = [
        'kw_h' => self::UNIT_KWH, 'kilowattheure' => self::UNIT_KWH, 'kilowattheures' => self::UNIT_KWH,
        'mw_h' => self::UNIT_MWH, 'megawattheure' => self::UNIT_MWH, 'megawattheures' => self::UNIT_MWH,
        'm_3' => self::UNIT_M3, 'm3n' => self::UNIT_M3, 'nm3' => self::UNIT_M3, 'm³' => self::UNIT_M3,
        'l' => self::UNIT_LITRE, 'litres' => self::UNIT_LITRE, 'liter' => self::UNIT_LITRE,
        'liters' => self::UNIT_LITRE, 'litre_s' => self::UNIT_LITRE, 't' => self::UNIT_TONNE,
        'tonnes' => self::UNIT_TONNE, 'tons' => self::UNIT_TONNE, 'kgs' => self::UNIT_KG,
    ];

    /** Durée maximale d'un relevé, en jours. */
    public const MAX_PERIOD_DAYS = 366;

    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_CSV = 'csv';

    public const ERROR_MISSING_PERIOD = 'missing_period';
    public const ERROR_PERIOD_ORDER = 'period_order';
    public const ERROR_PERIOD_FUTURE = 'period_future';
    public const ERROR_PERIOD_TOO_LONG = 'period_too_long';
    public const ERROR_MISSING_QUANTITY = 'missing_quantity';
    public const ERROR_NEGATIVE = 'negative';
    public const ERROR_OUT_OF_RANGE = 'out_of_range';
    public const ERROR_KWH_REQUIRED = 'kwh_required';

    /** Unité reconnue (clé, symbole ou écriture courante) ; illisible : « autre ». */
    public static function unit(mixed $value): string
    {
        if (!is_string($value)) {
            return self::UNIT_OTHER;
        }
        $raw = mb_strtolower(trim($value));
        if (in_array($raw, self::UNITS, true)) {
            return $raw;
        }
        $slug = trim((string) preg_replace('/[^a-z0-9³]+/u', '_', $raw), '_');
        if (in_array($slug, self::UNITS, true)) {
            return $slug;
        }

        return self::UNIT_ALIASES[$slug] ?? self::UNIT_OTHER;
    }

    /** L'unité se convertit-elle en kWh sans autre information ? */
    public static function isEnergyUnit(string $unit): bool
    {
        return isset(self::KWH_FACTORS[$unit]);
    }

    /** Quantité convertie en kWh (arrondie au millième), null si l'unité ne s'y prête pas. */
    public static function toKwh(?float $quantity, string $unit): ?float
    {
        if ($quantity === null || !self::isEnergyUnit($unit)) {
            return null;
        }

        return round($quantity * self::KWH_FACTORS[$unit], 3);
    }

    /**
     * kWh du relevé : conversion pour une unité d'énergie, sinon la valeur saisie.
     *
     * @param array<string, mixed> $fields
     */
    public static function kwh(array $fields): ?float
    {
        $unit = self::unit($fields['unit'] ?? '');
        if (self::isEnergyUnit($unit)) {
            return self::toKwh(NumberRules::number($fields['quantity'] ?? null), $unit);
        }

        return NumberRules::number($fields['kwh'] ?? null);
    }

    /** Nombre de jours de la période, bornes comprises ; 0 si une date manque ou si l'ordre est faux. */
    public static function days(?string $start, ?string $end): int
    {
        $from = $start === null ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        $to = $end === null ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', $end);
        if ($from === false || $to === false || $to < $from) {
            return 0;
        }

        return (int) $from->diff($to)->days + 1;
    }

    /**
     * Erreur de saisie, ou chaîne vide : période complète, dans l'ordre, commencée, d'un an au plus ;
     * quantité positive et dans les bornes ; kWh donnés pour une unité qui n'est pas une énergie.
     *
     * @param array<string, mixed> $fields
     */
    public static function error(array $fields, string $today): string
    {
        $start = NumberRules::date($fields['period_start'] ?? null);
        $end = NumberRules::date($fields['period_end'] ?? null);
        if ($start === null || $end === null) {
            return self::ERROR_MISSING_PERIOD;
        }
        if ($end < $start) {
            return self::ERROR_PERIOD_ORDER;
        }
        if ($start > $today) {
            return self::ERROR_PERIOD_FUTURE;
        }
        if (self::days($start, $end) > self::MAX_PERIOD_DAYS) {
            return self::ERROR_PERIOD_TOO_LONG;
        }

        return self::quantityError($fields);
    }

    /** @param array<string, mixed> $fields */
    private static function quantityError(array $fields): string
    {
        $quantity = NumberRules::number($fields['quantity'] ?? null);
        if ($quantity === null) {
            return self::ERROR_MISSING_QUANTITY;
        }
        $kwh = self::kwh($fields);
        foreach ([$quantity, $kwh] as $value) {
            if ($value !== null && $value < 0) {
                return self::ERROR_NEGATIVE;
            }
            if ($value !== null && $value > NumberRules::MAX_ABS) {
                return self::ERROR_OUT_OF_RANGE;
            }
        }

        return $kwh === null ? self::ERROR_KWH_REQUIRED : '';
    }
}
