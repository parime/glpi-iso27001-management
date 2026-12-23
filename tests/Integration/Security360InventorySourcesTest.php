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
use GlpiPlugin\Grcmanager\AssetSecurity360;
use GlpiPlugin\Grcmanager\ComplianceAudit;
use GlpiPlugin\Grcmanager\ConfigurationCompliance;
use GlpiPlugin\Grcmanager\DiskEncryption;
use GlpiPlugin\Grcmanager\Feature\Security360CoreSourcesFeature as CoreSources;
use GlpiPlugin\Grcmanager\Feature\Security360MoreSourcesFeature as MoreSources;
use GlpiPlugin\Grcmanager\PatchCompliance;
use GlpiPlugin\Grcmanager\Services\Compliance\DiskEncryptionRules;
use GlpiPlugin\Grcmanager\Services\Compliance\PatchLagRules;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules as Rules;

/**
 * Couverture : sources de la vue Sécurité 360° calculées d'après l'inventaire et les imports
 * (chiffrement des volumes, conformité de configuration OpenSCAP, ancienneté des correctifs). État
 * critique, à surveiller, conforme ou pour information selon les données, discrètes sans données,
 * rien sans le droit de lecture. Horloge figée, dates fixes, aucune assertion sur un texte traduit.
 */
final class Security360InventorySourcesTest extends GrcmanagerIntegrationTestCase
{
    /** Horloge figée de la session : 30 juin 2026 à midi. */
    private const NOW = '2026-06-30 12:00:00';

    /** @var array<string, mixed> */
    private array $session = [];

    private int $entity = 0;

    private string $suffix = '';

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->suffix = bin2hex(random_bytes(3));
        $this->entity = $this->createTestEntity(0, 'PHPU 360 inventaire ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;
        $this->freezeClock((int) strtotime(self::NOW));
        AssetSecurity360::reset();
        DiskEncryption::reset();
        PatchCompliance::reset();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        $_SESSION = $this->session;
        AssetSecurity360::reset();
        DiskEncryption::reset();
        PatchCompliance::reset();
        parent::tearDown();
    }

    private function host(string $key): string
    {
        return 'phpu-360-' . $key . '-' . $this->suffix;
    }

    private function computer(string $key, int $type = 0): Computer
    {
        $computer = new Computer();
        $id = (int) $computer->add([
            'name' => $this->host($key), 'entities_id' => $this->entity, 'computertypes_id' => $type,
        ]);
        $this->assertTrue($computer->getFromDB($id));

        return $computer;
    }

    private function disk(Computer $computer, string $mountpoint, int $status, string $tool = ''): void
    {
        global $DB;

        $DB->insert('glpi_items_disks', [
            'itemtype'             => Computer::class,
            'items_id'             => $computer->getID(),
            'name'                 => 'Disque ' . $mountpoint,
            'mountpoint'           => $mountpoint,
            'is_deleted'           => 0,
            'encryption_status'    => $status,
            'encryption_tool'      => $tool,
            'encryption_algorithm' => $tool !== '' ? 'XTS-AES-256' : '',
        ]);
    }

    private function windowsUpdate(Computer $computer, string $kb, string $date): void
    {
        global $DB;

        $osId = (int) (new \OperatingSystem())->import(['name' => 'Microsoft Windows 11 Pro']);
        $DB->insert('glpi_items_operatingsystems', [
            'itemtype' => Computer::class, 'items_id' => $computer->getID(), 'operatingsystems_id' => $osId,
            'entities_id' => $this->entity,
        ]);
        $softwareId = (int) (new \Software())->add(['name' => $kb, 'entities_id' => $this->entity]);
        $versionId = (int) (new \SoftwareVersion())->add([
            'name' => '1.0', 'softwares_id' => $softwareId, 'entities_id' => $this->entity,
        ]);
        $this->assertGreaterThan(0, (int) (new \Item_SoftwareVersion())->add([
            'itemtype' => Computer::class, 'items_id' => $computer->getID(), 'softwareversions_id' => $versionId,
            'date_install' => $date,
        ]));
    }

    private function scanFile(string $host, string $sshResult, string $auditResult): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc360');
        $this->files[] = $path;
        file_put_contents($path, '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Benchmark xmlns="http://checklists.nist.gov/xccdf/1.2" id="xccdf_demo_benchmark">'
            . '<title>PHPU guide</title>'
            . '<Profile id="xccdf_demo_profile_server"><title>PHPU server profile</title></Profile>'
            . '<Rule id="xccdf_demo_rule_ssh" severity="high"><title>PHPU root login</title></Rule>'
            . '<Rule id="xccdf_demo_rule_audit" severity="medium"><title>PHPU audit</title></Rule>'
            . '<TestResult id="xccdf_demo_testresult_' . $host . '" start-time="2026-06-20T08:00:00Z"'
            . ' test-system="cpe:/a:redhat:openscap:1.3.10">'
            . '<benchmark id="xccdf_demo_benchmark"/><profile idref="xccdf_demo_profile_server"/>'
            . '<target>' . $host . '.example.org</target>'
            . '<target-facts><fact name="urn:xccdf:fact:asset:identifier:host_name" type="string">' . $host
            . '</fact></target-facts>'
            . '<rule-result idref="xccdf_demo_rule_ssh" severity="high"><result>' . $sshResult
            . '</result></rule-result>'
            . '<rule-result idref="xccdf_demo_rule_audit" severity="medium"><result>' . $auditResult
            . '</result></rule-result>'
            . '</TestResult></Benchmark>');

