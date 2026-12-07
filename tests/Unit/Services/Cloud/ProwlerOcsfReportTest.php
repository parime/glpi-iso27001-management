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
use GlpiPlugin\Grcmanager\Services\Cloud\ProwlerOcsfReport;
use PHPUnit\Framework\TestCase;

/**
 * Issue #857 : lecture des rapports JSON-OCSF de Prowler.
 *
 * Jeux de test (tests/fixtures/cloud/prowler-*.ocsf.json) : exemples officiels de Prowler
 * (examples/output/example_output_{aws,azure,gcp}.ocsf.json, et l'exemple JSON-OCSF de
 * docs/user-guide/cli/tutorials/reporting.mdx, commit a38d6d6) dont les valeurs « <account_uid> »,
 * « <region> »... sont remplacées par des données fictives (compte 123456789012). Les exemples ne
 * portent pas encore la clé « ISO27001-2022 » : elle est ajoutée avec les exigences que les fichiers
 * officiels prowler/compliance/<fournisseur>/iso27001_2022_<fournisseur>.json donnent à ces contrôles.
 */
final class ProwlerOcsfReportTest extends TestCase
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

    private static function fixture(string $name): string
    {
        return dirname(__DIR__, 3) . '/fixtures/cloud/' . $name;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(string $name): array
    {
        return json_decode((string) file_get_contents(self::fixture($name)), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $account
     * @return array<string, array<string, mixed>>
     */
    private static function byCheck(array $account): array
    {
        $found = [];
        foreach ($account['findings'] as $finding) {
            $found[$finding['check_id']] = $finding;
        }

        return $found;
    }

    public function testAwsExampleIsReadByAccountWithFailedChecksOnly(): void
    {
        $parsed = R::parseFile(self::fixture('prowler-aws.ocsf.json'));

        $this->assertSame('', $parsed['error']);
        $this->assertSame(R::TOOL_PROWLER, $parsed['tool']);
        $this->assertFalse($parsed['truncated']);
        $this->assertCount(1, $parsed['accounts']);
        $account = $parsed['accounts'][0];
        $this->assertSame('aws', $account['provider']);
        $this->assertSame('123456789012', $account['uid']);
        $this->assertSame('production-example', $account['name']);
        // Trois contrôles en échec gardés, trois MANUAL comptés à part.
        $this->assertSame(3, $account['fail']);
        $this->assertSame(3, $account['manual']);
        $this->assertSame(0, $account['pass']);
        $this->assertCount(3, $account['findings']);
        // Date de l'analyse : le plus récent des horodatages « time » (secondes Unix).
        $this->assertSame('2025-02-14 13:27:03', $account['scan_date']);
        $this->assertEqualsCanonicalizing(['accessanalyzer', 'account', 'ecs'], $account['services']);

        $findings = self::byCheck($account);
        $ecs = $findings['ecs_task_definitions_no_environment_secrets'];
        $this->assertSame(R::SEVERITY_CRITICAL, $ecs['severity']);
        $this->assertSame('ecs', $ecs['service']);
        $this->assertSame('eu-central-1', $ecs['region']);
        $this->assertSame('manufacturer-api:7', $ecs['resource_name']);
        $this->assertSame(
            'arn:aws:ecs:eu-central-1:123456789012:task-definition/manufacturer-api:7',
            $ecs['resource_uid']
        );
        $this->assertStringContainsString('DB_PASSWORD', $ecs['detail']);
        $this->assertStringContainsString('Secrets Manager', $ecs['remediation']);
        $this->assertStringContainsString('https://docs.aws.amazon.com/', $ecs['remediation']);
        // Référentiels autres que CIS et ISO/IEC 27001 écartés.
        $this->assertSame([], $ecs['frameworks']);

        $analyzer = $findings['accessanalyzer_enabled'];
        $this->assertSame(R::SEVERITY_LOW, $analyzer['severity']);
        $this->assertSame(['1.20'], $analyzer['frameworks']['CIS-3.0']);
        $this->assertSame(['A.8.3'], $analyzer['frameworks']['ISO27001-2022']);
        $this->assertArrayNotHasKey('KISA-ISMS-P-2023', $analyzer['frameworks']);
        $this->assertSame(['A.8.3'], R::isoControls($analyzer['frameworks']));
    }

    public function testAzureAndGcpExamples(): void
    {
        $azure = R::parseFile(self::fixture('prowler-azure.ocsf.json'));
        $this->assertSame('', $azure['error']);
        $account = $azure['accounts'][0];
        $this->assertSame('azure', $account['provider']);
        $this->assertSame('00000000-0000-0000-0000-000000000001', $account['uid']);
        $this->assertSame('subscription-example', $account['name']);
        $this->assertSame(5, $account['fail']);
        $defender = self::byCheck($account)['defender_ensure_defender_for_app_services_is_on'];
        $this->assertSame(R::SEVERITY_HIGH, $defender['severity']);
        $this->assertSame(
            ['A.5.19', 'A.5.21', 'A.5.25', 'A.5.28', 'A.5.29', 'A.8.7', 'A.8.9'],
            R::isoControls($defender['frameworks'])
        );

        $gcp = R::parseFile(self::fixture('prowler-gcp.ocsf.json'));
        $account = $gcp['accounts'][0];
        $this->assertSame('gcp', $account['provider']);
        $this->assertSame(3, $account['pass']);
        $this->assertSame(2, $account['fail']);
        $this->assertSame(['A.8.20'], R::isoControls(
            self::byCheck($account)['compute_firewall_rdp_access_from_the_internet_allowed']['frameworks']
        ));
    }

    public function testMutedFindingIsCountedButNotKept(): void
    {
        $items = self::items('prowler-aws.ocsf.json');
        $items[0]['status_id'] = 3;
        $items[0]['status'] = 'Suppressed';

        $account = ProwlerOcsfReport::parse($items)['accounts'][0];

        $this->assertSame(1, $account['muted']);
        $this->assertSame(2, $account['fail']);
        $this->assertArrayNotHasKey('accessanalyzer_enabled', self::byCheck($account));
    }

    public function testFindingWithoutCloudObjectUsesProviderUid(): void
    {
        $item = self::items('prowler-aws.ocsf.json')[0];
        unset($item['cloud']);
        $item['unmapped']['provider'] = 'kubernetes';
        $item['unmapped']['provider_uid'] = 'cluster-example';

        $parsed = ProwlerOcsfReport::parse([$item]);

        $this->assertSame('kubernetes', $parsed['accounts'][0]['provider']);
        $this->assertSame('cluster-example', $parsed['accounts'][0]['uid']);
    }

    public function testFindingWithoutAccountIsSkipped(): void
    {
        $item = self::items('prowler-aws.ocsf.json')[0];
        unset($item['cloud']);

        $parsed = ProwlerOcsfReport::parse([$item]);

        $this->assertSame([], $parsed['accounts']);
        $this->assertSame(1, $parsed['skipped']);
    }

    public function testSeverityAndTimeInMilliseconds(): void
    {
        $this->assertSame(R::SEVERITY_CRITICAL, ProwlerOcsfReport::severity(['severity_id' => 6]));
        $this->assertSame(R::SEVERITY_INFO, ProwlerOcsfReport::severity(['severity_id' => 99]));
        $this->assertSame(R::SEVERITY_HIGH, ProwlerOcsfReport::severity(['severity' => 'High']));
        $this->assertSame('2025-02-14 13:27:03', R::date(1739539623000));
        $this->assertSame('2025-02-14 13:27:03', R::date(1739539623));
        $this->assertSame('', R::date(12));
    }

    public function testOtherProductsAndInvalidJsonAreRefused(): void
    {
        $item = self::items('prowler-aws.ocsf.json')[0];
        $item['metadata']['product'] = ['name' => 'Other tool', 'uid' => 'other'];
        $this->assertSame(R::ERROR_UNKNOWN_FORMAT, R::parse((string) json_encode([$item]))['error']);
        // JSON strict : virgule finale et commentaire refusés.
        $this->assertSame(R::ERROR_INVALID, R::parse('[{"a": 1},]')['error']);
        $this->assertSame(R::ERROR_INVALID, R::parse("[/* x */ {\"a\": 1}]")['error']);
        $this->assertSame(R::ERROR_EMPTY, R::parse("  \n")['error']);
        $this->assertSame(R::ERROR_TOO_LARGE, R::parse(str_repeat(' ', R::MAX_BYTES + 1))['error']);
        // Liste vide : rapport reconnu, sans compte.
        $this->assertSame([], R::parse('[]')['accounts']);
    }
}
