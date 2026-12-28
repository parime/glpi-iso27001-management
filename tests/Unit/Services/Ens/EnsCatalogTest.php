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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Ens;

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Ens\EnsCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Ens\EnsRules as Rules;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1874 : catalogue et règles de l'ENS (Real Decreto 311/2022, texte consolidé du BOE).
 */
final class EnsCatalogTest extends TestCase
{
    /**
     * Relevé de la rubrique « Aplicación de la medida » de chaque mesure (paragraphes 3 à 5 de l'Annexe
     * II) : mesure exigée par catégorie du système ou par niveau des dimensions, puis renforts exigés en
     * BÁSICA / BAJO, MEDIA / MEDIO et ALTA / ALTO (« n.a. » : non exigée ; « | » : au choix). Le
     * catalogue vient, lui, du tableau général du paragraphe 2 : les deux endroits du texte doivent
     * concorder.
     */
    private const APPLICATION = [
        'org.1' => ['categoría', '', '', ''],
        'org.2' => ['categoría', '', '', ''],
        'org.3' => ['categoría', '', '', ''],
        'org.4' => ['categoría', '', '', ''],
        'op.pl.1' => ['categoría', '', 'R1', 'R2'],
        'op.pl.2' => ['categoría', '', 'R1', 'R1+R2+R3'],
        'op.pl.3' => ['categoría', '', '', ''],
        'op.pl.4' => ['nivel', '', 'R1', 'R1'],
        'op.pl.5' => ['categoría', 'n.a.', '', ''],
        'op.acc.1' => ['nivel', '', 'R1', 'R1'],
        'op.acc.2' => ['nivel', '', '', 'R1'],
        'op.acc.3' => ['nivel', 'n.a.', '', 'R1'],
        'op.acc.4' => ['nivel', '', '', ''],
        'op.acc.5' => ['nivel', 'R1|R2|R3|R4', 'R2|R3|R4+R5', 'R2|R3|R4+R5'],
        'op.acc.6' => ['nivel', 'R1|R2|R3|R4+R8+R9', 'R1|R2|R3|R4+R5+R8+R9', 'R1|R2|R3|R4+R5+R6+R7+R8+R9'],
        'op.exp.1' => ['categoría', '', '', ''],
        'op.exp.2' => ['categoría', '', '', ''],
        'op.exp.3' => ['categoría', '', 'R1', 'R1+R2+R3'],
        'op.exp.4' => ['categoría', '', 'R1', 'R1+R2'],
        'op.exp.5' => ['categoría', 'n.a.', '', 'R1'],
        'op.exp.6' => ['categoría', '', 'R1+R2', 'R1+R2+R3+R4'],
        'op.exp.7' => ['categoría', '', 'R1+R2', 'R1+R2+R3'],
        'op.exp.8' => ['nivel', '', 'R1+R2+R3+R4', 'R1+R2+R3+R4+R5'],
        'op.exp.9' => ['categoría', '', '', ''],
        'op.exp.10' => ['categoría', '', 'R1', 'R1'],
        'op.ext.1' => ['categoría', 'n.a.', '', ''],
        'op.ext.2' => ['categoría', 'n.a.', '', ''],
        'op.ext.3' => ['categoría', 'n.a.', 'n.a.', ''],
        'op.ext.4' => ['categoría', 'n.a.', '', 'R1'],
        'op.nub.1' => ['categoría', '', 'R1', 'R1+R2'],
        'op.cont.1' => ['nivel', 'n.a.', '', ''],
        'op.cont.2' => ['nivel', 'n.a.', 'n.a.', ''],
        'op.cont.3' => ['nivel', 'n.a.', 'n.a.', ''],
        'op.cont.4' => ['nivel', 'n.a.', 'n.a.', ''],
        'op.mon.1' => ['categoría', '', 'R1', 'R1+R2'],
        'op.mon.2' => ['categoría', '', 'R1+R2', 'R1+R2'],
        'op.mon.3' => ['categoría', '', 'R1+R2', 'R1+R2+R3+R4+R5+R6'],
        'mp.if.1' => ['categoría', '', '', ''],
        'mp.if.2' => ['categoría', '', '', ''],
        'mp.if.3' => ['categoría', '', '', ''],
        'mp.if.4' => ['nivel', '', 'R1', 'R1'],
        'mp.if.5' => ['nivel', '', '', ''],
        'mp.if.6' => ['nivel', 'n.a.', '', ''],
        'mp.if.7' => ['categoría', '', '', ''],
        'mp.per.1' => ['categoría', 'n.a.', '', ''],
        'mp.per.2' => ['categoría', '', 'R1', 'R1'],
        'mp.per.3' => ['categoría', '', '', ''],
        'mp.per.4' => ['categoría', '', '', ''],
        'mp.eq.1' => ['categoría', '', 'R1', 'R1'],
        'mp.eq.2' => ['nivel', 'n.a.', '', 'R1'],
        'mp.eq.3' => ['categoría', '', '', 'R1+R2'],
        'mp.eq.4' => ['nivel', '', 'R1', 'R1'],
        'mp.com.1' => ['categoría', '', '', ''],
        'mp.com.2' => ['nivel', '', 'R1', 'R1+R2+R3'],
        'mp.com.3' => ['nivel', '', 'R1+R2', 'R1+R2+R3+R4'],
        'mp.com.4' => ['categoría', 'n.a.', 'R1|R2|R3', 'R2|R3+R4'],
        'mp.si.1' => ['nivel', 'n.a.', '', ''],
        'mp.si.2' => ['nivel', 'n.a.', '', 'R1+R2'],
        'mp.si.3' => ['categoría', '', '', ''],
        'mp.si.4' => ['categoría', '', '', ''],
        'mp.si.5' => ['nivel', '', 'R1', 'R1'],
        'mp.sw.1' => ['categoría', 'n.a.', 'R1+R2+R3+R4', 'R1+R2+R3+R4'],
        'mp.sw.2' => ['categoría', '', 'R1', 'R1'],
        'mp.info.1' => ['categoría', '', '', ''],
        'mp.info.2' => ['nivel', 'n.a.', '', ''],
        'mp.info.3' => ['nivel', '', 'R1+R2+R3', 'R1+R2+R3+R4'],
        'mp.info.4' => ['nivel', 'n.a.', 'n.a.', ''],
        'mp.info.5' => ['nivel', '', '', ''],
        'mp.info.6' => ['nivel', '', 'R1', 'R1+R2'],
        'mp.s.1' => ['categoría', '', '', ''],
        'mp.s.2' => ['categoría', 'R1|R2', 'R1|R2', 'R2+R3'],
        'mp.s.3' => ['categoría', '', '', 'R1'],
        'mp.s.4' => ['nivel', 'n.a.', '', 'R1'],
    ];

