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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Evidence;

use GlpiPlugin\Grcmanager\Services\Evidence\DocumentStateRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Issue #2056 : fichier, lien web ou document absent. */
final class DocumentStateRulesTest extends TestCase
{
    public function testTheFileComesBeforeTheLink(): void
    {
        self::assertSame(Rules::FILE, Rules::state(true, ''));
        self::assertSame(Rules::FILE, Rules::state(true, 'https://exemple.test/a'));
        self::assertSame(Rules::LINK, Rules::state(false, 'https://exemple.test/a'));
        self::assertSame(Rules::MISSING, Rules::state(false, ''));
        self::assertSame(Rules::MISSING, Rules::state(false, 'javascript:alert(1)'));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function links(): array
    {
        return [
            'https'                => ['https://Exemple.test/a?b=1#c', 'https://Exemple.test/a?b=1#c', 'exemple.test'],
            'http et espaces'      => ['  http://exemple.test ', 'http://exemple.test', 'exemple.test'],
            'compte avant l’hôte'  => ['https://banque.test@autre.test/', 'https://banque.test@autre.test/', 'autre.test'],
            'chemin accentué'      => ['https://exemple.test/sécurité', 'https://exemple.test/sécurité', 'exemple.test'],
            'vide'                 => ['', '', ''],
            'sans protocole'       => ['www.exemple.test', '', ''],
            'javascript'           => ['javascript:alert(1)', '', ''],
            'data'                 => ['data:text/html,x', '', ''],
            'ftp'                  => ['ftp://exemple.test/a', '', ''],
            'sens d’écriture'      => ["https://exemple.test/\u{202E}cod", '', ''],
            'retour à la ligne'    => ["https://exemple.test/a\r\nX-Entete: 1", '', ''],
            'octets non valides'   => ["https://exemple.test/\xff", '', ''],
        ];
    }

    #[DataProvider('links')]
    public function testOnlyHttpLinksAreKept(string $link, string $expected, string $host): void
    {
        self::assertSame($expected, Rules::webLink($link));
        self::assertSame($host, Rules::host($link));
    }

    public function testAPathNeverClimbsTheTree(): void
    {
        self::assertSame('PDF/ab/c.pdf', Rules::relativePath('PDF/ab/c.pdf'));
        self::assertSame('', Rules::relativePath('../config/glpicrypt.key'));
        self::assertSame('', Rules::relativePath(''));
    }
}
