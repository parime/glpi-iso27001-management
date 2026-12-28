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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Privacy;

use GlpiPlugin\Grcmanager\Services\Privacy\CitationScan;
use GlpiPlugin\Grcmanager\Services\Privacy\CitationsUnavailableException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Issue #1907, lot 2 : ce qui cite un document ou un compte, et échec sûr quand la base ne répond pas.
 */
final class CitationScanTest extends TestCase
{
    private const WITNESS = 'glpi_plugin_grcmanager_retentiondisposals';

    /**
     * Base fictive : table => lignes. Les colonnes sont celles de la première ligne.
     *
     * @return array<string, list<array<string, int|string>>>
     */
    private static function base(): array
    {
        $link = static fn (int $document, string $type, int $id): array => [
            'documents_id' => $document, 'itemtype' => $type, 'items_id' => $id,
        ];

        return [
            self::WITNESS => [['id' => 1]],
            'glpi_plugin_grcmanager_policyversions' => [['id' => 1, 'documents_id' => 1, 'users_id' => 51]],
            'glpi_plugin_grcmanager_lossevents' => [['id' => 1, 'problems_id' => 8]],
            'glpi_plugin_grcmanager_trainings_users' => [
                ['id' => 1, 'users_id' => 54], ['id' => 2, 'users_id' => 54], ['id' => 3, 'users_id' => 52],
            ],
            'glpi_plugin_grcmanager_responsibilityacknowledgements' => [['id' => 1, 'users_id' => 54]],
            'glpi_plugin_assetsign_handovers' => [
                ['id' => 1, 'documents_id' => 2, 'users_id' => 52, 'users_id_tech' => 53],
                ['id' => 2, 'documents_id' => 1, 'users_id' => 52, 'users_id_tech' => 53],
            ],
            'glpi_plugin_fictif_notes' => [
                ['id' => 1, 'itemtype_target' => 'Document', 'items_id_target' => 3],
                ['id' => 2, 'itemtype_target' => 'Ticket', 'items_id_target' => 4],
                ['id' => 3, 'itemtype_target' => 'User', 'items_id_target' => 52],
            ],
            'glpi_documents_items' => [
                $link(4, 'GlpiPlugin\\Assetsign\\Handover', 1),
                $link(5, 'PluginFictifObject', 1),
                $link(6, 'GlpiPlugin\\Grcmanager\\DataBreach', 1),
                $link(7, 'Ticket', 10),
                $link(8, 'Ticket', 11),
                $link(9, 'ITILFollowup', 1),
                $link(10, 'ChangeTask', 1),
                $link(11, 'Problem', 8),
                $link(12, 'Contract', 1),
                $link(12, 'Contract', 2),
                $link(12, 'Computer', 1),
                $link(13, 'Ticket', 99),
                $link(14, 'Plugin', 1),
            ],
            'glpi_tickets' => [['id' => 10, 'status' => 5], ['id' => 11, 'status' => 6]],
            'glpi_problems' => [['id' => 8, 'status' => 6]],
            'glpi_changes' => [['id' => 3, 'status' => 1]],
            'glpi_itilfollowups' => [['id' => 1, 'itemtype' => 'Ticket', 'items_id' => 10]],
            'glpi_changetasks' => [['id' => 1, 'changes_id' => 3]],
        ];
    }

    /**
     * @param string $broken table qui ne répond pas
     * @param string $empty table aux colonnes illisibles
     * @param list<string>|null $tables liste des tables, celle de la base fictive par défaut
     */
    private static function scan(string $broken = '', string $empty = '', ?array $tables = null): CitationScan
    {
        $base = self::base();
        $tables ??= array_values(array_filter(
            array_keys($base),
            static fn (string $table): bool => str_starts_with($table, 'glpi_plugin_')
        ));

        return new CitationScan(
            static fn (): array => $tables,
            static fn (string $table): array => $table === $empty ? [] : array_keys($base[$table][0]),
            static function (string $table, array $columns, array $where) use ($base, $broken): array {
                if ($table === $broken) {
                    throw new RuntimeException($table);
                }

                return array_values(array_filter($base[$table], static function (array $row) use ($where): bool {
                    foreach ($where as $column => $values) {
                        if (!in_array($row[$column], (array) $values, true)) {
                            return false;
                        }
                    }

                    return true;
                }));
            },
            ['Ticket' => [6], 'Problem' => [6], 'Change' => [6, 14]]
        );
    }

