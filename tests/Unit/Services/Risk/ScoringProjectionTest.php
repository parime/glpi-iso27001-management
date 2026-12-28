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

use GlpiPlugin\Grcmanager\Services\Risk\DreadRating;
use GlpiPlugin\Grcmanager\Services\Risk\OwaspRiskRating;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use GlpiPlugin\Grcmanager\Services\Risk\ScoringProjection;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1904 : calculs OWASP et DREAD (exemples des pages officielles et bornes) et projection sur
 * toutes les tailles de matrice.
 */
final class ScoringProjectionTest extends TestCase
{
    /** Exemple de la page de l'OWASP. */
    private const OWASP = [
        'skill' => 5, 'motive' => 2, 'opportunity' => 7, 'size' => 1,
        'discovery' => 3, 'exploit' => 6, 'awareness' => 9, 'detection' => 2,
    ];
    private const TECHNICAL = ['confidentiality' => 9, 'integrity' => 7, 'availability' => 5, 'accountability' => 8];
    private const BUSINESS = ['financial' => 1, 'reputation' => 2, 'compliance' => 1, 'privacy' => 5];

    /** @return array<string, int> */
    private static function dread(int $d, int $r, int $e, int $a, int $di): array
    {
        return array_combine(DreadRating::FACTORS, [$d, $r, $e, $a, $di]);
    }

    /** @return array{probability: string, impact: string} */
    private static function project(
        string $method,
        ?float $likelihood,
        float $impact,
        int $size,
        string $threat = ''
    ): array {
        return ScoringProjection::project(
            $method,
            ['likelihood' => $likelihood, 'impact' => $impact, 'threat' => $threat],
            $size,
            ScoringProjection::defaults(...)
        );
    }

    public function testOwaspPublishedExample(): void
    {
        $technical = OwaspRiskRating::evaluate(self::OWASP + self::TECHNICAL);
        self::assertSame([
            'likelihood' => 4.375, 'impact' => 7.25, 'impact_group' => 'technical',
            'likelihood_level' => 'medium', 'impact_level' => 'high', 'severity' => 'high',
        ], $technical);
        // L'impact métier, quand il est connu, remplace l'impact technique.
        $business = OwaspRiskRating::evaluate(self::OWASP + self::TECHNICAL + self::BUSINESS);
        self::assertNotNull($business);
        self::assertSame([2.25, 'business', 'low', 'low'], [
            $business['impact'], $business['impact_group'], $business['impact_level'], $business['severity'],
        ]);
    }

    public function testOwaspBoundsAndMissingFactors(): void
    {
        $levels = [[0.0, 'low'], [2.99, 'low'], [3.0, 'medium'], [5.99, 'medium'], [6.0, 'high'], [9.0, 'high']];
        foreach ($levels as [$value, $level]) {
            self::assertSame($level, OwaspRiskRating::level($value));
        }
        self::assertNull(OwaspRiskRating::evaluate([]));
        self::assertNull(OwaspRiskRating::evaluate(self::OWASP), 'aucun impact');
        self::assertNull(OwaspRiskRating::evaluate(self::TECHNICAL), 'aucune vraisemblance');
        $partial = OwaspRiskRating::evaluate(self::OWASP + self::TECHNICAL + ['financial' => 9]);
        self::assertSame('technical', $partial['impact_group'] ?? null, 'groupe métier incomplet ignoré');
        foreach (['min' => [0, 'note'], 'max' => [9, 'critical']] as $function => [$bound, $severity]) {
            $ratings = [];
            foreach ([OwaspRiskRating::LIKELIHOOD, OwaspRiskRating::TECHNICAL] as $group) {
                foreach (OwaspRiskRating::FACTORS[$group] as $factor => $values) {
                    $ratings[$factor] = $function($values);
                    self::assertSame($values, array_values(array_unique($values)), $factor);
                }
            }
            $result = OwaspRiskRating::evaluate(OwaspRiskRating::sanitize($ratings));
            self::assertNotNull($result);
            self::assertSame($severity, $result['severity']);
            self::assertEqualsWithDelta($bound, $result['likelihood'], 1.2);
        }
    }

    public function testOnlyListedRatingsAreKept(): void
    {
        self::assertSame(
            ['skill' => 9],
            OwaspRiskRating::sanitize(['skill' => '9', 'motive' => '2', 'size' => ['9'], 'exploit' => '-1', 'x' => '1'])
        );
        self::assertSame(['damage' => 3], DreadRating::sanitize([
            'damage' => '3', 'affected' => '4', 'exploitability' => '0', 'reproducibility' => '2.5',
            'discoverability' => [],
        ]));
    }

    public function testDreadPublishedExamplesAndBounds(): void
    {
        $cases = [
            // Exemples de la page de Microsoft.
            [[3, 3, 2, 2, 2], 12, 'high'], [[3, 3, 3, 3, 2], 14, 'high'],
            // Bornes.
            [[1, 1, 1, 1, 1], 5, 'low'], [[2, 2, 1, 1, 1], 7, 'low'], [[2, 2, 2, 1, 1], 8, 'medium'],
            [[3, 2, 2, 2, 2], 11, 'medium'], [[3, 3, 3, 3, 3], 15, 'high'],
        ];
        foreach ($cases as [$ratings, $total, $severity]) {
            $result = DreadRating::evaluate(self::dread(...$ratings));
            self::assertNotNull($result);
            self::assertSame([$total, $severity], [$result['total'], $result['severity']]);
        }
        $result = DreadRating::evaluate(self::dread(3, 3, 1, 3, 2));
        self::assertSame([1.5, 3.0], [$result['likelihood'] ?? null, $result['impact'] ?? null]);
        self::assertNull(DreadRating::evaluate(['damage' => 3]));
    }

