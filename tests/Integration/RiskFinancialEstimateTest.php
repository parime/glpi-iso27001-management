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
use GlpiPlugin\Grcmanager\Install\FinancialExposureTables;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskFinancialEstimate;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;

/**
 * Issue #541 : estimation financière prospective des risques (pertes annuelles estimées avant et
 * après traitement, enregistrées sur le risque), coût et part de la réduction des actions de
 * traitement, exposition par catégorie. Indépendant de la langue : seuls les valeurs enregistrées,
 * les clés et les nombres sont comparés.
 */
final class RiskFinancialEstimateTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FinancialEstimateSettings::save(true, 'EUR');
    }

    protected function tearDown(): void
    {
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
        FinancialEstimateSettings::reset();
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

    /**
     * @return array<string, mixed>
     */
    private function fields(int $riskId): array
    {
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));

        return $risk->fields;
    }

    public function testColumnsExistAfterInstallation(): void
    {
        global $DB;

        foreach (array_keys(FinancialExposureTables::riskColumns()) as $field) {
            $this->assertTrue($DB->fieldExists(FinancialExposureTables::RISKS, $field), $field);
        }
        foreach (array_keys(FinancialExposureTables::ACTION_COLUMNS) as $field) {
            $this->assertTrue($DB->fieldExists(FinancialExposureTables::ACTIONS, $field), $field);
        }
    }

    public function testEstimateIsStoredWithoutChangingTheQualitativeAssessment(): void
    {
        $riskId = $this->risk('PHPUNIT-FE-1', [
            'financial_frequency' => '0,5', 'financial_loss_min' => '1000', 'financial_loss_likely' => '1500',
            'financial_loss_max' => '5000', 'financial_residual_frequency' => '0.1',
            // Jamais pris dans la requête : recalculé.
            'financial_ale' => 999999,
        ]);
        $fields = $this->fields($riskId);
        $this->assertSame(1000.0, (float) $fields['financial_ale']);
        $this->assertSame(200.0, (float) $fields['financial_residual_ale']);
        $this->assertSame('rare', $fields['probability']);
        $this->assertSame('low', $fields['impact']);
        $level = $fields['risk_level'];

        // Seule la fréquence après traitement change : la perte après traitement suit.
        $this->assertTrue((new Risk())->update(['id' => $riskId, 'financial_residual_frequency' => '0.25']));
        $fields = $this->fields($riskId);
        $this->assertSame(1000.0, (float) $fields['financial_ale']);
        $this->assertSame(500.0, (float) $fields['financial_residual_ale']);
        $this->assertSame($level, $fields['risk_level']);

        // Colonne après traitement vidée : non estimée.
        $this->assertTrue((new Risk())->update(['id' => $riskId, 'financial_residual_frequency' => '']));
        $this->assertNull($this->fields($riskId)['financial_residual_ale']);
    }

    public function testRefusesAnInconsistentEstimateAndKeepsTheStoredOne(): void
    {
        $riskId = $this->risk('PHPUNIT-FE-2', ['financial_frequency' => 1, 'financial_loss_likely' => 100]);
        $this->assertFalse((new Risk())->update([
            'id' => $riskId, 'financial_loss_min' => '500',
        ]));
        $this->assertFalse((new Risk())->update(['id' => $riskId, 'financial_frequency' => '-1']));
        $fields = $this->fields($riskId);
        $this->assertNull($fields['financial_loss_min']);
        $this->assertSame(100.0, (float) $fields['financial_ale']);
        // Une mise à jour sans champ de l'estimation ne la touche pas.
        $this->assertTrue((new Risk())->update(['id' => $riskId, 'description' => 'PHPUNIT']));
        $this->assertSame(100.0, (float) $this->fields($riskId)['financial_ale']);
    }

    public function testActionCostsSharesAndReturnOnInvestment(): void
    {
        $riskId = $this->risk('PHPUNIT-FE-3', ['treatment' => 'mitigate']);
        $actionIds = [];
        foreach (['PHPUNIT-FE-ACTION-1', 'PHPUNIT-FE-ACTION-2'] as $description) {
            $actionIds[] = (int) (new RiskTreatmentAction())->add([
                'plugin_grcmanager_risks_id' => $riskId, 'description' => $description,
            ]);
        }
        $this->assertNotContains(0, $actionIds);
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        $post = [
            'financial_frequency' => '0.5', 'financial_loss_min' => '1000', 'financial_loss_likely' => '1500',
            'financial_loss_max' => '5000', 'financial_residual_frequency' => '0.1',
            'action_cost'  => [$actionIds[0] => '200', $actionIds[1] => ''],
            'action_share' => [$actionIds[0] => '50', $actionIds[1] => '60'],
        ];
        // Parts au-delà de 100 % : rien n'est enregistré, ni l'estimation ni les actions.
        $this->assertFalse(RiskFinancialEstimate::save($risk, $post));
        $this->assertNull($this->fields($riskId)['financial_ale']);

        $post['action_share'][$actionIds[1]] = '30';
        $this->assertTrue(RiskFinancialEstimate::save($risk, $post));
        $action = new RiskTreatmentAction();
        $this->assertTrue($action->getFromDB($actionIds[0]));
        $this->assertSame(200.0, (float) $action->fields['cost']);
        $this->assertSame(50.0, (float) $action->fields['reduction_share']);
        $this->assertTrue($action->getFromDB($actionIds[1]));
        $this->assertNull($action->fields['cost']);

        $this->assertTrue($risk->getFromDB($riskId));
        $data = RiskFinancialEstimate::tabData($risk);
        $this->assertTrue($data['estimated']);
        $this->assertSame(800.0, $data['avoided_value']);
        $byId = array_column($data['actions'], null, 'id');
        $this->assertSame('200', $byId[$actionIds[0]]['cost']);
        $this->assertTrue($byId[$actionIds[0]]['costed']);
        $this->assertFalse($byId[$actionIds[1]]['costed']);
        $this->assertNotNull($data['plan']);

        // Coût forgé hors de l'onglet : jamais négatif.
        $this->assertTrue($action->update(['id' => $actionIds[1], 'cost' => '-5']));
        $this->assertTrue($action->getFromDB($actionIds[1]));
        $this->assertNull($action->fields['cost']);
    }

    public function testExposureByCategoryAndDisabledFeature(): void
    {
        $this->risk('PHPUNIT-FE-4', [
            'category' => 'technical', 'financial_frequency' => 2, 'financial_loss_likely' => 1000,
            'financial_residual_frequency' => 1,
        ]);
        $this->risk('PHPUNIT-FE-5', [
            'category' => 'technical', 'financial_frequency' => 1, 'financial_loss_likely' => 500,
        ]);
        $exposure = RiskFinancialEstimate::exposureByCategory();
        $this->assertArrayHasKey('technical', $exposure);
        $this->assertGreaterThanOrEqual(2, $exposure['technical']['count']);
        $this->assertGreaterThanOrEqual(2500.0, $exposure['technical']['before']);
        $this->assertGreaterThanOrEqual(1000.0, $exposure['technical']['avoided']);
        $this->assertNotNull(RiskFinancialEstimate::reportData());
        $this->assertCount(2, RiskFinancialEstimate::searchOptions(Risk::getTable()));
        $card = RiskFinancialEstimate::exposureBeforeCard();
        $this->assertNotEmpty($card['data']);
        $this->assertStringContainsString('technical', implode(' ', array_column($card['data'], 'url')));

        FinancialEstimateSettings::save(false, 'EUR');
        $this->assertFalse(RiskFinancialEstimate::canView());
        $this->assertSame([], RiskFinancialEstimate::exposureByCategory());
        $this->assertNull(RiskFinancialEstimate::reportData());
        $this->assertSame([], RiskFinancialEstimate::searchOptions(Risk::getTable()));
        $risk = new Risk();
        $this->assertSame('', (new RiskFinancialEstimate())->getTabNameForItem($risk));
    }

    public function testInvalidCurrencyKeepsThePreviousOne(): void
    {
        $this->assertTrue(FinancialEstimateSettings::save(true, 'usd'));
        $this->assertSame('USD', FinancialEstimateSettings::currency());
        $this->assertFalse(FinancialEstimateSettings::save(true, 'dollars'));
        $this->assertSame('USD', FinancialEstimateSettings::currency());
        $this->assertStringEndsWith('USD', FinancialEstimateSettings::format(1234.5));
        $this->assertSame('', FinancialEstimateSettings::format(null));
    }

    public function testDashboardCardsFollowTheLossExpectancyCard(): void
    {
        require_once dirname(__DIR__, 2) . '/hook.php';
        $catalog = array_keys(plugin_grcmanager_dashboard_cards());
        $position = array_search('grcmanager_annual_loss_expectancy_by_category', $catalog, true);
        $this->assertNotFalse($position);
        $this->assertSame('grcmanager_estimated_exposure_before_treatment', $catalog[$position + 1]);
        $this->assertSame('grcmanager_estimated_exposure_after_treatment', $catalog[$position + 2]);
        $this->assertContains(
            \GlpiPlugin\Grcmanager\Feature\RiskFinancialEstimateFeature::class,
            FeatureRegistry::implementing(\GlpiPlugin\Grcmanager\Feature\DashboardCardsProvider::class)
        );
    }
}
