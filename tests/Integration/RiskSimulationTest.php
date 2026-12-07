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

use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\ImpactAnalysis;
use GlpiPlugin\Grcmanager\Install\RiskSimulationTables;
use GlpiPlugin\Grcmanager\LossEvent;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskSimulation;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;
use GlpiPlugin\Grcmanager\Services\Risk\MonteCarloRules;
use GlpiPlugin\Grcmanager\Services\Risk\MonteCarloSettings;

/**
 * Issue #1183, dernier lot : simulation de Monte-Carlo de la perte annuelle. Données de chaque risque
 * (estimation financière #541, sinon historique des pertes), calcul à la demande gardé par
 * périmètre, page en lecture seule. Indépendant de la langue : seuls des clés, des identifiants et
 * des nombres sont comparés ; graine fixe.
 */
final class RiskSimulationTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FinancialEstimateSettings::save(true, 'EUR');
        MonteCarloSettings::save(2000, 42);
    }

    protected function tearDown(): void
    {
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
        FinancialEstimateSettings::reset();
        MonteCarloSettings::reset();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function risk(string $title, array $fields = []): int
    {
        $id = (int) (new Risk())->add($fields + [
            'title' => $title, 'entities_id' => 0, 'probability' => 'rare', 'impact' => 'low',
            'category' => 'technical',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function loss(int $riskId, string $date, float $amount): void
    {
        $this->assertGreaterThan(0, (int) (new LossEvent())->add([
            'name' => 'PHPUNIT-MC-LOSS', 'entities_id' => 0, 'event_type' => 'loss', 'event_date' => $date,
            'amount' => $amount, 'plugin_grcmanager_risks_id' => $riskId,
        ]));
    }

    /**
     * @param array<string, mixed> $inputs
     *
     * @return array<int, array<string, mixed>>
     */
    private static function byId(array $inputs): array
    {
        $byId = [];
        foreach ($inputs['risks'] as $risk) {
            $byId[(int) $risk['id']] = $risk;
        }

        return $byId;
    }

    public function testTableAndSettingsAreInstalledAndBounded(): void
    {
        global $DB;

        $this->assertTrue($DB->tableExists(RiskSimulationTables::SIMULATIONS));
        $this->assertSame(['iterations' => 2000, 'seed' => 42], MonteCarloSettings::load());
        $this->assertSame(
            ['iterations' => MonteCarloRules::ITERATIONS_MAX, 'seed' => MonteCarloRules::SEED_DEFAULT],
            MonteCarloSettings::save('999999', 'not a number')
        );
        $this->assertSame(MonteCarloRules::ITERATIONS_MAX, MonteCarloSettings::load()['iterations']);
    }

    public function testEachRiskUsesItsEstimateOrElseItsLossHistory(): void
    {
        $estimated = $this->risk('PHPUNIT-MC-ESTIMATE', [
            'financial_frequency' => 1, 'financial_loss_min' => 1000, 'financial_loss_likely' => 2000,
            'financial_loss_max' => 5000, 'financial_residual_frequency' => '0.2',
        ]);
        $history = $this->risk('PHPUNIT-MC-HISTORY');
        $this->loss($history, date('Y-m-d', strtotime('-40 days')), 1200);
        $this->loss($history, date('Y-m-d', strtotime('-400 days')), 3000);
        $nothing = $this->risk('PHPUNIT-MC-NOTHING');
        $closed = $this->risk('PHPUNIT-MC-CLOSED', [
            'financial_frequency' => 1, 'financial_loss_likely' => 2000, 'status' => 'closed',
        ]);

        $inputs = RiskSimulation::inputs();
        $byId = self::byId($inputs);
        $this->assertSame(MonteCarloRules::SOURCE_ESTIMATE, $byId[$estimated]['source']);
        $this->assertNotNull($byId[$estimated]['after']);
        $this->assertSame(0.2, $byId[$estimated]['after']['frequency']);
        $this->assertSame(MonteCarloRules::SOURCE_HISTORY, $byId[$history]['source']);
        $this->assertNull($byId[$history]['after']);
        $this->assertEqualsWithDelta(2 / 3, $byId[$history]['before']['frequency'], 1e-9);
        $this->assertArrayNotHasKey($nothing, $byId);
        $this->assertArrayNotHasKey($closed, $byId);
        $this->assertGreaterThanOrEqual(1, $inputs['without']);

        // Estimation désactivée : seul l'historique compte.
        FinancialEstimateSettings::save(false, 'EUR');
        $byId = self::byId(RiskSimulation::inputs());
        $this->assertArrayNotHasKey($estimated, $byId);
        $this->assertArrayHasKey($history, $byId);
    }

    public function testRunKeepsTheResultAndThePageOnlyReadsIt(): void
    {
        global $DB;

        $estimated = $this->risk('PHPUNIT-MC-RUN', [
            'financial_frequency' => 2, 'financial_loss_min' => 1000, 'financial_loss_likely' => 2000,
            'financial_loss_max' => 9000, 'financial_residual_frequency' => '0.5',
        ]);
        $result = RiskSimulation::run();
        $this->assertSame(42, $result['seed']);
        $count = static fn(): int => count($DB->request([
            'FROM' => RiskSimulationTables::SIMULATIONS, 'WHERE' => ['perimeter' => RiskSimulation::perimeter()],
        ]));
        $this->assertSame(1, $count());

        $latest = RiskSimulation::latest();
        $this->assertNotNull($latest);
        // Relu depuis le JSON enregistré : 76384.0 revient en 76384, d'où une comparaison souple.
        $this->assertEquals($result['portfolio'], $latest['result']['portfolio']);
        $risk = null;
        foreach ($latest['result']['risks'] as $row) {
            if ((int) $row['id'] === $estimated) {
                $risk = $row;
            }
        }
        $this->assertNotNull($risk);
        $this->assertTrue($risk['treated']);
        // Perte annuelle moyenne attendue : 2 x (1000 + 4 x 2000 + 9000) / 6 = 6000 ; après : 1500.
        $this->assertEqualsWithDelta(6000.0, $risk['before']['mean'], 600.0);
        $this->assertEqualsWithDelta(1500.0, $risk['after']['mean'], 300.0);
        $this->assertLessThan($risk['before']['p95'], $risk['after']['p95']);

        // Un nouveau calcul remplace le précédent du même périmètre, avec les mêmes chiffres.
        $again = RiskSimulation::run();
        $this->assertSame(1, $count());
        $this->assertSame($result['portfolio'], $again['portfolio']);

        // La page lit sans écrire ; elle signale un résultat antérieur à une modification.
        $DB->update(
            RiskSimulationTables::SIMULATIONS,
            ['date_creation' => '2001-01-01 00:00:00'],
            ['perimeter' => RiskSimulation::perimeter()]
        );
        $page = RiskSimulation::pageData();
        $this->assertSame(1, $count());
        $this->assertIsArray($page['result']);
        $this->assertTrue($page['result']['stale']);
        $this->assertFalse($page['result']['other_settings']);
        $this->assertContains((string) $estimated, array_column($page['result']['choices'], 'value'));
        $this->assertArrayHasKey((string) $estimated, $page['result']['chart']['curves']);
        $this->assertCount(5, $page['result']['rows']);
        $this->assertTrue($page['can_run']);
    }

    public function testPageIsASubPageOfRiskAnalysesWithItsHelp(): void
    {
        $this->assertArrayHasKey(RiskSimulation::class, Sections::pages(ImpactAnalysis::class));
        $this->assertArrayHasKey('risksimulation', FeatureRegistry::pageHelp());
        $menu = RiskSimulation::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertSame('/plugins/grcmanager/front/risksimulation.php', $menu['page']);
    }
}
