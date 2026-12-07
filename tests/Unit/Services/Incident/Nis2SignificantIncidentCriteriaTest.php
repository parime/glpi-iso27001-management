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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Incident\Nis2SignificantIncidentCriteria;
use PHPUnit\Framework\TestCase;

/**
 * Issue #617 : critères d'incident important du règlement d'exécution (UE) 2024/2690, articles 3 à 14.
 */
final class Nis2SignificantIncidentCriteriaTest extends TestCase
{
    public function testArticlesThreeToFourteenWithTheirPoints(): void
    {
        self::assertSame(['a', 'b', 'c', 'd', 'e'], array_keys(Nis2SignificantIncidentCriteria::GENERAL));
        self::assertSame(['a', 'b', 'c'], array_keys(Nis2SignificantIncidentCriteria::RECURRING));
        self::assertSame(range(5, 14), array_keys(Nis2SignificantIncidentCriteria::BY_ENTITY));
        $points = array_map(
            static fn (array $entity): string => implode('', array_keys($entity['criteria'])),
            Nis2SignificantIncidentCriteria::BY_ENTITY
        );
        self::assertSame(
            [5 => 'abc', 6 => 'abc', 7 => 'abcd', 8 => 'abcd', 9 => 'abcd', 10 => 'abcd', 11 => 'abcd',
                12 => 'abcd', 13 => 'abcd', 14 => 'abcde'],
            $points
        );
    }

    public function testOfficialThresholdsAreKept(): void
    {
        self::assertStringContainsString('EUR 500 000', Nis2SignificantIncidentCriteria::GENERAL['a']['en']);
        $byEntity = Nis2SignificantIncidentCriteria::BY_ENTITY;
        self::assertStringContainsString('30 minutes', $byEntity[7]['criteria']['a']['en']);
        self::assertStringContainsString('20 minutes', $byEntity[14]['criteria']['a']['en']);
        self::assertStringContainsString('200 000', $byEntity[14]['criteria']['c']['en']);
        self::assertStringContainsString('twice within 6', Nis2SignificantIncidentCriteria::RECURRING['a']['en']);
    }

    public function testDescribeInEnglishByDefaultForALanguageWithoutText(): void
    {
        $described = Nis2SignificantIncidentCriteria::describe('de');
        self::assertCount(5, $described['general']);
        self::assertSame('a', $described['general'][0]['point']);
        self::assertSame(Nis2SignificantIncidentCriteria::GENERAL['a']['en'], $described['general'][0]['text']);
        self::assertSame(Nis2SignificantIncidentCriteria::EXCLUSION['en'], $described['exclusion']);
        self::assertCount(10, $described['entities']);
        self::assertSame(14, $described['entities'][9]['article']);
        self::assertSame('Trust service providers', $described['entities'][9]['title']);
        self::assertCount(5, $described['entities'][9]['criteria']);
        // Langue disponible : le texte français officiel.
        $french = Nis2SignificantIncidentCriteria::describe('fr');
        self::assertSame(Nis2SignificantIncidentCriteria::BY_ENTITY[5]['title_fr'], $french['entities'][0]['title']);
    }

    public function testEveryTextIsPresentInBothLanguagesWithoutEmDash(): void
    {
        $texts = [Nis2SignificantIncidentCriteria::EXCLUSION];
        foreach ([Nis2SignificantIncidentCriteria::GENERAL, Nis2SignificantIncidentCriteria::RECURRING] as $list) {
            foreach ($list as $criterion) {
                $texts[] = $criterion;
            }
        }
        foreach (Nis2SignificantIncidentCriteria::BY_ENTITY as $entity) {
            $texts[] = ['fr' => $entity['title_fr'], 'en' => $entity['title_en']];
            foreach ($entity['criteria'] as $criterion) {
                $texts[] = $criterion;
            }
        }
        foreach ($texts as $text) {
            foreach (['fr', 'en'] as $language) {
                self::assertNotSame('', trim($text[$language]));
                self::assertStringNotContainsString("\u{2014}", $text[$language]);
            }
        }
    }
}
