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

use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #658 : point de passage unique des appels HTTP sortants (Compat\Http), avec le vrai client
 * du cœur (GLPI 11 ou 12). Schémas autres que http(s) et adresses internes refusés avant tout appel
 * réseau ; redirection jamais suivie et en-têtes d'authentification GLPI jamais transmis, vérifiés
 * contre un petit serveur local (php -S) qui journalise chaque requête reçue. Assertions sur des
 * codes d'erreur, jamais sur des textes traduits (CI en anglais, instance de dev en français).
 */
final class HttpTest extends GrcmanagerIntegrationTestCase
{
    /** @var resource|null */
    private $server = null;
    private string $workDir = '';

    protected function tearDown(): void
    {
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
        parent::tearDown();
    }

    public function testSchemeOtherThanHttpIsRefusedWithoutNetworkCall(): void
    {
        $urls = ['ftp://example.com/x', 'file:///etc/passwd', 'gopher://example.com/', 'dict://example.com:11211/'];
        foreach ($urls as $url) {
            $error = null;
            $response = Http::request($url, [], $error);
            self::assertSame(0, $response['status'], $url);
            self::assertSame(Http::ERROR_SCHEME, $error, $url);
            self::assertSame('', Http::getContent($url));
        }
    }

    public function testInternalAddressIsRefusedByDefaultWithoutNetworkCall(): void
    {
        Http::setAllowPrivateNetworks(false);
        self::assertFalse(Http::allowsPrivateNetworks());

        // Un serveur écoute bel et bien : le refus a lieu avant toute connexion (journal vide).
        $port = $this->startServer();
        $urls = ["http://127.0.0.1:$port/ok", "http://localhost:$port/ok", "http://[::ffff:127.0.0.1]:$port/ok"];
        foreach ($urls as $url) {
            $error = null;
            self::assertSame(0, Http::request($url, [], $error)['status'], $url);
            self::assertSame(Http::ERROR_INTERNAL, $error, $url);
        }
        $error = null;
        self::assertSame('', Http::getContent('http://169.254.169.254/latest/meta-data/', $error));
        self::assertSame(Http::ERROR_INTERNAL, $error);
        self::assertSame([], $this->requests(), 'Aucune requête ne doit atteindre une adresse interne.');

        Http::setAllowPrivateNetworks(true);
        self::assertTrue(Http::allowsPrivateNetworks());
    }

    public function testGlpiAllowlistControlsSchemeAndHostButNotThePort(): void
    {
        if (!method_exists(\Toolbox::class, 'isUrlSafe')) {
            self::markTestSkipped('GLPI 12: no server-side URL allowlist (Toolbox::isUrlSafe() removed).');
        }
        // Aucun appel réseau : seul le contrôle de la liste est exercé.
        self::assertSame(
            'https://allowlist.example.test/x?a=1',
            Http::normalizeForAllowlist('https://user:secret@allowlist.example.test:8443/x?a=1#frag')
        );
        self::assertSame('http://[2001:db8::1]/x', Http::normalizeForAllowlist('http://[2001:db8::1]:8080/x'));
        self::assertNull(Http::normalizeForAllowlist('pas une adresse'));

        // Liste par défaut du cœur : un port explicite sur un hôte permis ne bloque pas le connecteur.
        if (Http::isAllowedByGlpi('https://allowlist.example.test/x')) {
            self::assertTrue(Http::isAllowedByGlpi('https://allowlist.example.test:8443/x'));
            self::assertNotSame(
                Http::ERROR_ALLOWLIST,
                Http::checkUrl('https://allowlist.example.test:8443/x', false, true)
            );
        }

        // Liste restreinte par l'administrateur : un autre hôte est refusé, avec ou sans port.
        $only = ['#^https://only\.example\.test/#'];
        self::assertTrue(Http::isAllowedByGlpi('https://only.example.test/api', $only));
        self::assertTrue(Http::isAllowedByGlpi('https://only.example.test:9443/api', $only));
        self::assertFalse(Http::isAllowedByGlpi('https://other.example.test/api', $only));
        self::assertFalse(Http::isAllowedByGlpi('https://other.example.test:9443/api', $only));
        self::assertFalse(Http::isAllowedByGlpi('http://only.example.test/api', $only), 'protocole contrôlé');

        // Le message ne cite que l'hôte, jamais le chemin ni la requête (clé d'API).
        $url = 'https://other.example.test:9443/fictif?apikey=PHPUnit';
        self::assertStringContainsString('other.example.test', Http::allowlistMessage($url));
        self::assertStringNotContainsString('apikey', Http::allowlistMessage($url));
    }

