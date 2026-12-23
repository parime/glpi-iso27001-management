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

namespace GlpiPlugin\Grcmanager\Services\Cve;

/**
 * Confirmation par l'inventaire de la correction d'une vulnérabilité du parc (couple CVE et
 * produit du catalogue), règles pures, sans base de données.
 *
 * Une vulnérabilité qui n'est plus trouvée dans le parc n'est pas forcément corrigée : la machine
 * a pu ne plus remonter d'inventaire, la ligne du logiciel a pu être effacée à la main, ou la
 * source (NVD, avis de la distribution) a pu cesser de considérer la version comme touchée. Le
 * constat retenu à la disparition :
 * - « close » : une version qui portait la CVE est toujours installée sur une machine du parc
 *   (ou le produit a été retiré du catalogue) : c'est la source qui a changé, pas le parc. Rien
 *   n'a été corrigé : la vulnérabilité ne compte ni comme ouverte ni comme corrigée ;
 * - « corrigée » : chaque machine qui portait la version touchée lors du dernier constat a, depuis,
 *   un inventaire plus récent que ce constat et qui n'est pas ancien (STALE_DAYS), ou a été retirée
 *   de GLPI (corbeille, suppression), ou n'est pas inventoriée par un agent (actif saisi à la main :
 *   la donnée de GLPI est la seule preuve possible) ;
 * - « correction non confirmée » : sinon. La vulnérabilité reste ouverte (son délai court
 *   toujours) jusqu'à l'inventaire qui la confirme ; elle est réexaminée à chaque mise à jour du
 *   suivi.
 *
 * La date de correction est celle du plus récent inventaire qui la confirme, bornée entre le
 * dernier jour où la vulnérabilité a été vue et aujourd'hui ; sans inventaire (actifs retirés ou
 * saisis à la main), aujourd'hui.
 *
 * Une vulnérabilité dont la correction avait été confirmée et qui revient est une régression.
 */
final class FixConfirmationRules
{
    /** Au-delà, un inventaire ne prouve plus rien (un cycle mensuel de correctifs). */
    public const STALE_DAYS = 30;

    public const CLOSED = 'closed';

    public const CONFIRMED = 'confirmed';

    public const UNCONFIRMED = 'unconfirmed';

    /** Machine retirée de GLPI (supprimée ou à la corbeille). */
    public const MACHINE_REMOVED = 'removed';

    /** Machine sans inventaire par un agent (saisie à la main). */
    public const MACHINE_MANUAL = 'manual';

    /** Inventaire plus récent que le dernier constat et pas ancien. */
    public const MACHINE_INVENTORIED = 'inventoried';

    /** Pas d'inventaire depuis le dernier constat, ou inventaire ancien. */
    public const MACHINE_PENDING = 'pending';

    /**
     * État d'une machine qui portait la version touchée lors du dernier constat.
     *
     * @param array{is_deleted?: mixed, is_dynamic?: mixed, last_inventory_update?: mixed}|null $asset
     *     Ligne de l'actif dans GLPI, null s'il n'existe plus.
     * @param string $observedAt Date et heure du dernier constat de la vulnérabilité (Y-m-d H:i:s).
     */
    public static function machineState(?array $asset, string $observedAt, string $today): string
    {
        if ($asset === null || !empty($asset['is_deleted'])) {
            return self::MACHINE_REMOVED;
        }
        $inventory = (string) ($asset['last_inventory_update'] ?? '');
        if (array_key_exists('is_dynamic', $asset) && empty($asset['is_dynamic'])) {
            return self::MACHINE_MANUAL;
        }
        if ($inventory === '') {
            return self::MACHINE_MANUAL;
        }
        if ($observedAt !== '' && strcmp($inventory, $observedAt) <= 0) {
            return self::MACHINE_PENDING;
        }

        return substr($inventory, 0, 10) >= self::addDays($today, -self::STALE_DAYS)
            ? self::MACHINE_INVENTORIED
            : self::MACHINE_PENDING;
    }

    /**
     * Constat à la disparition d'une vulnérabilité du parc.
     *
     * @param bool $stillInstalled Une version qui portait la CVE est encore installée (ou le produit
     *     n'existe plus dans le catalogue).
     * @param array<string, array{is_deleted?: mixed, is_dynamic?: mixed, last_inventory_update?: mixed}|null> $assets
     *     Machines du dernier constat (clé « type:id »), null pour une machine qui n'existe plus.
     * @return array{status: string, date: ?string, pending: int}
     *     date : date de correction quand elle est confirmée ; pending : machines qui manquent.
     */
    public static function evaluate(
        bool $stillInstalled,
        array $assets,
        string $observedAt,
        string $lastSeen,
        string $today
    ): array {
        if ($stillInstalled) {
            return ['status' => self::CLOSED, 'date' => null, 'pending' => 0];
        }
        $pending = 0;
        $latest = '';
        foreach ($assets as $asset) {
            $state = self::machineState($asset, $observedAt, $today);
            if ($state === self::MACHINE_PENDING) {
                $pending++;
            } elseif ($state === self::MACHINE_INVENTORIED && $asset !== null) {
                $date = substr((string) $asset['last_inventory_update'], 0, 10);
                $latest = max($latest, $date);
            }
        }
        if ($pending > 0) {
            return ['status' => self::UNCONFIRMED, 'date' => null, 'pending' => $pending];
        }
        $date = $latest === '' ? $today : $latest;
        if ($lastSeen !== '' && $date < $lastSeen) {
            $date = $lastSeen;
        }

        return ['status' => self::CONFIRMED, 'date' => min($date, $today), 'pending' => 0];
    }

    /**
     * Une vulnérabilité revient : régression seulement si sa correction avait été confirmée.
     *
     * @param array{date_fixed?: ?string, fix_confirmed?: mixed} $record
     */
    public static function isRegression(array $record): bool
    {
        return ($record['date_fixed'] ?? null) !== null && !empty($record['fix_confirmed']);
    }

    /**
     * Clé d'une machine dans la liste du dernier constat.
     */
    public static function machineKey(string $itemtype, int $itemsId): string
    {
        return $itemtype . ':' . $itemsId;
    }

    /**
     * Lit une clé « type:id » ; null si elle est mal formée.
     *
     * @return array{itemtype: string, items_id: int}|null
     */
    public static function parseMachineKey(string $key): ?array
    {
        if (preg_match('/^([A-Za-z][A-Za-z0-9_\\\\]*):([1-9]\d*)$/', $key, $matches) !== 1) {
            return null;
        }

        return ['itemtype' => $matches[1], 'items_id' => (int) $matches[2]];
    }

    private static function addDays(string $date, int $days): string
    {
        return (new \DateTimeImmutable($date))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }
}
