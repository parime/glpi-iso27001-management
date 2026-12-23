<?php

/**
 * Issue #1506 (lot 2) : situations d'urgence environnementales (ISO 14001, 8.2). Fragment inclus par
 * tests/security/setup.php après 1506-aspects-environnementaux.php (ordre alphabétique), dont il
 * reprend les aspects et les comptes iso-env, iso-env-sans-norme et iso-env-sans-rubrique. Lu par
 * access-matrix.d/1506-urgences-environnementales.sh et xss-check.d/1506-urgences-environnementales.sh.
 *
 * Une situation d'urgence dans l'entité A (« Urgence environnementale A », liée à l'aspect de A) et une
 * dans l'entité B. Dates fixes. Rien n'est créé au second passage : les situations sont retrouvées.
 */

use GlpiPlugin\Grcmanager\Install\EnvironmentalEmergencyTables;

foreach (['A' => $a, 'B' => $b] as $suffixEmergency1506 => $entityEmergency1506) {
    $ids['environmental_emergency_' . $suffixEmergency1506] = $insertOnce(EnvironmentalEmergencyTables::TABLE, [
        'entities_id'             => $entityEmergency1506,
        'name'                    => 'Urgence environnementale ' . $suffixEmergency1506,
        'environmentalaspects_id' => (int) $ids['environmental_aspect_' . $suffixEmergency1506],
        'scenario'                => 'Scenario 1506-' . $suffixEmergency1506,
        'exercise_months'         => 12,
        'last_exercise_date'      => '2026-01-15',
        'last_exercise_result'    => 'success',
        'next_exercise_date'      => '2027-01-15',
    ]);
}
