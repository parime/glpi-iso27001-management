<?php

/**
 * Issue #1037 : pages des rubriques de menu déclarées dans src/Navigation/Section/. Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/1037-menu-sections.sh.
 *
 * Pour chaque rubrique affichée et chacune de ses sous-pages vues par le super-admin : l'adresse de la
 * page, celle de sa rubrique (attendues dans le fil d'Ariane) et si le menu la montre à un profil sans
 * aucun droit du plugin (la page doit alors s'ouvrir ; sinon elle doit être refusée proprement).
 * Rien n'est créé : le fragment se relance sans effet.
 */

use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Navigation\Sections;

// Issue #1038 : le registre ReCyF est une sous-page de « Réglementations » quand sa déclinaison est
// cochée (setup.d/1053-recyf-declinaison.php, lu après ce fragment) : cochée dès ici, pour que la
// liste des pages soit la même au premier passage et quand le jeu de données est relancé.
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('nis2', true);
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('recyf', true);
// Issue #1255 : même chose pour le registre NIS2 Portugal (setup.d/1255-nis2-portugal.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('dl125_pt', true);
// Issue #1871 : même chose pour le registre IEC 62443 (setup.d/1871-iec-62443.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iec62443', true);
// Issue #1872 : même chose pour le registre BSI C5 (setup.d/1872-bsi-c5.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('bsi_c5', true);
// Issue #1874 : même chose pour le registre ENS (setup.d/1874-ens-espagne.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('ens_es', true);
// Issue #1883 : même chose pour le registre CaRE (setup.d/1883-care.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('care', true);
// Issue #1882 : même chose pour le registre II 901 (setup.d/1882-ii-901.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('ii901', true);
// Issue #1882 : même chose pour le registre RGS (setup.d/1882-rgs.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('rgs', true);
// Issue #1884 : même chose pour le registre Cyber Essentials (setup.d/1884-cyber-essentials.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('cyber_essentials', true);
// Issue #1809 : même chose pour les produits du Cyber Resilience Act (setup.d/1809-cra.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('cra', true);
// Issue #1903 : même chose pour les analyses de risque ciblées de PCI DSS (setup.d/1903-pci-tra.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('pci_dss', true);
// Issue #1870 : même chose pour le registre TISAX (setup.d/1870-tisax.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('tisax', true);
// Issue #1877 : même chose pour le registre ISO/IEC 27035 (setup.d/1877-iso-27035.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso27035', true);
// Issue #1885 : même chose pour les registres NIST SP 800-53 et CMMC (setup.d/1885-nist-800-53-cmmc.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('nist_80053', true);
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('cmmc', true);
// Issue #1886 : même chose pour le registre Swift CSCF (setup.d/1886-swift-cscf.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('swift_cscf', true);
// Issue #1445 : même chose pour les signalements des fournisseurs (setup.d/1445-supplier-report.php).
\Config::setConfigurationValues('plugin:grcmanager', ['supplier_report_enabled' => 1]);
// Issue #1876 : même chose pour le registre ISO/IEC 27036 (setup.d/1876-iso-27036.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso27036', true);
// Issue #1878 : même chose pour la grille des risques d'IA (setup.d/1878-risques-ia.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso23894', true);
// Issue #1901 : même chose pour les accords de service (setup.d/1810-iso20000.php et 1901-accords-service.php).
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso20000', true);
\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::reset();
Sections::reset();

$menuPages = [];
$profile = $_SESSION['glpiactiveprofile'];
// Droits du profil « sans droit » de la matrice (iso-sans-droit), tels quels ; à défaut, ceux du
// super-admin sans aucun droit du plugin.
$noRightProfile = new \Profile();
if ($noRightProfile->getFromDBByCrit(['name' => 'Securite ISO - sans droit'])) {
    $withoutPluginRights = [
        'id'        => $noRightProfile->getID(),
        'interface' => $noRightProfile->fields['interface'],
    ] + \ProfileRight::getProfileRights($noRightProfile->getID());
} else {
    $withoutPluginRights = $profile;
    foreach (array_keys($withoutPluginRights) as $right) {
        if (str_starts_with((string) $right, 'plugin_grcmanager')) {
            $withoutPluginRights[$right] = 0;
        }
    }
}
$visibleWithoutRights = static function (string $key, bool $isParent) use ($withoutPluginRights, $profile): bool {
    $_SESSION['glpiactiveprofile'] = $withoutPluginRights;
    try {
        if ($isParent) {
            $menu = $key::getMenuContent();

            return is_array($menu) && $menu !== [] && empty($menu['parent_hidden']);
        }

        return Menu::pageMenu($key) !== null;
    } finally {
        $_SESSION['glpiactiveprofile'] = $profile;
    }
};
foreach (Sections::all() as $section) {
    $parent = $section::parent();
    if (!$section::enabled()) {
        continue;
    }
    $parentMenu = $parent::getMenuContent();
    if (!is_array($parentMenu) || !isset($parentMenu['page']) || !empty($parentMenu['parent_hidden'])) {
        continue;
    }
    $menuPages[] = [
        'key'    => $parent,
        'url'    => (string) $parentMenu['page'],
        'parent' => (string) $parentMenu['page'],
        'sub'    => false,
        'none'   => $visibleWithoutRights($parent, true),
    ];
    // Issue #1038 : rubrique avec page d'accueil, son entrée mène à front/section.php ; la page propre
    // de la classe parente reste servie, avec le fil d'Ariane de la rubrique.
    if (isset($parentMenu['section_page'])) {
        $menuPages[] = [
            'key'    => $parent . '#page',
            'url'    => (string) $parentMenu['section_page'],
            'parent' => (string) $parentMenu['page'],
            'sub'    => false,
            'none'   => $visibleWithoutRights($parent, true),
        ];
    }
    foreach (array_keys(Sections::pages($parent)) as $key) {
        $menu = Menu::pageMenu($key);
        if ($menu === null || !isset($menu['page'])) {
            continue;
        }
        $menuPages[] = [
            'key'    => $key,
            'url'    => (string) $menu['page'],
            'parent' => (string) $parentMenu['page'],
            'sub'    => true,
            'none'   => $visibleWithoutRights($key, false),
        ];
    }
}
$ids['menu_pages'] = $menuPages;
