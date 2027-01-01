<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Glpi\Dashboard\Dashboard;

/**
 * Issue #247 : entrée « Tableau de bord » du menu GRC & Conformité.
 */
final class DashboardMenuTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    public function testMenuTitleAndFirstEntryOpenTheDashboard(): void
    {
        global $PLUGIN_HOOKS;

        $url = \GlpiPlugin\Grcmanager\Dashboard::getSearchURL(false);
        $this->assertSame('/plugins/grcmanager/front/dashboard.php', $url);
        $this->assertSame($url, \GlpiPlugin\Grcmanager\Menu::getMenuContent()['page']);

        $entries = $PLUGIN_HOOKS['menu_toadd']['grcmanager']['grcmanager'];
        $this->assertSame(\GlpiPlugin\Grcmanager\Dashboard::class, $entries[1], 'Juste après le titre du menu.');
    }

    /**
     * Rubriques regroupant plusieurs écrans d'un même travail : une seule entrée de menu, les
     * autres écrans en sous-pages (options GLPI) de la rubrique.
     */
    public function testGroupedScreensAreSubPagesOfASingleEntry(): void
    {
        global $PLUGIN_HOOKS;

        // Issue #540 : le registre DORA n'apparaît qu'avec son référentiel, optionnel (annulé avec la transaction).
        \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('dora', true);
        // Issue #1038 : registres ReCyF et ACN, sous-pages de « Réglementations » avec NIS2 et leur déclinaison.
        // Issue #1255 : registre NIS2 Portugal, même place.
        // Issue #621 : systèmes d'IA, sous-page de « Réglementations » avec AI Act.
        // Issue #1809 : produits CRA, sous-page de « Réglementations » avec le Cyber Resilience Act.
        // Issue #1871 : registre IEC 62443, même place.
        // Issue #1872 : registre BSI C5, même place que les registres nationaux.
        // Issue #1874 : registre ENS, même place.
        // Issue #1903 : analyses de risque ciblées, sous-page de « Réglementations » avec PCI DSS.
        // Issue #1883 : registre CaRE, même place que NIS2 Portugal.
        // Issue #1882 : registre II 901, même place.
        // Issue #1870 : registre TISAX, même place.
        // Issues #1872 et #1884 : registres BSI C5 et Cyber Essentials, même place que les registres nationaux.
        // Issue #1885 : registres NIST SP 800-53 et CMMC, même place.
        // Issue #1901 : rubrique « Accords de service » ; issue #1879 : équipements radio (RED, EN 18031).
        $frameworks = [
            'nis2', 'recyf', 'acn_it', 'dl125_pt', 'ai_act', 'cra', 'bsi_c5', 'ens_es', 'pci_dss', 'care', 'ii901',
            // Issue #1882 : registre RGS, même place.
            'rgs',
            'tisax', 'iec62443', 'iso20000', 'en18031', 'cyber_essentials', 'nist_80053', 'cmmc',
            // Issue #1886 : registre Swift CSCF, même place.
            'swift_cscf',
        ];
        foreach ($frameworks as $framework) {
            \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled($framework, true);
        }
        // Issue #1877 : registre ISO/IEC 27035, sous-page de « Incidents de sécurité ».
        \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso27035', true);
        // Issue #856 : surface d'attaque externe, sous-page de « Sécurité du parc » une fois le module activé.
        \GlpiPlugin\Grcmanager\ExternalAttackSurface::saveSettings(
            true,
            \GlpiPlugin\Grcmanager\ExternalAttackSurface::DEFAULT_BUDGET
        );
        // Issue #1876 : registre ISO/IEC 27036, sous-page de « Sécurité des fournisseurs ».
        \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso27036', true);
        // Issue #1878 : grille des risques des systèmes d'IA, sous-page de « Réglementations ».
        \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('iso23894', true);
        // Issue #874 : page de confiance, sous-page de « Organisation du SMSI » une fois activée.
        \GlpiPlugin\Grcmanager\TrustCenter::saveSettings([\GlpiPlugin\Grcmanager\TrustCenter::ENABLED_KEY => 1]);
        // Issue #1441 : registre des signalements, sous-page de « Organisation du SMSI » une fois le canal
        // ouvert, pour un profil qui a le droit dédié (accordé à aucun profil par défaut).
        \GlpiPlugin\Grcmanager\WhistleblowChannel::saveSettings([
            \GlpiPlugin\Grcmanager\WhistleblowChannel::ENABLED_KEY => 1,
            \GlpiPlugin\Grcmanager\WhistleblowChannel::ENTITY_KEY  => 0,
        ]);
        $wbRight = \GlpiPlugin\Grcmanager\WhistleblowReport::RIGHTNAME;
        $savedWbRight = (int) ($_SESSION['glpiactiveprofile'][$wbRight] ?? 0);
        $_SESSION['glpiactiveprofile'][$wbRight] = READ;
        // Issue #862 : état des services, sous-page de « Crise et continuité » une fois activé.
        \GlpiPlugin\Grcmanager\ServiceStatus::saveSettings(['enabled' => '1']);
        // Issue #840 : virtualisation, sous-page de « Sécurité du parc » une fois un hyperviseur configuré.
        \GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections::save(0, [
            'source'     => 'proxmox',
            'url'        => 'https://pve.example.test:8006',
            'identity'   => 'audit@pve!grc',
            'secret'     => 'secret-fictif',
            'verify_tls' => true,
        ]);
        // Issue #839 : conformité des postes, sous-page de « Sécurité du parc » une fois une lecture cochée.
        \GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig::save(
            'exemple.onmicrosoft.com',
            '11111111-2222-3333-4444-555555555555',
            'secret-fictif',
            false
        );
        \GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig::saveFromPost([
            'endpoint_settings'       => '1',
            'endpoint_intune_enabled' => '1',
        ]);
        // Issue #1445 : signalements des fournisseurs, sous-page de « Sécurité des fournisseurs » une fois
        // activés.
        \GlpiPlugin\Grcmanager\SupplierReport::setEnabled(true);
        \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::reset();
        // Issue #1893 : TLPT, sous-page du programme de tests DORA une fois l'entité désignée et le droit donné.
        \GlpiPlugin\Grcmanager\DoraTestingConfig::save(['designated' => true]);
        $tlptRight = \GlpiPlugin\Grcmanager\DoraTlpt::RIGHTNAME;
        $savedTlptRight = $_SESSION['glpiactiveprofile'][$tlptRight] ?? 0;
        $_SESSION['glpiactiveprofile'][$tlptRight] = READ;
        // Issue #1873 : objets cibles IT-Grundschutz, une fois un catalogue du BSI importé (ici inventé) et activé.
        $grundschutz = \GlpiPlugin\Grcmanager\CustomFramework::import(0, ['name' => 'PHPUnit GS', 'version' => '1'], [[
            'line' => 1, 'code' => 'XX.1', 'theme' => 'Fictif', 'title' => 'PHPUnit', 'description' => '',
            'annex_a' => [], 'module' => 'XX Fictif', 'obligation' => 'must', 'security_level' => 'normal',
            'target_categories' => '',
        ]])['id'];
        \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled(
            \GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog::key($grundschutz),
            true
        );
        // Issue #1893 : une rubrique entière dépend de DORA, activé après le chargement du plugin ; les entrées
        // sont recalculées comme à la requête suivante.
        $this->assertNotEmpty($PLUGIN_HOOKS['menu_toadd']['grcmanager'] ?? []);
        \GlpiPlugin\Grcmanager\Navigation\Sections::reset();
        $toAdd = \GlpiPlugin\Grcmanager\Navigation\Sections::menuToAdd();
        $entries = array_merge(...array_values($toAdd));
        $this->assertSame(count($entries), count(array_unique($entries)), 'Aucune entrée en double.');
        foreach (\GlpiPlugin\Grcmanager\Menu::sections() as $parent => $children) {
            // Issues #1039 et #1041 : une rubrique d'un secteur du cœur (Parc, Assistance...) a son entrée
            // dans ce secteur ; aucune sous-page n'a d'entrée propre, quel que soit le secteur.
            // Issue #1507 : rubrique propre à une norme inactive (Qualité sans ISO 9001) : aucune entrée.
            $section = \GlpiPlugin\Grcmanager\Navigation\Sections::sectionOf($parent);
            if ($section !== null && !$section::enabled()) {
                continue;
            }
            $sector = \GlpiPlugin\Grcmanager\Navigation\Sections::locate($parent)['sector'] ?? 'grcmanager';
            $sectorEntries = $toAdd[$sector] ?? [];
            $this->assertContains($parent, $sectorEntries, "$parent : la rubrique a son entrée.");
            $options = $parent::getMenuContent()['options'] ?? [];
            foreach ($children as $child) {
                $this->assertNotContains($child, $entries, "$child : pas d'entrée propre.");
                $this->assertArrayHasKey($child, $options, "$child : sous-page de $parent.");
            }
        }
        $this->assertSame(
            'Automated technical checks',
            \GlpiPlugin\Grcmanager\ComplianceAudit::getTypeName()
        );
        $_SESSION['glpiactiveprofile'][$wbRight] = $savedWbRight;
        $_SESSION['glpiactiveprofile'][$tlptRight] = $savedTlptRight;
        \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::reset();
    }

    /**
     * Issue #375 : un droit propre à une sous-page suffit à la trouver dans le menu (DPO avec le seul
     * droit RGPD), sans rien montrer d'autre de la rubrique.
     */
    public function testSubPageRightAloneKeepsItInTheMenuWithoutOpeningTheRest(): void
    {
        $control = \GlpiPlugin\Grcmanager\Control::$rightname;
        $gdpr = \GlpiPlugin\Grcmanager\ProcessingActivity::RIGHTNAME;
        $saved = $_SESSION['glpiactiveprofile'];
        try {
            foreach (array_keys($_SESSION['glpiactiveprofile']) as $right) {
                if (str_starts_with((string) $right, 'plugin_grcmanager')) {
                    $_SESSION['glpiactiveprofile'][$right] = 0;
                }
            }
            $this->assertFalse(
                \GlpiPlugin\Grcmanager\Control::getMenuContent(),
                'Sans aucun droit du plugin : aucune entrée.'
            );

            // Issue #1038 : le registre RGPD a sa propre rubrique « Vie privée (RGPD) ».
            $_SESSION['glpiactiveprofile'][$gdpr] = READ;
            $this->assertFalse(
                \GlpiPlugin\Grcmanager\Control::getMenuContent(),
                'Le droit RGPD seul ne montre pas la SoA.'
            );
            $menu = \GlpiPlugin\Grcmanager\ProcessingActivity::getMenuContent();
            $this->assertIsArray($menu);
            $this->assertSame(
                \GlpiPlugin\Grcmanager\ProcessingActivity::getSearchURL(false),
                $menu['section_page'],
                'Le registre des traitements garde son onglet.'
            );
            $this->assertSame(
                [
                    \GlpiPlugin\Grcmanager\DataSubjectRequest::class,
                    // Issue #1907 : durées de conservation, même droit RGPD.
                    \GlpiPlugin\Grcmanager\RetentionRule::class,
                    // Issue #620 : registre des violations, même droit RGPD.
                    \GlpiPlugin\Grcmanager\DataBreach::class,
                    // Issue #615 : transferts hors EEE et sous-traitants ultérieurs, même droit RGPD.
                    \GlpiPlugin\Grcmanager\TransferAssessment::class,
                    \GlpiPlugin\Grcmanager\SubProcessor::class,
                    // Issue #1899 : communications de données à des tiers, même droit RGPD.
                    \GlpiPlugin\Grcmanager\DataDisclosure::class,
                ],
                array_keys($menu['options']),
                'Les seules sous-pages couvertes par le droit RGPD.'
            );

            $_SESSION['glpiactiveprofile'][$gdpr] = 0;
            $_SESSION['glpiactiveprofile'][$control] = READ;
            $menu = \GlpiPlugin\Grcmanager\Control::getMenuContent();
            $this->assertArrayNotHasKey('parent_hidden', $menu);
            $this->assertFalse(
                \GlpiPlugin\Grcmanager\ProcessingActivity::getMenuContent(),
                'Le droit général ne donne pas accès au registre RGPD.'
            );
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
    }

    public function testDefaultDashboardIsVisibleToTheAdministrator(): void
    {
        $dashboard = new Dashboard(\GlpiPlugin\Grcmanager\Dashboard::getDashboardKey());
        $this->assertTrue($dashboard->canViewCurrent());
    }
}
