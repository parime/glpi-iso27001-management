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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cloud;

use GlpiPlugin\Grcmanager\Services\Cloud\CloudReports as R;
use GlpiPlugin\Grcmanager\Services\Cloud\ScoutSuiteReport;
use PHPUnit\Framework\TestCase;

/**
 * Issue #857 : lecture des résultats de ScoutSuite, sans exécuter de JavaScript.
 *
 * Jeu de test (tests/fixtures/cloud/scoutsuite_results_aws-123456789012.txt, rangé en .txt car ce sont des
 * données et non du code du plugin) : fichier écrit comme
 * JavaScriptEncoder.save_to_file() (ScoutSuite/output/result_encoder.py, commit 7909f2f) : ligne
 * « scoutsuite_results = » puis le JSON de l'objet du fournisseur (ScoutSuite/providers/base/
 * provider.py) ; règles officielles iam-root-account-no-mfa, iam-password-policy-minimum-length,
 * ec2-security-group-opens-all-ports-to-all et s3-bucket-no-default-encryption, avec les champs
 * ajoutés par ScoutSuite/core/processingengine.py ; chemin signalé repris de
 * tests/data/rule-results/ec2-security-group-opens-all-ports-to-all.json. Compte fictif.
 */
final class ScoutSuiteReportTest extends TestCase
{
    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    private static function fixture(): string
    {
        return dirname(__DIR__, 3) . '/fixtures/cloud/scoutsuite_results_aws-123456789012.txt';
    }

    public function testResultsFileIsReadAsData(): void
    {
        $parsed = R::parseFile(self::fixture());

        $this->assertSame('', $parsed['error']);
        $this->assertSame(R::TOOL_SCOUTSUITE, $parsed['tool']);
        $account = $parsed['accounts'][0];
        $this->assertSame('aws', $account['provider']);
        $this->assertSame('123456789012', $account['uid']);
        // « 2026-11-30 10:00:00+0100 » (format %Y-%m-%d %H:%M:%S%z de last_run.time).
        $this->assertSame('2026-11-30 09:00:00', $account['scan_date']);
        // Deux règles avec des ressources signalées, deux sans.
        $this->assertSame(2, $account['fail']);
        $this->assertSame(2, $account['pass']);
        $this->assertSame(['ec2', 'iam', 's3'], $account['services']);

        $findings = [];
        foreach ($account['findings'] as $finding) {
            $findings[$finding['check_id']] = $finding;
        }
        $mfa = $findings['iam-root-account-no-mfa'];
        $this->assertSame('Root Account without MFA', $mfa['title']);
        $this->assertSame('iam', $mfa['service']);
        $this->assertSame(R::SEVERITY_HIGH, $mfa['severity']);
        $this->assertSame(
            [
                'CIS Amazon Web Services Foundations 1.1.0' => ['1.13'],
                'CIS Amazon Web Services Foundations 1.2.0' => ['1.13'],
            ],
            $mfa['frameworks']
        );
        $this->assertSame(1, preg_match('/^Enable MFA for the root/', $mfa['remediation']));
        $this->assertStringContainsString('securityhub-cis-controls-1.13', $mfa['remediation']);

        $sg = $findings['ec2-security-group-opens-all-ports-to-all'];
        $this->assertSame(1, $sg['resource_count']);
        $this->assertStringContainsString('sg-sa33333333', $sg['resource_sample']);
        $this->assertSame('', $sg['region'], 'No region is guessed from the resource path.');
        $this->assertSame([], $sg['frameworks']);
    }

    public function testJsonIsExtractedWithoutRunningAnything(): void
    {
        $this->assertSame('{"a": 1}', ScoutSuiteReport::extractJson("scoutsuite_results =\n{\"a\": 1}\n"));
        $this->assertSame('{"a": 1}', ScoutSuiteReport::extractJson('scoutsuite_results={"a": 1};'));
        $this->assertNull(ScoutSuiteReport::extractJson('var x = {"a": 1}'));
        $this->assertNull(ScoutSuiteReport::extractJson('scoutsuite_results ({"a": 1})'));

        // Code ajouté après l'objet : ce n'est plus du JSON, le fichier est refusé.
        $content = (string) file_get_contents(self::fixture());
        $this->assertSame(R::ERROR_INVALID, R::parse(rtrim($content) . "; alert(document.cookie);\n")['error']);
        $this->assertSame(R::ERROR_INVALID, R::parse("scoutsuite_results = (function () { return {}; })()")['error']);
        // Liste de Prowler déguisée en résultats de ScoutSuite : format non reconnu.
        $prowler = (string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/cloud/prowler-aws.ocsf.json');
        $this->assertSame(R::ERROR_UNKNOWN_FORMAT, R::parse('scoutsuite_results = ' . $prowler)['error']);
        // Objet sans compte : refusé.
        $this->assertSame(
            R::ERROR_UNKNOWN_FORMAT,
            R::parse('scoutsuite_results = {"provider_code": "aws", "services": {}, "last_run": {}}')['error']
        );
    }

    public function testLevels(): void
    {
        $this->assertSame(R::SEVERITY_HIGH, ScoutSuiteReport::severity('danger'));
        $this->assertSame(R::SEVERITY_MEDIUM, ScoutSuiteReport::severity('warning'));
        $this->assertSame(R::SEVERITY_INFO, ScoutSuiteReport::severity('good'));
    }

    public function testCommonRules(): void
    {
        $this->assertSame(
            R::findingKey('prowler', 'aws', '123456789012', 'check', 'eu-west-3', 'arn'),
            R::findingKey('prowler', 'aws', '123456789012', 'check', 'eu-west-3', 'arn')
        );
        $this->assertNotSame(
            R::findingKey('prowler', 'aws', '123456789012', 'check', 'eu-west-3', 'arn'),
            R::findingKey('scoutsuite', 'aws', '123456789012', 'check', 'eu-west-3', 'arn')
        );
        $frameworks = ['ISO27001-2022' => ['A.8.9', 'A.5.23'], 'CIS-3.0' => ['1.20']];
        $text = R::frameworksText($frameworks);
        $this->assertSame(
            'CIS-3.0: 1.20 | ISO27001-2022: A.8.9, A.5.23',
            R::frameworksText(R::keepFrameworks($frameworks))
        );
        $this->assertSame(['A.5.23', 'A.8.9'], R::isoControls($frameworks));
        $this->assertSame('ISO27001-2022', R::parseFrameworksText($text)[0]['name']);
        $this->assertTrue(R::parseFrameworksText($text)[0]['iso']);
        $this->assertSame("ab", R::text("a\x07b"));
        $this->assertSame('aws', R::provider(' AWS '));
        $this->assertSame('ab', R::provider('a<b>'));

        $this->assertSame('new', R::trackingStatus(['is_resolved' => 0, 'opened_at' => 'x', 'last_seen' => 'x']));
        $this->assertSame('still', R::trackingStatus(['is_resolved' => 0, 'opened_at' => 'x', 'last_seen' => 'y']));
        $this->assertSame('fixed', R::trackingStatus(['is_resolved' => 1, 'opened_at' => 'x', 'last_seen' => 'x']));
    }
}
