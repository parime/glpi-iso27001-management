<?php

/**
 * Issue #1507 (lot 5) : éléments de sortie non conformes (ISO 9001, 8.7). Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1507-elements-non-conformes.sh et
 * xss-check.d/1507-elements-non-conformes.sh.
 *
 * - un élément ouvert dans l'entité A (« Sortie non conforme A ») et un dans l'entité B ;
 * - iso-sortie-nc : rubrique « Qualité » complète, accès ISO 9001, entité A ;
 * - iso-sortie-nc-sans-norme : même rubrique, sans l'accès à ISO 9001 ;
 * - iso-sortie-nc-sans-rubrique : accès ISO 9001 et droit commun, sans la rubrique « Qualité ».
 * La norme ISO 9001 reste inactive dans le jeu de données : le fragment de la matrice l'active le temps
 * de ses contrôles. Rien n'est créé au second passage : éléments, profils et comptes sont retrouvés.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\NonconformingOutputTables;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

foreach (['A' => $a, 'B' => $b] as $suffixOutput1507 => $entityOutput1507) {
    $ids['nc_output_' . $suffixOutput1507] = $insertOnce(NonconformingOutputTables::TABLE, [
        'entities_id'    => $entityOutput1507,
        'name'           => 'Sortie non conforme ' . $suffixOutput1507,
        'detection_date' => '2020-01-01',
        'quantity'       => 'Lot 1507-' . $suffixOutput1507,
        'status'         => 'open',
    ]);
}

$outputRights1507 = static function (array $granted): array {
    return $granted + array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
    ];
};
$ids['user_nc_output'] = $userId(
    'iso-sortie-nc',
    $a,
    $profileId('Securite ISO - sorties non conformes', $outputRights1507([
        SectionRights::QUALITY  => ALLSTANDARDRIGHT,
        StandardRights::ISO9001 => READ,
    ]))
);
$ids['user_nc_output_no_standard'] = $userId(
    'iso-sortie-nc-sans-norme',
    $a,
    $profileId(
        'Securite ISO - sorties non conformes sans norme',
        $outputRights1507([SectionRights::QUALITY => ALLSTANDARDRIGHT])
    )
);
$ids['user_nc_output_no_section'] = $userId(
    'iso-sortie-nc-sans-rubrique',
    $a,
    $profileId('Securite ISO - sorties non conformes sans qualite', $outputRights1507([
        StandardRights::ISO9001 => READ,
        Installer::RIGHT_NAME   => ALLSTANDARDRIGHT,
    ]))
);
