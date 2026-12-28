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

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\BusinessData;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\CrisisContinuity;
use GlpiPlugin\Grcmanager\CrisisExercise;
use GlpiPlugin\Grcmanager\CrisisMessageTemplate;
use GlpiPlugin\Grcmanager\CrisisScenario;
use GlpiPlugin\Grcmanager\Iso27035Requirement;
use GlpiPlugin\Grcmanager\Menu;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Playbook;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\SentinelOneAlert;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1041 : « Assistance > Incidents de sécurité » (juste après Changements, outils en onglets)
 * et « Assistance > Crise et continuité » (juste après, page d'accueil à cartes) ; les actions
 * SentinelOne d'exploitation ne sont plus dans la configuration.
 */
final class AssistanceSectionsTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sections::reset();
    }

    protected function tearDown(): void
    {
        Sections::reset();
        parent::tearDown();
    }

    public function testSecurityIncidentToolsAreTabsOfTheirSection(): void
    {
        $pages = array_keys(Sections::pages(PluginGrcmanagerSecurityIncident::class));
        // Issue #1877 : registre ISO/IEC 27035, montré quand le référentiel est activé.
        $this->assertSame(
            [Playbook::class, Iso27035Requirement::class, SecurityIncidentEdrImport::class, AuditLog::class],
            $pages
        );
        foreach ($pages as $page) {
            $this->assertSame(
                ['helpdesk', PluginGrcmanagerSecurityIncident::class, $page],
                Menu::sectorPath($page),
                "$page : fil d'Ariane Assistance > Incidents de sécurité."
            );
        }
        // Plus de liens d'en-tête vers ces outils : ce sont des onglets.
        $menu = PluginGrcmanagerSecurityIncident::getMenuContent();
        $this->assertIsArray($menu);
        $links = implode(' ', array_map('strval', (array) ($menu['links'] ?? [])));
        $this->assertStringNotContainsString('playbook.php', $links);
        $this->assertStringNotContainsString('securityincidentedrimport.php', $links);
        $this->assertStringNotContainsString('auditlog.php', $links);
        $this->assertStringNotContainsString('crisismessagetemplate.php', $links);
        $this->assertArrayHasKey(Playbook::class, $menu['options'] ?? []);
    }

    public function testCrisisAndContinuitySectionGathersTheCrisisScreens(): void
    {
        $pages = array_keys(Sections::pages(CrisisContinuity::class));
        $this->assertSame([
            BusinessProcess::class,
            // Issue #1329 : données métier, juste après les processus qui les utilisent.
            BusinessData::class,
            CrisisScenario::class,
            // Issue #1083 : plans de continuité et de reprise, groupe « Se préparer ».
            ContinuityPlan::class,
            CrisisExercise::class,
            CrisisContinuity::RECOVERY_PROGRAMME,
            CrisisMessageTemplate::class,
            // Issue #862 : état des services, groupe « Communiquer » (affiché une fois activé).
            \GlpiPlugin\Grcmanager\ServiceStatus::class,
        ], $pages);
        // Issue #1329 : 7 onglets au plus ; issue #862 : l'onglet replié de la BIA (processus et données
        // métier) ne compte que pour un onglet de la barre.
        // Barre réelle : l'onglet « Vue d'ensemble » de la page parente compte aussi (parcours des pages).
        $this->assertLessThanOrEqual(Sections::MAX_PAGES, Sections::tabCount(CrisisContinuity::class) + 1);
        foreach ($pages as $page) {
            $this->assertSame(['helpdesk', CrisisContinuity::class, $page], Menu::sectorPath($page), "$page");
        }
        // Retirés de la rubrique « Opérations » du menu GRC.
        $operations = array_keys(Sections::pages(AccessReview::class));
        foreach ([BusinessProcess::class, CrisisScenario::class, CrisisExercise::class] as $moved) {
            $this->assertNotContains($moved, $operations, "$moved : plus dans Opérations.");
        }
    }

    public function testEntriesFollowChangesInTheAssistanceMenu(): void
    {
        $incident = strtolower(PluginGrcmanagerSecurityIncident::class);
        $crisis = strtolower(CrisisContinuity::class);
        // GLPI ajoute les entrées des plugins à la fin du secteur.
        $menu = ['helpdesk' => ['content' => [
            'ticket'          => [],
            'problem'         => [],
            'change'          => [],
            'recurrentchange' => [],
            $incident         => [],
            $crisis           => [],
        ]]];
        $enabled = (bool) SecurityIncidentModuleConfig::load()['securityincident_enabled'];
        // Module des incidents désactivé : son entrée n'est pas au menu, Crise et continuité suit Changements.
        $this->assertSame(
            $enabled
                ? ['ticket', 'problem', 'change', $incident, $crisis, 'recurrentchange']
                : ['ticket', 'problem', 'change', $crisis, $incident, 'recurrentchange'],
            array_keys(Sections::reorderMenu($menu)['helpdesk']['content'])
        );

        // Incidents absents du menu (droit manquant) : Crise et continuité prend leur place.
        unset($menu['helpdesk']['content'][$incident]);
        $this->assertSame(
            ['ticket', 'problem', 'change', $crisis, 'recurrentchange'],
            array_keys(Sections::reorderMenu($menu)['helpdesk']['content'])
        );
    }

    public function testOverviewShowsGroupedCardsForTheProfile(): void
    {
        $this->assertTrue(CrisisContinuity::canView());
        $menu = CrisisContinuity::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertSame('/plugins/grcmanager/front/crisiscontinuity.php', $menu['page']);
        $groups = CrisisContinuity::hubData(date('Y-m-d'));
        $this->assertCount(3, $groups);
        $urls = [];
        foreach ($groups as $group) {
            $this->assertNotSame([], $group['cards']);
            foreach ($group['cards'] as $card) {
                $urls[] = (string) $card['url'];
            }
        }
        // Issue #1329 : carte des données métier.
        $this->assertCount(7, $urls);

        // Sans aucun droit du plugin : ni page, ni carte.
        $saved = $_SESSION['glpiactiveprofile'];
        try {
            foreach (array_keys($_SESSION['glpiactiveprofile']) as $right) {
                if (str_starts_with((string) $right, 'plugin_grcmanager')) {
                    $_SESSION['glpiactiveprofile'][$right] = 0;
                }
            }
            $this->assertFalse(CrisisContinuity::canView());
            $this->assertSame([], CrisisContinuity::hubData(date('Y-m-d')));
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
    }

    public function testSentinelOneOperationsLeftTheConfiguration(): void
    {
        $config = SentinelOneAlert::configData();
        $this->assertArrayNotHasKey('review_url', $config);
        $this->assertArrayNotHasKey('agents', $config);
        // Issue #1797 : réglages par connexion (adresse, présence de la clé), plus une seule console.
        $this->assertArrayHasKey('connections', $config);
        $this->assertArrayHasKey('timeout', $config);

        $template = (string) file_get_contents(dirname(__DIR__, 2) . '/templates/config/blocks/_sentinelone.html.twig');
        $this->assertStringNotContainsString('fetch_sentinelone_now', $template);
        $this->assertStringNotContainsString('review_url', $template);
        $form = (string) file_get_contents(
            dirname(__DIR__, 2) . '/templates/config/_sentinelone_connection_form.html.twig'
        );
        $this->assertStringContainsString('test_sentinelone_connection', $form);
        // Issue #850 : la carte de revue est commune aux EDR ; le préfixe s1 vient de reviewData().
        $import = (string) file_get_contents(dirname(__DIR__, 2) . '/templates/_edr_vendor_review.html.twig');
        $this->assertStringContainsString('{{ review.prefix }}_fetch_now', $import);
        $this->assertStringContainsString('_edr_vendor_review.html.twig', (string) file_get_contents(
            dirname(__DIR__, 2) . '/templates/edr_import.html.twig'
        ));
    }
}
