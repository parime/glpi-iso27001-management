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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Dora;

use GlpiPlugin\Grcmanager\Services\Dora\ResilienceTestRules;
use GlpiPlugin\Grcmanager\Services\Dora\TlptRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Issue #1893 : cycle des TLPT (DORA, articles 26 et 27 ; règlement délégué (UE) 2025/1190). */
final class TlptRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testSettingsAreBounded(): void
    {
        $this->assertSame(36, Rules::months(null));
        $this->assertSame(36, Rules::months('0'));
        $this->assertSame(24, Rules::months('abc', 24));
        $this->assertSame(48, Rules::months('48'));
        $this->assertSame(Rules::MAX_MONTHS, Rules::months(9999));
        $this->assertSame(Rules::DEFAULT_ALERT_DAYS, Rules::alertDays(''));
        $this->assertSame(Rules::MAX_ALERT_DAYS, Rules::alertDays(9999));
        $this->assertSame(Rules::PHASE_PREPARATION, Rules::phase('autre'));
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('inputs')]
    public function testInputErrors(array $fields, string $error): void
    {
        $this->assertSame($error, Rules::error($fields, self::TODAY));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function inputs(): array
    {
        $end = ['red_start_date' => '2025-10-01', 'red_end_date' => '2026-01-10'];

        return [
            'preparation'            => [['phase' => 'preparation'], ''],
            'fin prevue'             => [['phase' => 'red_team', 'red_end_date' => '2026-09-01'], ''],
            'ordre'                  => [
                ['red_start_date' => '2026-02-01', 'red_end_date' => '2026-01-01'], Rules::ERROR_RED_ORDER,
            ],
            'cloture sans fin'       => [['phase' => 'closure'], Rules::ERROR_RED_END_MISSING],
            'cloture avant la fin'   => [
                ['phase' => 'closure', 'red_end_date' => '2026-03-11'], Rules::ERROR_RED_END_FUTURE,
            ],
            'attestation manquante'  => [$end + ['phase' => 'attested'], Rules::ERROR_ATTESTATION_MISSING],
            'attestation trop tot'   => [
                $end + ['phase' => 'attested', 'attestation_date' => '2026-01-09'], Rules::ERROR_ATTESTATION_DATE,
            ],
            'attestation future'     => [
                $end + ['phase' => 'remediation', 'attestation_date' => '2026-04-01'], Rules::ERROR_ATTESTATION_DATE,
            ],
            'atteste'                => [$end + ['phase' => 'attested', 'attestation_date' => '2026-03-01'], ''],
        ];
    }

    public function testNextDueIsCountedFromTheEndOfTheActiveTest(): void
    {
        $this->assertNull(Rules::nextDue(['phase' => 'red_team', 'red_end_date' => '2026-01-10']));
        $this->assertNull(Rules::nextDue(['phase' => 'closure']));
        $fields = ['phase' => 'closure', 'red_end_date' => '2026-01-10'];
        $this->assertSame('2029-01-10', Rules::nextDue($fields));
        $this->assertSame('2028-01-10', Rules::nextDue($fields + ['frequency_months' => 24]));
    }

    public function testStatusAndAlerts(): void
    {
        $this->assertSame(Rules::STATUS_NONE, Rules::status(null, self::TODAY, 180));
        $this->assertSame(Rules::STATUS_OVERDUE, Rules::status('2026-03-09', self::TODAY, 180));
        $this->assertSame(Rules::STATUS_SOON, Rules::status(self::TODAY, self::TODAY, 180));
        $this->assertSame(Rules::STATUS_SOON, Rules::status('2026-09-06', self::TODAY, 180));
        $this->assertSame(Rules::STATUS_OK, Rules::status('2026-09-07', self::TODAY, 180));

        $this->assertFalse(Rules::shouldAlert(Rules::STATUS_OK, '', null, self::TODAY));
        $this->assertTrue(Rules::shouldAlert(Rules::STATUS_SOON, '', null, self::TODAY));
        $this->assertFalse(Rules::shouldAlert(Rules::STATUS_SOON, Rules::STATUS_SOON, '2026-02-09', self::TODAY));
        $this->assertTrue(Rules::shouldAlert(Rules::STATUS_SOON, Rules::STATUS_SOON, '2026-02-08', self::TODAY));
        $this->assertTrue(Rules::shouldAlert(Rules::STATUS_OVERDUE, Rules::STATUS_SOON, '2026-03-09', self::TODAY));
        foreach ([Rules::STATUS_NONE, Rules::STATUS_OK, Rules::STATUS_SOON, Rules::STATUS_OVERDUE] as $status) {
            $this->assertStringStartsWith('ti-', Rules::statusStyle($status)['icon']);
        }
    }

    public function testCycle(): void
    {
        $this->assertSame(['last' => null, 'ongoing' => null], Rules::cycle([]));
        $old = ['id' => 1, 'phase' => 'attested', 'red_end_date' => '2020-01-10'];
        $last = ['id' => 2, 'phase' => 'remediation', 'red_end_date' => '2023-01-10'];
        $ongoing = ['id' => 3, 'phase' => 'threat_intelligence', 'red_end_date' => null];
        $this->assertSame(['last' => $last, 'ongoing' => $ongoing], Rules::cycle([$old, $last, $ongoing]));
    }

    public function testMilestonesOfTheDelegatedRegulation(): void
    {
        $milestones = Rules::milestones([
            'notification_date'   => '2025-06-30',
            'charter_date'        => '2025-09-30',
            'red_end_date'        => '2026-02-02',
            'red_report_date'     => '2026-03-03',
            'closure_notice_date' => null,
        ], self::TODAY);
        $this->assertSame(array_keys(Rules::MILESTONES), array_keys($milestones));
        // Article 9 : 3 mois et 6 mois après la notification.
        $this->assertSame('2025-09-30', $milestones['charter_date']['due']);
        $this->assertFalse($milestones['charter_date']['late']);
        $this->assertSame('2025-12-30', $milestones['scope_date']['due']);
        $this->assertTrue($milestones['scope_date']['late'], 'Jamais envoyé, délai passé.');
        // Article 12 : 4 et 10 semaines après la fin de la phase active.
        $this->assertSame('2026-03-02', $milestones['red_report_date']['due']);
        $this->assertTrue($milestones['red_report_date']['late'], 'Remis un jour trop tard.');
        $this->assertSame('2026-04-13', $milestones['blue_report_date']['due']);
        $this->assertFalse($milestones['blue_report_date']['late']);
        // Articles 12 et 13 : pas de délai tant que l'autorité n'a pas accepté les rapports.
        $this->assertNull($milestones['plan_date']['due']);
        $this->assertFalse($milestones['plan_date']['late']);
    }

    public function testWarnings(): void
    {
        $this->assertSame([], Rules::warnings(['phase' => 'preparation', 'tester' => 'external'], 2, 5));
        $this->assertSame(
            [
                Rules::WARNING_RED_SHORT, Rules::WARNING_FUNCTIONS_MISSING, Rules::WARNING_INTELLIGENCE_MISSING,
                Rules::WARNING_EXTERNAL_NEEDED,
            ],
            Rules::warnings([
                'phase' => 'closure', 'tester' => 'internal', 'red_start_date' => '2025-10-01',
                'red_end_date' => '2025-12-23',
            ], 0, 2)
        );
        // Douze semaines exactement.
        $this->assertSame([], Rules::warnings([
            'phase' => 'closure', 'tester' => 'internal', 'suppliers_id_intelligence' => 3,
            'red_start_date' => '2025-10-01', 'red_end_date' => '2025-12-24',
        ], 1, 1));
    }

    public function testInternalTestersInARow(): void
    {
        $internal = ResilienceTestRules::INTERNAL;
        $external = ResilienceTestRules::EXTERNAL;
        $this->assertSame(0, Rules::internalInARow([]));
        $this->assertSame(0, Rules::internalInARow([$external, $internal]));
        $this->assertSame(2, Rules::internalInARow([$internal, $internal, $external, $internal]));
    }
}
