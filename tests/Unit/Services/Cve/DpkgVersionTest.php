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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\DpkgVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1338 : ordre des versions Debian, d'après la politique Debian, section 5.6.12
 * (https://www.debian.org/doc/debian-policy/ch-controlfields.html#version), et les exemples
 * documentés de dpkg (« ~ » avant tout, même la fin de la chaîne).
 */
final class DpkgVersionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function orderedPairs(): iterable
    {
        // Exemple de la politique : « 1.0~rc1 » vient avant « 1.0 ».
        yield 'tilde avant la fin' => ['1.0~rc1', '1.0', -1];
        yield 'tilde avant tout' => ['1.0~~', '1.0~~a', -1];
        yield 'tilde puis tilde' => ['1.0~~a', '1.0~', -1];
        yield 'rétroportage avant la version suivante' => ['3.0.15-1~deb12u1', '3.0.15-1', -1];
        yield 'rétroportage après la version précédente' => ['3.0.15-1~deb12u1', '3.0.14-1', 1];
        yield 'mise à jour de sécurité' => ['3.0.11-1~deb12u2', '3.0.11-1~deb12u1', 1];
        yield 'plus après la révision' => ['2.36-9+deb12u7', '2.36-9', 1];
        yield 'nombres comparés comme des nombres' => ['1.10', '1.9', 1];
        yield 'zéros en tête ignorés' => ['1.010', '1.10', 0];
        yield 'époque prioritaire' => ['1:1.0', '2.0', 1];
        yield 'époque nulle explicite' => ['0:1.0-1', '1.0-1', 0];
        yield 'révision absente égale à 0' => ['1.0', '1.0-0', 0];
        yield 'lettres avant les autres caractères' => ['1.0a', '1.0+', -1];
        yield 'fin de chaîne avant une lettre' => ['1.0', '1.0a', -1];
        yield 'ubuntu' => ['3.0.2-0ubuntu1.18', '3.0.2-0ubuntu1.10', 1];
        yield 'tiret dans la version amont' => ['1.2-3-4', '1.2-3-3', 1];
        yield 'égales' => ['7.88.1-10+deb12u8', '7.88.1-10+deb12u8', 0];
    }

    #[DataProvider('orderedPairs')]
    public function testCompareFollowsDpkgOrder(string $a, string $b, int $expected): void
    {
        $this->assertSame($expected, $this->sign(DpkgVersion::compare($a, $b)));
        $this->assertSame(-$expected, $this->sign(DpkgVersion::compare($b, $a)));
    }

    public function testParseSplitsEpochUpstreamAndRevision(): void
    {
        $this->assertSame(
            ['epoch' => 1, 'upstream' => '2.3.4', 'revision' => '1~deb12u1'],
            DpkgVersion::parse('1:2.3.4-1~deb12u1')
        );
        $this->assertSame(['epoch' => 0, 'upstream' => '1.0', 'revision' => '0'], DpkgVersion::parse('1.0'));
        $this->assertSame('2.3.4', DpkgVersion::upstream('1:2.3.4-1~deb12u1'));
    }

    public function testInvalidVersionsAreNeverCompared(): void
    {
        foreach (['', 'abc', 'x:1.0', '1.0-', '1.0-a b', '1.0:2', 'version inconnue'] as $invalid) {
            $this->assertNull(DpkgVersion::compare($invalid, '1.0'), $invalid);
            $this->assertFalse(DpkgVersion::isValid($invalid), $invalid);
        }
        // Un deux-points n'est permis dans la version amont qu'avec une époque.
        $this->assertTrue(DpkgVersion::isValid('1:2:3-1'));
        $this->assertSame('2:3', DpkgVersion::upstream('1:2:3-1'));
    }

    private function sign(?int $value): ?int
    {
        return $value === null ? null : ($value <=> 0);
    }
}
