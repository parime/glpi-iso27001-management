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
        VirtualizationConfig::saveConnection(
            Rules::SOURCE_PROXMOX,
            'https://pve.example.test:8006',
            'audit@pve!grc',
            'secret-fictif',
            false,
            true
        );
        VirtualizationConfig::saveSettings(['snapshot_days' => 7]);
    }

    protected function tearDown(): void
    {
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

    private static function proxmox(int $versionStatus = 200): ProxmoxClient
    {
        $answers = self::fixture('proxmox');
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
        VirtualizationConfig::saveConnection(Rules::SOURCE_PROXMOX, '', '', '', true, true);
        VirtualizationConfig::saveConnection(Rules::SOURCE_VCENTER, '', '', '', true, true);
        $this->assertFalse(Virtualization::isEnabled());
        $this->assertFalse(Virtualization::getMenuContent());
        $this->assertSame('', (new Virtualization())->getTabNameForItem(Computer::getById($this->computers['host'])));

        $saved = VirtualizationConfig::saveConnection(
            Rules::SOURCE_PROXMOX,
            'https://pve.example.test:8006',
            'audit@pve!grc',
            'autre-secret-fictif',
            false,
            true
        );
        $this->assertTrue($saved['saved']);
        // Seul le fait que le secret ait changé est journalisé, jamais sa valeur.
        $this->assertSame('changed', $saved['changes'][VirtualizationConfig::PROXMOX_SECRET_KEY]);
        $this->assertTrue(VirtualizationConfig::hasSecret(Rules::SOURCE_PROXMOX));
        $this->assertTrue(Virtualization::isEnabled());
        $this->assertIsArray(Virtualization::getMenuContent());

        $refused = VirtualizationConfig::saveConnection(
            Rules::SOURCE_PROXMOX,
            'https://pve.example.test:8006',
            'jeton-sans-forme',
            '',
            false,
            true
        );
        $this->assertFalse($refused['saved']);
    }

    public function testReadMatchesVmsAndReportsTheGaps(): void
    {
        $result = Virtualization::read([Rules::SOURCE_PROXMOX => self::proxmox()]);
        $this->assertSame('', $result['error']);
        $this->assertSame(
            ['error' => '', 'hosts' => 2, 'vms' => 4, 'truncated' => false],
            $result['sources']['proxmox']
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
        Virtualization::read([Rules::SOURCE_PROXMOX => self::proxmox()]);
        $failed = Virtualization::read([Rules::SOURCE_PROXMOX => self::proxmox(401)]);
        $this->assertSame(ProxmoxClient::ERROR_UNAUTHORIZED, $failed['error']);
        $this->assertSame(4, countElementsInTable(VirtualizationTables::VMS, ['entities_id' => $this->entity]));
        $last = VirtualizationConfig::lastRead(Rules::SOURCE_PROXMOX);
        $this->assertSame(ProxmoxClient::ERROR_UNAUTHORIZED, $last['error']);
        $this->assertSame(4, $last['vms']);
        $this->assertNotSame('', Virtualization::errorMessage($last['error'], Rules::SOURCE_PROXMOX));
    }

    public function testBothSourcesAreReadAndKeptApart(): void
    {
        $result = Virtualization::read([
            Rules::SOURCE_PROXMOX => self::proxmox(),
            Rules::SOURCE_VCENTER => self::vcenter(),
        ]);
        $this->assertSame('', $result['error']);
        $this->assertSame(3, $result['sources']['vcenter']['vms']);
        $this->assertSame(7, countElementsInTable(VirtualizationTables::VMS, ['entities_id' => $this->entity]));
        // Trois VM vCenter sans ordinateur, plus web-01.
        $this->assertSame(4, Virtualization::summary()['missing']);

        // Une nouvelle lecture d'une source ne touche pas l'autre.
        Virtualization::read([Rules::SOURCE_PROXMOX => self::proxmox()]);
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
        Virtualization::read([Rules::SOURCE_PROXMOX => self::proxmox()]);
        $evidence = Virtualization::evidence('A.8.14');
        $this->assertIsArray($evidence);
        $this->assertSame(1, $evidence['critical_no_ha']);
        $this->assertNull(Virtualization::evidence('A.5.1'));

        $this->assertTrue(Virtualization::clear());
        $this->assertSame(0, countElementsInTable(VirtualizationTables::VMS, ['entities_id' => $this->entity]));
        $this->assertFalse(Virtualization::pageData()['readings']);
    }
}
