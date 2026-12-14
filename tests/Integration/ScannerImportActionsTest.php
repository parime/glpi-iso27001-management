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
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\EndpointVulnerability;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables as Tables;
use GlpiPlugin\Grcmanager\ScannerImport;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as Reports;
use Item_Ticket;
use Ticket;

/**
 * Issue #1513 : actions sur les constats importés des scanners (issue #543) : fichier qui déclare
 * une DTD ou des entités refusé (XXE), hôte non rapproché rattaché seulement à un ordinateur visible,
 * ticket de remédiation unique par constat et refusé pour un constat corrigé, suppression d'un
 * import tracée, filtres de la page limités aux ordinateurs visibles. Rapports fictifs
 * (192.0.2.0/24, example.test), assertions sur des nombres et des codes.
 */
final class ScannerImportActionsTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $files = [];

    /** @var array<string, mixed> */
    private array $savedEntities = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        $DB->delete(Tables::FINDINGS, ['id' => ['>', 0]]);
        $DB->delete(Tables::IMPORTS, ['id' => ['>', 0]]);
        $DB->delete(EndpointVulnerability::TABLE, ['id' => ['>', 0]]);
        \Config::setConfigurationValues('plugin:grcmanager', ['park_sla_enabled' => 0]);
        $this->savedEntities = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
        ];
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEntities as $key => $value) {
            $_SESSION[$key] = $value;
        }
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc1513');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }

    private static function nessus(string $host, string $fqdn, array $items): string
    {
        $xml = '<?xml version="1.0" ?><NessusClientData_v2><Report name="PHPUnit 1513">'
            . '<ReportHost name="' . $host . '"><HostProperties>'
            . '<tag name="HOST_START">Mon Mar 02 10:00:00 2026</tag><tag name="host-ip">' . $host . '</tag>'
            . '<tag name="host-fqdn">' . $fqdn . '</tag></HostProperties>';
        foreach ($items as [$plugin, $severity]) {
            $xml .= '<ReportItem port="443" svc_name="www" protocol="tcp" severity="' . $severity . '" pluginID="'
                . $plugin . '" pluginName="Plugin ' . $plugin . '" pluginFamily="General">'
                . '<solution>Update.</solution></ReportItem>';
        }

        return $xml . '</ReportHost></Report></NessusClientData_v2>';
    }

    private static function audits(string $action, string $itemtype, int $id): int
    {
        return countElementsInTable(
            AuditLog::getTable(),
            ['action' => $action, 'itemtype' => $itemtype, 'items_id' => $id]
        );
    }

    public function testAFileDeclaringEntitiesIsRefusedBeforeAnyParsing(): void
    {
        $xxe = '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
            . '<NessusClientData_v2><Report name="&xxe;"></Report></NessusClientData_v2>';
        $this->assertSame(Reports::ERROR_DOCTYPE, ScannerImport::importFile($this->file($xxe), 'x.nessus')['error']);
        $this->assertSame(
            Reports::ERROR_UNKNOWN_FORMAT,
            ScannerImport::importFile($this->file("ni XML ni CSV\n"), 'x.txt')['error']
        );
        $this->assertSame(0, countElementsInTable(Tables::IMPORTS));
        $this->assertSame(0, countElementsInTable(Tables::FINDINGS));

        // Chaque refus a son propre message.
        $codes = [Reports::ERROR_TOO_LARGE, Reports::ERROR_DOCTYPE, Reports::ERROR_UNKNOWN_FORMAT, 'rights', 'autre'];
        $messages = array_map([ScannerImport::class, 'errorMessage'], $codes);
        $this->assertCount(count($codes), array_unique($messages));
        $this->assertNotContains('', $messages);
        $this->assertSame(Reports::SEVERITIES, array_keys(ScannerImport::severityLabels()));
    }

    public function testAnUnmatchedHostIsLinkedOnlyToAVisibleComputer(): void
    {
        $outside = $this->createTestEntity(0, 'PHPUnit entité des scanners');
        $visible = (int) (new Computer())->add(['name' => 'grc1513-visible', 'entities_id' => 0]);
        $hidden = (int) (new Computer())->add(['name' => 'grc1513-cache', 'entities_id' => $outside]);
        $result = ScannerImport::importFile(
            $this->file(self::nessus('192.0.2.77', 'inconnu-1513.example.test', [['7001', 3], ['7002', 4]])),
            'scan.nessus'
        );
        $this->assertSame('', $result['error']);
        $this->assertSame(2, $result['findings']);
        $this->assertSame(1, $result['unmatched']);

        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $this->assertFalse(ScannerImport::linkHost('192.0.2.77', $hidden), 'ordinateur hors session');
        $this->assertFalse(ScannerImport::linkHost('', $visible));
        $this->assertFalse(ScannerImport::linkHost('192.0.2.250', $visible), 'aucun constat pour cet hôte');
        $this->assertSame(0, self::audits('update', Computer::class, $visible));

        $this->assertTrue(ScannerImport::linkHost('192.0.2.77', $visible));
        $rows = ScannerImport::findings(['host' => '192.0.2.77']);
        $this->assertCount(2, $rows);
        $this->assertSame([$visible, $visible], array_column($rows, 'computers_id'));
        $this->assertSame(1, self::audits('update', Computer::class, $visible));
        // Déjà rattachés : plus rien à rattacher.
        $this->assertFalse(ScannerImport::linkHost('192.0.2.77', $visible));

        // Filtre de la page sur un ordinateur invisible : ignoré, pas de nom divulgué.
        $page = ScannerImport::pageData(['computers_id' => $hidden, 'status' => 'all', 'severity' => 'critical']);
        $this->assertSame(0, $page['filters']['computers_id']);
        $this->assertSame('', $page['computer_name']);
        $levels = array_unique(array_column($page['rows'], 'level'));
        $this->assertSame(['critical'], array_values($levels));
    }

    public function testOneTicketPerOpenFindingAndNoneForAResolvedOne(): void
    {
        $computer = (int) (new Computer())->add(['name' => 'grc1513-srv', 'entities_id' => 0]);
        ScannerImport::importFile(
            $this->file(self::nessus('192.0.2.78', 'grc1513-srv.example.test', [['7101', 3], ['7102', 2]])),
            'scan.nessus'
        );
        $rows = ScannerImport::findings(['computers_id' => $computer]);
        $this->assertCount(2, $rows);
        [$first, $second] = array_column($rows, 'id');

        $ticketId = ScannerImport::createTicket($first);
        $this->assertGreaterThan(0, $ticketId);
        $this->assertSame($ticketId, ScannerImport::createTicket($first), 'un seul ticket par constat');
        $this->assertSame(1, countElementsInTable(Item_Ticket::getTable(), [
            'tickets_id' => $ticketId, 'itemtype' => Computer::class, 'items_id' => $computer,
        ]));
        $this->assertSame($ticketId, (int) ScannerImport::getFinding($first)['tickets_id']);
        $ticket = Ticket::getById($ticketId);
        $this->assertSame(0, (int) $ticket->fields['entities_id']);
        $this->assertStringContainsString('7101', (string) $ticket->fields['name'] . $ticket->fields['content']);

        global $DB;
        $DB->update(Tables::FINDINGS, ['is_resolved' => 1], ['id' => $second]);
        $this->assertSame(0, ScannerImport::createTicket($second), 'constat corrigé');
        $this->assertSame(0, ScannerImport::createTicket(999999999));

        // Sans droit de création de tickets : aucun ticket.
        $saved = $_SESSION['glpiactiveprofile']['ticket'];
        $_SESSION['glpiactiveprofile']['ticket'] = READ;
        try {
            $DB->update(Tables::FINDINGS, ['is_resolved' => 0, 'tickets_id' => 0], ['id' => $second]);
            $this->assertSame(0, ScannerImport::createTicket($second));
        } finally {
            $_SESSION['glpiactiveprofile']['ticket'] = $saved;
        }
    }

    public function testDeletingAnImportRemovesItsFindingsAndIsAudited(): void
    {
        $result = ScannerImport::importFile(
            $this->file(self::nessus('192.0.2.79', 'grc1513-del.example.test', [['7201', 3]])),
            'scan.nessus'
        );
        $importId = $result['id'];
        $this->assertGreaterThan(0, $importId);
        $this->assertFalse(ScannerImport::deleteImport(0));
        $this->assertFalse(ScannerImport::deleteImport(999999999));

        $saved = $_SESSION['glpiactiveprofile'][SectionRights::ASSET];
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        try {
            $this->assertFalse(ScannerImport::deleteImport($importId), 'lecture seule');
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = $saved;
        }
        $this->assertSame(1, countElementsInTable(Tables::IMPORTS));

        $this->assertTrue(ScannerImport::deleteImport($importId));
        $this->assertSame(0, countElementsInTable(Tables::IMPORTS));
        $this->assertSame(0, countElementsInTable(Tables::FINDINGS));
        $this->assertSame(1, self::audits('purge', ScannerImport::class, $importId));
    }
}
