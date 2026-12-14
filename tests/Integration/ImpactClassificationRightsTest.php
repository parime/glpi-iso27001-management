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
use GlpiPlugin\Grcmanager\ImpactAnalysis;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Impact\ImpactGraph;

/**
 * Issue #1558 : l'analyse d'impact (rubrique Risques) et la cartographie montrent la disponibilité,
 * le RTO et le RPO de la classification des actifs seulement avec le droit de la classification (droit
 * commun du SMSI), et jamais pour un élément que la personne ne peut pas lire. Aucune assertion ne
 * dépend de la langue : seuls les niveaux, les durées, les clés et les nombres sont vérifiés.
 *
 * Graphe : hyperviseur visible -> VM critique -> application visible. La VM est classée en
 * disponibilité haute avec un RTO et un RPO ; elle est visible, ou dans une entité hors de la session.
 */
final class ImpactClassificationRightsTest extends GrcmanagerIntegrationTestCase
{
    private const RTO = 4;
    private const RPO = 24;
    private const OTHER_ENTITY = 987654;

    /** @var array<string, mixed> */
    private array $savedProfile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        parent::tearDown();
    }

    private function grant(int $common): void
    {
        $_SESSION['glpiactiveprofile'][SectionRights::RISK] = READ;
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = $common;
    }

    /**
     * @return array{hypervisor: int, vm: int, app: int}
     */
    private function graph(bool $vmVisible): array
    {
        global $DB;

        $suffix = (string) random_int(1000, 9999);
        $make = static fn (string $name): int => (int) (new Computer())->add([
            'name' => 'PhpUnitDemo 1558 ' . $name . ' ' . $suffix, 'entities_id' => 0,
        ]);
        $ids = ['hypervisor' => $make('hv'), 'vm' => $make('vm'), 'app' => $make('app')];
        if (!$vmVisible) {
            $DB->update(Computer::getTable(), ['entities_id' => self::OTHER_ENTITY], ['id' => $ids['vm']]);
        }
        foreach ([[$ids['hypervisor'], $ids['vm']], [$ids['vm'], $ids['app']]] as [$source, $impacted]) {
            $DB->insert('glpi_impactrelations', [
                'itemtype_source' => Computer::class, 'items_id_source' => $source,
                'itemtype_impacted' => Computer::class, 'items_id_impacted' => $impacted,
            ]);
        }
        $DB->insert(AssetClassification::getTable(), [
            'itemtype' => Computer::class, 'items_id' => $ids['vm'], 'availability' => 'high',
            'rto_hours' => self::RTO, 'rpo_hours' => self::RPO,
        ]);
        // RTO de l'application plus court que celui de la VM : objectif de reprise incohérent.
        $DB->insert(AssetClassification::getTable(), [
            'itemtype' => Computer::class, 'items_id' => $ids['app'], 'rto_hours' => 1,
        ]);

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private static function analyze(int $computerId): array
    {
        $computer = new Computer();
        self::assertTrue($computer->getFromDB($computerId));

        return ImpactAnalysis::analyze($computer);
    }

    /**
     * @param array<string, mixed> $analysis
     * @return array<string, mixed>
     */
    private static function vmRow(array $analysis): array
    {
        $rows = array_values(array_filter($analysis['downstream'], static fn (array $d): bool => $d['depth'] === 1));
        self::assertCount(1, $rows);

        return $rows[0];
    }

    public function testClassificationShownWithItsRight(): void
    {
        $ids = $this->graph(true);
        $this->grant(READ);

        $analysis = self::analyze($ids['hypervisor']);
        $vm = self::vmRow($analysis);
        $this->assertSame(['high', self::RTO, self::RPO], [$vm['availability'], $vm['rto'], $vm['rpo']]);
        $this->assertCount(1, $analysis['spof_for'], "seul hyperviseur de la VM critique");
        $this->assertNotSame([], self::analyze($ids['vm'])['recovery']);
        $this->assertSame(
            self::RTO,
            Cartography::describe(ImpactGraph::key(Computer::class, $ids['vm']))['rto']
        );
        $this->assertGreaterThan(1, count(ImpactAnalysis::continuityRows()));
    }

    public function testNoClassificationWithoutItsRight(): void
    {
        $ids = $this->graph(true);
        $this->grant(0);

        $this->assertFalse(ImpactAnalysis::canReadClassification());
        $analysis = self::analyze($ids['hypervisor']);
        $vm = self::vmRow($analysis);
        $this->assertTrue($vm['visible']);
        $this->assertSame(['', 0, 0], [$vm['availability'], $vm['rto'], $vm['rpo']]);
        $this->assertSame([], $analysis['spof_for']);
        $this->assertSame([], ImpactAnalysis::criticalKeys());
        $this->assertSame([], ImpactAnalysis::rtoByKey());
        $this->assertSame([], self::analyze($ids['vm'])['recovery']);
        $this->assertSame([], ImpactAnalysis::allSinglePoints());
        $this->assertCount(1, ImpactAnalysis::continuityRows(), "en-tête seul de l'export");
        $this->assertSame(0, Cartography::describe(ImpactGraph::key(Computer::class, $ids['vm']))['rto']);
        foreach ($analysis['graph'] as $element) {
            $this->assertStringNotContainsString('availability-high', (string) ($element['classes'] ?? ''));
        }
    }

    public function testNothingOfAnInvisibleItem(): void
    {
        $ids = $this->graph(false);
        $this->grant(READ);

        $analysis = self::analyze($ids['hypervisor']);
        $vm = self::vmRow($analysis);
        $this->assertFalse($vm['visible']);
        $this->assertSame(['', 0, 0], [$vm['availability'], $vm['rto'], $vm['rpo']]);
        $this->assertSame([], $analysis['spof_for'], "VM critique non lisible : rien n'est annoncé");
        $vmKey = ImpactGraph::key(Computer::class, $ids['vm']);
        foreach ($analysis['graph'] as $element) {
            if (($element['data']['id'] ?? '') === $vmKey) {
                $this->assertStringNotContainsString('RTO', (string) $element['data']['label']);
                $this->assertStringNotContainsString('availability-high', (string) $element['classes']);
            }
        }
        $this->assertSame([], self::analyze($ids['app'])['recovery'], 'RTO de la VM non lisible jamais cité');
        foreach (ImpactAnalysis::allSinglePoints() as $group) {
            foreach ($group['critical'] as $critical) {
                $this->assertTrue($critical['visible']);
            }
        }
        foreach (array_slice(ImpactAnalysis::continuityRows(), 1) as $row) {
            $this->assertStringNotContainsString('1558 vm', $row[0]);
        }
    }
}
