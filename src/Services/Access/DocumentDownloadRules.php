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

namespace GlpiPlugin\Grcmanager\Services\Access;

/**
 * Issue #1823 : règles du journal facultatif des téléchargements de documents (durée de
 * conservation, comptes techniques exclus), sans accès à la base.
 *
 * Données personnelles : la durée est toujours bornée (pas de conservation sans limite), entre
 * 1 jour et 3 ans ; 180 jours par défaut.
 */
final class DocumentDownloadRules
{
    public const RETENTION_DEFAULT_DAYS = 180;
    public const RETENTION_MIN_DAYS = 1;
    public const RETENTION_MAX_DAYS = 1095;

    /** Comptes exclus au plus (agent d'inventaire, collecteur, comptes de service). */
    public const MAX_EXCLUDED = 50;

    public static function normalizeRetention(mixed $days): int
    {
        if (is_string($days)) {
            $days = trim($days);
        }
        if (!is_numeric($days)) {
            return self::RETENTION_DEFAULT_DAYS;
        }

        return max(self::RETENTION_MIN_DAYS, min(self::RETENTION_MAX_DAYS, (int) $days));
    }

    /**
     * Comptes exclus saisis (liste d'identifiants, ou JSON enregistré) : entiers positifs, sans
     * doublon, triés, MAX_EXCLUDED au plus.
     *
     * @return list<int>
     */
    public static function normalizeExcluded(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($value)) {
            return [];
        }
        $ids = [];
        foreach ($value as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        ksort($ids);

        return array_slice(array_values($ids), 0, self::MAX_EXCLUDED);
    }

    /** Instant (Y-m-d H:i:s) avant lequel un téléchargement a dépassé la durée de conservation. */
    public static function retentionLimit(int $days, string $now): ?string
    {
        if (strtotime($now) === false) {
            return null;
        }

        return (new \DateTimeImmutable($now))
            ->modify('-' . self::normalizeRetention($days) . ' days')
            ->format('Y-m-d H:i:s');
    }
}
