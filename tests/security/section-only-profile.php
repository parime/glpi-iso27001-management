<?php

/**
 * Issue #1481 : jeu de données commun des profils « une seule rubrique » de la matrice d'accès,
 * inclus par les fragments setup.d/1481-droits-<rubrique>.php (aucun fragment ne le recopie).
 *
 * La fonction renvoyée :
 * - recrée le droit de la rubrique par la migration elle-même (SectionRightsTables::create()) :
 *   chaque profil du jeu de données reçoit la valeur du droit que la rubrique suivait, comme à la
 *   mise à jour ;
 * - crée (ou retrouve) le profil $profileName avec la seule lecture de la rubrique, et son compte
 *   $login dans l'entité $entity ; issue #1529 : avec l'accès au SMSI, la norme de toutes les
 *   données du jeu de test, et aucune autre norme ;
 * - renvoie l'identifiant du compte et, pour chaque page des rubriques de menu (clé menu_pages),
 *   « open » vrai si le profil l'ouvre avec ses seuls droits (hors pages ouvertes à toute session).
 */

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;

return static function (
    string $right,
    string $profileName,
    string $login,
    int $entity,
    callable $profileId,
    callable $userId,
    array $menuPages
): array {
    global $DB;

    $DB->delete('glpi_profilerights', ['name' => $right]);
    SectionRightsTables::create($right);

    $rights = array_fill_keys(SectionRights::names(), 0) + array_fill_keys(StandardRights::names(), 0) + [
        Installer::RIGHT_NAME                => 0,
        Installer::SENSITIVE_RIGHT           => 0,
        Installer::GDPR_RIGHT                => 0,
        Installer::CONTINUITY_RIGHT          => 0,
        'plugin_grcmanager_securityincident' => 0,
    ];
    $rights[$right] = READ;
    // Issue #1481 : lecture des tableaux de bord de GLPI (droit natif « dashboard »), qu'un profil
    // d'utilisateur a d'ordinaire : sans elle, GLPI ne montre pas le tableau de bord du plugin
    // (Dashboard::canViewCurrent()), ni ses cartes.
    $rights['dashboard'] = READ;
    $rights[StandardRights::ISO27001] = READ;
    $profile = (int) $profileId($profileName, $rights);
    $session = ['id' => $profile, 'interface' => 'central']
        + array_map('intval', ProfileRight::getProfileRights($profile));

    // Classe d'une page, ou celle dont elle emprunte les droits (« rights_of ») ; sans méthode
    // canView(), la page relève du profil si elle déclare le droit de la rubrique.
    $opens = static function (string $key) use ($session, $right): bool {
        $class = explode('#', $key)[0];
        if (!class_exists($class)) {
            $class = (string) (Sections::page($class)['rights_of'] ?? '');
        }
        if ($class === '' || !class_exists($class)) {
            return false;
        }
        if (!method_exists($class, 'canView')) {
            return defined($class . '::RIGHTNAME') && constant($class . '::RIGHTNAME') === $right;
        }
        $before = $_SESSION['glpiactiveprofile'];
        $_SESSION['glpiactiveprofile'] = $session;
        try {
            return (bool) $class::canView();
        } finally {
            $_SESSION['glpiactiveprofile'] = $before;
        }
    };

    // Entrée d'une rubrique à page d'accueil (front/section.php) : ouverte avec la page parente ou
    // avec un seul de ses écrans, par exemple les dérogations, rangées sous « Risques », pour le
    // profil des mesures ; chaque écran est jugé comme ci-dessus.
    $entryOpens = static function (string $key) use ($opens): bool {
        $section = str_contains($key, '#') || !class_exists($key) ? null : Sections::sectionOf($key);
        if ($section === null || !$section::hub() || $opens($key)) {
            return $opens($key);
        }
        foreach (Sections::pages($key) as $page => $options) {
            if ((bool) ($options['active'] ?? true) && $opens((string) $page)) {
                return true;
            }
        }

        return false;
    };

    return [
        'user'  => (int) $userId($login, $entity, $profile),
        'pages' => array_map(
            static fn (array $page): array => [
                'url'  => $page['url'],
                'open' => !$page['none'] && $entryOpens((string) $page['key']),
                'none' => (bool) $page['none'],
                'menu' => !$page['sub'] && !str_contains((string) $page['key'], '#'),
            ],
            $menuPages
        ),
    ];
};
