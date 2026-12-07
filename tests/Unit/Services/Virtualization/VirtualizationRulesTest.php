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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Virtualization;

use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #840 : règles pures de la virtualisation (adresse, jeton, SMBIOS, instantanés, haute
 * disponibilité, concentration sur un hôte).
 */
final class VirtualizationRulesTest extends TestCase
{
    public function testBaseUrlIsNormalized(): void
    {
        $this->assertSame('https://pve.example.test:8006', Rules::normalizeBaseUrl('https://pve.example.test:8006/'));
        $this->assertSame(
            'https://pve.example.test:8006',
            Rules::normalizeBaseUrl('https://pve.example.test:8006/api2/json')
        );
        $this->assertSame('https://vcenter.example.test', Rules::normalizeBaseUrl('https://vcenter.example.test/ui'));
        $this->assertSame('https://vcenter.example.test', Rules::normalizeBaseUrl('https://vcenter.example.test/api/'));
        $this->assertNull(Rules::normalizeBaseUrl('http://pve.example.test'));
        $this->assertSame('http://pve.example.test', Rules::normalizeBaseUrl('http://pve.example.test', true));
        $this->assertNull(Rules::normalizeBaseUrl('https://user:secret@pve.example.test'));
        $this->assertNull(Rules::normalizeBaseUrl('https://pve.example.test/?token=x'));
        $this->assertNull(Rules::normalizeBaseUrl('ftp://pve.example.test'));
    }

    public function testTokenIdFollowsTheProxmoxFormat(): void
    {
        $this->assertSame('audit@pve!grc', Rules::normalizeTokenId(' audit@pve!grc '));
        $this->assertSame('root@pam!monitoring', Rules::normalizeTokenId('root@pam!monitoring'));
        $this->assertSame('', Rules::normalizeTokenId('audit@pve'));
        $this->assertSame('', Rules::normalizeTokenId('audit!grc'));
        $this->assertSame('', Rules::normalizeTokenId('audit@pve!grc=secret'));
    }

    public function testSmbiosUuidIsRead(): void
    {
        $this->assertSame(
            '6f1c2a3b-4d5e-4f60-8a7b-9c0d1e2f3a4b',
            Rules::smbiosUuid('uuid=6F1C2A3B-4D5E-4F60-8A7B-9C0D1E2F3A4B')
        );
        $this->assertSame(
            '7a2b3c4d-5e6f-4a70-9b8c-0d1e2f3a4b5c',
            Rules::smbiosUuid('base64=0,manufacturer=QUJD,uuid=7a2b3c4d-5e6f-4a70-9b8c-0d1e2f3a4b5c')
        );
        $this->assertSame('', Rules::smbiosUuid('manufacturer=QUJD'));
        $this->assertSame('', Rules::smbiosUuid(''));
        $this->assertSame('', Rules::normalizeUuid('00000000-0000-0000-0000-000000000000'));
        $this->assertSame('', Rules::normalizeUuid('not-a-uuid'));
    }

    public function testSettingsAreBounded(): void
    {
        $this->assertSame(['snapshot_days' => Rules::DEFAULT_SNAPSHOT_DAYS], Rules::normalizeSettings(null));
        $this->assertSame(['snapshot_days' => 14], Rules::normalizeSettings(['snapshot_days' => '14']));
        $this->assertSame(['snapshot_days' => 1], Rules::normalizeSettings(['snapshot_days' => -3]));
        $this->assertSame(
            ['snapshot_days' => Rules::MAX_SNAPSHOT_DAYS],
            Rules::normalizeSettings(['snapshot_days' => 9999])
        );
    }

    public function testOldSnapshot(): void
    {
        $now = 1_800_000_000;
        $this->assertTrue(Rules::isSnapshotOld($now - 8 * 86400, $now, 7));
        $this->assertFalse(Rules::isSnapshotOld($now - 6 * 86400, $now, 7));
        $this->assertFalse(Rules::isSnapshotOld(null, $now, 7));
    }

    public function testHighAvailability(): void
    {
        $this->assertSame(Rules::HA_PROTECTED, Rules::proxmoxHa('started'));
        $this->assertSame(Rules::HA_NONE, Rules::proxmoxHa(''));
        $this->assertSame(Rules::HA_PROTECTED, Rules::vcenterHa('Production', true));
        $this->assertSame(Rules::HA_NONE, Rules::vcenterHa('Production', false));
        $this->assertSame(Rules::HA_NONE, Rules::vcenterHa('', null));
        $this->assertSame(Rules::HA_UNKNOWN, Rules::vcenterHa('Production', null));
    }

    public function testConcentrationOnASingleHost(): void
    {
        $alerts = Rules::concentrations([
            'same-host'  => [['key' => 'a', 'host' => 'h1'], ['key' => 'b', 'host' => 'h1']],
            'spread'     => [['key' => 'c', 'host' => 'h1'], ['key' => 'd', 'host' => 'h2']],
            'single'     => [['key' => 'e', 'host' => 'h1']],
            'same-vm'    => [['key' => 'f', 'host' => 'h1'], ['key' => 'f', 'host' => 'h1']],
        ]);
        $this->assertCount(1, $alerts);
        $this->assertSame('same-host', $alerts[0]['group']);
        $this->assertSame('h1', $alerts[0]['host']);
        $this->assertSame(['a', 'b'], $alerts[0]['vms']);
    }

    public function testPowerStateAndOsLabel(): void
    {
        $this->assertSame('running', Rules::powerState('running'));
        $this->assertSame('running', Rules::powerState('POWERED_ON'));
        $this->assertSame('stopped', Rules::powerState('POWERED_OFF'));
        $this->assertSame('suspended', Rules::powerState('SUSPENDED'));
        $this->assertSame('Debian', Rules::proxmoxOsLabel('debian'));
        $this->assertSame('', Rules::proxmoxOsLabel('other'));
        $this->assertSame('unknownos', Rules::proxmoxOsLabel('unknownos'));
    }
}
