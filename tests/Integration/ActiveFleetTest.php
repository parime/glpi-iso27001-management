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

use GlpiPlugin\Grcmanager\ActiveFleet;
use GlpiPlugin\Grcmanager\ComplianceAudit;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;

/**
 * Issue #1818 : parc actif selon un ou plusieurs statuts GLPI, sur des éléments fictifs.
 */
final class ActiveFleetTest extends GrcmanagerIntegrationTestCase
{
    protected function tearDown(): void
    {
        ActiveFleet::reset();
        parent::tearDown();
    }

    /**
     * @return array{in_use: int, loan: int, retired: int}
     */
    private function states(): array
    {
        $state = static fn (string $name, int $parent = 0): int => (int) (new \State())->add([
            'name'         => $name . ' ' . random_int(1000, 9999),
            'states_id'    => $parent,
            'entities_id'  => 0,
            'is_recursive' => 1,
        ]);
        $inUse = $state('PHPUnit En service');

        return [
            'in_use'  => $inUse,
            'loan'    => $state('PHPUnit Prêt', $inUse),
            'retired' => $state('PHPUnit Retiré'),
        ];
    }

    private function computer(int $stateId): int
    {
        return (int) (new \Computer())->add([
            'name'        => 'PHPUnit poste parc actif ' . random_int(1, 999999),
            'entities_id' => 0,
            'states_id'   => $stateId,
        ]);
    }

    public function testWithoutSettingTheWholeFleetCounts(): void
    {
        $states = $this->states();
        $retired = $this->computer($states['retired']);

        ActiveFleet::setSettings([], true);

        $this->assertFalse(ActiveFleet::isFiltered());
        $this->assertNull(ActiveFleet::notice());
        $this->assertArrayHasKey($retired, ComplianceAudit::computers());
        $this->assertSame(['x' => 1], ActiveFleet::restrict(['x' => 1], 'glpi_computers'));
        $this->assertSame(['x' => 1], ActiveFleet::restrictLinks(['x' => 1]));
    }

    public function testParentStateIncludesSubStatesAndRetiredIsLeftOut(): void
    {
        $states = $this->states();
        $used = $this->computer($states['in_use']);
        $loan = $this->computer($states['loan']);
        $retired = $this->computer($states['retired']);
        $none = $this->computer(0);

        $saved = ActiveFleet::setSettings([(string) $states['in_use'], 'x', -3, 999999999], true);
        $this->assertSame([$states['in_use']], $saved['states'], 'Statuts inexistants écartés.');
        $this->assertTrue($saved['include_unset']);
        $this->assertSame([0, $states['in_use'], $states['loan']], ActiveFleet::allowedStates());

        $computers = ComplianceAudit::computers();
        $this->assertArrayHasKey($used, $computers);
        $this->assertArrayHasKey($loan, $computers, 'Le sous-statut suit son parent.');
        $this->assertArrayNotHasKey($retired, $computers);
        $this->assertArrayHasKey($none, $computers, 'Sans statut : compté par défaut.');

        $item = new \Computer();
        $item->getFromDB($retired);
        $this->assertFalse(ActiveFleet::isActiveItem($item));
        $item->getFromDB($loan);
        $this->assertTrue(ActiveFleet::isActiveItem($item));

        $notice = ActiveFleet::notice();
        $this->assertNotNull($notice);
        $this->assertCount(1, $notice['states']);
        $this->assertNotSame('', $notice['url'], 'Lien vers le réglage pour qui peut le modifier.');

        // Matériel sans statut écarté sur demande.
        ActiveFleet::setSettings([$states['in_use']], false);
        $this->assertArrayNotHasKey($none, ComplianceAudit::computers());
        $this->assertArrayHasKey($used, ComplianceAudit::computers());
    }

    public function testInstalledSoftwareCountsOnlyTheActiveFleet(): void
    {
        $states = $this->states();
        $name = 'PhpUnitDemo ActiveFleet ' . random_int(1000, 9999);
        $softwareId = (int) (new \Software())->add(['name' => $name, 'entities_id' => 0]);
        $versionId = (int) (new \SoftwareVersion())->add([
            'name'         => '1.0',
            'softwares_id' => $softwareId,
            'entities_id'  => 0,
        ]);
        foreach ([$states['in_use'], $states['loan'], $states['retired']] as $stateId) {
            (new \Item_SoftwareVersion())->add([
                'items_id'            => $this->computer($stateId),
                'itemtype'            => \Computer::class,
                'softwareversions_id' => $versionId,
                'entities_id'         => 0,
            ]);
        }
        $installs = static function () use ($name): int {
            foreach (ParkVulnerabilitySync::installCounts([$name]) as $row) {
                if ($row['software'] === $name) {
                    return $row['installs'];
                }
            }

            return 0;
        };

        ActiveFleet::setSettings([], true);
        $this->assertSame(3, $installs());

        ActiveFleet::setSettings([$states['in_use']], true);
        $this->assertSame(2, $installs(), 'L\'installation du poste retiré n\'est plus comptée.');
    }
}
