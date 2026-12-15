<?php

/**
 * Issue #1481 : droit de la rubrique « Risques » (et « Analyses de risques »). Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-risques.sh.
 *
 * - Les profils de la matrice reçoivent le droit de la rubrique avec la valeur de leur droit des
 *   registres sensibles, comme la migration le fait pour les profils existants : gestionnaire,
 *   lecteur et « registres sensibles seuls » gardent les risques, « sans registres sensibles » et
 *   « sans droit » restent sans.
 * - Profil « Securite ISO - risques seuls » (compte iso-risques, entité A) : lecture de la seule
 *   rubrique « Risques », aucun autre droit du plugin.
 * - risk_rights_pages : chaque page des rubriques de menu (liste de 1037-menu-sections.php), avec
 *   « risk » vrai si elle relève du droit de la rubrique : le profil « risques seuls » ne doit ouvrir
 *   qu'elles, et les pages ouvertes à toute session (« none ») ; « menu » vrai pour une entrée du
 *   menu latéral.
 *
 * Rien n'est créé au second passage : profils et compte sont retrouvés par leur nom.
 */

use GlpiPlugin\Grcmanager\Dashboard;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\SectionRights;

foreach (
    [
        'Securite ISO - gestionnaire A'            => ALLSTANDARDRIGHT,
        'Securite ISO - lecteur A'                 => READ,
        'Securite ISO - registres sensibles seuls' => READ,
        'Securite ISO - sans registres sensibles'  => 0,
        'Securite ISO - sans droit'                => 0,
        'Securite ISO - formations seules'         => 0,
    ] as $profileName => $riskRights
) {
    $matrixProfile = new Profile();
    if ($matrixProfile->getFromDBByCrit(['name' => $profileName])) {
        ProfileRight::updateProfileRights((int) $matrixProfile->getID(), [SectionRights::RISK => $riskRights]);
    }
}

$ids['user_risk_only'] = $userId('iso-risques', $a, $profileId('Securite ISO - risques seuls', [
    Installer::RIGHT_NAME                => 0,
    SectionRights::RISK                  => READ,
    SectionRights::PEOPLE                => 0,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
]));

// Classe dont le droit décide d'une page : la page elle-même, ou celle dont une page sans classe
// emprunte les droits (option « rights_of »).
$riskRightOf = static function (string $key): string {
    $class = explode('#', $key)[0];
    if (!class_exists($class)) {
        $class = (string) (Sections::page($class)['rights_of'] ?? '');
    }
    if ($class === '' || !defined($class . '::RIGHTNAME')) {
        return '';
    }

    return (string) constant($class . '::RIGHTNAME');
};
$riskRightsPages = [];
foreach ($ids['menu_pages'] ?? [] as $menuPage) {
    $riskRightsPages[] = [
        'url'  => $menuPage['url'],
        'risk' => $riskRightOf((string) $menuPage['key']) === SectionRights::RISK
            // Issue #1481 : le tableau de bord s'ouvre a tout profil qui a une rubrique.
            || $menuPage['key'] === Dashboard::class,
        'none' => (bool) $menuPage['none'],
        'menu' => !$menuPage['sub'] && !str_contains((string) $menuPage['key'], '#'),
    ];
}
$ids['risk_rights_pages'] = $riskRightsPages;
