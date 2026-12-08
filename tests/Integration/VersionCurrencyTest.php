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

use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Cve\AnsibleInventoryRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use GlpiPlugin\Grcmanager\Services\Cve\VersionCurrency;
use GlpiPlugin\Grcmanager\Services\Cve\VersionCurrencyRules as Rules;

/**
 * Issues #1350 à #1352 : statut des versions installées, sans appel réseau (les références des
 * éditeurs, fictives, sont enregistrées comme les écrirait la lecture quotidienne).
 */
final class VersionCurrencyTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = (string) random_int(1000, 9999);
        VersionCurrency::saveSettings(['vendor' => true, 'delay' => 7]);
    }

    private function dropdown(string $class, string $name): int
    {
        $item = new $class();

        return $item->getFromDBByCrit(['name' => $name]) ? (int) $item->getID() : (int) $item->add(['name' => $name]);
    }

    private function machine(
        string $softwareName,
        string $version,
        string $osName,
        string $osVersion,
        string $computerName = ''
    ): void {
        $software = new \Software();
        $softwareId = $software->getFromDBByCrit(['name' => $softwareName, 'entities_id' => 0])
            ? (int) $software->getID()
            : (int) $software->add(['name' => $softwareName, 'entities_id' => 0]);
        $softwareVersion = new \SoftwareVersion();
        $versionId = $softwareVersion->getFromDBByCrit(['name' => $version, 'softwares_id' => $softwareId])
            ? (int) $softwareVersion->getID()
            : (int) $softwareVersion->add(['name' => $version, 'softwares_id' => $softwareId, 'entities_id' => 0]);
        $computerId = (int) (new \Computer())->add([
            'name'        => $computerName !== '' ? $computerName : 'PC demo ' . random_int(1, 999999),
            'entities_id' => 0,
        ]);
        (new \Item_SoftwareVersion())->add([
            'items_id'            => $computerId,
            'itemtype'            => \Computer::class,
            'softwareversions_id' => $versionId,
            'entities_id'         => 0,
        ]);
        (new \Item_OperatingSystem())->add([
            'itemtype'                   => \Computer::class,
            'items_id'                   => $computerId,
            'operatingsystems_id'        => $this->dropdown(\OperatingSystem::class, $osName),
            'operatingsystemversions_id' => $this->dropdown(\OperatingSystemVersion::class, $osVersion),
            'entities_id'                => 0,
        ]);
    }

    /**
     * @return array<string, array<string, mixed>> Lignes du produit, par version.
     */
    private function rowsOf(int $productId): array
    {
        $rows = [];
        foreach (VersionCurrency::rows() as $row) {
            if ($row['canonical_id'] === $productId) {
                $rows[$row['version']] = $row;
            }
        }

        return $rows;
    }

    private function days(int $days): string
    {
        return date('Y-m-d', strtotime(sprintf('%+d days', $days)));
    }

    /**
     * Navigateur fictif rapproché du CPE de Chrome, références Windows et Linux publiées il y a
     * deux jours.
     */
    private function browser(): int
    {
        $name = 'phpunitdemobrowser' . $this->suffix;
        $this->machine($name, '900.0.1.0', 'Microsoft Windows 11 Pro', '23H2');
        $this->machine($name, '900.0.1.5', 'Debian GNU/Linux', '12');
        $id = (int) ParkVulnerability::confirm($name, 'cpe:2.3:a:google:chrome');
        $this->assertGreaterThan(0, $id);
        VersionCurrency::storeReferences(['chrome' => [
            'windows' => ['ok' => true, 'reason' => '', 'version' => '900.0.2.0', 'released' => $this->days(-2)],
            'linux'   => ['ok' => true, 'reason' => '', 'version' => '900.0.1.5', 'released' => $this->days(-2)],
            'mac'     => ['ok' => false, 'reason' => 'unexpected', 'version' => '', 'released' => ''],
        ]]);

        return $id;
    }

    public function testVendorReferenceFollowsThePlatformAndTheDeploymentDelay(): void
    {
        $id = $this->browser();

        $rows = $this->rowsOf($id);
        $this->assertSame(Rules::REASON_WITHIN_DELAY, $rows['900.0.1.0']['reason']);
        $this->assertSame(Rules::STATUS_TO_UPDATE, $rows['900.0.1.0']['status']);
        $this->assertSame(['900.0.2.0', 'windows', 'chrome'], [
            $rows['900.0.1.0']['reference'], $rows['900.0.1.0']['platform'], $rows['900.0.1.0']['vendor'],
        ]);
        $this->assertSame($this->days(5), $rows['900.0.1.0']['until']);
        // La machine Linux a la version publiée pour Linux.
        $this->assertSame(Rules::REASON_VENDOR_CURRENT, $rows['900.0.1.5']['reason']);
        $this->assertSame(['ok', 'ok', 'unexpected'], [
            VersionCurrency::status()['results']['chrome']['windows'],
            VersionCurrency::status()['results']['chrome']['linux'],
            VersionCurrency::status()['results']['chrome']['mac'],
        ]);

        VersionCurrency::saveSettings(['vendor' => true, 'delay' => 0]);
        $this->assertSame(Rules::REASON_DELAY_OVER, $this->rowsOf($id)['900.0.1.0']['reason']);
    }

    public function testExploitedCveOnTheExactVersionSkipsTheDelay(): void
    {
        global $DB;

        $id = $this->browser();
        ParkVulnerabilitySync::replaceParkCves($id, '900.0.1.0', ['CVE-2099-73333']);
        $DB->insert(ParkVulnerabilitySync::SIGNALS_TABLE, ['cve_id' => 'CVE-2099-73333', 'is_kev' => 1]);

        $row = $this->rowsOf($id)['900.0.1.0'];
        $this->assertSame([Rules::STATUS_ACTION, Rules::REASON_KEV], [$row['status'], $row['reason']]);
    }

    public function testWeakReferenceNeverRequiresActionAndVendorCanBeTurnedOff(): void
    {
        global $DB;

        $name = 'phpunitdemoapp' . $this->suffix;
        $this->machine($name, '5.1', 'Debian GNU/Linux', '12');
        $this->machine($name, '5.2', 'Debian GNU/Linux', '12');
        $id = (int) ParkVulnerability::confirm($name, 'cpe:2.3:a:phpunitdemo:' . $name);
        ParkVulnerabilitySync::replaceParkCves($id, '5.1', ['CVE-2099-74444']);
        $DB->insert(ParkVulnerabilitySync::SIGNALS_TABLE, ['cve_id' => 'CVE-2099-74444', 'is_kev' => 1]);

        $rows = $this->rowsOf($id);
        $this->assertSame([Rules::STATUS_TO_UPDATE, Rules::REASON_WEAK_OLDER, '5.2'], [
            $rows['5.1']['status'], $rows['5.1']['reason'], $rows['5.1']['reference'],
        ]);
        $this->assertSame(Rules::REASON_WEAK_CURRENT, $rows['5.2']['reason']);

        // Sans les versions des éditeurs, Chrome n'a plus que la référence faible.
        $browser = $this->browser();
        VersionCurrency::saveSettings(['vendor' => false, 'delay' => 7]);
        $rows = $this->rowsOf($browser);
        $this->assertSame(
            [Rules::REASON_WEAK_OLDER, '900.0.1.5'],
            [$rows['900.0.1.0']['reason'], $rows['900.0.1.0']['reference']]
        );
        $this->assertSame(['vendor' => false, 'delay' => 7], VersionCurrency::settings());
    }

    public function testAnsibleInventoryListsTheComputersToUpdateBySoftware(): void
    {
        $name = 'phpunitdemoapp' . $this->suffix;
        $old = 'pc-old-' . $this->suffix;
        $this->machine($name, '5.1', 'Debian GNU/Linux', '12', $old);
        // Nom GLPI qui n'est pas un nom d'hôte : écarté et compté.
        $this->machine($name, '5.1', 'Debian GNU/Linux', '12', 'poste ' . $this->suffix);
        $this->machine($name, '5.2', 'Debian GNU/Linux', '12', 'pc-new-' . $this->suffix);
        $id = (int) ParkVulnerability::confirm($name, 'cpe:2.3:a:phpunitdemo:' . $name);

        $inventory = VersionCurrency::ansibleGroups([]);
        $group = 'grc_update_phpunitdemo_phpunitdemoapp' . $this->suffix . '_' . $id;
        $groups = array_column($inventory['groups'], 'hosts', 'name');
        $this->assertArrayHasKey($group, $groups);
        $this->assertSame([$old], $groups[$group]);
        $this->assertGreaterThanOrEqual(1, $inventory['skipped']);

        $ini = AnsibleInventoryRules::render($inventory['groups']);
        $this->assertStringContainsString("[$group]\n$old\n", $ini);
        $this->assertStringContainsString("[grc_updates:children]\n", $ini);
        $this->assertStringNotContainsString('pc-new-' . $this->suffix, $ini);
    }

    public function testDelaySettingIsBounded(): void
    {
        $this->assertSame(90, VersionCurrency::saveSettings(['vendor' => true, 'delay' => '365'])['delay']);
        $this->assertSame(['vendor' => true, 'delay' => 90], VersionCurrency::settings());
    }
}
