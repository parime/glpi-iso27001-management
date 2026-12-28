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

use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Rules;
use PHPUnit\Framework\TestCase;

/** Issue #1876 : règles du registre ISO/IEC 27036 et des étapes suivies pour un fournisseur. */
final class Iso27036RulesTest extends TestCase
{
    private const TODAY = '2026-03-01';

    public function testRegisterOfAnEntity(): void
    {
        self::assertSame('followed', Iso27036Rules::normalizeCategory('followed'));
        foreach (['', 'bogus', null, 1, ['followed']] as $value) {
            self::assertSame('', Iso27036Rules::normalizeCategory($value));
        }
        $rows = [['code' => '2-7.1'], ['code' => 'bogus'], ['code' => '2-6.1.1']];
        self::assertSame(['2-6.1.1', '2-7.1'], array_column(Iso27036Rules::inCatalog($rows, 'followed'), 'code'));
        self::assertSame([], Iso27036Rules::inCatalog($rows, ''));

        self::assertSame(3, Iso27036Rules::registerEntity([3, 2, 0], [3 => 'followed', 0 => 'followed']));
        self::assertSame(0, Iso27036Rules::registerEntity([3, 2, 0], [0 => 'followed', 9 => 'followed']));
        self::assertNull(Iso27036Rules::registerEntity([3, 2, 0], [2 => 'bogus']));

        $summary = Iso27036Rules::summary([
            ['applicability' => 'yes', 'implementation_status' => 'implemented', 'users_id' => 2],
            ['applicability' => 'no', 'implementation_status' => 'not_started'],
        ], self::TODAY);
        self::assertSame([2, 1, 1], [$summary['total'], $summary['applicable'], $summary['done']]);
    }

    public function testSubmittedStepsAreCleaned(): void
    {
        $steps = Iso27036Rules::submitted(
            [
                '2-7.1' => 'met', '2-7.2' => 'bogus', '2-7.5' => 'na', '2-7.4' => ['met'],
                '2-6.1.1' => 'met', 'x' => 'met',
            ],
            ['2-7.1' => '  xyz-1  ', '2-7.2' => ['tableau'], '2-7.3' => 'sans état']
        );
        self::assertSame(['2-7.1', '2-7.2', '2-7.4', '2-7.5'], array_keys($steps));
        self::assertSame(['state' => 'met', 'comment' => 'xyz-1'], $steps['2-7.1']);
        self::assertSame(['state' => '', 'comment' => ''], $steps['2-7.2']);
        self::assertSame('', $steps['2-7.4']['state']);
        self::assertSame(['2-7.5'], Iso27036Rules::unjustified($steps));
        self::assertSame([], Iso27036Rules::unjustified(['2-7.5' => ['state' => 'na', 'comment' => 'Raison']]));
    }

    public function testProgressLeavesOutStepsWithoutObject(): void
    {
        self::assertSame(['met' => 0, 'applicable' => 5], Iso27036Rules::progress([]));
        self::assertSame(
            ['met' => 1, 'applicable' => 4],
            Iso27036Rules::progress(['2-7.1' => 'met', '2-7.2' => 'partial', '2-7.5' => 'na', '2-6.1.1' => 'met'])
        );
    }

    public function testCurrentContracts(): void
    {
        $contracts = [
            ['id' => 1, 'begin_date' => '2025-01-01', 'duration' => 12, 'renewal' => 0],
            ['id' => 2, 'begin_date' => '2025-01-01', 'duration' => 12, 'renewal' => 1],
            ['id' => 3, 'begin_date' => '2025-06-01', 'duration' => 12, 'renewal' => 2],
            ['id' => 4, 'begin_date' => '2025-04-01', 'duration' => 12, 'renewal' => 0],
            ['id' => 5, 'begin_date' => null, 'duration' => 0],
        ];
        self::assertSame(
            ['ids' => [2, 3, 4, 5], 'end' => '2026-04-01'],
            Iso27036Rules::currentContracts($contracts, self::TODAY)
        );
        self::assertSame(['ids' => [], 'end' => null], Iso27036Rules::currentContracts([], self::TODAY));
    }

    /**
     * @param array<string, mixed> $facts
     * @return array<string, list<string>> étape => « clé:couleur »
     */
    private static function keys(array $facts): array
    {
        return array_map(
            static fn (array $signals): array => array_map(
                static fn (array $signal): string => $signal['key'] . ':' . $signal['color'],
                $signals
            ),
            Iso27036Rules::signals($facts, self::TODAY)
        );
    }

    public function testNothingRecorded(): void
    {
        self::assertSame([
            '2-7.1' => ['no_risk:yellow'],
            '2-7.2' => ['no_evaluation:yellow'],
            // Contrats et plan de sortie illisibles (droit) : rien n'en est dit.
            '2-7.3' => [],
            '2-7.4' => ['no_review:yellow'],
            '2-7.5' => [],
        ], self::keys([]));
        $empty = self::keys(['tier' => '', 'certifications' => 0, 'contracts' => 0, 'exit_plan' => false]);
        self::assertSame(['no_risk:yellow', 'no_tier:yellow'], $empty['2-7.1']);
        self::assertSame(['no_evaluation:yellow', 'certifications:secondary'], $empty['2-7.2']);
        self::assertSame(['no_contract:yellow'], $empty['2-7.3']);
        self::assertSame(['no_exit_plan:yellow'], $empty['2-7.5']);
    }

    public function testRecordedFacts(): void
    {
        $facts = [
            'risks' => 2, 'tier' => 'high', 'evaluation' => '2026-01-10', 'certifications' => 1,
            'contracts' => 1, 'contract_end' => '2026-05-30', 'review' => '2026-06-01', 'exit_plan' => true,
        ];
        self::assertSame([
            '2-7.1' => ['risks:green', 'tier:blue'],
            '2-7.2' => ['evaluation:green', 'certifications:green'],
            '2-7.3' => ['contracts:green'],
            '2-7.4' => ['review:green'],
            '2-7.5' => ['exit_plan:green', 'contract_end:yellow'],
        ], self::keys($facts));
        self::assertSame('2', Iso27036Rules::signals($facts, self::TODAY)['2-7.1'][0]['value']);

        // 90 jours après le 1er mars : 30 mai. Le lendemain, la fin n'est plus annoncée comme proche.
        self::assertSame(['contract_end:blue'], self::keys(['contract_end' => '2026-05-31'])['2-7.5']);
        self::assertSame(['review:green'], self::keys(['review' => self::TODAY])['2-7.4']);
        self::assertSame(['review_overdue:red'], self::keys(['review' => '2026-02-28'])['2-7.4']);
    }
}