    public function testDefaultMappingsAreValidForEveryNumberOfLevels(): void
    {
        foreach ([3, 4, 5] as $levels) {
            foreach ([...array_keys(ScoringProjection::SCALES), ScoringProjection::THREAT] as $key) {
                $defaults = ScoringProjection::defaults($key, $levels);
                self::assertSame($defaults, ScoringProjection::validate($key, $levels, $defaults), "$key $levels");
            }
        }
        self::assertSame([3.0, 6.0], ScoringProjection::defaults('owasp_impact', 3), 'niveaux officiels');
        self::assertSame([4.0, 7.0, 9.0], ScoringProjection::defaults('cvss_impact', 4), 'gravités officielles');
    }

    public function testExtremesReachTheFirstAndLastLevelOfEveryMatrix(): void
    {
        $extremes = [
            [ScoringProjection::CVSS, null, 0.0, 'unreported', null, 10.0, 'attacked'],
            [ScoringProjection::OWASP, 0.0, 0.0, '', 9.0, 9.0, ''],
            [ScoringProjection::DREAD, 1.0, 1.0, '', 3.0, 3.0, ''],
        ];
        foreach (RiskScale::SIZES as $size) {
            $probabilities = RiskScale::probabilityKeys($size);
            $impacts = RiskScale::impactKeys($size);
            foreach ($extremes as [$method, $lowL, $lowI, $lowT, $highL, $highI, $highT]) {
                self::assertSame(
                    ['probability' => $probabilities[0], 'impact' => $impacts[0]],
                    self::project($method, $lowL, $lowI, $size, $lowT),
                    "$method $size"
                );
                self::assertSame(
                    ['probability' => end($probabilities), 'impact' => end($impacts)],
                    self::project($method, $highL, $highI, $size, $highT),
                    "$method $size"
                );
            }
        }
    }

    public function testProjectionAtTheBounds(): void
    {
        $impacts = [[3.9, 'low'], [4.0, 'medium'], [6.9, 'medium'], [7.0, 'high'], [8.9, 'high'], [9.0, 'critical']];
        foreach ($impacts as [$score, $impact]) {
            self::assertSame($impact, self::project('cvss', null, $score, 4)['impact']);
        }
        self::assertSame('low', self::project('cvss', null, 0.1, 5)['impact']);
        self::assertSame('negligible', self::project('cvss', null, 0.0, 5)['impact']);
        // Une moyenne de 5/3 atteint le seuil 1,67 : comparaison au centième.
        self::assertSame('medium', self::project('dread', 1.0, 5 / 3, 3)['impact']);
        self::assertSame('low', self::project('dread', 1.0, 4 / 3, 3)['impact']);
        // Un vecteur sans maturité de l'exploitation ne propose aucune vraisemblance.
        self::assertSame('', self::project('cvss', null, 9.8, 4)['probability']);
        self::assertSame('probable', self::project('cvss', null, 9.8, 4, 'poc')['probability']);
    }

    public function testInvalidMappingsAreRefused(): void
    {
        self::assertSame([2.5, 5.0, 7.0], ScoringProjection::validate('cvss_impact', 4, ['2,5', ' 5 ', 7]));
        foreach (
            [
                null, 'x', [], [1, 2], [1, 2, 3, 4], [1, 2, 'x'], [1, 2, []], [3, 2, 5], [2, 2, 5], [0, 2, 5],
                [1, 2, 11], [-1, 2, 5], [1, 2, ''],
            ] as $values
        ) {
            self::assertNull(ScoringProjection::validate('cvss_impact', 4, $values), (string) json_encode($values));
        }
        self::assertSame([1, 1, 3], ScoringProjection::validate(ScoringProjection::THREAT, 4, ['1', '1', '3']));
        foreach ([[0, 1], [0, 1, 4], [2, 1, 3], [-1, 0, 1]] as $values) {
            self::assertNull(ScoringProjection::validate(ScoringProjection::THREAT, 4, $values));
        }
    }

    public function testCommonResult(): void
    {
        self::assertSame('incomplete', ScoringProjection::evaluate(ScoringProjection::DREAD, []));
        self::assertSame('incomplete', ScoringProjection::evaluate(ScoringProjection::OWASP, ['skill' => '9']));
        self::assertSame('format', ScoringProjection::evaluate(ScoringProjection::CVSS, ['vector' => ['x']]));
        $cvss = ScoringProjection::evaluate(ScoringProjection::CVSS, [
            'vector' => ' CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H/E:U ',
        ]);
        self::assertIsArray($cvss);
        self::assertNull($cvss['likelihood']);
        self::assertSame([9.8, 'unreported'], [$cvss['impact'], $cvss['threat']]);
        self::assertSame('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H/E:U', $cvss['inputs']['vector']);
        $dread = ScoringProjection::evaluate(ScoringProjection::DREAD, self::dread(3, 3, 2, 2, 2));
        self::assertIsArray($dread);
        self::assertSame([12.0, 2.0], [$dread['score'], $dread['likelihood']]);
    }
}
