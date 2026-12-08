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
use GlpiPlugin\Grcmanager\EndpointCompliance;
use GlpiPlugin\Grcmanager\Feature\EndpointComplianceFeature;
use GlpiPlugin\Grcmanager\Install\EndpointComplianceTables;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Endpoint\DefenderEndpointReader;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Endpoint\IntuneDeviceReader;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules;

/**
 * Issue #839 : conformité des postes lue dans de faux Microsoft Graph (Intune) et Defender for
 * Endpoint (aucun appel réseau), dont les réponses reprennent les exemples de la documentation
 * Microsoft Learn (tests/fixtures/endpoint/), sur des ordinateurs fictifs d'une entité de test
 * (seule entité active). Assertions sur des codes et des nombres, jamais sur des textes traduits.
 */
final class EndpointComplianceTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    /** @var array<string, int> */
    private array $computers = [];

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        EndpointCompliance::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Postes ' . random_int(1000, 9999));
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;

        // Poste rapproché par le numéro de série d'Intune (nom différent), puis par l'appareil Entra ID
        // pour Defender ; poste sans Intune ni Defender (non géré).
        foreach (
            [
                'compta' => ['name' => 'PhpUnitDemo poste compta', 'serial' => 'SN-GRC-839-07'],
                'orphan' => ['name' => 'PhpUnitDemo poste sans agent', 'serial' => 'SN-GRC-839-99'],
            ] as $key => $fields
        ) {
            $id = (int) (new Computer())->add($fields + ['entities_id' => $this->entity]);
            $this->assertGreaterThan(0, $id);
            $this->computers[$key] = $id;
        }
        // Module actif : application Entra ID configurée et les deux lectures cochées.
        $saved = EntraGraphConfig::save(
            'exemple.onmicrosoft.com',
            '11111111-2222-3333-4444-555555555555',
            'secret-fictif',
            false
        );
        $this->assertTrue($saved['saved']);
        Settings::saveFromPost([
            'endpoint_settings'         => '1',
            'endpoint_intune_enabled'   => '1',
            'endpoint_defender_enabled' => '1',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        EndpointCompliance::reset();
        parent::tearDown();
    }

    /**
     * @param list<string> $bodies corps des réponses des GET, dans l'ordre
     */
    private static function client(array $bodies): EntraGraphClient
    {
        return new EntraGraphClient(
            'exemple.onmicrosoft.com',
            '11111111-2222-3333-4444-555555555555',
            'secret-fictif',
            static function (string $method) use (&$bodies): array {
                if ($method === 'POST') {
                    return ['status' => 200, 'body' => '{"access_token":"jeton-fictif"}', 'retry_after' => 0];
                }

                return ['status' => 200, 'body' => (string) array_shift($bodies), 'retry_after' => 0];
            }
        );
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../fixtures/endpoint/' . $name . '-doc-example.json');
    }

    /**
     * @return array<string, IntuneDeviceReader|DefenderEndpointReader>
     */
    private static function readers(): array
    {
        return [
            Settings::SOURCE_INTUNE   => new IntuneDeviceReader(
                self::client([self::fixture('intune-managed-devices')])
            ),
            Settings::SOURCE_DEFENDER => new DefenderEndpointReader(self::client([
                self::fixture('defender-machines'),
                self::fixture('defender-vulnerabilities'),
            ])->forDefender()),
        ];
    }

    public function testReadingMatchesTheComputersAndListsTheGaps(): void
    {
        global $DB;

        $this->assertTrue(EndpointCompliance::isEnabled());
        $result = EndpointCompliance::read(self::readers());
        $this->assertSame('', $result['error']);
        $this->assertSame(['error' => '', 'devices' => 2], $result['sources'][Settings::SOURCE_INTUNE]);
        $this->assertSame(['error' => '', 'devices' => 2], $result['sources'][Settings::SOURCE_DEFENDER]);

        // Intune : rapproché par le numéro de série ; Defender (sans numéro de série) : par l'appareil Entra ID.
        foreach ([Settings::SOURCE_INTUNE, Settings::SOURCE_DEFENDER] as $source) {
            $row = $DB->request([
                'FROM'  => EndpointComplianceTables::TABLE,
                'WHERE' => ['source' => $source, 'computers_id' => $this->computers['compta']],
            ])->current();
            $this->assertNotNull($row, $source);
            $this->assertSame($this->entity, (int) $row['entities_id'], $source);
        }

        $summary = EndpointCompliance::summary();
        $this->assertSame(1, $summary['intune'], 'Appareils de la documentation absents de GLPI : hors des entités.');
        $this->assertSame(1, $summary['non_compliant']);
        $this->assertSame(1, $summary['unencrypted']);
        $this->assertSame(1, $summary['defender']);
        $this->assertSame(1, $summary['high_exposure']);
        $this->assertSame(1, $summary['critical_vulns']);
        $this->assertSame(1, $summary['inactive']);
        $this->assertSame(1, $summary['unmanaged_intune'], 'Le poste sans agent.');
        $this->assertSame(1, $summary['unmanaged_defender']);

        $page = EndpointCompliance::pageData();
        $this->assertSame(['critical', 'critical'], array_column($page['issues'], 'status'));
        $this->assertSame(
            [$this->computers['orphan']],
            array_column($page['unmanaged'][0]['computers'], 'id')
        );

        // KRI dans le périmètre de l'entité de test.
        $this->assertSame(1.0, EndpointCompliance::nonCompliant([$this->entity]));
        $this->assertSame(1.0, EndpointCompliance::unencrypted([$this->entity]));
        $this->assertSame(1.0, EndpointCompliance::criticalVulnerabilities([$this->entity]));

        // Vue 360° du poste et preuve des mesures.
        $computer = new Computer();
        $this->assertTrue($computer->getFromDB($this->computers['compta']));
        $source = EndpointComplianceFeature::assetSource($computer);
        $this->assertSame(Security360Rules::STATUS_CRITICAL, $source['status'] ?? null);
        $this->assertCount(2, $source['facts']);
        $orphan = new Computer();
        $this->assertTrue($orphan->getFromDB($this->computers['orphan']));
        $this->assertNull(EndpointComplianceFeature::assetSource($orphan));
        $evidence = EndpointCompliance::evidence('A.8.8');
        $this->assertSame(
            [1, true, true],
            [$evidence['critical_vulns'], $evidence['intune_read'], $evidence['defender_read']]
        );
        $this->assertNull(EndpointCompliance::evidence('A.5.1'));
        $this->assertSame(1, EndpointCompliance::nonCompliantCard()['number']);
    }

    public function testAFailedReadingKeepsThePreviousOne(): void
    {
        EndpointCompliance::read(self::readers());
        $failing = new IntuneDeviceReader(new EntraGraphClient(
            'exemple.onmicrosoft.com',
            '11111111-2222-3333-4444-555555555555',
            'secret-fictif',
            static fn (string $method): array => $method === 'POST'
                ? ['status' => 200, 'body' => '{"access_token":"jeton-fictif"}', 'retry_after' => 0]
                : ['status' => 403, 'body' => '', 'retry_after' => 0]
        ));
        $result = EndpointCompliance::read([Settings::SOURCE_INTUNE => $failing]);
        $this->assertSame(EntraGraphClient::ERROR_FORBIDDEN, $result['sources'][Settings::SOURCE_INTUNE]['error']);
        $this->assertSame(1, EndpointCompliance::summary()['intune'], 'Lecture précédente gardée.');
        $last = Settings::lastRead(Settings::SOURCE_INTUNE);
        $this->assertSame([EntraGraphClient::ERROR_FORBIDDEN, 2], [$last['error'], $last['devices']]);
    }

    public function testClearAndDisabledModule(): void
    {
        EndpointCompliance::read(self::readers());
        // Effacement réservé à qui voit l'entité racine (appareils absents de GLPI).
        $this->assertFalse(EndpointCompliance::clear());
        $_SESSION['glpiactiveentities'] = [0, $this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0, $this->entity]);
        $this->assertTrue(EndpointCompliance::clear());
        $this->assertSame(0, countElementsInTable(EndpointComplianceTables::TABLE));

        Settings::saveFromPost(['endpoint_settings' => '1']);
        EndpointCompliance::reset();
        $this->assertFalse(EndpointCompliance::isEnabled());
        $this->assertFalse(EndpointCompliance::getMenuContent());
        $this->assertNull(EndpointCompliance::evidence('A.8.1'));
        $this->assertSame(['error' => EntraGraphClient::ERROR_CONFIG, 'sources' => []], EndpointCompliance::read());
        $this->assertSame(EntraGraphClient::BASE_FEATURES, Settings::features());
    }

    public function testPrerequisitesShownFollowTheEnabledReadings(): void
    {
        $keys = array_column(EntraGraphConfig::checks(Settings::features())['rows'], 'key');
        $this->assertContains('intune_devices', $keys);
        $this->assertContains('defender_vulnerabilities', $keys);
        EntraGraphConfig::saveChecks(['intune_devices' => 'forbidden'], '2026-01-05 10:00:00');
        $rows = array_column(EntraGraphConfig::checks(Settings::features())['rows'], null, 'key');
        $this->assertSame(EntraGraphConfig::CHECK_PERMISSION, $rows['intune_devices']['status']);
        $this->assertSame(
            EntraGraphConfig::CHECK_UNCHECKED,
            $rows['mfa_report']['status'],
            'Non vérifié : pas « accordé ».'
        );
        $this->assertSame('defender', $rows['defender_machines']['api']);

        Settings::saveFromPost(['endpoint_settings' => '1', 'endpoint_intune_enabled' => '1']);
        $keys = array_column(EntraGraphConfig::checks(Settings::features())['rows'], 'key');
        $this->assertNotContains('defender_machines', $keys);
    }
}
