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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Control;

use GlpiPlugin\Grcmanager\Services\Control\AssetsignEvidence;
use GlpiPlugin\Grcmanager\Services\Control\ControlBlockerRules;
use GlpiPlugin\Grcmanager\Services\Control\EvidenceBlockerRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #2007 : blocages tirés des preuves Docker Inventory et AssetSign, et filtre par catégorie. */
final class EvidenceBlockerRulesTest extends TestCase
{
    public function testOnlyOldOrMissingImportsBlock(): void
    {
        $connection = static fn (string $name, string $freshness, string $date): array => [
            'name' => $name, 'freshness' => $freshness, 'last_success_date' => $date, 'url' => '/c/' . $name,
        ];
        $found = Rules::staleImports(['inventory' => ['connections' => [
            $connection('frais', 'fresh', '2026-03-01 10:00:00'),
            $connection('ancien', 'stale', '2026-01-01 10:00:00'),
            $connection('jamais', 'never', ''),
        ]]]);

        self::assertSame(['ancien', 'jamais'], array_column($found, 'name'));
        self::assertSame(['medium', 'medium'], array_column($found, 'severity'));
        self::assertSame('/c/ancien', $found[0]['url']);
        self::assertSame([], Rules::staleImports(null));
    }

    public function testVulnerableImagesAreHighOnlyWithACriticalOne(): void
    {
        $evidence = static fn (int $total, int $critical): array => ['vulnerabilities' => [
            'total' => $total, 'page_url' => '/v', 'rows' => $total > 0 ? [['critical' => $critical]] : [],
        ]];
        self::assertSame('high', Rules::vulnerableImages($evidence(3, 1))['severity'] ?? null);
        self::assertSame('medium', Rules::vulnerableImages($evidence(2, 0))['severity'] ?? null);
        self::assertSame(3, Rules::vulnerableImages($evidence(3, 1))['count'] ?? null);
        self::assertNull(Rules::vulnerableImages($evidence(0, 0)));
        self::assertNull(Rules::vulnerableImages(null));
    }

    public function testHardeningIgnoresMinorFindings(): void
    {
        $summary = static fn (int $critical, int $high, int $expired): array => [
            'by_severity' => ['critical' => $critical, 'high' => $high, 'medium' => 9, 'low' => 9],
            'expired'     => $expired, 'page_url' => '/h',
        ];
        self::assertSame([], Rules::hardening(null));
        self::assertSame([], Rules::hardening($summary(0, 0, 0)));
        $found = Rules::hardening($summary(1, 2, 4));
        self::assertSame(
            [Rules::KIND_RISKY_CONFIGURATION, Rules::KIND_EXPIRED_EXCEPTIONS],
            array_column($found, 'kind')
        );
        self::assertSame(['high', 'medium'], array_column($found, 'severity'));
        self::assertSame([3, 4], array_column($found, 'count'));
        self::assertSame('medium', Rules::hardening($summary(0, 2, 0))[0]['severity']);
    }

    public function testExpiredFormsBlockTheirOwnControlOnly(): void
    {
        $summary = [
            AssetsignEvidence::TYPE_HANDOVER => ['signed' => 5, 'pending' => 2, 'expired' => 0],
            AssetsignEvidence::TYPE_RETURN   => ['signed' => 1, 'pending' => 0, 'expired' => 3],
        ];
        self::assertSame([], Rules::expiredForms('A.5.9', $summary), 'Une fiche en attente ne bloque pas.');
        self::assertSame(3, Rules::expiredForms('A.5.11', $summary)[0]['count'] ?? null);
        self::assertSame([], Rules::expiredForms('A.5.7', $summary));
        self::assertSame([], Rules::expiredForms('A.5.11', null));
    }

    public function testCharterBlocksOnlyAfterTheGracePeriod(): void
    {
        $charter = static fn (string $name, ?string $date, int $signed, int $total): array => [
            'entities_id' => 1, 'campaign' => $name, 'date' => $date, 'signed' => $signed,
            'total' => $total, 'rate' => 0,
        ];
        $found = Rules::charters([
            $charter('récente', '2026-06-15 09:00:00', 0, 10),
            $charter('complète', '2026-01-15 09:00:00', 10, 10),
            $charter('vide', '2026-01-15 09:00:00', 0, 0),
            $charter('sans date', null, 0, 10),
            $charter('presque', '2026-05-31 09:00:00', 99, 100),
            $charter('oubliée', '2026-01-15 09:00:00', 1, 10),
        ], '2026-06-30');

        self::assertSame(['presque', 'oubliée'], array_column($found, 'name'));
        self::assertSame(['medium', 'high'], array_column($found, 'severity'));
        self::assertSame([], Rules::charters(null, '2026-06-30'));
    }

    public function testCategoryFilter(): void
    {
        $blockers = [['category' => 'policy', 'name' => 'a'], ['category' => 'soa', 'name' => 'b']];
        self::assertSame('policy', ControlBlockerRules::normalizeCategory('policy'));
        self::assertSame('', ControlBlockerRules::normalizeCategory('<script>'));
        self::assertSame('', ControlBlockerRules::normalizeCategory(['policy']));
        self::assertSame($blockers, ControlBlockerRules::ofCategory($blockers, ''));
        self::assertSame([$blockers[1]], ControlBlockerRules::ofCategory($blockers, 'soa'));
    }
}
