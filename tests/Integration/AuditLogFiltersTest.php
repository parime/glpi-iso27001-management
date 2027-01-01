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
use GlpiPlugin\Grcmanager\DataDisclosure;
use GlpiPlugin\Grcmanager\Services\Incident\AuditChain;

/**
 * Couverture : filtres de la page du journal d'audit (front/auditlog.php), critères de recherche qui
 * en découlent, export CSV et enregistrement d'une entrée. Une saisie hors format est ignorée, jamais
 * passée telle quelle à la requête. Aucune assertion sur un texte traduit.
 */
final class AuditLogFiltersTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** Session qui voit tout le journal, même sur une instance de test à plusieurs entités. */
    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->savedSession = $_SESSION;
        $_SESSION['glpiactiveprofile']['entities'] = [['id' => 0, 'name' => '', 'is_recursive' => 1]];
        $_SESSION['glpiactiveentities'] = array_column(
            iterator_to_array($DB->request(['SELECT' => 'id', 'FROM' => 'glpi_entities']), false),
            'id'
        );
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    public function testEveryActionHasALabel(): void
    {
        $actions = AuditLog::getActions();
        foreach (['view', 'create', 'purge', 'export', 'verify', 'access_denied', 'evidence_renewal'] as $action) {
            $this->assertArrayHasKey($action, $actions);
        }
        foreach ($actions as $key => $label) {
            $this->assertNotSame('', $label, $key);
            $this->assertLessThanOrEqual(32, strlen($key), 'Colonne action de 32 caractères.');
        }
        $this->assertStringEndsWith('/plugins/grcmanager/front/auditlog.php', AuditLog::getSearchURL());
        $this->assertSame('/plugins/grcmanager/front/auditlog.php', AuditLog::getSearchURL(false));
    }

    public function testFiltersKeepOnlyWellFormedValues(): void
    {
        $this->assertSame(
            ['from' => '', 'to' => '', 'action' => '', 'result' => '', 'incident' => 0, 'ip' => ''],
            AuditLog::filtersFrom([])
        );
        $this->assertSame([], AuditLog::criteria(AuditLog::filtersFrom([])));

        $filters = AuditLog::filtersFrom([
            'from'     => '2026-01-31',
            'to'       => '31/12/2026',
            'action'   => 'purge',
            'result'   => 'denied',
            'incident' => '-4',
            'ip'       => '  ' . str_repeat('9', 60) . ' ',
        ]);
        $this->assertSame('2026-01-31', $filters['from']);
        $this->assertSame('', $filters['to'], 'Date hors format AAAA-MM-JJ ignorée.');
        $this->assertSame('purge', $filters['action']);
        $this->assertSame('denied', $filters['result']);
        $this->assertSame(0, $filters['incident']);
        $this->assertSame(45, strlen($filters['ip']), 'Adresse coupée à la taille de la colonne.');

        $unknown = AuditLog::filtersFrom(['action' => "view' OR 1=1", 'result' => 'maybe', 'to' => '2026-02-28']);
        $this->assertSame('', $unknown['action']);
        $this->assertSame('', $unknown['result']);
        $this->assertSame('2026-02-28', $unknown['to']);
    }

    public function testCriteriaFollowTheFilters(): void
    {
        $where = AuditLog::criteria([
            'from' => '2026-01-01', 'to' => '2026-01-31', 'action' => 'export', 'result' => 'success',
            'incident' => 12, 'ip' => '192.0.2.10',
        ]);
        $this->assertContains(['date' => ['>=', '2026-01-01 00:00:00']], $where);
        $this->assertContains(['date' => ['<=', '2026-01-31 23:59:59']], $where);
        $this->assertSame('export', $where['action']);
        $this->assertSame('success', $where['result']);
        $this->assertSame('192.0.2.10', $where['ip']);
        $this->assertSame(12, $where['plugin_grcmanager_securityincidents_id']);

        $onlyIncident = AuditLog::criteria([
            'from' => '', 'to' => '', 'action' => '', 'result' => '', 'incident' => 3, 'ip' => '',
        ]);
        $this->assertSame(['plugin_grcmanager_securityincidents_id' => 3], $onlyIncident);
    }

    /** Issue #1899 : seules les communications de données sont masquées, pas les lignes sans type. */
    public function testOnlyDataDisclosuresAreHiddenWithoutTheGdprRight(): void
    {
        $ip = '203.0.113.' . random_int(1, 254);
        $before = $_SERVER['REMOTE_ADDR'] ?? null;
        $right = $_SESSION['glpiactiveprofile'][DataDisclosure::RIGHTNAME] ?? 0;
        $visible = static fn (): int => countElementsInTable(
            AuditLog::getTable(),
            AuditLog::criteria(AuditLog::filtersFrom(['ip' => $ip]))
        );
        $_SERVER['REMOTE_ADDR'] = $ip;
        try {
            $this->assertTrue(AuditLog::record('config_change'));
            $this->assertTrue(AuditLog::record('view', AuditLog::class));
            $this->assertTrue(AuditLog::record('export', DataDisclosure::class));
            $_SESSION['glpiactiveprofile'][DataDisclosure::RIGHTNAME] = READ;
            $this->assertSame(3, $visible());
            $with = AuditLog::exportNotice();

            $_SESSION['glpiactiveprofile'][DataDisclosure::RIGHTNAME] = 0;
            $this->assertSame(2, $visible(), 'La ligne sans type et celle d\'un autre type restent visibles.');
            $this->assertSame(1, countElementsInTable(
                AuditLog::getTable(),
                AuditLog::criteria(AuditLog::filtersFrom(['ip' => $ip])) + ['itemtype' => '']
            ), 'Ligne sans type visible sans le droit.');
            $this->assertSame($with, AuditLog::exportNotice(), 'Même phrase quel que soit le droit.');
        } finally {
            $_SESSION['glpiactiveprofile'][DataDisclosure::RIGHTNAME] = $right;
            if ($before === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $before;
            }
        }
    }

    public function testRecordedEntryIsFoundByItsFiltersAndExported(): void
    {
        global $DB;

        $ip = '198.51.100.' . random_int(1, 254);
        $before = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = $ip;
        try {
            $this->assertTrue(AuditLog::record('export', AuditLog::class, 0, 0, 'denied', ['format' => 'csv']));
            $this->assertTrue(AuditLog::record('export', '', 0, 0, 'odd'));
        } finally {
            if ($before === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $before;
            }
        }

        $where = AuditLog::criteria(AuditLog::filtersFrom(['ip' => $ip, 'action' => 'export']));
        $rows = iterator_to_array($DB->request([
            'FROM' => AuditLog::getTable(), 'WHERE' => $where, 'ORDER' => 'id ASC',
        ]), false);
        $this->assertCount(2, $rows);
        $this->assertSame('denied', $rows[0]['result']);
        $this->assertSame('success', $rows[1]['result'], 'Résultat inconnu enregistré comme un succès.');
        $this->assertSame(['format' => 'csv'], json_decode((string) $rows[0]['details'], true));
        $this->assertSame('', $rows[1]['details']);
        $this->assertSame($rows[0]['hash'], $rows[1]['prev_hash'], 'Entrées chaînées.');
        $this->assertSame(AuditChain::hash((string) $rows[1]['prev_hash'], $rows[1]), $rows[1]['hash']);

        $denied = AuditLog::criteria(AuditLog::filtersFrom(['ip' => $ip, 'result' => 'denied']));
        $this->assertSame(1, count(iterator_to_array($DB->request([
            'FROM' => AuditLog::getTable(), 'WHERE' => $denied,
        ]), false)));

        $headers = AuditLog::csvHeaders();
        $line = AuditLog::csvRow($rows[0]);
        $this->assertCount(count($headers), $line, 'Une valeur par colonne.');
        $this->assertSame((string) $rows[0]['id'], $line[0]);
        $this->assertSame(AuditLog::getActions()['export'], $line[5]);
        $this->assertSame(AuditLog::getTypeName(1), $line[6]);
        $this->assertStringNotContainsString('denied', $line[10], 'Résultat en clair, pas son code.');
        $this->assertSame($ip, $line[9]);
        $this->assertSame((string) $rows[0]['hash'], $line[13]);
        $this->assertSame(['export', AuditLog::class, 'denied'], array_slice($line, 14), 'Codes après les empreintes.');
        $this->assertNotSame('', $line[2], 'Nom de l\'utilisateur connecté.');
    }

    public function testPresentLinksTheIncidentAndNamesTheProfile(): void
    {
        $rows = AuditLog::present([[
            'users_id' => (int) $_SESSION['glpiID'], 'users_id_real' => 0, 'profiles_id' => 4,
            'itemtype' => AuditLog::class, 'items_id' => 0, 'plugin_grcmanager_securityincidents_id' => 5,
        ]]);
        $this->assertNotSame('', $rows[0]['user']);
        $this->assertSame('', $rows[0]['real_user']);
        $this->assertNotSame('', $rows[0]['profile']);
        $this->assertStringContainsString('id=5', $rows[0]['incident_url']);
        $this->assertStringNotContainsString('#', $rows[0]['object'], 'Pas de numéro sans objet.');
        $this->assertSame('', AuditLog::objectLabel('GlpiPlugin\\Grcmanager\\ClasseAbsente', 1));
    }
}
