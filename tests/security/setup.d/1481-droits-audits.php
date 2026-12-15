<?php

/**
 * Issue #1481 : droit de la rubrique « Audits et preuves ». Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-audits.sh.
 *
 * - Les profils de la matrice reçoivent le droit de la rubrique avec la valeur de leur droit commun
 *   du SMSI, comme la migration le fait pour les profils existants.
 * - Profil « Securite ISO - audits seuls » (compte iso-audits, entité A) : lecture de la seule
 *   rubrique « Audits et preuves », aucun autre droit du plugin.
 * - audit_rights_pages : chaque page des rubriques de menu, avec « audit » vrai si elle relève du
 *   droit des audits et que ce droit seul suffit à l'ouvrir (les constats de certification exigent
 *   aussi la lecture des non-conformités).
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
        'Securite ISO - registres sensibles seuls' => 0,
        'Securite ISO - sans registres sensibles'  => ALLSTANDARDRIGHT,
        'Securite ISO - sans droit'                => 0,
        'Securite ISO - formations seules'         => 0,
        'Securite ISO - risques seuls'             => 0,
        'Securite ISO - fournisseurs seuls'        => 0,
    ] as $profileName => $auditRights
) {
    $matrixProfile = new Profile();
    if ($matrixProfile->getFromDBByCrit(['name' => $profileName])) {
        ProfileRight::updateProfileRights((int) $matrixProfile->getID(), [SectionRights::AUDIT => $auditRights]);
    }
}

$ids['user_audit_only'] = $userId('iso-audits', $a, $profileId('Securite ISO - audits seuls', [
    Installer::RIGHT_NAME                => 0,
    SectionRights::AUDIT                 => READ,
    SectionRights::SUPPLIER              => 0,
    SectionRights::RISK                  => 0,
    SectionRights::PEOPLE                => 0,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
    // Pièces des preuves : documents de GLPI.
    'document'                           => READ,
]));

// Classe dont le droit décide d'une page : la page elle-même, ou celle dont une page sans classe
// emprunte les droits (option « rights_of »).
$auditRightOf = static function (string $key): string {
    $class = explode('#', $key)[0];
    if (!class_exists($class)) {
        $class = (string) (Sections::page($class)['rights_of'] ?? '');
    }
    if ($class === '' || !defined($class . '::RIGHTNAME')) {
        return '';
    }

    return (string) constant($class . '::RIGHTNAME');
};
// Droits du profil « audits seuls », pour savoir si une page du droit des audits lui suffit.
$auditOnlyProfile = new Profile();
$auditOnlyProfile->getFromDBByCrit(['name' => 'Securite ISO - audits seuls']);
$auditOnlyRights = ['id' => $auditOnlyProfile->getID(), 'interface' => 'central']
    + array_map('intval', ProfileRight::getProfileRights((int) $auditOnlyProfile->getID()));
$auditOnlyOpens = static function (string $key) use ($auditOnlyRights): bool {
    $class = explode('#', $key)[0];
    if (!class_exists($class)) {
        $class = (string) (Sections::page($class)['rights_of'] ?? '');
    }
    if ($class === '' || !method_exists($class, 'canView')) {
        return true;
    }
    $saved = $_SESSION['glpiactiveprofile'];
    $_SESSION['glpiactiveprofile'] = $auditOnlyRights;
    try {
        return (bool) $class::canView();
    } finally {
        $_SESSION['glpiactiveprofile'] = $saved;
    }
};
$auditRightsPages = [];
foreach ($ids['menu_pages'] ?? [] as $menuPage) {
    $key = (string) $menuPage['key'];
    $auditRightsPages[] = [
        'url'   => $menuPage['url'],
        'audit' => $auditRightOf($key) === SectionRights::AUDIT && $auditOnlyOpens($key)
            // Issue #1481 : le tableau de bord s'ouvre a tout profil qui a une rubrique.
            || $key === Dashboard::class,
        'none'  => (bool) $menuPage['none'],
        'menu'  => !$menuPage['sub'] && !str_contains($key, '#'),
    ];
}
$ids['audit_rights_pages'] = $auditRightsPages;
