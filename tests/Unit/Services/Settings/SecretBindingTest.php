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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Settings;

use FilesystemIterator;
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Un secret enregistré ne part que vers la destination pour laquelle il a été saisi : règles du
 * contrôle commun, puis garde sur le code (tout connecteur qui garde un secret doit y passer).
 */
final class SecretBindingTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    /**
     * Pour chaque secret à destination modifiable : réglages de départ, puis autre destination.
     * Un nouveau connecteur doit être ajouté ici (voir testEveryMovableSecretHasASample()).
     *
     * @return array<string, array{0: string, 1: array<string, string>, 2: array<string, string>}>
     */
    public static function movableSecrets(): array
    {
        $a = 'https://a.example.test';
        $b = 'https://b.example.test';
        $url = static fn (string $secret, string $key): array => [$secret, [$key => $a], [$key => $b]];

        return array_column([
            $url('zabbix_api_token', 'zabbix_url'),
            $url('opmanager_api_key', 'opmanager_url'),
            $url('librenms_api_token', 'librenms_url'),
            $url('prtg_api_key', 'prtg_url'),
            $url('centreon_api_token', 'centreon_url'),
            $url('veeam_password', 'veeam_url'),
            $url('uptimekuma_api_key', 'uptimekuma_url'),
            $url('logapi_graylog_secret', 'logapi_graylog_url'),
            $url('logapi_elastic_secret', 'logapi_elastic_url'),
            $url('logapi_splunk_secret', 'logapi_splunk_url'),
            $url('codesecurity_github_token', 'codesecurity_github_url'),
            $url('codesecurity_gitlab_token', 'codesecurity_gitlab_url'),
            $url('codesecurity_forgejo_token', 'codesecurity_forgejo_url'),
            $url('mantra_client_secret', 'mantra_url'),
            $url('dtrack_api_key', 'dtrack_url'),
            $url('tenablesc_access_key', 'tenablesc_url'),
            $url('tenablesc_secret_key', 'tenablesc_url'),
            $url('sentinelone_api_token', 'sentinelone_url'),
            $url('proxmox_token_secret', 'proxmox_url'),
            $url('vcenter_password', 'vcenter_url'),
            ['mfa_okta_token', ['mfa_okta_domain' => 'a.okta.com'], ['mfa_okta_domain' => 'b.example.test']],
            ['vault_bitwarden_secret', ['vault_bitwarden_server' => 'eu'], ['vault_bitwarden_server' => 'us']],
            ['falcon_client_secret', ['falcon_cloud' => 'us-2'], ['falcon_cloud' => 'eu-1']],
            ['eset_password', ['eset_region' => 'de'], ['eset_region' => 'us']],
            ['trendv1_api_key', ['trendv1_region' => 'jp'], ['trendv1_region' => 'eu']],
        ], null, 0);
    }

    /**
     * @param array<string, string> $from
     * @param array<string, string> $to
     */
    #[DataProvider('movableSecrets')]
    public function testAnotherDestinationRequiresTheSecret(string $secretKey, array $from, array $to): void
    {
        $current = $from + [$secretKey => 'chiffre'];

        $values = $to;
        self::assertNull(SecretBinding::guard($current, $values), 'autre destination, sans secret');

        $values = $from;
        self::assertSame([], SecretBinding::guard($current, $values), 'même destination');
        self::assertSame($from, $values);

        $values = $to + [$secretKey => 'nouveau'];
        self::assertSame([], SecretBinding::guard($current, $values), 'autre destination, secret saisi');
        self::assertSame('nouveau', $values[$secretKey]);
        self::assertSame($secretKey, array_key_first($values), 'secret écrit avant son adresse');

        $values = $to;
        self::assertSame([], SecretBinding::guard($from, $values), 'aucun secret enregistré');
    }

    /**
     * @param array<string, string> $from
     * @param array<string, string> $to
     */
    #[DataProvider('movableSecrets')]
    public function testAddressSpellingProtocolPortAndRemoval(string $secretKey, array $from, array $to): void
    {
        $key = (string) array_key_first($from);
        if (!str_starts_with($from[$key], 'https://')) {
            // Région ou domaine : ni protocole ni port à saisir.
            $address = SecretBinding::destinations()[$secretKey]['address'];
            self::assertStringStartsWith('https://', $address($from + ['vault_bitwarden_url' => '']));
            self::assertStringStartsWith('https://', $address($to + ['vault_bitwarden_url' => '']));

            return;
        }
        $current = $from + [$secretKey => 'chiffre'];
        $values = [$key => 'HTTPS://A.Example.TEST/'];
        self::assertSame([], SecretBinding::guard($current, $values), 'même serveur écrit autrement');
        foreach (['http://a.example.test', 'https://a.example.test:8443', 'https://a.example.test.b.test'] as $other) {
            $values = [$key => $other];
            self::assertNull(SecretBinding::guard($current, $values), $other);
        }

        // Secret en base sans adresse (donnée ancienne) : lié à aucune destination.
        if (SecretBinding::destinations()[$secretKey]['address']([$key => '']) === '') {
            $values = [$key => ''];
            self::assertContains($secretKey, SecretBinding::guard($current, $values) ?? []);
            self::assertSame('', $values[$secretKey], 'adresse vidée : secret effacé');
            $orphan = [$key => '', $secretKey => 'chiffre'];
            $values = $from;
            self::assertNull(SecretBinding::guard($orphan, $values));
        } else {
            // Adresse vide : service en ligne par défaut, donc une autre destination.
            $values = [$key => ''];
            self::assertNull(SecretBinding::guard($current, $values));
        }
    }

    public function testBitwardenSelfHostedServerIsADestination(): void
    {
        $current = [
            'vault_bitwarden_server' => 'us', 'vault_bitwarden_url' => '', 'vault_bitwarden_secret' => 'chiffre',
        ];
        $values = ['vault_bitwarden_url' => 'https://vault.example.test'];
        self::assertSame([], SecretBinding::guard($current, $values), 'adresse inutilisée avec le service en ligne');
        $values = ['vault_bitwarden_server' => 'self', 'vault_bitwarden_url' => 'https://vault.example.test'];
        self::assertNull(SecretBinding::guard($current, $values));
        $current = $values + $current;
        $values = ['vault_bitwarden_url' => 'https://autre.example.test'];
        self::assertNull(SecretBinding::guard($current, $values));
    }

    public function testTurningOffCertificateVerificationRequiresTheSecret(): void
    {
        $current = [
            'tenablesc_url' => 'https://a.example.test', 'tenablesc_access_key' => 'x', 'tenablesc_secret_key' => 'y',
        ];
        foreach ([[], ['tenablesc_verify_tls' => '1']] as $verified) {
            $values = ['tenablesc_verify_tls' => '0'];
            self::assertNull(SecretBinding::guard($verified + $current, $values));
        }
        $values = ['tenablesc_verify_tls' => '0', 'tenablesc_access_key' => 'x', 'tenablesc_secret_key' => 'y'];
        self::assertSame([], SecretBinding::guard($current, $values));
        $values = ['tenablesc_verify_tls' => '0'];
        self::assertSame([], SecretBinding::guard(['tenablesc_verify_tls' => '0'] + $current, $values), 'déjà coupée');
        $values = ['tenablesc_verify_tls' => '1'];
        self::assertSame([], SecretBinding::guard(['tenablesc_verify_tls' => '0'] + $current, $values), 'rétablie');
    }

    public function testOrigin(): void
    {
        self::assertSame('https://a.example.test:443', SecretBinding::origin(' HTTPS://A.example.test/chemin '));
        self::assertSame('http://a.example.test:80', SecretBinding::origin('http://a.example.test'));
        self::assertSame('https://[2001:db8::1]:8443', SecretBinding::origin('https://[2001:DB8::1]:8443'));
        self::assertTrue(SecretBinding::sameOrigin('https://a.example.test', 'https://a.example.test:443/x'));
        self::assertFalse(SecretBinding::sameOrigin('http://a.example.test:443', 'https://a.example.test'));
        $unreadable = [
            '', 'a.example.test', 'ftp://a.example.test', 'https://u:p@a.example.test', 'https://b.test\\@a.test',
        ];
        foreach ($unreadable as $bad) {
            self::assertSame('', SecretBinding::origin($bad), $bad);
            self::assertFalse(SecretBinding::sameOrigin($bad, $bad), $bad);
        }
    }

    public function testDecide(): void
    {
        $a = 'https://a.example.test';
        self::assertSame(SecretBinding::KEPT, SecretBinding::decide($a, $a, true, false));
        self::assertSame(SecretBinding::REFUSED, SecretBinding::decide($a, $a, true, false, true));
        self::assertSame(SecretBinding::KEPT, SecretBinding::decide($a, $a, true, true, true));
        self::assertSame(SecretBinding::ERASED, SecretBinding::decide($a, '', true, false, true));
        self::assertSame(SecretBinding::REFUSED, SecretBinding::decide('', $a, true, false));
        self::assertSame(SecretBinding::KEPT, SecretBinding::decide('', $a, false, false));
    }

    public function testEveryMovableSecretHasASample(): void
    {
        $movable = array_keys(array_filter(
            SecretBinding::destinations(),
            static fn (array $destination): bool => $destination['keys'] !== []
        ));
        $samples = array_column(self::movableSecrets(), 0);
        sort($movable);
        sort($samples);
        self::assertSame($movable, $samples);
    }

    /** Tout réglage chiffré (SECURED) déclare sa destination et son enregistrement passe par le contrôle. */
    public function testEverySecuredSettingIsBoundToItsDestination(): void
    {
        $found = [];
        foreach (self::sources() as $path => $code) {
            if (preg_match('/const (?:array )?SECURED\s*=/', $code) !== 1) {
                continue;
            }
            $class = 'GlpiPlugin\\Grcmanager\\' . str_replace('/', '\\', substr($path, 0, -4));
            $found[] = $class;
            self::assertContains($class, SecretBinding::CONNECTORS, "$path : à citer dans SecretBinding::CONNECTORS");
            self::assertTrue(is_subclass_of($class, HasSecretDestinations::class), $path);
            $destinations = $class::secretDestinations();
            self::assertEqualsCanonicalizing($class::SECURED, array_keys($destinations), $path);
            $movable = array_filter($destinations, static fn (array $d): bool => $d['keys'] !== []);
            if ($movable === []) {
                self::assertDoesNotMatchRegularExpression(
                    "/= '[a-z0-9_]+_(?:url|uri|domain|host|server|address|endpoint|region|cloud)';/",
                    $code,
                    "$path : destination déclarée fixe, mais un réglage ressemble à une adresse"
                );
            } elseif (str_contains($code, 'function save(')) {
                self::assertMatchesRegularExpression('/SecretBinding::guard\(|->writeSettings\(/', $code, $path);
            }
        }
        self::assertEqualsCanonicalizing(SecretBinding::CONNECTORS, $found);

        preg_match_all('/\\\\(\w+)::SECURED\b/', (string) file_get_contents(self::ROOT . '/setup.php'), $declared);
        self::assertEqualsCanonicalizing(
            array_map(
                static fn (string $class): string => substr($class, (int) strrpos($class, '\\') + 1),
                SecretBinding::CONNECTORS
            ),
            $declared[1]
        );
    }

    /** Toute classe qui chiffre ou déchiffre un secret est couverte, y compris avec sa propre table. */
    public function testEveryUseOfTheGlpiKeyIsCovered(): void
    {
        // Brique commune des réglages EDR : son enregistrement (writeSettings()) fait le contrôle.
        $helpers = ['Services/Incident/Edr/EdrConfigStore.php'];
        self::assertStringContainsString('SecretBinding::guard(', self::sources()[$helpers[0]]);
        $tables = 0;
        foreach (self::sources() as $path => $code) {
            if (
                preg_match('/new \\\\?GLPIKey\b|const (?:array )?SECURED_FIELDS\s*=/', $code) !== 1
                || in_array($path, $helpers, true)
            ) {
                continue;
            }
            if (preg_match('/const (?:array )?SECURED\s*=/', $code) !== 1) {
                $tables++;
                self::assertStringContainsString('SecretBinding::decide(', $code, $path);
            }
        }
        self::assertGreaterThanOrEqual(3, $tables);
    }

    /** @return array<string, string> chemin depuis src/ => code (installation exclue) */
    private static function sources(): array
    {
        $base = (string) realpath(self::ROOT . '/src');
        $sources = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = str_replace('\\', '/', substr((string) $file, strlen($base) + 1));
            if (str_ends_with($path, '.php') && !str_starts_with($path, 'Install/')) {
                $sources[$path] = (string) file_get_contents((string) $file);
            }
        }
        self::assertNotSame([], $sources);

        return $sources;
    }
}
