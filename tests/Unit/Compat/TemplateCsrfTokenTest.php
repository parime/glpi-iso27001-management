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

namespace GlpiPlugin\Grcmanager\Tests\Compat;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Issue #1674 : la fonction Twig csrf_token() de GLPI appelle Session::getNewCSRFToken(), déprécié
 * sous GLPI 12 (avertissement à chaque affichage). Les gabarits du plugin passent tous par
 * Compat\Csrf::token(), qui renvoie le vrai jeton sous GLPI 11 et "" sans appel sous GLPI 12.
 */
final class TemplateCsrfTokenTest extends TestCase
{
    private const HELPER = "call('GlpiPlugin\\\\Grcmanager\\\\Compat\\\\Csrf::token')";

    /**
     * @return list<string>
     */
    private static function templates(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/templates', RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.twig')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    public function testNoTemplateUsesTheCoreCsrfTokenFunction(): void
    {
        $found = [];
        foreach (self::templates() as $file) {
            foreach (file($file) ?: [] as $number => $line) {
                if (preg_match('/(?<![\w.$])csrf_token\s*\(/', $line) === 1) {
                    $found[] = basename($file) . ':' . ($number + 1);
                }
            }
        }

        self::assertSame(
            [],
            $found,
            'Use {{ ' . self::HELPER . ' }} instead of csrf_token() (deprecated on GLPI 12).'
        );
    }

    public function testTemplatesUseThePluginHelper(): void
    {
        $count = 0;
        foreach (self::templates() as $file) {
            $count += substr_count((string) file_get_contents($file), '{{ ' . self::HELPER . ' }}');
        }

        self::assertGreaterThan(0, $count);
    }

    public function testHelperIsCallableFromTwig(): void
    {
        self::assertTrue(is_callable('GlpiPlugin\\Grcmanager\\Compat\\Csrf::token'));
    }
}
