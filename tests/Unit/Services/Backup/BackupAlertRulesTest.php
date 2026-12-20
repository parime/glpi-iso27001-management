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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Backup;

use GlpiPlugin\Grcmanager\Services\Backup\BackupAlertRules as Rules;
use GlpiPlugin\Grcmanager\Services\Backup\BackupProfileRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1637 : règles pures de l'alerte « sauvegarde attendue non arrivée » (actifs fictifs).
 * Assertions sur des codes, des clés et des nombres, jamais sur des textes traduits.
 */
final class BackupAlertRulesTest extends TestCase
{
    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function row(string $key, array $values = []): array
    {
        [, $id] = explode(':', $key);

        return $values + [
            'key' => $key, 'itemtype' => 'Computer', 'id' => (int) $id, 'entities_id' => 1, 'name' => 'srv-' . $id,
            'critical' => false, 'last_success' => '2026-06-14 02:00:00', 'age_hours' => 34,
            'profile_id' => 1, 'profile_name' => 'ProfilSrv', 'profile_max_age_hours' => 24,
            'profile_gaps' => [BackupProfileRules::GAP_FREQUENCY],
        ];
    }

    public function testOnlyBackupGapsOfAProfileRaiseTheAlert(): void
    {
        $overdue = Rules::overdue([
            self::row('Computer:1'),
            self::row('Computer:2', [
                'last_success' => null, 'age_hours' => null,
                'profile_gaps' => [BackupProfileRules::GAP_NO_BACKUP, BackupProfileRules::GAP_RESTORE_NEVER],
            ]),
            // Seulement un test de restauration manquant : pas une sauvegarde en retard.
            self::row('Computer:3', ['profile_gaps' => [BackupProfileRules::GAP_RESTORE_OLD]]),
            // Conforme.
            self::row('Computer:4', ['profile_gaps' => []]),
            // Sans profil : non suivi.
            self::row('Computer:5', ['profile_id' => 0, 'profile_gaps' => []]),
        ]);

        self::assertSame(['Computer:1', 'Computer:2'], array_keys($overdue));
        self::assertSame(BackupProfileRules::GAP_FREQUENCY, $overdue['Computer:1']['gap']);
        self::assertSame(BackupProfileRules::GAP_NO_BACKUP, $overdue['Computer:2']['gap']);
        self::assertSame('', $overdue['Computer:2']['last_success']);
        self::assertSame(24, $overdue['Computer:1']['max_age_hours']);
        self::assertSame('ProfilSrv', $overdue['Computer:1']['profile']);
    }

    public function testALateBackupIsReportedOnceUntilItIsResolved(): void
    {
        $overdue = Rules::overdue([self::row('Computer:1'), self::row('Computer:2', ['last_success' => null])]);

        // Premier passage : tout est nouveau.
        self::assertSame(['new' => ['Computer:1', 'Computer:2'], 'resolved' => []], Rules::plan($overdue, []));

        // Deuxième passage, même dernière réussite : rien de nouveau.
        $signaled = ['Computer:1' => '2026-06-14 02:00:00', 'Computer:2' => ''];
        self::assertSame(['new' => [], 'resolved' => []], Rules::plan($overdue, $signaled));

        // L'actif 1 a reçu une sauvegarde puis a de nouveau pris du retard : nouvelle réussite, nouveau signalement.
        $again = Rules::overdue([
            self::row('Computer:1', ['last_success' => '2026-06-15 02:00:00']),
            self::row('Computer:2', ['last_success' => null]),
        ]);
        self::assertSame(['new' => ['Computer:1'], 'resolved' => []], Rules::plan($again, $signaled));

        // Retard résolu : oublié, il pourra être signalé de nouveau s'il revient.
        self::assertSame(
            ['new' => [], 'resolved' => ['Computer:1']],
            Rules::plan(Rules::overdue([self::row('Computer:2', ['last_success' => null])]), $signaled)
        );
    }

    public function testAlertsAreGroupedByEntityCriticalFirst(): void
    {
        $overdue = Rules::overdue([
            self::row('Computer:1', ['entities_id' => 3, 'name' => 'b']),
            self::row('Computer:2', ['entities_id' => 3, 'name' => 'c', 'critical' => true]),
            self::row('Computer:3', ['entities_id' => 2, 'name' => 'a']),
            self::row('NetworkEquipment:4', ['itemtype' => 'NetworkEquipment', 'entities_id' => 3, 'name' => 'a']),
        ]);

        $groups = Rules::byEntity($overdue, ['Computer:1', 'Computer:2', 'Computer:3']);
        self::assertSame([2, 3], array_keys($groups));
        self::assertSame(['c', 'b'], array_column($groups[3], 'name'), 'Actif critique d\'abord.');
        self::assertSame([3 => 3, 2 => 1], Rules::countByEntity($overdue));
        self::assertSame([], Rules::byEntity($overdue, ['Computer:99']));
    }
}
