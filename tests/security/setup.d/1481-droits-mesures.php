<?php

/**
 * Issue #1481 : droit de la rubrique « Mesures de sécurité (SoA) ». Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1481-droits-mesures.sh.
 *
 * - Le droit est recréé par la migration elle-même (SectionRightsTables::create()) : chaque profil
 *   du jeu de données reçoit la valeur de son droit commun du SMSI, comme à la mise à jour.
 * - Profil « Securite ISO - mesures seules » (compte iso-mesures, entité A) : lecture de la seule
 *   rubrique des mesures, aucun autre droit du plugin.
 * - control_rights_pages : chaque page des rubriques de menu, avec « control » vrai si le profil
 *   « mesures seules » l'ouvre.
 *
 * Rien n'est créé au second passage : profil et compte sont retrouvés par leur nom.
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\SectionRights;

$DB->delete('glpi_profilerights', ['name' => SectionRights::CONTROL]);
SectionRightsTables::create(SectionRights::CONTROL);

$controlOnlyRights = array_fill_keys(SectionRights::names(), 0) + [
    Installer::RIGHT_NAME                => 0,
    Installer::SENSITIVE_RIGHT           => 0,
    Installer::GDPR_RIGHT                => 0,
    Installer::CONTINUITY_RIGHT          => 0,
    'plugin_grcmanager_securityincident' => 0,
];
$controlOnlyRights[SectionRights::CONTROL] = READ;
$controlOnlyProfile = $profileId('Securite ISO - mesures seules', $controlOnlyRights);
$ids['user_control_only'] = $userId('iso-mesures', $a, $controlOnlyProfile);

// Une page (hors pages ouvertes à toute session) relève du profil si sa classe, ou celle dont elle
// emprunte les droits (« rights_of »), l'ouvre avec ses seuls droits ; sans méthode canView(), si
// elle déclare le droit des mesures.
$controlSession = ['id' => $controlOnlyProfile, 'interface' => 'central']
    + array_map('intval', ProfileRight::getProfileRights($controlOnlyProfile));
$controlOpens = static function (string $key) use ($controlSession): bool {
    $class = explode('#', $key)[0];
    if (!class_exists($class)) {
        $class = (string) (Sections::page($class)['rights_of'] ?? '');
    }
    if ($class === '' || !class_exists($class)) {
        return false;
    }
    if (!method_exists($class, 'canView')) {
        return defined($class . '::RIGHTNAME') && constant($class . '::RIGHTNAME') === SectionRights::CONTROL;
    }
    $before = $_SESSION['glpiactiveprofile'];
    $_SESSION['glpiactiveprofile'] = $controlSession;
    try {
        return (bool) $class::canView();
    } finally {
        $_SESSION['glpiactiveprofile'] = $before;
    }
};
$ids['control_rights_pages'] = array_map(
    static fn (array $page): array => [
        'url'     => $page['url'],
        'control' => !$page['none'] && $controlOpens((string) $page['key']),
        'none'    => (bool) $page['none'],
        'menu'    => !$page['sub'] && !str_contains((string) $page['key'], '#'),
    ],
    $ids['menu_pages'] ?? []
);
