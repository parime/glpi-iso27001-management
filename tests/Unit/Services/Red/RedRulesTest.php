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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Red;

use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkCatalogMeasures;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Cra\CraCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Red\RedCatalog as Catalog;
use GlpiPlugin\Grcmanager\Services\Red\RedRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1879 : catalogue et règles des équipements radio (RED, EN 18031). Aucun libellé traduit comparé.
 */
final class RedRulesTest extends TestCase
{
    /**
     * Codes des sommaires publics des normes : nombre d'exigences de chaque famille par partie.
     *
     * @return array<string, array{string, array<string, int>}>
     */
    public static function contents(): array
    {
        $common = ['ACM' => 2, 'AUM' => 6, 'SUM' => 3, 'SSM' => 3, 'SCM' => 4, 'CCK' => 3, 'GEC' => 6, 'CRY' => 1];

        return [
            'partie 1' => ['1', ['RLM' => 1, 'NMM' => 1, 'TCM' => 1] + $common],
            'partie 2' => ['2', ['ACM' => 6, 'GEC' => 7, 'LGM' => 4, 'DLM' => 1, 'UNM' => 2] + $common],
            // GEC-8 existe, GEC-7 est un article vide de la partie 3.
            'partie 3' => ['3', ['GEC' => 7, 'LGM' => 4] + $common],
        ];
    }

    /**
     * @param array<string, int> $expected
     */
    #[DataProvider('contents')]
    public function testCodesMatchThePublicTablesOfContents(string $part, array $expected): void
    {
        $counts = array_count_values(array_map(
            static fn (string $code): string => explode('-', $code)[0],
            Catalog::codes([$part])
        ));
        ksort($counts);
        ksort($expected);
        self::assertSame($expected, $counts);
        foreach (Catalog::codes([$part]) as $code) {
            self::assertNotSame('', Catalog::clause($code, $part), $code);
        }
    }

    public function testPartSpecificRequirementsAndClauses(): void
    {
        self::assertNotContains('GEC-7', Catalog::codes(['3']));
        self::assertSame('6.8.8', Catalog::clause('GEC-8', '3'));
        self::assertSame('6.10.7', Catalog::clause('GEC-7', '2'));
        self::assertSame('', Catalog::clause('RLM-1', '2'));
        self::assertCount(44, Catalog::codes(['1', '2', '3']));
        self::assertSame([], Catalog::codes([]));
    }

    public function testEveryRequirementIsBilingualAndMappedToKnownCodes(): void
    {
        foreach (Catalog::requirements() as $code => $entry) {
            foreach (['title_fr', 'title_en', 'fr', 'en'] as $field) {
                self::assertNotSame('', trim($entry[$field]), "$code $field");
                self::assertStringNotContainsString("\u{2014}", $entry[$field], "$code $field");
            }
            self::assertNotEmpty($entry['annex_a'], $code);
            foreach ($entry['annex_a'] as $annexA) {
                self::assertArrayHasKey($annexA, ControlCatalogDefaults::CONTROLS, "$code -> $annexA");
            }
            self::assertNotEmpty($entry['cra'], $code);
            foreach ($entry['cra'] as $point) {
                self::assertContains($point, CraCatalogDefaults::codes(), "$code -> $point");
            }
        }
    }

    public function testRestrictionsOfTheDecisionPointToTheirRequirements(): void
    {
        self::assertSame(['R1.1', 'R1.2'], Catalog::restrictions(['1']));
        self::assertSame(['R2.1', 'R2.2', 'R2.3'], Catalog::restrictions(['2']));
        self::assertSame(['R3.1', 'R3.2', 'R3.3'], Catalog::restrictions(['3']));
        foreach (Catalog::RESTRICTIONS as $code => $restriction) {
            $part = Catalog::partOfRestriction($code);
            foreach ($restriction['codes'] as $requirement) {
                $clause = Catalog::clause($requirement, $part) . '.';
                $matching = array_filter(
                    $restriction['clauses'],
                    static fn (string $cited): bool => str_starts_with($cited, $clause)
                );
                self::assertNotSame([], $matching, "$code -> $requirement");
            }
        }
    }

    public function testPeriodFollowsTheRegulations(): void
    {
        // Jour de l'abrogation : celui de l'application générale du CRA.
        self::assertSame(CraCatalogDefaults::APPLIES_FROM, Catalog::REPEALED_FROM);
        self::assertSame(['state' => 'before', 'days' => 1], Rules::period('2025-07-31'));
        self::assertSame('active', Rules::period('2025-08-01')['state']);
        self::assertSame(['state' => 'active', 'days' => 1], Rules::period('2027-12-10'));
        self::assertSame(['state' => 'ended', 'days' => 0], Rules::period('2027-12-11'));
    }

    public function testOptionalFrameworkWithItsMeasures(): void
    {
        self::assertContains(FrameworkSelection::EN18031, FrameworkSelection::OPTIONAL);
        self::assertSame(Catalog::codes(['1', '2', '3']), FrameworkCodes::codes(FrameworkSelection::EN18031));
        $measures = FrameworkCatalogMeasures::measures(FrameworkSelection::EN18031, 'en');
        self::assertCount(44, $measures);
        self::assertSame(Catalog::title('ACM-1', 'en'), $measures[0]['title']);
    }