    public function testEveryUseOfADocumentIsFoundWithItsOwnReason(): void
    {
        $reasons = self::scan()->reasons('Document', range(1, 15));
        ksort($reasons);
        self::assertSame([
            1  => CitationScan::EVIDENCE, // Cité aussi par un autre plugin : la preuve de GRC l'emporte.
            2  => CitationScan::OTHER_PLUGIN,
            3  => CitationScan::OTHER_PLUGIN,
            4  => CitationScan::OTHER_PLUGIN,
            5  => CitationScan::OTHER_PLUGIN,
            6  => CitationScan::EVIDENCE,
            7  => CitationScan::OPEN_ITIL, // Résolu, pas encore clos.
            9  => CitationScan::OPEN_ITIL, // Par un suivi.
            10 => CitationScan::OPEN_ITIL, // Par une tâche.
            11 => CitationScan::EVIDENCE,  // Problème clos, cité par un registre.
        ], $reasons);
        self::assertSame([], self::scan()->reasons('Document', []));
    }

    public function testAnAccountMentionedByAnotherPluginIsReportedNotGuessed(): void
    {
        self::assertSame([51 => CitationScan::EVIDENCE], self::scan()->reasons('User', [51, 52, 53, 54]));
        self::assertEquals(
            [
                52 => ['assetsign' => 1, 'fictif' => 1, CitationScan::OWN_PLUGIN => 1],
                53 => ['assetsign' => 1],
                54 => [CitationScan::OWN_PLUGIN => 3], // Prises de connaissance et formations : signalées.
            ],
            self::scan()->context('User', [51, 52, 53, 54])
        );
    }

    public function testTheContextCountsTheObjectsByType(): void
    {
        self::assertSame(
            [12 => ['Computer' => 1, 'Contract' => 2]],
            self::scan()->context('Document', [12, 15])
        );
        self::assertSame([], self::scan()->context('Document', []));
    }

    /** @return array<string, array{CitationScan, string}> */
    public static function failures(): array
    {
        return [
            'aucune table'            => [self::scan(tables: []), 'User'],
            'liste incomplète'        => [self::scan(tables: ['glpi_plugin_fictif_notes']), 'Document'],
            'colonnes de GRC'         => [self::scan(empty: 'glpi_plugin_grcmanager_policyversions'), 'User'],
            'colonnes, autre plugin'  => [self::scan(empty: 'glpi_plugin_fictif_notes'), 'Document'],
            'requête, GRC'            => [self::scan(broken: 'glpi_plugin_grcmanager_policyversions'), 'User'],
            'requête, autre plugin'   => [self::scan(broken: 'glpi_plugin_assetsign_handovers'), 'Document'],
            'requête, documents liés' => [self::scan(broken: 'glpi_documents_items'), 'Document'],
            'requête, tickets'        => [self::scan(broken: 'glpi_tickets'), 'Document'],
            'requête, suivis'         => [self::scan(broken: 'glpi_itilfollowups'), 'Document'],
        ];
    }

    #[DataProvider('failures')]
    public function testAFailureNeverMeansNotCited(CitationScan $scan, string $itemtype): void
    {
        $this->expectException(CitationsUnavailableException::class);
        $scan->reasons($itemtype, range(1, 60));
    }

    public function testAContextFailureIsReportedToo(): void
    {
        $this->expectException(CitationsUnavailableException::class);
        self::scan(broken: 'glpi_plugin_assetsign_handovers')->context('User', [52]);
    }
}
