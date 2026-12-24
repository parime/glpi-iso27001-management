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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Control;

use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudQualificationRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1813 : état de la qualification SecNumCloud d'un fournisseur et échéance de l'alerte.
 */
final class SecNumCloudQualificationRulesTest extends TestCase
{
    public function testDatesAreNormalised(): void
    {
        self::assertSame('2027-03-31', Rules::normalizeDate('2027-03-31'));
        self::assertSame('2027-03-31', Rules::normalizeDate('2027-03-31 00:00:00'));
        self::assertNull(Rules::normalizeDate('2027-02-30'));
        self::assertNull(Rules::normalizeDate('31/03/2027'));
        self::assertNull(Rules::normalizeDate(''));
        self::assertNull(Rules::normalizeDate(null));
        self::assertNull(Rules::normalizeDate(['2027-03-31']));
    }

    public function testStates(): void
    {
        $today = '2027-01-01';
        self::assertSame(Rules::STATE_NONE, Rules::state(false, '2030-01-01', $today));
        self::assertSame(Rules::STATE_NO_END, Rules::state(true, null, $today));
        self::assertSame(Rules::STATE_NO_END, Rules::state(true, 'demain', $today));
        self::assertSame(Rules::STATE_EXPIRED, Rules::state(true, '2026-12-31', $today));
        self::assertSame(Rules::STATE_EXPIRING, Rules::state(true, '2027-01-01', $today), 'Fin le jour même.');
        self::assertSame(Rules::STATE_EXPIRING, Rules::state(true, '2027-04-01', $today), 'Dans 90 jours.');
        self::assertSame(Rules::STATE_VALID, Rules::state(true, '2027-04-02', $today), 'Dans 91 jours.');
        self::assertSame(Rules::STATE_EXPIRING, Rules::state(true, '2027-01-20', $today, 30));
    }

    public function testAlertWindow(): void
    {
        self::assertTrue(Rules::alertDue(Rules::STATE_EXPIRING));
        self::assertTrue(Rules::alertDue(Rules::STATE_EXPIRED));
        self::assertFalse(Rules::alertDue(Rules::STATE_VALID));
        self::assertFalse(Rules::alertDue(Rules::STATE_NO_END));
        self::assertFalse(Rules::alertDue(Rules::STATE_NONE));
        self::assertSame('2027-04-01', Rules::alertLimit('2027-01-01'));
        self::assertSame(30, Rules::daysLeft('2027-01-31', '2027-01-01'));
        self::assertSame(-1, Rules::daysLeft('2026-12-31', '2027-01-01'));
    }
}