    /** Dimensions citées par le tableau de chaque mesure exigée par niveau. */
    private const DIMENSIONS = [
        'op.pl.4' => 'D', 'op.acc.1' => 'TA', 'op.acc.2' => 'CITA', 'op.acc.3' => 'CITA', 'op.acc.4' => 'CITA',
        'op.acc.5' => 'CITA', 'op.acc.6' => 'CITA', 'op.exp.8' => 'T', 'op.cont.1' => 'D', 'op.cont.2' => 'D',
        'op.cont.3' => 'D', 'op.cont.4' => 'D', 'mp.if.4' => 'D', 'mp.if.5' => 'D', 'mp.if.6' => 'D',
        'mp.eq.2' => 'A', 'mp.eq.4' => 'C', 'mp.com.2' => 'C', 'mp.com.3' => 'IA', 'mp.si.1' => 'C',
        'mp.si.2' => 'CI', 'mp.si.5' => 'C', 'mp.info.2' => 'C', 'mp.info.3' => 'IA', 'mp.info.4' => 'T',
        'mp.info.5' => 'C', 'mp.info.6' => 'D', 'mp.s.4' => 'D',
    ];

    public function testMeasuresMatchTheOfficialText(): void
    {
        self::assertCount(73, Catalog::measures());
        self::assertSame(array_keys(self::APPLICATION), Catalog::codes());
        foreach (self::APPLICATION as $code => $expected) {
            $levels = Catalog::measures()[$code]['levels'];
            self::assertSame(
                array_slice($expected, 1),
                array_map(static fn (?string $rule): string => $rule ?? 'n.a.', array_values($levels)),
                $code
            );
            self::assertSame(self::DIMENSIONS[$code] ?? '', implode('', Catalog::dimensionsOf($code)), $code);
            self::assertSame($expected[0] === 'nivel', Catalog::dimensionsOf($code) !== [], $code);
            // Tout renfort exigé est décrit par le texte.
            preg_match_all('/R\d+/', implode(' ', $levels), $cited);
            self::assertSame([], array_diff($cited[0], Catalog::reinforcementsOf($code)), $code);
        }
    }

