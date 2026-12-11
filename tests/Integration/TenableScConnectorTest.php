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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Computer;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables;
use GlpiPlugin\Grcmanager\Install\TenableScTables as Tables;
use GlpiPlugin\Grcmanager\ScannerImport;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScClient;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScConfig;
use GlpiPlugin\Grcmanager\TenableSc;
use GlpiPlugin\Grcmanager\Tests\Mock\MockTenableSc;

/**
 * Issue #1480 : connecteur Tenable Security Center contre le faux serveur bâti sur la documentation
 * officielle de l'API. Les vulnérabilités deviennent des constats de la page des rapports de
 * scanners (pas de modèle à part), rattachés aux ordinateurs ; hôtes gardés avec l'ordinateur
 * rapproché ; lecture incomplète ou en échec sans effet sur les constats ; droits. Assertions sur
 * des nombres et des codes, jamais sur des textes traduits.
 */
final class TenableScConnectorTest extends GrcmanagerIntegrationTestCase
{
    private MockTenableSc $mock;

    private int $web = 0;

    private int $compta = 0;

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        $DB->delete(Tables::HOSTS, ['id' => ['>', 0]]);
        $DB->delete(ScannerImportTables::FINDINGS, ['id' => ['>', 0]]);
        $DB->delete(ScannerImportTables::IMPORTS, ['id' => ['>', 0]]);
        \Config::setConfigurationValues(TenableScConfig::CONTEXT, [
            TenableScConfig::ENTITY_KEY       => '0',
            TenableScConfig::REPOSITORIES_KEY => '',
            'park_sla_enabled'                => 0,
        ]);
        $this->web = (int) (new Computer())->add(['name' => 'srv-web-tsc', 'entities_id' => 0]);
        $this->compta = (int) (new Computer())->add(['name' => 'poste-compta-tsc', 'entities_id' => 0]);
        $this->mock = new MockTenableSc();
    }

    private function client(string $access = MockTenableSc::ACCESS): TenableScClient
    {
        return new TenableScClient(
            MockTenableSc::BASE,
            $access,
            MockTenableSc::SECRET,
            fn (string $method, string $url, array $headers, ?string $body): array
                => $this->mock->handle($method, $url, $headers, $body)
        );
    }

    /** @return list<array<string, mixed>> */
    private static function open(): array
    {
        return ScannerImport::findings(['scanner' => TenableSc::SCANNER, 'is_resolved' => 0]);
    }

    public function testVulnerabilitiesBecomeScannerFindingsMatchedToComputers(): void
    {
        $steps = TenableSc::synchronize($this->client());

        $this->assertSame('', $steps['error']);
        $this->assertSame(2, $steps['repositories']);
        $this->assertSame(3, $steps['hosts']);
        $this->assertSame(2, $steps['matched']);
        // 7 résultats : 1 d'information et 1 d'application web écartés, 1 doublon d'un autre dépôt.
        $this->assertSame(4, $steps['findings']);
        $this->assertSame(1, $steps['unmatched']);
        $this->assertFalse($steps['truncated']);

        $open = self::open();
        $this->assertCount(4, $open);
        $byPlugin = array_column($open, null, 'test_id');
        $this->assertSame($this->web, $byPlugin['119500']['computers_id']);
        $this->assertSame('critical', $byPlugin['119500']['level']);
        $this->assertSame(['CVE-2018-1000861'], $byPlugin['119500']['cve_list']);
        $this->assertSame($this->compta, $byPlugin['166555']['computers_id']);
        $this->assertSame(0, $byPlugin['10114']['computers_id']);
        // Première détection donnée par Security Center, et non la date de la lecture.
        $this->assertStringStartsWith('2025-10-09', (string) $byPlugin['119500']['first_seen']);
        $this->assertSame(1, countElementsInTable(ScannerImportTables::IMPORTS, ['scanner' => TenableSc::SCANNER]));

        // Hôtes : deux rapprochés, celui sans ordinateur listé.
        $this->assertSame(1, countElementsInTable(Tables::HOSTS, ['computers_id' => 0, 'ip' => '198.51.100.30']));
        $card = TenableSc::scannerCard();
        $this->assertNotNull($card);
        $this->assertSame(3, $card['hosts']);
        $this->assertSame(1, $card['unmatched_count']);

        // Lecture seule : des GET, et POST seulement sur la requête d'analyse.
        foreach ($this->mock->calls as $call) {
            if ($call['method'] !== 'GET') {
                $this->assertSame('POST', $call['method']);
                $this->assertSame('/rest/analysis', parse_url($call['url'], PHP_URL_PATH));
            }
        }
        $this->assertSame('', TenableScConfig::lastRun()['steps']['error'] ?? 'absent');
    }

    public function testSecondReadUpdatesWithoutDuplicatesKeepsTheTicketAndResolvesTheMissing(): void
    {
        global $DB;

        TenableSc::synchronize($this->client());
        $finding = (int) array_column(self::open(), 'id', 'test_id')['119500'];
        $DB->update(ScannerImportTables::FINDINGS, ['tickets_id' => 4242], ['id' => $finding]);

        $rows = json_decode(MockTenableSc::fixture('vulnerabilities.json'), true);
        // Le constat faible n'est plus vu : l'hôte 198.51.100.30 n'a plus aucun constat.
        $this->mock->vulnerabilities = array_values(array_filter(
            $rows,
            static fn (array $row): bool => $row['pluginID'] !== '10114'
        ));
        $this->freezeClock(time() + 60);
        $steps = TenableSc::synchronize($this->client());

        $this->assertSame(3, $steps['findings']);
        $this->assertSame(1, $steps['resolved']);
        $this->assertSame(4, countElementsInTable(ScannerImportTables::FINDINGS, ['scanner' => TenableSc::SCANNER]));
        $this->assertCount(3, self::open());
        $this->assertSame(1, countElementsInTable(ScannerImportTables::FINDINGS, [
            'id' => $finding, 'tickets_id' => 4242,
        ]));
    }

    public function testAFailedOrPartialReadResolvesNothing(): void
    {
        TenableSc::synchronize($this->client());
        $this->mock->failures['/rest/analysis'] = 503;
        $this->freezeClock(time() + 60);

        $steps = TenableSc::synchronize($this->client());

        $this->assertSame(TenableScClient::ERROR_UNAVAILABLE, $steps['error']);
        $this->assertSame(0, $steps['findings']);
        $this->assertCount(4, self::open());
    }

    public function testChosenRepositoriesOnly(): void
    {
        \Config::setConfigurationValues(TenableScConfig::CONTEXT, [TenableScConfig::REPOSITORIES_KEY => '[2]']);

        $steps = TenableSc::synchronize($this->client());

        $this->assertSame(2, $steps['findings']);
        $this->assertEqualsCanonicalizing(['119500', '166555'], array_column(self::open(), 'test_id'));
    }

    public function testRefusedKeysStoreNothing(): void
    {
        $steps = TenableSc::synchronize($this->client('acces-faux'));

        $this->assertSame(TenableScClient::ERROR_UNAUTHORIZED, $steps['error']);
        $this->assertSame(0, countElementsInTable(Tables::HOSTS));
        $this->assertSame(0, countElementsInTable(ScannerImportTables::FINDINGS));
    }

    public function testHostsReadingRefusedStillReadsTheVulnerabilities(): void
    {
        $this->mock->failures['/rest/hosts'] = 403;

        $steps = TenableSc::synchronize($this->client());

        $this->assertSame(TenableScClient::ERROR_FORBIDDEN, $steps['error']);
        $this->assertSame(4, $steps['findings']);
        $this->assertSame(0, countElementsInTable(Tables::HOSTS));
    }

    public function testSettingsKeepTheKeysEncryptedAndCheckTheCertificateByDefault(): void
    {
        global $DB;

        $result = TenableScConfig::save(
            true,
            'https://securitycenter.example.test/rest/',
            MockTenableSc::ACCESS,
            MockTenableSc::SECRET,
            false,
            true,
            '45',
            0,
            ['2', 'x', '-1']
        );

        $this->assertSame([], $result['invalid']);
        $this->assertSame('https://securitycenter.example.test', TenableScConfig::url());
        $this->assertTrue(TenableScConfig::hasKeys());
        $this->assertTrue(TenableScConfig::isEnabled());
        $this->assertTrue(TenableScConfig::verifyTls());
        $this->assertSame(45, TenableScConfig::timeout());
        $this->assertSame([2], TenableScConfig::repositories());
        $stored = $DB->request([
            'SELECT' => ['value'],
            'FROM'   => 'glpi_configs',
            'WHERE'  => ['context' => TenableScConfig::CONTEXT, 'name' => TenableScConfig::SECRET_KEY],
        ])->current();
        $this->assertNotSame(MockTenableSc::SECRET, (string) ($stored['value'] ?? ''));
        $this->assertArrayNotHasKey('tenablesc_secret_key', $result['changes']);
        $this->assertSame('changed', $result['changes']['tenablesc_keys'] ?? '');

        // Une seule clé, ou une adresse en http : refusées, les précédentes restent.
        $refused = TenableScConfig::save(
            true,
            'http://securitycenter.example.test',
            'seule',
            '',
            false,
            true,
            '',
            0,
            []
        );
        $this->assertEqualsCanonicalizing(['url', 'keys'], $refused['invalid']);
        $this->assertSame('https://securitycenter.example.test', TenableScConfig::url());
        $this->assertTrue(TenableScConfig::hasKeys());

        TenableScConfig::save(false, '', '', '', true, true, '', 0, []);
        $this->assertFalse(TenableScConfig::hasKeys());
        $this->assertFalse(TenableScConfig::isEnabled());
    }

    public function testReadOnlyProfileCannotReadNow(): void
    {
        $right = $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] ?? 0;
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        try {
            $this->assertTrue(TenableSc::canView());
            $this->assertFalse(TenableSc::canManage());
        } finally {
            $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = $right;
        }
    }

    public function testAutomaticActionDoesNothingWhileDisabled(): void
    {
        \Config::setConfigurationValues(TenableScConfig::CONTEXT, [TenableScConfig::ENABLED_KEY => '0']);
        $task = new \CronTask();
        $this->assertTrue($task->getFromDBbyName(TenableSc::class, TenableSc::CRON_NAME));
        $this->assertSame(0, TenableSc::cronTenablesc($task));
    }
}
