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
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\ConsistencyCheck;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\IsmsWording;
use GlpiPlugin\Grcmanager\Maturity;
use GlpiPlugin\Grcmanager\Services\Context\ContextItemRules;
use GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1567, lot 3 : textes du pilotage (tableau de bord, cohérence, maturité, dossier de revue
 * de direction, rapport du contexte, liste de démarrage, rappels et escalade des tests de mesures).
 * Aucun libellé comparé (CI en anglais, instance de dev en français) : le test compare les textes
 * obtenus avec et sans ISO 27001, qui doivent différer.
 */
final class IsmsWordingPilotageTest extends GrcmanagerIntegrationTestCase
{
    private const ISMS = [StandardRules::ISO27001, StandardRules::ISO9001];
    private const NEUTRAL = [StandardRules::ISO9001];

    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
    }

    /**
     * Textes du lot sous le réglage $standards.
     *
     * @param list<string> $standards
     * @return array<string, string>
     */
    private function textsWith(array $standards): array
    {
        $this->assertTrue(ActiveStandards::save($standards));
        $texts = [
            'dashboardName'          => IsmsWording::dashboardName(),
            'consistencyGapsLabel'   => IsmsWording::consistencyGapsLabel(),
            'consistencyReportTitle' => IsmsWording::consistencyReportTitle(),
            'maturityThemes'         => IsmsWording::maturityThemes(),
            'maturityNoTheme'        => IsmsWording::maturityNoTheme(),
            'contextEffect'          => IsmsWording::contextEffect(),
            'contextLinks'           => IsmsWording::contextLinks(),
            'contextRequirements'    => IsmsWording::contextRequirements(),
            'startProfilesHelp'      => IsmsWording::startProfilesHelp(),
            'testReminderGroup'      => IsmsWording::testReminderGroup(),
            'testReminderNoGroup'    => IsmsWording::testReminderNoGroup(),
            'autoTestHelp'           => IsmsWording::autoTestHelp(),
            'autoTestEscalation'     => IsmsWording::autoTestEscalation(),
            'autoTestTabHelp'        => IsmsWording::autoTestTabHelp(),
            'autoTestEscalated'      => IsmsWording::autoTestEscalated(),
            'consistency_page'       => (string) ConsistencyCheck::getTypeName(),
        ];
        $cards = plugin_grcmanager_dashboard_cards();
        foreach (['grcmanager_isms_consistency_gaps', 'grcmanager_objectives_by_status'] as $card) {
            $texts[$card] = (string) $cards[$card]['label'];
        }
        foreach (['soa', 'isms'] as $component) {
            $texts['maturity_' . $component] = Maturity::getComponentLabels()[$component];
        }

        return $texts;
    }

    public function testThePilotageWordingFollowsIso27001(): void
    {
        $neutral = $this->textsWith(self::NEUTRAL);
        $isms = $this->textsWith(self::ISMS);

        $this->assertSame(array_keys($isms), array_keys($neutral));
        foreach ($neutral as $key => $text) {
            $this->assertNotSame('', $text, $key);
            $this->assertNotSame($isms[$key], $text, "$key : même texte avec et sans ISO 27001");
        }
        // Le délai d'escalade reste à insérer dans l'aide de l'onglet des tests automatisés.
        $this->assertStringContainsString('%d', $neutral['autoTestTabHelp']);
        $this->assertStringContainsString('%d', $isms['autoTestTabHelp']);
    }

    public function testTheContextReportFollowsIso27001(): void
    {
        foreach (['issue' => ContextItemRules::KIND_ISSUE, 'party' => ContextItemRules::KIND_PARTY] as $name => $kind) {
            $this->assertGreaterThan(0, (int) (new ContextItem())->add([
                'kind' => $kind, 'name' => 'PHPUnit 1567 ' . $name, 'entities_id' => 0,
            ]));
        }

        foreach ([self::NEUTRAL, self::ISMS] as $standards) {
            $this->assertTrue(ActiveStandards::save($standards));
            $html = ContextItem::reportHtml();
            $columns = [IsmsWording::contextEffect(), IsmsWording::contextLinks(), IsmsWording::contextRequirements()];
            foreach ($columns as $text) {
                $this->assertStringContainsString(htmlspecialchars($text, ENT_QUOTES), $html);
            }
        }
    }

    public function testTheDefaultDashboardNameFollowsIso27001(): void
    {
        global $DB;

        [$ismsName, $neutralName] = IsmsWording::dashboardNames();
        $this->assertNotSame($ismsName, $neutralName);
        $DB->update(Dashboard::getTable(), ['name' => $ismsName], ['key' => DefaultDashboardService::KEY]);

        $this->assertTrue(ActiveStandards::save(self::NEUTRAL));
        DefaultDashboardService::seed();
        $this->assertSame($neutralName, DefaultDashboardService::nameOf(DefaultDashboardService::KEY));

        $this->assertTrue(ActiveStandards::save(self::ISMS));
        DefaultDashboardService::seed();
        $this->assertSame(IsmsWording::dashboardName(), DefaultDashboardService::nameOf(DefaultDashboardService::KEY));

        // Un nom choisi par l'utilisateur n'est pas touché.
        $DB->update(Dashboard::getTable(), ['name' => 'PHPUnit 1567'], ['key' => DefaultDashboardService::KEY]);
        $this->assertTrue(ActiveStandards::save(self::NEUTRAL));
        DefaultDashboardService::seed();
        $this->assertSame('PHPUnit 1567', DefaultDashboardService::nameOf(DefaultDashboardService::KEY));

        // Tableau de bord absent : nom par défaut.
        $this->assertSame(IsmsWording::dashboardName(), DefaultDashboardService::nameOf('grcmanager-phpunit-absent'));
    }
}
