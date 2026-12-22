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
use GlpiPlugin\Grcmanager\AssetClassification;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\Feature\VirtualizationFeature;
use GlpiPlugin\Grcmanager\Install\VirtualizationTables;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules;
use GlpiPlugin\Grcmanager\Services\Virtualization\ProxmoxClient;
use GlpiPlugin\Grcmanager\Services\Virtualization\VCenterClient;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;
use GlpiPlugin\Grcmanager\Virtualization;

/**
 * Issue #840 : virtualisation lue dans de faux serveurs Proxmox VE et vCenter (aucun appel réseau),
 * dont les réponses suivent la documentation officielle (tests/fixtures/virtualization/), sur des
 * ordinateurs fictifs d'une entité de test (seule entité active).
 */
final class VirtualizationTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    /** @var array<string, int> */
    private array $computers = [];

    private int $process;

    /** Connexion Proxmox VE configurée (issue #1635). */
    private int $pve;

    /** @var list<array<string, mixed>> connexions de l'instance, mises de côté puis remises */
    private array $savedConnections = [];

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        Virtualization::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Virtualisation ' . random_int(1000, 9999));
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;

        global $DB;
        $add = function (string $key, array $fields, bool $critical = false) use ($DB): void {
            $id = (int) (new Computer())->add($fields + ['entities_id' => $this->entity]);
            $this->assertGreaterThan(0, $id);
            if ($critical) {
                $DB->insert(AssetClassification::getTable(), [
                    'itemtype' => Computer::class, 'items_id' => $id, 'availability' => 'high',
                ]);
            }
            $this->computers[$key] = $id;
        };
        // VM rapprochée par l'identifiant SMBIOS (nom différent), VM rapprochée par le nom, hôte Proxmox VE.
        $add('app', ['name' => 'srv-erp-application', 'uuid' => '6F1C2A3B-4D5E-4F60-8A7B-9C0D1E2F3A4B'], true);
        $add('db', ['name' => 'erp-db'], true);
        $add('host', ['name' => 'pve1']);
        $this->process = (int) (new BusinessProcess())->add([
            'name' => 'PhpUnitDemo gestion commerciale', 'entities_id' => $this->entity,
        ]);
        $this->assertGreaterThan(0, $this->process);
        foreach (['app', 'db'] as $key) {
            $DB->insert(BusinessProcessItem::getTable(), [
                'plugin_grcmanager_businessprocesses_id' => $this->process,
                'itemtype' => Computer::class, 'items_id' => $this->computers[$key],
            ]);
        }
        VirtualizationConfig::saveReading($this->entity, false);
        // Le module n'est actif qu'avec un hyperviseur configuré (la vue 360° et les preuves en dépendent).
        // Connexions déjà présentes (instance de test partagée) : mises de côté sans toucher à leurs
        // lectures, remises à la fin.
        $this->savedConnections = iterator_to_array($DB->request(['FROM' => VirtualizationTables::CONNECTIONS]), false);
        $DB->delete(VirtualizationTables::CONNECTIONS, [new \Glpi\DBAL\QueryExpression('1 = 1')]);
        $this->pve = self::connection(Rules::SOURCE_PROXMOX, 'Proxmox site A', 'https://pve.example.test:8006');
        VirtualizationConfig::saveSettings(['snapshot_days' => 7]);
    }

    private static function connection(string $source, string $name, string $url): int
    {
        $saved = VirtualizationConnections::save(0, [
            'name'       => $name,
            'source'     => $source,
            'url'        => $url,
            'identity'   => $source === Rules::SOURCE_PROXMOX ? 'audit@pve!grc' : 'audit@vsphere.local',
            'secret'     => 'secret-fictif',
            'verify_tls' => true,
        ]);
        self::assertTrue($saved['saved']);

        return $saved['id'];
    }

    protected function tearDown(): void
    {
        global $DB;

        foreach (VirtualizationConnections::all() as $connection) {
            VirtualizationConnections::delete($connection['id']);
        }
        foreach ($this->savedConnections as $row) {
            $DB->insert(VirtualizationTables::CONNECTIONS, $row);
        }
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        Virtualization::reset();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private static function fixture(string $name): array
    {
        return json_decode(
            (string) file_get_contents(__DIR__ . '/../fixtures/virtualization/' . $name . '-api-example-test.json'),
            true
        );
    }

    private static function proxmox(int $versionStatus = 200, string $fixture = 'proxmox'): ProxmoxClient
    {
        $answers = self::fixture($fixture);
        $base = 'https://pve.example.test:8006';

        return new ProxmoxClient(
            $base,
            'audit@pve!grc',
            'secret-fictif',
            true,
            static function (
                string $method,
                string $url,
                array $headers,
                bool $verify
            ) use (
                $answers,
                $base,
                $versionStatus
            ): array {
                $path = substr($url, strlen($base . '/api2/json'));
                if ($path === '/version' && $versionStatus !== 200) {
                    return ['status' => $versionStatus, 'body' => '', 'retry_after' => 0];
                }

                return isset($answers[$path])
                    ? ['status' => 200, 'body' => (string) json_encode($answers[$path]), 'retry_after' => 0]
                    : ['status' => 404, 'body' => '', 'retry_after' => 0];
            }
        );
    }

    private static function vcenter(): VCenterClient
    {
        $answers = self::fixture('vcenter');
        $base = 'https://vcenter.example.test';

        return new VCenterClient(
            $base,
            'audit@vsphere.local',
            'mot-de-passe-fictif',
            true,
            static function (string $method, string $url, array $headers, bool $verify) use ($answers, $base): array {
                $key = $method . ' ' . substr($url, strlen($base));
                if (!isset($answers[$key])) {
                    return ['status' => 404, 'body' => '', 'retry_after' => 0];
                }
                [$status, $body] = $answers[$key];

                return [
                    'status'      => (int) $status,
                    'body'        => $body === null ? '' : (string) json_encode($body),
                    'retry_after' => 0,
                ];
            }
        );
    }

    public function testModuleIsOnlyActiveOnceAHypervisorIsConfigured(): void
    {
        VirtualizationConnections::save($this->pve, ['url' => '', 'identity' => '', 'clear_secret' => true]);
        $this->assertFalse(Virtualization::isEnabled());
        $this->assertFalse(Virtualization::getMenuContent());
        $this->assertSame('', (new Virtualization())->getTabNameForItem(Computer::getById($this->computers['host'])));

        $saved = VirtualizationConnections::save($this->pve, [
            'name'       => 'Proxmox site A',
            'url'        => 'https://pve.example.test:8006',
            'identity'   => 'audit@pve!grc',
            'secret'     => 'autre-secret-fictif',
            'verify_tls' => true,
        ]);
        $this->assertTrue($saved['saved']);
        // Seul le fait que le secret ait changé est journalisé, jamais sa valeur.
        $this->assertSame('changed', $saved['changes']['secret']);
        $this->assertStringNotContainsString('autre-secret-fictif', (string) json_encode($saved));
        $this->assertTrue(VirtualizationConnections::get($this->pve)['has_secret']);
        $this->assertTrue(Virtualization::isEnabled());
        $this->assertIsArray(Virtualization::getMenuContent());

        $refused = VirtualizationConnections::save($this->pve, [
            'url' => 'https://pve.example.test:8006', 'identity' => 'jeton-sans-forme',
        ]);
        $this->assertFalse($refused['saved']);
        $this->assertSame(VirtualizationConnections::ERROR_IDENTITY, $refused['error']);
        // Mêmes contrôles d'adresse qu'avant : identifiants ou paramètres refusés.
        $this->assertSame(
            VirtualizationConnections::ERROR_URL,
            VirtualizationConnections::save($this->pve, ['url' => 'https://user:pw@pve.example.test'])['error']
        );
        // Un secret laissé vide garde le secret enregistré.
        VirtualizationConnections::save($this->pve, [
            'name' => 'Proxmox site A', 'url' => 'https://pve.example.test:8006', 'identity' => 'audit@pve!grc',
            'verify_tls' => true,
        ]);
        $this->assertTrue(VirtualizationConnections::get($this->pve)['has_secret']);
    }

    /**
     * Issue #1635 : le secret enregistré ne part jamais vers une autre adresse que la sienne, et sa
     * colonne est reprise par la commande de changement de clé de GLPI.
     */
    public function testSecretIsBoundToItsAddressAndFollowsTheGlpiKeyChange(): void
    {
        $this->assertTrue(VirtualizationConnections::get($this->pve)['has_secret']);
        $moved = VirtualizationConnections::save($this->pve, [
            'name' => 'Proxmox site A', 'url' => 'https://autre.example.test:8006', 'identity' => 'audit@pve!grc',
            'verify_tls' => true,
        ]);
        $this->assertFalse($moved['saved']);
        $this->assertSame(VirtualizationConnections::ERROR_SECRET_REQUIRED, $moved['error']);
        $this->assertSame('https://pve.example.test:8006', VirtualizationConnections::get($this->pve)['url']);

        // Même serveur écrit autrement : accepté sans ressaisie.
        $this->assertTrue(VirtualizationConnections::save($this->pve, [
            'name' => 'Proxmox site A', 'url' => 'https://pve.example.test:8006/', 'identity' => 'audit@pve!grc',
            'verify_tls' => true,
        ])['saved']);
        // Nouvelle adresse avec un nouveau secret : acceptée.
        $this->assertTrue(VirtualizationConnections::save($this->pve, [
            'name' => 'Proxmox site A', 'url' => 'https://autre.example.test:8006', 'identity' => 'audit@pve!grc',
            'secret' => 'nouveau-secret-fictif', 'verify_tls' => true,
        ])['saved']);
        $this->assertSame('https://autre.example.test:8006', VirtualizationConnections::get($this->pve)['url']);

        $this->assertContains(
            VirtualizationTables::CONNECTIONS . '.secret',
            (new \GLPIKey())->getFields(),
            'Colonne du secret déclarée dans Hooks::SECURED_FIELDS.'
        );
        // La commande de changement de clé rechiffre aussi une valeur vide : pas un secret enregistré.
        $this->assertFalse(VirtualizationConnections::hasStoredSecret(''));
        $key = new \GLPIKey();
        $this->assertFalse(VirtualizationConnections::hasStoredSecret((string) $key->encrypt('')));
        $this->assertTrue(VirtualizationConnections::hasStoredSecret((string) $key->encrypt('secret-fictif')));
    }

    public function testReadMatchesVmsAndReportsTheGaps(): void
    {
        $result = Virtualization::read([$this->pve => self::proxmox()]);
        $this->assertSame('', $result['error']);
        $this->assertSame(
            ['name' => 'Proxmox site A', 'source' => 'proxmox', 'error' => '', 'hosts' => 2, 'vms' => 4,
                'truncated' => false],
            $result['sources'][$this->pve]
        );
        $this->assertSame(4, countElementsInTable(VirtualizationTables::VMS, ['entities_id' => $this->entity]));

        $summary = Virtualization::summary();
        // Le modèle n'est pas compté ; web-01 n'a pas d'ordinateur.
        $this->assertSame(3, $summary['vms']);
        $this->assertSame(1, $summary['missing']);
        $this->assertSame(1, $summary['old_snapshots']);
        $this->assertSame(2, $summary['critical']);
        // erp-app est sous HA, erp-db non.
        $this->assertSame(1, $summary['critical_no_ha']);
        // Processus métier et VM critiques du cluster, tous sur pve1.
        $this->assertSame(2, $summary['concentrations']);

        $page = Virtualization::pageData();
        $this->assertSame(['web-01'], array_column($page['missing'], 'name'));
        $this->assertSame(['erp-app'], array_column($page['old_snapshots'], 'name'));
        $kinds = array_column($page['concentrations'], 'kind');
        sort($kinds);
        $this->assertSame(['cluster', 'process'], $kinds);
        foreach ($page['concentrations'] as $alert) {
            $this->assertSame('pve1', $alert['host']);
            $this->assertEqualsCanonicalizing(['erp-app', 'erp-db'], $alert['vms']);
        }
        $vms = array_column($page['vms'], null, 'name');
        $this->assertSame($this->computers['app'], $vms['erp-app']['computer_id']);
        $this->assertSame($this->computers['db'], $vms['erp-db']['computer_id']);

        // Onglet de l'hôte et de la VM.
        $host = Virtualization::tabData(Computer::getById($this->computers['host']));
        $this->assertTrue($host['is_host']);
        $this->assertEqualsCanonicalizing(['erp-app', 'erp-db'], array_column($host['guests'], 'name'));
        $app = Virtualization::tabData(Computer::getById($this->computers['app']));
        $this->assertSame(['erp-app'], array_column($app['as_vm'], 'name'));
        $this->assertFalse($app['is_host']);

        // Vue 360° : VM critique sans HA = critique ; VM sous HA avec un instantané ancien = attention.
        $this->assertSame(
            Security360Rules::STATUS_CRITICAL,
            VirtualizationFeature::assetSource(Computer::getById($this->computers['db']))['status'] ?? null
        );
        $this->assertSame(
            Security360Rules::STATUS_WARNING,
            VirtualizationFeature::assetSource(Computer::getById($this->computers['app']))['status'] ?? null
        );
    }

    public function testFailedReadKeepsThePreviousOne(): void
    {
        Virtualization::read([$this->pve => self::proxmox()]);
        $failed = Virtualization::read([$this->pve => self::proxmox(401)]);
        $this->assertSame(ProxmoxClient::ERROR_UNAUTHORIZED, $failed['error']);
        $this->assertSame(4, countElementsInTable(VirtualizationTables::VMS, ['entities_id' => $this->entity]));
        $last = VirtualizationConnections::lastRead($this->pve);
        $this->assertSame(ProxmoxClient::ERROR_UNAUTHORIZED, $last['error']);
        $this->assertSame(4, $last['vms']);
        $this->assertNotSame('', Virtualization::errorMessage($last['error'], Rules::SOURCE_PROXMOX));
    }

    public function testBothSourcesAreReadAndKeptApart(): void
    {
        $vcenter = self::connection(Rules::SOURCE_VCENTER, 'vCenter siège', 'https://vcenter.example.test');
        $result = Virtualization::read([
            $this->pve => self::proxmox(),
            $vcenter   => self::vcenter(),
        ]);
        $this->assertSame('', $result['error']);
        $this->assertSame(3, $result['sources'][$vcenter]['vms']);
        $this->assertSame(7, countElementsInTable(VirtualizationTables::VMS, ['entities_id' => $this->entity]));
        // Trois VM vCenter sans ordinateur, plus web-01.
        $this->assertSame(4, Virtualization::summary()['missing']);

        // Une nouvelle lecture d'une source ne touche pas l'autre.
        Virtualization::read([$this->pve => self::proxmox()]);
        $this->assertSame(3, countElementsInTable(VirtualizationTables::VMS, [
            'entities_id' => $this->entity, 'source' => Rules::SOURCE_VCENTER,
        ]));

        $this->assertSame(4.0, Virtualization::missingVms([$this->entity]));
        $this->assertSame(1.0, Virtualization::oldSnapshots([$this->entity]));
        $this->assertSame(1.0, Virtualization::criticalWithoutHa([$this->entity]));
        $this->assertNull(Virtualization::missingVms([]));
    }

    public function testEvidenceAndClear(): void
    {
        Virtualization::read([$this->pve => self::proxmox()]);
        $evidence = Virtualization::evidence('A.8.14');
        $this->assertIsArray($evidence);
        $this->assertSame(1, $evidence['critical_no_ha']);
        $this->assertNull(Virtualization::evidence('A.5.1'));

        $this->assertTrue(Virtualization::clear());
        $this->assertSame(0, countElementsInTable(VirtualizationTables::VMS, ['entities_id' => $this->entity]));
        $this->assertFalse(Virtualization::pageData()['readings']);
    }

    /**
     * Issue #1635 : deux serveurs Proxmox VE autonomes ont chacun une VM 100 ; la lecture de l'un ne
     * remplace pas celle de l'autre, et le rapprochement et les instantanés couvrent les deux.
     */
    public function testTwoProxmoxServersAreKeptApart(): void
    {
        $siteB = self::connection(Rules::SOURCE_PROXMOX, 'Proxmox site B', 'https://pve-b.example.test:8006');
        $result = Virtualization::read([
            $this->pve => self::proxmox(),
            $siteB     => self::proxmox(200, 'proxmox-site-b'),
        ]);
        $this->assertSame('', $result['error']);
        $this->assertSame(1, $result['sources'][$siteB]['vms']);
        $this->assertSame(2, countElementsInTable(VirtualizationTables::VMS, [
            'vm_key' => 'qemu/100', VirtualizationTables::CONNECTION_FK => [$this->pve, $siteB],
        ]));
        $this->assertSame(1, countElementsInTable(VirtualizationTables::VMS, [
            VirtualizationTables::CONNECTION_FK => $siteB,
        ]));

        // Une nouvelle lecture du site A ne touche pas le site B.
        Virtualization::read([$this->pve => self::proxmox()]);
        $this->assertSame(1, countElementsInTable(VirtualizationTables::VMS, [
            VirtualizationTables::CONNECTION_FK => $siteB,
        ]));

        $page = Virtualization::pageData();
        $names = array_column($page['vms'], 'source_name', 'name');
        $this->assertSame('Proxmox site A', $names['erp-app']);
        $this->assertSame('Proxmox site B', $names['compta-app']);
        // compta-app : sans ordinateur et avec un instantané ancien, comme web-01 et erp-app du site A.
        $this->assertEqualsCanonicalizing(['web-01', 'compta-app'], array_column($page['missing'], 'name'));
        $this->assertEqualsCanonicalizing(['erp-app', 'compta-app'], array_column($page['old_snapshots'], 'name'));
        $this->assertCount(2, $page['sources']);
        $this->assertSame(1, VirtualizationConnections::lastRead($siteB)['vms']);
    }

    /** Issue #1635 : entité de rangement propre à une connexion, sinon l'entité commune. */
    public function testConnectionEntityDefaultsToTheCommonOne(): void
    {
        $child = $this->createTestEntity($this->entity, 'PhpUnitDemo Virtualisation site B ' . random_int(1000, 9999));
        $siteB = self::connection(Rules::SOURCE_PROXMOX, 'Proxmox site B', 'https://pve-b.example.test:8006');
        $this->assertSame($this->entity, VirtualizationConnections::entityOf(VirtualizationConnections::get($siteB)));
        $saved = VirtualizationConnections::save($siteB, [
            'name' => 'Proxmox site B', 'url' => 'https://pve-b.example.test:8006', 'identity' => 'audit@pve!grc',
            'verify_tls' => true, 'use_common_entity' => false, 'entities_id' => $child,
        ]);
        $this->assertSame($child, $saved['changes']['entities_id']);
        Virtualization::read([$siteB => self::proxmox(200, 'proxmox-site-b')]);
        $this->assertSame(1, countElementsInTable(VirtualizationTables::VMS, [
            VirtualizationTables::CONNECTION_FK => $siteB, 'entities_id' => $child,
        ]));
    }

    /** Issue #1635 : supprimer une connexion purge ses lectures, pas celles des autres. */
    public function testDeletingAConnectionPurgesItsReadings(): void
    {
        $siteB = self::connection(Rules::SOURCE_PROXMOX, 'Proxmox site B', 'https://pve-b.example.test:8006');
        Virtualization::read([$this->pve => self::proxmox(), $siteB => self::proxmox(200, 'proxmox-site-b')]);
        $deleted = VirtualizationConnections::delete($siteB);
        $this->assertTrue($deleted['deleted']);
        $this->assertSame(1, $deleted['vms']);
        $this->assertSame(1, $deleted['hosts']);
        $this->assertNull(VirtualizationConnections::get($siteB));
        $this->assertSame(0, countElementsInTable(VirtualizationTables::VMS, [
            VirtualizationTables::CONNECTION_FK => $siteB,
        ]));
        $this->assertSame(4, countElementsInTable(VirtualizationTables::VMS, [
            VirtualizationTables::CONNECTION_FK => $this->pve,
        ]));
    }

    /**
     * Issue #1635 : les anciens réglages uniques deviennent la première connexion, secret chiffré
     * recopié tel quel, bilan repris et lectures existantes rattachées ; puis ils sont supprimés.
     */
    public function testLegacySettingsBecomeTheFirstConnection(): void
    {
        global $DB;

        VirtualizationConnections::delete($this->pve);
        $encrypted = (string) (new \GLPIKey())->encrypt('secret-fictif-ancien');
        \Config::setConfigurationValues(VirtualizationConfig::CONTEXT, [
            VirtualizationConfig::PROXMOX_URL_KEY      => 'https://pve-ancien.example.test:8006',
            VirtualizationConfig::PROXMOX_TOKEN_ID_KEY => 'audit@pve!ancien',
            VirtualizationConfig::PROXMOX_VERIFY_KEY   => '0',
            VirtualizationConfig::LAST_READ_KEY        => json_encode(['proxmox' => [
                'date' => '2026-01-05 10:00:00', 'error' => '', 'hosts' => 1, 'vms' => 1,
            ]]),
        ]);
        // Valeur déjà chiffrée, comme GLPI l'enregistre pour une configuration sécurisée.
        $DB->update('glpi_configs', ['value' => $encrypted], [
            'context' => VirtualizationConfig::CONTEXT, 'name' => VirtualizationConfig::PROXMOX_SECRET_KEY,
        ]);
        if (countElementsInTable('glpi_configs', ['name' => VirtualizationConfig::PROXMOX_SECRET_KEY]) === 0) {
            $DB->insert('glpi_configs', [
                'context' => VirtualizationConfig::CONTEXT,
                'name'    => VirtualizationConfig::PROXMOX_SECRET_KEY,
                'value'   => $encrypted,
            ]);
        }
        $DB->insert(VirtualizationTables::VMS, [
            'entities_id' => $this->entity, 'source' => 'proxmox', 'vm_key' => 'qemu/777', 'name' => 'vm-ancienne',
        ]);

        VirtualizationConnections::migrateLegacySettings();

        $connections = VirtualizationConnections::all();
        $this->assertCount(1, $connections);
        $first = $connections[0];
        $this->assertSame('proxmox', $first['source']);
        $this->assertSame('https://pve-ancien.example.test:8006', $first['url']);
        $this->assertSame('audit@pve!ancien', $first['identity']);
        $this->assertTrue($first['has_secret']);
        $this->assertFalse($first['verify_tls']);
        $this->assertTrue($first['use_common_entity']);
        $this->assertSame(1, VirtualizationConnections::lastRead($first['id'])['vms']);
        // Secret recopié chiffré, sans être déchiffré ni rechiffré.
        $this->assertSame($encrypted, (string) $DB->request([
            'SELECT' => ['secret'], 'FROM' => VirtualizationTables::CONNECTIONS, 'WHERE' => ['id' => $first['id']],
        ])->current()['secret']);
        $this->assertSame(1, countElementsInTable(VirtualizationTables::VMS, [
            'vm_key' => 'qemu/777', VirtualizationTables::CONNECTION_FK => $first['id'],
        ]));
        $this->assertSame([], \Config::getConfigurationValues(VirtualizationConfig::CONTEXT, [
            VirtualizationConfig::PROXMOX_URL_KEY, VirtualizationConfig::PROXMOX_SECRET_KEY,
            VirtualizationConfig::LAST_READ_KEY,
        ]));
        // Rejouable : rien de plus à la deuxième passe.
        VirtualizationConnections::migrateLegacySettings();
        $this->assertCount(1, VirtualizationConnections::all());
    }
}
