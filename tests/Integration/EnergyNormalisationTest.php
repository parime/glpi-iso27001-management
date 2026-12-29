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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\EnergyConsumption;
use GlpiPlugin\Grcmanager\EnergyIndicator;
use GlpiPlugin\Grcmanager\EnergyNormalisation;
use GlpiPlugin\Grcmanager\EnergyUse;
use GlpiPlugin\Grcmanager\Install\EnergyBaselineTables as Tables;
use GlpiPlugin\Grcmanager\Iso50001Requirements;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;

/**
 * Issue #1902 : référence énergétique normalisée d'un indicateur : variables, valeurs mensuelles (saisie
 * et CSV), validation figée et versionnée, revue après un changement, relevés d'une autre entité non
 * comptés, référence simple inchangée, purge, droits. Données fictives ; aucun libellé comparé.
 */
final class EnergyNormalisationTest extends GrcmanagerIntegrationTestCase
{
    private const NOW = '2026-03-10 09:00:00';
    private const DEGREES = [400, 350, 300, 180, 90, 20, 0, 5, 60, 170, 290, 380];
    private const NOISE = [12, -9, 7, -14, 5, 10, -8, 3, -6, 11, -13, 2];

    /** @var array<string, mixed> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO50001]));
        $_SESSION['glpiactiveprofile'] = array_merge($_SESSION['glpiactiveprofile'], [
            SectionRights::ENERGY    => ALLSTANDARDRIGHT,
            StandardRights::ISO50001 => READ,
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->freezeClock((int) strtotime(self::NOW));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->before;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
        Sections::reset();
    }

    private function reading(int $useId, string $month, float $kwh, int $entity = 0): void
    {
        $this->assertGreaterThan(0, (int) (new EnergyConsumption())->add([
            'entities_id'  => $entity,
            EnergyUse::FK  => $useId,
            'energy_type'  => 'electricity',
            'period_start' => $month . '-01',
            'period_end'   => date('Y-m-t', (int) strtotime($month . '-01')),
            'quantity'     => (string) $kwh,
            'unit'         => 'kwh',
        ]));
    }

    /** Indicateur dont la période de référence est 2025, avec douze relevés et une variable renseignée. */
    private function indicator(): EnergyIndicator
    {
        $useId = (int) (new EnergyUse())->add([
            'name' => 'Chauffage fictif 1902 ' . bin2hex(random_bytes(3)), 'entities_id' => 0,
            'energy_type' => 'electricity',
        ]);
        $this->assertGreaterThan(0, $useId);
        $indicator = new EnergyIndicator();
        $id = (int) $indicator->add([
            'name' => 'Indicateur fictif 1902', 'entities_id' => 0, EnergyUse::FK => $useId, 'unit' => 'kWh',
            'baseline_value' => '27000', 'baseline_start' => '2025-01-01', 'baseline_end' => '2025-12-31',
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($indicator->getFromDB($id));
        $this->assertTrue(EnergyNormalisation::addVariable($indicator, 'Degrés-jours', 'DJU'));
        $csv = ['mois;degres_jours'];
        foreach (self::DEGREES as $i => $degrees) {
            $month = sprintf('2025-%02d', $i + 1);
            $this->reading($useId, $month, 1000.0 + 5.0 * $degrees + self::NOISE[$i]);
            $csv[] = $month . ';' . $degrees;
        }
        $simulated = EnergyNormalisation::importCsv($indicator, implode("\n", $csv), true);
        $this->assertSame(12, $simulated['added']);
        $variableId = $this->variableId($indicator);
        $this->assertSame(0, countElementsInTable(Tables::VALUES, ['energyvariables_id' => $variableId]));
        $this->assertSame(12, EnergyNormalisation::importCsv($indicator, implode("\n", $csv), false)['added']);
        $this->assertSame(12, EnergyNormalisation::importCsv($indicator, implode("\n", $csv), false)['unchanged']);

        return $indicator;
    }

    private function variableId(EnergyIndicator $indicator): int
    {
        return (int) array_key_first(EnergyNormalisation::variables((int) $indicator->getID()));
    }

    private function validate(EnergyIndicator $indicator, string $comment = ''): bool
    {
        $model = EnergyNormalisation::tabData($indicator)['models'][0];

        return EnergyNormalisation::validate($indicator, $model['ids'], $model['fingerprint'], $comment);
    }

    private function versions(EnergyIndicator $indicator): int
    {
        return countElementsInTable(Tables::BASELINES, ['energyindicators_id' => (int) $indicator->getID()]);
    }

    public function testValidatedBaselineIsFrozenAndVersioned(): void
    {
        global $DB;

        $indicator = $this->indicator();
        $data = EnergyNormalisation::tabData($indicator);
        $this->assertSame([], $data['blockers']);
        $this->assertCount(1, $data['models']);
        $this->assertSame('valid', $data['models'][0]['status']);
        $this->assertNull($data['current']);
        $this->assertNull(EnergyNormalisation::badge($indicator));

        // Empreinte d'un autre calcul : rien n'est validé.
        $this->assertFalse(EnergyNormalisation::validate($indicator, $data['models'][0]['ids'], 'autre', ''));
        $this->assertFalse(EnergyNormalisation::validate($indicator, [], '', ''));
        $this->assertTrue($this->validate($indicator));
        $this->assertSame(['version' => 1, 'review' => false], EnergyNormalisation::badge($indicator));

        // Mois suivants : un comparé, un hors de la plage observée.
        $useId = (int) $indicator->fields[EnergyUse::FK];
        $this->reading($useId, '2026-01', 2300.0);
        $this->reading($useId, '2026-02', 2300.0);
        $variableId = $this->variableId($indicator);
        $this->assertTrue(EnergyNormalisation::saveMonth($indicator, '2026-01', [$variableId => '300']));
        $this->assertTrue(EnergyNormalisation::saveMonth($indicator, '2026-02', [$variableId => '900']));
        $data = EnergyNormalisation::tabData($indicator);
        $this->assertSame(1, $data['years'][0]['months']);
        $this->assertSame(1, $data['years'][0]['skipped']);
        $this->assertTrue($data['years'][0]['better']);
        $this->assertNotSame('', $data['lines'][0]['why']);
        $this->assertCount(14, $data['chart']['months']);
        $this->assertNull($data['chart']['expected'][13]);

        // Donnée de la période modifiée : la version 1 reste figée et demande une revue.
        $where = ['energyindicators_id' => (int) $indicator->getID(), 'version' => 1];
        $frozen = $DB->request(['FROM' => Tables::BASELINES, 'WHERE' => $where])->current();
        $this->assertTrue(EnergyNormalisation::saveMonth($indicator, '2025-06', [$variableId => '25']));
        $this->assertSame($frozen, $DB->request(['FROM' => Tables::BASELINES, 'WHERE' => $where])->current());
        $this->assertSame(['version' => 1, 'review' => true], EnergyNormalisation::badge($indicator));
        $this->assertTrue($this->validate($indicator));
        $this->assertSame(['version' => 2, 'review' => false], EnergyNormalisation::badge($indicator));
        $this->assertSame(2, $this->versions($indicator));

        // La référence simple de l'indicateur n'a pas changé.
        $this->assertTrue($indicator->getFromDB((int) $indicator->getID()));
        $this->assertEqualsWithDelta(27000.0, (float) $indicator->fields['baseline_value'], 0.001);
    }

    public function testFragileBaselineNeedsAReasonAndMajorChangeAsksForAReview(): void
    {
        $indicator = $this->indicator();
        $this->assertTrue(EnergyNormalisation::deleteMonth($indicator, '2025-04'));
        $this->assertSame('fragile', EnergyNormalisation::tabData($indicator)['models'][0]['status']);
        $this->assertFalse($this->validate($indicator, '  '));
        $this->assertTrue($this->validate($indicator, 'Compteur en panne en avril'));
        $this->assertFalse(EnergyNormalisation::deleteVariable($indicator, $this->variableId($indicator)));

        $this->assertFalse(EnergyNormalisation::reportChange($indicator, '2026-04-01', 'Futur'));
        $this->assertFalse(EnergyNormalisation::reportChange($indicator, '2026-02-01', ''));
        $this->assertTrue(EnergyNormalisation::reportChange($indicator, '2026-02-01', 'Nouvel atelier fictif'));
        $this->assertSame(['version' => 1, 'review' => true], EnergyNormalisation::badge($indicator));
        $evidence = EnergyNormalisation::evidence();
        $this->assertNotNull($evidence);
        $this->assertGreaterThanOrEqual(1, $evidence['validated']);
        $this->assertGreaterThanOrEqual(1, $evidence['review']);
        $rows = array_merge(...array_column(Iso50001Requirements::data()['clauses'], 'rows'));
        $proof = array_column($rows, 'evidence', 'code');
        $this->assertNotSame('', $proof['6.5']);
        $this->assertSame('', $proof['6.3']);

        ob_start();
        $this->assertTrue(EnergyNormalisation::displayTabContentForItem($indicator));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-energy-baseline-current', $html);
        $this->assertStringContainsString('grc-energy-versions', $html);
        $this->assertStringContainsString('Nouvel atelier fictif', $html);
    }

    public function testInputIsCheckedAndOtherEntitiesAreNotCounted(): void
    {
        $indicator = $this->indicator();
        $variableId = $this->variableId($indicator);
        foreach (['', 'Mois', 'degres jours', ['x']] as $name) {
            $this->assertFalse(EnergyNormalisation::addVariable($indicator, $name, ''));
        }
        $this->assertTrue(EnergyNormalisation::addVariable($indicator, 'Production', 'pieces'));
        $this->assertTrue(EnergyNormalisation::addVariable($indicator, 'Occupation', 'jours'));
        $this->assertFalse(EnergyNormalisation::addVariable($indicator, 'Quatrieme', ''));
        $this->assertFalse(EnergyNormalisation::saveMonth($indicator, '2026-05', [$variableId => '1']));
        $this->assertFalse(EnergyNormalisation::saveMonth($indicator, '2026-01', [$variableId => 'abc']));
        $this->assertFalse(EnergyNormalisation::saveMonth($indicator, '2026-01', [$variableId => '']));
        // Variables sans valeur : leurs modèles sont impossibles, sans chiffre ni validation.
        $models = EnergyNormalisation::tabData($indicator)['models'];
        $this->assertCount(7, $models);
        $this->assertSame('impossible', $models[6]['status']);
        $this->assertSame('', $models[6]['fingerprint']);
        $this->assertArrayNotHasKey('equation', $models[6]);
        $this->assertFalse(EnergyNormalisation::validate($indicator, $models[6]['ids'], '', 'motif'));

        $entity = $this->createTestEntity(0, 'PHPUnit 1902 ' . bin2hex(random_bytes(3)));
        $_SESSION['glpiactiveentities'] = [0, $entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0, $entity]);
        $before = $models[0]['equation'];
        $this->reading((int) $indicator->fields[EnergyUse::FK], '2025-06', 99999.0, $entity);
        $data = EnergyNormalisation::tabData($indicator);
        $this->assertSame(1, $data['other_readings']);
        $this->assertSame($before, $data['models'][0]['equation']);
    }

    public function testPurgeAndRights(): void
    {
        $indicator = $this->indicator();
        $this->assertTrue($this->validate($indicator));
        $this->assertNotSame('', (new EnergyNormalisation())->getTabNameForItem($indicator));
        $right = $_SESSION['glpiactiveprofile'][SectionRights::ENERGY];
        $_SESSION['glpiactiveprofile'][SectionRights::ENERGY] = 0;
        $this->assertSame('', (new EnergyNormalisation())->getTabNameForItem($indicator));
        $this->assertFalse(EnergyNormalisation::displayTabContentForItem($indicator));
        $this->assertNull(EnergyNormalisation::evidence());
        $_SESSION['glpiactiveprofile'][SectionRights::ENERGY] = $right;

        $id = (int) $indicator->getID();
        $variableId = $this->variableId($indicator);
        $this->assertTrue($indicator->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(Tables::BASELINES, ['energyindicators_id' => $id]));
        $this->assertSame(0, countElementsInTable(Tables::VARIABLES, ['energyindicators_id' => $id]));
        $this->assertSame(0, countElementsInTable(Tables::VALUES, ['energyvariables_id' => $variableId]));
    }

    public function testThresholdSetting(): void
    {
        EnergyNormalisation::saveMinR2(0.8);
        $this->assertSame(0.8, EnergyNormalisation::minR2());
        EnergyNormalisation::saveMinR2('illisible');
        $this->assertSame(0.5, EnergyNormalisation::minR2());
    }
}
