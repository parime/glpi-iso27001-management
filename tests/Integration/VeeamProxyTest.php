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

use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamClient;

/**
 * Issue #1735 : serveur Veeam à une adresse interne et proxy réglé dans GLPI qui ne le joint pas.
 * Deux petits serveurs locaux (php -S) qui journalisent chaque requête :
 * - un faux proxy, qui répond à toute requête la page d'erreur 502 de Squid (en-têtes X-Squid-Error
 *   et Via, corps HTML), comme dans l'issue ;
 * - un faux serveur Veeam, qui délivre un jeton (POST /api/oauth2/token, réponse JSON avec
 *   access_token, section Authorization de la documentation officielle :
 *   https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev2/tag/SectionOverview).
 * Avec le proxy, l'erreur est « proxy » et Veeam n'est jamais appelé ; avec l'option sans proxy, le
 * faux Veeam est appelé directement et le proxy ne l'est plus. Le vrai client du cœur (Guzzle en
 * GLPI 11, HttpClient en GLPI 12) est utilisé. Assertions sur des codes, jamais sur des libellés.
 */
final class VeeamProxyTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<resource> */
    private array $servers = [];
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
        foreach ($this->servers as $server) {
            if (is_resource($server)) {
                proc_terminate($server);
                proc_close($server);
            }
        }
        if ($this->workDir !== '' && is_dir($this->workDir)) {
            foreach (glob($this->workDir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($this->workDir);
        }
        parent::tearDown();
    }

    public function testProxyErrorPageAndDirectCallWithoutTheProxy(): void
    {
        global $CFG_GLPI;
        if (!function_exists('proc_open') || !empty($CFG_GLPI['proxy_name'])) {
            self::markTestSkipped('proc_open unavailable or proxy already configured.');
        }
        $this->workDir = sys_get_temp_dir() . '/grcmanager-veeam-proxy-' . bin2hex(random_bytes(4));
        mkdir($this->workDir);
        $proxyPort = $this->startServer('proxy', <<<'PHP'
http_response_code(502);
header('Content-Type: text/html;charset=utf-8');
header('X-Squid-Error: ERR_CONNECT_FAIL 110');
header('Via: 1.1 proxy-de-test (squid/6.10)');
echo '<!DOCTYPE html PUBLIC "-//W3C//DTD HTML 4.01//EN"><html><head>'
    . '<title>ERROR: The requested URL could not be retrieved</title></head><body></body></html>';
PHP);
        $veeamPort = $this->startServer('veeam', <<<'PHP'
header('Content-Type: application/json; charset=utf-8');
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_ends_with($path, '/api/oauth2/token')) {
    echo json_encode(['access_token' => 'jeton-fictif', 'token_type' => 'bearer', 'expires_in' => 900]);
    return true;
}
http_response_code(404);
echo '{}';
PHP);
        Http::setAllowPrivateNetworks(true);
        if (class_exists(\Glpi\Toolbox\HttpClient::class) && !Http::glpiAllowsPrivateNetworks()) {
            self::markTestSkipped('GLPI 12: the plugin context is not allowed to reach private networks.');
        }
        $CFG_GLPI['proxy_name'] = '127.0.0.1';
        $CFG_GLPI['proxy_port'] = $proxyPort;
        $CFG_GLPI['proxy_user'] = '';
        $CFG_GLPI['proxy_passwd'] = '';
        $base = 'http://127.0.0.1:' . $veeamPort;

        // Par le proxy de GLPI : page 502 du proxy, erreur « proxy », Veeam jamais atteint.
        $proxied = new VeeamClient($base, 'EXEMPLE\\lecteur', 'mot-de-passe-fictif', '1.3-rev2');
        self::assertSame(VeeamClient::ERROR_PROXY, $proxied->test());
        self::assertSame(502, $proxied->diagnostic()['status']);
        self::assertTrue($proxied->diagnostic()['proxy']);
        self::assertCount(1, $this->requests('proxy'));
        self::assertSame([], $this->requests('veeam'));
        $message = BackupCoverage::veeamErrorMessage(VeeamClient::ERROR_PROXY, $proxied->diagnostic());
        self::assertStringContainsString('502', $message);
        self::assertStringNotContainsString('mot-de-passe-fictif', $message);

        // Option « sans proxy » : appel direct du faux Veeam, le proxy n'est plus sollicité.
        $direct = new VeeamClient($base, 'EXEMPLE\\lecteur', 'mot-de-passe-fictif', '1.3-rev2', null, true);
        self::assertSame('', $direct->test());
        self::assertFalse($direct->diagnostic()['proxy']);
        self::assertCount(1, $this->requests('proxy'));
        $calls = $this->requests('veeam');
        self::assertCount(1, $calls);
        self::assertSame('POST', $calls[0]['method']);
        $headers = array_change_key_case((array) $calls[0]['headers']);
        self::assertSame('1.3-rev2', $headers['x-api-version'] ?? null);
    }

    /**
     * Serveur local journalisant chaque requête (méthode, adresse, en-têtes) puis exécutant $code.
     */
    private function startServer(string $name, string $code): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            self::markTestSkipped('No free local port.');
        }
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $router = $this->workDir . '/' . $name . '.php';
        file_put_contents($router, "<?php\n" . '$entry = json_encode([\'uri\' => $_SERVER[\'REQUEST_URI\'], '
            . '\'method\' => $_SERVER[\'REQUEST_METHOD\'], \'headers\' => getallheaders()]);' . "\n"
            . 'file_put_contents(__DIR__ . \'/' . $name . '.log\', $entry . "\n", FILE_APPEND);' . "\n"
            . $code . "\nreturn true;\n");
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $this->workDir . '/' . $name . '.out', 'a'],
                2 => ['file', $this->workDir . '/' . $name . '.out', 'a'],
            ],
            $pipes
        );
        if (!is_resource($server)) {
            self::markTestSkipped('The local PHP server did not start.');
        }
        $this->servers[] = $server;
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

    /** @return list<array{uri: string, method: string, headers: array<string, string>}> */
    private function requests(string $name): array
    {
        $file = $this->workDir . '/' . $name . '.log';
        if (!is_file($file)) {
            return [];
        }

        return array_values(array_map(
            static fn (string $line): array => json_decode($line, true),
            array_filter(explode("\n", (string) file_get_contents($file)))
        ));
    }
}