    public function testMeasuresPerFamilyAndCategory(): void
    {
        $counts = array_count_values(array_map([Catalog::class, 'familyOf'], Catalog::codes()));
        self::assertSame([
            'org' => 4, 'op.pl' => 5, 'op.acc' => 6, 'op.exp' => 10, 'op.ext' => 4, 'op.nub' => 1, 'op.cont' => 4,
            'op.mon' => 3, 'mp.if' => 7, 'mp.per' => 4, 'mp.eq' => 4, 'mp.com' => 4, 'mp.si' => 5, 'mp.sw' => 2,
            'mp.info' => 6, 'mp.s' => 4,
        ], $counts);
        self::assertSame(array_keys(Catalog::FAMILIES), array_keys($counts));

        // Toutes les dimensions au même niveau : nombre de mesures exigées par catégorie.
        self::assertCount(73 - 52, Rules::notRequired('BBBBB'));
        self::assertCount(73 - 68, Rules::notRequired('MMMMM'));
        self::assertSame([], Rules::notRequired('AAAAA'));
        self::assertCount(73, Rules::notRequired(''));
    }

    public function testTheHighestDimensionGivesTheCategoryOfTheSystem(): void
    {
        // Annexe I, paragraphe 4.
        self::assertSame('B', Rules::systemCategory('B----'));
        self::assertSame('M', Rules::systemCategory('BBMB-'));
        self::assertSame('A', Rules::systemCategory('BMMBA'));
        self::assertSame('', Rules::systemCategory('-----'));
        self::assertSame('MBB-A', Rules::categorisation(['C' => 'M', 'I' => 'B', 'T' => 'B', 'A' => '', 'D' => 'A']));
        self::assertSame('--A--', Rules::categorisation(['T' => 'A', 'X' => 'A', 'D' => 'alto', 'C' => ['A']]));
        self::assertSame('', Rules::categorisation([]));
        self::assertSame(['C' => 'M', 'I' => 'B', 'T' => 'B', 'A' => '', 'D' => 'A'], Rules::levelsOf('MBB-A'));
        foreach (['', '-----', 'MBB-', 'MBB-AA', "MBB-A\n", 'mbb-a', 'XBBBB', ['M'], null, 1] as $value) {
            self::assertSame('', Rules::normalizeCategory($value));
        }
    }

    public function testADimensionLevelIsNotRaisedByTheCategory(): void
    {
        // Disponibilité ALTO, le reste BAJO : système de catégorie ALTA (Annexe I, paragraphe 4.2).
        $profile = 'BBBBA';
        self::assertSame([['R2']], Rules::required('op.pl.1', $profile), 'Par catégorie : ALTA.');
        self::assertSame([['R1'], ['R2']], Rules::required('mp.info.6', $profile), 'Disponibilité : ALTO.');
        self::assertSame([], Rules::required('mp.com.2', $profile), 'Confidentialité : BAJO.');
        self::assertNull(Rules::required('mp.info.2', $profile), 'Confidentialité : BAJO, non exigée.');
        self::assertNull(Rules::required('mp.info.4', $profile), 'Traçabilité : BAJO, non exigée.');

        // Dimension non affectée : la mesure qui ne dépend que d'elle n'est pas exigée.
        self::assertNull(Rules::required('mp.if.4', 'MMMM-'));
        // Plusieurs dimensions : la plus haute de celles que la mesure cite.
        self::assertSame([['R1']], Rules::required('op.acc.1', 'BB-MB'));
        self::assertSame([], Rules::required('op.acc.1', 'AABBB'));
        self::assertNull(Rules::required('op.acc.99', 'AAAAA'));
    }

    public function testChoiceOfReinforcements(): void
    {
        $required = Rules::required('op.acc.6', 'MMMMM');
        self::assertSame([['R1', 'R2', 'R3', 'R4'], ['R5'], ['R8'], ['R9']], $required);
        self::assertSame('[R1 / R2 / R3 / R4] + R5 + R8 + R9', Rules::notation($required));
        self::assertSame([['R5']], Rules::missing($required, ['R3', 'R8', 'R9']));
        self::assertSame([], Rules::missing($required, ['R2', 'R5', 'R8', 'R9']));
        self::assertSame('', Rules::notation([]));

        self::assertSame(['R1', 'R5'], Rules::reinforcements('op.acc.6', 'R5,R1,R5,R99'));
        self::assertSame(['R2'], Rules::reinforcements('op.acc.6', ['', 'R2', ['R3'], 4]));
        self::assertSame([], Rules::reinforcements('org.1', 'R1'));
        self::assertSame([], Rules::reinforcements('op.acc.6', null));
    }

