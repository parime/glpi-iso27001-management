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

use GlpiPlugin\Grcmanager\Install\SecurityIncidentReferenceTables;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #372 : référence SEC-AAAA-NNNN attribuée à la création, numérotée par année, jamais
 * réattribuée.
 */
final class SecurityIncidentReferenceTest extends GrcmanagerIntegrationTestCase
{
    public function testReferencesFollowEachOtherWithinTheYear(): void
    {
        $first = new PluginGrcmanagerSecurityIncident();
        $firstId = (int) $first->add([
            'name' => 'PHPUnit référence 1',
            'date' => '2031-03-01 10:00:00',
            'entities_id' => 0,
        ]);
        $second = new PluginGrcmanagerSecurityIncident();
        $secondId = (int) $second->add([
            'name' => 'PHPUnit référence 2',
            'date' => '2031-04-01 10:00:00',
            'entities_id' => 0,
        ]);

        $first->getFromDB($firstId);
        $second->getFromDB($secondId);
        $this->assertMatchesRegularExpression('/^SEC-2031-\d{4}$/', $first->fields['reference']);
        $this->assertSame(
            (int) substr($first->fields['reference'], 9) + 1,
            (int) substr($second->fields['reference'], 9)
        );

        // Jamais réattribuée.
        PluginGrcmanagerSecurityIncident::assignReference($firstId);
        $first->getFromDB($firstId);
        $this->assertSame('SEC-2031-' . substr($first->fields['reference'], 9), $first->fields['reference']);
    }

    /** Issue #1947 : références en double signalées à la mise à jour, jamais modifiées. */
    public function testDuplicateReferencesAreReportedAndKept(): void
    {
        global $DB;

        $this->assertSame([], $this->duplicatesOf('SEC-2032-9001'));
        $ids = [];
        foreach (['a', 'b', 'c'] as $suffix) {
            $ids[] = (int) (new PluginGrcmanagerSecurityIncident())->add([
                'name' => 'TitreConfidentielFictif ' . $suffix, 'content' => 'x', 'entities_id' => 0,
                'date' => '2032-01-01 10:00:00',
            ]);
        }
        $table = PluginGrcmanagerSecurityIncident::getTable();
        $DB->update($table, ['reference' => 'SEC-2032-9001'], ['id' => [$ids[0], $ids[1]]]);
        $DB->update($table, ['reference' => 'SEC-2032-9002'], ['id' => $ids[2]]);

        $duplicates = $this->duplicatesOf('SEC-2032-9001');
        $this->assertSame([$ids[0], $ids[1]], $duplicates);
        $this->assertSame([], $this->duplicatesOf('SEC-2032-9002'));
        $message = (string) SecurityIncidentReferenceTables::message(SecurityIncidentReferenceTables::duplicates());
        $this->assertStringContainsString('SEC-2032-9001 (#' . $ids[0] . ')', $message);
        $this->assertStringNotContainsString('TitreConfidentielFictif', $message);
        $this->assertSame(2, countElementsInTable($table, ['reference' => 'SEC-2032-9001']), 'Rien n\'est modifié.');
    }

    /** @return list<int> */
    private function duplicatesOf(string $reference): array
    {
        return array_column(array_filter(
            SecurityIncidentReferenceTables::duplicates(),
            static fn (array $incident): bool => $incident['reference'] === $reference
        ), 'id');
    }
}
