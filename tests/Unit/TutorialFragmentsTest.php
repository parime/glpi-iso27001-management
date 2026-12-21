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

namespace GlpiPlugin\Grcmanager\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Chapitres du tutoriel (docs/tutorial/{fr,en}/NNNN-*.md) : un numéro par chapitre, sinon l'ordre
 * des chapitres de même numéro dépend de leur nom. Même règle que tools/build_tutorial.py --check.
 */
final class TutorialFragmentsTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function languages(): array
    {
        return ['fr' => ['fr'], 'en' => ['en']];
    }

    #[DataProvider('languages')]
    public function testEachChapterHasItsOwnNumber(string $lang): void
    {
        $folder = dirname(__DIR__, 2) . '/docs/tutorial/' . $lang;
        $files = glob($folder . '/[0-9][0-9][0-9][0-9]-*.md') ?: [];
        $this->assertNotSame([], $files);

        $byNumber = [];
        foreach ($files as $file) {
            $byNumber[substr(basename($file), 0, 4)][] = basename($file);
        }
        $duplicates = array_filter($byNumber, static fn (array $names): bool => count($names) > 1);

        $this->assertSame([], $duplicates, 'Deux chapitres du tutoriel portent le même numéro.');
    }
}
