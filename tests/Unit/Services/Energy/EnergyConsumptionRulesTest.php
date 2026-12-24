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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Energy;

use GlpiPlugin\Grcmanager\Services\Energy\EnergyConsumptionCsv as Csv;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyConsumptionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyUseRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1812, lot 3 : règles des relevés de consommation (unités, conversion en kWh, période,
 * erreurs) et lecture du fichier CSV (séparateur, en-têtes français ou anglais, dates, nombres à
 * virgule, lignes refusées avec leur numéro).
 */
final class EnergyConsumptionRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testUnitsAndConversion(): void
    {
        $this->assertSame(Rules::UNIT_KWH, Rules::unit('kWh'));
        $this->assertSame(Rules::UNIT_MWH, Rules::unit(' MWh '));
        $this->assertSame(Rules::UNIT_M3, Rules::unit('m³'));
        $this->assertSame(Rules::UNIT_LITRE, Rules::unit('L'));
        $this->assertSame(Rules::UNIT_OTHER, Rules::unit('stères'));
        $this->assertSame(Rules::UNIT_OTHER, Rules::unit(null));
        $this->assertTrue(Rules::isEnergyUnit(Rules::UNIT_GJ));
        $this->assertFalse(Rules::isEnergyUnit(Rules::UNIT_M3));
        $this->assertSame(12500.0, Rules::toKwh(12.5, Rules::UNIT_MWH));
        $this->assertSame(277.778, Rules::toKwh(1.0, Rules::UNIT_GJ));
        $this->assertNull(Rules::toKwh(10.0, Rules::UNIT_LITRE));
        $this->assertNull(Rules::toKwh(null, Rules::UNIT_KWH));
        // Unité d'énergie : la conversion l'emporte sur une valeur saisie ; sinon la valeur saisie.
        $this->assertSame(2000.0, Rules::kwh(['quantity' => '2', 'unit' => 'mwh', 'kwh' => '5']));
        $this->assertSame(10500.0, Rules::kwh(['quantity' => '1000', 'unit' => 'm3', 'kwh' => '10 500']));
        $this->assertNull(Rules::kwh(['quantity' => '1000', 'unit' => 'm3']));
    }

    public function testPeriodAndErrors(): void
    {
        $this->assertSame(31, Rules::days('2026-01-01', '2026-01-31'));
        $this->assertSame(1, Rules::days('2026-01-01', '2026-01-01'));
        $this->assertSame(0, Rules::days('2026-02-01', '2026-01-01'));
        $this->assertSame(0, Rules::days(null, '2026-01-01'));
        $valid = ['period_start' => '2026-01-01', 'period_end' => '2026-01-31', 'quantity' => '10', 'unit' => 'kwh'];
        $this->assertSame('', Rules::error($valid, self::TODAY));
        $cases = [
            Rules::ERROR_MISSING_PERIOD   => ['period_end' => ''],
            Rules::ERROR_PERIOD_ORDER     => ['period_end' => '2025-12-31'],
            Rules::ERROR_PERIOD_FUTURE    => ['period_start' => '2026-03-11', 'period_end' => '2026-03-31'],
            Rules::ERROR_PERIOD_TOO_LONG  => ['period_start' => '2024-12-31', 'period_end' => '2026-01-01'],
            Rules::ERROR_MISSING_QUANTITY => ['quantity' => 'abc'],
            Rules::ERROR_NEGATIVE         => ['quantity' => '-1'],
            Rules::ERROR_OUT_OF_RANGE     => ['quantity' => '999999999999'],
            Rules::ERROR_KWH_REQUIRED     => ['unit' => 'litre'],
        ];
        foreach ($cases as $expected => $change) {
            $this->assertSame($expected, Rules::error(array_merge($valid, $change), self::TODAY), $expected);
        }
        // Une année bissextile entière (366 jours) reste acceptée.
        $leap = array_merge($valid, ['period_start' => '2024-01-01', 'period_end' => '2024-12-31']);
        $this->assertSame('', Rules::error($leap, self::TODAY));
    }

    public function testCsvParsing(): void
    {
        $csv = "\xEF\xBB\xBF" . implode("\r\n", [
            'Début,Fin,Énergie,Quantité,Unité,kWh,Usage,Lieu,Matériel,Commentaire',
            '2026-01-01,2026-01-31,Électricité,"18,4",MWh,,Salle serveurs,Bâtiment A,PDU-01,Facture',
            '01/02/2026,28/02/2026,gaz,2350,m3,24675,,,,',
            '',
            '2026-02-01,2026-02-28,fioul,100,L,,,,,',
            '2026-02-30,2026-03-01,gaz,1,kWh,,,,,',
        ]);
        $parsed = Csv::parse($csv, self::TODAY);
        $this->assertCount(2, $parsed['rows']);
        $first = $parsed['rows'][0];
        $this->assertSame(2, $first['line']);
        $this->assertSame(EnergyUseRules::ENERGY_ELECTRICITY, $first['energy_type']);
        $this->assertSame(18400.0, $first['kwh']);
        $this->assertSame('Salle serveurs', $first['use']);
        $this->assertSame('Bâtiment A', $first['location']);
        $this->assertSame('PDU-01', $first['asset']);
        $second = $parsed['rows'][1];
        $this->assertSame('2026-02-01', $second['period_start']);
        $this->assertSame(EnergyUseRules::ENERGY_GAS, $second['energy_type']);
        $this->assertSame(24675.0, $second['kwh']);
        $this->assertSame(
            [['line' => 5, 'message' => Rules::ERROR_KWH_REQUIRED], ['line' => 6, 'message' => 'invalid_date']],
            $parsed['errors']
        );

        $this->assertSame(
            [['line' => 1, 'message' => 'missing_columns']],
            Csv::parse("nom;valeur\nx;1", self::TODAY)['errors']
        );
        $this->assertSame([['line' => 1, 'message' => 'empty']], Csv::parse("\n\n", self::TODAY)['errors']);
        $this->assertSame(EnergyUseRules::ENERGY_HEAT, Csv::energy('Réseau de chaleur'));
        $this->assertSame(EnergyUseRules::ENERGY_OTHER, Csv::energy('plutonium'));
    }
}
