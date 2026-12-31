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

use Appliance;
use GlpiPlugin\Grcmanager\DependencyTrack;
use GlpiPlugin\Grcmanager\Feature\DependencyTrackFeature;
use GlpiPlugin\Grcmanager\Install\DependencyTrackTables as Tables;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackClient;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackConfig;
use GlpiPlugin\Grcmanager\Tests\Mock\MockDependencyTrack;
use Ticket;

/**
 * Issue #1442 : connecteur Dependency-Track contre le faux serveur, qui rend les réponses réelles
 * (anonymisées) d'un serveur 4.14.8 du laboratoire. Lecture seule, rattachement sur clic, constats
 * dans l'onglet et le parc, ticket sur clic, droits. Assertions sur des nombres et des codes,
 * jamais sur des textes traduits.
 */
final class DependencyTrackConnectorTest extends GrcmanagerIntegrationTestCase
{
    private MockDependencyTrack $mock;

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        foreach ([Tables::PROJECTS, Tables::FINDINGS, Tables::VIOLATIONS] as $table) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        $this->mock = new MockDependencyTrack();
    }

    private function client(string $key = MockDependencyTrack::KEY): DependencyTrackClient
    {
        return new DependencyTrackClient(
            MockDependencyTrack::BASE,
            $key,
            fn (string $method, string $url, array $headers): array => $this->mock->handle($method, $url, $headers)
        );
    }

    private function projectId(string $uuid): int
    {
        global $DB;

        return (int) ($DB->request(['SELECT' => ['id'], 'FROM' => Tables::PROJECTS, 'WHERE' => ['uuid' => $uuid]])
            ->current()['id'] ?? 0);
    }

    private function findingId(string $vulnId): int
    {
        global $DB;

        $row = $DB->request(['FROM' => Tables::FINDINGS, 'WHERE' => ['vuln_id' => $vulnId]])->current();

        return (int) ($row['id'] ?? 0);
    }

    private function appliance(string $name): Appliance
    {
        $appliance = new Appliance();
        $appliance->getFromDB((int) $appliance->add(['name' => $name, 'entities_id' => 0]));

        return $appliance;
    }

    public function testSynchronizationReadsProjectsFindingsAndViolationsWithGetOnly(): void
    {
        $steps = DependencyTrack::synchronize($this->client());

        self::assertSame('', $steps['error']);
        self::assertSame(3, $steps['projects']);
        self::assertSame(13, $steps['findings']);
        self::assertSame(4, $steps['violations']);
        self::assertSame(3, countElementsInTable(Tables::PROJECTS));
        self::assertSame(1, countElementsInTable(Tables::FINDINGS, [
            'vuln_id' => 'GHSA-2gwj-7jmv-h26r', 'cve_id' => 'CVE-2022-28346', 'analysis_state' => 'EXPLOITABLE',
        ]));
        self::assertSame(2, countElementsInTable(Tables::FINDINGS, ['is_suppressed' => 1]));
        self::assertSame(1, countElementsInTable(Tables::VIOLATIONS, [
            'type' => 'LICENSE', 'violation_state' => 'WARN',
        ]));
        self::assertSame(['GET'], array_values(array_unique(array_column($this->mock->calls, 'method'))));
        self::assertSame('', DependencyTrackConfig::lastRun()['steps']['error'] ?? 'absent');
    }

    public function testSecondReadUpdatesWithoutDuplicatesKeepsTheTicketAndDropsVanishedProjects(): void
    {
        global $DB;

        DependencyTrack::synchronize($this->client());
        $finding = $this->findingId('GHSA-2gwj-7jmv-h26r');
        $DB->update(Tables::FINDINGS, ['tickets_id' => 4242], ['id' => $finding]);
        $DB->insert(Tables::PROJECTS, ['uuid' => '00000000-0000-4000-8000-000000000999', 'name' => 'Projet disparu']);

        DependencyTrack::synchronize($this->client());

        self::assertSame(13, countElementsInTable(Tables::FINDINGS));
        self::assertSame(1, countElementsInTable(Tables::FINDINGS, ['id' => $finding, 'tickets_id' => 4242]));
        self::assertSame(3, countElementsInTable(Tables::PROJECTS));
    }

    public function testAFailedReadKeepsThePreviousFindings(): void
    {
        DependencyTrack::synchronize($this->client());
        $this->mock->failures['/api/v1/finding/project/' . MockDependencyTrack::PORTAIL] = 503;

        $steps = DependencyTrack::synchronize($this->client());

        self::assertSame(DependencyTrackClient::ERROR_UNAVAILABLE, $steps['error']);
        self::assertSame(10, countElementsInTable(Tables::FINDINGS, [
            'plugin_grcmanager_dependencytrackprojects_id' => $this->projectId(MockDependencyTrack::PORTAIL),
        ]));
        self::assertSame(1, countElementsInTable(Tables::PROJECTS, [
            'findings_error' => DependencyTrackClient::ERROR_UNAVAILABLE,
        ]));
    }

    public function testWrongKeyStopsTheReadAndStoresNothing(): void
    {
        $steps = DependencyTrack::synchronize($this->client('odt_mauvaise'));

        self::assertSame(DependencyTrackClient::ERROR_UNAUTHORIZED, $steps['error']);
        self::assertSame(0, countElementsInTable(Tables::PROJECTS));
    }

    public function testLinkedProjectShowsInTheApplicationTabTheParkAndTheEvidence(): void
    {
        DependencyTrack::synchronize($this->client());
        $appliance = $this->appliance('portail-demo');

        $before = DependencyTrack::applicationData($appliance);
        self::assertNotNull($before);
        self::assertSame([], $before['projects']);
        // Le projet du même nom que l'application est proposé, rien n'est rattaché tout seul.
        self::assertSame($this->projectId(MockDependencyTrack::PORTAIL), $before['suggested']);

        DependencyTrack::link($this->projectId(MockDependencyTrack::PORTAIL), (int) $appliance->getID());
        $data = DependencyTrack::applicationData($appliance);
        self::assertCount(1, $data['projects']);
        self::assertCount(10, $data['findings']);
        // Ouverts d'abord : l'exploitable critique en tête.
        self::assertSame('EXPLOITABLE', $data['findings'][0]['analysis_state']);
        $rules = array_column($data['rules'], 'count', 'state');
        self::assertSame(['FAIL' => 2, 'WARN' => 1], $rules);

        $park = DependencyTrack::parkData();
        self::assertNotNull($park);
        // Ouverts : non supprimés, ni faux positif, ni non affecté, ni résolu.
        self::assertSame(7, $park['total']);
        self::assertSame(5, $park['unanalysed']);
        self::assertSame(2, $park['unlinked']);

        $evidence = DependencyTrackFeature::controlEvidence('A.8.28');
        self::assertNotNull($evidence);
        self::assertSame(1, $evidence['applications']);
        self::assertSame(3, $evidence['projects']);
        self::assertSame(2, $evidence['fail']);
        self::assertNotNull(DependencyTrackFeature::controlEvidence('A.8.30'));
        self::assertNull(DependencyTrackFeature::controlEvidence('A.5.1'));
    }

    public function testSevereFindingsFeedTheRiskIndicatorAndTheDashboardCard(): void
    {
        $source = DependencyTrackFeature::riskIndicatorSources()['dependencytrack_severe'];
        $measure = static fn (array $perimeter): ?float => ($source['compute'])($perimeter);
        self::assertSame([], DependencyTrackFeature::dashboardCards(), 'aucun projet lu : pas de carte');
        self::assertNull($measure([0]));

        DependencyTrack::synchronize($this->client());
        self::assertNull($measure([0]), 'aucun projet rattaché : non mesurable, pas zéro');
        self::assertSame(0, DependencyTrack::severeFindingsCard()['number']);
        $appliance = $this->appliance('portail-demo');
        DependencyTrack::link($this->projectId(MockDependencyTrack::PORTAIL), (int) $appliance->getID());

        $expected = DependencyTrackFeature::controlEvidence('A.8.28')['critical'] ?? 0;
        self::assertGreaterThan(0, $expected);
        self::assertLessThan(7, $expected, 'les constats moyens ou faibles ne comptent pas');
        self::assertSame((float) $expected, $measure([0]));
        self::assertNull($measure([]));
        self::assertNull($measure([999999]), 'application hors du périmètre');
        self::assertArrayHasKey('grcmanager_dependencytrack_severe', DependencyTrackFeature::dashboardCards());
        $card = DependencyTrack::severeFindingsCard();
        self::assertSame($expected, $card['number']);
        self::assertStringContainsString('#grc-dependency-track', $card['url']);

        // Sans le droit : la carte d'un tableau de bord partagé ne montre rien.
        $saved = $_SESSION['glpiactiveprofile'][SectionRights::ASSET];
        try {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = 0;
            $hidden = DependencyTrack::severeFindingsCard();
            self::assertSame(0, $hidden['number']);
            self::assertSame('', $hidden['url']);
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = $saved;
        }

        self::assertTrue($appliance->delete(['id' => $appliance->getID()]));
        self::assertNull($measure([0]), 'application à la corbeille');
    }

    public function testTicketIsCreatedOnlyOnRequestAndOnlyOnce(): void
    {
        DependencyTrack::synchronize($this->client());
        $appliance = $this->appliance('portail-demo');
        DependencyTrack::link($this->projectId(MockDependencyTrack::PORTAIL), (int) $appliance->getID());
        $tickets = countElementsInTable(Ticket::getTable());
        self::assertSame($tickets, countElementsInTable(Ticket::getTable()), 'aucun ticket sans clic');

        $finding = $this->findingId('GHSA-2gwj-7jmv-h26r');
        $ticketId = DependencyTrack::createTicket($finding);

        self::assertGreaterThan(0, $ticketId);
        self::assertSame($ticketId, DependencyTrack::createTicket($finding));
        self::assertSame($tickets + 1, countElementsInTable(Ticket::getTable()));
        self::assertSame(1, countElementsInTable('glpi_items_tickets', [
            'tickets_id' => $ticketId, 'itemtype' => Appliance::class, 'items_id' => (int) $appliance->getID(),
        ]));
    }

    public function testProfileWithoutRightsCreatesNothing(): void
    {
        DependencyTrack::synchronize($this->client());
        $appliance = $this->appliance('portail-demo');
        DependencyTrack::link($this->projectId(MockDependencyTrack::PORTAIL), (int) $appliance->getID());
        $finding = $this->findingId('GHSA-2gwj-7jmv-h26r');
        $tickets = countElementsInTable(Ticket::getTable());
        $saved = $_SESSION['glpiactiveprofile'][SectionRights::ASSET];
        try {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
            self::assertFalse(DependencyTrack::canManage());
            self::assertSame(0, DependencyTrack::createTicket($finding));
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = 0;
            self::assertNull(DependencyTrack::applicationData($appliance));
            self::assertNull(DependencyTrack::parkData());
            self::assertNull(DependencyTrackFeature::controlEvidence('A.8.28'));
            self::assertSame(0, DependencyTrack::createTicket($finding));
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = $saved;
        }
        self::assertSame($tickets, countElementsInTable(Ticket::getTable()));
    }

    public function testSettingsKeepTheKeyEncryptedAndRefuseHttpOutsideALaboratory(): void
    {
        $key = MockDependencyTrack::KEY;
        $result = DependencyTrackConfig::save(false, 'http://dtrack.example.test', $key, false, false, '20');
        self::assertSame(['url'], $result['invalid']);
        self::assertFalse(DependencyTrackConfig::isConfigured());
        self::assertFalse(DependencyTrackConfig::hasApiKey(), 'clé d\'une adresse refusée : pas gardée');

        $result = DependencyTrackConfig::save(true, 'https://dtrack.example.test/api/', $key, false, false, '20');
        self::assertSame([], $result['invalid']);
        self::assertSame('https://dtrack.example.test', DependencyTrackConfig::url());
        self::assertTrue(DependencyTrackConfig::isEnabled());
        self::assertSame(MockDependencyTrack::KEY, DependencyTrackConfig::apiKey());
        global $DB;
        $stored = $DB->request([
            'SELECT' => ['value'],
            'FROM'   => 'glpi_configs',
            'WHERE'  => ['context' => DependencyTrackConfig::CONTEXT, 'name' => DependencyTrackConfig::API_KEY],
        ])->current();
        self::assertNotSame(MockDependencyTrack::KEY, (string) ($stored['value'] ?? ''));
        self::assertNotContains(MockDependencyTrack::KEY, $result['changes']);

        DependencyTrackConfig::save(true, 'http://10.0.0.5:8080', $key, false, true, '20');
        self::assertSame('http://10.0.0.5:8080', DependencyTrackConfig::url());
        self::assertTrue(DependencyTrackConfig::isConfigured());
    }
}
