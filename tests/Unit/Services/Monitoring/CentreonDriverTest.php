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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Monitoring;

use GlpiPlugin\Grcmanager\Services\Monitoring\CentreonDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\MonitoringDriver;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixClient;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixRules;
use GlpiPlugin\Grcmanager\Tests\Mock\MockCentreon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1969 : pilote Centreon contre le faux serveur écrit d'après la spécification OpenAPI
 * officielle (MockCentreon), en mémoire, sans appel réseau. Assertions sur des codes et des nombres,
 * jamais sur des textes traduits.
 */
final class CentreonDriverTest extends TestCase
{
    private const URL = 'https://centreon.example.test/centreon';
    private const NOW = 1_800_000_000;

    /**
     * @var list<array{method: string, url: string, path: string, query: array<mixed>,
     *     headers: array<string, string>}>
     */
    private array $calls = [];

    private function driver(string $token = MockCentreon::VIEWER_TOKEN, ?MockCentreon $server = null): CentreonDriver
    {
        $server ??= new MockCentreon(self::NOW);

        return new CentreonDriver(
            self::URL,
            $token,
            function (string $method, string $url, array $headers, ?string $body) use ($server): array {
                $this->assertNull($body);
                $path = (string) parse_url($url, PHP_URL_PATH);
                $query = (string) parse_url($url, PHP_URL_QUERY);
                $params = [];
                parse_str($query, $params);
                $this->calls[] = [
                    'method' => $method, 'url' => $url, 'path' => $path, 'query' => $params, 'headers' => $headers,
                ];

                return $server->handle($method, $path, $query, $headers);
            }
        );
    }

    /**
     * @param array<mixed>|string $body
     */
    private static function answering(int $status, array|string $body, string $error = ''): CentreonDriver
    {
        return new CentreonDriver(self::URL, MockCentreon::VIEWER_TOKEN, static fn (): array => [
            'status' => $status, 'body' => is_string($body) ? $body : (string) json_encode($body),
            'retry_after' => 0, 'error' => $error,
        ]);
    }

    public function testFetchReadsHosts(): void
    {
        $fetch = $this->driver()->fetch(30, self::NOW);

        $this->assertSame('', $fetch['error']);
        $this->assertTrue($fetch['complete']);
        $this->assertFalse($fetch['truncated']);
        $this->assertSame(MockCentreon::VERSION, $fetch['version']);
        $this->assertFalse($fetch['sla_supported']);
        $this->assertSame([], $fetch['services']);
        $this->assertArrayNotHasKey('availability', $fetch);

        $hosts = array_column($fetch['hosts'], null, 'hostid');
        // L'hôte interne « _Module_Meta » n'est pas un équipement.
        $this->assertSame([11, 12, 13, 14, 15, 16], array_keys($hosts));
        $this->assertSame('srv-web01', $hosts['11']['name']);
        $this->assertSame(['192.0.2.11'], $hosts['11']['ips']);
        $this->assertSame([], $hosts['11']['dns']);
        // Une adresse qui est un nom sert au rapprochement par le nom.
        $this->assertSame([], $hosts['12']['ips']);
        $this->assertSame(['srv-db01.example.test'], $hosts['12']['dns']);

        $status = static fn (string $id): string
            => ZabbixRules::status(true, $hosts[$id]['monitored'], $hosts[$id]['availability']);
        $this->assertSame(ZabbixRules::STATUS_UNAVAILABLE, $status('11'), 'DOWN confirmé');
        $this->assertSame(ZabbixRules::STATUS_MONITORED, $status('13'), 'UNREACHABLE n\'est pas DOWN');
        $this->assertSame(ZabbixRules::STATUS_MONITORED, $status('15'), 'DOWN pas encore confirmé (SOFT)');
        $this->assertTrue($hosts['14']['pending']);
        $this->assertFalse($hosts['16']['pending']);
    }

    public function testMaintenances(): void
    {
        $hosts = array_column($this->driver()->fetch(30, self::NOW)['hosts'], null, 'hostid');

        $this->assertTrue($hosts['12']['maintenance']);
        $this->assertSame(self::NOW - 1800, $hosts['12']['maintenance_from']);
        $this->assertSame(self::NOW + 5400, $hosts['12']['maintenance_until']);
        // Prévue : la plus proche ; l'annulée est ignorée.
        $this->assertFalse($hosts['16']['maintenance']);
        $this->assertSame(self::NOW + 86400, $hosts['16']['maintenance_from']);
        $this->assertFalse($hosts['11']['maintenance']);
        $this->assertNull($hosts['11']['maintenance_until']);
    }

