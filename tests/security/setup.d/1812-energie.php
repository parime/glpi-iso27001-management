<?php

/**
 * Issue #1812 : rubrique « Énergie (ISO 50001) ». Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1812-energie.sh et xss-check.d/1812-energie.sh.
 *
 * - dans les entités A et B : un usage énergétique (« Usage energetique A »), un indicateur de
 *   performance énergétique (« Indicateur energetique A ») et une action énergie (« Action energie A ») ;
 * - iso-energie : rubrique « Énergie » complète, accès ISO 50001, entité A ;
 * - iso-energie-sans-norme : même rubrique, sans l'accès à ISO 50001 ;
 * - iso-energie-sans-rubrique : accès ISO 50001 et droit commun, sans la rubrique.
 * Les comptes ont un nom (« Energie fictif »), comme ceux des fragments 1506 et 1508. La norme ISO 50001
 * reste inactive dans le jeu de données : le fragment de la matrice l'active le temps de ses contrôles.
 * Dates fixes. Rien n'est créé au second passage : fiches, profils et comptes sont retrouvés.
 */

use GlpiPlugin\Grcmanager\Install\EnergyTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

foreach (['A' => $a, 'B' => $b] as $suffixEnergy1812 => $entityEnergy1812) {
    $ids['energy_use_' . $suffixEnergy1812] = $insertOnce(EnergyTables::USES, [
        'entities_id'         => $entityEnergy1812,
        'name'                => 'Usage energetique ' . $suffixEnergy1812,
        'energy_type'         => 'electricity',
        'use_category'        => 'it',
        'annual_consumption'  => 120000,
        'is_significant'      => 1,
        'significance_reason' => 'consumption',
        'review_months'       => 12,
        'last_review_date'    => '2026-01-15',
        'next_review_date'    => '2027-01-15',
    ]);
    $ids['energy_indicator_' . $suffixEnergy1812] = $insertOnce(EnergyTables::INDICATORS, [
        'entities_id'       => $entityEnergy1812,
        'name'              => 'Indicateur energetique ' . $suffixEnergy1812,
        'energyuses_id'     => (int) $ids['energy_use_' . $suffixEnergy1812],
        'unit'              => 'kWh',
        'direction'         => 'decrease',
        'baseline_value'    => 10000,
        'baseline_start'    => '2025-01-01',
        'baseline_end'      => '2025-12-31',
        'target_value'      => 9000,
        'measure_months'    => 3,
        'last_value'        => 9500,
        'last_measure_date' => '2026-01-15',
        'next_measure_date' => '2026-04-15',
        'target_reached'    => 0,
    ]);
    $ids['energy_action_' . $suffixEnergy1812] = $insertOnce(EnergyTables::ACTIONS, [
        'entities_id'         => $entityEnergy1812,
        'name'                => 'Action energie ' . $suffixEnergy1812,
        'energyuses_id'       => (int) $ids['energy_use_' . $suffixEnergy1812],
        'energyindicators_id' => (int) $ids['energy_indicator_' . $suffixEnergy1812],
        'due_date'            => '2026-06-30',
        'status'              => 'planned',
        'expected_savings'    => 5000,
    ]);
    // Lot 3 : relevé de consommation de l'usage.
    $ids['energy_consumption_' . $suffixEnergy1812] = $insertOnce(EnergyTables::CONSUMPTIONS, [
        'entities_id'   => $entityEnergy1812,
        'name'          => 'Releve energie ' . $suffixEnergy1812,
        'energyuses_id' => (int) $ids['energy_use_' . $suffixEnergy1812],
        'energy_type'   => 'electricity',
        'period_start'  => '2026-01-01',
        'period_end'    => '2026-01-31',
        'quantity'      => 10,
        'unit'          => 'mwh',
        'kwh'           => 10000,
        'source'        => 'manual',
    ]);
}

$energyRights1812 = static function (array $granted): array {
    return $granted + array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
    ];
};
$ids['user_energy'] = $userId(
    'iso-energie',
    $a,
    $profileId('Securite ISO - energie', $energyRights1812([
        SectionRights::ENERGY    => ALLSTANDARDRIGHT,
        StandardRights::ISO50001 => READ,
    ]))
);
$ids['user_energy_no_standard'] = $userId(
    'iso-energie-sans-norme',
    $a,
    $profileId(
        'Securite ISO - energie sans norme',
        $energyRights1812([SectionRights::ENERGY => ALLSTANDARDRIGHT])
    )
);
$ids['user_energy_no_section'] = $userId(
    'iso-energie-sans-rubrique',
    $a,
    $profileId('Securite ISO - energie sans rubrique', $energyRights1812([
        StandardRights::ISO50001 => READ,
        Installer::RIGHT_NAME    => ALLSTANDARDRIGHT,
    ]))
);
foreach (['user_energy', 'user_energy_no_standard', 'user_energy_no_section'] as $keyUser1812) {
    $DB->update(
        'glpi_users',
        ['realname' => 'Energie fictif', 'firstname' => $keyUser1812],
        ['id' => $ids[$keyUser1812]]
    );
}
