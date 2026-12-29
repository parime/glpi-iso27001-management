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
use GlpiPlugin\Grcmanager\EsetProtectAlert;
use GlpiPlugin\Grcmanager\Feature\EsetProtectFeature;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrPrerequisites;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectClient;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectConfig;
use GlpiPlugin\Grcmanager\Tests\Mock\MockEsetProtect;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;

/**
 * Issue #850 : connecteur ESET PROTECT contre le faux ESET Connect (en mémoire). Propositions sans
 * création automatique ni doublon, rapprochement par numéro de série du BIOS ou nom exact,
 * couverture et état des postes, erreurs non bloquantes, réglages sans mot de passe en clair.
 * Assertions sur des nombres et des codes, jamais sur des textes traduits.
 */
final class EsetProtectConnectorTest extends GrcmanagerIntegrationTestCase
{
    private MockEsetProtect $mock;

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        foreach ([EsetProtectAlert::getTable(), EsetProtectAlert::AGENTS_TABLE] as $table) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        \Config::setConfigurationValues(EsetProtectConfig::CONTEXT, [
            EsetProtectConfig::DETECTIONS_SINCE_KEY => '',
            EsetProtectConfig::ENTITY_KEY           => '0',
            EsetProtectConfig::LAST_RUN_KEY         => '',
        ]);
    }

    private function client(string $username, int $pageSize = 0): EsetProtectClient
    {
        $this->mock = new MockEsetProtect($pageSize);

        return new EsetProtectClient(
            MockEsetProtect::REGION,
            $username,
            MockEsetProtect::password($username),
            fn (string $method, string $url, array $headers, ?string $body): array
                => $this->mock->handle($method, $url, $headers, $body),
            EsetProtectClient::TIMEOUT,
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
        return countElementsInTable(EsetProtectAlert::getTable(), ['status' => EsetProtectAlert::STATUS_PENDING]);
    }

    public function testSynchronizationProposesDetectionsOnlyWithoutCreatingAndWithoutDuplicates(): void
    {
        $byName = $this->computer('POSTE-ESET-01');
        $bySerial = $this->computer('PORTABLE-' . random_int(1000, 9999), 'MP10FICT02');
        $incidentsBefore = countElementsInTable(PluginGrcmanagerSecurityIncident::getTable());

        $steps = EsetProtectAlert::synchronize($this->client(MockEsetProtect::READER));

        self::assertSame('', $steps['devices']['error']);
        self::assertSame(5, $steps['devices']['items']);
        self::assertSame(5, $steps['detections']['items']);
        // Informative et vulnérabilité : non proposées.
        self::assertSame(3, $steps['detections']['new']);
        self::assertSame(3, $this->pendingCount());
        self::assertSame($incidentsBefore, countElementsInTable(PluginGrcmanagerSecurityIncident::getTable()));
        // Rapprochement par nom exact, puis par numéro de série du BIOS sous un autre nom.
        self::assertSame(1, countElementsInTable(EsetProtectAlert::AGENTS_TABLE, [
            'computers_id' => $byName, 'device_uuid' => 'd1000000-0000-4000-8000-000000000001',
        ]));
        self::assertSame(1, countElementsInTable(EsetProtectAlert::AGENTS_TABLE, [
            'computers_id' => $bySerial, 'serial' => 'MP10FICT02', 'functionality' => 'required',
        ]));
        // La détection donne l'uuid du poste (context.deviceUuid) : ordinateur et nom retrouvés par lui.
        self::assertSame(1, countElementsInTable(EsetProtectAlert::getTable(), [
            'external_id' => 'e2000000-0000-4000-8000-000000000002',
            'computers_id' => $bySerial,
            'hostname' => 'PC-COMPTA-02',
        ]));
        // Uniquement des lectures vers l'API, et une seule demande de jeton.
        $methods = array_count_values(array_column($this->mock->calls, 'method'));
        self::assertSame(1, $methods['POST'] ?? 0);

        // Deuxième passage : reprise après la dernière détection lue, rien de nouveau.
        self::assertNotSame('', (string) \Config::getConfigurationValues(
            EsetProtectConfig::CONTEXT,
            [EsetProtectConfig::DETECTIONS_SINCE_KEY]
        )[EsetProtectConfig::DETECTIONS_SINCE_KEY]);
        $steps = EsetProtectAlert::synchronize($this->client(MockEsetProtect::READER));
        self::assertSame(0, $steps['detections']['new']);
        // Même en relisant depuis le début, aucun doublon.
        EsetProtectConfig::setDetectionsSince('');
        $steps = EsetProtectAlert::synchronize($this->client(MockEsetProtect::READER));
        self::assertSame(0, $steps['detections']['new']);
        self::assertSame(3, countElementsInTable(EsetProtectAlert::getTable()));
        self::assertSame(5, countElementsInTable(EsetProtectAlert::AGENTS_TABLE));
    }

    public function testImportCreatesOneIncidentLinkedToTheComputerAndNeverTwice(): void
    {
        $computerId = $this->computer('POSTE-ESET-01');
        EsetProtectAlert::synchronize($this->client(MockEsetProtect::READER));
        $proposal = new EsetProtectAlert();
        self::assertTrue($proposal->getFromDBByCrit(['external_id' => 'e2000000-0000-4000-8000-000000000001']));

        $result = EsetProtectAlert::importProposals([(int) $proposal->getID()]);
        self::assertCount(1, $result['created']);
        self::assertSame(1, countElementsInTable(PluginGrcmanagerSecurityIncident_Item::getTable(), [
            'plugin_grcmanager_securityincidents_id' => $result['created'][0],
            'itemtype' => Computer::class,
            'items_id' => $computerId,
        ]));
        self::assertSame(1, countElementsInTable(
            SecurityIncidentEdrImport::getAlertsTable(),
            ['alert_id' => 'e2000000-0000-4000-8000-000000000001']
        ));
        self::assertSame([], EsetProtectAlert::importProposals([(int) $proposal->getID()])['created']);

        $other = new EsetProtectAlert();
        self::assertTrue($other->getFromDBByCrit(['external_id' => 'e2000000-0000-4000-8000-000000000003']));
        self::assertSame(1, EsetProtectAlert::ignoreProposals([(int) $other->getID()]));
        self::assertSame(1, $this->pendingCount());
    }

    public function testCoverageCountsEnrolledRecentComputersAndReportedProblems(): void
    {
        $this->computer('POSTE-ESET-01');
        $this->computer('SRV-ESET-03');
        $this->computer('POSTE-ANCIEN-04');
        EsetProtectAlert::synchronize($this->client(MockEsetProtect::READER));
        \Config::setConfigurationValues(EsetProtectConfig::CONTEXT, [
            EsetProtectConfig::USERNAME_KEY => MockEsetProtect::READER,
            EsetProtectConfig::PASSWORD_KEY => MockEsetProtect::password(MockEsetProtect::READER),
        ]);

        $coverage = EsetProtectAlert::coverage();
        self::assertNotNull($coverage);
        self::assertSame(5, $coverage['agents']);
        // Silencieux depuis 30 jours ou jamais inscrit : pas actif.
        self::assertSame(3, $coverage['active']);
        self::assertSame(2, $coverage['covered']);
        self::assertSame(1, $coverage['required']);
        self::assertSame(1, $coverage['recommended']);
        self::assertSame(1, $coverage['not_enrolled']);
        self::assertSame($coverage, EsetProtectFeature::controlEvidence('A.8.16'));
        self::assertNull(EsetProtectFeature::controlEvidence('A.5.1'));

        $old = new Computer();
        self::assertTrue($old->getFromDBByCrit(['name' => 'POSTE-ANCIEN-04', 'is_deleted' => 0]));
        self::assertSame('warning', EsetProtectFeature::edr($old)['status'] ?? '');
        $server = new Computer();
        self::assertTrue($server->getFromDBByCrit(['name' => 'SRV-ESET-03', 'is_deleted' => 0]));
        // Problème « à corriger » sans détection en attente : avertissement.
        self::assertSame('warning', EsetProtectFeature::edr($server)['status'] ?? '');
        $first = new Computer();
        self::assertTrue($first->getFromDBByCrit(['name' => 'POSTE-ESET-01', 'is_deleted' => 0]));
        // Détection en attente sur ce poste : critique.
        self::assertSame('critical', EsetProtectFeature::edr($first)['status'] ?? '');
    }

    public function testErrorsAreNotBlockingAndRateLimitKeepsWhatWasRead(): void
    {
        $steps = EsetProtectAlert::synchronize($this->client(MockEsetProtect::NO_DETECTIONS));
        self::assertSame('', $steps['devices']['error']);
        self::assertSame(EsetProtectClient::ERROR_FORBIDDEN, $steps['detections']['error']);
        self::assertSame(5, countElementsInTable(EsetProtectAlert::AGENTS_TABLE));

        // 429 à la deuxième page des postes : rien n'est retiré, les détections attendent le passage suivant.
        $steps = EsetProtectAlert::synchronize($this->client(MockEsetProtect::RATE_LIMIT, 2));
        self::assertSame(EsetProtectClient::ERROR_RATE_LIMITED, $steps['devices']['error']);
        self::assertSame(EsetProtectAlert::SKIPPED, $steps['detections']['error']);
        self::assertSame(5, countElementsInTable(EsetProtectAlert::AGENTS_TABLE));
        self::assertNotNull(EsetProtectConfig::lastRun());
    }

    public function testSettingsKeepThePasswordEncryptedAndResetTheChecksWhenTheAccountChanges(): void
    {
        global $DB;

        $changes = EsetProtectConfig::save(true, 'de', 'api@example.test', 'mot-de-passe-fictif-850', false, 0, '45');
        self::assertArrayHasKey('eset_password', $changes);
        self::assertNotContains('mot-de-passe-fictif-850', $changes);
        self::assertTrue(EsetProtectConfig::isEnabled());
        self::assertSame('de', EsetProtectConfig::region());
        self::assertSame('mot-de-passe-fictif-850', EsetProtectConfig::password());
        self::assertSame(45, EsetProtectConfig::timeout());
        $stored = $DB->request([
            'SELECT' => ['value'],
            'FROM'   => 'glpi_configs',
            'WHERE'  => ['context' => EsetProtectConfig::CONTEXT, 'name' => EsetProtectConfig::PASSWORD_KEY],
        ])->current();
        self::assertNotSame('mot-de-passe-fictif-850', (string) ($stored['value'] ?? ''));

        EsetProtectConfig::saveChecks(
            ['token' => '', 'devices' => '', 'detections' => 'forbidden'],
            '2026-01-01 10:00:00'
        );
        $checks = EsetProtectConfig::checks();
        self::assertSame(
            [EdrPrerequisites::CHECK_OK, EdrPrerequisites::CHECK_OK, EdrPrerequisites::CHECK_PERMISSION],
            array_column($checks['rows'], 'status')
        );
        self::assertSame(array_values(EsetProtectClient::PERMISSIONS), array_column($checks['rows'], 'permission'));

        // Mot de passe vide : gardé, vérification gardée ; région inconnue : l'ancienne reste.
        EsetProtectConfig::save(true, 'mars', 'api@example.test', '', false, 0, '45');
        self::assertSame('mot-de-passe-fictif-850', EsetProtectConfig::password());
        self::assertSame('de', EsetProtectConfig::region());
        self::assertSame('2026-01-01 10:00:00', EsetProtectConfig::checks()['date']);
        // Autre région : la vérification ne vaut plus.
        EsetProtectConfig::save(true, 'us', 'api@example.test', 'mot-de-passe-fictif-850', false, 0, '45');
        self::assertSame('', EsetProtectConfig::checks()['date']);
        // Mot de passe effacé : connecteur désactivé.
        EsetProtectConfig::save(true, 'us', 'api@example.test', '', true, 0, '45');
        self::assertFalse(EsetProtectConfig::hasPassword());
        self::assertFalse(EsetProtectConfig::isEnabled());
    }
}
