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

namespace GlpiPlugin\Grcmanager\Tests\Services\Security;

use GlpiPlugin\Grcmanager\Services\Security\SecureRandom;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1498 (Sonar php:S2245) : suffixes HTML et préfixes de fichiers temporaires tirés du
 * générateur cryptographique.
 */
final class SecureRandomTest extends TestCase
{
    public function testDomSuffixStaysInTheRangeOfMtRand(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $suffix = SecureRandom::domSuffix();
            $this->assertGreaterThanOrEqual(1, $suffix);
            $this->assertLessThanOrEqual(mt_getrandmax(), $suffix);
        }
    }

    public function testDomSuffixVaries(): void
    {
        $values = [];
        for ($i = 0; $i < 50; $i++) {
            $values[SecureRandom::domSuffix()] = true;
        }
        // 50 tirages sur 2^31 : une collision unique est déjà très improbable, 10 impossibles.
        $this->assertGreaterThan(40, count($values));
    }

    public function testUploadPrefixIsHexadecimalAndOfFixedLength(): void
    {
        $prefix = SecureRandom::uploadPrefix();
        $this->assertSame(SecureRandom::UPLOAD_PREFIX_BYTES * 2, strlen($prefix));
        $this->assertMatchesRegularExpression('/^[0-9a-f]+$/', $prefix);
    }

    public function testUploadPrefixIsSafeInAFileName(): void
    {
        $prefix = SecureRandom::uploadPrefix();
        $this->assertSame($prefix, basename($prefix));
        $this->assertStringNotContainsString('.', $prefix);
    }

    public function testUploadPrefixesAreUnique(): void
    {
        $prefixes = [];
        for ($i = 0; $i < 100; $i++) {
            $prefixes[SecureRandom::uploadPrefix()] = true;
        }
        $this->assertCount(100, $prefixes);
    }
}
