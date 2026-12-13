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

use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskTrajectory;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskTrajectoryRules as Rules;

/**
 * Issue #1513 : trajectoire projetée d'un risque (issue #871), preuve du suivi du plan de traitement
 * (ISO/IEC 27001, 6.1.3 et 8.3). Scores calculés depuis la cotation, état « en retard » dès qu'une
 * action dépasse son échéance, carte du registre limitée aux risques traités des entités de la
 * session, onglet refusé sans droit de lecture.
 */
final class RiskTrajectoryTabTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedProfile = [];

    /** @var array<string, mixed> */
    private array $savedEntities = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->savedEntities = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        foreach ($this->savedEntities as $key => $value) {
            $_SESSION[$key] = $value;
        }

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function risk(string $title, array $extra = [], int $entity = 0): int
    {
        $id = (int) (new Risk())->add($extra + [
            'title'                => $title,
            'entities_id'          => $entity,
            'probability'          => 'probable',
            'impact'               => 'high',
            'residual_probability' => 'rare',
            'residual_impact'      => 'low',
            'treatment'            => 'mitigate',
            'status'               => 'in_treatment',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function action(int $riskId, string $description, string $due, string $status = 'planned'): void
    {
        $id = (int) (new RiskTreatmentAction())->add([
            'plugin_grcmanager_risks_id' => $riskId,
            'description'                => $description,
            'due_date'                   => $due,
            'status'                     => $status,
        ]);
        $this->assertGreaterThan(0, $id);
    }

    public function testTrajectoryScoresComeFromTheRatingAndOverdueActionsMakeItLate(): void
    {
        $id = $this->risk('PHPUnit trajectoire en retard');
        $this->action($id, 'PHPUnit action échue', date('Y-m-d', strtotime('-10 days')));
        $this->action($id, 'PHPUnit action terminée', date('Y-m-d', strtotime('-20 days')), 'done');
        $this->action($id, 'PHPUnit action future', date('Y-m-d', strtotime('+30 days')));

        $risk = Risk::getById($id);
        $trajectory = RiskTrajectory::forRisk($risk->fields, RiskTreatmentAction::getActionsForRisk($id));
        $scoring = RiskMatrixConfig::scoring();
        $start = round($scoring->score('probable', 'high'), 2);
        $target = round($scoring->score('rare', 'low'), 2);

        $this->assertSame($start, $trajectory['start']);
        $this->assertSame($target, $trajectory['target']);
        $this->assertSame(Rules::STATE_LATE, $trajectory['state']);
        $this->assertSame(3, $trajectory['total']);
        $this->assertSame(1, $trajectory['done']);
        $this->assertSame(1, $trajectory['late']);
        $this->assertSame(date('Y-m-d', strtotime('+30 days')), $trajectory['planned_end']);
        // Une action terminée sur trois : le réel a baissé d'un tiers de l'écart, le prévu de deux.
        $step = ($start - $target) / 3;
        $this->assertEqualsWithDelta($start - $step, $trajectory['actual_today'], 0.01);
        $this->assertEqualsWithDelta($start - 2 * $step, $trajectory['planned_today'], 0.01);
        $this->assertGreaterThan($trajectory['planned_today'], $trajectory['actual_today']);
    }

    public function testWithoutTargetOrActionsNothingIsCharted(): void
    {
        $noTarget = $this->risk('PHPUnit sans cible', ['residual_probability' => '', 'residual_impact' => '']);
        $trajectory = RiskTrajectory::forRisk(Risk::getById($noTarget)->fields, []);
        $this->assertSame(Rules::STATE_NO_TARGET, $trajectory['state']);

        $noActions = $this->risk('PHPUnit sans action');
        $this->assertSame(
            Rules::STATE_NO_ACTIONS,
            RiskTrajectory::forRisk(Risk::getById($noActions)->fields, [])['state']
        );
        // Cible au même niveau que le risque : aucune réduction à tracer.
        $flat = $this->risk(
            'PHPUnit sans réduction',
            ['residual_probability' => 'probable', 'residual_impact' => 'high']
        );
        $this->assertSame(
            Rules::STATE_NO_REDUCTION,
            RiskTrajectory::forRisk(Risk::getById($flat)->fields, [])['state']
        );

        $states = [Rules::STATE_NO_TARGET, Rules::STATE_NO_REDUCTION, Rules::STATE_NO_ACTIONS, Rules::STATE_DONE];
        foreach ($states as $state) {
            $style = RiskTrajectory::stateStyle($state);
            $this->assertStringStartsWith('bg-', $style['class']);
            $this->assertStringStartsWith('ti-', $style['icon']);
        }
        $this->assertNull(RiskTrajectory::levelBadge('inconnu'));
        $this->assertSame('ti-alert-triangle', RiskTrajectory::levelBadge('critical')['icon']);
        $this->assertNull(RiskTrajectory::levelBadge('low')['icon']);
    }

    public function testRegisterCardListsTreatedRisksOfTheSessionEntitiesLateFirst(): void
    {
        $other = $this->createTestEntity(0, 'PHPUnit filiale trajectoire');
        $late = $this->risk('PHPUnit registre en retard');
        $this->action($late, 'PHPUnit échue', date('Y-m-d', strtotime('-3 days')));
        $ahead = $this->risk('PHPUnit registre en avance');
        $this->action($ahead, 'PHPUnit faite en avance', date('Y-m-d', strtotime('+20 days')), 'done');
        $this->action($ahead, 'PHPUnit à venir', date('Y-m-d', strtotime('+40 days')));
        $accepted = $this->risk('PHPUnit registre accepté', ['treatment' => 'accept', 'status' => 'accepted']);
        $this->action($accepted, 'PHPUnit action hors plan', date('Y-m-d', strtotime('-3 days')));
        $elsewhere = $this->risk('PHPUnit registre autre entité', [], $other);
        $this->action($elsewhere, 'PHPUnit autre entité', date('Y-m-d', strtotime('-3 days')));

        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);

        $data = RiskTrajectory::registerData();
        $names = array_column($data['rows'], 'name');
        $this->assertContains('PHPUnit registre en retard', $names);
        $this->assertContains('PHPUnit registre en avance', $names);
        $this->assertNotContains('PHPUnit registre accepté', $names, 'risque accepté : pas de plan à suivre');
        $this->assertNotContains('PHPUnit registre autre entité', $names, 'entité hors session');
        // Les plans en retard d'abord.
        $this->assertSame(0, $data['rows'][0]['sort']);
        $this->assertLessThan(
            array_search('PHPUnit registre en avance', $names, true),
            array_search('PHPUnit registre en retard', $names, true)
        );
        $this->assertGreaterThanOrEqual(1, $data['counts'][Rules::STATE_LATE]);
        $this->assertGreaterThanOrEqual(1, $data['counts'][Rules::STATE_AHEAD]);
        $this->assertNotNull($data['chart']);
        $this->assertNotEmpty($data['chart']['planned']);
        $this->assertSame(date('Y-m-d'), $data['chart']['today']);
    }

    public function testTabIsRefusedWithoutTheReadRightAndShowsTheMilestones(): void
    {
        $id = $this->risk('PHPUnit onglet trajectoire');
        $due = date('Y-m-d', strtotime('+15 days'));
        $this->action($id, 'PHPUnit jalon fictif', $due);
        $risk = Risk::getById($id);

        $this->assertNotSame('', (new RiskTrajectory())->getTabNameForItem($risk));
        $this->assertSame('', (new RiskTrajectory())->getTabNameForItem(new Risk()));

        ob_start();
        $shown = RiskTrajectory::displayTabContentForItem($risk);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('PHPUnit jalon fictif', $html);

        $_SESSION['glpiactiveprofile'][Risk::$rightname] = 0;
        $this->assertFalse(RiskTrajectory::canView());
        $this->assertSame('', (new RiskTrajectory())->getTabNameForItem($risk));
        ob_start();
        $shown = RiskTrajectory::displayTabContentForItem($risk);
        $html = (string) ob_get_clean();
        $this->assertFalse($shown);
        $this->assertSame('', $html);
    }
}
