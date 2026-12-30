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

/**
 * Issue #1992 : fausse API de FinOps, mêmes méthodes et mêmes lignes que GlpiPlugin\Finops\CostApi
 * version 1 (docs/cost-api.md de parime/glpi-finops). Coûts fictifs ; les appels sont notés.
 */
final class FakeFinopsCostApi
{
    public const VERSION = 1;

    public static bool $available = true;
    public static bool $broken = false;
    /** @var list<array<string, mixed>> */
    public static array $supplierRows = [];
    /** @var list<array<string, mixed>> */
    public static array $providerRows = [];
    /** @var list<array<string, mixed>> */
    public static array $itemRows = [];
    /** @var list<array<int, mixed>> */
    public static array $calls = [];

    public static function reset(): void
    {
        self::$available = true;
        self::$broken = false;
        self::$supplierRows = [];
        self::$providerRows = [];
        self::$itemRows = [];
        self::$calls = [];
    }

    public static function isAvailable(): bool
    {
        return self::$available;
    }

    /** @return list<string> */
    public static function itemtypes(): array
    {
        return ['Computer', 'Appliance', 'NetworkEquipment'];
    }

    /** @return list<array<string, mixed>> */
    public static function byProvider(string $from, string $to): array
    {
        return self::answer(['byProvider', $from, $to], self::$providerRows);
    }

    /** @return list<array<string, mixed>> */
    public static function forSupplier(int $suppliersId, string $from, string $to): array
    {
        return self::answer(['forSupplier', $suppliersId, $from, $to], self::$supplierRows);
    }

    /**
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public static function forItems(string $itemtype, array $ids, string $from, string $to): array
    {
        return self::answer(['forItems', $itemtype, $ids, $from, $to], array_values(array_filter(
            self::$itemRows,
            static fn (array $row): bool => $row['itemtype'] === $itemtype && in_array($row['items_id'], $ids, true)
        )));
    }

    /**
     * @param array<int, mixed> $call
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function answer(array $call, array $rows): array
    {
        self::$calls[] = $call;
        if (self::$broken) {
            throw new \RuntimeException('Fictitious FinOps failure');
        }

        return $rows;
    }
}
