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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\CvssVector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1904 : scores CVSS 3.1 et 4.0 comparés aux exemples publiés par FIRST et à un échantillon de
 * scores donnés par les calculateurs de référence (tests/fixtures/cvss-*.json).
 */
final class CvssVectorTest extends TestCase
{
    private const BASE31 = 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H';
    private const BASE40 = 'CVSS:4.0/AV:N/AC:L/AT:N/PR:N/UI:N/VC:H/VI:H/VA:H/SC:N/SI:N/SA:N';

    /** @return iterable<string, array{string, int}> */
    public static function fixtures(): iterable
    {
        yield 'exemples publiés' => ['cvss-published-examples', 60];
        yield 'calculateurs de référence' => ['cvss-reference-calculator', 200];
    }

    #[DataProvider('fixtures')]
    public function testScoresMatchTheReferences(string $file, int $minimum): void
    {
        $data = json_decode((string) file_get_contents(__DIR__ . "/../../../fixtures/$file.json"), true);
        self::assertGreaterThanOrEqual($minimum, count($data['examples']));
        foreach ($data['examples'] as $vector => $score) {
            $result = CvssVector::evaluate($vector);
            self::assertIsArray($result, $vector);
            self::assertSame((float) $score, $result['score'], $vector);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        yield 'vide' => ['', CvssVector::ERROR_FORMAT];
        yield 'sans préfixe (2.0)' => ['AV:N/AC:L/Au:N/C:P/I:P/A:P', CvssVector::ERROR_FORMAT];
        yield 'préfixe seul' => ['CVSS:3.1', CvssVector::ERROR_FORMAT];
        yield 'trop long' => [self::BASE31 . str_repeat('/E:H', 60), CvssVector::ERROR_FORMAT];
        yield 'version 3.0' => [str_replace('3.1', '3.0', self::BASE31), CvssVector::ERROR_VERSION];
        yield 'métrique inconnue' => [self::BASE31 . '/ZZ:H', CvssVector::ERROR_METRIC];
        yield 'valeur inconnue' => [str_replace('AV:N', 'AV:Z', self::BASE31), CvssVector::ERROR_METRIC];
        yield 'sans valeur' => [self::BASE31 . '/E', CvssVector::ERROR_METRIC];
        yield 'barre finale' => [self::BASE31 . '/', CvssVector::ERROR_METRIC];
        yield 'métrique en double' => [self::BASE31 . '/A:H', CvssVector::ERROR_DUPLICATE];
        yield 'base incomplète' => [str_replace('/A:H', '', self::BASE31), CvssVector::ERROR_MISSING];
        yield 'ordre 4.0' => [str_replace('AV:N/AC:L', 'AC:L/AV:N', self::BASE40), CvssVector::ERROR_ORDER];
    }

    #[DataProvider('refused')]
    public function testAnInvalidVectorIsRefused(string $vector, string $error): void
    {
        self::assertSame($error, CvssVector::evaluate($vector));
    }

    public function testTheOrderIsFreeInVersion31(): void
    {
        self::assertIsArray(CvssVector::parse(str_replace('AV:N/AC:L', 'AC:L/AV:N', self::BASE31)));
    }

    public function testBounds(): void
    {
        foreach (
            [
                'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:C/C:H/I:H/A:H' => [10.0, 'critical'],
                'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:C/C:N/I:N/A:N' => [0.0, 'none'],
                str_replace('SC:N/SI:N/SA:N', 'SC:H/SI:H/SA:H', self::BASE40) => [10.0, 'critical'],
                str_replace('VC:H/VI:H/VA:H', 'VC:N/VI:N/VA:N', self::BASE40) => [0.0, 'none'],
            ] as $vector => [$score, $severity]
        ) {
            $result = CvssVector::evaluate($vector);
            self::assertIsArray($result);
            self::assertSame([$score, $severity], [$result['score'], $result['severity']], $vector);
        }
        $severities = [
            [0.0, 'none'], [0.1, 'low'], [3.9, 'low'], [4.0, 'medium'], [6.9, 'medium'], [7.0, 'high'], [8.9, 'high'],
            [9.0, 'critical'], [10.0, 'critical'],
        ];
        foreach ($severities as [$score, $severity]) {
            self::assertSame($severity, CvssVector::severity($score));
        }
    }

    public function testTheThreatIsSeparatedFromTheSeverity(): void
    {
        $result = CvssVector::evaluate(self::BASE40 . '/E:U/S:P');
        self::assertIsArray($result);
        self::assertSame(['BT', 9.3, CvssVector::THREAT_UNREPORTED], [
            $result['groups'], $result['base_score'], $result['threat'],
        ]);
        self::assertLessThan(9.3, $result['score']);

        $result = CvssVector::evaluate(self::BASE31 . '/E:P/CR:L');
        self::assertIsArray($result);
        self::assertSame('BTE', $result['groups']);
        self::assertSame(CvssVector::THREAT_POC, $result['threat']);
        self::assertSame(CvssVector::evaluate(self::BASE31 . '/CR:L')['score'] ?? null, $result['base_score']);

        // E non renseignée ou « X » : aucune information sur la menace, score de base inchangé.
        foreach ([self::BASE31, self::BASE31 . '/E:X/RL:X'] as $vector) {
            $result = CvssVector::evaluate($vector);
            self::assertIsArray($result);
            self::assertSame(['B', '', 9.8, 9.8], [
                $result['groups'], $result['threat'], $result['score'], $result['base_score'],
            ]);
        }
    }

    public function testExploitMaturityOfBothVersions(): void
    {
        foreach (['H' => 'attacked', 'F' => 'attacked', 'P' => 'poc', 'U' => 'unreported'] as $value => $threat) {
            self::assertSame($threat, CvssVector::evaluate(self::BASE31 . '/E:' . $value)['threat'] ?? null);
        }
        foreach (['A' => 'attacked', 'P' => 'poc', 'U' => 'unreported'] as $value => $threat) {
            self::assertSame($threat, CvssVector::evaluate(self::BASE40 . '/E:' . $value)['threat'] ?? null);
        }
    }
}
