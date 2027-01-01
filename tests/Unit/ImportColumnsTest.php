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

use GlpiPlugin\Grcmanager\ImportColumns;
use PHPUnit\Framework\TestCase;

/** Colonnes du dernier import CSV, reproposées au suivant. */
final class ImportColumnsTest extends TestCase
{
    private const SAVED = [
        'date'    => '2026-05-04 10:00:00',
        'columns' => [
            'title'    => ['index' => 0, 'header' => 'Libellé interne'],
            'hostname' => ['index' => 2, 'header' => 'Actif'],
            'severity' => null,
        ],
    ];

    public function testAllColumnsFoundWhereverTheyAreAndSkippedFieldsStaySkipped(): void
    {
        $result = ImportColumns::merge(
            self::SAVED,
            ['Actif', 'Severity', 'LIBELLE INTERNE', 'IP'],
            ['severity' => 1, 'ip' => 3]
        );

        self::assertSame(['title' => 2, 'hostname' => 0, 'ip' => 3], $result['mapping']);
        self::assertSame('2026-05-04 10:00:00', $result['date']);
        self::assertSame([], $result['missing']);
    }

    public function testAMissingColumnLeavesItsFieldToTheRecognition(): void
    {
        $result = ImportColumns::merge(
            self::SAVED,
            ['Actif', 'Severity', 'Title'],
            ['title' => 2, 'severity' => 1, 'ip' => 0]
        );

        self::assertSame(['hostname' => 0, 'title' => 2, 'severity' => 1], $result['mapping']);
        self::assertSame(['Libellé interne'], $result['missing']);
    }

    public function testAFileOfAnotherToolIsRecognizedAsBefore(): void
    {
        $guess = ['title' => 0];
        foreach ([self::SAVED, [], ['columns' => 'x'], ['columns' => ['title' => ['header' => 3]]]] as $saved) {
            self::assertSame(
                ['mapping' => $guess, 'date' => '', 'missing' => []],
                ImportColumns::merge($saved, ['Title', '???'], $guess)
            );
        }
    }

    public function testTwoColumnsOfTheSameNameKeepTheirPlace(): void
    {
        $saved = ['date' => 'x', 'columns' => ['ip' => ['index' => 1, 'header' => 'IP']]];

        self::assertSame(['ip' => 1], ImportColumns::merge($saved, ['IP', 'IP'], [])['mapping']);
        self::assertSame(['ip' => 0], ImportColumns::merge($saved, ['IP', 'Port'], [])['mapping']);
    }

    /** Un nom sans lettre ni chiffre ne ressemble à aucun autre. */
    public function testANameWithoutLettersMatchesOnlyItself(): void
    {
        $saved = ['date' => 'x', 'columns' => ['ip' => ['index' => 0, 'header' => '#']]];

        self::assertSame([], ImportColumns::merge($saved, ['%'], [])['mapping']);
        self::assertSame(['ip' => 1], ImportColumns::merge($saved, ['%', '#'], [])['mapping']);
    }
}
