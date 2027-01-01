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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Import;

use GlpiPlugin\Grcmanager\Services\Import\ImportChanges;
use PHPUnit\Framework\TestCase;

final class ImportChangesTest extends TestCase
{
    public function testEmptyValuesAreTheSameAndOthersAreNot(): void
    {
        $this->assertTrue(ImportChanges::same(null, ''));
        $this->assertTrue(ImportChanges::same([], null));
        $this->assertTrue(ImportChanges::same('3', 3));
        $this->assertTrue(ImportChanges::same([1, 2], ['1', '2']));
        $this->assertTrue(ImportChanges::same(true, 1));
        $this->assertFalse(ImportChanges::same(0, null));
        $this->assertFalse(ImportChanges::same([1, 2], [2, 1]));
    }

    public function testOnlyTheChangedFieldsAreKeptThenSplit(): void
    {
        $changes = ImportChanges::diff(
            ['title' => 'Avant', 'note' => null, 'links' => [1]],
            ['title' => 'Import', 'note' => '', 'links' => [1, 2], 'inconnu' => 'x']
        );
        $this->assertSame([
            'title' => ['old' => 'Avant', 'new' => 'Import'],
            'links' => ['old' => [1], 'new' => [1, 2]],
        ], $changes);
        $this->assertSame(
            ['restore' => ['links' => [1]], 'touched' => ['title']],
            ImportChanges::split($changes, ['title' => 'Corrigé', 'links' => ['1', '2']])
        );
        $this->assertSame(
            ['restore' => [], 'touched' => ['title', 'links']],
            ImportChanges::split($changes, []),
            'Un champ illisible est gardé.'
        );
    }

    public function testStoredChangesAreReadBack(): void
    {
        $changes = ['titre' => ['old' => "L'été \"1\"", 'new' => null]];
        $this->assertSame($changes, ImportChanges::decode(ImportChanges::encode($changes)));
        $this->assertNull(ImportChanges::decode(''), 'Élément créé.');
        $this->assertNull(ImportChanges::decode(null));
        $this->assertSame([], ImportChanges::decode('illisible'), 'Jamais pris pour un élément créé.');
        $this->assertSame([], ImportChanges::decode('{"a":1,"b":{"old":1}}'));
    }
}
