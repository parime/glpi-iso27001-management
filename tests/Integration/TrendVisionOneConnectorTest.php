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
use GlpiPlugin\Grcmanager\Feature\TrendVisionOneFeature;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrPrerequisites;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneClient;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneConfig;
use GlpiPlugin\Grcmanager\Tests\Mock\MockTrendVisionOne;
use GlpiPlugin\Grcmanager\TrendVisionOneAlert;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncident_Item;

/**
 * Issue #1918 : connecteur Trend Vision One contre la fausse API (en mémoire). Propositions sans
 * création automatique ni doublon, rapprochement, couverture, erreurs non bloquantes, clé jamais en
 * clair. Dates calculées depuis l'heure de la session. Aucune assertion sur un texte traduit.
 */
final class TrendVisionOneConnectorTest extends GrcmanagerIntegrationTestCase
{
    private const KEY = 'cle-fictive-1918';

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        foreach ([TrendVisionOneAlert::getTable(), TrendVisionOneAlert::AGENTS_TABLE] as $table) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        \Config::setConfigurationValues(TrendVisionOneConfig::CONTEXT, [
            TrendVisionOneConfig::ALERTS_SINCE_KEY => '',
            TrendVisionOneConfig::ENTITY_KEY       => '0',
            TrendVisionOneConfig::LAST_RUN_KEY     => '',
        ]);
    }

    /**
     * @return array<string, array{items: int, new: int, complete: bool, error: string}>
     */
    private function synchronize(string $key, int $pageSize = 0): array
    {
        $now = strtotime((string) $_SESSION['glpi_currenttime']);
        $mock = new MockTrendVisionOne($now === false ? 0 : $now, $pageSize);

        return TrendVisionOneAlert::synchronize(new TrendVisionOneClient(
            MockTrendVisionOne::REGION,
            $key,
            static fn (string $method, string $url, array $headers): array => $mock->handle($method, $url, $headers),
            TrendVisionOneClient::TIMEOUT,
            static function (int $microseconds): void {
            }
        ));
    }

    private function computer(string $name, string $serial = ''): Computer
    {
        $computer = new Computer();
        self::assertGreaterThan(0, (int) $computer->add(['name' => $name, 'serial' => $serial, 'entities_id' => 0]));

        return $computer;
    }

    private function proposal(int $n): TrendVisionOneAlert
    {
        $proposal = new TrendVisionOneAlert();
        self::assertTrue($proposal->getFromDBByCrit(['external_id' => 'WB-1918-20260601-0000' . $n]));

        return $proposal;
    }

    private function saveKey(): void
    {
        \Config::setConfigurationValues(TrendVisionOneConfig::CONTEXT, [
            TrendVisionOneConfig::API_KEY => (string) (new \GLPIKey())->encrypt(self::KEY),
        ]);
    }

    public function testSynchronizationProposesAlertsOnlyWithoutCreatingAndWithoutDuplicates(): void
    {
        $byName = (int) $this->computer('POSTE-TV-01')->getID();
        $bySerial = (int) $this->computer('PORTABLE-1918', 'TVFICT02')->getID();
        $incidents = countElementsInTable(PluginGrcmanagerSecurityIncident::getTable());

        $steps = $this->synchronize(MockTrendVisionOne::READER, 2);

        self::assertSame('', $steps['endpoints']['error']);
        self::assertSame(5, $steps['endpoints']['items']);
        // L'alerte d'il y a 40 jours précède la première lecture (30 jours).
        self::assertSame(3, $steps['alerts']['new']);
        self::assertSame($incidents, countElementsInTable(PluginGrcmanagerSecurityIncident::getTable()));
        self::assertSame(1, countElementsInTable(TrendVisionOneAlert::AGENTS_TABLE, [
            'computers_id' => $byName, 'agent_guid' => MockTrendVisionOne::guid(1),
        ]));
        self::assertSame(1, countElementsInTable(TrendVisionOneAlert::AGENTS_TABLE, [
            'computers_id' => $bySerial, 'serial' => 'TVFICT02', 'sensor_status' => 'enabled',
        ]));
        // Ordinateur de l'alerte retrouvé par l'identifiant du poste, sous un autre nom.
        self::assertSame($bySerial, (int) $this->proposal(2)->fields['computers_id']);
        $data = json_decode((string) $this->proposal(1)->fields['data'], true);
        self::assertStringStartsWith(MockTrendVisionOne::CONSOLE, $data['console_url'] ?? '');
        self::assertSame('T1548.002 T1112', $data['technique'] ?? '');
        // Lien piégé : pas gardé.
        $data = json_decode((string) $this->proposal(3)->fields['data'], true);
        self::assertSame('', $data['console_url'] ?? 'absent');

        // Deuxième passage : reprise avec marge, rien de nouveau.
        $since = TrendVisionOneConfig::alertsFrom();
        $threeDaysAgo = (int) strtotime((string) $_SESSION['glpi_currenttime']) - 3 * DAY_TIMESTAMP;
        self::assertSame($threeDaysAgo - TrendVisionOneConfig::OVERLAP, strtotime($since));
        $steps = $this->synchronize(MockTrendVisionOne::READER);
        self::assertSame(1, $steps['alerts']['items']);
        self::assertSame(0, $steps['alerts']['new']);
        // Relu depuis bien plus tôt : seule l'alerte plus ancienne est nouvelle.
        TrendVisionOneConfig::setAlertsSince('2000-01-01T00:00:00Z');
        self::assertSame(1, $this->synchronize(MockTrendVisionOne::READER)['alerts']['new']);
        self::assertSame(4, countElementsInTable(TrendVisionOneAlert::getTable()));
        self::assertSame(5, countElementsInTable(TrendVisionOneAlert::AGENTS_TABLE));
    }

    public function testImportCreatesOneIncidentLinkedToTheComputerAndNeverTwice(): void
    {
        $computerId = (int) $this->computer('POSTE-TV-01')->getID();
        $this->synchronize(MockTrendVisionOne::READER);
        $id = (int) $this->proposal(1)->getID();

        $result = TrendVisionOneAlert::importProposals([$id]);
        self::assertCount(1, $result['created']);
        self::assertSame(1, countElementsInTable(PluginGrcmanagerSecurityIncident_Item::getTable(), [
            'plugin_grcmanager_securityincidents_id' => $result['created'][0],
            'itemtype' => Computer::class,
            'items_id' => $computerId,
        ]));
        self::assertSame(1, countElementsInTable(
            SecurityIncidentEdrImport::getAlertsTable(),
            ['alert_id' => 'WB-1918-20260601-00001']
        ));
        self::assertSame([], TrendVisionOneAlert::importProposals([$id])['created']);
        self::assertSame(1, TrendVisionOneAlert::ignoreProposals([(int) $this->proposal(3)->getID()]));
        self::assertSame(1, countElementsInTable(
            TrendVisionOneAlert::getTable(),
            ['status' => TrendVisionOneAlert::STATUS_PENDING]
        ));
    }

    public function testCoverageCountsRecentProtectionsAndDisabledSensors(): void
    {
        $first = $this->computer('POSTE-TV-01');
        $server = $this->computer('SRV-TV-03');
        $old = $this->computer('POSTE-ANCIEN-04');
        $this->saveKey();
        self::assertNull(TrendVisionOneAlert::coverage(), 'rien lu : pas de couverture');
        $this->synchronize(MockTrendVisionOne::READER);

        $coverage = TrendVisionOneAlert::coverage();
        self::assertNotNull($coverage);
        self::assertSame(5, $coverage['agents']);
        self::assertSame(4, $coverage['active']);
        self::assertSame(1, $coverage['inactive']);
        self::assertSame(2, $coverage['covered']);
        self::assertSame(1, $coverage['sensor_off']);
        self::assertSame($coverage, TrendVisionOneFeature::controlEvidence('A.8.16'));
        self::assertNull(TrendVisionOneFeature::controlEvidence('A.5.1'));

        // Alerte en attente, capteur arrêté, poste plus vu.
        self::assertSame('critical', TrendVisionOneFeature::edr($first)['status'] ?? '');
        self::assertSame('warning', TrendVisionOneFeature::edr($server)['status'] ?? '');
        self::assertSame('warning', TrendVisionOneFeature::edr($old)['status'] ?? '');
    }

    public function testErrorsAreNotBlockingAndRateLimitKeepsWhatWasRead(): void
    {
        // Inventaire refusé : les alertes sont lues, et la couverture ne montre pas un faux 0 %.
        $this->saveKey();
        $steps = $this->synchronize(MockTrendVisionOne::NO_ENDPOINTS);
        self::assertSame(TrendVisionOneClient::ERROR_FORBIDDEN, $steps['endpoints']['error']);
        self::assertSame(3, $steps['alerts']['new']);
        self::assertNull(TrendVisionOneAlert::coverage());

        $this->synchronize(MockTrendVisionOne::READER);
        // 429 à la deuxième page des postes : rien n'est retiré, les alertes attendent.
        $steps = $this->synchronize(MockTrendVisionOne::RATE_LIMIT, 2);
        self::assertSame(TrendVisionOneClient::ERROR_RATE_LIMITED, $steps['endpoints']['error']);
        self::assertSame(TrendVisionOneAlert::SKIPPED, $steps['alerts']['error']);
        self::assertSame(5, countElementsInTable(TrendVisionOneAlert::AGENTS_TABLE));
        self::assertNotNull(TrendVisionOneConfig::lastRun());
    }

    public function testSettingsKeepTheKeyEncryptedAndResetTheReadingWhenTheRegionChanges(): void
    {
        global $DB;

        $changes = TrendVisionOneConfig::save(true, 'JP', self::KEY . "\n", false, 0, '45');
        self::assertArrayHasKey(TrendVisionOneConfig::API_KEY, $changes);
        self::assertStringNotContainsString(self::KEY, (string) json_encode($changes));
        self::assertTrue(TrendVisionOneConfig::isEnabled());
        self::assertSame('jp', TrendVisionOneConfig::region());
        self::assertSame(self::KEY, TrendVisionOneConfig::apiKey());
        self::assertSame(45, TrendVisionOneConfig::timeout());
        $stored = $DB->request([
            'SELECT' => ['value'],
            'FROM'   => 'glpi_configs',
            'WHERE'  => ['context' => TrendVisionOneConfig::CONTEXT, 'name' => TrendVisionOneConfig::API_KEY],
        ])->current();
        self::assertStringNotContainsString(self::KEY, (string) ($stored['value'] ?? self::KEY));

        TrendVisionOneConfig::saveChecks(['endpoints' => 'forbidden', 'alerts' => ''], '2026-01-01 10:00:00');
        $rows = array_column(TrendVisionOneConfig::checks()['rows'], 'status', 'key');
        self::assertSame(EdrPrerequisites::CHECK_PERMISSION, $rows['endpoints']);
        self::assertSame(EdrPrerequisites::CHECK_OK, $rows['alerts']);
        TrendVisionOneConfig::setAlertsSince('2026-01-01T00:00:00Z');

        // Clé vide et région inconnue : rien ne change.
        TrendVisionOneConfig::save(true, 'mars', '', false, 0, '45');
        self::assertSame(self::KEY, TrendVisionOneConfig::apiKey());
        self::assertSame('jp', TrendVisionOneConfig::region());
        self::assertSame('2026-01-01 10:00:00', TrendVisionOneConfig::checks()['date']);
        // Autre région : vérification et date de reprise oubliées.
        TrendVisionOneConfig::save(true, 'eu', self::KEY, false, 0, '45');
        self::assertSame('', TrendVisionOneConfig::checks()['date']);
        self::assertNotSame('2025-12-31T23:50:00Z', TrendVisionOneConfig::alertsFrom());
        // Clé effacée : connecteur désactivé.
        TrendVisionOneConfig::save(true, 'eu', '', true, 0, '45');
        self::assertFalse(TrendVisionOneConfig::isConfigured());
        self::assertFalse(TrendVisionOneConfig::isEnabled());
    }
}
