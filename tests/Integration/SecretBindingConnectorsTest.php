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

use Closure;
use Config;
use GLPIKey;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Config\Block\DependencyTrackBlock;
use GlpiPlugin\Grcmanager\Config\Block\EsetProtectBlock;
use GlpiPlugin\Grcmanager\Config\Block\SentinelOneBlock;
use GlpiPlugin\Grcmanager\Config\Block\UptimeKumaConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\VirtualizationConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\ZabbixConnectorBlock;
use GlpiPlugin\Grcmanager\Config\ConnectorDraft;
use GlpiPlugin\Grcmanager\Install\ServerManagementTables;
use GlpiPlugin\Grcmanager\Install\VirtualizationTables;
use GlpiPlugin\Grcmanager\ServerManagement;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\PrivilegedVaultConfig;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityConfig;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackConfig;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconConfig;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConnections;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneConfig;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFile;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFileStore;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScConfig;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Un secret enregistré reste lié à la destination pour laquelle il a été saisi (SecretBinding) :
 * enregistrement réel de chaque connecteur, formulaires et fichier des réglages. Aucun appel réseau,
 * aucun libellé traduit comparé, données fictives.
 */
final class SecretBindingConnectorsTest extends GrcmanagerIntegrationTestCase
{
    use SettingsBlockSession;

