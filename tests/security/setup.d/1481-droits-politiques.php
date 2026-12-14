<?php

/**
 * Issue #1481 : droit de la rubrique « Politiques et procédures ». Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-politiques.sh.
 *
 * - Les profils de la matrice reçoivent le droit de la rubrique avec la valeur de leur droit commun
 *   du SMSI, comme la migration le fait pour les profils existants.
 * - Profil « Securite ISO - politiques seules » (compte iso-politiques, entité A) : lecture de
 *   la seule rubrique « Politiques et procédures », aucun autre droit du plugin.
 * - policy_rights_pages : chaque page des rubriques de menu, avec « policy » vrai si elle
 *   relève du droit de la rubrique et que ce droit seul suffit à l'ouvrir.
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
        'Securite ISO - audits seuls'              => 0,
        'Securite ISO - amelioration seule'        => 0,
    ] as $profileName => $policyRights
) {
    $matrixProfile = new Profile();
    if ($matrixProfile->getFromDBByCrit(['name' => $profileName])) {
        ProfileRight::updateProfileRights(
            (int) $matrixProfile->getID(),
            [SectionRights::POLICY => $policyRights]
        );
    }
}

$policyOnlyProfileId = $profileId('Securite ISO - politiques seules', [
    Installer::RIGHT_NAME                => 0,
    SectionRights::POLICY                => READ,
    SectionRights::IMPROVEMENT           => 0,
    SectionRights::AUDIT                 => 0,
    SectionRights::SUPPLIER              => 0,
    SectionRights::RISK                  => 0,
    SectionRights::PEOPLE                => 0,
    'plugin_grcmanager_sensitive'        => 0,
    'plugin_grcmanager_gdpr'             => 0,
    'plugin_grcmanager_continuity'       => 0,
    'plugin_grcmanager_securityincident' => 0,
]);
$ids['user_policy_only'] = $userId('iso-politiques', $a, $policyOnlyProfileId);

// Classe dont le droit décide d'une page : la page elle-même, ou celle dont une page sans classe
// emprunte les droits (option « rights_of »).
$policyRightOf = static function (string $key): string {
    $class = explode('#', $key)[0];
    if (!class_exists($class)) {
        $class = (string) (Sections::page($class)['rights_of'] ?? '');
    }
    if ($class === '' || !defined($class . '::RIGHTNAME')) {
        return '';
    }

    return (string) constant($class . '::RIGHTNAME');
};
// Droits du profil « politiques seules », pour savoir si une page de la rubrique lui suffit.
$policyOnlyProfile = new Profile();
$policyOnlyProfile->getFromDBByCrit(['name' => 'Securite ISO - politiques seules']);
$policyOnlyRights = ['id' => $policyOnlyProfile->getID(), 'interface' => 'central']
    + array_map('intval', ProfileRight::getProfileRights((int) $policyOnlyProfile->getID()));
$policyOnlyOpens = static function (string $key) use ($policyOnlyRights): bool {
    $class = explode('#', $key)[0];
    if (!class_exists($class)) {
        $class = (string) (Sections::page($class)['rights_of'] ?? '');
    }
    if ($class === '' || !method_exists($class, 'canView')) {
        return true;
    }
    $saved = $_SESSION['glpiactiveprofile'];
    $_SESSION['glpiactiveprofile'] = $policyOnlyRights;
    try {
        return (bool) $class::canView();
    } finally {
        $_SESSION['glpiactiveprofile'] = $saved;
    }
};
$policyRightsPages = [];
foreach ($ids['menu_pages'] ?? [] as $menuPage) {
    $key = (string) $menuPage['key'];
    $policyRightsPages[] = [
        'url'         => $menuPage['url'],
        'policy'      => $policyRightOf($key) === SectionRights::POLICY && $policyOnlyOpens($key)
            // Issue #1481 : le tableau de bord s'ouvre a tout profil qui a une rubrique.
            || $key === Dashboard::class,
        'none'        => (bool) $menuPage['none'],
        'menu'        => !$menuPage['sub'] && !str_contains($key, '#'),
    ];
}
$ids['policy_rights_pages'] = $policyRightsPages;
