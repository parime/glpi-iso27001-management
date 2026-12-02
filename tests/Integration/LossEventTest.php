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

use CommonITILObject;
use GlpiPlugin\Grcmanager\LossEvent;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Risk\LossCriteriaConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1183 : base des événements de perte, cotation suggérée par l'historique et report d'un
 * incident de sécurité clos sans double saisie, sur des données fictives. Indépendant de la
 * langue : seuls les codes, les clés de niveaux et les valeurs enregistrées sont comparés.
 */
final class LossEventTest extends GrcmanagerIntegrationTestCase
{
    private function risk(string $title): int
    {
        $risk = new Risk();
        $id = (int) $risk->add([
            'title' => $title, 'entities_id' => 0, 'probability' => 'rare', 'impact' => 'low',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function event(array $fields): int
    {
        return (int) (new LossEvent())->add($fields + ['entities_id' => 0]);
    }

    public function testRefusesAnEventWithoutRiskOrDate(): void
    {
        $riskId = $this->risk('PHPUNIT-LOSS-RISK-0');
        $this->assertSame(0, $this->event(['name' => 'PHPUNIT-LOSS-0', 'event_date' => '2099-01-01']));
        $this->assertSame(0, $this->event([
            'name' => 'PHPUNIT-LOSS-0', 'event_date' => 'not a date', 'plugin_grcmanager_risks_id' => $riskId,
        ]));
        $this->assertSame(0, $this->event([
            'name' => ' ', 'event_date' => '2099-01-01', 'plugin_grcmanager_risks_id' => $riskId,
        ]));
        $this->assertSame(0, $this->event([
            'name' => 'PHPUNIT-LOSS-0', 'event_date' => '2099-01-01', 'plugin_grcmanager_risks_id' => $riskId,
            'tickets_id' => 99999999,
        ]));
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    public function testHistorySuggestsAndFlagsAnUnderestimatedRisk(): void
    {
        $size = RiskMatrixConfig::size();
        if ($size !== 4) {
            $this->markTestSkipped('Matrice de test attendue en 4x4.');
        }
        LossCriteriaConfig::save(['low' => '1000', 'medium' => '10000', 'high' => '100000'], []);
        $riskId = $this->risk('PHPUNIT-LOSS-RISK-1');
        $quietId = $this->risk('PHPUNIT-LOSS-RISK-2');
        $today = date('Y-m-d');
        $eventId = $this->event([
            'name' => 'PHPUNIT-LOSS-1', 'event_type' => 'loss', 'event_date' => $today,
            'amount' => '25 000,50', 'plugin_grcmanager_risks_id' => $riskId, 'users_id' => 999,
        ]);
        $this->assertGreaterThan(0, $eventId);
        $this->event([
            'name' => 'PHPUNIT-LOSS-2', 'event_type' => 'near_miss', 'event_date' => $today,
            'plugin_grcmanager_risks_id' => $riskId,
        ]);
        $this->event([
            'name' => 'PHPUNIT-LOSS-3', 'event_type' => 'loss', 'event_date' => $today,
            'amount' => 10, 'plugin_grcmanager_risks_id' => $riskId,
        ]);
        $this->event([
            'name' => 'PHPUNIT-LOSS-4', 'event_type' => 'gain', 'event_date' => $today,
            'amount' => 5000000, 'plugin_grcmanager_risks_id' => $quietId,
        ]);

        $event = new LossEvent();
        $this->assertTrue($event->getFromDB($eventId));
        $this->assertSame(25000.5, (float) $event->fields['amount']);
        $this->assertSame(2, (int) $event->fields['users_id']);

        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        $facts = array_map(static fn(array $row): array => [
            'type'   => (string) $row['event_type'],
            'date'   => (string) $row['event_date'],
            'amount' => (string) $row['amount'],
        ], LossEvent::eventsForRisk($riskId));
        $assessment = LossEvent::assessment($risk->fields, array_values($facts));
        $this->assertSame(3, $assessment['occurrences']);
        $this->assertSame('possible', $assessment['probability']);
        $this->assertSame('high', $assessment['impact']);
        $this->assertSame(['probability', 'impact'], $assessment['underestimated']);

        $flagged = array_column(LossEvent::underestimatedRisks(), 'id');
        $this->assertContains($riskId, $flagged);
        // Un gain ne rend jamais un risque sous-estimé.
        $this->assertNotContains($quietId, $flagged);
        $this->assertGreaterThanOrEqual(1, LossEvent::underestimatedCard()['number']);

        // Cotation revue à la hauteur des faits : plus d'alerte. Rien n'est changé automatiquement.
        $this->assertSame('rare', $risk->fields['probability']);
        $this->assertTrue($risk->update(['id' => $riskId, 'probability' => 'probable', 'impact' => 'critical']));
        $this->assertNotContains($riskId, array_column(LossEvent::underestimatedRisks(), 'id'));
    }

    private function storedAle(int $riskId): ?float
    {
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        $value = $risk->fields['annual_loss_expectancy'];

        return $value === null ? null : (float) $value;
    }

    public function testAnnualLossExpectancyIsStoredAndTotalledByCategory(): void
    {
        $riskId = (int) (new Risk())->add([
            'title' => 'PHPUNIT-ALE-1', 'entities_id' => 0, 'probability' => 'rare', 'impact' => 'low',
            'category' => 'technical',
        ]);
        $this->assertGreaterThan(0, $riskId);
        $otherId = $this->risk('PHPUNIT-ALE-2');
        // Sans historique : valeur vide, jamais zéro ; jamais saisie à la main.
        $this->assertNull($this->storedAle($riskId));
        $this->assertTrue((new Risk())->update(['id' => $riskId, 'annual_loss_expectancy' => 99]));
        $this->assertNull($this->storedAle($riskId));

        $today = date('Y-m-d');
        $first = $this->event([
            'name' => 'PHPUNIT-ALE-1', 'event_type' => 'loss', 'event_date' => $today,
            'amount' => 3000, 'plugin_grcmanager_risks_id' => $riskId,
        ]);
        $this->event([
            'name' => 'PHPUNIT-ALE-1', 'event_type' => 'near_miss', 'event_date' => $today,
            'plugin_grcmanager_risks_id' => $riskId,
        ]);
        $this->assertSame(1000.0, $this->storedAle($riskId));
        $second = $this->event([
            'name' => 'PHPUNIT-ALE-1', 'event_type' => 'loss', 'event_date' => $today,
            'amount' => 600, 'plugin_grcmanager_risks_id' => $riskId,
        ]);
        $this->assertSame(1200.0, $this->storedAle($riskId));

        $totals = LossEvent::annualLossByCategory();
        $this->assertArrayHasKey('technical', $totals);
        $this->assertGreaterThanOrEqual(1200.0, $totals['technical']);
        $labels = array_column(LossEvent::annualLossByCategoryCard()['data'], 'label');
        $this->assertContains(Risk::getCategories()['technical'], $labels);

        // Événement déplacé vers un autre risque : les deux valeurs suivent.
        $this->assertTrue((new LossEvent())->update(['id' => $second, 'plugin_grcmanager_risks_id' => $otherId]));
        $this->assertSame(1000.0, $this->storedAle($riskId));
        $this->assertSame(200.0, $this->storedAle($otherId));

        // Plus de perte : de nouveau vide ; un historique sorti de la fenêtre aussi (tâche du jour).
        $this->assertTrue((new LossEvent())->delete(['id' => $first], true));
        $this->assertNull($this->storedAle($riskId));
        LossEvent::refreshAnnualLossExpectancy(null, date('Y-m-d', strtotime('+4 years')));
        $this->assertNull($this->storedAle($otherId));
        LossEvent::refreshAnnualLossExpectancy();
        $this->assertSame(200.0, $this->storedAle($otherId));
    }

    public function testWithoutTheRiskRightNothingIsShown(): void
    {
        $riskId = $this->risk('PHPUNIT-LOSS-RISK-3');
        $this->event([
            'name' => 'PHPUNIT-LOSS-5', 'event_type' => 'near_miss', 'event_date' => date('Y-m-d'),
            'plugin_grcmanager_risks_id' => $riskId,
        ]);
        $saved = $_SESSION['glpiactiveprofile'][LossEvent::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][LossEvent::RIGHTNAME] = 0;
        try {
            $this->assertSame([], LossEvent::underestimatedRisks());
            $this->assertSame([], LossEvent::incidentsToRecord());
            $this->assertSame(0, LossEvent::underestimatedCard()['number']);
            $this->assertSame([], LossEvent::annualLossByCategoryCard()['data']);
        } finally {
            $_SESSION['glpiactiveprofile'][LossEvent::RIGHTNAME] = $saved;
        }
    }

    public function testClosedIncidentIsRecordedWithoutDoubleEntry(): void
    {
        global $DB;

        if (!LossEvent::canViewIncidents()) {
            $this->markTestSkipped('Module des incidents de sécurité désactivé.');
        }
        $riskId = $this->risk('PHPUNIT-LOSS-RISK-4');
        $incident = new PluginGrcmanagerSecurityIncident();
        $incidentId = (int) $incident->add([
            'name' => 'PHPUNIT-LOSS-INCIDENT', 'entities_id' => 0, 'plugin_grcmanager_risks_id' => $riskId,
        ]);
        $this->assertGreaterThan(0, $incidentId);
        $DB->update(PluginGrcmanagerSecurityIncident::getTable(), [
            'status' => CommonITILObject::CLOSED, 'date' => date('Y-m-d H:i:s'),
        ], ['id' => $incidentId]);
        $DB->insert('glpi_plugin_grcmanager_securityincidentcosts', [
            'plugin_grcmanager_securityincidents_id' => $incidentId, 'name' => 'PHPUNIT-LOSS-COST',
            'actiontime' => 7200, 'cost_time' => 50, 'cost_fixed' => 1000, 'cost_material' => 250,
            'entities_id' => 0,
        ]);

        $this->assertSame(1350.0, LossEvent::incidentCost($incidentId));
        $this->assertContains($incidentId, array_column(LossEvent::incidentsToRecord(), 'id'));

        $preset = LossEvent::presetFromIncident($incidentId);
        $this->assertSame('PHPUNIT-LOSS-INCIDENT', $preset['name']);
        $this->assertSame($riskId, $preset['plugin_grcmanager_risks_id']);
        $this->assertSame(1350.0, $preset['amount']);
        $this->assertSame($incidentId, $preset['plugin_grcmanager_securityincidents_id']);

        $this->assertGreaterThan(0, $this->event($preset));
        $this->assertNotContains($incidentId, array_column(LossEvent::incidentsToRecord(), 'id'));
        $this->assertSame([], LossEvent::presetFromIncident(0));
    }
}
