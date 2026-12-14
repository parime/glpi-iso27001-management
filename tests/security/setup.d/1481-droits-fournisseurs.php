<?php

/**
 * Issue #1481 : droit de la rubrique « Sécurité des fournisseurs ». Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-fournisseurs.sh.
 *
 * - Les profils de la matrice reçoivent le droit de la rubrique avec la valeur de leur droit des
 *   registres sensibles, comme la migration le fait pour les profils existants.
 * - Profil « Securite ISO - fournisseurs seuls » (compte iso-fournisseurs, entité A) : lecture de la
 *   seule rubrique « Sécurité des fournisseurs », et des fournisseurs de GLPI, aucun autre droit du
 *   plugin.
 * - supplier_rights_pages : chaque page des rubriques de menu, avec « supplier » vrai si elle relève
 *   du droit de la rubrique.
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
        'Securite ISO - risques seuls'             => 0,
    ] as $profileName => $supplierRights
) {
    $matrixProfile = new Profile();
    if ($matrixProfile->getFromDBByCrit(['name' => $profileName])) {
        ProfileRight::updateProfileRights((int) $matrixProfile->getID(), [SectionRights::SUPPLIER => $supplierRights]);
    }
}

$ids['user_supplier_only'] = $userId('iso-fournisseurs', $a, $profileId('Securite ISO - fournisseurs seuls', [
    Installer::RIGHT_NAME                => 0,
    SectionRights::SUPPLIER              => READ,
    SectionRights::RISK                  => 0,
    SectionRights::PEOPLE                => 0,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
    // Fiches des fournisseurs de GLPI (Gestion > Fournisseurs), où l'onglet sécurité s'affiche.
    'supplier'                           => READ,
    'contact_enterprise'                 => READ,
]));

// Classe dont le droit décide d'une page : la page elle-même, ou celle dont une page sans classe
// emprunte les droits (option « rights_of »).
$supplierRightOf = static function (string $key): string {
    $class = explode('#', $key)[0];
    if (!class_exists($class)) {
        $class = (string) (Sections::page($class)['rights_of'] ?? '');
    }
    if ($class === '' || !defined($class . '::RIGHTNAME')) {
        return '';
    }

    return (string) constant($class . '::RIGHTNAME');
};
$supplierRightsPages = [];
foreach ($ids['menu_pages'] ?? [] as $menuPage) {
    $supplierRightsPages[] = [
        'url'      => $menuPage['url'],
        'supplier' => $supplierRightOf((string) $menuPage['key']) === SectionRights::SUPPLIER
            // Issue #1481 : le tableau de bord s'ouvre a tout profil qui a une rubrique.
            || $menuPage['key'] === Dashboard::class,
        'none'     => (bool) $menuPage['none'],
        'menu'     => !$menuPage['sub'] && !str_contains((string) $menuPage['key'], '#'),
    ];
}
$ids['supplier_rights_pages'] = $supplierRightsPages;
