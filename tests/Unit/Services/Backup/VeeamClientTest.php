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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Backup;

use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules as Rules;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamClient;
use PHPUnit\Framework\TestCase;

/**
 * Issue #838 : lecture de Veeam Backup & Replication par un faux serveur REST (en mémoire, aucun
 * appel réseau). Assertions sur des codes et des nombres, jamais sur des textes traduits.
 * Issue #1087 : le faux serveur enregistre l'en-tête x-api-version de chaque appel ; révisions
 * d'après la documentation officielle (section Versioning,
 * https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev1/tag/SectionOverview).
 */
final class VeeamClientTest extends TestCase
{
    private const BASE = 'https://veeam.exemple.test:9419';
    private const USER = 'EXEMPLE\\lecteur-glpi';
    private const PASSWORD = 'mot-de-passe-fictif';
    private const TOKEN = 'jeton-fictif';
    private const NOW = '2026-06-15 12:00:00';

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /**
     * @param array<string, list<array{status: int, body: string, error?: string}>> $pages réponses par chemin
     */
    private function client(
        array $pages,
        int $tokenStatus = 200,
        string $tokenError = '',
        string $apiVersion = '1.2-rev0'
    ): VeeamClient {
        return new VeeamClient(
            self::BASE,
            self::USER,
            self::PASSWORD,
            $apiVersion,
            function (
                string $method,
                string $url,
                array $headers,
                ?string $body
            ) use (
                &$pages,
                $tokenStatus,
                $tokenError
            ): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
                if ($method === 'POST') {
                    return [
                        'status'      => $tokenStatus,
                        'body'        => $tokenStatus === 200 ? '{"access_token":"' . self::TOKEN . '"}' : '{}',
                        'retry_after' => 0,
                        'error'       => $tokenError,
                    ];
                }
                $path = (string) parse_url($url, PHP_URL_PATH);
                $page = isset($pages[$path]) ? array_shift($pages[$path]) : null;

                return ($page ?? ['status' => 500, 'body' => '']) + ['retry_after' => 0];
            }
        );
    }

    /**
     * @param list<array<string, mixed>> $data
     * @return array{status: int, body: string}
     */
    private static function page(array $data, ?int $total = null): array
    {
        return ['status' => 200, 'body' => (string) json_encode([
            'data'       => $data,
            'pagination' => ['total' => $total ?? count($data), 'count' => count($data), 'skip' => 0, 'limit' => 500],
        ])];
    }

    public function testReadsRestorePointsAndJobsWithGetOnly(): void
    {
        $result = $this->client([
            VeeamClient::RESTORE_POINTS_PATH => [self::page([
                ['name' => 'srv-paie', 'creationTime' => '2026-06-15T01:00:00Z', 'platformName' => 'VMware'],
                ['name' => 'srv-paie', 'creationTime' => '2026-06-14T01:00:00Z', 'platformName' => 'VMware'],
                ['name' => 'SRV-WEB', 'creationTime' => '2026-06-10T01:00:00Z'],
                ['name' => '', 'creationTime' => '2026-06-10T01:00:00Z'],
                ['name' => 'sans-date'],
            ])],
            VeeamClient::JOB_STATES_PATH     => [self::page([
                [
                    'name' => 'Serveurs', 'type' => 'Backup', 'lastRun' => '2026-06-15T01:00:00Z',
                    'lastResult' => 'Success', 'objectsCount' => 12,
                ],
                ['name' => 'Postes', 'type' => 'EndpointBackup', 'lastResult' => 'Failed', 'objectsCount' => 'x'],
                ['type' => 'Backup'],
            ])],
        ])->fetch(self::NOW);

        self::assertSame('', $result['error']);
        self::assertTrue($result['complete']);
        self::assertSame(5, $result['points']);
        self::assertCount(2, $result['hosts']);
        $hosts = array_column($result['hosts'], null, 'host');
        self::assertSame(Rules::RESULT_SUCCESS, $hosts['srv-paie']['last_result']);
        self::assertNotNull($hosts['srv-paie']['last_success']);
        self::assertSame(
            strtotime('2026-06-15T01:00:00Z'),
            strtotime((string) $hosts['srv-paie']['last_success'])
        );
        // Issue #1637 : une exécution réussie par point de restauration daté (ni durée ni taille).
        self::assertCount(3, $result['runs']);
        self::assertSame(['srv-paie', 'srv-paie', 'SRV-WEB'], array_column($result['runs'], 'host'));
        self::assertSame([Rules::RESULT_SUCCESS], array_values(array_unique(array_column($result['runs'], 'result'))));
        self::assertNull($result['runs'][0]['duration_seconds']);
        self::assertNull($result['runs'][0]['size_bytes']);
        self::assertCount(2, $result['jobs']);
        self::assertSame(Rules::RESULT_FAILED, $result['jobs'][1]['last_result']);
        self::assertSame(12, $result['jobs'][0]['objects']);
        self::assertSame(0, $result['jobs'][1]['objects']);

        // Une seule requête POST (le jeton), sur le serveur configuré ; tout le reste en GET.
        $posts = array_values(array_filter($this->calls, static fn (array $call): bool => $call['method'] === 'POST'));
        self::assertCount(1, $posts);
        self::assertSame(self::BASE . VeeamClient::TOKEN_PATH, $posts[0]['url']);
        self::assertStringContainsString('grant_type=password', (string) $posts[0]['body']);
        foreach ($this->calls as $call) {
            self::assertStringStartsWith(self::BASE . '/api/', $call['url']);
            self::assertStringNotContainsString(self::PASSWORD, $call['url']);
            self::assertSame('1.2-rev0', $call['headers']['x-api-version']);
            if ($call['method'] === 'GET') {
                self::assertSame('Bearer ' . self::TOKEN, $call['headers']['Authorization']);
                self::assertNull($call['body']);
            }
        }
        self::assertStringContainsString('createdAfterFilter=2026-05-15', $this->calls[1]['url']);
    }

    /**
     * Issue #958 : sessions de tâche, « Get All Task Sessions »
     * (https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev2/tag/Sessions). Éléments bâtis sur
     * l'exemple de la documentation : name = machine, creationTime et endTime sans fuseau, result
     * { result, message, isCanceled }, progress { duration « HH:MM:SS », transferredSize }.
     *
     * @return array<string, mixed>
     */
    private static function taskSession(string $machine, string $created, ?string $ended, string $result): array
    {
        return [
            'algorithm'       => 'Increment',
            'state'           => $ended === null ? 'Working' : 'Stopped',
            'name'            => $machine,
            'restorePointId'  => '3fa85f64-5717-4562-b3fc-2c963f66afa6',
            'repositoryId'    => '88788f9e-d8f5-4eb4-bc4f-9b3f5403bcec',
            'usn'             => 0,
            'result'          => ['result' => $result, 'message' => '', 'isCanceled' => false],
            'progress'        => [
                'bottleneck'      => 'Source',
                'duration'        => '00:03:39',
                'processingRate'  => 1048576,
                'processedSize'   => 2147483648,
                'readSize'        => 1073741824,
                'transferredSize' => 536870912,
                'progressPercent' => 100,
            ],
            'type'            => 'Backup',
            'sessionType'     => 'BackupJob',
            'id'              => 'a1b2c3d4-0000-4000-8000-000000000001',
            'sessionId'       => 'a1b2c3d4-0000-4000-8000-000000000002',
            'creationTime'    => $created,
            'endTime'         => $ended,
        ];
    }

    public function testTaskSessionsGiveTheResultOfEachMachine(): void
    {
        $result = $this->client([
            VeeamClient::RESTORE_POINTS_PATH => [self::page([
                ['name' => 'srv-paie', 'creationTime' => '2026-06-14T01:00:00Z'],
                ['name' => 'srv-web', 'creationTime' => '2026-06-15T01:00:00Z'],
                // Sauvegardée sans session de tâche lue : ses exécutions viennent de ses points.
                ['name' => 'srv-agent', 'creationTime' => '2026-06-15T04:00:00Z'],
            ])],
            VeeamClient::JOB_STATES_PATH     => [self::page([])],
            VeeamClient::TASK_SESSIONS_PATH  => [self::page([
                // Échec la nuit suivante : la machine passe en échec, sa dernière réussite reste le 14.
                self::taskSession('SRV-PAIE', '2026-06-15T01:00:00.407023', '2026-06-15T01:03:39.1', 'Failed'),
                self::taskSession('srv-paie', '2026-06-14T00:56:21', '2026-06-14T01:00:00', 'Success'),
                self::taskSession('srv-web', '2026-06-15T00:58:00', '2026-06-15T01:01:39', 'Warning'),
                // Machine sans point de restauration : connue par ses seules sessions.
                self::taskSession('srv-neuf', '2026-06-15T02:00:00', '2026-06-15T02:03:39', 'Failed'),
                // En cours (résultat None) ou sans machine : ignorées.
                self::taskSession('srv-web', '2026-06-15T03:00:00', null, 'None'),
                self::taskSession('', '2026-06-15T03:00:00', '2026-06-15T03:01:00', 'Success'),
            ])],
        ])->fetch(self::NOW);

        self::assertSame('', $result['error']);
        self::assertTrue($result['sessions']);
        self::assertSame(2, $result['failures']);
        $hosts = array_column($result['hosts'], null, 'host');
        self::assertSame(['srv-paie', 'srv-web', 'srv-agent', 'srv-neuf'], array_keys($hosts));
        self::assertSame(Rules::RESULT_FAILED, $hosts['srv-paie']['last_result']);
        self::assertSame(strtotime('2026-06-15T01:03:39Z'), strtotime((string) $hosts['srv-paie']['last_attempt']));
        self::assertSame(strtotime('2026-06-14T01:00:00Z'), strtotime((string) $hosts['srv-paie']['last_success']));
        self::assertSame(Rules::RESULT_WARNING, $hosts['srv-web']['last_result']);
        self::assertSame(Rules::RESULT_FAILED, $hosts['srv-neuf']['last_result']);
        self::assertNull($hosts['srv-neuf']['last_success']);

        // Une exécution par session terminée, échecs compris, avec début, durée et taille ; les points
        // de restauration ne comptent que pour la machine sans session.
        self::assertSame(
            [
                Rules::RESULT_FAILED, Rules::RESULT_SUCCESS, Rules::RESULT_WARNING, Rules::RESULT_FAILED,
                Rules::RESULT_SUCCESS,
            ],
            array_column($result['runs'], 'result')
        );
        self::assertSame('srv-agent', $result['runs'][4]['host']);
        self::assertSame(219, $result['runs'][1]['duration_seconds']);
        self::assertSame(536870912, $result['runs'][1]['size_bytes']);
        self::assertSame(strtotime('2026-06-14T00:56:21Z'), strtotime((string) $result['runs'][1]['started_at']));

        // Lecture en GET seulement, sauvegardes seules, depuis la même date que les points.
        $last = end($this->calls);
        self::assertIsArray($last);
        self::assertSame('GET', $last['method']);
        self::assertStringStartsWith(self::BASE . VeeamClient::TASK_SESSIONS_PATH . '?', $last['url']);
        self::assertStringContainsString('typeFilter=Backup', $last['url']);
        self::assertStringContainsString('createdAfterFilter=2026-05-15', $last['url']);
    }

    public function testUnreadableTaskSessionsKeepTheRestorePoints(): void
    {
        $result = $this->client([
            VeeamClient::RESTORE_POINTS_PATH => [self::page([
                ['name' => 'srv-paie', 'creationTime' => '2026-06-15T01:00:00Z'],
            ])],
            VeeamClient::JOB_STATES_PATH     => [self::page([])],
            VeeamClient::TASK_SESSIONS_PATH  => [['status' => 403, 'body' => '{}']],
        ])->fetch(self::NOW);

        self::assertSame('', $result['error']);
        self::assertTrue($result['complete']);
        self::assertFalse($result['sessions']);
        self::assertSame(0, $result['failures']);
        self::assertCount(1, $result['hosts']);
        self::assertSame(Rules::RESULT_SUCCESS, $result['hosts'][0]['last_result']);
        self::assertCount(1, $result['runs']);
    }

    public function testFollowsPagesUntilTheTotal(): void
    {
        $first = [];
        for ($i = 0; $i < VeeamClient::PAGE_SIZE; $i++) {
            $first[] = ['name' => 'vm-' . $i, 'creationTime' => '2026-06-15T01:00:00Z'];
        }
        $result = $this->client([
            VeeamClient::RESTORE_POINTS_PATH => [
                self::page($first, VeeamClient::PAGE_SIZE + 1),
                self::page(
                    [['name' => 'vm-last', 'creationTime' => '2026-06-15T01:00:00Z']],
                    VeeamClient::PAGE_SIZE + 1
                ),
            ],
            VeeamClient::JOB_STATES_PATH     => [self::page([])],
        ])->fetch(self::NOW);

        self::assertSame('', $result['error']);
        self::assertSame(VeeamClient::PAGE_SIZE + 1, $result['points']);
        self::assertStringContainsString('skip=' . VeeamClient::PAGE_SIZE, $this->calls[2]['url']);
    }

    public function testTooManyPagesReplaceNothing(): void
    {
        $full = [];
        for ($i = 0; $i < VeeamClient::PAGE_SIZE; $i++) {
            $full[] = ['name' => 'vm-' . $i, 'creationTime' => '2026-06-15T01:00:00Z'];
        }
        $result = $this->client([
            VeeamClient::RESTORE_POINTS_PATH => [self::page($full, 99999), self::page($full, 99999)],
        ])->fetch(self::NOW, 2);

        self::assertSame(VeeamClient::ERROR_TOO_LARGE, $result['error']);
        self::assertFalse($result['complete']);
        self::assertSame([], $result['hosts']);
    }

    public function testErrorsAreCodesWithoutSecrets(): void
    {
        $refused = $this->client([], 401)->fetch(self::NOW);
        self::assertSame(VeeamClient::ERROR_UNAUTHORIZED, $refused['error']);
        self::assertSame([], $refused['hosts']);

        $private = $this->client([], 0, 'internal_address')->fetch(self::NOW);
        self::assertSame(VeeamClient::ERROR_PRIVATE, $private['error']);

        $down = $this->client([], 0, 'transport_error: timeout')->fetch(self::NOW);
        self::assertSame(VeeamClient::ERROR_UNREACHABLE, $down['error']);

        $forbidden = $this->client([VeeamClient::RESTORE_POINTS_PATH => [['status' => 403, 'body' => '']]])
            ->fetch(self::NOW);
        self::assertSame(VeeamClient::ERROR_FORBIDDEN, $forbidden['error']);

        $invalid = $this->client([VeeamClient::RESTORE_POINTS_PATH => [['status' => 200, 'body' => '<html>']]])
            ->fetch(self::NOW);
        self::assertSame(VeeamClient::ERROR_INVALID, $invalid['error']);

        foreach ([$refused, $private, $down, $forbidden, $invalid] as $result) {
            self::assertStringNotContainsString(self::PASSWORD, (string) json_encode($result));
            self::assertStringNotContainsString(self::TOKEN, (string) json_encode($result));
        }
    }

    public function testMissingConfigurationCallsNothing(): void
    {
        $client = new VeeamClient('', self::USER, self::PASSWORD, '1.1-rev2', function (): array {
            $this->fail('Aucun appel attendu.');
        });

        self::assertSame(VeeamClient::ERROR_CONFIG, $client->fetch(self::NOW)['error']);
        self::assertSame(
            VeeamClient::ERROR_CONFIG,
            (new VeeamClient(self::BASE, self::USER, '', '1.1-rev2', function (): array {
                $this->fail('Aucun appel attendu.');
            }))->fetch(self::NOW)['error']
        );
    }

    public function testServerAddressIsNormalized(): void
    {
        self::assertSame('https://veeam.exemple.test:9419', VeeamClient::normalizeUrl('veeam.exemple.test'));
        self::assertSame(
            'https://veeam.exemple.test:9419',
            VeeamClient::normalizeUrl('https://VEEAM.exemple.test/api/v1')
        );
        self::assertSame('https://192.0.2.5:443', VeeamClient::normalizeUrl('https://192.0.2.5:443'));
        self::assertNull(VeeamClient::normalizeUrl('http://veeam.exemple.test'));
        self::assertSame(
            'http://veeam.exemple.test:9419',
            VeeamClient::normalizeUrl('http://veeam.exemple.test', true)
        );
        self::assertNull(VeeamClient::normalizeUrl('https://user:secret@veeam.exemple.test'));
        self::assertNull(VeeamClient::normalizeUrl('ftp://veeam.exemple.test'));
        self::assertNull(VeeamClient::normalizeUrl('https://<script>/'));
        self::assertTrue(VeeamClient::isValidApiVersion('1.1-rev2'));
        self::assertFalse(VeeamClient::isValidApiVersion('9.9'));
        // Issue #1087 : révisions de la table officielle de VBR 13 acceptées, dépréciées signalées.
        foreach (['1.3-rev0', '1.3-rev1', '1.3-rev2', '1.3-rev3'] as $version) {
            self::assertTrue(VeeamClient::isValidApiVersion($version));
            self::assertFalse(VeeamClient::isDeprecatedApiVersion($version));
        }
        self::assertTrue(VeeamClient::isDeprecatedApiVersion('1.1-rev2'));
        self::assertTrue(VeeamClient::isDeprecatedApiVersion('1.2-rev1'));
        self::assertFalse(VeeamClient::isValidApiVersion('1.3-rev9'));
        self::assertFalse(VeeamClient::isValidApiVersion('1.0-rev2'));
    }

    /**
     * Issue #1087 : la révision par défaut n'est plus 1.1-rev2 (dépréciée en VBR 13) mais 1.3-rev0,
     * envoyée dans l'en-tête x-api-version de la demande de jeton comme de chaque lecture.
     */
    public function testDefaultRevisionIsSupportedByVeeam13AndSentOnEveryCall(): void
    {
        self::assertSame('1.3-rev0', VeeamClient::DEFAULT_API_VERSION);
        self::assertTrue(VeeamClient::isValidApiVersion(VeeamClient::DEFAULT_API_VERSION));
        self::assertFalse(VeeamClient::isDeprecatedApiVersion(VeeamClient::DEFAULT_API_VERSION));
        foreach (VeeamClient::DEPRECATED_API_VERSIONS as $version) {
            self::assertTrue(VeeamClient::isValidApiVersion($version));
        }

        $result = $this->client([
            VeeamClient::RESTORE_POINTS_PATH => [self::page([])],
            VeeamClient::JOB_STATES_PATH     => [self::page([])],
            VeeamClient::TASK_SESSIONS_PATH  => [self::page([])],
        ], 200, '', VeeamClient::DEFAULT_API_VERSION)->fetch(self::NOW);

        self::assertSame('', $result['error']);
        self::assertTrue($result['sessions']);
        self::assertCount(4, $this->calls);
        foreach ($this->calls as $call) {
            self::assertSame('1.3-rev0', $call['headers']['x-api-version'] ?? null);
        }
    }

    /** Issue #1087 : une révision choisie dans la configuration (ici 1.3-rev1) est envoyée telle quelle. */
    public function testConfiguredRevisionIsSent(): void
    {
        $this->client([], 200, '', '1.3-rev1')->test();

        self::assertCount(1, $this->calls);
        self::assertSame('POST', $this->calls[0]['method']);
        self::assertSame('1.3-rev1', $this->calls[0]['headers']['x-api-version'] ?? null);
    }
    /**
     * Issue #1718 : faux serveur VBR 13.1 (build 13.1.2.57 de l'issue). Révisions d'après la table
     * « REST API Revisions » de la documentation officielle
     * (https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev2/tag/SectionOverview) : 1.3-rev0 à
     * 1.3-rev2 « Supported », 1.1-rev0 à 1.2-rev1 « Deprecated » ; 1.3-rev3 n'arrive qu'avec 13.2.0.193.
     * Les en-têtes api-supported-versions et api-deprecated-versions reprennent ceux de la réponse
     * relevée dans l'issue. Le code et le corps d'une réponse à une révision refusée ne sont pas
     * documentés : le faux serveur répond $refusalStatus avec un corps JSON neutre, et le client ne
     * s'appuie que sur les révisions annoncées.
     *
     * @param array<string, list<array{status: int, body: string}>> $pages réponses des lectures (GET)
     */
    private function veeam131(
        string $apiVersion,
        int $refusalStatus = 400,
        array $pages = [],
        int $tokenStatus = 200,
        string $supported = '1.3-rev0, 1.3-rev1, 1.3-rev2'
    ): VeeamClient {
        $announced = [
            'api-supported-versions'  => $supported,
            'api-deprecated-versions' => '1.1-rev0, 1.1-rev1, 1.1-rev2, 1.2-rev0, 1.2-rev1',
        ];
        $accepted = array_merge(
            VeeamClient::versionList($announced['api-supported-versions']),
            VeeamClient::versionList($announced['api-deprecated-versions'])
        );

        return new VeeamClient(
            self::BASE,
            self::USER,
            self::PASSWORD,
            $apiVersion,
            function (
                string $method,
                string $url,
                array $headers,
                ?string $body
            ) use (
                &$pages,
                $announced,
                $accepted,
                $refusalStatus,
                $tokenStatus
            ): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
                if (!in_array($headers['x-api-version'] ?? '', $accepted, true)) {
                    return [
                        'status' => $refusalStatus, 'body' => '{"error":"refus de test, mot de passe '
                            . self::PASSWORD . '"}', 'retry_after' => 0, 'headers' => $announced,
                    ];
                }
                if ($method === 'POST') {
                    return [
                        'status'      => $tokenStatus,
                        'body'        => $tokenStatus === 200 ? '{"access_token":"' . self::TOKEN . '"}' : '{}',
                        'retry_after' => 0,
                        'headers'     => $announced,
                    ];
                }
                $path = (string) parse_url($url, PHP_URL_PATH);
                $page = isset($pages[$path]) ? array_shift($pages[$path]) : null;

                return ($page ?? ['status' => 500, 'body' => '']) + ['retry_after' => 0, 'headers' => $announced];
            }
        );
    }

    /** @return list<string> */
    private function sentVersions(): array
    {
        return array_map(
            static fn (array $call): string => (string) ($call['headers']['x-api-version'] ?? ''),
            $this->calls
        );
    }

    /**
     * Issue #1718 : 1.3-rev3 (VBR 13.2) refusée par un serveur 13.1 ; le client refait la demande de
     * jeton une seule fois avec la plus récente révision annoncée (1.3-rev2), puis l'utilise pour
     * chaque lecture. Le code de refus n'étant pas documenté, plusieurs codes sont essayés.
     */
    public function testRefusedRevisionIsReplacedByTheNewestAnnouncedOne(): void
    {
        foreach ([400, 404, 500] as $status) {
            $this->calls = [];
            $client = $this->veeam131('1.3-rev3', $status);

            self::assertSame('', $client->test(), 'code de refus ' . $status);
            self::assertSame('1.3-rev2', $client->usedApiVersion());
            self::assertSame(['1.3-rev3', '1.3-rev2'], $this->sentVersions());
        }

        $this->calls = [];
        $result = $this->veeam131('1.3-rev3', 400, [
            VeeamClient::RESTORE_POINTS_PATH => [
                self::page([['name' => 'srv-paie', 'creationTime' => '2026-06-15T01:00:00Z']]),
            ],
            VeeamClient::JOB_STATES_PATH     => [self::page([])],
            VeeamClient::TASK_SESSIONS_PATH  => [self::page([])],
        ])->fetch(self::NOW);

        self::assertSame('', $result['error']);
        self::assertSame(1, $result['points']);
        self::assertSame(['1.3-rev3', '1.3-rev2', '1.3-rev2', '1.3-rev2', '1.3-rev2'], $this->sentVersions());
    }

    /**
     * Issue #1718 : aucune révision annoncée n'est connue du connecteur : erreur « révision », avec
     * dans le diagnostic le code HTTP, la révision envoyée, celles du serveur et un extrait de la
     * réponse dont le mot de passe est retiré.
     */
    public function testUnknownAnnouncedRevisionsGiveARevisionErrorWithDiagnosis(): void
    {
        $client = $this->veeam131('1.3-rev3', 400, [], 200, '9.0-rev0, 9.0-rev1');

        self::assertSame(VeeamClient::ERROR_API_VERSION, $client->test());
        self::assertCount(1, $this->calls);
        $diagnostic = $client->diagnostic();
        self::assertSame(400, $diagnostic['status']);
        self::assertSame('1.3-rev3', $diagnostic['configured']);
        self::assertSame('1.3-rev3', $diagnostic['sent']);
        self::assertSame(['9.0-rev0', '9.0-rev1'], $diagnostic['supported']);
        self::assertContains('1.2-rev1', $diagnostic['deprecated']);
        self::assertStringContainsString('"error"', $diagnostic['answer']);
        self::assertStringNotContainsString(self::PASSWORD, $diagnostic['answer']);
    }

    /**
     * Issue #1718 : une révision annoncée par le serveur (acceptée ou dépréciée) n'est jamais changée ;
     * l'échec garde son code habituel, sans second essai.
     */
    public function testAnnouncedRevisionIsKeptOnOtherErrors(): void
    {
        $client = $this->veeam131('1.3-rev2', 400, [], 500);
        self::assertSame(VeeamClient::ERROR_STATUS, $client->test());
        self::assertSame(['1.3-rev2'], $this->sentVersions());
        self::assertSame(500, $client->diagnostic()['status']);
        self::assertSame(['1.3-rev0', '1.3-rev1', '1.3-rev2'], $client->diagnostic()['supported']);

        $this->calls = [];
        $client = $this->veeam131('1.2-rev1', 400, [], 401);
        self::assertSame(VeeamClient::ERROR_UNAUTHORIZED, $client->test());
        self::assertSame(['1.2-rev1'], $this->sentVersions());
        self::assertSame('1.2-rev1', $client->usedApiVersion());
    }

    /** Issue #1718 : sans en-têtes de révisions, rien n'est deviné (pas de second essai). */
    public function testNoAnnouncedRevisionsMeansNoRetry(): void
    {
        $client = $this->client([], 500, '', '1.3-rev3');

        self::assertSame(VeeamClient::ERROR_STATUS, $client->test());
        self::assertCount(1, $this->calls);
        self::assertSame([], $client->diagnostic()['supported']);
    }

    public function testRevisionHeaderIsParsedStrictly(): void
    {
        self::assertSame(['1.3-rev0', '1.3-rev2'], VeeamClient::versionList(' 1.3-rev0,1.3-rev2 , 1.3-rev0, x, 1.3'));
        self::assertSame([], VeeamClient::versionList(''));
    }
    /**
     * Issue #1735 : page d'erreur d'un proxy Squid (en-têtes X-Squid-Error et Via, corps HTML), telle
     * que relevée dans l'issue : ce n'est pas une réponse de Veeam, qui répond en JSON.
     */
    public function testProxyAnswersAreRecognized(): void
    {
        $squid = ['content-type' => 'text/html;charset=utf-8', 'x-squid-error' => 'ERR_CONNECT_FAIL 110'];
        $html = '<!DOCTYPE html><html><head><title>ERROR</title></head></html>';
        self::assertTrue(VeeamClient::isProxyAnswer(502, $squid, $html));
        self::assertTrue(VeeamClient::isProxyAnswer(403, ['x-squid-error' => 'ERR_ACCESS_DENIED 0'], $html));
        self::assertTrue(VeeamClient::isProxyAnswer(504, ['via' => '1.1 proxy.exemple.test'], ''));
        self::assertTrue(VeeamClient::isProxyAnswer(503, [], '  ' . $html));
        // Réponses de Veeam : JSON, ou code qui n'est pas celui d'une passerelle.
        self::assertFalse(VeeamClient::isProxyAnswer(502, ['content-type' => 'application/json'], '{"error":"x"}'));
        self::assertFalse(VeeamClient::isProxyAnswer(500, ['content-type' => 'text/html'], $html));
        self::assertFalse(VeeamClient::isProxyAnswer(401, ['via' => '1.1 proxy.exemple.test'], ''));
    }

    /**
     * Issue #1735 : derrière le proxy de GLPI, une page 502 du proxy donne l'erreur « proxy » (plus
     * celle de la révision de l'API), avec le diagnostic ; avec l'option sans proxy, la même réponse
     * n'est pas attribuée au proxy de GLPI.
     */
    public function testGatewayPageBehindTheGlpiProxyIsAProxyError(): void
    {
        $previous = $GLOBALS['CFG_GLPI'] ?? null;
        $GLOBALS['CFG_GLPI'] = ['proxy_name' => 'proxy.exemple.test', 'proxy_port' => 3128];
        try {
            $squid = static fn (): array => [
                'status'      => 502,
                'body'        => '<!DOCTYPE html><html><head><title>ERROR: The requested URL could not be '
                    . 'retrieved</title></head></html>',
                'retry_after' => 0,
                'error'       => 'http_status: HTTP 502',
                'headers'     => [
                    'Content-Type'  => 'text/html;charset=utf-8',
                    'X-Squid-Error' => 'ERR_CONNECT_FAIL 110',
                ],
            ];
            $proxied = new VeeamClient(self::BASE, self::USER, self::PASSWORD, '1.3-rev2', $squid);
            self::assertSame(VeeamClient::ERROR_PROXY, $proxied->test());
            self::assertSame(VeeamClient::ERROR_PROXY, $proxied->fetch(self::NOW)['error']);
            $diagnostic = $proxied->diagnostic();
            self::assertSame(502, $diagnostic['status']);
            self::assertTrue($diagnostic['proxy']);
            self::assertStringContainsString('<!DOCTYPE html>', $diagnostic['answer']);
            self::assertSame('1.3-rev2', $proxied->usedApiVersion());

            $direct = new VeeamClient(self::BASE, self::USER, self::PASSWORD, '1.3-rev2', $squid, true);
            self::assertSame(VeeamClient::ERROR_STATUS, $direct->test());
            self::assertFalse($direct->diagnostic()['proxy']);
        } finally {
            if ($previous === null) {
                unset($GLOBALS['CFG_GLPI']);
            } else {
                $GLOBALS['CFG_GLPI'] = $previous;
            }
        }
    }
}
