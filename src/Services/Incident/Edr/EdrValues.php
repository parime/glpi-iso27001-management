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

namespace GlpiPlugin\Grcmanager\Services\Incident\Edr;

/**
 * Issue #850 : lecture prudente des valeurs renvoyées par les API des éditeurs EDR (fonctions
 * pures) : chaîne d'un champ scalaire, textes bornés, date UTC.
 */
final class EdrValues
{
    /** Longueur maximale gardée pour un champ texte. */
    public const MAX_LENGTH = 1000;

    /**
     * Champ scalaire (hors booléen) ramené à une chaîne sans espaces aux bords ; '' sinon.
     *
     * @param array<string, mixed> $data
     */
    public static function str(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && !is_bool($value) ? trim((string) $value) : '';
    }

    /**
     * Champ scalaire, booléens compris (true donne « 1 », false une chaîne vide), sans espaces aux
     * bords ; '' sinon. Lecture des connecteurs Sophos Central, ESET PROTECT et SentinelOne.
     *
     * @param array<string, mixed> $data
     */
    public static function scalar(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Objet JSON lu sous $key, [] s'il manque ou n'en est pas un.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function arr(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * Liste JSON lue sous $key, renumérotée ; [] si elle manque.
     *
     * @param array<string, mixed> $data
     * @return list<mixed>
     */
    public static function items(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? array_values($value) : [];
    }

    /**
     * Textes coupés à MAX_LENGTH caractères.
     *
     * @param array<string, string> $values
     * @return array<string, string>
     */
    public static function bounded(array $values): array
    {
        return array_map(static fn (string $value): string => mb_substr($value, 0, self::MAX_LENGTH), $values);
    }

    /**
     * Date en UTC au format 2026-01-15T10:00:00Z ; date illisible : 1970-01-01T00:00:00Z.
     */
    public static function utc(string $date): string
    {
        try {
            $value = new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            $value = new \DateTimeImmutable('@0');
        }

        return $value->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
