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
use GlpiPlugin\Grcmanager\Services\Export\HeaderedCsvReader;

/**
 * Issue #1812, lot 3 : lecture d'un fichier CSV de relevés de consommation d'énergie, sans accès à
 * la base (testée unitairement). Séparateur « ; » ou « , » détecté sur l'en-tête, en-têtes français
 * ou anglais, lignes invalides rapportées avec leur numéro plutôt qu'ignorées en silence.
 *
 * Colonnes : debut et fin de période (AAAA-MM-JJ ou JJ/MM/AAAA), quantite et unite (obligatoires),
 * energie, kwh (obligatoire si l'unité n'est pas une énergie : m3, litres, kg), usage (nom d'un usage
 * énergétique), lieu (nom ou nom complet d'un lieu GLPI), materiel (nom d'un élément du parc) et
 * commentaire. Les noms sont rapprochés de la base au moment de l'import, pas ici.
 */
final class EnergyConsumptionCsv
{
    private const HEADERS = [
        'period_start' => ['debut', 'date_debut', 'start', 'period_start', 'from', 'du'],
        'period_end'   => ['fin', 'date_fin', 'end', 'period_end', 'to', 'au'],
        'energy_type'  => ['energie', 'energy', 'energy_type', 'type'],
        'quantity'     => ['quantite', 'quantity', 'consommation', 'consumption', 'valeur', 'value'],
        'unit'         => ['unite', 'unit'],
        'kwh'          => ['kwh', 'energie_kwh', 'kwh_equivalent'],
        'use'          => ['usage', 'use', 'usage_energetique', 'energy_use'],
        'location'     => ['lieu', 'location', 'site', 'local'],
        'asset'        => ['materiel', 'asset', 'equipement', 'equipment', 'element', 'item'],
        'comment'      => ['commentaire', 'comment', 'remarque', 'note'],
    ];

    private const ENERGY_ALIASES = [
        'electricite' => EnergyUseRules::ENERGY_ELECTRICITY, 'elec' => EnergyUseRules::ENERGY_ELECTRICITY,
        'gaz' => EnergyUseRules::ENERGY_GAS, 'gas' => EnergyUseRules::ENERGY_GAS,
        'gaz_naturel' => EnergyUseRules::ENERGY_GAS,
        'fioul' => EnergyUseRules::ENERGY_FUEL, 'fuel' => EnergyUseRules::ENERGY_FUEL,
        'gazole' => EnergyUseRules::ENERGY_FUEL, 'diesel' => EnergyUseRules::ENERGY_FUEL,
        'carburant' => EnergyUseRules::ENERGY_FUEL,
        'chaleur' => EnergyUseRules::ENERGY_HEAT, 'reseau_de_chaleur' => EnergyUseRules::ENERGY_HEAT,
        'heat' => EnergyUseRules::ENERGY_HEAT, 'district_heating' => EnergyUseRules::ENERGY_HEAT,
        'renouvelable' => EnergyUseRules::ENERGY_RENEWABLE, 'solaire' => EnergyUseRules::ENERGY_RENEWABLE,
        'solar' => EnergyUseRules::ENERGY_RENEWABLE, 'bois' => EnergyUseRules::ENERGY_RENEWABLE,
        'autre' => EnergyUseRules::ENERGY_OTHER,
    ];

    /**
     * @return array{rows: list<array{line: int, period_start: string, period_end: string,
     *     energy_type: string, quantity: float, unit: string, kwh: float, use: string, location: string,
     *     asset: string, comment: string}>, errors: list<array{line: int, message: string}>}
     */
    public static function parse(string $content, string $today): array
    {
        return HeaderedCsvReader::read(
            $content,
            self::HEADERS,
            ['period_start', 'period_end', 'quantity', 'unit'],
            static fn (array $values, int $number): array|string => self::buildRow($values, $number, $today)
        );
    }

    /** Énergie reconnue (clé ou écriture courante, en français ou en anglais) ; sinon « autre ». */
    public static function energy(string $value): string
    {
        $slug = HeaderedCsvReader::slug($value);

        return in_array($slug, EnergyUseRules::ENERGIES, true)
            ? $slug
            : (self::ENERGY_ALIASES[$slug] ?? EnergyUseRules::ENERGY_OTHER);
    }

    /**
     * @param array<string, string> $values
     * @return array{line: int, period_start: string, period_end: string, energy_type: string,
     *     quantity: float, unit: string, kwh: float, use: string, location: string, asset: string,
     *     comment: string}|string ligne prête, ou code d'erreur (EnergyConsumptionRules ou invalid_date)
     */
    private static function buildRow(array $values, int $number, string $today): array|string
    {
        $start = HeaderedCsvReader::date($values['period_start'] ?? '');
        $end = HeaderedCsvReader::date($values['period_end'] ?? '');
        if ($start === false || $end === false) {
            return 'invalid_date';
        }
        $fields = [
            'period_start' => $start,
            'period_end'   => $end,
            'quantity'     => NumberRules::number($values['quantity'] ?? ''),
            'unit'         => EnergyConsumptionRules::unit($values['unit'] ?? ''),
            'kwh'          => NumberRules::number($values['kwh'] ?? ''),
        ];
        $error = EnergyConsumptionRules::error($fields, $today);
        if ($error !== '') {
            return $error;
        }

        return [
            'line'         => $number,
            'period_start' => (string) $start,
            'period_end'   => (string) $end,
            'energy_type'  => self::energy($values['energy_type'] ?? ''),
            'quantity'     => (float) $fields['quantity'],
            'unit'         => $fields['unit'],
            'kwh'          => (float) EnergyConsumptionRules::kwh($fields),
            'use'          => mb_substr($values['use'] ?? '', 0, 255),
            'location'     => mb_substr($values['location'] ?? '', 0, 255),
            'asset'        => mb_substr($values['asset'] ?? '', 0, 255),
            'comment'      => mb_substr($values['comment'] ?? '', 0, 2000),
        ];
    }
}
