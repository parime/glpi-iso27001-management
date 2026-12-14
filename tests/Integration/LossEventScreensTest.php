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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\LossEventTables;
use GlpiPlugin\Grcmanager\LossEvent;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Risk\LossEventRules as Rules;

/**
 * Issue #1513 (couverture) : base des événements de perte (#1183). Onglet du risque avec
 * l'historique et la cotation suggérée, choix de risques et formulaire limités aux entités de la
 * session, perte annuelle attendue recalculée par la tâche planifiée et à la purge, valeurs de
 * recherche échappées. Aucune assertion sur un libellé traduit.
 */
final class LossEventScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        parent::tearDown();
    }

    private function risk(int $entityId, string $title): Risk
    {
        $risk = new Risk();
        $id = (int) $risk->add([
            'title' => $title, 'entities_id' => $entityId, 'probability' => 'rare', 'impact' => 'low',
        ]);
        $this->assertGreaterThan(0, $id);
        $risk->getFromDB($id);

        return $risk;
    }

    private function event(Risk $risk, string $name, string $type, float $amount, string $date): int
    {
        $id = (int) (new LossEvent())->add([
            'name' => $name, 'event_type' => $type, 'amount' => $amount, 'event_date' => $date,
            'plugin_grcmanager_risks_id' => $risk->getID(), 'entities_id' => (int) $risk->fields['entities_id'],
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function storedAle(int $riskId): ?float
    {
        $value = Risk::getById($riskId)->fields[LossEventTables::ALE_FIELD];

        return $value === null ? null : (float) $value;
    }

    public function testTheRiskTabShowsTheHistoryAndTheSuggestedRating(): void
    {
        $risk = $this->risk(0, 'PHPU-1513-LE-R1');
        $this->event($risk, 'PHPU-1513-LE-E1', Rules::TYPE_LOSS, 12000, date('Y-m-d', strtotime('-40 days')));
        $this->event($risk, 'PHPU-1513-LE-E2', Rules::TYPE_NEAR_MISS, 500, date('Y-m-d', strtotime('-10 days')));
        $this->event($risk, 'PHPU-1513-LE-E3', Rules::TYPE_GAIN, 300, date('Y-m-d', strtotime('-5 days')));

        $this->assertNotSame('', (new LossEvent())->getTabNameForItem($risk));
        ob_start();
        $this->assertTrue(LossEvent::displayTabContentForItem($risk));
        $html = (string) ob_get_clean();
        foreach (['PHPU-1513-LE-E1', 'PHPU-1513-LE-E2', 'PHPU-1513-LE-E3'] as $name) {
            $this->assertStringContainsString($name, $html);
        }
        $this->assertSame(3, count(LossEvent::eventsForRisk($risk->getID())));

        // Badges : une couleur par nature, une valeur inconnue traitée comme une perte.
        $this->assertStringContainsString('green', LossEvent::typeStyle(Rules::TYPE_GAIN)['class']);
        $this->assertStringContainsString('orange', LossEvent::typeStyle(Rules::TYPE_NEAR_MISS)['class']);
        $this->assertSame(LossEvent::typeStyle(Rules::TYPE_LOSS), LossEvent::typeStyle('bogus'));

        // Perte annuelle attendue : stockée sur le risque, retirée à la purge de son seul événement.
        $this->assertNotNull($this->storedAle($risk->getID()));
        $other = $this->risk(0, 'PHPU-1513-LE-R2');
        $only = $this->event($other, 'PHPU-1513-LE-E4', Rules::TYPE_LOSS, 9000, date('Y-m-d', strtotime('-3 days')));
        $this->assertGreaterThan(0.0, (float) $this->storedAle($other->getID()));
        $this->assertTrue((new LossEvent())->delete(['id' => $only], true));
        $this->assertNull($this->storedAle($other->getID()), 'plus aucun événement : plus de perte attendue');
    }

    public function testTheCronRestoresATamperedAnnualLossExpectancy(): void
    {
        global $DB;

        $risk = $this->risk(0, 'PHPU-1513-LE-R3');
        $this->event($risk, 'PHPU-1513-LE-E5', Rules::TYPE_LOSS, 3000, date('Y-m-d', strtotime('-30 days')));
        $expected = $this->storedAle($risk->getID());
        $DB->update(Risk::getTable(), [LossEventTables::ALE_FIELD => 1], ['id' => $risk->getID()]);

        $this->assertArrayHasKey('description', LossEvent::cronInfo('lossexpectancy'));
        $this->assertSame(1, LossEvent::cronLossexpectancy(new \CronTask()));
        $this->assertSame($expected, $this->storedAle($risk->getID()));
        $this->assertSame(0, LossEvent::refreshAnnualLossExpectancy([$risk->getID()]), 'déjà à jour');
    }

    public function testChoicesFormAndTabStayWithinTheSessionEntities(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-LE-NORTH');
        $south = $this->createTestEntity(0, 'PHPU-1513-LE-SOUTH');
        EntityPerimeter::reset();
        $northRisk = $this->risk($north, 'PHPU-1513-LE-RN');
        $southRisk = $this->risk($south, 'PHPU-1513-LE-RS');
        $this->event($northRisk, 'PHPU-1513-LE-EN', Rules::TYPE_LOSS, 100, date('Y-m-d'));

        $_SESSION['glpiactive_entity'] = $south;
        $_SESSION['glpiactiveentities'] = [$south];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$south]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();

        $choices = LossEvent::riskChoices();
        $this->assertArrayHasKey($southRisk->getID(), $choices);
        $this->assertArrayNotHasKey($northRisk->getID(), $choices);

        // Formulaire ouvert depuis un risque invisible : le risque n'est pas repris.
        ob_start();
        (new LossEvent())->showForm(0, ['plugin_grcmanager_risks_id' => $northRisk->getID()]);
        $form = (string) ob_get_clean();
        $this->assertStringNotContainsString('PHPU-1513-LE-RN', $form);
        $this->assertStringContainsString('PHPU-1513-LE-RS', $form);

        ob_start();
        $this->assertFalse(LossEvent::displayTabContentForItem($northRisk));
        $this->assertSame('', (string) ob_get_clean());

        $_SESSION['glpiactiveprofile'][LossEvent::RIGHTNAME] = 0;
        $this->assertSame('', (new LossEvent())->getTabNameForItem($southRisk));
        $this->assertSame([], LossEvent::annualLossByCategory());
    }

    public function testSearchValuesOverviewAndCards(): void
    {
        $risk = $this->risk(0, 'PHPU-1513-LE-R4');
        $this->event($risk, 'PHPU-1513-LE-E6', Rules::TYPE_LOSS, 250000, date('Y-m-d', strtotime('-2 days')));

        $this->assertSame(
            htmlescape(LossEvent::getTypes()[Rules::TYPE_GAIN]),
            LossEvent::getSpecificValueToDisplay('event_type', ['event_type' => Rules::TYPE_GAIN])
        );
        $this->assertStringContainsString('<select', LossEvent::getSpecificValueToSelect('event_type', 't'));

        ob_start();
        LossEvent::showOverview();
        $this->assertNotSame('', (string) ob_get_clean());

        $card = LossEvent::annualLossByCategoryCard();
        $this->assertNotSame([], $card['data']);
        foreach ($card['data'] as $row) {
            $this->assertGreaterThan(0, $row['number']);
            $this->assertStringContainsString('criteria', $row['url']);
        }
        $this->assertSame('PHPU-1513', LossEvent::annualLossByCategoryCard(['label' => 'PHPU-1513'])['label']);
        $this->assertArrayHasKey('url', LossEvent::underestimatedCard());
    }
}
