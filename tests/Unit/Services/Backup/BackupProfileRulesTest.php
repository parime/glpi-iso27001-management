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

use GlpiPlugin\Grcmanager\Services\Backup\BackupProfileRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1646 : règles pures des profils de sauvegarde attendus (profils et actifs fictifs).
 * Assertions sur des codes et des nombres, jamais sur des textes traduits.
 */
final class BackupProfileRulesTest extends TestCase
{
    private const NOW = '2026-06-15 12:00:00';

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function profile(array $values): array
    {
        return Rules::normalizeProfiles([['name' => 'Profil'] + $values])[0];
    }

    public function testProfilesAreBoundedAndGetStableIds(): void
    {
        self::assertSame([], Rules::normalizeProfiles(null));
        self::assertSame([], Rules::normalizeProfiles('x'));

        $profiles = Rules::normalizeProfiles([
            ['id' => 7, 'name' => '  Serveurs critiques ', 'target' => 'server', 'critical_only' => '1',
                'max_age_hours' => '999999', 'restore_months' => '-3', 'retention_days' => '30', 'copies' => '12',
                'offsite' => '1', 'encrypted' => ''],
            ['name' => '', 'target' => 'network'],
            ['id' => 2, 'name' => 'Supprimé', 'delete' => '1'],
            ['name' => 'Réseau', 'target' => 'network', 'computertypes_id' => '5', 'max_age_hours' => ''],
            ['id' => 7, 'name' => 'Doublon', 'target' => 'inconnu'],
        ]);

        self::assertCount(3, $profiles, 'Ligne sans nom et ligne supprimée ignorées.');
        self::assertSame([
            'id' => 7, 'name' => 'Serveurs critiques', 'target' => Rules::TARGET_SERVER, 'computertypes_id' => 0,
            'critical_only' => true, 'max_age_hours' => Rules::MAX_AGE_HOURS, 'restore_months' => 0,
            'retention_days' => 30, 'copies' => Rules::MAX_COPIES, 'offsite' => true, 'encrypted' => false,
        ], $profiles[0]);
        self::assertSame(8, $profiles[1]['id'], 'Nouveau profil : identifiant suivant le plus grand.');
        self::assertSame(0, $profiles[1]['computertypes_id'], 'Pas de type d\'ordinateur pour le réseau.');
        self::assertSame(Rules::DEFAULT_MAX_AGE_HOURS, $profiles[1]['max_age_hours']);
        self::assertSame(9, $profiles[2]['id'], 'Identifiant en double renuméroté.');
        self::assertSame(Rules::TARGET_ALL, $profiles[2]['target']);

        $many = array_fill(0, Rules::MAX_PROFILES + 5, ['name' => 'P']);
        self::assertCount(Rules::MAX_PROFILES, Rules::normalizeProfiles($many));
    }

    public function testTheMostPreciseProfileApplies(): void
    {
        $profiles = Rules::normalizeProfiles([
            ['id' => 1, 'name' => 'Tous', 'target' => 'all'],
            ['id' => 2, 'name' => 'Serveurs', 'target' => 'server'],
            ['id' => 3, 'name' => 'Serveurs critiques', 'target' => 'server', 'critical_only' => 1],
            ['id' => 4, 'name' => 'Hyperviseurs', 'target' => 'server', 'computertypes_id' => 12],
            ['id' => 5, 'name' => 'Réseau', 'target' => 'network'],
            ['id' => 6, 'name' => 'Postes', 'target' => 'workstation'],
        ]);
        $asset = static fn (string $kind, bool $server, bool $critical, int $type = 0): array => [
            'kind' => $kind, 'is_server' => $server, 'critical' => $critical, 'type_id' => $type,
        ];

        self::assertSame(2, Rules::match($profiles, $asset('computer', true, false))['id'] ?? 0);
        self::assertSame(3, Rules::match($profiles, $asset('computer', true, true))['id'] ?? 0);
        self::assertSame(4, Rules::match($profiles, $asset('computer', true, true, 12))['id'] ?? 0);
        self::assertSame(5, Rules::match($profiles, $asset('network', false, true, 12))['id'] ?? 0);
        self::assertSame(6, Rules::match($profiles, $asset('computer', false, false))['id'] ?? 0);

        $onlyCritical = Rules::normalizeProfiles([['name' => 'C', 'target' => 'all', 'critical_only' => 1]]);
        self::assertNull(Rules::match($onlyCritical, $asset('computer', false, false)));
        self::assertNull(Rules::match([], $asset('computer', true, true)));

        // À précision égale, le premier de la liste.
        $twins = Rules::normalizeProfiles([['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']]);
        self::assertSame(1, Rules::match($twins, $asset('computer', true, true))['id'] ?? 0);
    }

    public function testGapsOnFrequencyAndRestoreTests(): void
    {
        $profile = self::profile(['max_age_hours' => 24, 'restore_months' => 6]);
        $observed = static fn (?int $age, ?string $restore, bool $failed = false): array => [
            'age_hours' => $age, 'restore_date' => $restore, 'restore_failed' => $failed,
        ];

        self::assertSame([], Rules::gaps($profile, $observed(10, '2026-03-01'), self::NOW));
        self::assertSame([], Rules::gaps($profile, $observed(24, '2026-03-01'), self::NOW), 'Limite incluse.');
        self::assertSame(
            [Rules::GAP_FREQUENCY, Rules::GAP_RESTORE_OLD],
            Rules::gaps($profile, $observed(30, '2025-11-01'), self::NOW)
        );
        self::assertSame(
            [Rules::GAP_NO_BACKUP, Rules::GAP_RESTORE_NEVER],
            Rules::gaps($profile, $observed(null, null), self::NOW)
        );
        self::assertSame(
            [Rules::GAP_RESTORE_FAILED],
            Rules::gaps($profile, $observed(1, '2026-05-01', true), self::NOW)
        );

        // Sans test de restauration attendu, seul l'âge compte.
        $noRestore = self::profile(['max_age_hours' => 48, 'restore_months' => 0]);
        self::assertSame([], Rules::gaps($noRestore, $observed(30, null), self::NOW));
    }

    public function testSummary(): void
    {
        self::assertSame(
            ['with_profile' => 3, 'compliant' => 1, 'gaps' => 2, 'without_profile' => 1],
            Rules::summary([
                ['profile_id' => 1, 'profile_gaps' => []],
                ['profile_id' => 1, 'profile_gaps' => [Rules::GAP_FREQUENCY]],
                ['profile_id' => 2, 'profile_gaps' => [Rules::GAP_RESTORE_NEVER]],
                ['profile_id' => 0, 'profile_gaps' => []],
            ])
        );
    }
}