    private const CONTEXT = 'plugin:grcmanager';
    private const SECRET = 'secret-fictif-1';
    private const OTHER = 'secret-fictif-2';
    private const A = 'https://a.example.test';
    private const B = 'https://b.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openBlockSession();
        // http:// est alors une adresse valable : le changement de protocole atteint bien le contrôle.
        Http::setAllowPrivateNetworks(true);
        unset($_SESSION[ConnectorDraft::SESSION_KEY]);
    }

    protected function tearDown(): void
    {
        unset($_SESSION[ConnectorDraft::SESSION_KEY]);
        $this->closeBlockSession();
        parent::tearDown();
    }

    /** Un résultat d'enregistrement est-il le refus attendu ? */
    private static function isRefused(mixed $result): bool
    {
        if ($result === null) {
            return true;
        }
        $error = $result['error'] ?? $result['invalid'][0] ?? '';

        return in_array($error, [SecretBinding::ERROR_SECRET_REQUIRED, 'password_required'], true);
    }

    /**
     * Connecteurs dans la configuration du plugin : clé du secret, clé de l'adresse, enregistrement
     * (adresse, secret), et valeurs de départ et d'arrivée.
     *
     * @return array<string, array{string, string, Closure(string, string): mixed, string, string}>
     */
    public static function settingsConnectors(): array
    {
        $nms = static fn (string $type): Closure => static fn (string $url, string $secret): array
            => ZabbixConfig::save($url, $secret, false, 0, false, $type);
        $logs = static fn (string $platform): Closure => static fn (string $url, string $secret): array
            => LogApiConfig::save($platform, $url, $secret, false, []);
        $client = 'organization.12345678-abcd-4abc-8abc-123456789abc';

        return [
            'zabbix'     => ['zabbix_api_token', 'zabbix_url', $nms('zabbix'), self::A, self::B],
            'opmanager'  => ['opmanager_api_key', 'opmanager_url', $nms('opmanager'), self::A, self::B],
            'librenms'   => ['librenms_api_token', 'librenms_url', $nms('librenms'), self::A, self::B],
            'prtg'       => ['prtg_api_key', 'prtg_url', $nms('prtg'), self::A, self::B],
            'centreon'   => ['centreon_api_token', 'centreon_url', $nms('centreon'), self::A, self::B],
            'veeam'      => ['veeam_password', 'veeam_url', static fn (string $url, string $secret): array
                => VeeamConfig::save($url, 'lecteur', $secret, '', false), self::A . ':9419', self::B . ':9419'],
            'kuma'       => ['uptimekuma_api_key', 'uptimekuma_url', static fn (string $url, string $secret): array
                => UptimeKumaConfig::save($url, $secret, false, '', 0, false), self::A, self::B],
            'graylog'    => ['logapi_graylog_secret', 'logapi_graylog_url', $logs('graylog'), self::A, self::B],
            'elastic'    => ['logapi_elastic_secret', 'logapi_elastic_url', $logs('elastic'), self::A, self::B],
            'splunk'     => ['logapi_splunk_secret', 'logapi_splunk_url', $logs('splunk'), self::A, self::B],
            'github'     => ['codesecurity_github_token', 'codesecurity_github_url',
                static fn (string $url, string $secret): array
                    => CodeSecurityConfig::save($url, $secret, false, '', '', false, false), self::A, self::B],
            'gitlab'     => ['codesecurity_gitlab_token', 'codesecurity_gitlab_url',
                static fn (string $url, string $secret): array
                    => CodeSecurityConfig::save('', '', false, $url, $secret, false, false), self::A, self::B],
            'forgejo'    => ['codesecurity_forgejo_token', 'codesecurity_forgejo_url',
                static fn (string $url, string $secret): array
                    => CodeSecurityConfig::save('', '', false, '', '', false, false, $url, $secret), self::A, self::B],
            'mantra'     => ['mantra_client_secret', 'mantra_url', static fn (string $url, string $secret): array
                => MantraConfig::save(false, $url, 'client', $secret, false, '', 0, ''), self::A, self::B],
            'okta'       => ['mfa_okta_token', 'mfa_okta_domain', static fn (string $domain, string $secret): array
                => OktaMfaConfig::save($domain, $secret, false), 'a.example.test', 'b.example.test'],
            'dtrack'     => ['dtrack_api_key', 'dtrack_url', static fn (string $url, string $secret): array
                => DependencyTrackConfig::save(false, $url, $secret, false, true, ''), self::A, self::B],
            'tenable'    => ['tenablesc_secret_key', 'tenablesc_url', static fn (string $url, string $secret): array
                => TenableScConfig::save(false, $url, $secret, $secret, false, true, '', 0, []), self::A, self::B],
            'bitwarden'  => ['vault_bitwarden_secret', 'vault_bitwarden_url',
                static fn (string $url, string $secret): array
                    => PrivilegedVaultConfig::save('self', $url, $client, $secret, false), self::A, self::B],
            'bitwarden cloud' => ['vault_bitwarden_secret', 'vault_bitwarden_server',
                static fn (string $server, string $secret): array
                    => PrivilegedVaultConfig::save($server, '', $client, $secret, false), 'eu', 'us'],
            'falcon'     => ['falcon_client_secret', 'falcon_cloud', static fn (string $cloud, string $secret): ?array
                => CrowdStrikeFalconConfig::save(false, $cloud, 'client', $secret, false, 0, ''), 'us-2', 'eu-1'],
            'eset'       => ['eset_password', 'eset_region', static fn (string $region, string $secret): ?array
                => EsetProtectConfig::save(false, $region, 'api@example.test', $secret, false, 0, ''), 'de', 'us'],
            'trend'      => ['trendv1_api_key', 'trendv1_region', static fn (string $region, string $secret): ?array
                => TrendVisionOneConfig::save(false, $region, $secret, false, 0, ''), 'jp', 'eu'],
        ];
    }

    /** @return array<string, mixed> */
    private static function rows(): array
    {
        return Config::getConfigurationValues(self::CONTEXT);
    }

    private static function clear(string $stored): string
    {
        return $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored);
    }

    #[DataProvider('settingsConnectors')]
    public function testSettingsConnector(
        string $secretKey,
        string $addressKey,
        Closure $save,
        string $from,
        string $to
    ): void {
        Config::deleteConfigurationValues(self::CONTEXT, array_unique([
            $secretKey, $addressKey, 'tenablesc_access_key', 'vault_bitwarden_server', 'vault_bitwarden_url',
            'codesecurity_github_url', 'codesecurity_github_token', 'codesecurity_gitlab_url',
            'codesecurity_gitlab_token', 'codesecurity_forgejo_url', 'codesecurity_forgejo_token',
        ]));
        self::assertFalse(self::isRefused($save($from, self::SECRET)));
        $before = self::rows();
        self::assertSame($from, $before[$addressKey]);
        self::assertSame(self::SECRET, self::clear((string) $before[$secretKey]));

        // Autre destination, autre protocole ou autre port sans secret : refusé, rien n'est écrit.
        $moved = [$to];
        if (str_starts_with($from, 'https://')) {
            $moved[] = self::A . ':8443';
            if ($secretKey !== 'tenablesc_secret_key') {
                $moved[] = str_replace('https://', 'http://', $from);
            }
        }
        foreach ($moved as $address) {
            self::assertTrue(self::isRefused($save($address, '')), $address);
            self::assertSame($before, self::rows(), $address);
        }

        // Même origine sans secret : accepté, le secret reste.
        self::assertFalse(self::isRefused($save($from, '')));
        self::assertSame(self::SECRET, self::clear((string) self::rows()[$secretKey]));

        // Autre destination avec un nouveau secret : accepté.
        self::assertFalse(self::isRefused($save($to, self::OTHER)));
        self::assertSame($to, self::rows()[$addressKey]);
        self::assertSame(self::OTHER, self::clear((string) self::rows()[$secretKey]));

        // Adresse vidée puis remise : l'ancien secret ne sert plus. Une adresse vide qui désigne un
        // service en ligne est une autre destination ; une région ou un serveur inconnu ne change rien.
        if (!str_starts_with($from, 'https://') && $addressKey !== 'mfa_okta_domain') {
            return;
        }
        if ($addressKey === 'vault_bitwarden_url') {
            self::assertFalse($save('', '')['saved'], 'adresse obligatoire');
            self::assertSame($to, self::rows()[$addressKey]);

            return;
        }
        if (in_array($addressKey, ['codesecurity_github_url', 'codesecurity_gitlab_url', 'mantra_url'], true)) {
            self::assertTrue(self::isRefused($save('', '')));
            self::assertSame($to, self::rows()[$addressKey]);

            return;
        }
        self::assertFalse(self::isRefused($save('', '')));
        self::assertSame('', self::clear((string) self::rows()[$secretKey]));
        self::assertFalse(self::isRefused($save($to, '')));
        self::assertSame('', self::clear((string) self::rows()[$secretKey]));

        // Secret déjà en base sans adresse : à saisir de nouveau.
        Config::setConfigurationValues(self::CONTEXT, [$addressKey => '', $secretKey => self::SECRET]);
        self::assertTrue(self::isRefused($save($from, '')));
        self::assertSame('', self::rows()[$addressKey]);
    }

    public function testTenableCertificateVerification(): void
    {
        $save = static fn (bool $verify, string $key): array
            => TenableScConfig::save(false, self::A, $key, $key, false, $verify, '', 0, []);
        self::assertSame([], $save(true, self::SECRET)['invalid']);
        self::assertTrue(self::isRefused($save(false, '')));
        self::assertTrue(TenableScConfig::verifyTls());
        self::assertSame([], $save(false, self::OTHER)['invalid']);
        self::assertFalse(TenableScConfig::verifyTls());
        self::assertSame([], $save(false, '')['invalid'], 'déjà coupée');
        self::assertSame([], $save(true, '')['invalid']);
    }

    /** La clé saisie avec une adresse refusée n'est pas gardée pour l'adresse précédente. */
    public function testSecretTypedWithARefusedAddressIsDropped(): void
    {
        $bad = 'ftp://b.example.test';
        DependencyTrackConfig::save(false, self::A, self::SECRET, false, false, '');
        self::assertSame(['url'], DependencyTrackConfig::save(false, $bad, self::OTHER, false, false, '')['invalid']);
        self::assertSame(self::SECRET, DependencyTrackConfig::apiKey());

        TenableScConfig::save(false, self::A, self::SECRET, self::SECRET, false, true, '', 0, []);
        $saved = TenableScConfig::save(false, $bad, self::OTHER, self::OTHER, false, true, '', 0, []);
        self::assertSame(['url'], $saved['invalid']);
        self::assertSame(self::SECRET, self::clear((string) self::rows()['tenablesc_secret_key']));

        $id = SentinelOneConnections::save(0, 'Site', self::A, self::SECRET, false, 0, true)['id'];
        self::assertFalse(SentinelOneConnections::save($id, 'Site', $bad, self::OTHER, false, 0, true)['url_ok']);
        $row = self::row(SentinelOneConnections::TABLE, $id);
        self::assertSame(self::SECRET, self::clear((string) $row['api_token']));
    }

    /** @return array<string, mixed> */
    private static function row(string $table, int $id): array
    {
        global $DB;

        return (array) $DB->request(['FROM' => $table, 'WHERE' => ['id' => $id]])->current();
    }

    public function testSentinelOneConnection(): void
    {
        $table = SentinelOneConnections::TABLE;
        $id = SentinelOneConnections::save(0, 'Site', self::A, self::SECRET, false, 0, true)['id'];
        $before = self::row($table, $id);
        foreach ([self::B, self::A . ':8443', 'http://a.example.test'] as $url) {
            self::assertTrue(self::isRefused(SentinelOneConnections::save($id, 'X', $url, '', false, 0, false)), $url);
            self::assertSame($before, self::row($table, $id), $url);
        }
        self::assertFalse(self::isRefused(SentinelOneConnections::save($id, 'Y', self::A . '/', '', false, 0, true)));
        self::assertSame(self::SECRET, self::clear((string) self::row($table, $id)['api_token']));
        SentinelOneConnections::save($id, 'Y', self::B, self::OTHER, false, 0, true);
        self::assertSame(self::OTHER, self::clear((string) self::row($table, $id)['api_token']));
        self::assertSame(self::B, self::row($table, $id)['url']);
        SentinelOneConnections::save($id, 'Y', '', '', false, 0, true);
        self::assertSame('', self::row($table, $id)['api_token']);
        self::assertFalse(self::isRefused(SentinelOneConnections::save($id, 'Y', self::A, '', false, 0, true)));
        self::assertSame('', self::row($table, $id)['api_token']);
    }

    public function testVirtualizationConnection(): void
    {
        $table = VirtualizationTables::CONNECTIONS;
        $input = [
            'name' => 'Site', 'source' => 'proxmox', 'url' => self::A, 'identity' => 'grc@pve!lecture',
            'verify_tls' => true,
        ];
        $id = VirtualizationConnections::save(0, ['secret' => self::SECRET] + $input)['id'];
        $before = self::row($table, $id);
        foreach (
            [
                ['url' => self::B], ['url' => self::A . ':8006'], ['url' => 'http://a.example.test'],
                ['url' => self::A . '/autre'], ['verify_tls' => false],
            ] as $change
        ) {
            $case = (string) json_encode($change);
            self::assertTrue(self::isRefused(VirtualizationConnections::save($id, $change + $input)), $case);
            self::assertSame($before, self::row($table, $id), $case);
        }
        $same = ['url' => 'https://A.example.test/'];
        self::assertTrue(VirtualizationConnections::save($id, $same + $input)['saved']);
        self::assertSame(self::SECRET, self::clear((string) self::row($table, $id)['secret']));
        $weak = ['verify_tls' => false, 'secret' => self::OTHER];
        self::assertTrue(VirtualizationConnections::save($id, $weak + $input)['saved']);
        self::assertTrue(VirtualizationConnections::save($id, ['url' => ''] + $input)['saved']);
        self::assertFalse(VirtualizationConnections::get($id)['has_secret'] ?? true);
        self::assertTrue(VirtualizationConnections::save($id, $input)['saved']);
        self::assertFalse(VirtualizationConnections::get($id)['has_secret'] ?? true);
    }

    public function testServerManagementController(): void
    {
        $table = ServerManagementTables::CONTROLLERS;
        $input = ['name' => 'iLO', 'url' => 'https://192.0.2.10', 'username' => 'lecteur'];
        $saved = ServerManagement::saveController(['password' => self::SECRET] + $input);
        self::assertSame('', $saved['error']);
        $before = self::row($table, $saved['id']);
        foreach (
            [
                ['url' => 'https://192.0.2.11'], ['url' => 'https://192.0.2.10:8443'], ['username' => 'autre'],
                ['allow_self_signed' => '1'],
            ] as $change
        ) {
            $case = (string) json_encode($change);
            self::assertTrue(self::isRefused(ServerManagement::saveController($change + $input, $saved['id'])), $case);
            self::assertSame($before, self::row($table, $saved['id']), $case);
        }
        $same = ['url' => '192.0.2.10:443/'];
        self::assertSame('', ServerManagement::saveController($same + $input, $saved['id'])['error']);
        $moved = ['url' => 'https://192.0.2.11', 'allow_self_signed' => '1', 'password' => self::OTHER];
        self::assertSame('', ServerManagement::saveController($moved + $input, $saved['id'])['error']);
        self::assertSame(self::OTHER, self::clear((string) self::row($table, $saved['id'])['password']));
        unset($moved['password']);
        self::assertSame('', ServerManagement::saveController($moved + $input, $saved['id'])['error'], 'déjà accepté');
    }

    /** Refus à l'écran : une erreur, champs saisis remis une fois, aucun secret gardé en session. */
    public function testRefusedFormKeepsTheTypedFields(): void
    {
        ZabbixConfig::save(self::A, self::SECRET, false, 0, false, 'zabbix');
        $result = $this->submit(ZabbixConnectorBlock::class, [
            'save_zabbix' => '1', 'zabbix_nms_type' => 'zabbix', 'zabbix_url_host' => 'b.example.test',
            'zabbix_url_port' => '8443', 'zabbix_enabled' => '1', 'zabbix_entities_id' => '0',
        ]);
        self::assertSame(['redirect', 1, 0], [$result['result'], $result['errors'], $result['infos']]);
        self::assertSame(self::A, ZabbixConfig::rawUrl());
        $html = $this->renderBlock(ZabbixConnectorBlock::template(), ZabbixConnectorBlock::data());
        self::assertStringContainsString('value="b.example.test"', $html);
        self::assertStringContainsString('value="8443"', $html);
        $html = $this->renderBlock(ZabbixConnectorBlock::template(), ZabbixConnectorBlock::data());
        self::assertStringNotContainsString('value="b.example.test"', $html, 'une seule fois');

        // L'essai porte sur la connexion enregistrée : l'adresse envoyée avec lui est ignorée.
        self::assertSame(self::A . '/api_jsonrpc.php', ZabbixConfig::apiUrl());

        EsetProtectConfig::save(false, 'de', 'api@example.test', self::SECRET, false, 0, '');
        $result = $this->submit(EsetProtectBlock::class, [
            'save_eset' => '1', 'eset_region' => 'us', 'eset_username' => 'autre@example.test', 'eset_password' => '',
        ]);
        self::assertSame([1, 0], [$result['errors'], $result['infos']]);
        self::assertSame('de', EsetProtectConfig::region());
        $eset = EsetProtectBlock::data()['eset'];
        self::assertSame(['us', 'autre@example.test'], [$eset['region'], $eset['username']]);

        DependencyTrackConfig::save(false, self::A, self::SECRET, false, false, '');
        $result = $this->submit(DependencyTrackBlock::class, ['save_dtrack' => '1', 'dtrack_url' => self::B]);
        self::assertSame([1, 0], [$result['errors'], $result['infos']]);
        self::assertSame(self::B, DependencyTrackBlock::data()['dtrack']['url']);
        self::assertSame(self::A, DependencyTrackConfig::url());
    }

    /** Un secret saisi pour un connecteur, dans un formulaire refusé pour un autre, n'est pas gardé. */
    public function testRefusedFormNeverKeepsASecret(): void
    {
        CodeSecurityConfig::save('', '', false, self::A, self::SECRET, false, false);
        $this->submit(\GlpiPlugin\Grcmanager\Config\Block\CodeHostingConnectorBlock::class, [
            'save_codesecurity' => '1', 'codesecurity_github_token' => self::OTHER,
            'codesecurity_gitlab_url_host' => 'b.example.test',
        ]);
        self::assertSame(self::A, CodeSecurityConfig::rawGitlabUrl());
        self::assertFalse(CodeSecurityConfig::hasGithubToken());
        $draft = (string) json_encode($_SESSION[ConnectorDraft::SESSION_KEY] ?? null);
        self::assertStringContainsString('b.example.test', $draft);
        self::assertStringNotContainsString(self::OTHER, $draft);
    }

    public function testConnectionFormsAndExpiredDraft(): void
    {
        $s1 = SentinelOneConnections::save(0, 'Site', self::A, self::SECRET, false, 0, true)['id'];
        ConnectorDraft::keep('grc-s1-connection-' . $s1, ['name' => 'Saisi']);
        $names = array_column(SentinelOneBlock::data()['sentinelone']['connections'], 'name', 'id');
        self::assertSame('Saisi', $names[$s1]);

        $virt = VirtualizationConnections::save(0, [
            'source' => 'vcenter', 'url' => self::A, 'identity' => 'lecteur', 'secret' => self::SECRET,
            'verify_tls' => true,
        ])['id'];
        $result = $this->submit(VirtualizationConnectorBlock::class, [
            'save_virt_connection' => '1', 'virt_connection_id' => (string) $virt, 'virt_url_host' => 'b.example.test',
            'virt_identity' => 'autre', 'virt_verify_tls' => '1',
        ]);
        self::assertSame([1, 0], [$result['errors'], $result['infos']]);
        $connections = VirtualizationConnectorBlock::data()['virtualization_connector']['connections'];
        self::assertSame('autre', array_column($connections, 'identity', 'id')[$virt]);

        ConnectorDraft::keep(UptimeKumaConnectorBlock::ANCHOR, ['pages' => 'saisi']);
        $_SESSION[ConnectorDraft::SESSION_KEY]['time'] -= 3600;
        self::assertNotSame('saisi', UptimeKumaConnectorBlock::data()['kuma']['pages']);
    }

    /** Le fichier des réglages garde les secrets en place : il n'en change pas la destination. */
    public function testSettingsFileDoesNotMoveASecret(): void
    {
        ZabbixConfig::save(self::A, self::SECRET, false, 0, false, 'zabbix');
        TenableScConfig::save(false, self::A, self::SECRET, self::SECRET, false, true, '', 0, []);
        PrivilegedVaultConfig::save(
            'us',
            'https://api.bitwarden.com',
            'organization.12345678-abcd-4abc-8abc-123456789abc',
            self::SECRET,
            false
        );
        LogApiConfig::save('graylog', self::A, '', true, []);
        $document = static fn (array $settings): array => ['settings' => $settings];
        $status = static function (array $settings) use ($document): array {
            $lines = SettingsFileStore::diff($document($settings))['lines'];

            return array_column($lines, 'reason', 'name');
        };
        $bound = SettingsFile::REASON_SECRET_BOUND;
        self::assertSame(['zabbix_url' => $bound], $status(['zabbix_url' => self::B]));
        self::assertSame(['zabbix_url' => $bound], $status(['zabbix_url' => '']));
        self::assertSame(['zabbix_url' => ''], $status(['zabbix_url' => self::A . '/zabbix']), 'même serveur');
        self::assertSame(['tenablesc_verify_tls' => $bound], $status(['tenablesc_verify_tls' => 0]));
        self::assertSame(['logapi_graylog_url' => ''], $status(['logapi_graylog_url' => self::B]), 'sans secret');
        self::assertArrayHasKey($bound, SettingsFileStore::reasonLabels());

        $secret = (string) self::rows()['zabbix_api_token'];
        $all = ['settings.zabbix_url', 'settings.logapi_graylog_url'];
        $settings = ['zabbix_url' => self::B, 'logapi_graylog_url' => self::B];
        self::assertSame(1, SettingsFileStore::apply($document($settings), $all));
        self::assertSame(self::A, self::rows()['zabbix_url']);
        self::assertSame(self::B, self::rows()['logapi_graylog_url']);
        self::assertSame($secret, (string) self::rows()['zabbix_api_token']);

        // Deux lignes du même connecteur, dans les deux ordres : jamais une autre destination.
        $lines = ['settings.vault_bitwarden_server', 'settings.vault_bitwarden_url'];
        foreach ([false, true] as $reversed) {
            $settings = ['vault_bitwarden_server' => 'self', 'vault_bitwarden_url' => self::B];
            SettingsFileStore::apply($document($reversed ? array_reverse($settings) : $settings), $lines);
            self::assertStringEndsWith('.bitwarden.com', PrivilegedVaultConfig::endpoints()['identity']);
        }
    }
}
