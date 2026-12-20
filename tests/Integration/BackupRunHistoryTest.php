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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\Install\BackupCoverageTables;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules as Rules;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamClient;

/**
 * Issue #1637 : historique des exécutions de sauvegarde sur des actifs et des exports fictifs d'une
 * entité de test (seule entité active) et d'une entité cachée. Aucune assertion sur un libellé traduit.
 */
final class BackupRunHistoryTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    private string $suffix;

    /**
     * Instant de r�f�rence, fix� une fois par test : l'heure de la session GLPI, comme le code
     * (Session::getCurrentTime()). Rejouer un m�me export doit produire exactement les m�mes dates,
     * m�me si une seconde s'�coule entre deux imports (#1668).
     */
    private int $now;

    private \Computer $server;

    private \Computer $hidden;

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        BackupCoverage::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
            'glpiactiveprofile'         => $_SESSION['glpiactiveprofile'],
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->now = (int) strtotime((string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')));
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Historique ' . $this->suffix);
        $hidden = $this->createTestEntity(0, 'PhpUnitDemo Historique cachee ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = (string) $this->entity;
        $_SESSION['glpiactive_entity'] = $this->entity;
        $serverType = (int) (new \ComputerType())->import(['name' => 'Server']);
        $this->server = new \Computer();
        $this->server->getFromDB((int) $this->server->add([
            'name' => $this->host('srv'), 'entities_id' => $this->entity, 'computertypes_id' => $serverType,
        ]));
        $this->hidden = new \Computer();
        $this->hidden->getFromDB((int) $this->hidden->add([
            'name' => $this->host('cache'), 'entities_id' => $hidden, 'computertypes_id' => $serverType,
        ]));
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        BackupCoverage::reset();
        parent::tearDown();
    }

    private function host(string $name): string
    {
        return 'phpunitdemo-1637-' . $name . '-' . $this->suffix;
    }

    private function at(int $hoursAgo): string
    {
        return date('Y-m-d H:i:s', $this->now - $hoursAgo * 3600);
    }

    /**
     * Journal de travaux : trois exécutions du serveur (dont un échec), une de l'ordinateur caché.
     */
    private function journal(): string
    {
        $line = fn (string $host, int $hoursAgo, string $result, string $size): string
            => 'Nuit;' . $host . ';' . $this->at($hoursAgo + 1) . ';' . $this->at($hoursAgo) . ';' . $result . ';'
                . $size . "\n";

        return "Job;Host;Start time;End time;Result;Transferred\n"
            . $line($this->host('srv') . '.exemple.test', 50, 'Success', '2 GB')
            . $line($this->host('srv'), 26, 'Failed', '')
            . $line($this->host('srv'), 2, 'Success', '3 GB')
            . $line($this->host('cache'), 2, 'Success', '');
    }

    private function runCount(): int
    {
        return countElementsInTable(BackupCoverageTables::RUNS, ['entities_id' => $this->entity]);
    }

    public function testEachRunIsKeptOnceWithoutChangingTheStatus(): void
    {
        $first = BackupCoverage::import('acronis', $this->journal());
        $this->assertSame([], $first['errors']);
        $this->assertSame(4, $first['runs']);
        $status = BackupCoverage::assetBackupStatus($this->server);
        $this->assertNotNull($status);
        $this->assertSame(Rules::STATUS_OK, $status['status'], 'La dernière exécution (réussie) décide.');

        // Même export rejoué : rien n'est ajouté, l'état ne bouge pas.
        $again = BackupCoverage::import('acronis', $this->journal());
        $this->assertSame(0, $again['runs']);
        $this->assertSame(4, $this->runCount());
        BackupCoverage::reset();
        $this->assertSame($status, BackupCoverage::assetBackupStatus($this->server));

        $runs = BackupCoverage::assetBackupRuns($this->server);
        $this->assertNotNull($runs);
        $this->assertCount(3, $runs, 'Nom court et nom complet du serveur, pas l\'ordinateur caché.');
        $this->assertSame(
            ['date', 'started_at', 'duration_seconds', 'result', 'size_bytes', 'source', 'origin', 'job'],
            array_keys($runs[0])
        );
        $this->assertSame(
            [Rules::RESULT_SUCCESS, Rules::RESULT_FAILED, Rules::RESULT_SUCCESS],
            array_column($runs, 'result'),
            'De la plus récente à la plus ancienne.'
        );
        $this->assertSame([3600, 3600, 3600], array_column($runs, 'duration_seconds'));
        $this->assertSame([3_000_000_000, null, 2_000_000_000], array_column($runs, 'size_bytes'));
        $this->assertSame(['acronis'], array_values(array_unique(array_column($runs, 'source'))));
        $this->assertSame('csv', $runs[0]['origin']);
        $this->assertSame('Nuit', $runs[0]['job']);
        $this->assertCount(1, BackupCoverage::assetBackupRuns($this->server, 1) ?? []);

        // Supprimer l'import efface la photographie, pas l'historique.
        $this->assertTrue(BackupCoverage::clear('acronis'));
        $this->assertSame(4, $this->runCount());
    }

    public function testVeeamRestorePointsAreRuns(): void
    {
        $page = static fn (array $data): array => ['status' => 200, 'retry_after' => 0, 'body' => (string) json_encode([
            'data' => $data, 'pagination' => ['total' => count($data), 'count' => count($data), 'skip' => 0],
        ])];
        $name = $this->host('srv');
        $now = $this->now;
        $client = new VeeamClient(
            'https://veeam.exemple.test:9419',
            'EXEMPLE\\lecteur',
            'mot-de-passe-fictif-1637',
            VeeamClient::DEFAULT_API_VERSION,
            static function (string $method, string $url) use ($page, $name, $now): array {
                if ($method === 'POST') {
                    return ['status' => 200, 'body' => '{"access_token":"jeton-fictif"}', 'retry_after' => 0];
                }

                return str_contains($url, VeeamClient::RESTORE_POINTS_PATH)
                    ? $page([
                        ['name' => $name, 'creationTime' => gmdate('Y-m-d\TH:i:s\Z', $now - 3600)],
                        ['name' => $name, 'creationTime' => gmdate('Y-m-d\TH:i:s\Z', $now - 90000)],
                    ])
                    : $page([]);
            }
        );
        $result = BackupCoverage::importFromVeeam($client);
        $this->assertSame('', $result['error']);
        $this->assertSame(2, $result['runs']);
        $this->assertSame(0, BackupCoverage::importFromVeeam($client)['runs'], 'Relecture : rien de neuf.');
    }

    public function testRetentionDropsAndPurgesOldRuns(): void
    {
        $old = "host;end time;result\n" . $this->host('srv') . ';' . $this->at(24 * 100) . ";Success\n"
            . $this->host('srv') . ';' . $this->at(24 * 10) . ";Success\n";
        BackupCoverage::setSettings(['history_days' => 30]);
        $this->assertSame(1, BackupCoverage::import('commvault', $old)['runs'], 'Exécution de 100 jours ignorée.');

        BackupCoverage::setSettings(['history_days' => 365]);
        $this->assertSame(1, BackupCoverage::import('commvault', $old)['runs']);
        $this->assertSame(2, $this->runCount());
        $settings = BackupCoverage::setSettings(['history_days' => 60]);
        $this->assertSame(60, $settings['history_days']);
        $this->assertSame(Rules::SCOPE_CRITICAL_SERVERS, $settings['scope'], 'Les autres réglages restent.');
        $this->assertSame(1, $this->runCount(), 'Conservation raccourcie : purge immédiate.');
    }

    public function testRightsAndRendering(): void
    {
        BackupCoverage::import('synology', $this->journal());
        $this->assertNull(BackupCoverage::assetBackupRuns($this->hidden), 'Actif hors des entités de la session.');
        $this->assertNull(BackupCoverage::assetBackupRuns(new \Computer()), 'Objet vide.');
        $this->assertNull(BackupCoverage::historyData(\User::class, (int) $this->server->getID()));
        $this->assertNull(BackupCoverage::historyData(\Computer::class, (int) $this->hidden->getID()));

        $data = BackupCoverage::historyData(\Computer::class, (int) $this->server->getID());
        $this->assertNotNull($data);
        $this->assertSame(['success' => 2, 'warning' => 0, 'failed' => 1, 'unknown' => 0], $data['counts']);
        $this->assertSame('', BackupCoverage::formatSize(null));
        $this->assertNotSame('', $data['runs'][0]['size_label'], 'Taille donnée par le fichier.');
        $html = TemplateRenderer::getInstance()->render('@grcmanager/backup_history.html.twig', $data);
        $this->assertStringContainsString('id="grc-backup-history-list"', $html);
        $this->assertSame(1, substr_count($html, 'data-result="failed"'));
        $this->assertStringContainsString($this->host('srv'), $html);

        $page = BackupCoverage::pageData();
        $serverId = (int) $this->server->getID();
        $row = array_values(array_filter($page['rows'], fn (array $r): bool => $r['id'] === $serverId));
        $this->assertNotSame('', $row[0]['history_url'] ?? '');

        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = 0;
        BackupCoverage::reset();
        $this->assertNull(BackupCoverage::assetBackupRuns($this->server), 'Sans le droit de la rubrique des actifs.');
        $this->assertNull(BackupCoverage::historyData(\Computer::class, (int) $this->server->getID()));
        $denied = TemplateRenderer::getInstance()->render(
            '@grcmanager/backup_history.html.twig',
            ['denied' => true, 'back_url' => BackupCoverage::getSearchURL()]
        );
        $this->assertStringContainsString('id="grc-backup-history-denied"', $denied);
        $this->assertStringNotContainsString('grc-backup-history-list', $denied);
    }
}
