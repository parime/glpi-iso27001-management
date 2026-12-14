<?php

/**
 * Issue #1478 : droits par rubrique. Fragment inclus par tests/security/setup.php (jeu de données),
 * lu par access-matrix.d/1478-droits-par-rubrique.sh.
 *
 * - Les profils de la matrice reçoivent le droit de la rubrique « Personnes et sensibilisation »
 *   avec la valeur de leur droit commun du SMSI, comme la migration le fait pour les profils
 *   existants : gestionnaire, lecteur et « sans registres sensibles » gardent les formations.
 * - Profil « Securite ISO - formations seules » (compte iso-formations, entité A) : lecture de la
 *   seule rubrique « Personnes et sensibilisation » (et des utilisateurs, que la conformité du
 *   personnel exige), aucun autre droit du plugin.
 * - section_rights_pages : chaque page des rubriques de menu (liste de 1037-menu-sections.php), avec
 *   « people » vrai si elle relève du droit de la rubrique : le profil formations ne doit ouvrir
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
        'Securite ISO - gestionnaire A'          => ALLSTANDARDRIGHT,
        'Securite ISO - lecteur A'               => READ,
        'Securite ISO - sans registres sensibles' => ALLSTANDARDRIGHT,
        'Securite ISO - sans droit'              => 0,
    ] as $profileName => $peopleRights
) {
    $matrixProfile = new Profile();
    if ($matrixProfile->getFromDBByCrit(['name' => $profileName])) {
        ProfileRight::updateProfileRights((int) $matrixProfile->getID(), [SectionRights::PEOPLE => $peopleRights]);
    }
}

$ids['user_people_only'] = $userId('iso-formations', $a, $profileId('Securite ISO - formations seules', [
    Installer::RIGHT_NAME                => 0,
    SectionRights::PEOPLE                => READ,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
    'user'                               => READ,
]));

// Classe dont le droit décide d'une page : la page elle-même, ou celle dont une page sans classe
// emprunte les droits (option « rights_of »).
$rightOf = static function (string $key): string {
    $class = explode('#', $key)[0];
    if (!class_exists($class)) {
        $class = (string) (Sections::page($class)['rights_of'] ?? '');
    }
    if ($class === '' || !defined($class . '::RIGHTNAME')) {
        return '';
    }

    return (string) constant($class . '::RIGHTNAME');
};
$sectionRightsPages = [];
foreach ($ids['menu_pages'] ?? [] as $menuPage) {
    $sectionRightsPages[] = [
        'url'    => $menuPage['url'],
        'people' => $rightOf((string) $menuPage['key']) === SectionRights::PEOPLE
            // Issue #1481 : le tableau de bord s'ouvre a tout profil qui a une rubrique.
            || $menuPage['key'] === Dashboard::class,
        'none'   => (bool) $menuPage['none'],
        // Entrée du menu latéral (pas une sous-page ni la page propre d'une rubrique à page d'accueil).
        'menu'   => !$menuPage['sub'] && !str_contains((string) $menuPage['key'], '#'),
    ];
}
$ids['section_rights_pages'] = $sectionRightsPages;
