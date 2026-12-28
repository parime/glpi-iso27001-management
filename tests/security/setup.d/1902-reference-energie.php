<?php

/**
 * Issue #1902 : variable pertinente, valeur d'un mois et référence normalisée validée des indicateurs
 * énergétiques A et B du fragment 1812-energie.php. Fragment inclus par tests/security/setup.php, lu
 * par access-matrix.d/1902-reference-energie.sh et xss-check.d/1902-reference-energie.sh. Dates fixes.
 */

use GlpiPlugin\Grcmanager\Install\EnergyBaselineTables;

$frozenEnergy1902 = static function (int $variableId, int $useId, string $name): string {
    $data = [];
    foreach ([400, 350, 300, 180, 90, 20, 0, 5, 60, 170, 290, 380] as $i => $degrees) {
        $data[] = [
            'month' => sprintf('2025-%02d', $i + 1), 'kwh' => 1000.0 + 5 * $degrees,
            'values' => [$variableId => (float) $degrees],
        ];
    }

    return (string) json_encode([
        'variables'     => [[
            'id' => $variableId, 'name' => $name, 'unit' => 'DJU', 'coefficient' => 5.0, 'error' => 0.1,
            'p' => 0.0001, 'vif' => 1.0, 'min' => 0.0, 'max' => 400.0,
        ]],
        'intercept'     => 1000.0,
        'n'             => 12,
        'r2'            => 0.98,
        'adjusted_r2'   => 0.978,
        'f_p'           => 0.0001,
        'residual_sd'   => 10.0,
        'min_r2'        => 0.5,
        'status'        => 'valid',
        'reasons'       => [],
        'series'        => ['electricity|0||0'],
        'energyuses_id' => $useId,
        'data'          => $data,
    ], JSON_PRESERVE_ZERO_FRACTION);
};
foreach (['A', 'B'] as $suffixEnergy1902) {
    $nameEnergy1902 = 'Degres-jours ' . $suffixEnergy1902;
    $variableEnergy1902 = $insertOnce(EnergyBaselineTables::VARIABLES, [
        'energyindicators_id' => (int) $ids['energy_indicator_' . $suffixEnergy1902],
        'name'                => $nameEnergy1902,
        'unit'                => 'DJU',
    ]);
    $ids['energy_variable_' . $suffixEnergy1902] = $variableEnergy1902;
    $insertOnce(EnergyBaselineTables::VALUES, [
        'energyvariables_id' => $variableEnergy1902, 'month' => '2026-01', 'value' => 350,
    ]);
    $ids['energy_baseline_' . $suffixEnergy1902] = $insertOnce(EnergyBaselineTables::BASELINES, [
        'energyindicators_id' => (int) $ids['energy_indicator_' . $suffixEnergy1902],
        'version'             => 1,
        'period_start'        => '2025-01-01',
        'period_end'          => '2025-12-31',
        'model'               => $frozenEnergy1902(
            $variableEnergy1902,
            (int) $ids['energy_use_' . $suffixEnergy1902],
            $nameEnergy1902
        ),
    ]);
}
