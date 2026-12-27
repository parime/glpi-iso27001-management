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

use Computer;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\EnergyConsumption;
use GlpiPlugin\Grcmanager\EnergyUse;
use GlpiPlugin\Grcmanager\Install\EnergyTables;
use GlpiPlugin\Grcmanager\Iso50001Requirements;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyConsumptionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Location;

/**
 * Issue #1812, lot 3 : relevés de consommation d'énergie par période (6.6). Saisie (kWh calculés ou
 * saisis, période vérifiée, nom par défaut), usage et lieu préremplis, élément du parc lisible
 * seulement, import CSV (simulation, création, pas de doublon, noms inconnus signalés), compteurs,
 * usage supprimé oublié, droits. Données fictives ; aucun libellé comparé.
 */
final class EnergyConsumptionTest extends GrcmanagerIntegrationTestCase
{
    private const NOW = '2026-03-10 09:00:00';

    /** @var array<string, mixed> */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO50001]));
        $this->allow([]);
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

    /** @param array<string, int> $changes */
    private function allow(array $changes): void
    {
        $_SESSION['glpiactiveprofile'] = array_merge($_SESSION['glpiactiveprofile'], [
            SectionRights::ENERGY    => ALLSTANDARDRIGHT,
            StandardRights::ISO50001 => READ,
            StandardRights::ISO27001 => READ,
            Location::$rightname     => ALLSTANDARDRIGHT,
            Computer::$rightname     => ALLSTANDARDRIGHT,
        ], $changes);
    }

    /** @param array<string, mixed> $input */
    private function reading(array $input = []): int
    {
        return (int) (new EnergyConsumption())->add(array_merge([
            'entities_id'  => 0,
            'energy_type'  => 'electricity',
            'period_start' => '2026-01-01',
            'period_end'   => '2026-01-31',
            'quantity'     => '1000',
            'unit'         => Rules::UNIT_KWH,
        ], $input));
    }

    /** @param array<string, mixed> $input */
    private function energyUse(array $input = []): int
    {
        $id = (int) (new EnergyUse())->add(array_merge([
            'name' => 'Salle fictive 1812 ' . bin2hex(random_bytes(3)), 'entities_id' => 0,
            'energy_type' => 'electricity',
        ], $input));
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testManualEntryComputesKwhAndChecksThePeriod(): void
    {
        $id = $this->reading(['quantity' => '12,5', 'unit' => 'MWh']);
        $this->assertGreaterThan(0, $id);
        $item = new EnergyConsumption();
        $this->assertTrue($item->getFromDB($id));
        $this->assertEqualsWithDelta(12500.0, (float) $item->fields['kwh'], 0.001);
        $this->assertSame(Rules::UNIT_MWH, $item->fields['unit']);
        $this->assertSame(Rules::SOURCE_MANUAL, $item->fields['source']);
        $this->assertNotSame('', (string) $item->fields['name']);

        // Une saisie de kWh incohérente avec l'unité d'énergie est recalculée.
        $this->assertTrue($item->update(['id' => $id, 'quantity' => '2', 'unit' => 'gj', 'kwh' => '1']));
        $this->assertTrue($item->getFromDB($id));
        $this->assertEqualsWithDelta(555.556, (float) $item->fields['kwh'], 0.001);
        // L'origine ne se change pas après coup.
        $this->assertTrue($item->update(['id' => $id, 'source' => Rules::SOURCE_CSV]));
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame(Rules::SOURCE_MANUAL, $item->fields['source']);

        $this->assertSame(0, $this->reading(['unit' => 'm3']));
        $this->assertGreaterThan(0, $this->reading(['unit' => 'm3', 'kwh' => '10500']));
        $this->assertSame(0, $this->reading(['period_end' => '2025-12-01']));
        $this->assertSame(0, $this->reading(['period_start' => '2026-04-01', 'period_end' => '2026-04-30']));
        $this->assertSame(0, $this->reading(['period_start' => '2024-01-01', 'period_end' => '2025-06-30']));
        $this->assertSame(0, $this->reading(['quantity' => '-5']));
        $this->assertSame(0, $this->reading(['quantity' => '']));
    }

    public function testUsePresetAndLinkedItemMustBeReadable(): void
    {
        $locationId = (int) (new Location())->add(['name' => 'Salle serveurs fictive 1812', 'entities_id' => 0]);
        $useId = $this->energyUse(['energy_type' => 'natural_gas', 'locations_id' => $locationId]);
        $form = new EnergyConsumption();
        ob_start();
        $form->showForm(0, [EnergyUse::FK => $useId]);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('items_id', $html);
        $this->assertSame($useId, (int) $form->fields[EnergyUse::FK]);
        $this->assertSame('natural_gas', $form->fields['energy_type']);
        $this->assertSame($locationId, (int) $form->fields['locations_id']);

        $computerId = (int) (new Computer())->add(['name' => 'Serveur fictif 1812', 'entities_id' => 0]);
        $id = $this->reading(['itemtype' => Computer::class, 'items_id' => $computerId]);
        $item = new EnergyConsumption();
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame(Computer::class, $item->fields['itemtype']);
        $this->assertSame($computerId, (int) $item->fields['items_id']);

        // Type hors liste : lien vidé.
        $id = $this->reading(['itemtype' => \User::class, 'items_id' => 2]);
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame('', $item->fields['itemtype']);
        $this->assertSame(0, (int) $item->fields['items_id']);

        // Usage illisible (autre entité hors session) : refusé.
        $entity = $this->createTestEntity(0, 'PHPUnit 1812 releves ' . bin2hex(random_bytes(3)));
        $hidden = $this->energyUse(['entities_id' => $entity]);
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $this->assertSame(0, $this->reading([EnergyUse::FK => $hidden]));
    }

    public function testCsvImportSimulatesCreatesAndSkipsDuplicates(): void
    {
        $useName = 'Chauffage fictif 1812 ' . bin2hex(random_bytes(3));
        $useId = $this->energyUse(['name' => $useName, 'energy_type' => 'natural_gas']);
        $csv = implode("\n", [
            'debut;fin;energie;quantite;unite;kwh;usage;lieu;materiel',
            '2026-01-01;2026-01-31;gaz;2350;m3;24675;' . $useName . ';;',
            '01/02/2026;28/02/2026;electricite;"18,4";MWh;;Usage inconnu 1812;Lieu inconnu 1812;',
            '2026-02-01;2026-02-28;gaz;100;m3;;;;',
            '2026-02-30;2026-03-01;gaz;100;kWh;;;;',
        ]);
        $table = EnergyTables::CONSUMPTIONS;
        $before = countElementsInTable($table);

        $simulated = EnergyConsumption::importCsv($csv, true);
        $this->assertSame(2, $simulated['created']);
        $this->assertSame(0, $simulated['skipped']);
        $this->assertEqualsWithDelta(24675.0 + 18400.0, $simulated['kwh'], 0.001);
        // Erreurs de lecture d'abord (lignes 4 et 5), puis noms inconnus de la ligne 3.
        $this->assertSame([4, 5, 3, 3], array_column($simulated['errors'], 'line'));
        $this->assertSame($before, countElementsInTable($table));

        $done = EnergyConsumption::importCsv($csv, false);
        $this->assertSame(2, $done['created']);
        $this->assertSame($before + 2, countElementsInTable($table));
        $this->assertSame(1, countElementsInTable($table, [EnergyUse::FK => $useId, 'source' => Rules::SOURCE_CSV]));

        $again = EnergyConsumption::importCsv($csv, false);
        $this->assertSame(0, $again['created']);
        $this->assertSame(2, $again['skipped']);
        $this->assertSame($before + 2, countElementsInTable($table));
    }

    public function testCountersPurgeAndRights(): void
    {
        $entity = $this->createTestEntity(0, 'PHPUnit 1812 compteurs ' . bin2hex(random_bytes(3)));
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiactive_entity'] = $entity;
        $read = $this->energyUse([
            'entities_id' => $entity, 'is_significant' => 1, 'significance_reason' => 'consumption',
        ]);
        $this->energyUse(['entities_id' => $entity, 'is_significant' => 1, 'significance_reason' => 'potential']);
        $this->reading(['entities_id' => $entity, EnergyUse::FK => $read, 'quantity' => '3', 'unit' => 'MWh']);
        $this->reading(['entities_id' => $entity, 'period_start' => '2024-11-01', 'period_end' => '2024-11-30']);

        $counts = EnergyConsumption::indicators();
        $this->assertSame(2, $counts['total']);
        $this->assertEqualsWithDelta(3000.0, $counts['recent_kwh'], 0.001);
        $this->assertSame(1, $counts['uses_without']);
        $this->assertSame('2026-01-31', $counts['last_end']);
        $this->assertSame(1, EnergyConsumption::missingReadingsCard()['number']);
        $this->assertEqualsWithDelta(3000.0, EnergyConsumption::recentKwh([EnergyUse::FK => $read]), 0.001);
        $this->assertNotSame('', Iso50001Requirements::data()['measured_kwh']);
        ob_start();
        EnergyConsumption::showOverview();
        $this->assertStringContainsString('grc-energy-readings', (string) ob_get_clean());

        $use = new EnergyUse();
        $this->assertTrue($use->delete(['id' => $read], true));
        $this->assertSame(0, countElementsInTable(EnergyTables::CONSUMPTIONS, [EnergyUse::FK => $read]));
        $this->assertSame(2, EnergyConsumption::indicators()['total']);

        $ids = array_column((new EnergyConsumption())->rawSearchOptions(), 'id');
        $this->assertSame(count($ids), count(array_unique($ids)));

        $this->allow([SectionRights::ENERGY => 0]);
        $this->assertFalse(EnergyConsumption::canView());
        $this->assertSame(0, EnergyConsumption::indicators()['total']);
        $this->assertSame('', EnergyConsumption::missingReadingsCard()['url']);
        $this->allow([StandardRights::ISO50001 => 0]);
        $this->assertFalse(EnergyConsumption::canView());
    }
}
