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
use CronTask;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Install\BackupCoverageTables;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig;

/**
 * Issue #958 : lecture planifiée de Veeam (action automatique « backupveeamread », désactivée par
 * défaut) contre un faux serveur Veeam local (php -S), bâti sur la documentation officielle de
 * l'API REST 1.3-rev2 (https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev2/tag/SectionOverview
 * pour POST /api/oauth2/token, https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev2/tag/Restore-Points
 * pour GET /api/v1/restorePoints, réponses { data, pagination }). L'option « sans proxy de GLPI »
 * (#1735) s'applique aussi à la lecture planifiée. Assertions sur des codes et des nombres.
 */
final class VeeamScheduledReadTest extends GrcmanagerIntegrationTestCase
{
    /** @var resource|null */
    private $server = null;
    private string $workDir = '';

    /** @var array<string, mixed> */
    private array $savedProxy = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $CFG_GLPI;
        foreach (['proxy_name', 'proxy_port', 'proxy_user', 'proxy_passwd'] as $key) {
            $this->savedProxy[$key] = $CFG_GLPI[$key] ?? null;
        }
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;
        foreach ($this->savedProxy as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        if ($this->workDir !== '' && is_dir($this->workDir)) {
            foreach (glob($this->workDir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($this->workDir);
        }
        BackupCoverage::reset();
        parent::tearDown();
    }

    public function testScheduledReadingIsOffByDefaultThenReadsTheChosenEntity(): void
    {
        global $CFG_GLPI;
        if (!function_exists('proc_open') || !empty($CFG_GLPI['proxy_name'])) {
            self::markTestSkipped('proc_open unavailable or proxy already configured.');
        }
        $host = 'srv-veeam-planifie-' . bin2hex(random_bytes(3));
        $computer = (int) (new Computer())->add(['name' => $host, 'entities_id' => 0]);
        $this->assertGreaterThan(0, $computer);
        $port = $this->startVeeam($host);
        Http::setAllowPrivateNetworks(true);
        if (class_exists(\Glpi\Toolbox\HttpClient::class) && !Http::glpiAllowsPrivateNetworks()) {
            self::markTestSkipped('GLPI 12: the plugin context is not allowed to reach private networks.');
        }
        $url = 'http://127.0.0.1:' . $port;
        $saved = VeeamConfig::save($url, 'EXEMPLE\\lecteur', 'mot-de-passe-fictif', '1.3-rev2', false);
        $this->assertTrue($saved['saved']);

        // Désactivée par défaut : aucune requête.
        $task = new CronTask();
        $this->assertTrue((bool) $task->getFromDBbyName(BackupCoverage::class, BackupCoverage::CRON_VEEAM));
        $this->assertSame(CronTask::STATE_DISABLE, (int) $task->fields['state']);
        $this->assertFalse(VeeamConfig::scheduleEnabled());
        $this->assertSame(0, BackupCoverage::cronBackupveeamread($task));
        $this->assertSame([], $this->requests());

        // Entité inaccessible ou absente : rien n'est enregistré.
        $this->assertFalse(VeeamConfig::saveSchedule(true, 99999999)['saved']);
        $this->assertFalse(VeeamConfig::scheduleEnabled());

        // Activée sur l'entité racine : l'action automatique suit l'interrupteur et lit Veeam.
        $this->assertTrue(VeeamConfig::saveSchedule(true, 0)['saved']);
        $this->assertTrue($task->getFromDBbyName(BackupCoverage::class, BackupCoverage::CRON_VEEAM));
        $this->assertSame(CronTask::STATE_WAITING, (int) $task->fields['state']);
        $this->assertSame(1, BackupCoverage::cronBackupveeamread($task));
        $methods = array_column($this->requests(), 'method');
        // Jeton, points de restauration, travaux, puis éventuellement d'autres lectures, toutes en GET.
        $this->assertSame(['POST', 'GET', 'GET'], array_slice($methods, 0, 3));
        $this->assertSame(['POST'], array_values(array_unique(array_diff($methods, ['GET']))));
        $last = VeeamConfig::lastScheduledRun();
        $this->assertSame('', $last['error']);
        $this->assertSame(1, $last['imported']);
        // Rangé dans l'entité choisie ; l'ordinateur est rapproché par son nom à l'affichage.
        $this->assertSame(1, countElementsInTable(BackupCoverageTables::HOSTS, [
            'entities_id' => 0, 'source' => 'veeam', 'host' => $host,
        ]));

        // Proxy de GLPI injoignable : la lecture planifiée échoue, sauf avec l'option sans proxy (#1735).
        $CFG_GLPI['proxy_name'] = '127.0.0.1';
        $CFG_GLPI['proxy_port'] = $this->closedPort();
        $CFG_GLPI['proxy_user'] = '';
        $CFG_GLPI['proxy_passwd'] = '';
        $before = count($this->requests());
        $this->assertSame(0, BackupCoverage::cronBackupveeamread($task));
        $this->assertNotSame('', VeeamConfig::lastScheduledRun()['error']);
        $this->assertCount($before, $this->requests(), 'Le faux Veeam n\'est pas joint par le proxy.');
        $this->assertTrue(VeeamConfig::save($url, 'EXEMPLE\\lecteur', '', '1.3-rev2', false, true)['saved']);
        $this->assertSame(1, BackupCoverage::cronBackupveeamread($task));
        $this->assertGreaterThanOrEqual($before + 3, count($this->requests()));
        $this->assertSame('', VeeamConfig::lastScheduledRun()['error']);

        // Désactivée de nouveau : l'action automatique est désactivée.
        $this->assertTrue(VeeamConfig::saveSchedule(false, 0)['saved']);
        $this->assertTrue($task->getFromDBbyName(BackupCoverage::class, BackupCoverage::CRON_VEEAM));
        $this->assertSame(CronTask::STATE_DISABLE, (int) $task->fields['state']);
    }

    private function closedPort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            self::markTestSkipped('No free local port.');
        }
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    /**
     * Faux Veeam : jeton, un point de restauration récent pour $host, un travail réussi. Chaque
     * requête est journalisée (méthode, chemin, révision de l'API).
     */
    private function startVeeam(string $host): int
    {
        $this->workDir = sys_get_temp_dir() . '/grcmanager-veeam-cron-' . bin2hex(random_bytes(4));
        mkdir($this->workDir);
        $port = $this->closedPort();
        $point = json_encode([
            'data'       => [[
                'name'         => $host,
                'creationTime' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600),
                'platformName' => 'VMware',
                'type'         => 'Increment',
            ]],
            'pagination' => ['total' => 1, 'count' => 1, 'skip' => 0, 'limit' => 500],
        ]);
        $jobs = json_encode([
            'data'       => [[
                'name' => 'Travail planifie de test', 'type' => 'Backup', 'lastResult' => 'Success',
                'lastRun' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600), 'objectsCount' => 1,
            ]],
            'pagination' => ['total' => 1, 'count' => 1, 'skip' => 0, 'limit' => 500],
        ]);
        file_put_contents($this->workDir . '/router.php', "<?php\n"
            . '$path = (string) parse_url($_SERVER[\'REQUEST_URI\'], PHP_URL_PATH);' . "\n"
            . 'file_put_contents(__DIR__ . \'/requests.log\', json_encode([\'method\' => $_SERVER[\'REQUEST_METHOD\'], '
            . '\'path\' => $path]) . "\n", FILE_APPEND);' . "\n"
            . 'header(\'Content-Type: application/json; charset=utf-8\');' . "\n"
            . 'if ($path === \'/api/oauth2/token\') { echo \'{"access_token":"jeton-fictif","expires_in":900}\'; '
            . 'return true; }' . "\n"
            . 'if ($path === \'/api/v1/restorePoints\') { echo ' . var_export((string) $point, true)
            . '; return true; }'
            . "\n"
            . 'if ($path === \'/api/v1/jobs/states\') { echo ' . var_export((string) $jobs, true) . '; return true; }'
            . "\n"
            . 'http_response_code(404); echo \'{}\'; return true;' . "\n");
        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $this->workDir . '/router.php'],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $this->workDir . '/out.log', 'a'],
                2 => ['file', $this->workDir . '/out.log', 'a'],
            ],
            $pipes
        );
        for ($i = 0; $i < 50; $i++) {
            $probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($probe !== false) {
                fclose($probe);

                return $port;
            }
            usleep(100000);
        }
        self::markTestSkipped('The local PHP server did not start.');
    }

    /** @return list<array{method: string, path: string}> */
    private function requests(): array
    {
        $file = $this->workDir . '/requests.log';
        if (!is_file($file)) {
            return [];
        }

        return array_values(array_map(
            static fn (string $line): array => json_decode($line, true),
            array_filter(explode("\n", (string) file_get_contents($file)))
        ));
    }
}