    public function testRedirectIsNotFollowedAndGlpiTokensAreNeverSent(): void
    {
        $port = $this->startServer();
        Http::setAllowPrivateNetworks(true);
        $glpi12 = class_exists(\Glpi\Toolbox\HttpClient::class);

        $error = null;
        $response = Http::request("http://127.0.0.1:$port/redirect", [], $error);
        self::assertSame(0, $response['status']);
        if ($glpi12 && !Http::glpiAllowsPrivateNetworks()) {
            // GLPI 12 : le cœur refuse aussi les réseaux privés tant que la constante ne cite pas le
            // plugin ; le plugin le détecte et n'appelle rien.
            self::assertSame(Http::ERROR_GLPI_CONTEXT, $error);
            self::assertSame([], $this->requests());

            return;
        }
        self::assertStringStartsWith(Http::ERROR_REDIRECT, (string) $error);
        // La cible de la redirection n'est jamais appelée.
        self::assertSame(['/redirect'], array_column($this->requests(), 'uri'));

        $response = Http::request("http://127.0.0.1:$port/ok", [
            'Session-Token' => 'secret-session', 'App-Token' => 'secret-app', 'Cookie' => 'glpi=1', 'X-Test' => 'kept',
        ], $error);
        self::assertNull($error);
        self::assertSame(200, $response['status']);
        self::assertSame('ok', $response['body']);
        $requests = $this->requests();
        $last = end($requests);
        $headers = array_change_key_case((array) ($last['headers'] ?? []));
        self::assertSame('kept', $headers['x-test'] ?? null);
        self::assertArrayNotHasKey('session-token', $headers);
        self::assertArrayNotHasKey('app-token', $headers);
        self::assertArrayNotHasKey('cookie', $headers);
        self::assertStringStartsWith('GLPI-grcmanager/', (string) ($headers['user-agent'] ?? ''));

        // Code d'erreur de l'API renvoyé tel quel (Have I Been Pwned : 404 = aucune fuite).
        $response = Http::request("http://127.0.0.1:$port/missing", [], $error);
        self::assertSame(404, $response['status']);
        self::assertStringStartsWith(Http::ERROR_STATUS, (string) $error);
        self::assertNotContains('/target', array_column($this->requests(), 'uri'));
    }

    /**
     * Issue #1513 : adresses refusées avant tout appel, sans résolution DNS : identifiants dans
     * l'adresse, caractères interdits dans l'hôte, écritures numériques d'une adresse IP, noms
     * locaux, et adresses IP internes sous toutes leurs formes.
     */
    public function testMalformedAndDisguisedAddressesAreRefused(): void
    {
        $refused = [
            'https://user:secret@example.com/'  => Http::ERROR_HOST,
            'https://user@example.com/'         => Http::ERROR_HOST,
            'https://exa_mple%2e.com/'          => Http::ERROR_HOST,
            'http://2130706433/'                => Http::ERROR_HOST,
            'http://0x7f.1/'                    => Http::ERROR_HOST,
            'http://017700000001/'              => Http::ERROR_HOST,
            'http:///nohost'                    => Http::ERROR_SCHEME,
            'http://intranet.local/'            => Http::ERROR_INTERNAL,
            'http://nas.home.arpa/'             => Http::ERROR_INTERNAL,
            'http://169.254.169.254/latest/'    => Http::ERROR_INTERNAL,
            'http://[::ffff:10.0.0.1]/'         => Http::ERROR_INTERNAL,
            'http://[fe80::1]/'                 => Http::ERROR_INTERNAL,
            'http://224.0.0.1/'                 => Http::ERROR_INTERNAL,
            'http://100.64.0.1/'                => Http::ERROR_INTERNAL,
        ];
        foreach ($refused as $url => $code) {
            self::assertSame($code, Http::checkUrl($url, false, false), $url);
        }
        // Adresses publiques littérales : acceptées sans résolution ni épinglage.
        $resolved = 'unchanged';
        self::assertNull(Http::checkUrl('https://198.51.100.20:8443/api', true, false, $resolved));
        self::assertNull($resolved);
        self::assertNull(Http::checkUrl('https://[2001:4860:4860::8888]/', false, false));
        // Réseaux internes autorisés par l'administrateur : seuls les noms locaux et IP internes passent.
        self::assertNull(Http::checkUrl('http://intranet.local/', false, true));
        self::assertNull(Http::checkUrl('http://10.0.0.1/', false, true));
        self::assertSame(Http::ERROR_HOST, Http::checkUrl('http://2130706433/', false, true));

        self::assertTrue(Http::isInternalIp('not an ip'));
        self::assertTrue(Http::isInternalIp('[::1]'));
        self::assertTrue(Http::isInternalIp('ff02::1'));
        self::assertFalse(Http::isInternalIp('2001:4860:4860::8888'));
        self::assertFalse(Http::isInternalIp('8.8.8.8'));
    }

