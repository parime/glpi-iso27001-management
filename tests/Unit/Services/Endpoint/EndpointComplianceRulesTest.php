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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Endpoint;

use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #839 : règles de la conformité des postes (valeurs documentées de complianceState,
 * exposureLevel, healthStatus et des gravités ; dates de l'API).
 */
final class EndpointComplianceRulesTest extends TestCase
{
    public function testComplianceStatesAreTheDocumentedOnes(): void
    {
        foreach (Rules::COMPLIANCE_STATES as $state) {
            self::assertSame($state, Rules::compliance($state));
        }
        self::assertSame('unknown', Rules::compliance('Compliant'), 'Sensible à la casse, comme l\'énumération.');
        self::assertSame('unknown', Rules::compliance(null));
        self::assertTrue(Rules::isNonCompliant('noncompliant'));
        self::assertTrue(Rules::isNonCompliant('inGracePeriod'));
        self::assertFalse(Rules::isNonCompliant('configManager'));
        self::assertFalse(Rules::isNonCompliant('conflict'));
    }

    public function testDatesWithSevenDigitFractionsAndOffsets(): void
    {
        self::assertSame('2017-01-01 08:02:49', Rules::date('2017-01-01T00:02:49.3205976-08:00', 'UTC'));
        self::assertSame('2021-01-25 07:27:36', Rules::date('2021-01-25T07:27:36.052313Z', 'UTC'));
        self::assertNull(Rules::date(''));
        self::assertNull(Rules::date('pas une date'));
        self::assertNull(Rules::date(12));
    }

    public function testStaleSynchronisation(): void
    {
        self::assertTrue(Rules::isStale(null, '2026-12-08'));
        self::assertTrue(Rules::isStale('2026-11-07 10:00:00', '2026-12-08'));
        self::assertFalse(Rules::isStale('2026-11-08 10:00:00', '2026-12-08'));
    }

    public function testVulnerabilitiesAreCountedOncePerCveWithTheHighestSeverity(): void
    {
        $by = Rules::vulnerabilitiesByMachine([
            ['machineId' => 'm1', 'cveId' => 'CVE-2026-1', 'severity' => 'High'],
            ['machineId' => 'm1', 'cveId' => 'cve-2026-1', 'severity' => 'Critical'],
            ['machineId' => 'm1', 'cveId' => 'CVE-2026-2', 'severity' => 'Medium'],
            ['machineId' => 'm1', 'cveId' => 'CVE-2026-3', 'severity' => 'Autre'],
            ['machineId' => 'm2', 'cveId' => 'CVE-2026-4', 'severity' => 'Low'],
            ['machineId' => '', 'cveId' => 'CVE-2026-5', 'severity' => 'High'],
        ]);
        self::assertSame(['m1', 'm2'], array_keys($by));
        self::assertSame(
            ['total' => 3, 'critical' => 1, 'high' => 0, 'medium' => 1, 'low' => 0,
                'cves' => ['CVE-2026-1', 'CVE-2026-2', 'CVE-2026-3']],
            $by['m1']
        );
        self::assertSame(1, $by['m2']['low']);
    }

    public function testStatusOfADevice(): void
    {
        $intune = [
            'source'    => 'intune', 'compliance' => 'compliant', 'encrypted' => true,
            'last_sync' => '2026-12-07 10:00:00',
        ];
        $day = '2026-12-08';
        self::assertSame(Rules::STATUS_OK, Rules::status($intune, '2026-12-08'));
        self::assertSame(Rules::STATUS_CRITICAL, Rules::status(['encrypted' => false] + $intune, '2026-12-08'));
        self::assertSame(Rules::STATUS_CRITICAL, Rules::status(['compliance' => 'inGracePeriod'] + $intune, $day));
        self::assertSame(Rules::STATUS_WARNING, Rules::status(['compliance' => 'error'] + $intune, '2026-12-08'));
        self::assertSame(Rules::STATUS_WARNING, Rules::status(['last_sync' => '2026-01-01 00:00:00'] + $intune, $day));

        $defender = [
            'source' => 'defender', 'exposure' => 'Low', 'vuln_critical' => 0, 'vuln_high' => 0, 'health' => 'Active',
        ];
        self::assertSame(Rules::STATUS_OK, Rules::status($defender, '2026-12-08'));
        self::assertSame(Rules::STATUS_CRITICAL, Rules::status(['vuln_critical' => 1] + $defender, '2026-12-08'));
        self::assertSame(Rules::STATUS_CRITICAL, Rules::status(['exposure' => 'High'] + $defender, '2026-12-08'));
        self::assertSame(Rules::STATUS_WARNING, Rules::status(['health' => 'Inactive'] + $defender, '2026-12-08'));
        self::assertSame(Rules::STATUS_WARNING, Rules::status(['vuln_high' => 2] + $defender, '2026-12-08'));
    }
}
