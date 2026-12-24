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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\FixConfirmationRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Correction d'une vulnérabilité du parc confirmée par l'inventaire, close ou non confirmée.
 */
final class FixConfirmationRulesTest extends TestCase
{
    private const OBSERVED = '2026-10-10 08:00:00';

    private const TODAY = '2026-10-20';

    /**
     * @return array<string, mixed>
     */
    private static function agent(string $inventory): array
    {
        return ['is_deleted' => 0, 'is_dynamic' => 1, 'last_inventory_update' => $inventory];
    }

    public function testMachineStates(): void
    {
        $this->assertSame(Rules::MACHINE_REMOVED, Rules::machineState(null, self::OBSERVED, self::TODAY));
        $this->assertSame(
            Rules::MACHINE_REMOVED,
            Rules::machineState(['is_deleted' => 1] + self::agent('2026-10-15 10:00:00'), self::OBSERVED, self::TODAY)
        );
        $this->assertSame(
            Rules::MACHINE_MANUAL,
            Rules::machineState(['is_deleted' => 0, 'is_dynamic' => 0], self::OBSERVED, self::TODAY)
        );
        $this->assertSame(
            Rules::MACHINE_MANUAL,
            Rules::machineState(['is_deleted' => 0, 'last_inventory_update' => null], self::OBSERVED, self::TODAY)
        );
        $this->assertSame(
            Rules::MACHINE_INVENTORIED,
            Rules::machineState(self::agent('2026-10-15 10:00:00'), self::OBSERVED, self::TODAY)
        );
        $this->assertSame(
            Rules::MACHINE_PENDING,
            Rules::machineState(self::agent('2026-10-10 08:00:00'), self::OBSERVED, self::TODAY),
            'Inventaire du même instant que le constat : il ne prouve rien.'
        );
        $this->assertSame(
            Rules::MACHINE_PENDING,
            Rules::machineState(self::agent('2026-10-01 09:00:00'), self::OBSERVED, self::TODAY),
            'Inventaire antérieur au dernier constat.'
        );
        $this->assertSame(
            Rules::MACHINE_PENDING,
            Rules::machineState(self::agent('2026-08-01 09:00:00'), '2026-07-01 08:00:00', self::TODAY),
            'Postérieur au constat, mais ancien (plus de 30 jours).'
        );
    }

    public function testStillInstalledVersionClosesWithoutFix(): void
    {
        $assets = ['Computer:1' => self::agent('2026-10-15 10:00:00')];
        $verdict = Rules::evaluate(true, $assets, self::OBSERVED, '2026-10-10', self::TODAY);
        $this->assertSame(['status' => Rules::CLOSED, 'date' => null, 'pending' => 0], $verdict);
    }

    public function testEveryMachineMustConfirm(): void
    {
        $assets = [
            'Computer:1' => self::agent('2026-10-15 10:00:00'),
            'Computer:2' => self::agent('2026-10-09 10:00:00'),
            'Phone:3'    => null,
        ];
        $verdict = Rules::evaluate(false, $assets, self::OBSERVED, '2026-10-10', self::TODAY);
        $this->assertSame(Rules::UNCONFIRMED, $verdict['status']);
        $this->assertSame(1, $verdict['pending']);
        $this->assertNull($verdict['date']);

        $assets['Computer:2'] = self::agent('2026-10-18 07:30:00');
        $verdict = Rules::evaluate(false, $assets, self::OBSERVED, '2026-10-10', self::TODAY);
        $this->assertSame(Rules::CONFIRMED, $verdict['status']);
        $this->assertSame('2026-10-18', $verdict['date'], 'Le plus récent inventaire qui confirme.');
    }

    public function testFixDateIsBounded(): void
    {
        $removedOnly = Rules::evaluate(false, ['Computer:1' => null], self::OBSERVED, '2026-10-10', self::TODAY);
        $this->assertSame(['status' => Rules::CONFIRMED, 'date' => self::TODAY, 'pending' => 0], $removedOnly);

        $future = Rules::evaluate(
            false,
            ['Computer:1' => self::agent('2026-11-02 10:00:00')],
            self::OBSERVED,
            '2026-10-10',
            self::TODAY
        );
        $this->assertSame(self::TODAY, $future['date'], 'Jamais après aujourd\'hui.');

        $noMachine = Rules::evaluate(false, [], self::OBSERVED, '2026-10-10', self::TODAY);
        $this->assertSame(Rules::CONFIRMED, $noMachine['status']);
    }

    public function testRegressionOnlyAfterAConfirmedFix(): void
    {
        $this->assertTrue(Rules::isRegression(['date_fixed' => '2026-10-01', 'fix_confirmed' => 1]));
        $this->assertFalse(Rules::isRegression(['date_fixed' => '2026-10-01', 'fix_confirmed' => 0]));
        $this->assertFalse(Rules::isRegression(['date_fixed' => null, 'fix_confirmed' => 1]));
    }

    public function testMachineKeys(): void
    {
        $this->assertSame('Computer:12', Rules::machineKey('Computer', 12));
        $this->assertSame(['itemtype' => 'Computer', 'items_id' => 12], Rules::parseMachineKey('Computer:12'));
        $this->assertSame(
            ['itemtype' => 'Glpi\\CustomAsset\\ServerAsset', 'items_id' => 4],
            Rules::parseMachineKey('Glpi\\CustomAsset\\ServerAsset:4')
        );
        $this->assertNull(Rules::parseMachineKey('Computer:0'));
        $this->assertNull(Rules::parseMachineKey('1Computer:3'));
        $this->assertNull(Rules::parseMachineKey('Computer;DROP:3'));
    }
}
