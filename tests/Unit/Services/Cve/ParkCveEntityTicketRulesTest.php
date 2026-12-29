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

use GlpiPlugin\Grcmanager\Services\Cve\EndpointVulnerabilityRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveEntityTicketRules as Rules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveExclusionRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1963 : règles des tickets par CVE et par entité (identifiants CVE fictifs).
 */
final class ParkCveEntityTicketRulesTest extends TestCase
{
    private const CVE = 'CVE-2099-0001';

    /** @return array{itemtype: string, items_id: int, entities_id: int} */
    private static function machine(int $id, int $entityId): array
    {
        return ['itemtype' => 'Computer', 'items_id' => $id, 'entities_id' => $entityId];
    }

    /**
     * @param array<int, list<int>> $machines Identifiants par entité.
     * @return array<string, mixed>
     */
    private static function row(int $canonicalId, string $cveId, array $machines): array
    {
        $byEntity = [];
        foreach ($machines as $entityId => $ids) {
            $byEntity[$entityId] = [
                'versions' => ['1.' . $entityId],
                'lists'    => [array_map(static fn (int $id): array => self::machine($id, $entityId), $ids)],
            ];
        }

        return [
            'canonical_id' => $canonicalId,
            'cve_id'       => $cveId,
            'product'      => 'Produit ' . $canonicalId,
            'versions'     => ['1.1', '1.2'],
            'by_entity'    => $byEntity,
        ];
    }

    private static function noTicketElsewhere(): callable
    {
        return static fn (int $canonicalId, string $cveId, int $entityId): bool => false;
    }

    public function testOneGroupPerCveAndEntityWhateverTheSoftware(): void
    {
        $groups = Rules::groups([
            self::row(1, self::CVE, [1 => [10, 11], 2 => [20]]),
            self::row(2, self::CVE, [1 => [11, 12]]),
            self::row(1, 'CVE-2099-0002', [1 => [10]]),
        ], [], [], self::noTicketElsewhere());

        $this->assertSame([
            Rules::key(self::CVE, 1),
            Rules::key(self::CVE, 2),
            Rules::key('CVE-2099-0002', 1),
        ], array_keys($groups), 'Ordre reçu : les plus graves d\'abord.');
        $first = $groups[Rules::key(self::CVE, 1)];
        $machines = Rules::machines($first['lists']);
        $this->assertSame([10, 11, 12], array_column($machines, 'items_id'), 'Sans doublon.');
        $this->assertSame([1, 1, 1], array_column($machines, 'entities_id'));
        $this->assertSame([
            ['name' => 'Produit 1', 'versions' => ['1.1']],
            ['name' => 'Produit 2', 'versions' => ['1.1']],
        ], Rules::products($first['rows']), 'Versions de l\'entité seulement.');
    }

    public function testAnExclusionOnlyRemovesItsSoftwareInItsEntity(): void
    {
        $excluded = [ParkCveExclusionRules::key(1, self::CVE) => [1 => 1]];
        $groups = Rules::groups([
            self::row(1, self::CVE, [1 => [10], 2 => [20]]),
            self::row(2, self::CVE, [1 => [12]]),
        ], $excluded, [], self::noTicketElsewhere());

        $this->assertSame([12], array_column(
            Rules::machines($groups[Rules::key(self::CVE, 1)]['lists']),
            'items_id'
        ));
        $this->assertSame([20], array_column(
            Rules::machines($groups[Rules::key(self::CVE, 2)]['lists']),
            'items_id'
        ));
        $this->assertTrue(Rules::isExcludedIn($excluded, self::CVE, 1));
        $this->assertFalse(Rules::isExcludedIn($excluded, self::CVE, 2));
        $this->assertFalse(Rules::isExcludedIn($excluded, 'CVE-2099-00011', 1));
    }

    public function testATicketOfAnotherGroupingCoversItsEntityOnly(): void
    {
        $covered = static fn (int $canonicalId, string $cveId, int $entityId): bool => $entityId === 1;
        $rows = [self::row(1, self::CVE, [1 => [10], 2 => [20]])];

        $this->assertSame([Rules::key(self::CVE, 2)], array_keys(Rules::groups($rows, [], [], $covered)));
        // Le couple a déjà son propre ticket ouvert : il reste suivi.
        $open = [Rules::key(self::CVE, 1) => 7];
        $this->assertCount(2, Rules::groups($rows, [], $open, $covered));
    }

    public function testKeyIsSharedWithTheSecurityTools(): void
    {
        $this->assertSame(EndpointVulnerabilityRules::groupKey(self::CVE, 3), Rules::key(self::CVE, 3));
        $this->assertNotSame(Rules::key(self::CVE, 3), Rules::key(self::CVE, 31));
    }

    public function testTicketState(): void
    {
        $this->assertSame(Rules::TICKET_NONE, Rules::ticketState(null, false, [5, 6]));
        $this->assertSame(Rules::TICKET_NONE, Rules::ticketState(1, true, [5, 6]));
        $this->assertSame(Rules::TICKET_DONE, Rules::ticketState(6, false, [5, 6]));
        $this->assertSame(Rules::TICKET_OPEN, Rules::ticketState(2, false, [5, 6]));
    }

    /** @return iterable<string, array{string, ?string, bool}> */
    public static function replaceProvider(): iterable
    {
        yield 'ouvert' => [Rules::TICKET_OPEN, null, false];
        yield 'jamais créé ou supprimé' => [Rules::TICKET_NONE, null, true];
        yield 'résolu la veille' => [Rules::TICKET_DONE, '2026-03-09 10:00:00', false];
        yield 'résolu presque depuis le délai' => [Rules::TICKET_DONE, '2026-03-03 10:00:01', false];
        yield 'résolu depuis le délai' => [Rules::TICKET_DONE, '2026-03-03 10:00:00', true];
        yield 'résolu sans date' => [Rules::TICKET_DONE, null, true];
    }

    #[DataProvider('replaceProvider')]
    public function testASolvedTicketIsReplacedOnlyAfterTheDelay(string $state, ?string $solvedAt, bool $expected): void
    {
        $this->assertSame($expected, Rules::mayReplace($state, $solvedAt, '2026-03-10 10:00:00'));
    }
}
