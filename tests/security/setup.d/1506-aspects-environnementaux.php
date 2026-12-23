<?php

/**
 * Issue #1506 (lot 1) : aspects et impacts environnementaux (ISO 14001, 6.1.2). Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1506-aspects-environnementaux.sh et
 * xss-check.d/1506-aspects-environnementaux.sh.
 *
 * - un aspect dans l'entité A (« Aspect environnemental A ») et un dans l'entité B ;
 * - iso-env : rubrique « Environnement » complète, accès ISO 14001, entité A ;
 * - iso-env-sans-norme : même rubrique, sans l'accès à ISO 14001 ;
 * - iso-env-sans-rubrique : accès ISO 14001 et droit commun, sans la rubrique.
 * Les comptes ont un nom (« Env fictif »), pour la même raison que ceux du fragment 1508 : la liste
 * paginée de la conformité du personnel garde le « Collaborateur securite A » en première page.
 * La norme ISO 14001 reste inactive dans le jeu de données : le fragment de la matrice l'active le
 * temps de ses contrôles. Rien n'est créé au second passage : aspects, profils et comptes sont retrouvés.
 */

use GlpiPlugin\Grcmanager\Install\EnvironmentalAspectTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

foreach (['A' => $a, 'B' => $b] as $suffixAspect1506 => $entityAspect1506) {
    $ids['environmental_aspect_' . $suffixAspect1506] = $insertOnce(EnvironmentalAspectTables::TABLE, [
        'entities_id'     => $entityAspect1506,
        'name'            => 'Aspect environnemental ' . $suffixAspect1506,
        'activity'        => 'Activite 1506-' . $suffixAspect1506,
        'aspect_category' => 'energy',
        'situation'       => 'normal',
        'severity'        => 3,
        'frequency'       => 4,
        'score'           => 12,
        'is_significant'  => 1,
        'status'          => 'identified',
    ]);
}

$envRights1506 = static function (array $granted): array {
    return $granted + array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME      => 0,
        Installer::SENSITIVE_RIGHT => 0,
        Installer::GDPR_RIGHT      => 0,
    ];
};
$ids['user_env'] = $userId(
    'iso-env',
    $a,
    $profileId('Securite ISO - environnement', $envRights1506([
        SectionRights::ENVIRONMENT => ALLSTANDARDRIGHT,
        StandardRights::ISO14001   => READ,
    ]))
);
$ids['user_env_no_standard'] = $userId(
    'iso-env-sans-norme',
    $a,
    $profileId(
        'Securite ISO - environnement sans norme',
        $envRights1506([SectionRights::ENVIRONMENT => ALLSTANDARDRIGHT])
    )
);
$ids['user_env_no_section'] = $userId(
    'iso-env-sans-rubrique',
    $a,
    $profileId('Securite ISO - environnement sans rubrique', $envRights1506([
        StandardRights::ISO14001 => READ,
        Installer::RIGHT_NAME    => ALLSTANDARDRIGHT,
    ]))
);
foreach (['user_env', 'user_env_no_standard', 'user_env_no_section'] as $keyUser1506) {
    $DB->update('glpi_users', ['realname' => 'Env fictif', 'firstname' => $keyUser1506], ['id' => $ids[$keyUser1506]]);
}
