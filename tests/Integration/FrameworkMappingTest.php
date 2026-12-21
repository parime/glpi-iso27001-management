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

use GlpiPlugin\Grcmanager\Config\Block\FrameworkMappingBlock;
use GlpiPlugin\Grcmanager\FrameworkMapping;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkMappingCsv;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;

/**
 * Issue #1448 : table de correspondance entre deux référentiels enregistrée, lue dans les deux sens,
 * puis supprimée (données fictives).
 */
final class FrameworkMappingTest extends GrcmanagerIntegrationTestCase
{
    private const CSV = "source_code;target_code;relationship;comment\n"
        . "21.2.a;GV.RM-01;subset;Analyse des risques\n"
        . "21.2.b;DE.AE-02;partial;\n"
        . "21.2.c;RC.RP-01;;\n"
        . "21.2.z;GV.RM-01;;\n";

    /** @return int identifiant de la table NIS2 vers NIST CSF */
    private function importNis2ToCsf(): int
    {
        $parsed = FrameworkMappingCsv::parse(
            self::CSV,
            FrameworkCodes::codes(FrameworkSelection::NIS2),
            FrameworkCodes::codes(FrameworkSelection::NIST_CSF)
        );
        $this->assertSame([FrameworkMappingCsv::ERROR_UNKNOWN_SOURCE], array_column($parsed['errors'], 'reason'));

        return FrameworkMapping::create([
            'name'             => 'PHPUnit NIS2 vers CSF',
            'source_framework' => FrameworkSelection::NIS2,
            'target_framework' => FrameworkSelection::NIST_CSF,
            'source_reference' => 'https://example.test/table-fictive',
            'licence'          => 'Document interne fictif',
            'comment'          => '',
        ], $parsed['rows']);
    }

    public function testTableIsSavedWithItsPairsAndCountedByRelationship(): void
    {
        $id = $this->importNis2ToCsf();
        $this->assertGreaterThan(0, $id);

        $table = FrameworkMapping::get($id);
        $this->assertNotNull($table);
        $this->assertSame('https://example.test/table-fictive', $table['source_reference']);
        $this->assertSame('Document interne fictif', $table['licence']);
        $this->assertSame(
            [
                ['21.2.a', 'GV.RM-01', MappingRelationship::SOURCE_IN_TARGET],
                ['21.2.b', 'DE.AE-02', MappingRelationship::PARTIAL],
                ['21.2.c', 'RC.RP-01', MappingRelationship::RELATED],
            ],
            array_map(
                static fn (array $entry): array => [
                    $entry['source_code'],
                    $entry['target_code'],
                    $entry['relationship'],
                ],
                FrameworkMapping::getEntries($id)
            )
        );
        $listed = array_values(array_filter(
            FrameworkMapping::getList(),
            static fn (array $row): bool => (int) $row['id'] === $id
        ));
        $this->assertCount(1, $listed);
        $this->assertSame(3, $listed[0]['count']);
        $this->assertSame(1, $listed[0]['by_relationship'][MappingRelationship::PARTIAL]);
    }

    public function testCorrespondencesAreReadInBothDirectionsWithoutAnnexA(): void
    {
        $id = $this->importNis2ToCsf();

        $fromNis2 = FrameworkMapping::correspondences(FrameworkSelection::NIS2, '21.2.a');
        $expected = [[$id, FrameworkSelection::NIST_CSF, 'GV.RM-01', MappingRelationship::SOURCE_IN_TARGET]];
        $this->assertSame($expected, array_map(
            static fn (array $m): array => [$m['mapping_id'], $m['framework'], $m['code'], $m['relationship']],
            $fromNis2
        ));
        $fromCsf = FrameworkMapping::correspondences(FrameworkSelection::NIST_CSF, 'GV.RM-01');
        $this->assertSame([[FrameworkSelection::NIS2, '21.2.a', MappingRelationship::TARGET_IN_SOURCE]], array_map(
            static fn (array $m): array => [$m['framework'], $m['code'], $m['relationship']],
            $fromCsf
        ));
        $this->assertSame([], FrameworkMapping::correspondences(FrameworkSelection::DORA, '21.2.a'));
    }

