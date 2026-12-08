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

namespace GlpiPlugin\Grcmanager\Tests\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneParser;
use GlpiPlugin\Grcmanager\Tests\Mock\MockSentinelOne;
use PHPUnit\Framework\TestCase;

/**
 * Issue #707 : lecture des réponses de SentinelOne (données fictives de la fausse console).
 */
final class SentinelOneParserTest extends TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function items(string $path, string $token = MockSentinelOne::VIEWER_TOKEN): array
    {
        $response = (new MockSentinelOne())->handle('GET', '/web/api/v2.1/' . $path, ['limit' => '100'], [
            'Authorization' => 'ApiToken ' . $token,
        ]);
        $page = SentinelOneParser::page($response['body']);
        self::assertNotNull($page);

        return $page['items'];
    }

    public function testConsoleUrlRequiresHttpsAndKeepsOnlyTheOrigin(): void
    {
        self::assertSame(
            'https://euce1-100.sentinelone.net',
            SentinelOneParser::normalizeConsoleUrl(' https://EUCE1-100.sentinelone.net/web/api/v2.1/?x=1 ')
        );
        self::assertSame(
            'https://console.example.test:8443',
            SentinelOneParser::normalizeConsoleUrl('https://console.example.test:8443/')
        );
        self::assertNull(SentinelOneParser::normalizeConsoleUrl('http://console.example.test'));
        self::assertSame('http://mock:8099', SentinelOneParser::normalizeConsoleUrl('http://mock:8099', true));
        self::assertNull(SentinelOneParser::normalizeConsoleUrl('https://user:secret@console.example.test'));
        self::assertNull(SentinelOneParser::normalizeConsoleUrl('ftp://console.example.test'));
        self::assertNull(SentinelOneParser::normalizeConsoleUrl('javascript:alert(1)'));
        self::assertNull(SentinelOneParser::normalizeConsoleUrl(''));
    }

    public function testThreatIsMappedToTheEdrImportFields(): void
    {
        $threat = SentinelOneParser::threat($this->items('threats')[0], 'https://console.example.test');

        self::assertNotNull($threat);
        self::assertSame('threat', $threat['kind']);
        self::assertSame('1950000000000000101', $threat['alert_id']);
        self::assertSame('PC-COMPTA-01', $threat['hostname']);
        self::assertSame('1900000000000000001', $threat['agent_id']);
        self::assertSame(str_repeat('a1', 32), $threat['sha256']);
        self::assertSame('T1204.002, T1547.001', $threat['technique']);
        self::assertSame('critical', EdrCsvImport::severity($threat['severity']));
        // #1084 : aucune adresse de page de la console n'est documentée : lien vers la console.
        self::assertSame('https://console.example.test', $threat['console_url']);
        self::assertNotNull(EdrCsvImport::parseDate($threat['detected_at']));
    }

    public function testAlertIsMappedToTheEdrImportFields(): void
    {
        $alert = SentinelOneParser::alert($this->items('cloud-detection/alerts')[0]);

        self::assertNotNull($alert);
        self::assertSame('alert', $alert['kind']);
        self::assertSame('1960000000000000201', $alert['alert_id']);
        self::assertSame('critical', EdrCsvImport::severity($alert['severity']));
        self::assertStringContainsString('lsass', $alert['command_line']);
        self::assertSame('', $alert['console_url']);
        // #1084 : pas d'identifiant d'agent dans une alerte, seulement son UUID.
        self::assertSame('', $alert['agent_id']);
        self::assertSame(md5('agent-1900000000000000001'), $alert['agent_uuid']);
        // Fichier du processus visé : targetProcessInfo.tgtFilePath.
        self::assertSame('C:\\Windows\\Temp\\lsass.dmp', $alert['file_name']);
        // Aucun champ MITRE ATT&CK dans le schéma des alertes.
        self::assertSame('', $alert['tactic']);
        self::assertSame('', $alert['technique']);
        self::assertNotNull(EdrCsvImport::parseDate($alert['detected_at']));
    }

    /**
     * Issue #1084 : seuls les champs du schéma des alertes (AlertInformationSchema) sont lus ; les
     * anciens noms supposés (mitreTechniques, alertInfo.severity, alertInfo.eventTime,
     * agentDetectionInfo.id, targetProcessInfo.filePath, id à la racine) sont ignorés.
     */
    public function testAlertIgnoresFieldsAbsentFromTheSchema(): void
    {
        $alert = SentinelOneParser::alert([
            'id'                 => 'racine',
            'alertInfo'          => [
                'alertId' => '42', 'severity' => 'Critical', 'eventTime' => '2026-01-01T00:00:00Z',
            ],
            'ruleInfo'           => ['name' => 'Règle fictive'],
            'agentDetectionInfo' => ['id' => '7', 'name' => 'PC-01'],
            'targetProcessInfo'  => ['filePath' => 'C:\\x.exe'],
            'mitreTechniques'    => [['name' => 'T1003']],
            'mitreTactics'       => [['name' => 'Credential Access']],
        ], 'https://console.example.test');

        self::assertNotNull($alert);
        self::assertSame('42', $alert['alert_id']);
        self::assertSame('', $alert['severity']);
        self::assertSame('', $alert['detected_at']);
        self::assertSame('', $alert['agent_id']);
        self::assertSame('', $alert['file_name']);
        self::assertSame('', $alert['technique']);
        self::assertSame('', $alert['tactic']);
        self::assertSame('https://console.example.test', $alert['console_url']);
        // Sans alertInfo.alertId, l'alerte est ignorée même avec un « id » à la racine.
        self::assertNull(SentinelOneParser::alert(['id' => '1', 'ruleInfo' => ['name' => 'x']]));
        // Date de création dans STAR quand l'envoi pour détection manque.
        $reported = SentinelOneParser::alert([
            'alertInfo' => ['alertId' => '1', 'reportedAt' => '2026-02-01T10:00:00.000000Z'],
        ]);
        self::assertSame('2026-02-01T10:00:00.000000Z', $reported['detected_at'] ?? null);
    }

    public function testObjectsWithoutIdentifierOrWithInvalidValuesAreDropped(): void
    {
        self::assertNull(SentinelOneParser::threat(['threatInfo' => ['threatName' => 'x']]));
        self::assertNull(SentinelOneParser::alert(['ruleInfo' => ['name' => 'x']]));
        self::assertNull(SentinelOneParser::agent(['computerName' => 'x']));
        self::assertNull(SentinelOneParser::vulnerability(['cveId' => 'not-a-cve']));

        // Valeurs non scalaires ou empreintes mal formées : ignorées, sans erreur.
        $threat = SentinelOneParser::threat(['id' => '1', 'threatInfo' => ['sha256' => 'zz', 'threatName' => ['x']]]);
        self::assertNotNull($threat);
        self::assertSame('', $threat['sha256']);
        self::assertSame('', $threat['title']);
    }

    public function testAgentsAndVulnerabilities(): void
    {
        $agents = array_map([SentinelOneParser::class, 'agent'], $this->items('agents'));
        self::assertCount(4, array_filter($agents));
        self::assertSame('SN-FICTIF-RH-01', $agents[1]['serial'] ?? null);
        self::assertFalse($agents[3]['is_active'] ?? true);

        $vulnerabilities = array_values(array_filter(array_map(
            [SentinelOneParser::class, 'vulnerability'],
            $this->items('application-management/risks')
        )));
        // 9 lignes : une CVE mal formée et une vulnérabilité « Removed » écartées.
        self::assertCount(7, $vulnerabilities);
        self::assertSame('CVE-2025-29927', $vulnerabilities[0]['cve']);
        self::assertSame(9.1, $vulnerabilities[0]['score']);
        self::assertSame('Next.js', $vulnerabilities[0]['application']);
        self::assertNotContains('CVE-2000-90003', array_column($vulnerabilities, 'cve'));
    }

    /**
     * Issue #1084 : score en chaîne, baseScore sinon nvdBaseScore (offre Singularity Vulnerability
     * Management) ; anciens noms hors du schéma ignorés.
     */
    public function testVulnerabilityReadsOnlyTheDocumentedFields(): void
    {
        $nvd = SentinelOneParser::vulnerability([
            'cveId' => 'cve-2024-0001', 'nvdBaseScore' => '8.1', 'severity' => 'HIGH', 'status' => 'Detected',
            'endpointId' => '9', 'endpointName' => 'PC-09', 'application' => 'Outil 1.0',
        ]);
        self::assertNotNull($nvd);
        self::assertSame('CVE-2024-0001', $nvd['cve']);
        self::assertSame(8.1, $nvd['score']);
        self::assertSame('Outil 1.0', $nvd['application']);

        $legacy = SentinelOneParser::vulnerability([
            'cveId' => 'CVE-2024-0002', 'cvssScore' => 9.0, 'agentId' => '1', 'computerName' => 'PC', 'version' => '2',
        ]);
        self::assertNotNull($legacy);
        self::assertNull($legacy['score']);
        self::assertSame('', $legacy['endpoint_id']);
        self::assertSame('', $legacy['endpoint_name']);
        self::assertSame('', $legacy['version']);
        self::assertNull(SentinelOneParser::vulnerability(['cve' => 'CVE-2024-0003']));
        self::assertNull(SentinelOneParser::vulnerability(['cveId' => 'CVE-2024-0004', 'status' => 'Removed']));
    }

    public function testImportRowFollowsTheCsvImportFields(): void
    {
        $threat = SentinelOneParser::threat($this->items('threats')[0]);
        self::assertNotNull($threat);
        $import = SentinelOneParser::toImportRow($threat);

        self::assertSame(array_keys(EdrCsvImport::FIELDS), $import['headers']);
        $groups = EdrCsvImport::group([$import['row']], $import['mapping'], 'detection');
        self::assertCount(1, $groups);
        self::assertSame(['1950000000000000101'], $groups[0]['external_ids']);
        self::assertSame(['PC-COMPTA-01'], $groups[0]['hosts']);
        self::assertContains('T1547.001', $groups[0]['techniques']);
        self::assertContains(str_repeat('a1', 32), $groups[0]['iocs']);
    }

    public function testPageReadsCursorAndTotal(): void
    {
        self::assertNull(SentinelOneParser::page('not json'));
        self::assertNull(SentinelOneParser::page('{"errors": []}'));
        $page = SentinelOneParser::page(
            '{"data": [{"id": "1"}, "x"], "pagination": {"nextCursor": "abc", "totalItems": 7}}'
        );
        self::assertNotNull($page);
        self::assertCount(1, $page['items']);
        self::assertSame('abc', $page['next_cursor']);
        self::assertSame(7, $page['total']);
    }

    /** Issue #1160 : seuil de criticité minimale des vulnérabilités importées. */
    public function testMinimumSeverityUsesTheSeverityThenTheCvssScore(): void
    {
        $finding = static fn (string $severity, ?float $score): array => ['severity' => $severity, 'score' => $score];

        // Criticité de SentinelOne (insensible à la casse).
        self::assertSame(3, SentinelOneParser::severityRank($finding('CRITICAL', 1.0)));
        self::assertSame(0, SentinelOneParser::severityRank($finding('low', 9.8)));
        self::assertSame(-1, SentinelOneParser::severityRank($finding('NONE', null)));
        // Sans criticité reconnue : échelle qualitative CVSS.
        self::assertSame(2, SentinelOneParser::severityRank($finding('', 7.0)));
        self::assertSame(1, SentinelOneParser::severityRank($finding('unknown', 6.9)));
        self::assertSame(0, SentinelOneParser::severityRank($finding('', 0.1)));
        self::assertSame(-1, SentinelOneParser::severityRank($finding('', 0.0)));
        self::assertNull(SentinelOneParser::severityRank($finding('', null)));

        // Sans seuil (ou seuil inconnu), tout passe.
        self::assertTrue(SentinelOneParser::meetsMinSeverity($finding('LOW', 2.0), ''));
        self::assertTrue(SentinelOneParser::meetsMinSeverity($finding('NONE', 0.0), 'bogus'));
        // Avec un seuil « élevée » : élevée et critique seulement.
        self::assertTrue(SentinelOneParser::meetsMinSeverity($finding('HIGH', 7.5), 'high'));
        self::assertTrue(SentinelOneParser::meetsMinSeverity($finding('CRITICAL', 9.8), 'high'));
        self::assertFalse(SentinelOneParser::meetsMinSeverity($finding('MEDIUM', 5.3), 'high'));
        self::assertFalse(SentinelOneParser::meetsMinSeverity($finding('', 6.5), 'high'));
        // Criticité inconnue : gardée.
        self::assertTrue(SentinelOneParser::meetsMinSeverity($finding('', null), 'critical'));
    }
}
