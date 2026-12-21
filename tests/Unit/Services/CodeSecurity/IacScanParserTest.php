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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\CodeSecurity;

use GlpiPlugin\Grcmanager\Services\CodeSecurity\IacScanParser as Parser;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\IacScanRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1447 : lecture des rapports d'analyse d'infrastructure as code. Les fichiers de
 * tests/fixtures/iac/ reprennent les exemples de la documentation officielle :
 * - checkov.sarif : https://www.checkov.io/8.Outputs/SARIF.html (sans la virgule finale de l'exemple) ;
 * - kics.json et kics.sarif : https://docs.kics.io/latest/results/ (commentaires « // » et virgules
 *   finales de l'exemple SARIF retirés, sinon ce n'est pas du JSON) ;
 * - trivy-config.json : sortie de référence du dépôt de Trivy
 *   (integration/testdata/terraform-remote-module.json.golden, extraits de code raccourcis) et exemple
 *   « IacMetadata » de docs/guide/target/kubernetes.md, avec un contrôle réussi (Status PASS) ajouté.
 */
final class IacScanParserTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../../fixtures/iac/';

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function byRule(array $parsed): array
    {
        $out = [];
        foreach ($parsed['findings'] as $finding) {
            $out[$finding['rule_id']] = $finding;
        }

        return $out;
    }

    public function testCheckovSarif(): void
    {
        $parsed = Parser::parseFile(self::FIXTURES . 'checkov.sarif');
        $this->assertSame('', $parsed['error']);
        $this->assertSame(Parser::FORMAT_SARIF, $parsed['format']);
        $this->assertSame(Parser::TOOL_CHECKOV, $parsed['tool']);
        $this->assertSame('Checkov 2.3.55', $parsed['tool_label']);
        $this->assertCount(2, $parsed['findings']);
        $rules = self::byRule($parsed);
        // security-severity 8.9 : haute ; 6.9 : moyenne (échelle de GitHub), avant le niveau « error ».
        $this->assertSame('high', $rules['CKV_AWS_21']['severity']);
        $this->assertSame('medium', $rules['CKV_AWS_3']['severity']);
        $this->assertSame('s3.tf', $rules['CKV_AWS_21']['file']);
        $this->assertSame(1, $rules['CKV_AWS_21']['line']);
        $this->assertSame('Ensure the S3 bucket has versioning enabled', $rules['CKV_AWS_21']['title']);
        $this->assertStringStartsWith('https://docs.prismacloud.io/', $rules['CKV_AWS_21']['url']);
        // Le message répète le titre : il n'est pas gardé deux fois ; l'extrait de code n'est jamais lu.
        $this->assertSame('', $rules['CKV_AWS_21']['message']);
        $this->assertStringNotContainsString('resource aws_s3_bucket', serialize($parsed));
    }

    public function testKicsJson(): void
    {
        $parsed = Parser::parseFile(self::FIXTURES . 'kics.json');
        $this->assertSame('', $parsed['error']);
        $this->assertSame(Parser::FORMAT_KICS, $parsed['format']);
        $this->assertSame(Parser::TOOL_KICS, $parsed['tool']);
        $this->assertSame('KICS development', $parsed['tool_label']);
        $this->assertSame('2024-02-14 10:28:03', $parsed['scan_date']);
        $this->assertCount(2, $parsed['findings']);
        $first = $parsed['findings'][0];
        $this->assertSame('f81d63d2-c5d7-43a4-a5b5-66717a41c895', $first['rule_id']);
        $this->assertSame('ALB Listening on HTTP', $first['title']);
        $this->assertSame('high', $first['severity']);
        $this->assertSame(29, $first['line']);
        $this->assertSame('my_elb_application2', $first['resource']);
        // Valeur relue dans le rapport lui-même (« actual_value » du premier constat).
        $raw = json_decode((string) file_get_contents(self::FIXTURES . 'kics.json'), true);
        $this->assertSame($raw['queries'][0]['files'][0]['actual_value'], $first['message']);
        // similarity_id donne l'identité : deux constats distincts de la même règle.
        $this->assertNotSame($first['key'], $parsed['findings'][1]['key']);
    }

    public function testKicsSarifUsesTheDefaultLevelOfTheRule(): void
    {
        $parsed = Parser::parseFile(self::FIXTURES . 'kics.sarif');
        $this->assertSame('', $parsed['error']);
        $this->assertSame(Parser::TOOL_KICS, $parsed['tool']);
        $this->assertNotEmpty($parsed['findings']);
        // Pas de « level » dans le résultat : defaultConfiguration.level de la règle (« error »).
        $this->assertSame('high', $parsed['findings'][0]['severity']);
        $this->assertSame('ALB Listening on HTTP', $parsed['findings'][0]['title']);
    }

    public function testTrivyJson(): void
    {
        $parsed = Parser::parseFile(self::FIXTURES . 'trivy-config.json');
        $this->assertSame('', $parsed['error']);
        $this->assertSame(Parser::FORMAT_TRIVY, $parsed['format']);
        $this->assertSame(Parser::TOOL_TRIVY, $parsed['tool']);
        $this->assertSame('Trivy dev', $parsed['tool_label']);
        $this->assertSame('2021-08-25 12:20:30', $parsed['scan_date']);
        $rules = self::byRule($parsed);
        // Trois constats Terraform, un Kubernetes ; le contrôle réussi (PASS) est ignoré.
        $this->assertSame(['AWS-0089', 'AWS-0090', 'AWS-0132', 'KSV001'], array_keys($rules));
        $this->assertSame('low', $rules['AWS-0089']['severity']);
        $this->assertSame('high', $rules['AWS-0132']['severity']);
        $this->assertSame('module.bucket', $rules['AWS-0089']['resource']);
        $this->assertSame(25, $rules['AWS-0089']['line']);
        $this->assertSame('terraform-aws-modules/s3-bucket/aws/main.tf', $rules['AWS-0089']['file']);
        $this->assertSame('https://avd.aquasec.com/misconfig/aws-0089', $rules['AWS-0089']['url']);
        // Ancien bloc IacMetadata : ligne lue, pas de ressource.
        $this->assertSame(121, $rules['KSV001']['line']);
        $this->assertSame('', $rules['KSV001']['resource']);
        // Aucun extrait de code conservé.
        $this->assertStringNotContainsString('aws_s3_bucket', serialize($parsed['findings']));
    }

    public function testKeysAreStableFromOneReadToTheNext(): void
    {
        foreach (['checkov.sarif', 'kics.json', 'kics.sarif', 'trivy-config.json'] as $file) {
            $a = array_column(Parser::parseFile(self::FIXTURES . $file)['findings'], 'key');
            $b = array_column(Parser::parseFile(self::FIXTURES . $file)['findings'], 'key');
            $this->assertSame($a, $b, $file);
            $this->assertSame(count($a), count(array_unique($a)), $file);
        }
    }

    public function testTrivyKeyIgnoresTheLineWhenTheResourceIsKnown(): void
    {
        $report = static fn (int $line): string => (string) json_encode([
            'SchemaVersion' => 2, 'ArtifactName' => '.', 'Results' => [[
                'Target' => 'main.tf', 'Class' => 'config', 'Type' => 'terraform', 'Misconfigurations' => [[
                    'ID' => 'AWS-0089', 'Title' => 'S3 Bucket Logging', 'Severity' => 'LOW', 'Status' => 'FAIL',
                    'CauseMetadata' => ['Resource' => 'aws_s3_bucket.logs', 'StartLine' => $line],
                ]],
            ]],
        ]);
        $this->assertSame(
            Parser::parse($report(10))['findings'][0]['key'],
            Parser::parse($report(42))['findings'][0]['key']
        );
    }

    public function testSarifKindAndLevel(): void
    {
        $sarif = static fn (array $results, array $rules = []): string => (string) json_encode([
            'version' => '2.1.0',
            'runs'    => [[
                'tool'    => ['driver' => ['name' => 'Example scanner', 'rules' => $rules]],
                'results' => $results,
            ]],
        ]);
        $parsed = Parser::parse($sarif([
            ['ruleId' => 'R1', 'kind' => 'pass', 'message' => ['text' => 'ok']],
            ['ruleId' => 'R2', 'kind' => 'informational', 'message' => ['text' => 'info']],
            ['ruleId' => 'R3', 'level' => 'note', 'message' => ['text' => 'minor']],
            ['ruleId' => 'R4', 'message' => ['text' => 'no level, no rule']],
            ['ruleId' => 'R5', 'level' => 'none', 'message' => ['text' => 'none']],
        ]));
        $this->assertSame('', $parsed['error']);
        $this->assertSame('sarif-example-scanner', $parsed['tool']);
        $rules = self::byRule($parsed);
        $this->assertSame(['R3', 'R4'], array_keys($rules));
        $this->assertSame('low', $rules['R3']['severity']);
        // §3.27.10 : ni level ni règle, « warning ».
        $this->assertSame('medium', $rules['R4']['severity']);

        // partialFingerprints : même constat même si la ligne change.
        $at = static fn (int $line): string => $sarif([[
            'ruleId' => 'R6', 'level' => 'error', 'message' => ['text' => 'x'],
            'partialFingerprints' => ['primaryLocationLineHash/v1' => 'abc123'],
            'locations' => [['physicalLocation' => [
                'artifactLocation' => ['uri' => 'a.tf'], 'region' => ['startLine' => $line],
            ]]],
        ]]);
        $this->assertSame(Parser::parse($at(1))['findings'][0]['key'], Parser::parse($at(9))['findings'][0]['key']);
    }

    public function testRefusedFiles(): void
    {
        $this->assertSame(Parser::ERROR_JSON, Parser::parse('{not json')['error']);
        $this->assertSame(Parser::ERROR_FORMAT, Parser::parse('[1, 2]')['error']);
        $this->assertSame(Parser::ERROR_FORMAT, Parser::parse('{"version": "2.0.0", "runs": []}')['error']);
        $this->assertSame(Parser::ERROR_FORMAT, Parser::parse('{"check_type": "terraform", "results": {}}')['error']);
        $this->assertSame(Parser::ERROR_TOO_LARGE, Parser::parse(str_repeat(' ', Parser::MAX_BYTES + 1))['error']);
        // Profondeur bornée.
        $this->assertSame(Parser::ERROR_JSON, Parser::parse(str_repeat('[', 200) . str_repeat(']', 200))['error']);
        $this->assertSame(Parser::ERROR_UNREADABLE, Parser::parseFile(self::FIXTURES . 'absent.json')['error']);
        $this->assertTrue(Parser::acceptedName('results.sarif'));
        $this->assertTrue(Parser::acceptedName('KICS.JSON'));
        $this->assertFalse(Parser::acceptedName('report.xml'));
    }

    public function testFindingsAreBounded(): void
    {
        $results = [];
        for ($i = 0; $i <= Parser::MAX_FINDINGS; $i++) {
            $results[] = ['ruleId' => 'R' . $i, 'level' => 'warning', 'message' => ['text' => 'm']];
        }
        $parsed = Parser::parse((string) json_encode([
            'version' => '2.1.0', 'runs' => [['tool' => ['driver' => ['name' => 'Trivy']], 'results' => $results]],
        ]));
        $this->assertSame(Parser::TOOL_TRIVY, $parsed['tool']);
        $this->assertTrue($parsed['truncated']);
        $this->assertCount(Parser::MAX_FINDINGS, $parsed['findings']);
        $this->assertArrayNotHasKey('seen', $parsed);
    }

    public function testRules(): void
    {
        $this->assertSame('critical', Rules::fromSecuritySeverity(9.5));
        $this->assertSame('critical', Rules::fromSecuritySeverity('9.0'));
        $this->assertSame('high', Rules::fromSecuritySeverity(7.0));
        $this->assertSame('medium', Rules::fromSecuritySeverity(4));
        $this->assertSame('low', Rules::fromSecuritySeverity(0.1));
        $this->assertNull(Rules::fromSecuritySeverity(0));
        $this->assertNull(Rules::fromSecuritySeverity('n/a'));
        $this->assertSame('low', Rules::fromName('INFO'));
        $this->assertSame('low', Rules::fromName('TRACE'));
        $this->assertSame('medium', Rules::fromName('UNKNOWN'));
        $this->assertSame('critical', Rules::fromName('CRITICAL'));

        $changes = Rules::reconcile(
            [
                'a' => Rules::STATUS_OPEN, 'b' => Rules::STATUS_OPEN,
                'c' => Rules::STATUS_FIXED, 'd' => Rules::STATUS_FIXED,
            ],
            ['a', 'c', 'e', 'e']
        );
        $this->assertSame(['e'], $changes['new']);
        $this->assertSame(['a'], $changes['still']);
        $this->assertSame(['c'], $changes['reopened']);
        $this->assertSame(['b'], $changes['fixed']);
    }
}
