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

namespace GlpiPlugin\Grcmanager\Tests\Services\DependencyTrack;

use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackParser as Parser;
use GlpiPlugin\Grcmanager\Tests\Mock\MockDependencyTrack;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1442 : lecture des réponses réelles (anonymisées) d'un serveur Dependency-Track 4.14.8.
 */
final class DependencyTrackParserTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private static function list(string $fixture): array
    {
        return Parser::list(MockDependencyTrack::fixture($fixture)) ?? [];
    }

    public function testProjectWithItsMetrics(): void
    {
        $projects = array_map([Parser::class, 'project'], self::list('projects.json'));
        $byName = array_column($projects, null, 'name');

        $portail = $byName['portail-demo'];
        self::assertSame(MockDependencyTrack::PORTAIL, $portail['uuid']);
        self::assertSame('1.4.0', $portail['version']);
        self::assertSame('APPLICATION', $portail['classifier']);
        self::assertSame(1, $portail['is_active']);
        self::assertSame(1, $portail['has_metrics']);
        self::assertGreaterThan(0, $portail['critical']);
        self::assertSame(2, $portail['findings_audited'] > 0 ? 2 : 0);
        self::assertGreaterThan(0, $portail['policy_fail']);
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            (string) $portail['last_bom_import']
        );
        self::assertIsFloat($portail['risk_score']);
    }

    public function testFindingWithAnalysisStateAndCveAlias(): void
    {
        $findings = array_map([Parser::class, 'finding'], self::list('findings-portail.json'));
        $byId = array_column($findings, null, 'vuln_id');

        $exploitable = $byId['GHSA-2gwj-7jmv-h26r'];
        self::assertSame('django', $exploitable['component_name']);
        self::assertSame('3.2.0', $exploitable['component_version']);
        self::assertSame('CVE-2022-28346', $exploitable['cve_id']);
        self::assertSame('GITHUB', $exploitable['source']);
        self::assertSame('CRITICAL', $exploitable['severity']);
        self::assertSame('EXPLOITABLE', $exploitable['analysis_state']);
        self::assertSame(0, $exploitable['is_suppressed']);
        // Pas de cvssV3BaseScore ni d'EPSS dans les avis GitHub du laboratoire : rien d'inventé.
        self::assertNull($exploitable['cvss']);
        self::assertNull($exploitable['epss']);

        self::assertSame('NOT_AFFECTED', $byId['GHSA-68w8-qjq3-2gfm']['analysis_state']);
        self::assertSame(1, $byId['GHSA-68w8-qjq3-2gfm']['is_suppressed']);
        self::assertSame('NOT_SET', $byId['GHSA-w24h-v9qh-8gxj']['analysis_state']);
    }

    public function testNvdFindingCarriesTheCvssBaseScore(): void
    {
        $finding = Parser::finding(self::list('findings-intranet.json')[0]);

        self::assertNotNull($finding);
        self::assertSame('NVD', $finding['source']);
        self::assertStringStartsWith('CVE-', $finding['vuln_id']);
        self::assertSame($finding['vuln_id'], $finding['cve_id']);
        self::assertIsFloat($finding['cvss']);
    }

    public function testEpssIsReadWhenTheServerGivesIt(): void
    {
        $item = self::list('findings-intranet.json')[0];
        $item['vulnerability']['epssScore'] = 0.94321;
        $item['vulnerability']['epssPercentile'] = 0.99912;
        $finding = Parser::finding($item);

        self::assertSame(0.94321, $finding['epss']);
        self::assertSame(0.99912, $finding['epss_percentile']);
        $item['vulnerability']['epssScore'] = 7;
        self::assertNull(Parser::finding($item)['epss']);
    }

    public function testViolationWithPolicyStateTypeAndSuppression(): void
    {
        $violations = array_map([Parser::class, 'violation'], self::list('violations-portail.json'));

        self::assertSame(['FAIL', 'WARN', 'FAIL', 'FAIL'], array_column($violations, 'violation_state'));
        self::assertSame(['SECURITY', 'LICENSE', 'SECURITY', 'SECURITY'], array_column($violations, 'type'));
        self::assertSame([0, 0, 0, 1], array_column($violations, 'is_suppressed'));
        self::assertSame('APPROVED', $violations[3]['analysis_state']);
        self::assertSame('SEVERITY', $violations[0]['condition_subject']);
        self::assertNotSame('', $violations[0]['policy_name']);
    }

    public function testTeamAndWritePermissions(): void
    {
        $team = Parser::team(MockDependencyTrack::fixture('team-self.json'));

        self::assertNotNull($team);
        self::assertEqualsCanonicalizing(
            ['VIEW_POLICY_VIOLATION', 'VIEW_PORTFOLIO', 'VIEW_VULNERABILITY'],
            $team['permissions']
        );
        self::assertSame([], Parser::writePermissions($team['permissions']));
        self::assertSame(['BOM_UPLOAD'], Parser::writePermissions(['VIEW_PORTFOLIO', 'BOM_UPLOAD']));
        self::assertSame('4.14.8', Parser::version(MockDependencyTrack::fixture('version.json')));
    }

    public function testInvalidInputIsRejected(): void
    {
        self::assertNull(Parser::list('{"a":1}'));
        self::assertNull(Parser::list('pas du json'));
        self::assertNull(Parser::project(['uuid' => 'x']));
        self::assertNull(Parser::finding(['component' => ['uuid' => 'x'], 'vulnerability' => []]));
        self::assertNull(Parser::violation([]));
        self::assertNull(Parser::date('1796864030162'));
        self::assertSame('', Parser::cveOf('GHSA-xxxx', [['cveId' => 'pas une CVE']]));
    }
}
