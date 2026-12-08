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
use GlpiPlugin\Grcmanager\Feature\SophosCentralFeature;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrPrerequisites;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralClient;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\SophosCentralAlert;
use GlpiPlugin\Grcmanager\Tests\Mock\MockSophosCentral;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;

/**
 * Issue #850 : connecteur Sophos Central contre le faux serveur (en mémoire). Propositions sans
 * création automatique ni doublon, rapprochement par numéro de série ou nom exact, couverture et
 * état de protection, erreurs non bloquantes, réglages sans secret en clair. Assertions sur des
 * nombres et des codes, jamais sur des textes traduits.
 */
final class SophosCentralConnectorTest extends GrcmanagerIntegrationTestCase
{
    private MockSophosCentral $mock;

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        foreach ([SophosCentralAlert::getTable(), SophosCentralAlert::AGENTS_TABLE] as $table) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        \Config::setConfigurationValues(SophosCentralConfig::CONTEXT, [
            SophosCentralConfig::ALERTS_SINCE_KEY => '',
            SophosCentralConfig::ENTITY_KEY       => '0',
            SophosCentralConfig::LAST_RUN_KEY     => '',
        ]);
    }

    private function client(string $clientId, int $pageSize = 50): SophosCentralClient
    {
        $this->mock = new MockSophosCentral($pageSize);

        return new SophosCentralClient(
            $clientId,
            MockSophosCentral::secret($clientId),
            fn (string $method, string $url, array $headers, ?string $body): array
                => $this->mock->handle($method, $url, $headers, $body),
            SophosCentralClient::TIMEOUT,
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
        return countElementsInTable(SophosCentralAlert::getTable(), ['status' => SophosCentralAlert::STATUS_PENDING]);
    }

    public function testSynchronizationProposesDetectionsOnlyWithoutCreatingAndWithoutDuplicates(): void
    {
        $byName = $this->computer('POSTE-SOPHOS-01');
        $bySerial = $this->computer('MACBOOK-COMPTA-' . random_int(1000, 9999), 'C02FICTIF02');
        $incidentsBefore = countElementsInTable(PluginGrcmanagerSecurityIncident::getTable());

        $steps = SophosCentralAlert::synchronize($this->client(MockSophosCentral::READER));

        self::assertSame('', $steps['endpoints']['error']);
        self::assertSame(4, $steps['endpoints']['items']);
        self::assertSame(4, $steps['alerts']['items']);
        // La catégorie « updating » (santé du poste) n'est pas proposée.
        self::assertSame(3, $steps['alerts']['new']);
        self::assertSame(3, $this->pendingCount());
        self::assertSame($incidentsBefore, countElementsInTable(PluginGrcmanagerSecurityIncident::getTable()));
        // Rapprochement par nom exact, puis par numéro de série (Mac) sous un autre nom.
        self::assertSame(1, countElementsInTable(SophosCentralAlert::AGENTS_TABLE, [
            'computers_id' => $byName, 'endpoint_id' => '4f725e46-a174-45a7-a352-49ed15840ab1',
        ]));
        self::assertSame(1, countElementsInTable(SophosCentralAlert::AGENTS_TABLE, [
            'computers_id' => $bySerial, 'serial' => 'C02FICTIF02', 'health' => 'bad',
        ]));
        // L'alerte donne l'identifiant du poste (managedAgent.id) : ordinateur retrouvé par lui.
        self::assertSame(1, countElementsInTable(SophosCentralAlert::getTable(), [
            'external_id' => 'f9415c5f-e0e9-41d7-8126-1956223a6602', 'computers_id' => $bySerial,
        ]));
        // Uniquement des lectures vers l'API, et une seule demande de jeton.
        $methods = array_count_values(array_column($this->mock->calls, 'method'));
        self::assertSame(1, $methods['POST'] ?? 0);

        // Deuxième passage : reprise après la dernière alerte lue, rien de nouveau.
        self::assertNotSame('', (string) \Config::getConfigurationValues(
            SophosCentralConfig::CONTEXT,
            [SophosCentralConfig::ALERTS_SINCE_KEY]
        )[SophosCentralConfig::ALERTS_SINCE_KEY]);
        $steps = SophosCentralAlert::synchronize($this->client(MockSophosCentral::READER));
        self::assertSame(0, $steps['alerts']['new']);
        // Même en relisant depuis le début, aucun doublon.
        SophosCentralConfig::setAlertsSince('');
        $steps = SophosCentralAlert::synchronize($this->client(MockSophosCentral::READER));
        self::assertSame(0, $steps['alerts']['new']);
        self::assertSame(3, countElementsInTable(SophosCentralAlert::getTable()));
        self::assertSame(4, countElementsInTable(SophosCentralAlert::AGENTS_TABLE));
    }

    public function testImportCreatesOneIncidentLinkedToTheComputerAndNeverTwice(): void
    {
        $computerId = $this->computer('POSTE-SOPHOS-01');
        SophosCentralAlert::synchronize($this->client(MockSophosCentral::READER));
        $proposal = new SophosCentralAlert();
        self::assertTrue($proposal->getFromDBByCrit(['external_id' => 'a5ded91c-6575-435c-a6b4-64b94f904801']));

        $result = SophosCentralAlert::importProposals([(int) $proposal->getID()]);
        self::assertCount(1, $result['created']);
        self::assertSame(1, countElementsInTable(PluginGrcmanagerSecurityIncident_Item::getTable(), [
            'plugin_grcmanager_securityincidents_id' => $result['created'][0],
            'itemtype' => Computer::class,
            'items_id' => $computerId,
        ]));
        self::assertSame(1, countElementsInTable(
            SecurityIncidentEdrImport::getAlertsTable(),
            ['alert_id' => 'a5ded91c-6575-435c-a6b4-64b94f904801']
        ));
        self::assertSame([], SophosCentralAlert::importProposals([(int) $proposal->getID()])['created']);

        $other = new SophosCentralAlert();
        self::assertTrue($other->getFromDBByCrit(['external_id' => 'b1c2d3e4-f5a6-4b7c-8d9e-0f1a2b3c4d03']));
        self::assertSame(1, SophosCentralAlert::ignoreProposals([(int) $other->getID()]));
        self::assertSame(1, $this->pendingCount());
    }

    public function testCoverageCountsRecentlySeenComputersAndProtectionProblems(): void
    {
        $this->computer('POSTE-SOPHOS-01');
        $this->computer('MAC-SOPHOS-02');
        $this->computer('POSTE-ANCIEN-04');
        SophosCentralAlert::synchronize($this->client(MockSophosCentral::READER));
        \Config::setConfigurationValues(SophosCentralConfig::CONTEXT, [
            SophosCentralConfig::CLIENT_ID_KEY => MockSophosCentral::READER,
            SophosCentralConfig::SECRET_KEY    => MockSophosCentral::secret(MockSophosCentral::READER),
        ]);

        $coverage = SophosCentralAlert::coverage();
        self::assertNotNull($coverage);
        self::assertSame(4, $coverage['agents']);
        // Le poste silencieux depuis 30 jours n'est pas actif.
        self::assertSame(3, $coverage['active']);
        self::assertSame(2, $coverage['covered']);
        self::assertSame(2, $coverage['unhealthy']);
        self::assertSame(1, $coverage['tamper_off']);
        self::assertSame($coverage, SophosCentralFeature::controlEvidence('A.8.7'));
        self::assertNull(SophosCentralFeature::controlEvidence('A.5.1'));

        $old = new Computer();
        self::assertTrue($old->getFromDBByCrit(['name' => 'POSTE-ANCIEN-04', 'is_deleted' => 0]));
        self::assertSame('warning', SophosCentralFeature::edr($old)['status'] ?? '');
        $mac = new Computer();
        self::assertTrue($mac->getFromDBByCrit(['name' => 'MAC-SOPHOS-02', 'is_deleted' => 0]));
        // Alerte en attente sur ce poste : critique.
        self::assertSame('critical', SophosCentralFeature::edr($mac)['status'] ?? '');
    }

    public function testErrorsAreNotBlockingAndRateLimitKeepsWhatWasRead(): void
    {
        $steps = SophosCentralAlert::synchronize($this->client(MockSophosCentral::NO_ALERTS));
        self::assertSame('', $steps['endpoints']['error']);
        self::assertSame(SophosCentralClient::ERROR_FORBIDDEN, $steps['alerts']['error']);
        self::assertSame(4, countElementsInTable(SophosCentralAlert::AGENTS_TABLE));

        // 429 à la deuxième page des postes : rien n'est retiré, les alertes attendent le passage suivant.
        $steps = SophosCentralAlert::synchronize($this->client(MockSophosCentral::RATE_LIMIT, 2));
        self::assertSame(SophosCentralClient::ERROR_RATE_LIMITED, $steps['endpoints']['error']);
        self::assertSame(SophosCentralAlert::SKIPPED, $steps['alerts']['error']);
        self::assertSame(4, countElementsInTable(SophosCentralAlert::AGENTS_TABLE));

        $steps = SophosCentralAlert::synchronize($this->client(MockSophosCentral::PARTNER));
        self::assertSame(SophosCentralClient::ERROR_NOT_TENANT, $steps['endpoints']['error']);
        self::assertSame(SophosCentralAlert::SKIPPED, $steps['alerts']['error']);
        self::assertNotNull(SophosCentralConfig::lastRun());
    }

    public function testSettingsKeepTheSecretEncryptedAndResetTheChecksWhenCredentialsChange(): void
    {
        global $DB;

        $changes = SophosCentralConfig::save(true, 'client-fictif', 'secret-fictif-850', false, 0, '30');
        self::assertArrayHasKey('sophos_secret', $changes);
        self::assertNotContains('secret-fictif-850', $changes);
        self::assertTrue(SophosCentralConfig::isEnabled());
        self::assertSame('secret-fictif-850', SophosCentralConfig::secret());
        self::assertSame(30, SophosCentralConfig::timeout());
        $stored = $DB->request([
            'SELECT' => ['value'],
            'FROM'   => 'glpi_configs',
            'WHERE'  => ['context' => SophosCentralConfig::CONTEXT, 'name' => SophosCentralConfig::SECRET_KEY],
        ])->current();
        self::assertNotSame('secret-fictif-850', (string) ($stored['value'] ?? ''));

        SophosCentralConfig::saveChecks(
            ['tenant' => '', 'endpoints' => '', 'alerts' => 'forbidden'],
            '2026-01-01 10:00:00'
        );
        $checks = SophosCentralConfig::checks();
        self::assertSame(
            [EdrPrerequisites::CHECK_OK, EdrPrerequisites::CHECK_OK, EdrPrerequisites::CHECK_PERMISSION],
            array_column($checks['rows'], 'status')
        );
        self::assertSame(
            [SophosCentralClient::ROLE],
            array_values(array_unique(array_column($checks['rows'], 'permission')))
        );

        // Secret vide : gardé, vérification gardée.
        SophosCentralConfig::save(true, 'client-fictif', '', false, 0, '30');
        self::assertSame('secret-fictif-850', SophosCentralConfig::secret());
        self::assertSame('2026-01-01 10:00:00', SophosCentralConfig::checks()['date']);
        // Autres identifiants : la vérification ne vaut plus.
        SophosCentralConfig::save(true, 'autre-client', '', false, 0, '30');
        self::assertSame('', SophosCentralConfig::checks()['date']);
        // Secret effacé : connecteur désactivé.
        SophosCentralConfig::save(true, 'autre-client', '', true, 0, '30');
        self::assertFalse(SophosCentralConfig::hasSecret());
        self::assertFalse(SophosCentralConfig::isEnabled());
    }
}
