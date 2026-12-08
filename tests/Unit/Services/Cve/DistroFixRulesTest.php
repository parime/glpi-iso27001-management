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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\DistroFixRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1338 : enregistrements OSV fictifs (CVE-2099-*), construits sur la spécification OSV
 * (https://ossf.github.io/osv-schema/ : champs id, upstream, withdrawn, affected[].package,
 * ranges[].events, versions, ecosystem_specific) et sur la forme des enregistrements DEBIAN-CVE-*
 * et UBUNTU-CVE-* publiés par OSV.dev (https://google.github.io/osv.dev/data/).
 */
final class DistroFixRulesTest extends TestCase
{
    private const DEBIAN_RECORD = <<<'JSON'
{
  "schema_version": "1.9.2",
  "id": "DEBIAN-CVE-2099-1001",
  "published": "2099-01-01T00:00:00Z",
  "modified": "2099-01-02T00:00:00Z",
  "upstream": ["CVE-2099-1001"],
  "affected": [
    {
      "package": {"name": "demossl", "ecosystem": "Debian:12",
                  "purl": "pkg:deb/debian/demossl?arch=source&distro=bookworm"},
      "ranges": [{"type": "ECOSYSTEM", "events": [{"introduced": "0"}, {"fixed": "3.0.15-1~deb12u1"}]}],
      "versions": ["3.0.11-1~deb12u2", "3.0.14-1~deb12u2"],
      "ecosystem_specific": {"urgency": "not yet assigned"}
    },
    {
      "package": {"name": "demossl", "ecosystem": "Debian:13",
                  "purl": "pkg:deb/debian/demossl?arch=source&distro=trixie"},
      "ranges": [{"type": "ECOSYSTEM", "events": [{"introduced": "0"}, {"fixed": "3.3.2-1"}]}]
    },
    {
      "package": {"name": "demotool", "ecosystem": "Debian:12"},
      "ranges": [{"type": "ECOSYSTEM", "events": [{"introduced": "0"}]}]
    },
    {
      "package": {"name": "demossl", "ecosystem": "Alpine:v3.20"},
      "ranges": [{"type": "ECOSYSTEM", "events": [{"introduced": "0"}, {"fixed": "3.0.15-r0"}]}]
    }
  ]
}
JSON;

    private const UBUNTU_RECORD = <<<'JSON'
{
  "id": "UBUNTU-CVE-2099-1001",
  "published": "2099-01-01T00:00:00Z",
  "modified": "2099-01-02T00:00:00Z",
  "upstream": ["CVE-2099-1001"],
  "affected": [
    {
      "package": {"name": "demossl", "ecosystem": "Ubuntu:22.04:LTS",
                  "purl": "pkg:deb/ubuntu/demossl?arch=source&distro=jammy"},
      "ranges": [{"type": "ECOSYSTEM", "events": [{"introduced": "0"}, {"fixed": "3.0.2-0ubuntu1.18"}]}],
      "ecosystem_specific": {"binaries": [
        {"binary_name": "libdemossl3", "binary_version": "3.0.2-0ubuntu1.18"},
        {"binary_name": "demossl", "binary_version": "3.0.2-0ubuntu1.18"}
      ]}
    },
    {
      "package": {"name": "demossl", "ecosystem": "Ubuntu:Pro:18.04:LTS"},
      "ranges": [{"type": "ECOSYSTEM", "events": [{"introduced": "0"}, {"fixed": "1.1.1-1ubuntu2.1~18.04.23+esm5"}]}]
    }
  ]
}
JSON;

    public function testRecordUrlCarriesOnlyThePublicCveIdentifier(): void
    {
        $this->assertSame(
            'https://osv-vulnerabilities.storage.googleapis.com/Debian/DEBIAN-CVE-2099-1001.json',
            DistroFixRules::recordUrl(DistroFixRules::DEBIAN, 'CVE-2099-1001')
        );
        $this->assertSame(
            'https://osv-vulnerabilities.storage.googleapis.com/Ubuntu/UBUNTU-CVE-2099-1001.json',
            DistroFixRules::recordUrl(DistroFixRules::UBUNTU, 'CVE-2099-1001')
        );
        $this->assertNull(DistroFixRules::recordUrl(DistroFixRules::DEBIAN, '../CVE-2099-1001'));
        $this->assertNull(DistroFixRules::recordUrl('redhat', 'CVE-2099-1001'));
    }

    public function testParseRecordKeepsOnlyTheDistributionEcosystems(): void
    {
        $entries = $this->entries(self::DEBIAN_RECORD, DistroFixRules::DEBIAN);
        $this->assertSame(['Debian:12', 'Debian:13', 'Debian:12'], array_column($entries, 'ecosystem'));
        $this->assertSame('3.0.15-1~deb12u1', $entries[0]['fixed']);
        $this->assertSame('', $entries[2]['fixed']);

        $ubuntu = $this->entries(self::UBUNTU_RECORD, DistroFixRules::UBUNTU);
        // Les correctifs réservés à Ubuntu Pro (ESM) ne sont jamais retenus.
        $this->assertCount(1, $ubuntu);
        $this->assertSame(['libdemossl3', 'demossl'], $ubuntu[0]['binaries']);
    }

    public function testParseRecordIgnoresWithdrawnOrForeignRecords(): void
    {
        $record = $this->decode(self::DEBIAN_RECORD);
        $this->assertSame([], DistroFixRules::parseRecord($record, DistroFixRules::DEBIAN, 'CVE-2099-9999'));
        $record['withdrawn'] = '2099-02-01T00:00:00Z';
        $this->assertSame([], DistroFixRules::parseRecord($record, DistroFixRules::DEBIAN, 'CVE-2099-1001'));
    }

    public function testIsAffectedFollowsTheOsvEvaluation(): void
    {
        $ranges = [[['introduced' => '0'], ['fixed' => '3.0.15-1~deb12u1']]];
        $this->assertTrue(DistroFixRules::isAffected('3.0.14-1~deb12u2', $ranges, []));
        $this->assertFalse(DistroFixRules::isAffected('3.0.15-1~deb12u1', $ranges, []));
        $this->assertFalse(DistroFixRules::isAffected('3.0.16-1~deb12u1', $ranges, []));
        // Version énumérée dans `versions` : touchée, quelles que soient les plages.
        $this->assertTrue(DistroFixRules::isAffected('9.9-1', $ranges, ['9.9-1']));
        // Plusieurs introductions et corrections, last_affected, limit.
        $multi = [[
            ['introduced' => '1.0-1'],
            ['fixed' => '1.2-1'],
            ['introduced' => '2.0-1'],
            ['last_affected' => '2.1-1'],
        ]];
        $this->assertFalse(DistroFixRules::isAffected('0.9-1', $multi, []));
        $this->assertTrue(DistroFixRules::isAffected('1.1-1', $multi, []));
        $this->assertFalse(DistroFixRules::isAffected('1.5-1', $multi, []));
        $this->assertTrue(DistroFixRules::isAffected('2.1-1', $multi, []));
        $this->assertFalse(DistroFixRules::isAffected('2.2-1', $multi, []));
        $limited = [[['introduced' => '0'], ['limit' => '2.0-1']]];
        $this->assertTrue(DistroFixRules::isAffected('1.0-1', $limited, []));
        $this->assertFalse(DistroFixRules::isAffected('2.0-1', $limited, []));
        // Version qui n'est pas une version Debian : rien n'est conclu.
        $this->assertNull(DistroFixRules::isAffected('version inconnue', $ranges, []));
    }

    public function testVerdictDismissesOnlyWhenEveryReleaseIsFixed(): void
    {
        $entries = $this->entries(self::DEBIAN_RECORD, DistroFixRules::DEBIAN);
        $debian12 = [['distro' => 'debian', 'release' => '12']];

        $this->assertSame(
            [['distro' => 'debian', 'release' => '12', 'package' => 'demossl', 'fixed' => '3.0.15-1~deb12u1']],
            DistroFixRules::verdict('3.0.15-1~deb12u1', $debian12, true, ['demossl'], $entries)
        );
        // Version de distribution encore touchée.
        $this->assertNull(DistroFixRules::verdict('3.0.14-1~deb12u2', $debian12, true, ['demossl'], $entries));
        // Une machine hors Debian/Ubuntu, ou au système inconnu, porte aussi la version.
        $this->assertNull(DistroFixRules::verdict('3.0.15-1~deb12u1', $debian12, false, ['demossl'], $entries));
        // Paquet sans correctif publié pour Debian 12.
        $this->assertNull(DistroFixRules::verdict('2.0-1', $debian12, true, ['demotool'], $entries));
        // Paquet absent de l'enregistrement, distribution absente, aucune machine.
        $this->assertNull(DistroFixRules::verdict('3.0.15-1~deb12u1', $debian12, true, ['autre'], $entries));
        $debian11 = [['distro' => 'debian', 'release' => '11']];
        $this->assertNull(DistroFixRules::verdict('3.0.15-1~deb12u1', $debian11, true, ['demossl'], $entries));
        $this->assertNull(DistroFixRules::verdict('3.0.15-1~deb12u1', [], true, ['demossl'], $entries));
        // Deux versions de Debian : chacune doit être corrigée.
        $both = [['distro' => 'debian', 'release' => '12'], ['distro' => 'debian', 'release' => '13']];
        $this->assertNull(DistroFixRules::verdict('3.0.15-1~deb12u1', $both, true, ['demossl'], $entries));
        $this->assertCount(2, (array) DistroFixRules::verdict('3.3.2-1', $both, true, ['demossl'], $entries));
    }

    public function testVerdictMatchesUbuntuBinaryPackages(): void
    {
        $entries = $this->entries(self::UBUNTU_RECORD, DistroFixRules::UBUNTU);
        $jammy = [['distro' => 'ubuntu', 'release' => '22.04']];
        $reasons = DistroFixRules::verdict('3.0.2-0ubuntu1.18', $jammy, true, ['libdemossl3'], $entries);
        $this->assertSame('3.0.2-0ubuntu1.18', $reasons[0]['fixed'] ?? null);
        $this->assertNull(DistroFixRules::verdict('3.0.2-0ubuntu1.10', $jammy, true, ['libdemossl3'], $entries));
        // Correctif Ubuntu Pro (ESM) seulement : la CVE reste.
        $bionic = [['distro' => 'ubuntu', 'release' => '18.04']];
        $esm = '1.1.1-1ubuntu2.1~18.04.23+esm5';
        $this->assertNull(DistroFixRules::verdict($esm, $bionic, true, ['demossl'], $entries));
    }

    public function testMachineReleaseAndLabels(): void
    {
        $this->assertSame(['distro' => 'debian', 'release' => '12'], DistroFixRules::machineRelease('debian', '12.0'));
        $this->assertSame(
            ['distro' => 'ubuntu', 'release' => '22.04'],
            DistroFixRules::machineRelease('ubuntu', '22.04')
        );
        $this->assertNull(DistroFixRules::machineRelease('debian', ''));
        $this->assertNull(DistroFixRules::machineRelease('rhel', '9.0'));
        $this->assertTrue(DistroFixRules::ecosystemMatches('Ubuntu:24.10', 'ubuntu', '24.10'));
        $this->assertFalse(DistroFixRules::ecosystemMatches('Ubuntu:Pro:22.04:LTS', 'ubuntu', '22.04'));
        $this->assertSame('Debian 12', DistroFixRules::releaseLabel('debian', '12'));
        $this->assertSame('Ubuntu 22.04', DistroFixRules::releaseLabel('ubuntu', '22.04'));
    }

    /**
     * @return list<array{ecosystem: string, package: string, fixed: string, events: list<list<array<string, string>>>,
     *     versions: list<string>, binaries: list<string>}>
     */
    private function entries(string $json, string $distro): array
    {
        return DistroFixRules::parseRecord($this->decode($json), $distro, 'CVE-2099-1001');
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $json): array
    {
        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