    public function testMaintenanceWindowRules(): void
    {
        $row = static fn (int $from, int $until, array $changes = []): array => $changes + [
            'host_id' => 5, 'start_time' => gmdate(DATE_ATOM, self::NOW + $from),
            'end_time' => gmdate(DATE_ATOM, self::NOW + $until), 'is_started' => false, 'is_cancelled' => false,
        ];
        $window = static fn (array ...$rows): ?array
            => CentreonDriver::maintenanceWindows(array_values($rows), self::NOW)['5'] ?? null;

        $this->assertNull($window($row(-20, -10, ['is_started' => true])), 'terminée');
        $this->assertNull($window($row(-20, 60, ['is_cancelled' => true])), 'annulée');
        $this->assertNull($window($row(-20, 60, ['end_time' => '2099-01-01T00:00:00+00:00'])), 'date non stockable');
        // Celle en cours l'emporte sur une prochaine ; entre deux en cours, la dernière à finir.
        $active = $window(
            $row(10, 900),
            $row(-20, 60, ['is_started' => true]),
            $row(-10, 90, ['is_started' => true]),
            $row(5, 900)
        );
        $this->assertSame(['active' => true, 'from' => self::NOW - 10, 'until' => self::NOW + 90], $active);
        // Flexible : la durée court depuis le début réel.
        $flexible = $window($row(-7200, 60, [
            'is_started' => true, 'is_fixed' => false, 'duration' => 3600,
            'actual_start_time' => gmdate(DATE_ATOM, self::NOW - 600),
        ]));
        $this->assertSame(['active' => true, 'from' => self::NOW - 600, 'until' => self::NOW + 3000], $flexible);

        // En maintenance, mais seule une période à venir est connue : aucune fausse date.
        $host = ['id' => 5, 'name' => 'h', 'state' => 0, 'state_type' => 1, 'scheduled_downtime_depth' => 1];
        $rows = CentreonDriver::hostRows([$host], CentreonDriver::maintenanceWindows([$row(10, 900)], self::NOW));
        $this->assertTrue($rows[0]['maintenance']);
        $this->assertNull($rows[0]['maintenance_until']);
    }

    public function testFetchReadsConfirmedProblems(): void
    {
        $fetch = $this->driver()->fetch(30, self::NOW);

        // Gravité, puis le plus récent ; ni SOFT (h15), ni UP, OK ou PENDING.
        $this->assertSame(
            ['h16-s24', 'h11-s21', 'h11', 'h13', 'h12-s22', 'h16-s23'],
            array_column($fetch['problems'], 'eventid')
        );
        $problems = array_column($fetch['problems'], null, 'eventid');
        $expected = [
            'h11'     => ZabbixRules::SEVERITY_DISASTER,
            'h13'     => ZabbixRules::SEVERITY_AVERAGE,
            'h11-s21' => ZabbixRules::SEVERITY_DISASTER,
            'h12-s22' => ZabbixRules::SEVERITY_AVERAGE,
            'h16-s23' => ZabbixRules::SEVERITY_WARNING,
        ];
        foreach ($expected as $id => $severity) {
            $this->assertSame($severity, $problems[$id]['severity'], $id);
        }
        // UNREACHABLE ne pèse pas dans la disponibilité estimée.
        $this->assertFalse(ZabbixRules::isHigh($problems['h13']['severity']));

        $down = $problems['h11'];
        $this->assertSame('11', $down['hostid']);
        // Texte de sonde : une ligne ; la balise reste du texte, échappée à l'affichage.
        $this->assertSame('DOWN: CRITICAL - Host unreachable <script>alert(1)</script>', $down['name']);
        $this->assertSame(self::NOW - 3600, $down['clock']);
        $this->assertTrue($down['is_open']);
        $this->assertNull($down['r_clock']);
        $this->assertSame('h11', $down['code']);
        $this->assertFalse($down['acknowledged']);
        $this->assertTrue($problems['h11-s21']['acknowledged']);
        $this->assertFalse($problems['h11-s21']['maintenance']);
        $this->assertTrue($problems['h12-s22']['maintenance']);
        // Saturations d'après le nom du service ; une sonde en échec n'en prouve aucune.
        $this->assertSame(ZabbixRules::CAPACITY_STORAGE, $problems['h12-s22']['capacity']);
        $this->assertSame(ZabbixRules::CAPACITY_CPU, $problems['h16-s24']['capacity']);
        $this->assertSame('', $problems['h16-s23']['capacity']);
    }

