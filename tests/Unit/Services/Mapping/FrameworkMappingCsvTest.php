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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Mapping;

use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkMappingCsv;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1448 : lecture d'une table de correspondance entre deux référentiels (données fictives).
 */
final class FrameworkMappingCsvTest extends TestCase
{
    private const SOURCE = ['GRP-01', 'GRP-02', 'GRP-03'];
    private const TARGET = ['A.5.1', 'A.8.5', '21.2.a'];

    public function testPairsAreReadWithTheOfficialSpellingOfTheirCodes(): void
    {
        $csv = "\xEF\xBB\xBFsource_code;target_code;relationship;comment\n"
            . "grp-01;a.5.1;equivalent;Même politique\n"
            . "GRP-02;8.5;subset;\n"
            . "GRP-03;21.2.A;;\n";

        $parsed = FrameworkMappingCsv::parse($csv, self::SOURCE, self::TARGET);

        $this->assertSame([], $parsed['errors']);
        $this->assertSame(
            [
                ['GRP-01', 'A.5.1', MappingRelationship::EQUIVALENT, 'Même politique'],
                ['GRP-02', 'A.8.5', MappingRelationship::SOURCE_IN_TARGET, ''],
                ['GRP-03', '21.2.a', MappingRelationship::RELATED, ''],
            ],
            array_map(
                static fn (array $row): array => [
                    $row['source_code'],
                    $row['target_code'],
                    $row['relationship'],
                    $row['comment'],
                ],
                $parsed['rows']
            )
        );
        $this->assertSame([2, 3, 4], array_column($parsed['rows'], 'line'));
    }

    public function testFrenchHeadersAndCommaSeparatorAreAccepted(): void
    {
        $csv = "Exigence source,Exigence cible,Relation\nGRP-01,A.8.5,englobe\nGRP-02,A.5.1,partiel\n";

        $parsed = FrameworkMappingCsv::parse($csv, self::SOURCE, self::TARGET);

        $this->assertSame(
            [MappingRelationship::TARGET_IN_SOURCE, MappingRelationship::PARTIAL],
            array_column($parsed['rows'], 'relationship')
        );
    }

    public function testInvalidLinesAreRejectedWithTheirLineAndReason(): void
    {
        $csv = "source_code;target_code;relationship\n"
            . "GRP-01;A.5.1;equivalent\n"
            . ";A.5.1;\n"
            . "GRP-02;;\n"
            . "GRP-99;A.5.1;\n"
            . "GRP-02;A.99.9;\n"
            . "GRP-02;A.5.1;presque\n"
            . "grp-01;A.5.1;partial\n"
            . str_repeat('X', 51) . ";A.5.1;\n";

        $parsed = FrameworkMappingCsv::parse($csv, self::SOURCE, self::TARGET);

        $this->assertCount(1, $parsed['rows']);
        $this->assertSame(
            [
                [3, FrameworkMappingCsv::ERROR_MISSING_SOURCE, ''],
                [4, FrameworkMappingCsv::ERROR_MISSING_TARGET, ''],
                [5, FrameworkMappingCsv::ERROR_UNKNOWN_SOURCE, 'GRP-99'],
                [6, FrameworkMappingCsv::ERROR_UNKNOWN_TARGET, 'A.99.9'],
                [7, FrameworkMappingCsv::ERROR_UNKNOWN_RELATIONSHIP, 'presque'],
                [8, FrameworkMappingCsv::ERROR_DUPLICATE, '2'],
                [9, FrameworkMappingCsv::ERROR_CODE_TOO_LONG, ''],
            ],
            array_map(
                static fn (array $error): array => [$error['line'], $error['reason'], $error['detail']],
                $parsed['errors']
            )
        );
    }

    public function testCodesOfAFrameworkWithoutKnownListAreKeptAsWritten(): void
    {
        $csv = "source_code;target_code\n8.5.1;21.2.a\n7.1.5 ;21.2.b\n";

        $parsed = FrameworkMappingCsv::parse($csv, null, ['21.2.a', '21.2.b']);

        $this->assertSame([], $parsed['errors']);
        $codes = array_column($parsed['rows'], 'source_code');
        $this->assertSame(['8.5.1', '7.1.5'], $codes, 'Non vérifiés, espaces retirés.');
    }

    public function testFileWithoutTheTwoCodeColumnsOrEmptyIsRejected(): void
    {
        $this->assertSame(
            FrameworkMappingCsv::ERROR_MISSING_COLUMNS,
            FrameworkMappingCsv::parse(
                "code;title\nGRP-01;Politique\n",
                self::SOURCE,
                self::TARGET
            )['errors'][0]['reason']
        );
        $empty = FrameworkMappingCsv::parse("\n\n", null, null);
        $this->assertSame(FrameworkMappingCsv::ERROR_EMPTY, $empty['errors'][0]['reason']);
    }

    public function testReadingStopsAfterTheMaximumNumberOfPairs(): void
    {
        $csv = "source_code;target_code\n";
        for ($i = 1; $i <= FrameworkMappingCsv::MAX_ROWS + 2; $i++) {
            $csv .= "S-$i;T-$i\n";
        }

        $parsed = FrameworkMappingCsv::parse($csv, null, null);

        $this->assertCount(FrameworkMappingCsv::MAX_ROWS, $parsed['rows']);
        $this->assertSame([FrameworkMappingCsv::ERROR_TOO_MANY_ROWS], array_column($parsed['errors'], 'reason'));
    }

    public function testCanonicalCodeRestoresTheOfficialSpelling(): void
    {
        $this->assertSame('GV.RM-01', FrameworkMappingCsv::canonicalCode('gv.rm-01', ['GV.RM-01']));
        $this->assertSame('A.5.1', FrameworkMappingCsv::canonicalCode('5.1', ['A.5.1']));
        $this->assertSame('XX-9', FrameworkMappingCsv::canonicalCode('XX-9', ['GV.RM-01']));
        $this->assertSame('libre', FrameworkMappingCsv::canonicalCode('libre', null));
    }
}
