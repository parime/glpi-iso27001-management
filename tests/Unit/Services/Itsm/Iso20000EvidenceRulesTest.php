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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Itsm;

use GlpiPlugin\Grcmanager\Services\Itsm\Iso20000EvidenceRules;
use PHPUnit\Framework\TestCase;

/** Issue #1810 : règles des preuves ISO/IEC 20000-1 tirées de GLPI. */
final class Iso20000EvidenceRulesTest extends TestCase
{
    public function testPeriodIsLimitedToTheOfferedValues(): void
    {
        self::assertSame(1, Iso20000EvidenceRules::period('1'));
        self::assertSame(12, Iso20000EvidenceRules::period(12));
        self::assertSame(Iso20000EvidenceRules::DEFAULT_PERIOD, Iso20000EvidenceRules::period('7'));
        self::assertSame(Iso20000EvidenceRules::DEFAULT_PERIOD, Iso20000EvidenceRules::period(null));
        self::assertSame(Iso20000EvidenceRules::DEFAULT_PERIOD, Iso20000EvidenceRules::period(['3']));
        self::assertSame(Iso20000EvidenceRules::DEFAULT_PERIOD, Iso20000EvidenceRules::period('3 OR 1=1'));
    }

    public function testRelativeDateAndPeriodStart(): void
    {
        self::assertSame('-3MONTH', Iso20000EvidenceRules::relativeDate(3));
        $now = (int) strtotime('2026-05-20 10:00:00');
        self::assertSame('2026-02-20 10:00:00', Iso20000EvidenceRules::periodStart(3, $now));
        self::assertSame('2025-05-20 10:00:00', Iso20000EvidenceRules::periodStart(12, $now));
    }

    public function testRateAndLevel(): void
    {
        self::assertNull(Iso20000EvidenceRules::rate(0, 0));
        self::assertSame(50, Iso20000EvidenceRules::rate(1, 2));
        self::assertSame(67, Iso20000EvidenceRules::rate(2, 3));
        self::assertSame(100, Iso20000EvidenceRules::rate(5, 3), 'Jamais plus de 100 %.');
        self::assertSame('secondary', Iso20000EvidenceRules::level(null));
        self::assertSame('success', Iso20000EvidenceRules::level(90));
        self::assertSame('warning', Iso20000EvidenceRules::level(70));
        self::assertSame('danger', Iso20000EvidenceRules::level(69));
    }

    public function testSearchUrlResetsAndChainsTheCriteria(): void
    {
        $url = Iso20000EvidenceRules::searchUrl('/front/ticket.php', [[14, 'equals', 1], [15, 'morethan', '-3MONTH']]);
        self::assertStringStartsWith('/front/ticket.php?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('reset', $query['reset']);
        self::assertSame(
            [
                ['link' => 'AND', 'field' => '14', 'searchtype' => 'equals', 'value' => '1'],
                ['link' => 'AND', 'field' => '15', 'searchtype' => 'morethan', 'value' => '-3MONTH'],
            ],
            $query['criteria']
        );
        self::assertStringContainsString('/x.php?a=1&reset=', Iso20000EvidenceRules::searchUrl('/x.php?a=1', []));
    }
}