    public function testPageDataGivesTheOfficialCodeTheOpenedTableAndSafeLinks(): void
    {
        $id = $this->importNis2ToCsf();

        $lookup = FrameworkMapping::lookup(FrameworkSelection::NIST_CSF, ' gv.rm-01 ');
        $this->assertTrue($lookup['searched']);
        $this->assertSame('GV.RM-01', $lookup['code']);
        $this->assertSame([$id], array_column($lookup['results'], 'mapping_id'));
        $this->assertNotSame('', $lookup['results'][0]['title'], 'Intitulé NIS2 connu du catalogue.');
        $this->assertFalse(FrameworkMapping::lookup(FrameworkSelection::NIS2, '')['searched']);

        $opened = FrameworkMapping::opened($id);
        $this->assertNotNull($opened);
        $this->assertSame(3, $opened['count']);
        $this->assertSame('https://example.test/table-fictive', $opened['source_url']);
        $this->assertSame(['21.2.a', '21.2.b', '21.2.c'], array_column($opened['rows'], 'source_code'));
        $this->assertNull(FrameworkMapping::opened(0));

        $this->assertSame('', FrameworkMapping::safeUrl('javascript:alert(1)'));
        $url = FrameworkMapping::getPageURL(['view' => $id]);
        $this->assertStringEndsWith('/front/frameworkmapping.php?view=' . $id, $url);
    }

    public function testSameFrameworkOnBothSidesIsRefused(): void
    {
        $this->assertSame(0, FrameworkMapping::create([
            'name' => 'PHPUnit boucle', 'source_framework' => FrameworkSelection::NIS2,
            'target_framework' => FrameworkSelection::NIS2, 'source_reference' => '', 'licence' => '', 'comment' => '',
        ], [[
            'source_code' => '21.2.a', 'target_code' => '21.2.b',
            'relationship' => MappingRelationship::RELATED, 'comment' => '',
        ]]));
    }

    public function testDeletingATableRemovesItsPairs(): void
    {
        $id = $this->importNis2ToCsf();

        $this->assertTrue(FrameworkMapping::delete($id));
        $this->assertNull(FrameworkMapping::get($id));
        $this->assertSame([], FrameworkMapping::getEntries($id));
        $this->assertSame([], FrameworkMapping::correspondences(FrameworkSelection::NIS2, '21.2.a'));
        $this->assertFalse(FrameworkMapping::delete($id), 'Déjà supprimée.');
    }

    public function testStandardsAreLabelledAndEveryRejectionHasAMessage(): void
    {
        $standard = FrameworkCodes::standardKey('iso9001');
        $this->assertNotSame('standard_iso9001', FrameworkMapping::frameworkLabel($standard));
        $this->assertSame('cle_absente_1448', FrameworkMapping::frameworkLabel('cle_absente_1448'));
        foreach (
            [
                FrameworkMappingCsv::ERROR_EMPTY,
                FrameworkMappingCsv::ERROR_MISSING_COLUMNS,
                FrameworkMappingCsv::ERROR_MISSING_SOURCE,
                FrameworkMappingCsv::ERROR_MISSING_TARGET,
                FrameworkMappingCsv::ERROR_CODE_TOO_LONG,
                FrameworkMappingCsv::ERROR_UNKNOWN_SOURCE,
                FrameworkMappingCsv::ERROR_UNKNOWN_TARGET,
                FrameworkMappingCsv::ERROR_UNKNOWN_RELATIONSHIP,
                FrameworkMappingCsv::ERROR_DUPLICATE,
                FrameworkMappingCsv::ERROR_TOO_MANY_ROWS,
            ] as $reason
        ) {
            $this->assertNotSame($reason, FrameworkMappingBlock::errorLabel($reason, 'X'), $reason);
        }
        $this->assertSame(MappingRelationship::ALL, array_keys(FrameworkMapping::relationshipLabels()));
    }
}
