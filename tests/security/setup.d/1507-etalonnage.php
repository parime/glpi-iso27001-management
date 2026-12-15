<?php

/**
 * Issue #1507 (lot 4) : équipements de mesure (ISO 9001, 7.1.5). Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1507-etalonnage.sh et xss-check.d/1507-etalonnage.sh.
 *
 * - plan d'étalonnage du « PC securite A » (entité A) avec un étalonnage, et du « PC securite B » ;
 * - iso-etalonnage : rubrique « Qualité » complète, accès ISO 9001, lecture des ordinateurs, entité A ;
 * - iso-etalonnage-sans-norme : même rubrique, sans l'accès à ISO 9001 ;
 * - iso-etalonnage-sans-rubrique : accès ISO 9001 et droit commun, sans la rubrique « Qualité ».
 * La norme ISO 9001 reste inactive dans le jeu de données : le fragment de la matrice l'active le temps
 * de ses contrôles. Rien n'est créé au second passage : plans, profils et comptes sont retrouvés.
 */

use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\Install\CalibrationTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

foreach (['A' => $a, 'B' => $b] as $suffix1507 => $entity1507) {
    $ids['calibration_plan_' . $suffix1507] = $insertOnce(CalibrationTables::PLANS, [
        'entities_id'        => $entity1507,
        'itemtype'           => 'Computer',
        'items_id'           => (int) $ids['computer_' . $suffix1507],
        'periodicity_months' => 12,
        'alert_days'         => 30,
        'next_due_date'      => '2020-01-01',
    ]);
}
$ids['calibration_record_A'] = $insertOnce(CalibrationTables::RECORDS, [
    CalibrationPlan::FK     => (int) $ids['calibration_plan_A'],
    'entities_id'           => $a,
    'calibration_date'      => '2019-01-01',
    'due_date'              => '2020-01-01',
    'result'                => 'nonconforming',
    'performer'             => 'Laboratoire securite 1507',
    'certificate_reference' => 'CERT-1507-A',
]);

$quality1507 = static function (array $granted): array {
    $rights = array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
        'computer'                 => READ,
    ];

    return $granted + $rights;
};
$ids['user_quality'] = $userId('iso-etalonnage', $a, $profileId('Securite ISO - qualite', $quality1507([
    SectionRights::QUALITY  => ALLSTANDARDRIGHT,
    StandardRights::ISO9001 => READ,
])));
$ids['user_quality_no_standard'] = $userId(
    'iso-etalonnage-sans-norme',
    $a,
    $profileId('Securite ISO - qualite sans norme', $quality1507([SectionRights::QUALITY => ALLSTANDARDRIGHT]))
);
$ids['user_no_quality'] = $userId(
    'iso-etalonnage-sans-rubrique',
    $a,
    $profileId('Securite ISO - sans qualite', $quality1507([
        StandardRights::ISO9001 => READ,
        Installer::RIGHT_NAME   => ALLSTANDARDRIGHT,
    ]))
);
