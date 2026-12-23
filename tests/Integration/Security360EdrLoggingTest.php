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

use Config;
use GlpiPlugin\Grcmanager\AssetSecurity360;
use GlpiPlugin\Grcmanager\Feature\Security360MoreSourcesFeature as Sources;
use GlpiPlugin\Grcmanager\LogCoverage;
use GlpiPlugin\Grcmanager\SentinelOneAlert;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConnections;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules as Rules;

/**
 * Issue #1513 (couverture) : sources « protection des postes » (SentinelOne, lue par la tâche
 * automatique) et « journalisation » de la vue Sécurité 360° d'un ordinateur. Discrètes sans
 * données ni droit ; état exact selon l'agent (actif, inactif, absent) et les alertes en attente ;
 * réception des journaux récente ou interrompue. Aucune assertion sur un libellé traduit.
 */
final class Security360EdrLoggingTest extends GrcmanagerIntegrationTestCase
{
    private string $suffix = '';

    private \Computer $server;

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->suffix = (string) random_int(1000, 9999);
        $entity = $this->createTestEntity(0, 'PHPU-1513-S360-' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiactive_entity'] = $entity;
        $this->reset();

        $serverType = (int) (new \ComputerType())->import(['name' => 'Server']);
        $computer = new \Computer();
        $id = (int) $computer->add([
            'name' => $this->host(), 'entities_id' => $entity, 'computertypes_id' => $serverType,
        ]);
        $this->assertGreaterThan(0, $id);
        $computer->getFromDB($id);
        $this->server = $computer;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        $this->reset();
        parent::tearDown();
    }

    private function reset(): void
    {
        LogCoverage::reset();
        AssetSecurity360::reset();
    }

    private function host(): string
    {
        return 'phpu1513-s360-' . $this->suffix;
    }

    /** Connecteur configuré et déjà lu par la tâche automatique (configuration annulée en fin de test). */
    private function sentinelOneRead(): void
    {
        // Issue #1797 : connexion SentinelOne (une par site).
        SentinelOneConnections::save(
            0,
            'PHPU-1513',
            'https://phpu1513.sentinelone.example.test',
            'PHPU-1513-fake-token',
            false,
            0,
            true
        );
        SentinelOneConfig::setLastRun(['agents' => ['items' => 1, 'complete' => true, 'error' => '']]);
    }

    private function agent(bool $active): void
    {
        global $DB;

        $DB->insert(SentinelOneAlert::AGENTS_TABLE, [
            'agent_id' => 'phpu1513-' . bin2hex(random_bytes(6)), 'computer_name' => $this->host(),
            'is_active' => $active ? 1 : 0, 'last_active' => date('Y-m-d H:i:s', time() - 600),
            'computers_id' => $this->server->getID(), 'entities_id' => (int) $this->server->fields['entities_id'],
        ]);
    }

    public function testTheProtectionSourceFollowsTheAgentAndItsAlerts(): void
    {
        global $DB;

        $this->sentinelOneRead();
        $this->assertTrue(\GlpiPlugin\Grcmanager\Services\Control\SentinelOneEvidenceProvider::hasData());

        // Aucun agent rapproché : l'ordinateur n'est pas protégé.
        $none = Sources::edr($this->server);
        $this->assertNotNull($none);
        $this->assertSame(Rules::STATUS_WARNING, $none['status']);

        $this->agent(false);
        $this->assertSame(Rules::STATUS_WARNING, Sources::edr($this->server)['status'], 'agent inactif');

        $this->agent(true);
        $active = Sources::edr($this->server);
        $this->assertSame(Rules::STATUS_OK, $active['status'], 'agent actif, aucune alerte');
        $this->assertCount(1, $active['facts'], 'dernière activité vue par la console');

        // Alerte en attente d'examen : critique. Une alerte déjà traitée ne compte pas.
        foreach (['ignored', SentinelOneAlert::STATUS_PENDING] as $i => $status) {
            $DB->insert(SentinelOneAlert::getTable(), [
                'external_id' => 'phpu1513-' . $this->suffix . '-' . $i, 'name' => 'PHPU-1513-THREAT',
                'computers_id' => $this->server->getID(), 'status' => $status,
                'entities_id' => (int) $this->server->fields['entities_id'],
            ]);
            if ($status === 'ignored') {
                $this->assertSame(Rules::STATUS_OK, Sources::edr($this->server)['status']);
            }
        }
        $this->assertSame(Rules::STATUS_CRITICAL, Sources::edr($this->server)['status']);

        // Sans le droit des incidents de sécurité : source absente.
        $_SESSION['glpiactiveprofile'][SentinelOneAlert::RIGHTNAME] = 0;
        $this->assertNull(Sources::edr($this->server));
    }

    public function testTheProtectionSourceIsAbsentWhileTheConnectorHasReadNothing(): void
    {
        $GLOBALS['DB']->delete(SentinelOneConnections::TABLE, ['id' => ['>', 0]]);
        Config::setConfigurationValues(SentinelOneConfig::CONTEXT, [SentinelOneConfig::LAST_RUN_KEY => '']);
        $this->agent(true);
        $this->assertNull(Sources::edr($this->server));
    }

    public function testTheLoggingSourceFollowsTheLastEventReceived(): void
    {
        $this->assertNull(Sources::logging($this->server), 'aucune plateforme importée');

        $recent = time() - 1800;
        $result = LogCoverage::import('splunk', "host,ip,lastTime\n" . $this->host() . ",," . $recent . "\n");
        $this->assertSame([], $result['errors']);
        $this->reset();
        $logging = Sources::logging($this->server);
        $this->assertNotNull($logging);
        $this->assertSame(Rules::STATUS_OK, $logging['status']);
        $this->assertSame(LogCoverage::getSearchURL(), $logging['url']);
        $this->assertNotEmpty($logging['facts'], 'plateforme citée');

        // Plus aucun événement depuis un mois : réception interrompue.
        LogCoverage::import('splunk', "host,ip,lastTime\n" . $this->host() . ",," . (time() - 30 * 86400) . "\n");
        $this->reset();
        $this->assertContains(
            Sources::logging($this->server)['status'],
            [Rules::STATUS_WARNING, Rules::STATUS_CRITICAL]
        );
    }
}
