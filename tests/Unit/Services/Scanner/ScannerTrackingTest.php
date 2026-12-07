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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Scanner;

use GlpiPlugin\Grcmanager\Services\Cve\RemediationRules;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as R;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerTracking as T;
use PHPUnit\Framework\TestCase;

/**
 * Issue #841 : suivi d'un import à l'autre, délai de correction et doublons avec le parc et entre
 * scanners ; score retenu selon l'outil.
 */
final class ScannerTrackingTest extends TestCase
{
    public function testStatus(): void
    {
        $new = ['first_seen' => '2026-03-02 09:00:00', 'last_seen' => '2026-03-02 09:00:00'] + ['is_resolved' => 0];
        $this->assertSame(['status' => T::STATUS_NEW, 'days' => 3], T::status($new, '2026-03-05'));
        $persistent = ['last_seen' => '2026-03-04 09:00:00'] + $new;
        $this->assertSame(T::STATUS_PERSISTENT, T::status($persistent, '2026-03-05')['status']);
        $fixed = ['is_resolved' => 1, 'date_resolved' => '2026-03-12 08:00:00'] + $new;
        $this->assertSame(['status' => T::STATUS_FIXED, 'days' => 10], T::status($fixed, '2026-04-01'));
    }

    public function testRemediationRecordFollowsThePolicy(): void
    {
        $settings = RemediationRules::settings(['enabled' => true, 'days' => ['critical' => 15]]);
        $row = [
            'first_seen' => '2026-03-01 10:00:00', 'severity' => 9.8, 'score_source' => R::SCORE_CVSS3,
            'is_resolved' => 0, 'date_resolved' => null,
        ];
        $state = RemediationRules::state(T::remediationRecord($row, false), null, '2026-03-20', $settings);
        $this->assertSame(RemediationRules::STATUS_OVERDUE, $state['status']);
        $this->assertSame('2026-03-16', $state['due']);

        $fixed = ['is_resolved' => 1, 'date_resolved' => '2026-03-10 08:00:00'] + $row;
        $state = RemediationRules::state(T::remediationRecord($fixed, false), null, '2026-03-20', $settings);
        $this->assertSame(RemediationRules::STATUS_FIXED, $state['status']);
        $this->assertTrue($state['on_time']);

        // KEV prioritaire ; score inconnu : niveau moyen de la politique.
        $this->assertSame(RemediationRules::KEV, T::remediationRecord($row, true)['level']);
        $unknown = ['score_source' => R::SCORE_UNKNOWN, 'severity' => 4.0] + $row;
        $this->assertSame(RemediationRules::MEDIUM, T::remediationRecord($unknown, false)['level']);
    }

    public function testDuplicatesWithFleetAndOtherScanners(): void
    {
        $row = static fn (int $id, int $computer, string $scanner, float $severity, array $cves): array => [
            'id' => $id, 'computers_id' => $computer, 'scanner' => $scanner, 'severity' => $severity,
            'cve_list' => $cves,
        ];
        $rows = [
            $row(1, 7, 'openvas', 4.3, ['CVE-2011-3389']),
            $row(2, 7, 'nessus', 6.5, ['CVE-2011-3389']),
            $row(3, 7, 'nessus', 9.8, ['CVE-2017-0144']),
            $row(4, 7, 'nessus', 5.0, []),
            $row(5, 0, 'qualys', 5.0, ['CVE-2011-3389']),
        ];
        $flags = T::duplicates($rows, [7 => ['CVE-2017-0144' => true]]);

        // Le plus grave est gardé ; l'autre scanner le signale.
        $this->assertFalse($flags[2]['duplicate']);
        $this->assertTrue($flags[1]['duplicate']);
        $this->assertSame(['nessus'], $flags[1]['scanners']);
        // CVE connue du parc pour cet ordinateur.
        $this->assertTrue($flags[3]['known']);
        $this->assertSame(['CVE-2017-0144'], $flags[3]['park']);
        // Sans CVE, ou sans ordinateur : jamais un doublon.
        $this->assertFalse($flags[4]['duplicate'] || $flags[4]['known']);
        $this->assertFalse($flags[5]['duplicate'] || $flags[5]['known']);

        $unique = T::uniqueOpen($rows, [7 => ['CVE-2017-0144' => true]]);
        $this->assertSame([2, 4, 5], array_column($unique['findings'], 'id'));
        $this->assertSame(1, $unique['known']);
        $this->assertSame(1, $unique['duplicates']);
    }

    public function testResolveScore(): void
    {
        $this->assertSame(
            ['score' => 6.5, 'source' => R::SCORE_CVSS3],
            R::resolveScore([R::SCORE_CVSS3 => 6.5, R::SCORE_CVSS2 => 4.3])
        );
        $this->assertSame(
            ['score' => 9.0, 'source' => R::SCORE_TOOL],
            R::resolveScore([R::SCORE_CVSS3 => 8.1], R::SEVERITY_CRITICAL)
        );
        $this->assertSame(
            ['score' => 4.0, 'source' => R::SCORE_UNKNOWN],
            R::resolveScore([R::SCORE_CVSS3 => null])
        );
        $this->assertSame(7.5, R::score('7.5 (AV:N/AC:L)'));
        $this->assertSame(5.0, R::score('5,0'));
        $this->assertNull(R::score('11'));
        $this->assertNull(R::score('n/a'));
        $this->assertSame(
            ['CVE-2021-41773', 'CVE-2015-0204'],
            R::cves(['cve-2021-41773, CVE-2015-0204', 'CVE-21'])
        );
    }
}
