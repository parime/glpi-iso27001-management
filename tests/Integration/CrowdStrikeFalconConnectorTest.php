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
use GlpiPlugin\Grcmanager\CrowdStrikeFalconAlert;
use GlpiPlugin\Grcmanager\Feature\CrowdStrikeFalconFeature;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconClient;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconConfig;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrPrerequisites;
use GlpiPlugin\Grcmanager\Tests\Mock\MockCrowdStrikeFalcon;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;

/**
 * Issue #850 : connecteur CrowdStrike Falcon contre la fausse API (en mémoire). Propositions sans
 * création automatique ni doublon, rapprochement par numéro de série ou nom exact, couverture,
 * erreurs non bloquantes, réglages sans secret en clair. Dates fictives calculées depuis l'heure
 * de la session. Assertions sur des nombres et des codes, jamais sur des textes traduits.
 */
final class CrowdStrikeFalconConnectorTest extends GrcmanagerIntegrationTestCase
{
    private MockCrowdStrikeFalcon $mock;

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        foreach ([CrowdStrikeFalconAlert::getTable(), CrowdStrikeFalconAlert::AGENTS_TABLE] as $table) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        \Config::setConfigurationValues(CrowdStrikeFalconConfig::CONTEXT, [
            CrowdStrikeFalconConfig::ALERTS_SINCE_KEY => '',
            CrowdStrikeFalconConfig::ENTITY_KEY       => '0',
            CrowdStrikeFalconConfig::LAST_RUN_KEY     => '',
        ]);
    }

    private function client(string $clientId, int $pageSize = 0): CrowdStrikeFalconClient
    {
        $now = strtotime((string) $_SESSION['glpi_currenttime']);
        $this->mock = new MockCrowdStrikeFalcon($now === false ? 0 : $now, $pageSize);

        return new CrowdStrikeFalconClient(
            MockCrowdStrikeFalcon::CLOUD,
            $clientId,
            MockCrowdStrikeFalcon::secret($clientId),
            fn (string $method, string $url, array $headers, ?string $body): array
                => $this->mock->handle($method, $url, $headers, $body),
            CrowdStrikeFalconClient::TIMEOUT,
            static function (int $microseconds): void {
            }
        );
    }

    private function computer(string $name, string $serial = '', int $entityId = 0): int
    {
        return (int) (new Computer())->add(['name' => $name, 'serial' => $serial, 'entities_id' => $entityId]);
    }

    private function pendingCount(): int
    {
        return countElementsInTable(
            CrowdStrikeFalconAlert::getTable(),
            ['status' => CrowdStrikeFalconAlert::STATUS_PENDING]
        );
    }

    private static function compositeId(int $n, string $agentId): string
    {
        return 'c0000000000000000000000000000850:ind:' . $agentId . ':' . (1000000000 + $n) . '-10197-850' . $n;
    }

    public function testSynchronizationProposesAlertsOnlyWithoutCreatingAndWithoutDuplicates(): void
    {
        $byName = $this->computer('POSTE-CS-01');
        $bySerial = $this->computer('PORTABLE-' . random_int(1000, 9999), 'CSFICT02');
        $incidentsBefore = countElementsInTable(PluginGrcmanagerSecurityIncident::getTable());

        $steps = CrowdStrikeFalconAlert::synchronize($this->client(MockCrowdStrikeFalcon::READER, 2));

        self::assertSame('', $steps['devices']['error']);
        self::assertSame(5, $steps['devices']['items']);
        // L'alerte d'il y a 40 jours précède la première lecture (30 jours).
        self::assertSame(3, $steps['alerts']['items']);
        self::assertSame(3, $steps['alerts']['new']);
        self::assertSame(3, $this->pendingCount());
        self::assertSame($incidentsBefore, countElementsInTable(PluginGrcmanagerSecurityIncident::getTable()));
        // Rapprochement par nom exact, puis par numéro de série sous un autre nom.
        self::assertSame(1, countElementsInTable(CrowdStrikeFalconAlert::AGENTS_TABLE, [
            'computers_id' => $byName, 'device_id' => 'a1000000000000000000000000000001',
        ]));
        self::assertSame(1, countElementsInTable(CrowdStrikeFalconAlert::AGENTS_TABLE, [
            'computers_id' => $bySerial, 'serial' => 'CSFICT02', 'agent_version' => '7.20.19012.0',
        ]));
        // L'alerte donne agent_id : ordinateur et nom retrouvés par lui ; identifiant long gardé entier.
        $second = self::compositeId(2, 'a1000000000000000000000000000002');
        self::assertGreaterThan(64, strlen($second));
        self::assertSame(1, countElementsInTable(CrowdStrikeFalconAlert::getTable(), [
            'external_id'  => $second,
            'computers_id' => $bySerial,
            'hostname'     => 'LAPTOP-RENOMME',
        ]));
        // Lien piégé de la troisième alerte : pas gardé.
        $third = new CrowdStrikeFalconAlert();
        self::assertTrue($third->getFromDBByCrit([
            'external_id' => self::compositeId(3, 'a9999999999999999999999999999999'),
        ]));
        self::assertSame('', json_decode((string) $third->fields['data'], true)['console_url'] ?? 'absent');
        // Aucune autre requête que les lectures documentées.
        foreach ($this->mock->calls as $call) {
            self::assertContains($call['method'], ['GET', 'POST']);
        }

        // Deuxième passage : reprise après la dernière alerte lue, rien de nouveau.
        self::assertNotSame('', (string) \Config::getConfigurationValues(
            CrowdStrikeFalconConfig::CONTEXT,
            [CrowdStrikeFalconConfig::ALERTS_SINCE_KEY]
        )[CrowdStrikeFalconConfig::ALERTS_SINCE_KEY]);
        $steps = CrowdStrikeFalconAlert::synchronize($this->client(MockCrowdStrikeFalcon::READER));
        self::assertSame(0, $steps['alerts']['new']);
        // En relisant depuis bien plus tôt : seule l'alerte plus ancienne est nouvelle, aucun doublon.
        CrowdStrikeFalconConfig::setAlertsSince('2000-01-01T00:00:00Z');
        $steps = CrowdStrikeFalconAlert::synchronize($this->client(MockCrowdStrikeFalcon::READER));
        self::assertSame(1, $steps['alerts']['new']);
        self::assertSame(4, countElementsInTable(CrowdStrikeFalconAlert::getTable()));
        self::assertSame(5, countElementsInTable(CrowdStrikeFalconAlert::AGENTS_TABLE));
    }

    public function testImportCreatesOneIncidentLinkedToTheComputerAndNeverTwice(): void
    {
        $computerId = $this->computer('POSTE-CS-01');
        CrowdStrikeFalconAlert::synchronize($this->client(MockCrowdStrikeFalcon::READER));
        $first = self::compositeId(1, 'a1000000000000000000000000000001');
        $proposal = new CrowdStrikeFalconAlert();
        self::assertTrue($proposal->getFromDBByCrit(['external_id' => $first]));

        $result = CrowdStrikeFalconAlert::importProposals([(int) $proposal->getID()]);
        self::assertCount(1, $result['created']);
        self::assertSame(1, countElementsInTable(PluginGrcmanagerSecurityIncident_Item::getTable(), [
            'plugin_grcmanager_securityincidents_id' => $result['created'][0],
            'itemtype' => Computer::class,
            'items_id' => $computerId,
        ]));
        self::assertSame(1, countElementsInTable(SecurityIncidentEdrImport::getAlertsTable(), ['alert_id' => $first]));
        self::assertSame([], CrowdStrikeFalconAlert::importProposals([(int) $proposal->getID()])['created']);

        $other = new CrowdStrikeFalconAlert();
        self::assertTrue($other->getFromDBByCrit([
            'external_id' => self::compositeId(3, 'a9999999999999999999999999999999'),
        ]));
        self::assertSame(1, CrowdStrikeFalconAlert::ignoreProposals([(int) $other->getID()]));
        self::assertSame(1, $this->pendingCount());
    }

    public function testCoverageCountsRecentlySeenHosts(): void
    {
        $this->computer('POSTE-CS-01');
        $this->computer('SRV-CS-03');
        $this->computer('POSTE-ANCIEN-04');
        CrowdStrikeFalconAlert::synchronize($this->client(MockCrowdStrikeFalcon::READER));
        \Config::setConfigurationValues(CrowdStrikeFalconConfig::CONTEXT, [
            CrowdStrikeFalconConfig::CLIENT_ID_KEY => MockCrowdStrikeFalcon::READER,
            CrowdStrikeFalconConfig::SECRET_KEY    => (string) (new \GLPIKey())->encrypt('secret-fictif-850'),
        ]);

        $coverage = CrowdStrikeFalconAlert::coverage();
        self::assertNotNull($coverage);
        self::assertSame(5, $coverage['agents']);
        // Pas vu depuis 30 jours : pas actif.
        self::assertSame(4, $coverage['active']);
        self::assertSame(1, $coverage['inactive']);
        self::assertSame(2, $coverage['covered']);
        self::assertSame($coverage, CrowdStrikeFalconFeature::controlEvidence('A.8.16'));
        self::assertNull(CrowdStrikeFalconFeature::controlEvidence('A.5.1'));

        $old = new Computer();
        self::assertTrue($old->getFromDBByCrit(['name' => 'POSTE-ANCIEN-04', 'is_deleted' => 0]));
        self::assertSame('warning', CrowdStrikeFalconFeature::edr($old)['status'] ?? '');
        $server = new Computer();
        self::assertTrue($server->getFromDBByCrit(['name' => 'SRV-CS-03', 'is_deleted' => 0]));
        // Vu récemment, aucune alerte en attente (la sienne date de 40 jours) : bon état.
        self::assertSame('ok', CrowdStrikeFalconFeature::edr($server)['status'] ?? '');
        $first = new Computer();
        self::assertTrue($first->getFromDBByCrit(['name' => 'POSTE-CS-01', 'is_deleted' => 0]));
        // Alerte en attente sur ce poste : critique.
        self::assertSame('critical', CrowdStrikeFalconFeature::edr($first)['status'] ?? '');
    }

    public function testErrorsAreNotBlockingAndRateLimitKeepsWhatWasRead(): void
    {
        $steps = CrowdStrikeFalconAlert::synchronize($this->client(MockCrowdStrikeFalcon::NO_ALERTS));
        self::assertSame('', $steps['devices']['error']);
        self::assertSame(CrowdStrikeFalconClient::ERROR_FORBIDDEN, $steps['alerts']['error']);
        self::assertSame(5, countElementsInTable(CrowdStrikeFalconAlert::AGENTS_TABLE));

        // 429 à la deuxième page des postes : rien n'est retiré, les alertes attendent le passage suivant.
        $steps = CrowdStrikeFalconAlert::synchronize($this->client(MockCrowdStrikeFalcon::RATE_LIMIT, 2));
        self::assertSame(CrowdStrikeFalconClient::ERROR_RATE_LIMITED, $steps['devices']['error']);
        self::assertSame(CrowdStrikeFalconAlert::SKIPPED, $steps['alerts']['error']);
        self::assertSame(5, countElementsInTable(CrowdStrikeFalconAlert::AGENTS_TABLE));
        self::assertNotNull(CrowdStrikeFalconConfig::lastRun());
    }

    public function testSettingsKeepTheSecretEncryptedAndResetTheChecksWhenTheClientChanges(): void
    {
        global $DB;

        $changes = CrowdStrikeFalconConfig::save(true, 'US-2', 'client-850', 'secret-fictif-850', false, 0, '45');
        self::assertArrayHasKey('falcon_secret', $changes);
        self::assertNotContains('secret-fictif-850', $changes);
        self::assertTrue(CrowdStrikeFalconConfig::isEnabled());
        self::assertSame('us-2', CrowdStrikeFalconConfig::cloud());
        self::assertSame('secret-fictif-850', CrowdStrikeFalconConfig::secret());
        self::assertSame(45, CrowdStrikeFalconConfig::timeout());
        $stored = $DB->request([
            'SELECT' => ['value'],
            'FROM'   => 'glpi_configs',
            'WHERE'  => ['context' => CrowdStrikeFalconConfig::CONTEXT, 'name' => CrowdStrikeFalconConfig::SECRET_KEY],
        ])->current();
        self::assertNotSame('secret-fictif-850', (string) ($stored['value'] ?? ''));

        CrowdStrikeFalconConfig::saveChecks(
            ['token' => '', 'devices' => '', 'alerts' => 'forbidden'],
            '2026-01-01 10:00:00'
        );
        $checks = CrowdStrikeFalconConfig::checks();
        self::assertSame(
            [EdrPrerequisites::CHECK_OK, EdrPrerequisites::CHECK_OK, EdrPrerequisites::CHECK_PERMISSION],
            array_column($checks['rows'], 'status')
        );
        self::assertSame(
            array_values(CrowdStrikeFalconClient::PERMISSIONS),
            array_column($checks['rows'], 'permission')
        );

        // Secret vide : gardé, vérification gardée ; cloud inconnu : l'ancien reste.
        CrowdStrikeFalconConfig::save(true, 'mars', 'client-850', '', false, 0, '45');
        self::assertSame('secret-fictif-850', CrowdStrikeFalconConfig::secret());
        self::assertSame('us-2', CrowdStrikeFalconConfig::cloud());
        self::assertSame('2026-01-01 10:00:00', CrowdStrikeFalconConfig::checks()['date']);
        // Autre cloud : la vérification ne vaut plus.
        CrowdStrikeFalconConfig::save(true, 'eu-1', 'client-850', 'secret-fictif-850', false, 0, '45');
        self::assertSame('', CrowdStrikeFalconConfig::checks()['date']);
        // Secret effacé : connecteur désactivé.
        CrowdStrikeFalconConfig::save(true, 'eu-1', 'client-850', '', true, 0, '45');
        self::assertFalse(CrowdStrikeFalconConfig::hasSecret());
        self::assertFalse(CrowdStrikeFalconConfig::isEnabled());
    }
}
