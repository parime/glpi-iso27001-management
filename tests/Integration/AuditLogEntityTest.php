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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\IsmsResources;
use GlpiPlugin\Grcmanager\Services\Audit\AuditEntity;
use GlpiPlugin\Grcmanager\Services\Incident\AuditChain;
use GlpiPlugin\Grcmanager\SupplierRisk;
use PluginGrcmanagerSecurityIncident;

/** Entité des entrées du journal d'audit, et lecture limitée aux entités de la session. */
final class AuditLogEntityTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    private string $ip = '';

    private int $a = 0;

    private int $b = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->savedSession['ip'] = $_SERVER['REMOTE_ADDR'] ?? null;
        $this->ip = '198.18.' . random_int(0, 255) . '.' . random_int(1, 254);
        $_SERVER['REMOTE_ADDR'] = $this->ip;
        $this->a = $this->createTestEntity(0, 'PHPUnit audit A');
        $this->b = $this->createTestEntity(0, 'PHPUnit audit B');
    }

    protected function tearDown(): void
    {
        $ip = $this->savedSession['ip'];
        unset($this->savedSession['ip'], $_SERVER['REMOTE_ADDR']);
        if ($ip !== null) {
            $_SERVER['REMOTE_ADDR'] = $ip;
        }
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /** @param list<int> $entities */
    private function as(array $entities, int $profileEntity, bool $recursive): void
    {
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
        $_SESSION['glpiactiveprofile']['entities'] = [
            ['id' => $profileEntity, 'name' => '', 'is_recursive' => $recursive ? 1 : 0],
        ];
    }

    /** @return list<int> toutes les entités de GLPI */
    private static function everyEntity(): array
    {
        global $DB;

        return array_map('intval', array_column(
            iterator_to_array($DB->request(['SELECT' => 'id', 'FROM' => 'glpi_entities']), false),
            'id'
        ));
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<string> détails des entrées visibles de ce test
     */
    private function visible(array $filters = []): array
    {
        global $DB;

        $names = [];
        foreach (
            $DB->request([
                'FROM'  => AuditLog::getTable(),
                'WHERE' => AuditLog::criteria(AuditLog::filtersFrom($filters + ['ip' => $this->ip])),
                'ORDER' => 'id ASC',
            ]) as $row
        ) {
            $names[] = (string) (json_decode((string) $row['details'], true)['n'] ?? '');
        }

        return $names;
    }

    /** @return array<string, mixed> */
    private function last(): array
    {
        global $DB;

        return $DB->request([
            'FROM' => AuditLog::getTable(), 'WHERE' => ['ip' => $this->ip], 'ORDER' => 'id DESC', 'LIMIT' => 1,
        ])->current();
    }

    private function writeOneEntryPerEntity(): void
    {
        foreach (['a' => $this->a, 'b' => $this->b, 'root' => 0] as $name => $entityId) {
            $this->assertTrue(AuditLog::record('update', '', 0, 0, 'success', ['n' => $name], $entityId));
        }
        $this->assertTrue(AuditLog::record('config_change', 'Config', 0, 0, 'success', ['n' => 'global']));
    }

    public function testEachSessionReadsItsOwnEntities(): void
    {
        $this->writeOneEntryPerEntity();

        $this->as([$this->a], $this->a, true);
        $this->assertSame(['a'], $this->visible());
        $this->assertSame([], $this->visible(['action' => 'config_change']), 'Un filtre n\'élargit pas la portée.');
        $this->assertFalse(AuditLog::isWholeLogVisible());

        $this->as([$this->b], $this->b, false);
        $this->assertSame(['b'], $this->visible());

        // Entité racine sans ses sous-entités : ni les autres entités, ni les entrées sans entité.
        $this->as([0], 0, false);
        $this->assertSame(['root'], $this->visible());

        // Toutes les entités choisies une à une, sans accès récursif à la racine : pas les entrées globales.
        $this->as(self::everyEntity(), 0, false);
        $this->assertSame(['a', 'b', 'root'], $this->visible());
        $this->assertFalse(AuditLog::isWholeLogVisible());

        $this->as([], $this->a, true);
        $this->assertSame([], $this->visible(), 'Aucune entité active : aucune entrée.');
    }

    public function testRecursiveRootAccessAlsoReadsEntriesWithoutEntity(): void
    {
        $this->writeOneEntryPerEntity();

        $this->as(self::everyEntity(), 0, true);
        $this->assertSame(['a', 'b', 'root', 'global'], $this->visible());
        $this->assertTrue(AuditLog::isWholeLogVisible());
        $this->assertSame('', AuditLog::scopeNotice());

        // Une seule entité sélectionnée : elle et les entrées sans entité.
        $this->as([$this->a], 0, true);
        $this->assertSame(['a', 'global'], $this->visible());
        $this->assertFalse(AuditLog::isWholeLogVisible());
        $this->assertNotSame('', AuditLog::scopeNotice());
    }

    public function testHashesAreExportedOnlyWithTheWholeLog(): void
    {
        $this->writeOneEntryPerEntity();
        $row = $this->last();

        $this->as(self::everyEntity(), 0, true);
        $whole = count(AuditLog::csvHeaders());
        $this->assertContains((string) $row['hash'], AuditLog::csvRow($row));
        $this->assertContains((string) $row['prev_hash'], AuditLog::csvRow($row));
        $this->assertCount(count(AuditLog::csvHeaders()), AuditLog::csvRow($row));

        $this->as([$this->a], $this->a, true);
        $this->assertCount($whole - 2, AuditLog::csvHeaders(), 'Sans les deux colonnes d\'empreintes.');
        $this->assertNotContains((string) $row['hash'], AuditLog::csvRow($row));
        $this->assertNotContains((string) $row['prev_hash'], AuditLog::csvRow($row));
        $this->assertCount(count(AuditLog::csvHeaders()), AuditLog::csvRow($row));
    }

    public function testTheEntityComesFromTheItemItsParentOrTheIncident(): void
    {
        global $DB;

        $DB->insert(SupplierRisk::getTable(), ['title' => 'PHPUnit audit risk', 'entities_id' => $this->a]);
        $risk = (int) $DB->insertId();
        $DB->insert(Control::getTable(), [
            'code' => 'PHPU.1', 'theme' => 'organizational', 'entities_id' => $this->b,
        ]);
        $control = (int) $DB->insertId();
        $DB->insert(ControlTest::getTable(), ['plugin_grcmanager_controls_id' => $control]);
        $test = (int) $DB->insertId();
        $DB->insert(PluginGrcmanagerSecurityIncident::getTable(), ['name' => 'PHPUnit', 'entities_id' => $this->a]);
        $incident = (int) $DB->insertId();

        $this->assertSame($this->a, AuditEntity::of(SupplierRisk::class, $risk));
        $this->assertSame($this->b, AuditEntity::of(ControlTest::class, $test), 'Entité de la mesure testée.');
        $this->assertSame($this->a, AuditEntity::of('', 0, $incident));
        $this->assertSame($this->b, AuditEntity::of(IsmsResources::class, $this->b));
        $this->assertSame(0, AuditEntity::of('Entity', 0));
        foreach ([['User', 2], ['Profile', 4], ['Config', 0], ['', 0], [SupplierRisk::class, 4000000000]] as [$t, $i]) {
            $this->assertNull(AuditEntity::of($t, $i), $t);
        }

        AuditLog::record('update', ControlTest::class, $test);
        $row = $this->last();
        $this->assertSame($this->b, (int) $row['entities_id']);
        $this->assertSame(AuditChain::VERSION, (int) $row['chain_version']);
        $this->assertSame(AuditChain::hash((string) $row['prev_hash'], $row), $row['hash'], 'Entité scellée.');

        AuditLog::record('config_change', 'Config');
        $this->assertNull($this->last()['entities_id']);
        $_SESSION['glpiactive_entity'] = $this->a;
        AuditLog::record('export', DataBreach::class);
        $this->assertSame($this->a, (int) $this->last()['entities_id'], 'Export d\'une liste.');
    }

    public function testAPurgedItemKeepsItsEntity(): void
    {
        $breach = new DataBreach();
        $_SESSION['glpiactiveentities'][] = $this->a;
        $id = (int) $breach->add(['name' => 'PHPUnit audit breach', 'entities_id' => $this->a]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($breach->delete(['id' => $id], true));
        $row = $this->last();
        $this->assertSame('purge', $row['action']);
        $this->assertSame($this->a, (int) $row['entities_id']);
    }
}
