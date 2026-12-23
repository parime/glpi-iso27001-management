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
use GlpiPlugin\Grcmanager\Services\SupplierPosture\SystemPostureProbe;

/**
 * Issue #875 (couverture) : sonde passive réelle face à un réseau simulé. Poignée de main TLS avec
 * un serveur local (127.0.0.9, port 443) au certificat auto-signé : certificat lu mais non reconnu ;
 * nom interne refusé par la politique des connexions sortantes ; port fermé. RDAP : annuaire posé
 * dans la sonde (l'annuaire de l'IANA n'est jamais demandé), domaine absent de l'annuaire, serveur
 * RDAP injoignable. Aucun appel à Internet ni au DNS public.
 */
final class SystemPostureProbeTest extends GrcmanagerIntegrationTestCase
{
    use LocalNetworkServer;

    private const TLS_HOST = '127.0.0.9';

    /** Serveur TLS minimal : accepte les poignées de main, ne répond rien. */
    private const TLS_SERVER = <<<'PHP'
        $context = stream_context_create(['ssl' => ['local_cert' => $argv[2]]]);
        $server = @stream_socket_server(
            'ssl://' . $argv[1] . ':443',
            $errno,
            $error,
            STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
            $context
        );
        if ($server === false) {
            echo 'bind ' . $error . "\n";
            exit(1);
        }
        echo "ready\n";
        while (true) {
            $client = @stream_socket_accept($server, 60);
            if (is_resource($client)) {
                fclose($client);
            }
        }
        PHP;

    private string $pem = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('openssl_pkey_new')) {
            self::markTestSkipped('OpenSSL indisponible.');
        }
    }

    protected function tearDown(): void
    {
        $this->stopLocalServers();
        if ($this->pem !== '') {
            @unlink($this->pem);
        }
        parent::tearDown();
    }

    /** Certificat auto-signé fictif (organisation « PHPU Autorite fictive »), clé comprise. */
    private function selfSignedPem(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $dn = ['commonName' => 'phpu.example.test', 'organizationName' => 'PHPU Autorite fictive'];
        $csr = openssl_csr_new($dn, $key, ['digest_alg' => 'sha256']);
        $this->assertNotFalse($csr);
        $certificate = openssl_csr_sign($csr, null, $key, 30, ['digest_alg' => 'sha256']);
        $this->assertNotFalse($certificate);
        openssl_x509_export($certificate, $certPem);
        openssl_pkey_export($key, $keyPem);
        $this->pem = (string) tempnam(sys_get_temp_dir(), 'grctls');
        file_put_contents($this->pem, $certPem . $keyPem);

        return $this->pem;
    }

    private static function withBootstrap(SystemPostureProbe $probe, array $bootstrap): SystemPostureProbe
    {
        $property = new \ReflectionProperty(SystemPostureProbe::class, 'bootstrap');
        $property->setValue($probe, $bootstrap);

        return $probe;
    }

    public function testTlsHandshakeReadsAnUntrustedCertificate(): void
    {
        Http::setAllowPrivateNetworks(true);
        $this->startLocalServer(self::TLS_SERVER, [self::TLS_HOST, $this->selfSignedPem()]);

        $probe = new SystemPostureProbe();
        $result = $probe->tls(self::TLS_HOST);

        $this->assertSame('ok', $result['status']);
        $this->assertFalse($result['trusted'], 'Certificat auto-signé : non reconnu.');
        $this->assertSame('PHPU Autorite fictive', $result['issuer']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $result['expires']);
        $this->assertStringStartsWith('TLS', $result['protocol']);
        $this->assertSame(2, $probe->requests, 'Deux poignées de main : lecture puis vérification.');
    }

    public function testInternalOrClosedHostsAreNotRead(): void
    {
        Http::setAllowPrivateNetworks(false);
        $probe = new SystemPostureProbe();
        $internal = $probe->tls('intranet.localhost');
        $this->assertSame('internal', $internal['status']);
        $this->assertSame('intranet.localhost', $internal['host']);
        $this->assertSame('internal', $probe->tls(self::TLS_HOST)['status']);
        $this->assertSame('unreachable', $probe->tls('nom invalide')['status'], 'Adresse refusée.');
        $this->assertSame(0, $probe->requests, 'Aucune connexion tentée.');

        // Adresses internes permises, mais aucun serveur à l'écoute.
        Http::setAllowPrivateNetworks(true);
        $closed = $probe->tls('127.0.0.11');
        $this->assertSame('unreachable', $closed['status']);
        $this->assertFalse($closed['trusted']);
        $this->assertNull($closed['expires']);
    }

    public function testRdapUsesTheDirectoryAlreadyRead(): void
    {
        Http::setAllowPrivateNetworks(true);
        $probe = self::withBootstrap(new SystemPostureProbe(), [
            'services' => [
                [['test'], ['https://127.0.0.11:8443/rdap/']],
                [['example'], ['http://127.0.0.11/sans-tls/']],
            ],
        ]);

        // Domaine absent de l'annuaire, ou serveur annoncé sans HTTPS : aucune requête.
        $this->assertSame(['status' => 'unavailable', 'expires' => null], $probe->rdap('fournisseur.invalid'));
        $this->assertSame(['status' => 'unavailable', 'expires' => null], $probe->rdap('fournisseur.example'));
        $this->assertSame(0, $probe->requests);

        // Serveur RDAP annoncé mais injoignable : inconnu, une seule requête.
        $this->assertSame(['status' => 'unavailable', 'expires' => null], $probe->rdap('fournisseur.test'));
        $this->assertSame(1, $probe->requests);
    }
}