        return $path;
    }

    public function testEncryptionFollowsTheVolumesAndTheRule(): void
    {
        $desktopType = (int) (new \ComputerType())->import(['name' => 'PHPU Desktop ' . $this->suffix]);
        $none = $this->computer('sans-volume', $desktopType);
        $encrypted = $this->computer('chiffre', $desktopType);
        $clear = $this->computer('en-clair', $desktopType);
        $this->disk($encrypted, 'C:', DiskEncryptionRules::DISK_YES, 'BitLocker');
        $this->disk($clear, 'C:', DiskEncryptionRules::DISK_YES, 'BitLocker');
        $this->disk($clear, 'D:', DiskEncryptionRules::DISK_NO);

        $this->assertNull(CoreSources::encryption($none), 'Aucun volume inventorié.');

        $ok = CoreSources::encryption($encrypted);
        $this->assertNotNull($ok);
        $this->assertSame(Rules::STATUS_OK, $ok['status']);
        $this->assertCount(1, $ok['facts'], 'Seulement l\'outil, aucun volume en clair.');
        $this->assertStringContainsString('BitLocker', $ok['facts'][0]);
        $this->assertSame(DiskEncryption::getSearchURL(), $ok['url']);

        // Règle par défaut : tous les ordinateurs ; un volume en clair est un écart.
        $gap = CoreSources::encryption($clear);
        $this->assertSame(Rules::STATUS_CRITICAL, $gap['status']);
        $this->assertStringContainsString('D:', $gap['facts'][0]);

        // Règle limitée aux portables : le même poste n'est plus qu'une information.
        ComplianceAudit::setEncryptionRule(['scope' => 'laptops']);
        DiskEncryption::reset();
        $info = CoreSources::encryption($clear);
        $this->assertSame(Rules::STATUS_INFO, $info['status']);

        $_SESSION['glpiactiveprofile'][DiskEncryption::RIGHTNAME] = 0;
        $this->assertNull(CoreSources::encryption($clear), 'Sans droit de lecture, la source disparaît.');
    }

    public function testConfigurationGivesTheStateOfTheLastScan(): void
    {
        $failedHigh = $this->computer('scan-critique');
        $failedMedium = $this->computer('scan-moyen');
        $passed = $this->computer('scan-ok');
        $this->assertNull(CoreSources::configuration($passed), 'Aucun rapport importé.');

        $cases = [
            [$failedHigh, 'fail', 'pass', Rules::STATUS_CRITICAL],
            [$failedMedium, 'pass', 'fail', Rules::STATUS_WARNING],
            [$passed, 'pass', 'pass', Rules::STATUS_OK],
        ];
        foreach ($cases as [$computer, $ssh, $audit, $expected]) {
            $name = (string) $computer->fields['name'];
            $stats = ConfigurationCompliance::importFile($this->scanFile($name, $ssh, $audit), 'results.xml');
            $this->assertSame('', $stats['error'], $name);
            $this->assertSame(1, $stats['matched'], $name);
            $card = CoreSources::configuration($computer);
            $this->assertNotNull($card, $name);
            $this->assertSame($expected, $card['status'], $name);
            $this->assertSame(['PHPU server profile'], $card['facts'], $name);
            $this->assertStringContainsString('report=', $card['url'], $name);
        }

        $_SESSION['glpiactiveprofile'][ConfigurationCompliance::RIGHTNAME] = 0;
        $this->assertNull(CoreSources::configuration($passed));
    }

    public function testPatchesCompareTheLastUpdateWithTheTargetDelay(): void
    {
        $targets = array_fill_keys(array_keys(PatchLagRules::DEFAULT_TARGETS), 30);
        $this->assertSame($targets, PatchCompliance::setTargets($targets));

        $unknown = $this->computer('sans-correctif');
        $recent = $this->computer('a-jour');
        $late = $this->computer('en-retard');
        $veryLate = $this->computer('tres-en-retard');
        $this->windowsUpdate($recent, 'KB5034441', '2026-06-25');
        $this->windowsUpdate($late, 'KB5034442', '2026-05-21');
        $this->windowsUpdate($veryLate, 'KB5034443', '2026-04-01');

        $this->assertNull(MoreSources::patches($unknown), 'Aucun correctif daté : état inconnu, source absente.');

        $ok = MoreSources::patches($recent);
        $this->assertNotNull($ok);
        $this->assertSame(Rules::STATUS_OK, $ok['status']);
        $this->assertContains('Microsoft Windows 11 Pro', $ok['facts']);
        $this->assertSame(PatchCompliance::getSearchURL(), $ok['url']);

        // 40 jours : 10 jours de retard sur un délai de 30, à surveiller.
        $this->assertSame(Rules::STATUS_WARNING, MoreSources::patches($late)['status']);
        // 90 jours : le retard dépasse le délai lui-même, critique.
        $this->assertSame(Rules::STATUS_CRITICAL, MoreSources::patches($veryLate)['status']);

        $_SESSION['glpiactiveprofile'][PatchCompliance::RIGHTNAME] = 0;
        $this->assertNull(MoreSources::patches($recent));
    }
}
