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

namespace GlpiPlugin\Grcmanager\Tests\Services\Oscal;

use GlpiPlugin\Grcmanager\Services\Oscal\OscalParameterText;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1873 : insertions « {{ insert: param, id }} » des textes OSCAL. Données fictives.
 */
final class OscalParameterTextTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $params
     */
    private static function texts(array $params): OscalParameterText
    {
        $catalog = json_decode((string) json_encode(['groups' => [['controls' => [['params' => $params]]]]]));
        self::assertInstanceOf(\stdClass::class, $catalog);

        return new OscalParameterText($catalog);
    }

    private static function insert(string $id): string
    {
        return '{{ insert: param, ' . $id . ' }}';
    }

    public function testValueThenChoicesThenLabelThenIdentifier(): void
    {
        $texts = self::texts([
            ['id' => 'one', 'label' => 'period', 'values' => ['30 days']],
            ['id' => 'several', 'values' => ['alpha', 'beta']],
            ['id' => 'label', 'label' => 'zeta period'],
            ['id' => 'single', 'select' => ['choice' => ['x', 'y']]],
            ['id' => 'multiple', 'label' => 'pick', 'select' => ['how-many' => 'one-or-more', 'choice' => ['x', 'y']]],
            ['id' => 'bare'],
        ]);

        self::assertSame('Every 30 days.', $texts->render('Every ' . self::insert('one') . '.'));
        self::assertSame('alpha, beta', $texts->render(self::insert('several')));
        self::assertSame('[zeta period]', $texts->render(self::insert('label')));
        self::assertSame('[x | y]', $texts->render(self::insert('single')));
        self::assertSame('[pick : x ; y]', $texts->render(self::insert('multiple')));
        self::assertSame('[bare]', $texts->render(self::insert('bare')));
        self::assertSame('[unknown] [ac-1]', $texts->render(self::insert('unknown') . ' {{insert:control,ac-1}}'));
    }

    public function testParametersOfTheCatalogAndOfAnotherControl(): void
    {
        $catalog = json_decode((string) json_encode([
            'params'   => [['id' => 'root', 'values' => ['R']]],
            'groups'   => [['params' => [['id' => 'group', 'values' => ['G']]]]],
            'controls' => [['controls' => [['params' => [['id' => 'nested', 'values' => ['N']]]]]]],
        ]));
        self::assertInstanceOf(\stdClass::class, $catalog);
        $text = self::insert('root') . self::insert('group') . self::insert('nested');

        self::assertSame('RGN', (new OscalParameterText($catalog))->render($text));
    }

    public function testNestedParameters(): void
    {
        $texts = self::texts([
            ['id' => 'outer', 'select' => ['choice' => ['every ' . self::insert('inner'), 'never']]],
            ['id' => 'inner', 'label' => 'number of ' . self::insert('unit')],
            ['id' => 'unit', 'values' => ['days']],
        ]);

        self::assertSame('[every [number of days] | never]', $texts->render(self::insert('outer')));
    }

    public function testCircularReferencesStop(): void
    {
        $texts = self::texts([
            ['id' => 'self', 'values' => ['again ' . self::insert('self')]],
            ['id' => 'a', 'label' => 'A ' . self::insert('b')],
            ['id' => 'b', 'label' => 'B ' . self::insert('a')],
        ]);

        self::assertSame('again [self]', $texts->render(self::insert('self')));
        self::assertSame('[A [B [a]]]', $texts->render(self::insert('a')));
    }

    public function testDepthAndLengthAreBounded(): void
    {
        $params = [];
        for ($i = 0; $i < 60; $i++) {
            // Chaque niveau cite deux fois le suivant : 2^60 textes sans borne.
            $params[] = ['id' => 'p' . $i, 'values' => [str_repeat(self::insert('p' . ($i + 1)) . ' ', 2)]];
        }
        $text = self::texts($params)->render(self::insert('p0'));

        self::assertLessThanOrEqual(OscalParameterText::MAX_LENGTH, mb_strlen($text));
        self::assertStringNotContainsString('insert:', $text);
        self::assertStringContainsString('[p' . OscalParameterText::MAX_DEPTH . ']', $text);
    }

    public function testTextWithoutInsertionIsUnchangedAndACutInsertionIsRemoved(): void
    {
        $texts = self::texts([['id' => 'p', 'values' => ['v']]]);

        self::assertSame("a {{ b }}\n  c", $texts->render("a {{ b }}\n  c"));
        self::assertSame('abcd', $texts->renderLimited('abcdefgh', 4));
        self::assertSame('abc ', $texts->renderLimited('abc ' . self::insert('p') . ' tail', 12));
        self::assertSame('abc v', $texts->renderLimited('abc ' . self::insert('p'), 100));
    }

    public function testContentStaysPlainText(): void
    {
        // Rien n'est interprété ici : l'échappement se fait à l'affichage.
        $texts = self::texts([['id' => 'p', 'label' => '<script>alert(1)</script>']]);

        self::assertSame('[<script>alert(1)</script>]', $texts->render(self::insert('p')));
    }
}
