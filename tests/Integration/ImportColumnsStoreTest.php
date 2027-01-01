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

use GlpiPlugin\Grcmanager\ImportColumns;

/** Colonnes d'un import CSV gardées dans les réglages, par type d'import. */
final class ImportColumnsStoreTest extends GrcmanagerIntegrationTestCase
{
    public function testEachImportKeepsItsOwnColumnsAndTheLastChoiceWins(): void
    {
        $headers = ['Colonne A', 'Colonne B'];
        ImportColumns::remember(ImportColumns::EDR, ['title' => 0], ['title', 'ip'], $headers);
        $recalled = ImportColumns::recall(ImportColumns::EDR, $headers, ['ip' => 1]);
        $this->assertSame(['title' => 0], $recalled['mapping'], 'Champ non importé : reste non importé.');
        $this->assertNotSame('', $recalled['date']);

        ImportColumns::remember(ImportColumns::EDR, ['title' => 1], ['title', 'ip'], $headers);
        $this->assertSame(['title' => 1], ImportColumns::recall(ImportColumns::EDR, $headers, [])['mapping']);

        \Config::deleteConfigurationValues('plugin:grcmanager', ['import_columns_phishing']);
        $other = ImportColumns::recall(ImportColumns::PHISHING, $headers, ['identifier' => 0]);
        $this->assertSame(['mapping' => ['identifier' => 0], 'date' => '', 'missing' => []], $other);
    }
}
