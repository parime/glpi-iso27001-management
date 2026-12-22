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
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\RedirectException;
use GLPIKey;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Config\Block\BitwardenConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\CodeHostingConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\LogApiConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\MailDnsConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\MantraConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\MfaRemoteAccessBlock;
use GlpiPlugin\Grcmanager\Config\Block\UptimeKumaConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\VeeamConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\VirtualizationConnectorBlock;
use GlpiPlugin\Grcmanager\Config\Block\ZabbixConnectorBlock;
use GlpiPlugin\Grcmanager\MailDomainSecurity;
use GlpiPlugin\Grcmanager\MfaCoverage;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Access\PrivilegedVaultConfig;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityConfig;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections;

/**
 * Issue #1513 : blocs de réglages des connecteurs (onglet Connecteurs de la configuration du plugin).
 * Chaque envoi passe par handle(), comme depuis la page : enregistrement refusé sans le droit de
 * modification, adresse ou identifiant invalides refusés sans rien écrire, secrets chiffrés en base
 * (configuration sécurisée de GLPI), gardés quand le champ reste vide, jamais réaffichés dans le
 * bloc. Les messages sont vérifiés par leur type (erreur ou information), jamais par leur texte
 * (CI en anglais, instance de dev en français). Aucun appel réseau : les essais de connexion ne
 * sont pas déclenchés.
 */
final class ConnectorSettingsBlocksTest extends GrcmanagerIntegrationTestCase
{
    private const CONTEXT = 'plugin:grcmanager';

    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();

        global $DB;

        // Session valide au sens de Session::checkValidSessionId() (appelée par checkRight()) :
        // identifiant de session, profil actif et, en GLPI 12, session suivie en base.
        foreach (['valid_id', 'login_session_uid', 'MESSAGE_AFTER_REDIRECT'] as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->savedSession['profile_id'] = $_SESSION['glpiactiveprofile']['id'] ?? null;
        $this->savedSession['rights_update'] = $_SESSION['glpiactiveprofile']['last_rights_update'] ?? null;
        $_SESSION['valid_id'] = session_id();
        $_SESSION['glpiactiveprofile']['id'] ??= 4;
        // Profil déjà à jour : checkValidSessionId() ne recharge pas les droits depuis la base, ce qui
        // effacerait les droits réduits posés par un test.
        $_SESSION['glpiactiveprofile']['last_rights_update'] = '2999-12-31 00:00:00';
        if ($DB->tableExists('glpi_users_sessions')) {
            $uid = 'phpunit-' . bin2hex(random_bytes(8));
            $DB->insert('glpi_users_sessions', [
                'users_id'          => (int) $_SESSION['glpiID'],
                'login_session_uid' => $uid,
                'session_file'      => 'sess_phpunit',
                'ip_address'        => '127.0.0.1',
                'user_agent'        => 'PHPUnit',
                'auth_type'         => 1,
                'created_at'        => date('Y-m-d H:i:s'),
            ]);
            $_SESSION['login_session_uid'] = $uid;
        }
        // Adresses internes refusées : règle par défaut, quel que soit le réglage de l'instance.
        Http::setAllowPrivateNetworks(false);
    }

    protected function tearDown(): void
    {
        $_POST = [];
        foreach (['valid_id', 'login_session_uid', 'MESSAGE_AFTER_REDIRECT'] as $key) {
            if ($this->savedSession[$key] === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $this->savedSession[$key];
            }
        }
        if ($this->savedSession['profile_id'] === null) {
            unset($_SESSION['glpiactiveprofile']['id']);
        }
        if ($this->savedSession['rights_update'] === null) {
            unset($_SESSION['glpiactiveprofile']['last_rights_update']);
        } else {
            $_SESSION['glpiactiveprofile']['last_rights_update'] = $this->savedSession['rights_update'];
        }
        parent::tearDown();
    }

    public function testPostsWithoutTheirButtonAreLeftToOtherBlocks(): void
    {
        foreach ($this->blocks() as $block) {
            self::assertSame('ignored', $this->submit($block, ['unrelated_button' => '1'])['result'], $block);
        }
    }

