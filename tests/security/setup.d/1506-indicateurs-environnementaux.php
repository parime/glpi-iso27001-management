<?php

/**
 * Issue #1506 (lot 3) : indicateurs de performance environnementale (ISO 14001, 6.2 et 9.1.1). Fragment
 * inclus par tests/security/setup.php après 1506-aspects-environnementaux.php (ordre alphabétique), dont
 * il reprend les aspects et les comptes iso-env, iso-env-sans-norme et iso-env-sans-rubrique. Lu par
 * access-matrix.d/1506-indicateurs-environnementaux.sh et xss-check.d/1506-indicateurs-environnementaux.sh.
 *
 * Un indicateur dans l'entité A (« Indicateur environnemental A », lié à l'aspect de A) et un dans
 * l'entité B. Dates fixes. Rien n'est créé au second passage : les indicateurs sont retrouvés.
 */

use GlpiPlugin\Grcmanager\Install\EnvironmentalIndicatorTables;

foreach (['A' => $a, 'B' => $b] as $suffixIndicator1506 => $entityIndicator1506) {
    $ids['environmental_indicator_' . $suffixIndicator1506] = $insertOnce(EnvironmentalIndicatorTables::TABLE, [
        'entities_id'             => $entityIndicator1506,
        'name'                    => 'Indicateur environnemental ' . $suffixIndicator1506,
        'environmentalaspects_id' => (int) $ids['environmental_aspect_' . $suffixIndicator1506],
        'area'                    => 'energy',
        'unit'                    => 'MWh',
        'direction'               => 'decrease',
        'target_value'            => 100,
        'measure_months'          => 3,
        'last_value'              => 120,
        'last_measure_date'       => '2026-01-15',
        'next_measure_date'       => '2026-04-15',
        'target_reached'          => 0,
    ]);
}
