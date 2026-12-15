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
use GlpiPlugin\Grcmanager\Cartography;
use GlpiPlugin\Grcmanager\NetworkFlow;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Cartography\DependencyWalker;
use GlpiPlugin\Grcmanager\Services\Cartography\Source\FlowSource;
use GlpiPlugin\Grcmanager\Services\Impact\ImpactGraph;

/**
 * Issue #1556 : le calque des flux de la cartographie lit la matrice des flux (registre sensible,
 * cloisonné par entité) seulement avec son droit et dans les entités de la session ; le nombre de flux
 * de publication vers Internet de l'onglet Classification suit le même droit. Aucune assertion ne
 * dépend de la langue : seuls les ports (données du test), les clés et les nombres sont vérifiés.
 */
final class CartographyFlowRightsTest extends GrcmanagerIntegrationTestCase
{
    private const PORTS = '15560';

    /** @var array<string, mixed> */
    private array $savedProfile = [];
    private int $client = 0;
    private int $server = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->client = (int) (new Computer())->add(['name' => 'PhpUnitDemo 1556 client', 'entities_id' => 0]);
        $this->server = (int) (new Computer())->add(['name' => 'PhpUnitDemo 1556 serveur', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $this->client);
        $this->assertGreaterThan(0, $this->server);
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        parent::tearDown();
    }

    private function grant(int $risk, int $sensitive): void
    {
        $_SESSION['glpiactiveprofile'][SectionRights::RISK] = $risk;
        $_SESSION['glpiactiveprofile'][NetworkFlow::RIGHTNAME] = $sensitive;
    }

    private function addFlow(int $entityId, string $ports = self::PORTS): void
    {
        global $DB;

        $DB->insert(NetworkFlow::getTable(), [
            'name'                 => 'PhpUnitDemo 1556 flux ' . $ports,
            'entities_id'          => $entityId,
            'source_itemtype'      => Computer::class,
            'source_items_id'      => $this->client,
            'destination_itemtype' => Computer::class,
            'destination_items_id' => $this->server,
            'protocol'             => 'tcp',
            'ports'                => $ports,
            'is_active'            => 1,
        ]);
    }

    /**
     * @return list<string> ports des flux listés par la carte du client
     */
    private function mappedPorts(): array
    {
        $client = new Computer();
        $this->assertTrue($client->getFromDB($this->client));
        $map = Cartography::map($client, DependencyWalker::DOWN, ['flows' => true]);

        return array_values(array_map(static fn (array $flow): string => (string) $flow['ports'], $map['flow_list']));
    }

    public function testFlowsAreMappedWithTheFlowMatrixRight(): void
    {
        $this->addFlow(0);
        $this->grant(READ, READ);

        $this->assertTrue(FlowSource::readable());
        $this->assertContains(ImpactGraph::key(Computer::class, $this->server), FlowSource::supporters(
            Computer::class,
            $this->client
        ));
        $this->assertSame([self::PORTS], $this->mappedPorts());
    }

    public function testNoFlowWithoutTheFlowMatrixRight(): void
    {
        $this->addFlow(0);
        $this->grant(READ, 0);

        $this->assertFalse(FlowSource::readable());
        $this->assertSame([], FlowSource::supporters(Computer::class, $this->client));
        $this->assertSame([], FlowSource::dependents(Computer::class, $this->server));
        $keys = [ImpactGraph::key(Computer::class, $this->client), ImpactGraph::key(Computer::class, $this->server)];
        $this->assertSame([], FlowSource::between($keys));
        $this->assertSame([], $this->mappedPorts(), 'calque des flux absent de la carte');
    }

    public function testFlowsOfAnotherEntityAreNotRead(): void
    {
        // Entité absente de la session : le flux n'est ni parcouru ni listé, même avec le droit.
        $this->addFlow(987654, '15561');
        $this->grant(READ, READ);

        $this->assertSame([], FlowSource::supporters(Computer::class, $this->client));
        $this->assertSame([], $this->mappedPorts());
    }

    public function testInternetPublicationCountFollowsTheFlowMatrixRight(): void
    {
        $context = ['environment' => '', 'exposure' => '', 'flows' => 2, 'exposed' => true];

        $this->grant(0, READ);
        $this->assertSame(2, AssetClassification::visibleContext($context)['flows']);

        $this->grant(0, 0);
        $hidden = AssetClassification::visibleContext($context);
        $this->assertSame(0, $hidden['flows']);
        // Issue #1586 : exposition déduite des flux, réservée au droit de la matrice.
        $this->assertFalse($hidden['exposed']);
        $this->assertTrue($hidden['reserved']);
    }

    /**
     * Issue #1586 : une exposition saisie sur l'actif (classification) reste montrée sans le droit
     * de la matrice des flux ; avec ce droit, l'exposition déduite des flux est montrée.
     */
    public function testDeclaredExposureStaysVisibleWithoutTheFlowMatrixRight(): void
    {
        $declared = ['environment' => '', 'exposure' => 'internet', 'flows' => 1, 'exposed' => true];

        $this->grant(0, 0);
        $shown = AssetClassification::visibleContext($declared);
        $this->assertTrue($shown['exposed']);
        $this->assertFalse($shown['reserved']);
        $this->assertSame(0, $shown['flows']);

        $this->grant(0, READ);
        $deduced = ['environment' => '', 'exposure' => '', 'flows' => 1, 'exposed' => true];
        $shown = AssetClassification::visibleContext($deduced);
        $this->assertTrue($shown['exposed']);
        $this->assertFalse($shown['reserved']);
    }
}
