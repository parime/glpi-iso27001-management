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

use GlpiPlugin\Grcmanager\Services\Cve\ParkExecutiveReportRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1493 : calculs du rapport PDF « Vulnérabilités du parc » pour la direction.
 */
final class ParkExecutiveReportRulesTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function vuln(string $cve, int $product, array $values = []): array
    {
        return $values + [
            'canonical_id' => $product,
            'product'      => 'Produit ' . $product,
            'cve_id'       => $cve,
            'is_kev'       => false,
            'kev_due'      => '',
            'cvss'         => 5.0,
            'epss'         => 0.01,
            'machines'     => 1,
            'priority'     => false,
            'tickets_id'   => 0,
        ];
    }

    /**
     * @return array{canonical_id: int, product: string, version: string, machines: int, status: string}
     */
    private static function version(int $product, string $version, int $machines, string $status): array
    {
        return [
            'canonical_id' => $product,
            'product'      => 'Produit ' . $product,
            'version'      => $version,
            'machines'     => $machines,
            'status'       => $status,
        ];
    }

    public function testUpToDateCountsInstallationsAndIgnoresUnknown(): void
    {
        $result = Rules::upToDate([
            ['status' => 'current', 'machines' => 18],
            ['status' => 'to_update', 'machines' => 1],
            ['status' => 'action_required', 'machines' => 1],
            ['status' => 'unknown', 'machines' => 7],
        ]);
        $this->assertSame(
            ['percent' => 90, 'current' => 18, 'outdated' => 2, 'unknown' => 7, 'level' => Rules::LEVEL_GOOD],
            $result
        );
        $this->assertSame(
            ['percent' => null, 'current' => 0, 'outdated' => 0, 'unknown' => 3, 'level' => Rules::LEVEL_NONE],
            Rules::upToDate([['status' => 'unknown', 'machines' => 3]])
        );
        $this->assertSame(66, Rules::upToDate([
            ['status' => 'current', 'machines' => 2],
            ['status' => 'to_update', 'machines' => 1],
        ])['percent'], 'Arrondi vers le bas : 66,7 % ne devient pas 67 %.');
    }

    public function testLevelThresholds(): void
    {
        $this->assertSame(Rules::LEVEL_GOOD, Rules::level(100));
        $this->assertSame(Rules::LEVEL_GOOD, Rules::level(Rules::GOOD_THRESHOLD));
        $this->assertSame(Rules::LEVEL_WARNING, Rules::level(Rules::GOOD_THRESHOLD - 1));
        $this->assertSame(Rules::LEVEL_WARNING, Rules::level(Rules::WARNING_THRESHOLD));
        $this->assertSame(Rules::LEVEL_BAD, Rules::level(Rules::WARNING_THRESHOLD - 1));
        $this->assertSame(Rules::LEVEL_BAD, Rules::level(0));
        $this->assertSame(Rules::LEVEL_NONE, Rules::level(null));
    }

    public function testExploitedVulnerabilityOverridesThePercentage(): void
    {
        $this->assertSame(Rules::LEVEL_GOOD, Rules::state(95, [self::vuln('CVE-1', 1)]));
        $this->assertSame(
            Rules::STATE_EXPLOITED,
            Rules::state(95, [self::vuln('CVE-1', 1), self::vuln('CVE-2', 1, ['is_kev' => true])])
        );
        $this->assertSame(Rules::LEVEL_NONE, Rules::state(null, []));
    }

    public function testTopVulnerabilitiesPutExploitedFirstWithTheClosestDeadline(): void
    {
        $rows = [
            self::vuln('CVE-A', 1, ['cvss' => 10.0]),
            self::vuln('CVE-B', 2, ['is_kev' => true, 'kev_due' => '2026-12-30', 'cvss' => 7.0]),
            self::vuln('CVE-C', 3, ['is_kev' => true, 'kev_due' => '2026-12-20', 'cvss' => 6.0]),
            self::vuln('CVE-D', 4, ['is_kev' => true, 'kev_due' => '', 'cvss' => 9.8]),
            self::vuln('CVE-E', 5, ['cvss' => null]),
            self::vuln('CVE-F', 6, ['cvss' => 10.0, 'epss' => 0.9]),
        ];
        $this->assertSame(
            ['CVE-C', 'CVE-B', 'CVE-D', 'CVE-F', 'CVE-A', 'CVE-E'],
            array_column(Rules::topVulnerabilities($rows), 'cve_id')
        );
        $this->assertSame(['CVE-C', 'CVE-B'], array_column(Rules::topVulnerabilities($rows, 2), 'cve_id'));
        $this->assertSame([], Rules::topVulnerabilities($rows, -1));
    }

    public function testActionPlanGroupsBySoftwareAndExplainsWhy(): void
    {
        $rows = [
            self::vuln('CVE-1', 1, ['cvss' => 6.0, 'machines' => 4]),
            self::vuln('CVE-2', 1, ['cvss' => 7.5, 'machines' => 9, 'tickets_id' => 42]),
            self::vuln('CVE-3', 2, ['is_kev' => true, 'kev_due' => '2027-01-10', 'cvss' => null, 'machines' => 2]),
            self::vuln('CVE-4', 2, ['is_kev' => true, 'kev_due' => '2027-01-05', 'cvss' => 8.0, 'machines' => 1]),
            self::vuln('CVE-5', 3, ['cvss' => 9.1]),
            self::vuln('CVE-6', 4, ['cvss' => 5.0, 'remediation' => ['status' => 'overdue']]),
            self::vuln('CVE-7', 5, ['cvss' => 6.0, 'priority' => true]),
        ];
        $versions = [
            self::version(6, '1.0', 3, 'action_required'),
            self::version(6, '1.1', 2, 'action_required'),
            self::version(1, '2.0', 5, 'action_required'),
            self::version(7, '1.0', 8, 'to_update'),
        ];
        $plan = Rules::actionPlan($rows, $versions);

        $this->assertSame([2, 4, 3, 1, 5, 6], array_column($plan, 'canonical_id'));
        $this->assertSame(
            [
                Rules::REASON_KEV, Rules::REASON_OVERDUE, Rules::REASON_CRITICAL,
                Rules::REASON_OTHER, Rules::REASON_PRIORITY, Rules::REASON_VERSION,
            ],
            array_column($plan, 'reason')
        );
        $this->assertSame(
            ['machines' => 2, 'kev' => 2, 'max_cvss' => 8.0, 'kev_due' => '2027-01-05'],
            array_intersect_key($plan[0], array_flip(['kev', 'kev_due', 'max_cvss', 'machines']))
        );
        $this->assertSame(
            ['machines' => 9, 'cves' => 2, 'tickets_id' => 42, 'versions' => ['2.0']],
            array_intersect_key($plan[3], array_flip(['cves', 'tickets_id', 'machines', 'versions'])),
            'Une version « action requise » d\'un logiciel déjà listé ne double pas ses postes.'
        );
        $this->assertSame(
            ['machines' => 5, 'cves' => 0, 'versions' => ['1.0', '1.1']],
            array_intersect_key($plan[5], array_flip(['cves', 'machines', 'versions']))
        );
        $this->assertArrayNotHasKey('priority', $plan[0]);
        $this->assertCount(3, Rules::actionPlan($rows, $versions, 3));
        $this->assertSame([], Rules::actionPlan([], []));
    }

    public function testSoftwareToActKeepsActionsThenUpdates(): void
    {
        $result = Rules::softwareToAct([
            ['product' => 'B', 'version' => '1', 'machines' => 1, 'status' => 'to_update'],
            ['product' => 'A', 'version' => '1', 'machines' => 9, 'status' => 'current'],
            ['product' => 'C', 'version' => '1', 'machines' => 2, 'status' => 'action_required'],
            ['product' => 'D', 'version' => '1', 'machines' => 5, 'status' => 'to_update'],
            ['product' => 'E', 'version' => '1', 'machines' => 5, 'status' => 'unknown'],
        ], 2);
        $this->assertSame(3, $result['total']);
        $this->assertSame(['C', 'D'], array_column($result['rows'], 'product'));
    }

    public function testHistoryByMonthAndEntity(): void
    {
        $records = [
            ['date_first_seen' => '2026-10-03', 'date_fixed' => '2026-11-20', 'entities' => [1]],
            ['date_first_seen' => '2026-11-15', 'date_fixed' => null, 'entities' => [1, 2]],
            ['date_first_seen' => '2026-12-01', 'date_fixed' => '2026-12-10', 'entities' => [1]],
            ['date_first_seen' => '2026-05-01', 'date_fixed' => null, 'entities' => [1]],
            ['date_first_seen' => '2026-12-02', 'date_fixed' => null, 'entities' => [3]],
        ];
        $history = Rules::history($records, [1, 2], '2026-12-14', 3);
        $this->assertSame([
            ['month' => '2026-10', 'detected' => 1, 'fixed' => 0, 'open' => 2],
            ['month' => '2026-11', 'detected' => 1, 'fixed' => 1, 'open' => 2],
            ['month' => '2026-12', 'detected' => 1, 'fixed' => 1, 'open' => 2],
        ], $history);

        $all = Rules::history($records, [], '2026-12-14', 1);
        $this->assertSame([['month' => '2026-12', 'detected' => 2, 'fixed' => 1, 'open' => 3]], $all);
        $this->assertCount(6, Rules::history([], [], '2026-03-31'));
        $this->assertSame(
            '2025-10',
            Rules::history([], [], '2026-03-31')[0]['month'],
            'Fin de mois : pas de saut de mois.'
        );
    }
}
