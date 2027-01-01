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

use GlpiPlugin\Grcmanager\Config\Block\ConnectorHealthBlock;
use GlpiPlugin\Grcmanager\Config\Block\VeeamConnectorBlock;
use GlpiPlugin\Grcmanager\ConnectorHealth;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConnections;

/**
 * État de la dernière lecture des connecteurs : tableau de l'onglet Connecteurs et lectures en échec
 * annoncées en haut des pages d'exploitation. Bilans écrits directement, aucun appel réseau.
 */
final class ConnectorHealthTest extends GrcmanagerIntegrationTestCase
{
    private const DATE = '2026-05-04 10:00:00';

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = [
            'glpiactiveprofile'         => $_SESSION['glpiactiveprofile'],
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
        ];
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        parent::tearDown();
    }

    /** @param array<string, mixed> $read */
    private function kuma(array $read, bool $enabled = true, int $entity = 0): void
    {
        $saved = UptimeKumaConfig::save(
            'https://status.example.test/',
            'cle-' . 'fictive',
            false,
            '',
            $entity,
            $enabled
        );
        $this->assertTrue($saved['saved']);
        UptimeKumaConfig::saveLastRead($read);
    }

    /** @return array<string, mixed>|null */
    private static function row(string $key): ?array
    {
        return array_column(ConnectorHealth::rows(), null, 'key')[$key] ?? null;
    }

    private function shown(string $page): string
    {
        ob_start();
        ConnectorHealth::showFailures($page);

        return (string) ob_get_clean();
    }

    public function testStateFollowsTheLastReading(): void
    {
        $this->kuma([]);
        $this->assertSame(ConnectorHealth::STATE_NEVER, self::row('kuma')['state'] ?? null);

        $this->kuma(['date' => self::DATE]);
        $row = self::row('kuma');
        $this->assertSame(ConnectorHealth::STATE_OK, $row['state'] ?? null);
        $this->assertSame(self::DATE, $row['date']);
        $this->assertSame([], ConnectorHealth::failures(['kuma']));

        $this->kuma(['date' => self::DATE, 'error' => 'auth']);
        $row = self::row('kuma');
        $this->assertSame(ConnectorHealth::STATE_ERROR, $row['state'] ?? null);
        $this->assertCount(1, $row['reasons']);
        $this->assertNotSame('', $row['reasons'][0]);
        $this->assertSame(self::DATE, $row['success']);
        // En échec d'abord, y compris à côté des connecteurs déjà réglés d'une instance partagée.
        $this->assertSame(ConnectorHealth::STATE_ERROR, ConnectorHealth::rows()[0]['state']);
        $this->assertCount(1, ConnectorHealth::failures(['kuma']));
    }

    public function testAnUnconfiguredConnectorIsNotShown(): void
    {
        $this->assertTrue(UptimeKumaConfig::save('', '', true, '', 0, false)['saved']);

        $this->assertNull(self::row('kuma'));
    }

    public function testStoppedAutomaticReadingIsNotAnnounced(): void
    {
        $this->kuma(['date' => self::DATE, 'error' => 'auth'], false);

        $this->assertSame(ConnectorHealth::STATE_ERROR, self::row('kuma')['state'] ?? null);
        $this->assertSame([], ConnectorHealth::failures(['kuma']));
        $this->assertStringNotContainsString('Uptime Kuma', $this->shown('assetsecurity'));
    }

    public function testRightsAndEntitiesOfThePageApply(): void
    {
        $hidden = $this->createTestEntity(0, 'PhpUnitDemo ' . uniqid());
        $this->kuma(['date' => self::DATE, 'error' => 'auth'], true, $hidden);
        $_SESSION['glpiactiveentities'] = [0 => 0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $this->assertNull(self::row('kuma'));

        $this->kuma(['date' => self::DATE, 'error' => 'auth']);
        $this->assertNotNull(self::row('kuma'));
        foreach (array_keys($_SESSION['glpiactiveprofile']) as $right) {
            if (str_starts_with((string) $right, 'plugin_grcmanager')) {
                $_SESSION['glpiactiveprofile'][$right] = 0;
            }
        }
        $this->assertSame([], ConnectorHealth::rows());
        $this->assertSame('', $this->shown('assetsecurity'));
    }

    public function testEveryStepOfAnEdrReadingGivesItsReasonOnce(): void
    {
        \Config::setConfigurationValues('plugin:grcmanager', [
            SophosCentralConfig::CLIENT_ID_KEY => 'client-fictif',
            SophosCentralConfig::SECRET_KEY    => 'cle-' . 'fictive',
            SophosCentralConfig::ENTITY_KEY    => '0',
            SophosCentralConfig::ENABLED_KEY   => '1',
        ]);
        $step = static fn (string $error): array => ['items' => 0, 'complete' => false, 'error' => $error];
        SophosCentralConfig::setLastRun(['a' => $step('auth'), 'b' => $step('auth'), 'c' => $step('skipped')]);

        $row = self::row('sophos');
        $this->assertSame(ConnectorHealth::STATE_ERROR, $row['state'] ?? null);
        $this->assertCount(1, $row['reasons']);
        $this->assertSame('', $row['success']);
        $this->assertStringContainsString('Sophos Central', $this->shown('securityincidentedrimport'));

        $_SESSION['glpiactiveprofile'][SecurityIncidentEdrImport::RIGHTNAME] = 0;
        $this->assertNull(self::row('sophos'));
    }

    public function testVirtualizationConnectionsAreReadOneByOne(): void
    {
        $ids = [];
        foreach (['A', 'B'] as $site) {
            $saved = VirtualizationConnections::save(0, [
                'name' => 'PhpUnitDemo ' . $site, 'source' => 'proxmox', 'url' => 'https://pve.example.test:8006',
                'identity' => 'audit@pve!grc', 'secret' => 'cle-' . 'fictive', 'verify_tls' => true,
            ]);
            $this->assertTrue($saved['saved']);
            $ids[$site] = $saved['id'];
        }
        VirtualizationConfig::saveReading(0, true);
        VirtualizationConnections::saveLastRead($ids['A'], ['date' => self::DATE, 'error' => 'auth']);

        $failed = self::row('virtualization-' . $ids['A']);
        $this->assertStringContainsString('PhpUnitDemo A', $failed['name'] ?? '');
        $this->assertSame(ConnectorHealth::STATE_ERROR, $failed['state']);
        $this->assertTrue($failed['automatic']);
        $this->assertSame(
            ConnectorHealth::STATE_NEVER,
            self::row('virtualization-' . $ids['B'])['state'] ?? null
        );
    }

    public function testThePageLinksToTheSettingsOnlyWithTheRight(): void
    {
        $this->kuma(['date' => self::DATE, 'error' => 'auth']);

        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ | UPDATE;
        $page = $this->shown('assetsecurity');
        $this->assertStringContainsString('id="grc-failed-sources"', $page);
        $this->assertStringContainsString('#grc-kuma-config', $page);

        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        $page = $this->shown('assetsecurity');
        $this->assertStringContainsString('Uptime Kuma', $page);
        $this->assertStringNotContainsString('href=', $page);

        ob_start();
        PageHelp::show('assetsecurity');
        $this->assertStringContainsString('id="grc-failed-sources"', (string) ob_get_clean());
        $this->assertSame('', $this->shown('risk'));
    }

    public function testTheSettingsTabShowsTheStateWithoutAnySecret(): void
    {
        $this->kuma(['date' => self::DATE, 'error' => 'auth']);

        $html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
            ConnectorHealthBlock::template(),
            ConnectorHealthBlock::data()
        );
        $this->assertStringContainsString('id="' . ConnectorHealthBlock::ANCHOR . '"', $html);
        $this->assertStringContainsString('data-grc-connector="kuma"', $html);
        $this->assertStringContainsString('ti-alert-triangle', $html);
        $this->assertStringNotContainsString('cle-fictive', $html);
        $this->assertStringNotContainsString('status.example.test', $html);

        $empty = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
            ConnectorHealthBlock::template(),
            ['connector_health' => []]
        );
        $this->assertStringNotContainsString('<table', $empty);
    }

    public function testAScheduledVeeamReadingWithoutItsEntityHasAReason(): void
    {
        $this->assertSame('', VeeamConnectorBlock::scheduleError(''));
        $this->assertNotSame('', VeeamConnectorBlock::scheduleError('entity'));
        $this->assertNotSame(VeeamConnectorBlock::scheduleError('entity'), VeeamConnectorBlock::scheduleError('auth'));
        $this->assertSame(VeeamConfig::isConfigured(), self::row('veeam') !== null);
    }
}
