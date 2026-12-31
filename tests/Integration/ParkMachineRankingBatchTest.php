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
use GlpiPlugin\Grcmanager\ParkCveExclusion;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\ProductAlias;
use GlpiPlugin\Grcmanager\Services\Cve\CpePlatform;
use GlpiPlugin\Grcmanager\Services\Cve\OperatingSystemInventory;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveExclusionRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilityRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use Item_SoftwareVersion;

/**
 * Issue #2042 : machines les plus exposées, avec beaucoup d'installations. Les CVE sont lues par version, et
 * non plus une fois par machine : mêmes scores que l'ancien calcul (une ligne par machine et par CVE, gardé
 * ici comme référence), exclusions, systèmes visés et entités compris.
 */
final class ParkMachineRankingBatchTest extends GrcmanagerIntegrationTestCase
{
    private int $visible;

    private int $hidden;

    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<int> */
    private array $versions = [];

    /** @var list<int> */
    private array $computers = [];

    private int $windows;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->visible = $this->createTestEntity(0, 'PHPU postes visible');
        $this->hidden = $this->createTestEntity(0, 'PHPU postes cachée');
        $_SESSION['glpiactiveentities'] = [0, $this->visible];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0, $this->visible]);
        $this->windows = self::insert('glpi_operatingsystems', ['name' => 'Microsoft Windows 11']);
        $linux = self::insert('glpi_operatingsystems', ['name' => 'Debian GNU/Linux']);
        for ($p = 0; $p < 3; $p++) {
            $this->product($p);
        }
        $this->computers(18, [$this->windows, $linux, 0]);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /** @param array<string, mixed> $row */
    private static function insert(string $table, array $row): int
    {
        global $DB;

        $DB->insert($table, $row);

        return (int) $DB->insertId();
    }

    /** Un produit surveillé, deux versions, des CVE communes à deux produits ou propres à un système. */
    private function product(int $p): void
    {
        $canonicalId = self::insert('glpi_plugin_grcmanager_canonicalproducts', [
            'manufacturer' => 'phpu', 'product' => "phpu_viewer_$p",
        ]);
        self::insert(ProductAlias::getTable(), [
            'alias' => "PHPU Viewer $p", 'plugin_grcmanager_canonicalproducts_id' => $canonicalId,
        ]);
        $software = self::insert(
            'glpi_softwares',
            ['name' => "PHPU Viewer $p", 'entities_id' => 0, 'is_recursive' => 1]
        );
        foreach (['1.0', '2.0'] as $v => $version) {
            $this->versions[] = self::insert(
                'glpi_softwareversions',
                ['name' => $version, 'softwares_id' => $software]
            );
            for ($c = 0; $c < 4; $c++) {
                // La CVE 0 est commune à tous les produits.
                $cve = $c === 0 ? 'CVE-2099-770000' : "CVE-2099-77$p$v$c" . '0';
                self::insert(ParkVulnerabilitySync::PARK_CVES_TABLE, [
                    'plugin_grcmanager_canonicalproducts_id' => $canonicalId, 'version' => $version, 'cve_id' => $cve,
                    'platforms' => $c === 2 ? CpePlatform::encode([$p === 1 ? 'linux' : 'windows']) : '',
                ]);
                if ($c > 0) {
                    self::insert('glpi_plugin_grcmanager_cveenrichments', [
                        'cve_id' => $cve, 'cvss_score' => 4 + $p + $c, 'severity' => 'HIGH', 'fetch_status' => 'ok',
                    ]);
                }
            }
        }
        if ($p === 0) {
            self::insert(ParkCveExclusion::TABLE, [
                'plugin_grcmanager_canonicalproducts_id' => $canonicalId, 'cve_id' => 'CVE-2099-770030',
                'entities_id' => $this->visible, 'is_recursive' => 0, 'reason' => 'platform', 'comment' => 'PHPU',
            ]);
        }
    }

    /** @param list<int> $systems */
    private function computers(int $count, array $systems): void
    {
        for ($n = 0; $n < $count; $n++) {
            $i = count($this->computers);
            $entityId = [0, $this->visible, $this->hidden][$i % 3];
            $computer = self::insert(Computer::getTable(), ['name' => "PHPU poste $i", 'entities_id' => $entityId]);
            $this->computers[] = $computer;
            if ($systems[intdiv($i, 3) % 3] > 0) {
                self::insert('glpi_items_operatingsystems', [
                    'items_id' => $computer, 'itemtype' => Computer::class, 'entities_id' => $entityId,
                    'operatingsystems_id' => $systems[intdiv($i, 3) % 3],
                ]);
            }
            for ($k = 0; $k <= $i % 4; $k++) {
                self::insert(Item_SoftwareVersion::getTable(), [
                    'items_id' => $computer, 'itemtype' => Computer::class, 'entities_id' => $entityId,
                    'softwareversions_id' => $this->versions[($i + $k) % 6],
                ]);
            }
        }
    }

    /**
     * L'ancien calcul : une ligne par machine et par CVE.
     *
     * @return array<int, array<string, mixed>> poste => exposition
     */
    private function reference(): array
    {
        global $DB;

        $table = ParkVulnerabilitySync::PARK_CVES_TABLE;
        $excluded = ParkCveExclusion::activeKeys();
        $cves = [];
        $restricted = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'l.items_id', 'l.entities_id', "$table.cve_id", "$table.platforms",
                    "$table.plugin_grcmanager_canonicalproducts_id AS canonical_id", 'e.cvss_score',
                ],
                'FROM'       => 'glpi_items_softwareversions AS l',
                'INNER JOIN' => [
                    'glpi_softwareversions AS v'         => ['FKEY' => ['l' => 'softwareversions_id', 'v' => 'id']],
                    'glpi_softwares AS w'                => ['FKEY' => ['v' => 'softwares_id', 'w' => 'id']],
                    ProductAlias::getTable() . ' AS a'   => ['FKEY' => ['a' => 'alias', 'w' => 'name']],
                    $table                               => ['ON' => [
                        $table => 'plugin_grcmanager_canonicalproducts_id',
                        'a'    => 'plugin_grcmanager_canonicalproducts_id',
                        ['AND' => ["$table.version" => new \Glpi\DBAL\QueryExpression($DB->quoteName('v.name'))]],
                    ]],
                ],
                'LEFT JOIN'  => [
                    'glpi_plugin_grcmanager_cveenrichments AS e' => ['FKEY' => [$table => 'cve_id', 'e' => 'cve_id']],
                ],
                'WHERE'      => ['l.items_id' => $this->computers, 'l.entities_id' => $_SESSION['glpiactiveentities']],
            ]) as $row
        ) {
            $id = (int) $row['items_id'];
            $cve = (string) $row['cve_id'];
            if (ParkCveExclusionRules::covers($excluded, (int) $row['canonical_id'], $cve, (int) $row['entities_id'])) {
                continue;
            }
            $platforms = CpePlatform::decode((string) $row['platforms']);
            if ($platforms !== []) {
                $restricted[$id][$cve] = $platforms;
            }
            $cves[$id][$cve] = [
                'cvss' => $row['cvss_score'] !== null ? (float) $row['cvss_score'] : null, 'is_kev' => false,
                'epss' => null,
            ];
        }
        $known = OperatingSystemInventory::platformsOf(array_map(
            static fn (int $id): array => ['itemtype' => Computer::class, 'items_id' => $id],
            array_keys($restricted)
        ));
        $exposures = [];
        foreach ($cves as $id => $list) {
            foreach ($restricted[$id] ?? [] as $cve => $platforms) {
                if (!CpePlatform::applies($platforms, $known[Computer::class . ':' . $id] ?? null)) {
                    unset($list[$cve]);
                }
            }
            if ($list !== [] && (new Computer())->can($id, READ)) {
                $exposures[$id] = ParkVulnerabilityRules::machineExposure(array_values($list));
            }
        }
        ksort($exposures);

        return $exposures;
    }

    /** @return array<int, array<string, mixed>> */
    private function ranking(): array
    {
        $exposures = [];
        foreach (ParkVulnerability::getMachineRanking(100000)['rows'] as $row) {
            if ($row['itemtype'] === Computer::class && in_array($row['items_id'], $this->computers, true)) {
                $exposures[$row['items_id']] = array_intersect_key(
                    $row,
                    array_flip(['score', 'cves', 'priority', 'kev', 'max_cvss', 'max_epss'])
                );
            }
        }
        ksort($exposures);

        return $exposures;
    }

    public function testTheRankingIsTheSameAsReadingEachCveOfEachMachine(): void
    {
        $session = $_SESSION;
        foreach ([[0, $this->visible], [$this->visible], [$this->hidden]] as $entities) {
            $_SESSION['glpiactive_entity'] = $entities[0];
            $_SESSION['glpiactiveentities'] = $entities;
            $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
            $expected = $this->reference();
            $this->assertCount(6 * count($entities), $expected);
            $this->assertEquals($expected, $this->ranking());
        }
        $_SESSION = $session;
        $hidden = array_values(
            array_filter($this->computers, static fn (int $i): bool => $i % 3 === 2, ARRAY_FILTER_USE_KEY)
        );
        $this->assertSame([], array_intersect($hidden, array_keys($this->ranking())), 'Entité cachée.');

        // Sans le droit de lire les ordinateurs : aucun.
        $_SESSION['glpiactiveprofile'][Computer::$rightname] = 0;
        $this->assertSame([], $this->ranking());
    }

    public function testTheNumberOfQueriesDoesNotGrowWithTheNumberOfMachines(): void
    {
        global $DB;

        $count = static function () use ($DB): int {
            $read = static fn (): int
                => (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_assoc()['Value'];
            $before = $read();
            // Une seule machine nommée : le contrôle de lecture de chaque ligne affichée est borné par la page.
            ParkVulnerability::getMachineRanking(1);

            return $read() - $before - 1;
        };
        $count();
        $before = $count();
        $this->computers(60, [$this->windows, 0, 0]);
        $this->assertLessThanOrEqual($before + 3, $count());
    }
}
