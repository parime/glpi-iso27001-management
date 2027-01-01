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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Input;

use GlpiPlugin\Grcmanager\Services\Input\ColumnLimits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ColumnLimitsTest extends TestCase
{
    public function testTextLength(): void
    {
        $this->assertSame(255, ColumnLimits::textLength('varchar(255)'));
        $this->assertSame(2, ColumnLimits::textLength('char(2)'));
        $this->assertNull(ColumnLimits::textLength('text'));
        $this->assertNull(ColumnLimits::textLength('int(10) unsigned'));
    }

    #[DataProvider('values')]
    public function testFits(bool $expected, string $type, string $value): void
    {
        $this->assertSame($expected, ColumnLimits::fits($type, $value));
    }

    public function testLastTimestampDependsOnTheServer(): void
    {
        $value = '2099-01-01 08:00:00';
        $this->assertTrue(ColumnLimits::fits('timestamp', $value, '11.8.2-MariaDB-ubu2404'));
        $this->assertFalse(ColumnLimits::fits('timestamp', $value, '10.11.6-MariaDB'));
        $this->assertFalse(ColumnLimits::fits('timestamp', $value, '12.0.1'));
        $this->assertFalse(ColumnLimits::fits('timestamp', '2106-03-01 08:00:00', '11.8.2-MariaDB'));
    }

    /** @return iterable<array{bool, string, string}> */
    public static function values(): iterable
    {
        yield [true, 'int unsigned', '4294967295'];
        yield [false, 'int unsigned', '4294967296'];
        yield [false, 'int(10) unsigned', '-1'];
        yield [true, 'int', '-2147483648'];
        yield [false, 'int', '2147483648'];
        yield [true, 'tinyint', '127'];
        yield [false, 'tinyint', '128'];
        yield [true, 'int', ''];
        yield [true, 'int', 'NULL'];
        yield [true, 'int', 'abc'];
        yield [true, 'decimal(5,2)', '999,99'];
        yield [false, 'decimal(5,2)', '999.999'];
        yield [false, 'decimal(5,2)', '1000'];
        yield [true, 'decimal(5,2)', 'douze'];
        yield [true, 'date', '2027-02-28'];
        yield [false, 'date', '2027-02-30'];
        yield [false, 'date', '20277-01-01'];
        yield [true, 'date', '2050-01-01'];
        yield [false, 'timestamp', '2050-01-01 10:00:00'];
        yield [true, 'timestamp', '2030-01-01 10:00:00'];
        yield [true, 'date', 'demain'];
        yield [true, 'text', str_repeat('a', 9000)];
    }
}