    /**
     * Issue #1513 : un nom résolu en adresse interne est refusé ; autorisé, il est épinglé sur
     * l'adresse contrôlée. Le nom de la machine qui exécute les tests est résolu par le fichier
     * hosts (aucun DNS externe).
     */
    public function testResolvedNamesArePinnedOnTheCheckedAddress(): void
    {
        global $CFG_GLPI;
        if (!empty($CFG_GLPI['proxy_name'])) {
            self::markTestSkipped('Proxy configured: resolution is left to the proxy.');
        }
        $resolved = null;
        self::assertNull(Http::checkUrl('http://localhost/', true, true, $resolved));
        self::assertContains($resolved, ['127.0.0.1', '::1']);

        $host = strtolower((string) gethostname());
        $ips = gethostbynamel($host) ?: [];
        if ($host === '' || $ips === [] || !Http::isInternalIp($ips[0]) || str_contains($host, '.')) {
            self::markTestSkipped('The host name of this machine does not resolve to an internal address.');
        }
        self::assertSame(Http::ERROR_INTERNAL, Http::checkUrl('http://' . $host . '/', true, false));
        $resolved = null;
        self::assertNull(Http::checkUrl('http://' . $host . '/', true, true, $resolved));
        self::assertContains($resolved, $ips);
    }

    /**
     * Issue #1513 : corps envoyé tel quel (POST d'un formulaire OAuth), en-têtes de la réponse rendus
     * en minuscules, délai « Retry-After » d'une réponse 429, connexion épinglée sur l'adresse
     * résolue d'un nom, et échec de connexion rendu comme une erreur de transport.
     */
    public function testPostBodyResponseHeadersPinningAndTransportErrors(): void
    {
        $port = $this->startServer();
        Http::setAllowPrivateNetworks(true);
        if (class_exists(\Glpi\Toolbox\HttpClient::class) && !Http::glpiAllowsPrivateNetworks()) {
            $error = null;
            Http::send('POST', "http://localhost:$port/ok", [], $error, 5, 'a=1');
            self::assertSame(Http::ERROR_GLPI_CONTEXT, $error);
            self::assertNotSame('', Http::glpi12ContextHint());
            self::assertSame([], $this->requests());

            return;
        }
        self::assertSame('', Http::glpi12ContextHint());

        $error = null;
        $headers = null;
        $response = Http::send(
            'post',
            "http://localhost:$port/ok",
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            $error,
            5,
            'grant_type=client_credentials',
            true,
            $headers
        );
        self::assertNull($error);
        self::assertSame(200, $response['status']);
        $requests = $this->requests();
        $last = end($requests);
        self::assertSame('POST', $last['method'] ?? null);
        self::assertSame('grant_type=client_credentials', $last['body'] ?? null);
        self::assertIsArray($headers);
        self::assertArrayHasKey('content-type', $headers);

        $response = Http::send('GET', "http://127.0.0.1:$port/limited", [], $error, 5, null, true, $headers);
        self::assertSame(429, $response['status']);
        self::assertSame(30, $response['retry_after']);
        self::assertSame('0', $headers['x-rate-limit-remaining'] ?? null);
        self::assertStringStartsWith(Http::ERROR_STATUS, (string) $error);

        // Port fermé : aucune exception, code 0 et erreur de transport.
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $closed = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $response = Http::send('GET', "http://127.0.0.1:$closed/", [], $error, 2);
        self::assertSame(0, $response['status']);
        self::assertStringStartsWith(Http::ERROR_TRANSPORT, (string) $error);
        self::assertSame('', Http::getContent("http://127.0.0.1:$closed/"));
    }

    /**
     * Petit serveur HTTP local : /redirect renvoie une redirection 302 vers /target, /missing un
     * 404, le reste répond « ok ». Chaque requête est journalisée (chemin et en-têtes).
     */
    private function startServer(): int
    {
        global $CFG_GLPI;
        if (!function_exists('proc_open') || !empty($CFG_GLPI['proxy_name'])) {
            self::markTestSkipped('proc_open unavailable or proxy configured.');
        }
        $this->workDir = sys_get_temp_dir() . '/grcmanager-http-' . bin2hex(random_bytes(4));
        mkdir($this->workDir);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            self::markTestSkipped('No free local port.');
        }
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        file_put_contents($this->workDir . '/router.php', <<<'PHP'
<?php
$log = __DIR__ . '/requests.log';
$entry = json_encode([
    'uri' => $_SERVER['REQUEST_URI'], 'headers' => getallheaders(), 'method' => $_SERVER['REQUEST_METHOD'],
    'body' => file_get_contents('php://input'),
]);
file_put_contents($log, $entry . "\n", FILE_APPEND);
if ($_SERVER['REQUEST_URI'] === '/redirect') {
    header('Location: http://127.0.0.1:' . $_SERVER['SERVER_PORT'] . '/target', true, 302);
    return true;
}
if ($_SERVER['REQUEST_URI'] === '/limited') {
    http_response_code(429);
    header('Retry-After: 30');
    header('X-Rate-Limit-Remaining: 0');
    return true;
}
if ($_SERVER['REQUEST_URI'] === '/missing') {
    http_response_code(404);
    return true;
}
echo 'ok';
return true;
PHP);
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
                // La sonde n'envoie aucune requête HTTP : rien n'est journalisé.
                return $port;
            }
            usleep(100000);
        }
        self::markTestSkipped('The local PHP server did not start.');
    }

    /** @return list<array{uri: string, headers: array<string, string>}> */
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
