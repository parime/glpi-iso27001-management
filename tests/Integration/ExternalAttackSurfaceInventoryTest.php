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
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\ExternalAttackSurface;
use GlpiPlugin\Grcmanager\Install\AttackSurfaceTables;
use GlpiPlugin\Grcmanager\Install\UptimeKumaTables;
use GlpiPlugin\Grcmanager\NetworkFlow;
use GlpiPlugin\Grcmanager\Services\AttackSurface\AttackSurfaceRules as Rules;

/**
 * Issue #1513 (couverture) : surface d'attaque externe, rapprochement des noms publiés avec
 * l'inventaire visible dans la session (noms DNS et adresses IP des cartes réseau, enregistrements
 * des domaines, certificats, flux publiés sur Internet, sondes Uptime Kuma) et gestion des domaines
 * surveillés, limitée aux entités de la session et tracée dans le journal d'audit. Aucune requête
 * vers le service de transparence des certificats. Données fictives (example.test, 203.0.113.0/24).
 */
final class ExternalAttackSurfaceInventoryTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $entity = 0;

    private int $foreign = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->entity = $this->createTestEntity(0, 'PHPU-1513 surface');
        $this->foreign = $this->createTestEntity(0, 'PHPU-1513 surface foreign');
        $this->useEntity($this->entity);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    private function useEntity(int $entity): void
    {
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiactive_entity'] = $entity;
    }

    /**
     * Ordinateur avec une carte réseau nommée dans un domaine FQDN de GLPI et une adresse IP.
     */
    private function computerWithNetworkName(string $name, string $host, string $fqdn, string $ip, int $entity): int
    {
        global $DB;

        $computerId = (int) (new Computer())->add(['name' => $name, 'entities_id' => $entity]);
        $DB->insert('glpi_networkports', [
            'itemtype' => Computer::class, 'items_id' => $computerId, 'entities_id' => $entity,
            'instantiation_type' => 'NetworkPortEthernet', 'name' => 'eth0',
        ]);
        $portId = (int) $DB->insertId();
        $DB->insert('glpi_fqdns', ['name' => $fqdn, 'fqdn' => $fqdn, 'entities_id' => $entity]);
        $fqdnId = (int) $DB->insertId();
        $DB->insert('glpi_networknames', [
            'itemtype' => 'NetworkPort', 'items_id' => $portId, 'name' => $host, 'fqdns_id' => $fqdnId,
            'entities_id' => $entity,
        ]);
        $nameId = (int) $DB->insertId();
        $DB->insert('glpi_ipaddresses', [
            'entities_id' => $entity, 'items_id' => $nameId, 'itemtype' => 'NetworkName', 'version' => 4,
            'name' => $ip, 'mainitems_id' => $computerId, 'mainitemtype' => Computer::class,
        ]);

        return $computerId;
    }

    public function testTheInventoryIndexOnlyHoldsWhatTheSessionCanSee(): void
    {
        global $DB;

        $mine = $this->computerWithNetworkName('PHPU-1513-MAIL', 'mail', 'example.test', '203.0.113.10', $this->entity);
        $this->computerWithNetworkName('PHPU-1513-HIDDEN', 'secret', 'example.test', '203.0.113.99', $this->foreign);

        $DB->insert('glpi_domains', ['name' => 'example.test', 'entities_id' => $this->entity]);
        $domainId = (int) $DB->insertId();
        foreach (['intranet', '@', 'api.example.test.'] as $record) {
            $DB->insert('glpi_domainrecords', [
                'name' => $record, 'domains_id' => $domainId, 'entities_id' => $this->entity, 'ttl' => 3600,
            ]);
        }
        $DB->insert('glpi_certificates', [
            'name' => 'PHPU-1513 wildcard', 'dns_name' => '*.shop', 'dns_suffix' => 'example.test',
            'entities_id' => $this->entity,
        ]);
        $DB->insert('glpi_certificates', [
            'name' => 'PHPU-1513 hidden cert', 'dns_name' => 'hidden.example.test', 'entities_id' => $this->foreign,
        ]);
        $DB->insert(NetworkFlow::getTable(), [
            'name' => 'PHPU-1513 portal', 'flow_type' => 'internet_publication', 'is_active' => 1,
            'destination_label' => 'https://portal.example.test/login', 'ports' => '443',
        ]);
        $DB->insert(NetworkFlow::getTable(), [
            'name' => 'PHPU-1513 old portal', 'flow_type' => 'internet_publication', 'is_active' => 0,
            'destination_label' => 'old.example.test', 'ports' => '443',
        ]);
        $DB->insert(UptimeKumaTables::MONITORS, [
            'entities_id' => $this->entity, 'monitor_key' => 'phpu-1513', 'name' => 'PHPU-1513 status page',
            'url' => 'https://status.example.test/health', 'hostname' => '',
        ]);

        $index = ExternalAttackSurface::inventory();

        $this->assertSame([$mine], array_column($index['assets']['mail.example.test'] ?? [], 'id'));
        $this->assertSame([$mine], array_column($index['ips']['203.0.113.10'] ?? [], 'id'));
        $this->assertArrayNotHasKey('secret.example.test', $index['assets'], 'actif d\'une autre entité');
        $this->assertArrayNotHasKey('203.0.113.99', $index['ips']);
        $this->assertArrayHasKey('intranet.example.test', $index['records']);
        $this->assertArrayHasKey('example.test', $index['records'], 'enregistrement @ : le domaine lui-même');
        $this->assertArrayHasKey('api.example.test', $index['records'], 'nom complet gardé tel quel');
        $this->assertSame(['PHPU-1513 wildcard'], $index['certificates']['shop.example.test'] ?? []);
        $this->assertArrayNotHasKey('hidden.example.test', $index['certificates']);
        $this->assertArrayHasKey('portal.example.test', $index['published_labels']);
        $this->assertArrayNotHasKey('old.example.test', $index['published_labels'], 'flux inactif ignoré');
        $this->assertSame(['PHPU-1513 status page'], $index['monitors']['status.example.test'] ?? []);

        $portal = ExternalAttackSurface::matches('portal.example.test', $index);
        $this->assertTrue($portal['published']);
        $this->assertSame([], $portal['assets']);
        $mail = ExternalAttackSurface::matches('mail.example.test', $index);
        $this->assertFalse($mail['published']);
        $this->assertCount(1, $mail['assets']);
        $this->assertSame(Rules::VERDICT_UNKNOWN, Rules::verdict(
            ExternalAttackSurface::matches('nowhere.example.test', $index),
            false
        ));

        // Sans le droit de lire les ordinateurs, aucun actif n'est rapproché.
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        $_SESSION['glpiactiveprofile']['networking'] = 0;
        $_SESSION['glpiactiveprofile']['appliance'] = 0;
        $this->assertSame([], ExternalAttackSurface::inventory()['assets']);
    }

    public function testWatchedDomainsStayInTheirEntityAndEveryChangeIsTraced(): void
    {
        global $DB;

        $audit = static fn (string $action): int => countElementsInTable(AuditLog::getTable(), [
            'itemtype' => ExternalAttackSurface::class, 'action' => $action,
        ]);
        $created = $audit('config_change');
        $this->assertSame('', ExternalAttackSurface::addDomain('PHPU-1513.example.test'));
        $id = (int) ExternalAttackSurface::domains()[0]['id'];
        $this->assertSame($created + 1, $audit('config_change'));
        $rows = ExternalAttackSurface::domainRows();
        $this->assertSame('phpu-1513.example.test', $rows[0]['name']);
        $this->assertFalse($rows[0]['is_active'], 'ajouté désactivé : aucune recherche lancée');
        $this->assertSame('', $rows[0]['last_check']);

        // Même état demandé : rien n'est tracé.
        $this->assertTrue(ExternalAttackSurface::setDomainActive($id, false));
        $this->assertSame($created + 1, $audit('config_change'));
        $this->assertTrue(ExternalAttackSurface::setDomainActive($id, true));
        $this->assertSame($created + 2, $audit('config_change'));

        $DB->insert(AttackSurfaceTables::HOSTS, [
            'entities_id' => $this->entity, 'plugin_grcmanager_attacksurfacedomains_id' => $id,
            'hostname' => 'www.phpu-1513.example.test', 'sources' => Rules::SOURCE_CT,
        ]);

        // Une autre entité ne voit ni ne change ni ne supprime ce domaine.
        $this->useEntity($this->foreign);
        $this->assertSame([], ExternalAttackSurface::domains());
        $this->assertFalse(ExternalAttackSurface::setDomainActive($id, false));
        $this->assertFalse(ExternalAttackSurface::deleteDomain($id));
        $this->assertSame('', ExternalAttackSurface::addDomain('phpu-1513.example.test'), 'même nom, autre entité');

        $this->useEntity($this->entity);
        $this->assertTrue(ExternalAttackSurface::deleteDomain($id));
        $this->assertSame(0, countElementsInTable(AttackSurfaceTables::HOSTS, [
            'plugin_grcmanager_attacksurfacedomains_id' => $id,
        ]), 'noms trouvés retirés avec le domaine');
        $this->assertSame(1, countElementsInTable(AuditLog::getTable(), [
            'itemtype' => ExternalAttackSurface::class, 'action' => 'purge', 'items_id' => $id,
        ]));
        $this->assertFalse(ExternalAttackSurface::deleteDomain($id));
        $this->assertFalse(ExternalAttackSurface::setDomainActive(0, true));
    }

    public function testAtMostMaxDomainsPerEntity(): void
    {
        global $DB;

        for ($i = 0; $i < ExternalAttackSurface::MAX_DOMAINS; $i++) {
            $DB->insert(AttackSurfaceTables::DOMAINS, [
                'entities_id' => $this->entity, 'name' => 'd' . $i . '.phpu-1513.test', 'is_active' => 0,
            ]);
        }
        $this->assertSame('limit', ExternalAttackSurface::addDomain('one-more.phpu-1513.test'));
        $this->assertSame('name', ExternalAttackSurface::addDomain('203.0.113.10'));
    }

    public function testThePeriodicTaskReadsNothingWhileDisabled(): void
    {
        ExternalAttackSurface::saveSettings(false, 5);
        $task = new CronTask();
        $this->assertSame(0, ExternalAttackSurface::cronAttacksurface($task));
        $this->assertSame(0, (int) (new \ReflectionProperty(CronTask::class, 'volume'))->getValue($task));
        $this->assertNotSame([], ExternalAttackSurface::cronInfo(ExternalAttackSurface::CRON_NAME));
        $this->assertSame([], ExternalAttackSurface::cronInfo('phpu-1513'));

        // Chaque état de recherche et chaque refus de saisie a son propre message.
        $statuses = [Rules::STATUS_OK, Rules::STATUS_UNAVAILABLE, Rules::STATUS_RATE_LIMITED, Rules::STATUS_INVALID,
            Rules::STATUS_TOO_LARGE, Rules::STATUS_REFUSED, ''];
        $this->assertCount(count($statuses), array_unique(array_map(
            [ExternalAttackSurface::class, 'statusLabel'],
            $statuses
        )));
        $codes = ['name', 'duplicate', 'limit', 'disabled', 'format', 'size', 'source', 'upload', 'other'];
        $this->assertCount(count($codes), array_unique(array_map(
            [ExternalAttackSurface::class, 'errorMessage'],
            $codes
        )));
        $this->assertSame(
            [Rules::VERDICT_UNKNOWN, Rules::VERDICT_UNDECLARED, Rules::VERDICT_KNOWN, Rules::VERDICT_REVIEWED],
            array_keys(ExternalAttackSurface::verdictInfos())
        );
    }
}