    public function testPartsAreCleanedOfUnknownValues(): void
    {
        $parts = Rules::parts([
            '1' => ['applies' => 'yes', 'basis' => 'full', 'procedure' => 'II', 'conclusion' => ' Fait. '],
            '2' => ['applies' => ['yes'], 'basis' => 'presumed', 'reason' => ['x']],
            '3' => 'yes',
            '4' => ['applies' => 'yes'],
        ]);
        self::assertSame([1, 2, 3], array_keys($parts));
        self::assertSame('Fait.', $parts[1]['conclusion']);
        $empty = array_fill_keys(['applies', 'basis', 'procedure', 'reason', 'conclusion'], '');
        self::assertSame($empty, $parts[2]);
        self::assertSame(['1'], Rules::applicable($parts));
        self::assertSame([], Rules::applicable(Rules::parts([])));
    }

    public function testAnswersNeedAReasonToBeSetAside(): void
    {
        self::assertNull(Rules::check('ACM-1', 'compliant', ''));
        self::assertNull(Rules::check('ACM-1', '', ''));
        self::assertSame(CraRules::ERROR_JUSTIFICATION, Rules::check('ACM-1', 'not_applicable', ''));
        self::assertNull(Rules::check('ACM-1', 'not_applicable', 'Aucun réglage.'));
        self::assertSame(CraRules::ERROR_STATUS, Rules::check('ACM-1', Rules::CONCERNED, 'x'));
        self::assertSame(CraRules::ERROR_STATUS, Rules::check('R1.2', 'compliant', 'x'));
        self::assertSame(CraRules::ERROR_STATUS, Rules::check('R1.2', ['concerned'], 'x'));
        self::assertNull(Rules::check('R1.2', Rules::CONCERNED, ''));
        self::assertSame(Rules::ERROR_REASON, Rules::check('R1.2', Rules::NOT_CONCERNED, ''));
    }

    public function testSummaryCountsOnlyTheApplicableParts(): void
    {
        $rows = [
            'ACM-1' => ['status' => 'compliant'], 'ACM-2' => ['status' => 'partial'],
            'RLM-1' => ['status' => 'not_applicable'], 'LGM-1' => ['status' => 'compliant'],
            'R1.2'  => ['status' => Rules::CONCERNED],
        ];
        $summary = Rules::summary(['1'], $rows);
        self::assertSame(31, $summary['total']);
        self::assertSame(3, $summary['assessed']);
        self::assertSame(5.0, $summary['rate']);
        self::assertNull(Rules::summary([], $rows)['rate']);
    }

    public function testMissingPointsBeforeApproval(): void
    {
        $stored = ['1' => ['applies' => 'yes', 'basis' => 'full'], '2' => ['applies' => 'no'], '3' => []];
        self::assertSame([
            ['part' => '1', 'what' => 'procedure'], ['part' => '1', 'what' => 'conclusion'],
            ['part' => '1', 'what' => 'answers'], ['part' => '2', 'what' => 'reason'],
            ['part' => '3', 'what' => 'applies'],
        ], Rules::missing(Rules::parts($stored), []));

        // Norme appliquée en partie : la personne conclut sans répondre à tout, avec la procédure qu'elle choisit.
        $done = Rules::parts([
            '1' => ['applies' => 'yes', 'basis' => 'partial', 'procedure' => 'II', 'conclusion' => 'x'],
            '2' => ['applies' => 'no', 'reason' => 'x'], '3' => ['applies' => 'no', 'reason' => 'x'],
        ]);
        self::assertSame([], Rules::missing($done, []));

        // Norme appliquée en entier : toutes les réponses de la partie, restrictions comprises.
        $done[1]['basis'] = Rules::BASIS_FULL;
        $rows = array_fill_keys(Catalog::codes(['1']), ['status' => 'compliant']);
        self::assertSame([['part' => '1', 'what' => 'answers']], Rules::missing($done, $rows));
        $rows += array_fill_keys(Catalog::restrictions(['1']), ['status' => Rules::CONCERNED]);
        self::assertSame([], Rules::missing($done, $rows));
    }

    public function testSnapshotChangesWithItsContentOnly(): void
    {
        $product = ['name' => 'Capteur', 'product_version' => '1.0', 'comment' => 'a'];
        $parts = Rules::parts(['1' => ['applies' => 'yes']]);
        $rows = ['ACM-1' => ['status' => 'compliant', 'documents_id' => 7]];
        $documents = [7 => ['name' => 'Rapport', 'sha1' => 'abc']];
        $snapshot = Rules::snapshot($product, $parts, $rows, $documents);
        $decoded = json_decode($snapshot, true);
        self::assertCount(33, $decoded['answers']);
        self::assertSame('abc', $decoded['answers']['ACM-1']['document_sha1']);
        self::assertSame($parts, $decoded['parts']);

        $others = $rows + ['LGM-1' => ['status' => 'x']];
        $same = Rules::snapshot(['comment' => 'b'] + $product, $parts, $others, $documents);
        self::assertSame(Rules::fingerprint($snapshot), Rules::fingerprint($same));
        $documents[7]['sha1'] = 'def';
        self::assertNotSame($snapshot, Rules::snapshot($product, $parts, $rows, $documents));
    }
}