    public function testSavingWithoutTheUpdateRightIsRefusedAndChangesNothing(): void
    {
        $before = $this->configRows();
        $saved = $_SESSION['glpiactiveprofile'];
        $_SESSION['glpiactiveprofile']['plugin_grcmanager'] = READ;
        $_SESSION['glpiactiveprofile'][SectionRights::PEOPLE] = READ;
        // Issue #1481 : coffre et MFA relèvent de la rubrique « Accès et comptes », supervision et
        // scanners de la rubrique « Sécurité du parc ».
        $_SESSION['glpiactiveprofile'][SectionRights::ACCESS] = READ;
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        try {
            $secret = 'phpunit-secret';
            $posts = [
                MantraConnectorBlock::class         => ['save_mantra' => '1', 'mantra_client_secret' => $secret],
                ZabbixConnectorBlock::class         => ['save_zabbix' => '1', 'zabbix_api_token' => $secret],
                UptimeKumaConnectorBlock::class     => ['save_uptimekuma' => '1', 'uptimekuma_api_key' => $secret],
                VirtualizationConnectorBlock::class => [
                    'add_virt_connection' => '1', 'virt_source' => 'proxmox', 'virt_secret' => $secret,
                ],
                LogApiConnectorBlock::class         => ['save_logapi' => '1', 'logapi_platform' => 'graylog'],
                CodeHostingConnectorBlock::class    => ['save_codesecurity' => '1', 'codesecurity_github_token' => 'x'],
                BitwardenConnectorBlock::class      => ['save_bitwarden' => '1', 'bitwarden_secret' => $secret],
                VeeamConnectorBlock::class          => ['save_veeam' => '1', 'veeam_password' => $secret],
                MailDnsConnectorBlock::class        => ['save_dns_server' => '1', 'dns_server' => '192.0.2.53'],
                MfaRemoteAccessBlock::class         => ['save_mfa_remote' => '1', 'mfa_remote_groups' => [1]],
            ];
            foreach ($posts as $block => $post) {
                self::assertSame('denied', $this->submit($block, $post)['result'], $block);
            }
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
        self::assertSame($before, $this->configRows(), 'Aucun réglage écrit sans le droit de modification.');
    }

    public function testMantraSecretIsEncryptedKeptWhenEmptyAndNeverRendered(): void
    {
        $post = [
            'save_mantra'          => '1',
            'mantra_enabled'       => '1',
            'mantra_url_host'      => 'mantra.example.test',
            'mantra_url_port'      => '',
            'mantra_client_id'     => 'phpunit-client',
            'mantra_client_secret' => 'mantra-secret-fictif',
            'mantra_company_id'    => '12',
            'mantra_entities_id'   => '0',
            'mantra_timeout'       => '20',
        ];
        $result = $this->submit(MantraConnectorBlock::class, $post);
        self::assertSame('redirect', $result['result']);
        self::assertSame(0, $result['errors']);
        self::assertSame('https://mantra.example.test', MantraConfig::rawUrl());
        self::assertSame('phpunit-client', MantraConfig::clientId());
        self::assertSame(12, MantraConfig::companyId());
        self::assertSame(20, MantraConfig::timeout());
        self::assertTrue(MantraConfig::isEnabled());
        self::assertTrue(MantraConfig::isConfigured());
        $this->assertEncrypted(MantraConfig::SECRET_KEY, 'mantra-secret-fictif');

        // Secret laissé vide : l'ancien est gardé.
        $this->submit(MantraConnectorBlock::class, ['mantra_client_secret' => ''] + $post);
        $this->assertEncrypted(MantraConfig::SECRET_KEY, 'mantra-secret-fictif');

        $html = $this->render(MantraConnectorBlock::template(), MantraConnectorBlock::data());
        self::assertStringContainsString('name="save_mantra"', $html);
        self::assertStringNotContainsString('mantra-secret-fictif', $html);

        // Adresse refusée (autre protocole) : message d'erreur, rien ne change.
        $refused = $this->submit(MantraConnectorBlock::class, [
            'mantra_url_host' => 'ftp://mantra.example.test', 'mantra_client_id' => 'autre',
        ] + $post);
        self::assertSame(1, $refused['errors']);
        self::assertSame('phpunit-client', MantraConfig::clientId());

        // Effacement explicite du secret.
        $clear = ['mantra_clear_secret' => '1', 'mantra_client_secret' => ''];
        $this->submit(MantraConnectorBlock::class, $clear + $post);
        self::assertFalse(MantraConfig::hasSecret());
        self::assertFalse(MantraConfig::isConfigured());
    }

    public function testMonitoringConnectionsAndTheirSettings(): void
    {
        $result = $this->submit(ZabbixConnectorBlock::class, [
            'save_zabbix'        => '1',
            'zabbix_nms_type'    => 'zabbix',
            'zabbix_url_host'    => 'zabbix.example.test/api_jsonrpc.php',
            'zabbix_url_port'    => '8443',
            'zabbix_api_token'   => 'zabbix-jeton-fictif',
            'zabbix_entities_id' => '0',
        ]);
        self::assertSame('redirect', $result['result']);
        self::assertSame(0, $result['errors']);
        self::assertSame('https://zabbix.example.test:8443/api_jsonrpc.php', ZabbixConfig::rawUrl());
        self::assertTrue(ZabbixConfig::hasToken());
        self::assertFalse(ZabbixConfig::isEnabled());
        $this->assertEncrypted(ZabbixConfig::TOKEN_KEY, 'zabbix-jeton-fictif');
        $html = $this->render(ZabbixConnectorBlock::template(), ZabbixConnectorBlock::data());
        self::assertStringContainsString('name="save_zabbix"', $html);
        self::assertStringNotContainsString('zabbix-jeton-fictif', $html);

        // Outil inconnu, ou http:// sans adresses internes autorisées : refusés, la connexion reste.
        foreach (
            [
                ['zabbix_nms_type' => 'unknown-tool', 'zabbix_url_host' => 'other.example.test'],
                ['zabbix_nms_type' => 'zabbix', 'zabbix_url_host' => 'zabbix.example.test', 'zabbix_url_http' => '1'],
            ] as $refused
        ) {
            $result = $this->submit(ZabbixConnectorBlock::class, ['save_zabbix' => '1'] + $refused);
            self::assertSame(1, $result['errors'], (string) json_encode($refused));
            self::assertSame('https://zabbix.example.test:8443/api_jsonrpc.php', ZabbixConfig::rawUrl());
        }

        $this->submit(ZabbixConnectorBlock::class, [
            'save_zabbix_settings' => '1', 'zabbix_scope' => 'all', 'zabbix_period_days' => '30',
        ]);
        self::assertSame(30, (int) ZabbixConfig::settings()['period_days']);

        $result = $this->submit(UptimeKumaConnectorBlock::class, [
            'save_uptimekuma'         => '1',
            'uptimekuma_url_host'     => 'status.example.test',
            'uptimekuma_api_key'      => 'kuma-cle-fictive',
            'uptimekuma_status_pages' => 'public',
            'uptimekuma_enabled'      => '1',
        ]);
        self::assertSame(0, $result['errors']);
        self::assertSame('https://status.example.test', UptimeKumaConfig::rawUrl());
        self::assertSame(['public'], UptimeKumaConfig::statusPages());
        self::assertTrue(UptimeKumaConfig::isEnabled());
        $this->assertEncrypted(UptimeKumaConfig::API_KEY, 'kuma-cle-fictive');
        $html = $this->render(UptimeKumaConnectorBlock::template(), UptimeKumaConnectorBlock::data());
        self::assertStringNotContainsString('kuma-cle-fictive', $html);

        $result = $this->submit(UptimeKumaConnectorBlock::class, [
            'save_uptimekuma' => '1', 'uptimekuma_url_host' => 'status.example.test', 'uptimekuma_url_http' => '1',
        ]);
        self::assertSame(1, $result['errors']);
        self::assertSame('https://status.example.test', UptimeKumaConfig::rawUrl());

        $this->submit(UptimeKumaConnectorBlock::class, [
            'save_uptimekuma_settings'  => '1',
            'uptimekuma_period_days'    => '7',
            'uptimekuma_cert_days'      => '15',
            'uptimekuma_outage_minutes' => '10',
        ]);
        $settings = UptimeKumaConfig::settings();
        self::assertSame(7, (int) $settings['period_days']);
        self::assertSame(15, (int) $settings['cert_days']);
    }

    public function testVirtualizationConnectionsCheckTheProxmoxTokenId(): void
    {
        global $DB;

        // Connexions déjà présentes (instance de test partagée) : mises de côté, remises à la fin.
        $table = \GlpiPlugin\Grcmanager\Install\VirtualizationTables::CONNECTIONS;
        $saved = iterator_to_array($DB->request(['FROM' => $table]), false);
        $DB->delete($table, [new \Glpi\DBAL\QueryExpression('1 = 1')]);
        try {
            $this->checkVirtualizationConnections();
        } finally {
            foreach (VirtualizationConnections::all() as $connection) {
                VirtualizationConnections::delete($connection['id']);
            }
            foreach ($saved as $row) {
                $DB->insert($table, $row);
            }
        }
    }

    private function checkVirtualizationConnections(): void
    {
        $result = $this->submit(VirtualizationConnectorBlock::class, [
            'add_virt_connection' => '1',
            'virt_source'         => 'proxmox',
            'virt_name'           => 'Proxmox site A',
            'virt_url_host'       => 'pve.example.test',
            'virt_url_port'       => '8006',
            'virt_identity'       => 'grc@pve!lecture',
            'virt_secret'         => 'proxmox-secret-fictif',
            'virt_verify_tls'     => '1',
        ]);
        self::assertSame(0, $result['errors']);
        $connections = VirtualizationConnections::all();
        self::assertCount(1, $connections);
        $pve = $connections[0];
        self::assertSame('https://pve.example.test:8006', $pve['url']);
        self::assertSame('grc@pve!lecture', $pve['identity']);
        self::assertTrue($pve['verify_tls']);
        self::assertTrue(VirtualizationConnections::isConfigured($pve));
        $this->assertSecretEncrypted($pve['id'], 'proxmox-secret-fictif');

        $refused = $this->submit(VirtualizationConnectorBlock::class, [
            'save_virt_connection' => '1', 'virt_connection_id' => (string) $pve['id'],
            'virt_url_host' => 'pve.example.test', 'virt_identity' => 'pas un jeton',
        ]);
        self::assertSame(1, $refused['errors']);
        self::assertSame('grc@pve!lecture', VirtualizationConnections::get($pve['id'])['identity']);

        // Autre serveur sans nouveau secret : refusé, le secret enregistré ne part pas ailleurs.
        $moved = $this->submit(VirtualizationConnectorBlock::class, [
            'save_virt_connection' => '1', 'virt_connection_id' => (string) $pve['id'],
            'virt_url_host' => 'autre.example.test', 'virt_url_port' => '8006', 'virt_identity' => 'grc@pve!lecture',
        ]);
        self::assertSame(1, $moved['errors']);
        self::assertSame('https://pve.example.test:8006', VirtualizationConnections::get($pve['id'])['url']);

        $this->submit(VirtualizationConnectorBlock::class, [
            'add_virt_connection' => '1',
            'virt_source'         => 'vcenter',
            'virt_url_host'       => 'vcenter.example.test',
            'virt_identity'       => 'lecteur@vsphere.local',
            'virt_secret'         => 'vcenter-secret-fictif',
        ]);
        $vcenter = array_values(array_filter(
            VirtualizationConnections::all(),
            static fn (array $c): bool => $c['source'] === 'vcenter'
        ))[0];
        self::assertSame('lecteur@vsphere.local', $vcenter['identity']);
        self::assertFalse($vcenter['verify_tls']);
        // Nom par défaut : le produit et le serveur.
        self::assertSame('vCenter vcenter.example.test', $vcenter['name']);
        $this->assertSecretEncrypted($vcenter['id'], 'vcenter-secret-fictif');
        self::assertContains('vcenter', VirtualizationConfig::configuredSources());

        $this->submit(VirtualizationConnectorBlock::class, [
            'save_virtualization_reading' => '1', 'virtualization_entities_id' => '0', 'virtualization_enabled' => '1',
        ]);
        self::assertTrue(VirtualizationConfig::isEnabled());
        self::assertSame(0, VirtualizationConfig::entity());

        $html = $this->render(VirtualizationConnectorBlock::template(), VirtualizationConnectorBlock::data());
        self::assertStringNotContainsString('proxmox-secret-fictif', $html);
        self::assertStringNotContainsString('vcenter-secret-fictif', $html);
        self::assertStringContainsString('name="delete_virt_connection"', $html);

        // Suppression : connexion et lectures, tracée sans secret.
        $deleted = $this->submit(VirtualizationConnectorBlock::class, [
            'delete_virt_connection' => '1', 'virt_connection_id' => (string) $vcenter['id'],
        ]);
        self::assertSame(0, $deleted['errors']);
        self::assertNull(VirtualizationConnections::get($vcenter['id']));
        global $DB;
        $audit = $DB->request([
            'SELECT' => ['details'],
            'FROM'   => \GlpiPlugin\Grcmanager\AuditLog::getTable(),
            'WHERE'  => ['action' => 'config_change'],
            'ORDER'  => 'id DESC',
            'LIMIT'  => 5,
        ]);
        foreach ($audit as $row) {
            self::assertStringNotContainsString('secret-fictif', (string) $row['details']);
        }
    }

    private function assertSecretEncrypted(int $id, string $clear): void
    {
        global $DB;

        $stored = (string) $DB->request([
            'SELECT' => ['secret'],
            'FROM'   => \GlpiPlugin\Grcmanager\Install\VirtualizationTables::CONNECTIONS,
            'WHERE'  => ['id' => $id],
        ])->current()['secret'];
        self::assertNotSame('', $stored);
        self::assertStringNotContainsString($clear, $stored);
        self::assertSame($clear, (string) (new \GLPIKey())->decrypt($stored));
    }

    public function testLogPlatformsValidateIndexesAndKeepSecrets(): void
    {
        $unknown = $this->submit(LogApiConnectorBlock::class, ['save_logapi' => '1', 'logapi_platform' => 'syslog']);
        self::assertSame('redirect', $unknown['result']);
        self::assertSame(1, $unknown['errors']);

        $result = $this->submit(LogApiConnectorBlock::class, [
            'save_logapi'                 => '1',
            'logapi_platform'             => 'elastic',
            'logapi_elastic_url_host'     => 'elastic.example.test',
            'logapi_elastic_url_port'     => '9200',
            'logapi_elastic_secret'       => 'elastic-secret-fictif',
            'logapi_elastic_auth'         => 'basic',
            'logapi_elastic_username'     => '',
            'logapi_elastic_index'        => 'logs-*',
            'logapi_elastic_host_field'   => 'host.name',
            'logapi_elastic_time_field'   => '@timestamp',
        ]);
        self::assertSame(0, $result['errors']);
        self::assertSame('https://elastic.example.test:9200', LogApiConfig::rawUrl('elastic'));
        $this->assertEncrypted(LogApiConfig::key('elastic', 'secret'), 'elastic-secret-fictif');
        $options = LogApiConfig::options('elastic');
        self::assertSame('basic', $options['auth']);
        self::assertSame('logs-*', $options['index']);
        // Authentification par mot de passe sans nom d'utilisateur : connexion incomplète.
        self::assertFalse(LogApiConfig::isConfigured('elastic'));
        self::assertNotContains('elastic', LogApiConfig::configured());

        $this->submit(LogApiConnectorBlock::class, [
            'save_logapi' => '1', 'logapi_platform' => 'elastic', 'logapi_elastic_url_host' => 'elastic.example.test',
            'logapi_elastic_url_port' => '9200', 'logapi_elastic_auth' => 'basic',
            'logapi_elastic_username' => 'lecteur', 'logapi_elastic_index' => 'logs-*',
        ]);
        self::assertTrue(LogApiConfig::isConfigured('elastic'));
        self::assertContains('elastic', LogApiConfig::configured());
        $this->assertEncrypted(LogApiConfig::key('elastic', 'secret'), 'elastic-secret-fictif');

        // Index refusé : rien n'est enregistré.
        $refused = $this->submit(LogApiConnectorBlock::class, [
            'save_logapi' => '1', 'logapi_platform' => 'elastic', 'logapi_elastic_url_host' => 'elastic.example.test',
            'logapi_elastic_index' => 'logs/../secret index',
        ]);
        self::assertSame(1, $refused['errors']);
        self::assertSame('logs-*', LogApiConfig::options('elastic')['index']);

        $this->submit(LogApiConnectorBlock::class, ['save_logapi_lookback' => '1', 'logapi_lookback_days' => '14']);
        self::assertSame(14, LogApiConfig::lookbackDays());

        LogApiConfig::saveLastRead('elastic', [
            'date' => '2026-01-15 10:00:00', 'error' => '', 'hosts' => 3, 'entity' => 0,
        ]);
        self::assertSame(3, LogApiConfig::lastRead('elastic')['hosts']);
        self::assertSame('', LogApiConfig::lastRead('graylog')['date']);

        $html = $this->render(LogApiConnectorBlock::template(), LogApiConnectorBlock::data());
        self::assertStringNotContainsString('elastic-secret-fictif', $html);

        // Effacement du secret : la plateforme n'est plus configurée.
        self::assertTrue(LogApiConfig::save('elastic', 'https://elastic.example.test:9200', '', true, [
            'auth' => 'basic', 'username' => 'lecteur', 'index' => 'logs-*',
        ])['saved']);
        self::assertFalse(LogApiConfig::hasSecret('elastic'));
        self::assertFalse(LogApiConfig::save('splunk', 'https://splunk.example.test', '', false, [
            'index' => 'main;drop',
        ])['saved']);
    }

    public function testCodeHostingBitwardenAndVeeamConnections(): void
    {
        $result = $this->submit(CodeHostingConnectorBlock::class, [
            'save_codesecurity'           => '1',
            'codesecurity_enabled'        => '1',
            'codesecurity_github_token'   => 'github-jeton-fictif',
            'codesecurity_gitlab_url_host' => 'gitlab.example.test',
            'codesecurity_gitlab_token'   => 'gitlab-jeton-fictif',
        ]);
        self::assertSame(0, $result['errors']);
        self::assertTrue(CodeSecurityConfig::hasGithubToken());
        self::assertSame('https://gitlab.example.test', CodeSecurityConfig::rawGitlabUrl());
        $this->assertEncrypted(CodeSecurityConfig::GITHUB_TOKEN_KEY, 'github-jeton-fictif');
        $this->assertEncrypted(CodeSecurityConfig::GITLAB_TOKEN_KEY, 'gitlab-jeton-fictif');
        $html = $this->render(CodeHostingConnectorBlock::template(), CodeHostingConnectorBlock::data());
        self::assertStringNotContainsString('github-jeton-fictif', $html);
        self::assertStringNotContainsString('gitlab-jeton-fictif', $html);
        $refused = $this->submit(CodeHostingConnectorBlock::class, [
            'save_codesecurity' => '1', 'codesecurity_gitlab_url_host' => 'gitlab.example.test',
            'codesecurity_gitlab_url_http' => '1',
        ]);
        self::assertSame(1, $refused['errors']);
        self::assertSame('https://gitlab.example.test', CodeSecurityConfig::rawGitlabUrl());

        $clientId = 'organization.12345678-abcd-4abc-8abc-123456789abc';
        $result = $this->submit(BitwardenConnectorBlock::class, [
            'save_bitwarden'      => '1',
            'bitwarden_server'    => 'eu',
            'bitwarden_client_id' => $clientId,
            'bitwarden_secret'    => 'bitwarden-secret-fictif',
        ]);
        self::assertSame(0, $result['errors']);
        self::assertSame('eu', PrivilegedVaultConfig::server());
        self::assertSame($clientId, PrivilegedVaultConfig::clientId());
        self::assertTrue(PrivilegedVaultConfig::isConfigured());
        $this->assertEncrypted(PrivilegedVaultConfig::SECRET_KEY, 'bitwarden-secret-fictif');
        $html = $this->render(BitwardenConnectorBlock::template(), BitwardenConnectorBlock::data());
        self::assertStringNotContainsString('bitwarden-secret-fictif', $html);
        // Identifiant hors du format « organization.<uuid> », ou serveur auto-hébergé sans adresse valable.
        foreach (
            [
                ['bitwarden_server' => 'eu', 'bitwarden_client_id' => 'user.1234'],
                ['bitwarden_server' => 'self', 'bitwarden_client_id' => $clientId, 'bitwarden_url_host' => ''],
            ] as $post
        ) {
            $result = $this->submit(BitwardenConnectorBlock::class, ['save_bitwarden' => '1'] + $post);
            self::assertSame(1, $result['errors']);
        }
        self::assertSame('eu', PrivilegedVaultConfig::server());
        self::assertSame(['us', 'eu', 'self'], array_keys(BitwardenConnectorBlock::servers()));
        self::assertSame(6, PrivilegedVaultConfig::saveRotationMonths(6));
        self::assertSame(6, PrivilegedVaultConfig::rotationMonths());

        $result = $this->submit(VeeamConnectorBlock::class, [
            'save_veeam'        => '1',
            'veeam_url_host'    => 'veeam.example.test',
            'veeam_url_port'    => '9419',
            'veeam_username'    => 'lecteur',
            'veeam_password'    => 'veeam-secret-fictif',
        ]);
        self::assertSame(0, $result['errors']);
        self::assertSame('https://veeam.example.test:9419', VeeamConfig::rawUrl());
        self::assertSame('lecteur', VeeamConfig::username());
        self::assertTrue(VeeamConfig::isConfigured());
        $this->assertEncrypted(VeeamConfig::PASSWORD_KEY, 'veeam-secret-fictif');
        $html = $this->render(VeeamConnectorBlock::template(), VeeamConnectorBlock::data());
        self::assertStringNotContainsString('veeam-secret-fictif', $html);
        $refused = $this->submit(VeeamConnectorBlock::class, [
            'save_veeam' => '1', 'veeam_url_host' => 'veeam.example.test', 'veeam_url_http' => '1',
        ]);
        self::assertSame(1, $refused['errors'], 'Veeam : https obligatoire.');
        self::assertSame('https://veeam.example.test:9419', VeeamConfig::rawUrl());
    }

    public function testDnsServerAndRemoteAccessGroups(): void
    {
        $result = $this->submit(MailDnsConnectorBlock::class, ['save_dns_server' => '1', 'dns_server' => '192.0.2.53']);
        self::assertSame(0, $result['errors']);
        self::assertSame('192.0.2.53', MailDomainSecurity::dnsServer());
        $result = $this->submit(MailDnsConnectorBlock::class, [
            'save_dns_server' => '1', 'dns_server' => 'dns.example.test',
        ]);
        self::assertSame(1, $result['errors']);
        self::assertSame('192.0.2.53', MailDomainSecurity::dnsServer());

        $group = new \Group();
        $groupId = (int) $group->add(['name' => 'PHPUnit accès distants', 'entities_id' => 0]);
        self::assertGreaterThan(0, $groupId);
        $this->submit(MfaRemoteAccessBlock::class, [
            'save_mfa_remote' => '1', 'mfa_remote_groups' => [$groupId, 99999999, 'x'],
        ]);
        // Seuls les groupes existants sont gardés.
        self::assertSame([$groupId], MfaCoverage::getRemoteGroups());
        $this->submit(MfaRemoteAccessBlock::class, ['save_mfa_remote' => '1', 'mfa_remote_groups' => 'pas un tableau']);
        self::assertSame([], MfaCoverage::getRemoteGroups());
    }

    /** @return list<class-string> */
    private function blocks(): array
    {
        return [
            MantraConnectorBlock::class, ZabbixConnectorBlock::class, UptimeKumaConnectorBlock::class,
            VirtualizationConnectorBlock::class, LogApiConnectorBlock::class, CodeHostingConnectorBlock::class,
            BitwardenConnectorBlock::class, VeeamConnectorBlock::class, MailDnsConnectorBlock::class,
            MfaRemoteAccessBlock::class,
        ];
    }

    /**
     * Envoi du formulaire d'un bloc, comme depuis la page de configuration.
     *
     * @param class-string $block
     * @param array<string, mixed> $post
     * @return array{result: string, errors: int, infos: int}
     */
    private function submit(string $block, array $post): array
    {
        $_POST = $post;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        try {
            $result = $block::handle() ? 'handled' : 'ignored';
        } catch (RedirectException $e) {
            $result = 'redirect';
        } catch (AccessDeniedHttpException $e) {
            $result = 'denied';
        } finally {
            $_POST = [];
        }
        $messages = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];

        return [
            'result' => $result,
            'errors' => count($messages[ERROR] ?? []),
            'infos'  => count($messages[INFO] ?? []),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(string $template, array $data): string
    {
        return TemplateRenderer::getInstance()->render($template, $data + [
            'csrf_token' => 'phpunit-csrf', 'can_edit_config' => true, 'can_edit_sensitive' => false,
        ]);
    }

    /** Valeur brute en base, chiffrée par GLPI pour une configuration sécurisée. */
    private function assertEncrypted(string $key, string $plain): void
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['value'],
            'FROM'   => 'glpi_configs',
            'WHERE'  => ['context' => self::CONTEXT, 'name' => $key],
        ])->current();
        $raw = (string) ($row['value'] ?? '');
        self::assertNotSame('', $raw, $key);
        self::assertStringNotContainsString($plain, $raw, $key . ' : secret en clair en base.');
        self::assertSame($plain, (new GLPIKey())->decrypt($raw), $key);
    }

    /** @return array<string, string> réglages du plugin (nom => valeur) */
    private function configRows(): array
    {
        global $DB;

        $rows = [];
        foreach ($DB->request(['FROM' => 'glpi_configs', 'WHERE' => ['context' => self::CONTEXT]]) as $row) {
            $rows[(string) $row['name']] = (string) $row['value'];
        }
        ksort($rows);

        return $rows;
    }
}
