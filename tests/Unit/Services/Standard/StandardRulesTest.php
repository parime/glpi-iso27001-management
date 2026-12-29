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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Standard;

use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1531 : règles du réglage « Normes actives » (clés connues, ordre, au moins une norme).
 */
final class StandardRulesTest extends TestCase
{
    public function testKnownStandards(): void
    {
        self::assertSame(
            [
                'iso27001', 'iso9001', 'iso14001', 'iso50001', 'iso45001', 'iso37301', 'iso37001', 'tapa', 'gdpr',
                'sapin2',
            ],
            StandardRules::KNOWN
        );
        self::assertTrue(StandardRules::isKnown('iso9001'));
        self::assertFalse(StandardRules::isKnown('ISO9001'));
        self::assertFalse(StandardRules::isKnown(''));
    }

    public function testNormalizeKeepsKnownKeysInTheirOrderWithoutDuplicates(): void
    {
        self::assertSame(['iso27001', 'gdpr'], StandardRules::normalize(['gdpr', 'unknown', ' iso27001 ', 'gdpr']));
        self::assertSame(['iso9001'], StandardRules::normalize('["iso9001"]'));
        self::assertSame([], StandardRules::normalize('not json'));
        self::assertSame([], StandardRules::normalize(null));
        self::assertSame([], StandardRules::normalize([['iso27001'], 12]));
        self::assertSame([], StandardRules::normalize([]));
    }

    public function testDefaultsKeepWhatIsUsedToday(): void
    {
        self::assertSame(['iso27001'], StandardRules::defaults(false));
        self::assertSame(['iso27001', 'gdpr'], StandardRules::defaults(true));
    }

    public function testEffectiveAlwaysKeepsAtLeastOneStandard(): void
    {
        self::assertSame(['iso9001'], StandardRules::effective('["iso9001"]', ['iso27001']));
        self::assertSame(['iso27001'], StandardRules::effective('[]', ['iso27001']));
        self::assertSame(['iso27001', 'gdpr'], StandardRules::effective(null, ['iso27001', 'gdpr']));
    }

    public function testEncodeStoresTheNormalizedList(): void
    {
        self::assertSame('["iso27001","tapa"]', StandardRules::encode(['tapa', 'iso27001', 'other']));
        self::assertSame(['iso27001', 'tapa'], StandardRules::normalize(StandardRules::encode(['tapa', 'iso27001'])));
    }
}
