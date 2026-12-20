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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Compat\Csrf;
use GlpiPlugin\Grcmanager\Compat\GlpiVersion;

/**
 * Issue #1668 : jeton CSRF des formulaires du plugin. GLPI 11 vérifie toujours le jeton (il doit
 * être non vide) ; GLPI 12 n'en utilise plus et Session::getNewCSRFToken() y est déprécié : l'aide
 * ne doit alors déclencher aucun avertissement de dépréciation.
 */
final class CsrfTokenTest extends GrcmanagerIntegrationTestCase
{
    public function testTokenMatchesTheGlpiVersionWithoutDeprecation(): void
    {
        $deprecations = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$deprecations): bool {
            $deprecations[] = $errstr;

            return true;
        }, E_USER_DEPRECATED | E_DEPRECATED);
        try {
            $token = Csrf::token();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
        if (GlpiVersion::isAtLeast12()) {
            $this->assertSame('', $token);
        } else {
            // GLPI 11 : jeton réel (64 caractères hexadécimaux), celui que le cœur vérifie.
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        }
    }
}