    public function testAMeasureIsDoneOnlyWithItsRequiredReinforcements(): void
    {
        $rows = [
            ['code' => 'op.pl.2', 'implementation_status' => 'implemented', 'reinforcements' => 'R1'],
            ['code' => 'org.1', 'implementation_status' => 'verified', 'reinforcements' => ''],
        ];
        $medium = Rules::inCatalog($rows, 'MMMMM');
        self::assertSame(['org.1', 'op.pl.2'], array_column($medium, 'code'), 'Ordre de l\'Annexe II.');
        self::assertSame(['verified', 'implemented'], array_column($medium, 'implementation_status'));
        self::assertSame(2, Rules::summary($medium, '2026-01-01')['done']);

        // Passage en catégorie ALTA : R2 et R3 deviennent exigés, la mesure n'est plus comptée.
        $high = Rules::inCatalog($rows, 'MMMMA');
        self::assertSame('in_progress', $high[1]['implementation_status']);
        self::assertSame('implemented', $high[1]['recorded_status']);
        self::assertSame([['R2'], ['R3']], $high[1]['missing']);
        self::assertSame(1, Rules::summary($high, '2026-01-01')['done']);

        // Mesure compensatoire décrite (article 28.3) : comptée.
        $rows[0]['compensation'] = 'Medida ficticia.';
        self::assertSame(2, Rules::summary(Rules::inCatalog($rows, 'MMMMA'), '2026-01-01')['done']);
        self::assertSame([], Rules::inCatalog($rows, ''));
    }

    public function testTitlesAreWrittenInThreeLanguages(): void
    {
        foreach (Catalog::measures() as $code => $measure) {
            self::assertMatchesRegularExpression('/^[345](\.\d+){1,2}$/', $measure['section'], $code);
            self::assertCount(3, array_unique(array_filter([$measure['fr'], $measure['en'], $measure['es']])), $code);
            self::assertArrayHasKey(Catalog::groupOf($code), Catalog::GROUPS);
        }
        self::assertSame('4.2.1', Catalog::section('op.acc.1'));
        self::assertNotSame(Catalog::title('org.1', 'es'), Catalog::title('org.1', 'fr'));
        self::assertSame(Catalog::title('org.1', 'en'), Catalog::title('org.1', 'pl'), 'Repli sur l\'anglais.');
        self::assertSame('', Catalog::title('xx.1'));
        self::assertSame('', Catalog::groupTitle('xx'));
        self::assertSame('', Catalog::familyTitle('xx'));
    }

    public function testMappingsPointToExistingReferences(): void
    {
        $annexA = array_map('strval', array_keys(ControlCatalogDefaults::CONTROLS));
        foreach (Catalog::measures() as $code => $measure) {
            self::assertNotSame([], $measure['annex_a'], $code);
            self::assertSame([], array_diff($measure['annex_a'], $annexA), $code);
            self::assertSame(array_unique($measure['annex_a']), $measure['annex_a'], $code);
            self::assertNotSame([], $measure['nis2'], $code);
            self::assertSame([], array_diff($measure['nis2'], array_keys(Nis2CatalogDefaults::REQUIREMENTS)), $code);
        }
        self::assertContains('mp.info.6', Catalog::measuresForControl('A.8.13'));
        self::assertSame([], Catalog::measuresForControl('A.0.0'));
        self::assertSame(['21.2.c'], array_keys(Catalog::nis2For('mp.info.6')));

        $national = Catalog::nationalFor('mp.info.6');
        self::assertSame(
            [FrameworkSelection::DL125_PT, FrameworkSelection::ACN_IT, FrameworkSelection::RECYF],
            array_keys($national)
        );
        foreach ($national as $framework => $references) {
            self::assertNotSame([], $references, $framework);
        }
        self::assertSame(Catalog::codes(), FrameworkCodes::codes(FrameworkSelection::ENS_ES));
    }

    public function testFrameworkIsOptional(): void
    {
        self::assertContains(FrameworkSelection::ENS_ES, FrameworkSelection::OPTIONAL);
    }

    public function testRegisterIsCompletedAndInherited(): void
    {
        self::assertCount(72, Rules::missingCodes(['org.1']));
        self::assertSame([], Rules::missingCodes(Catalog::codes()));
        self::assertSame(3, Rules::registerEntity([7, 3, 0], [3 => 'BBBBB', 0 => 'AAAAA']));
        self::assertNull(Rules::registerEntity([7], [7 => 'bogus']));
    }
}
