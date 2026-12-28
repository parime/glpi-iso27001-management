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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Compat;

use GlpiPlugin\Grcmanager\Compat\ReAuthentication;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1907 : ressaisie du mot de passe de GLPI 12, sans effet sous GLPI 11.
 */
final class ReAuthenticationTest extends TestCase
{
    public function testNothingIsAskedWhenGlpiHasNoReauthentication(): void
    {
        $glpi11 = new class {
        };
        self::assertFalse(ReAuthentication::isNeeded($glpi11::class));
        ReAuthentication::check($glpi11::class);
    }

    public function testTheMethodsOfGlpiAreUsedWhenTheyExist(): void
    {
        $glpi12 = new class {
            public static int $checks = 0;

            public static bool $needed = true;

            public static function isUserReauthenticationNeeded(): bool
            {
                return self::$needed;
            }

            public static function checkReAuthenticationOrRedirect(): true
            {
                self::$checks++;

                return true;
            }
        };
        self::assertTrue(ReAuthentication::isNeeded($glpi12::class));
        ReAuthentication::check($glpi12::class);
        self::assertSame(1, $glpi12::$checks);
        $glpi12::$needed = false;
        self::assertFalse(ReAuthentication::isNeeded($glpi12::class));
    }
}
