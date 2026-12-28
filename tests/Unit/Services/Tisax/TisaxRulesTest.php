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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Tisax;

use GlpiPlugin\Grcmanager\Services\Tisax\TisaxRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #1870 : règles du registre TISAX / VDA ISA. */
final class TisaxRulesTest extends TestCase
{
    public function testPerimeterIsNormalised(): void
    {
        $this->assertSame('al2+info+proto', Rules::perimeter('al2', ['proto', 'info', 'bogus']));
        $this->assertSame('al3+proto', Rules::perimeter('al3', ['proto']), 'Prototypes seuls : possible.');
        $this->assertSame('al2+info+data', Rules::perimeter('al2', ['data']), 'Données : jamais isolées.');
        $this->assertSame('', Rules::perimeter('al4', ['info']));
        $this->assertSame('', Rules::perimeter(['al2'], ['info']));
        $this->assertSame('', Rules::perimeter('al2', []));
        $this->assertSame('al3+info+proto+data', Rules::normalizeCategory('al3+data+proto'));
        $this->assertLessThanOrEqual(32, strlen('al3+info+proto+data'), 'Tient dans la colonne.');
        $this->assertSame('', Rules::normalizeCategory(null));
        $this->assertSame('al3', Rules::levelOf('al3+proto'));
        $this->assertSame(['info', 'data'], Rules::modulesOf('al2+data'));
        $this->assertSame([], Rules::modulesOf(''));
    }

    public function testExtraRequirementsDependOnTheAssessmentLevel(): void
    {
        $this->assertSame([], Rules::extraNeeds('1.6.2', 'al1'));
        $this->assertSame(['high'], Rules::extraNeeds('1.6.2', 'al2'));
        $this->assertSame(['high', 'very_high'], Rules::extraNeeds('1.6.2', 'al3'));
        $this->assertSame([], Rules::extraNeeds('1.3.4', 'al2'), 'Seulement très élevé.');
        $this->assertSame([], Rules::extraNeeds('1.1.1', 'al3'));
    }

    public function testAnswersAreNormalised(): void
    {
        $this->assertSame(0, Rules::normalizeMaturity('0'));
        $this->assertSame(5, Rules::normalizeMaturity(5));
        foreach (['', null, '6', '-2', 'x', '2.5', ['3']] as $value) {
            $this->assertSame(Rules::NOT_ASSESSED, Rules::normalizeMaturity($value));
        }
        $this->assertSame('ok', Rules::normalizeAnswer('ok'));
        $this->assertSame('', Rules::normalizeAnswer('yes'));
        $this->assertSame('yes', Rules::normalizeApplicability('partial'));
        $this->assertTrue(Rules::isJustificationMissing(['applicability' => 'no', 'justification' => ' ']));
        $this->assertFalse(Rules::isJustificationMissing(['applicability' => 'yes']));
    }

    public function testStatusIsDeducedFromTheAnswer(): void
    {
        $status = static fn (string $code, int $maturity, string $answer = ''): string
            => Rules::implementationStatus(['code' => $code, 'maturity' => $maturity, 'answer' => $answer]);
        $this->assertSame('not_started', $status('1.1.1', -1));
        $this->assertSame('not_started', $status('1.1.1', 0));
        $this->assertSame('in_progress', $status('1.1.1', 2));
        $this->assertSame('implemented', $status('1.1.1', 3));
        $this->assertSame('implemented', $status('9.1.1', -1, 'ok'));
        // Une maturité forgée sur une question « conforme ou non » ne compte pas.
        $this->assertSame('not_started', $status('9.1.1', 5, 'not_ok'));
    }

    public function testScoreIsCutBackToTheTarget(): void
    {
        $row = static fn (string $code, int $maturity, array $more = []): array
            => $more + ['code' => $code, 'maturity' => $maturity, 'answer' => '', 'applicability' => 'yes'];
        $summary = Rules::summary([
            $row('1.1.1', 5, ['users_id' => 4]),
            $row('1.2.1', 1, ['due_date' => '2020-01-01']),
            $row('1.2.2', -1),
            $row('1.2.3', 0, ['applicability' => 'no', 'justification' => 'x', 'due_date' => '2020-01-01']),
            $row('9.1.1', -1, ['answer' => 'ok']),
        ], '2026-01-01');
        // (min(5, 3) + 1) / 2 : ni la question non évaluée, ni la non applicable, ni les données.
        $this->assertSame(2.0, $summary['score']);
        $this->assertSame(
            ['total' => 5, 'applicable' => 4, 'not_applicable' => 1, 'assessed' => 3, 'reached' => 2,
                'rate' => 50.0, 'score' => 2.0, 'overdue' => 1, 'unassigned' => 3],
            $summary
        );
        $this->assertNull(Rules::summary([], '2026-01-01')['rate']);
    }

    public function testRegisterFollowsTheSelectedModulesAndTheClosestEntity(): void
    {
        $rows = [['code' => '9.1.1'], ['code' => '8.1.10'], ['code' => '8.1.2'], ['code' => '1.1.1'], ['code' => 'x']];
        $this->assertSame(['8.1.2', '8.1.10'], array_column(Rules::inCatalog($rows, 'al3+proto'), 'code'));
        $this->assertSame(['1.1.1', '9.1.1'], array_column(Rules::inCatalog($rows, 'al2+data'), 'code'));
        $this->assertSame([], Rules::inCatalog($rows, ''));
        $this->assertCount(77, Rules::missingCodes([]));
        $this->assertNotContains('1.1.1', Rules::missingCodes(['1.1.1']));
        $this->assertSame(2, Rules::registerEntity([5, 2, 0], [0 => 'al2+info', 2 => 'al3+proto', 5 => 'x']));
        $this->assertNull(Rules::registerEntity([5], []));
    }
}