    public function testOnlyListedPathsAreCalledWithGet(): void
    {
        $server = new MockCentreon(self::NOW);
        $this->driver(MockCentreon::VIEWER_TOKEN, $server)->fetch(30, self::NOW);

        $this->assertNotSame([], $this->calls);
        foreach ($this->calls as $call) {
            $this->assertSame('GET', $call['method']);
            $this->assertStringStartsWith(self::URL . '/api/latest/', $call['url']);
            $this->assertTrue(CentreonDriver::isReadPath(substr($call['path'], strlen('/centreon'))));
            // Le jeton part dans l'en-tête, jamais dans l'adresse.
            $this->assertSame(MockCentreon::VIEWER_TOKEN, $call['headers']['X-AUTH-TOKEN']);
            $this->assertStringNotContainsString(MockCentreon::VIEWER_TOKEN, $call['url']);
        }
        $resources = array_values(array_filter(
            $this->calls,
            static fn (array $call): bool => str_ends_with($call['path'], '/monitoring/resources')
        ))[0]['query'];
        $this->assertSame('["host","service"]', $resources['types']);
        $this->assertSame('["resources_problems"]', $resources['states']);
        $this->assertSame('["hard"]', $resources['status_types']);
        $this->assertSame(0, $server->reloads);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedPaths(): array
    {
        $servers = '/api/latest/configuration/monitoring-servers';

        return [
            'reload every poller'  => [$servers . '/generate-and-reload'],
            'reload one poller'    => [$servers . '/1/generate-and-reload'],
            'traversal'            => [
                '/api/latest/monitoring/hosts/../../../..' . $servers . '/generate-and-reload',
            ],
            'trailing slash'       => ['/api/latest/monitoring/hosts/'],
            'path with a query'    => ['/api/latest/monitoring/hosts?limit=1'],
            'other version'        => ['/api/v24.10/monitoring/hosts'],
            'host detail'          => ['/api/latest/monitoring/hosts/11'],
            'login'                => ['/api/latest/login'],
            'acknowledge'          => ['/api/latest/monitoring/resources/acknowledge'],
            'empty'                => [''],
        ];
    }

    #[DataProvider('refusedPaths')]
    public function testAnyOtherPathIsRefusedBeforeSending(string $path): void
    {
        $server = new MockCentreon(self::NOW);
        $this->assertFalse(CentreonDriver::isReadPath($path));
        $this->assertSame(
            ZabbixClient::ERROR_METHOD,
            $this->driver(MockCentreon::VIEWER_TOKEN, $server)->get($path)['error']
        );
        $this->assertSame([], $this->calls);
        $this->assertSame(0, $server->reloads);
    }

    public function testMoreThanAThousandResourcesAreAllRead(): void
    {
        $fetch = $this->driver(MockCentreon::MANY_TOKEN)->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertFalse($fetch['truncated']);
        $this->assertCount(MockCentreon::MANY_HOSTS, $fetch['hosts']);
        // meta.total vaut 1 000 (meta.is_approximate) : il n'est pas cru.
        $this->assertCount(MockCentreon::MANY_PROBLEMS, $fetch['problems']);
    }

    /**
     * @return array<string, array{?int, bool}>
     */
    public static function pagings(): array
    {
        return [
            'shorter pages than asked'  => [100, false],
            'last page repeated'        => [null, true],
            'short pages and last one repeated' => [100, true],
        ];
    }

    #[DataProvider('pagings')]
    public function testReadingEndsWhateverTheServerPaging(?int $maxLimit, bool $repeat): void
    {
        $server = new MockCentreon(self::NOW, $maxLimit, $repeat);
        $fetch = $this->driver(MockCentreon::MANY_TOKEN, $server)->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertFalse($fetch['truncated']);
        $this->assertCount(MockCentreon::MANY_HOSTS, $fetch['hosts']);
        $this->assertCount(MockCentreon::MANY_PROBLEMS, $fetch['problems']);
    }

    public function testReadingIsLimitedAndSaysSo(): void
    {
        // Cinq hôtes par page : la limite du nombre de pages est atteinte avant la fin.
        $server = new MockCentreon(self::NOW, 5);
        $fetch = $this->driver(MockCentreon::MANY_TOKEN, $server)->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertTrue($fetch['truncated']);
        $this->assertCount(5 * CentreonDriver::MAX_PAGES, $fetch['hosts']);
    }

    public function testUserWithoutAccessGroupReadsNothing(): void
    {
        $fetch = $this->driver(MockCentreon::EMPTY_TOKEN)->fetch(30, self::NOW);

        $this->assertTrue($fetch['complete']);
        $this->assertSame([], $fetch['hosts']);
        $this->assertSame([], $fetch['problems']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refusals(): array
    {
        return [
            'unknown or expired token' => ['mockunknowntoken', ZabbixClient::ERROR_UNAUTHORIZED],
            'no rights'                => [MockCentreon::FORBIDDEN_TOKEN, ZabbixClient::ERROR_FORBIDDEN],
            'missing token'            => ['', ZabbixClient::ERROR_CONFIG],
            'header injection'         => ["abc\r\nX-Injected: 1", ZabbixClient::ERROR_CONFIG],
            'final line break'         => ["abc\n", ZabbixClient::ERROR_CONFIG],
        ];
    }

    #[DataProvider('refusals')]
    public function testRefusalsReplaceNothing(string $token, string $error): void
    {
        $fetch = $this->driver($token)->fetch(30, self::NOW);

        $this->assertFalse($fetch['complete']);
        $this->assertSame($error, $fetch['error']);
        $this->assertSame([], $fetch['hosts']);
        $this->assertSame([], $fetch['problems']);
        // La version se lit sans jeton : l'essai ne doit pas s'en contenter.
        $this->assertSame(['version' => '', 'error' => $error], $this->driver($token)->test());
    }

    public function testAFailureOnTheSecondPageReplacesNothing(): void
    {
        $server = new MockCentreon(self::NOW);
        $driver = new CentreonDriver(
            self::URL,
            MockCentreon::MANY_TOKEN,
            static function (string $method, string $url, array $headers) use ($server): array {
                $query = (string) parse_url($url, PHP_URL_QUERY);
                $path = (string) parse_url($url, PHP_URL_PATH);

                return str_ends_with($path, '/resources') && str_contains($query, 'page=2')
                    ? ['status' => 500, 'body' => '{}', 'retry_after' => 0]
                    : $server->handle($method, $path, $query, $headers);
            }
        );
        $fetch = $driver->fetch(30, self::NOW);

        $this->assertFalse($fetch['complete']);
        $this->assertSame(ZabbixClient::ERROR_STATUS, $fetch['error']);
        $this->assertSame([], $fetch['hosts']);
    }

    public function testConnectionTestAndCapabilities(): void
    {
        $driver = $this->driver();

        $this->assertSame(['version' => MockCentreon::VERSION, 'error' => ''], $driver->test());
        $this->assertCount(2, $this->calls);
        $this->assertSame('centreon', $driver->source());
        $this->assertSame([
            MonitoringDriver::CAPABILITY_SLA               => false,
            MonitoringDriver::CAPABILITY_ACKNOWLEDGEMENT   => true,
            MonitoringDriver::CAPABILITY_SERIAL            => false,
            MonitoringDriver::CAPABILITY_RECOVERY          => false,
            MonitoringDriver::CAPABILITY_HOST_AVAILABILITY => false,
        ], $driver->capabilities());
    }

    public function testTransportAndUnexpectedAnswers(): void
    {
        $error = static fn (CentreonDriver $driver): string => $driver->fetch(30, self::NOW)['error'];

        $this->assertSame(ZabbixClient::ERROR_INTERNAL, $error(self::answering(0, '', 'internal_address')));
        $this->assertSame(ZabbixClient::ERROR_UNREACHABLE, $error(self::answering(0, '', 'transport_error')));
        $this->assertSame(ZabbixClient::ERROR_STATUS, $error(self::answering(404, '')), 'mauvais chemin');
        $this->assertSame(ZabbixClient::ERROR_INVALID, $error(self::answering(200, '<html></html>')));
        $this->assertSame(ZabbixClient::ERROR_INVALID, $error(self::answering(200, ['meta' => []])));
        $this->assertSame(ZabbixClient::ERROR_INVALID, self::answering(200, ['meta' => []])->test()['error']);
        // Des lignes sans identifiant ne sont pas une fin de liste.
        $this->assertSame(ZabbixClient::ERROR_INVALID, $error(self::answering(200, ['result' => [['x' => 1], 'y']])));
    }

    public function testBaseUrl(): void
    {
        $this->assertSame(self::URL, CentreonDriver::normalizeBaseUrl('https://centreon.example.test/'));
        $this->assertSame(self::URL, CentreonDriver::normalizeBaseUrl(self::URL . '/'));
        $this->assertSame(
            'https://centreon.example.test:8443/supervision',
            CentreonDriver::normalizeBaseUrl('https://centreon.example.test:8443/supervision')
        );
        $this->assertNull(CentreonDriver::normalizeBaseUrl('http://192.0.2.5'));
        $this->assertSame('http://192.0.2.5/centreon', CentreonDriver::normalizeBaseUrl('http://192.0.2.5', true));
        $this->assertNull(CentreonDriver::normalizeBaseUrl('https://user:secret@centreon.example.test'));
        $this->assertNull(CentreonDriver::normalizeBaseUrl('https://centreon.example.test/?token=x'));
        $this->assertNull(CentreonDriver::normalizeBaseUrl(''));
    }

    public function testTextsAndDates(): void
    {
        $this->assertSame('a b', CentreonDriver::clean(" a\r\n\t\x00b\u{202E} "));
        $this->assertSame(255, mb_strlen(CentreonDriver::clean(str_repeat('é', 4000))));
        $this->assertSame('', CentreonDriver::clean(['a']));
        $this->assertSame(0, CentreonDriver::timestamp('2027-01-15T13:00:00+05:00') - self::NOW);
        $this->assertSame(self::NOW, CentreonDriver::timestamp('2027-01-15T08:00:00Z'));
        foreach ([null, '', '2027-01-15T08:00:00', 'yesterday', '2027-13-45T08:00:00Z', self::NOW] as $value) {
            $this->assertNull(CentreonDriver::timestamp($value));
        }
        $this->assertSame('', CentreonDriver::capacity('Disk-IO'));
        $this->assertSame(ZabbixRules::CAPACITY_STORAGE, CentreonDriver::capacity('Disk-Global'));
        $this->assertSame(ZabbixRules::CAPACITY_STORAGE, CentreonDriver::capacity('Inodes-Global'));
        $this->assertSame(ZabbixRules::CAPACITY_MEMORY, CentreonDriver::capacity('Swap'));
        $this->assertSame(ZabbixRules::CAPACITY_CPU, CentreonDriver::capacity('Cpu'));
    }

    public function testProblemRowsWithMissingFields(): void
    {
        $rows = CentreonDriver::problemRows([
            // Sans host_id : hôte pris dans parent (documenté).
            ['type' => 'service', 'id' => 7, 'parent' => ['id' => 3], 'status' => ['name' => 'CRITICAL'],
                'last_status_change' => gmdate(DATE_ATOM, self::NOW + 600)],
            // État inconnu de la documentation : gardé, non classé.
            ['type' => 'host', 'id' => 4, 'status' => ['name' => 'NEWSTATE'], 'information' => str_repeat('x', 900)],
            ['type' => 'metaservice', 'id' => 5, 'status' => ['name' => 'CRITICAL']],
            ['type' => 'service', 'id' => 8, 'parent' => null, 'status' => ['name' => 'CRITICAL']],
            ['type' => 'host', 'id' => 9, 'status' => null],
        ], self::NOW);

        $this->assertSame(['h3-s7', 'h4'], array_column($rows, 'eventid'));
        $this->assertSame('3', $rows[0]['hostid']);
        $this->assertSame('h3-s7', $rows[0]['name']);
        $this->assertSame(self::NOW, $rows[0]['clock'], 'jamais dans le futur');
        $this->assertSame(ZabbixRules::SEVERITY_NOT_CLASSIFIED, $rows[1]['severity']);
        $this->assertSame(255, mb_strlen($rows[1]['name']));
    }
}
