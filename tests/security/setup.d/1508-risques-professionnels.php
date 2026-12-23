<?php

/**
 * Issue #1508 (lot 1) : dangers et risques professionnels (ISO 45001, 6.1.2). Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1508-risques-professionnels.sh et
 * xss-check.d/1508-risques-professionnels.sh.
 *
 * - un risque dans l'entité A (« Risque professionnel A ») et un dans l'entité B ;
 * - iso-sst : rubrique « Santé et sécurité au travail » complète, accès ISO 45001, entité A ;
 * - iso-sst-sans-norme : même rubrique, sans l'accès à ISO 45001 ;
 * - iso-sst-sans-rubrique : accès ISO 45001 et droit commun, sans la rubrique.
 * Les comptes ont un nom (« Sst fictif ») : la liste paginée de la conformité du personnel (50 par
 * page, triée par nom) garde ainsi le « Collaborateur securite A » en première page, avant les comptes
 * sans nom.
 * La norme ISO 45001 reste inactive dans le jeu de données : le fragment de la matrice l'active le
 * temps de ses contrôles. Rien n'est créé au second passage : risques, profils et comptes sont retrouvés.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\OccupationalRiskTables;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

foreach (['A' => $a, 'B' => $b] as $suffixRisk1508 => $entityRisk1508) {
    $ids['occupational_risk_' . $suffixRisk1508] = $insertOnce(OccupationalRiskTables::TABLE, [
        'entities_id'     => $entityRisk1508,
        'name'            => 'Risque professionnel ' . $suffixRisk1508,
        'work_unit'       => 'Unite 1508-' . $suffixRisk1508,
        'hazard_category' => 'falls',
        'severity'        => 3,
        'probability'     => 3,
        'initial_score'   => 9,
        'current_level'   => 'high',
        'status'          => 'identified',
    ]);
}

$hseRights1508 = static function (array $granted): array {
    return $granted + array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
    ];
};
$ids['user_hse'] = $userId(
    'iso-sst',
    $a,
    $profileId('Securite ISO - sante et securite', $hseRights1508([
        SectionRights::HSE       => ALLSTANDARDRIGHT,
        StandardRights::ISO45001 => READ,
    ]))
);
$ids['user_hse_no_standard'] = $userId(
    'iso-sst-sans-norme',
    $a,
    $profileId(
        'Securite ISO - sante et securite sans norme',
        $hseRights1508([SectionRights::HSE => ALLSTANDARDRIGHT])
    )
);
$ids['user_hse_no_section'] = $userId(
    'iso-sst-sans-rubrique',
    $a,
    $profileId('Securite ISO - sante et securite sans rubrique', $hseRights1508([
        StandardRights::ISO45001 => READ,
        Installer::RIGHT_NAME    => ALLSTANDARDRIGHT,
    ]))
);
foreach (['user_hse', 'user_hse_no_standard', 'user_hse_no_section'] as $keyUser1508) {
    $DB->update('glpi_users', ['realname' => 'Sst fictif', 'firstname' => $keyUser1508], ['id' => $ids[$keyUser1508]]);
}
