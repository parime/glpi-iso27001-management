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
use GlpiPlugin\Grcmanager\EndpointVulnerability;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\SentinelOneAlert;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneClient;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConnections;
use GlpiPlugin\Grcmanager\Tests\Mock\MockSentinelOne;
use GLPIKey;

/**
 * Issue #1797 : plusieurs connexions SentinelOne (une par site), contre la fausse console en
 * mémoire. Chaque site garde ses lignes, une connexion en échec n'arrête pas les autres, la clé est
 * chiffrée, l'ancienne configuration devient la première connexion, filtre des vulnérabilités par
 * site. Assertions sur des nombres et des codes, jamais sur des textes traduits.
 */
final class SentinelOneMultiSiteTest extends GrcmanagerIntegrationTestCase
{
    private const BASE = 'https://console.example.test';
    private const BASE2 = 'https://agence.example.test';
    private const SECRET = 'phpu-1797-cle-secrete';

    /** @var array<string, string> jeton de la fausse console par nom de connexion */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        foreach (
            [
                SentinelOneAlert::getTable(), SentinelOneAlert::AGENTS_TABLE, SentinelOneAlert::VULNERABILITIES_TABLE,
                EndpointVulnerability::TABLE, SentinelOneConnections::TABLE,
            ] as $table
        ) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        $DB->delete(SecurityIncidentEdrImport::getAlertsTable(), [
            'OR' => [
                ['alert_id' => ['LIKE', '195000000000000%']], ['alert_id' => ['LIKE', '196000000000000%']],
                ['alert_id' => ['LIKE', '295000000000000%']],
            ],
        ]);
        \Config::setConfigurationValues(SentinelOneConfig::CONTEXT, [
            SentinelOneConfig::LAST_RUN_KEY     => '',
            SentinelOneConfig::MIN_SEVERITY_KEY => '',
        ]);
    }

    private function connection(
        string $name,
        string $url,
        string $mockToken,
        int $entityId = 0,
        bool $active = true
    ): int {
        $this->tokens[$name] = $mockToken;

        return SentinelOneConnections::save(0, $name, $url, 'stored-' . $name, false, $entityId, $active)['id'];
    }

    /** Client de chaque connexion vers la fausse console, avec le jeton choisi pour elle. */
    private function clients(): \Closure
    {
        $mock = new MockSentinelOne();

        return function (array $connection) use ($mock): SentinelOneClient {
            $token = $this->tokens[$connection['name']] ?? 'refused';
            if ($token === 'exception') {
                throw new \RuntimeException('panne simulée https://secret.example.test');
            }

            return new SentinelOneClient(
                SentinelOneConnections::url($connection),
                $token,
                static function (string $url, array $headers) use ($mock): array {
                    $parts = parse_url($url);
                    $query = [];
                    parse_str((string) ($parts['query'] ?? ''), $query);

                    return $mock->handle('GET', (string) $parts['path'], array_map('strval', $query), $headers);
                }
            );
        };
    }

    private function rowsOf(string $table, int $connection): int
    {
        return countElementsInTable($table, [SentinelOneConnections::FIELD => $connection]);
    }

    public function testEachSiteKeepsItsRowsAndAFailingSiteDoesNotStopTheOthers(): void
    {
        $head = $this->connection('Site Paris', self::BASE, MockSentinelOne::VIEWER_TOKEN);
        $branch = $this->connection('Agence', self::BASE2, MockSentinelOne::SITE2_TOKEN);
        $refused = $this->connection('Refusé', 'https://refuse.example.test', 'refused');
        $broken = $this->connection('En panne', 'https://panne.example.test', 'exception');
        $off = $this->connection('Arrêté', 'https://arret.example.test', MockSentinelOne::VIEWER_TOKEN, 0, false);

        $runs = SentinelOneAlert::synchronizeAll($this->clients());

        // La connexion désactivée n'est pas lue ; les autres le sont toutes, dans l'ordre des noms.
        self::assertArrayNotHasKey($off, $runs);
        self::assertSame([$branch, $broken, $refused, $head], array_keys($runs));
        self::assertSame(SentinelOneClient::ERROR_UNAUTHORIZED, $runs[$refused]['steps']['agents']['error']);
        self::assertSame(SentinelOneClient::ERROR_STATUS, $runs[$broken]['steps']['agents']['error']);
        self::assertSame([''], array_values(array_unique(array_column($runs[$head]['steps'], 'error'))));
        self::assertSame([''], array_values(array_unique(array_column($runs[$branch]['steps'], 'error'))));

        // Chaque site garde ses agents, vulnérabilités et propositions.
        self::assertSame(4, $this->rowsOf(SentinelOneAlert::AGENTS_TABLE, $head));
        self::assertSame(2, $this->rowsOf(SentinelOneAlert::AGENTS_TABLE, $branch));
        self::assertSame(7, $this->rowsOf(SentinelOneAlert::VULNERABILITIES_TABLE, $head));
        self::assertSame(2, $this->rowsOf(SentinelOneAlert::VULNERABILITIES_TABLE, $branch));
        self::assertSame(7, $this->rowsOf(SentinelOneAlert::getTable(), $head));
        self::assertSame(1, $this->rowsOf(SentinelOneAlert::getTable(), $branch));

        // État et date de la dernière lecture de chaque connexion ; le message d'exception n'est pas gardé.
        $views = [];
        foreach (SentinelOneConnections::all() as $row) {
            $views[$row['id']] = SentinelOneConnections::view($row);
        }
        self::assertSame('ok', $views[$head]['last_status']);
        self::assertSame('ok', $views[$branch]['last_status']);
        self::assertSame('error', $views[$refused]['last_status']);
        self::assertSame('error', $views[$broken]['last_status']);
        self::assertSame('never', $views[$off]['last_status']);
        self::assertStringNotContainsString('secret.example.test', (string) json_encode($views));
        // Bilan global : les éléments des deux sites lus sont additionnés.
        $global = SentinelOneConfig::lastRun();
        self::assertNotNull($global);
        self::assertSame(6, $global['steps']['agents']['items']);

        // Le second site ne voit plus rien : seules ses lignes disparaissent, celles du siège restent.
        $this->tokens['Agence'] = MockSentinelOne::EMPTY_TOKEN;
        SentinelOneAlert::synchronizeAll($this->clients());
        self::assertSame(0, $this->rowsOf(SentinelOneAlert::AGENTS_TABLE, $branch));
        self::assertSame(0, $this->rowsOf(SentinelOneAlert::VULNERABILITIES_TABLE, $branch));
        self::assertSame(4, $this->rowsOf(SentinelOneAlert::AGENTS_TABLE, $head));
        self::assertSame(7, $this->rowsOf(SentinelOneAlert::VULNERABILITIES_TABLE, $head));
    }

    public function testUnmatchedAlertsTakeTheEntityOfTheirConnection(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPU-1797 site A ' . random_int(1000, 9999));
        $entityB = $this->createTestEntity(0, 'PHPU-1797 site B ' . random_int(1000, 9999));
        $head = $this->connection('Site Paris', self::BASE, MockSentinelOne::VIEWER_TOKEN, $entityA);
        $branch = $this->connection('Agence', self::BASE2, MockSentinelOne::SITE2_TOKEN, $entityB);

        SentinelOneAlert::synchronizeAll($this->clients());

        // Sans ordinateur reconnu, chaque proposition prend l'entité de sa connexion.
        foreach ([$head => $entityA, $branch => $entityB] as $connection => $entity) {
            $unmatched = [SentinelOneConnections::FIELD => $connection, 'computers_id' => 0];
            self::assertGreaterThan(0, countElementsInTable(SentinelOneAlert::getTable(), $unmatched));
            self::assertSame(0, countElementsInTable(
                SentinelOneAlert::getTable(),
                $unmatched + ['NOT' => ['entities_id' => $entity]]
            ));
        }
    }

    public function testTheKeyIsEncryptedAndNeverShown(): void
    {
        $id = SentinelOneConnections::save(0, '', self::BASE, self::SECRET, false, 0, true)['id'];
        $row = SentinelOneConnections::find($id);
        self::assertNotNull($row);
        // Nom vide : celui de l'hôte de la console.
        self::assertSame('console.example.test', $row['name']);
        self::assertNotSame(self::SECRET, $row['api_token']);
        self::assertSame(self::SECRET, (string) (new GLPIKey())->decrypt($row['api_token']));
        self::assertSame(self::SECRET, SentinelOneConnections::token($row));

        $encoded = (string) json_encode(SentinelOneAlert::configData());
        self::assertStringNotContainsString(self::SECRET, $encoded);
        self::assertStringNotContainsString($row['api_token'], $encoded);

        // Clé vide : gardée. Case d'effacement : effacée, et la connexion n'est plus prête.
        $saved = SentinelOneConnections::save($id, 'Site Paris', self::BASE, '', false, 0, true);
        self::assertSame([], array_intersect_key($saved['changes'], ['api_token' => 0]));
        self::assertTrue(SentinelOneConnections::isConfigured((array) SentinelOneConnections::find($id)));
        $saved = SentinelOneConnections::save($id, 'Site Paris', self::BASE, '', true, 0, true);
        self::assertSame('changed', $saved['changes']['api_token']);
        self::assertFalse(SentinelOneConnections::isConfigured((array) SentinelOneConnections::find($id)));
        self::assertFalse(SentinelOneConfig::isEnabled());

        // Adresse refusée (HTTP sans autorisation) : non enregistrée, connexion désactivée.
        \GlpiPlugin\Grcmanager\Compat\Http::setAllowPrivateNetworks(false);
        $refused = SentinelOneConnections::save(0, 'HTTP', 'http://console.example.test', self::SECRET, false, 0, true);
        self::assertFalse($refused['url_ok']);
        self::assertSame(0, ((array) SentinelOneConnections::find($refused['id']))['is_active']);

        // Suppression : la connexion et ses lignes lues disparaissent.
        self::assertTrue(SentinelOneConnections::delete($id));
        self::assertNull(SentinelOneConnections::find($id));
        self::assertFalse(SentinelOneConnections::delete($id));
    }

    public function testTheFormerSingleConfigurationBecomesTheFirstConnection(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPU-1797 reprise ' . random_int(1000, 9999));
        \Config::setConfigurationValues(SentinelOneConfig::CONTEXT, [
            SentinelOneConfig::ENABLED_KEY       => '1',
            SentinelOneConfig::URL_KEY           => self::BASE,
            // Configuration sécurisée : GLPI chiffre le jeton à l'enregistrement, comme la page d'avant.
            SentinelOneConfig::TOKEN_KEY         => self::SECRET,
            SentinelOneConfig::ENTITY_KEY        => (string) $entity,
            SentinelOneConfig::THREATS_SINCE_KEY => '2026-01-10T00:00:00.000Z',
            SentinelOneConfig::ALERTS_SINCE_KEY  => '2026-01-11T00:00:00.000Z',
            SentinelOneConfig::CHECKS_KEY        => '',
        ]);
        $DB->insert(SentinelOneAlert::AGENTS_TABLE, ['agent_id' => 'phpu-1797-agent', 'computer_name' => 'PHPU-1797']);

        $id = SentinelOneConnections::migrateLegacy();
        self::assertGreaterThan(0, $id);
        $row = SentinelOneConnections::find($id);
        self::assertNotNull($row);
        self::assertSame('console.example.test', $row['name']);
        self::assertSame(self::BASE, $row['url']);
        self::assertSame(self::SECRET, SentinelOneConnections::token($row));
        self::assertSame($entity, $row['entities_id']);
        self::assertSame(1, $row['is_active']);
        self::assertSame('2026-01-10T00:00:00.000Z', SentinelOneConnections::since($row, 'threats'));
        self::assertSame('2026-01-11T00:00:00.000Z', SentinelOneConnections::since($row, 'alerts'));
        // Les lignes déjà lues lui sont rattachées ; l'ancien jeton n'est plus gardé qu'à un endroit.
        self::assertSame(1, countElementsInTable(SentinelOneAlert::AGENTS_TABLE, [
            'agent_id' => 'phpu-1797-agent', SentinelOneConnections::FIELD => $id,
        ]));
        $legacy = \Config::getConfigurationValues(SentinelOneConfig::CONTEXT, [
            SentinelOneConfig::URL_KEY, SentinelOneConfig::TOKEN_KEY,
        ]);
        self::assertSame('', (string) ($legacy[SentinelOneConfig::TOKEN_KEY] ?? ''));
        self::assertSame('', (string) ($legacy[SentinelOneConfig::URL_KEY] ?? ''));
        self::assertTrue(SentinelOneConfig::isEnabled());

        // Rejouée : rien de plus.
        self::assertSame(0, SentinelOneConnections::migrateLegacy());
        self::assertSame(1, countElementsInTable(SentinelOneConnections::TABLE));
    }

    public function testVulnerabilitiesCanBeFilteredBySite(): void
    {
        $suffix = (string) random_int(1000, 9999);
        $headComputer = (int) (new Computer())->add([
            'name' => 'PC-COMPTA-' . $suffix, 'serial' => 'SN-FICTIF-0001', 'entities_id' => 0,
        ]);
        $branchComputer = (int) (new Computer())->add([
            'name' => 'PC-AGENCE-' . $suffix, 'serial' => 'SN-FICTIF-AG-01', 'entities_id' => 0,
        ]);
        $head = $this->connection('Site Paris', self::BASE, MockSentinelOne::VIEWER_TOKEN);
        $branch = $this->connection('Agence', self::BASE2, MockSentinelOne::SITE2_TOKEN);
        SentinelOneAlert::synchronizeAll($this->clients());

        $computers = static fn (?array $data): array => array_values(array_unique(
            array_column($data['rows'] ?? [], 'computers_id')
        ));
        $all = EndpointVulnerability::pageData(false, false, []);
        self::assertNotNull($all);
        self::assertSame([$branch => 'Agence', $head => 'Site Paris'], $all['sites']);
        self::assertSame(0, $all['site']);
        self::assertContains($headComputer, $computers($all));
        self::assertContains($branchComputer, $computers($all));

        $onlyBranch = EndpointVulnerability::pageData(false, false, [], null, $branch);
        self::assertSame($branch, $onlyBranch['site'] ?? 0);
        self::assertSame([$branchComputer], $computers($onlyBranch));
        self::assertSame(2, $onlyBranch['summary']['open']);

        $onlyHead = EndpointVulnerability::pageData(false, false, [], null, $head);
        self::assertNotContains($branchComputer, $computers($onlyHead));
        self::assertContains($headComputer, $computers($onlyHead));

        // Site inconnu : tous les sites.
        self::assertSame(0, EndpointVulnerability::pageData(false, false, [], null, 999999)['site'] ?? -1);
    }
}
