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
 * Issue #850 : état des prérequis d'un connecteur EDR affiché à l'écran de réglage (tableau
 * « Avant de commencer », #1084), commun à SentinelOne et Sophos Central. Le dernier test de
 * connexion est gardé en JSON (date et code d'erreur de chaque lecture, sans secret).
 */
final class EdrPrerequisites
{
    public const CHECK_OK = 'ok';
    public const CHECK_PERMISSION = 'missing_permission';
    public const CHECK_UNAVAILABLE = 'unavailable';
    public const CHECK_ERROR = 'error';
    public const CHECK_UNCHECKED = 'unchecked';

    /** État affiché d'un code d'erreur de vérification ('' : lu ; 403 : droit ; 404 : absent). */
    public static function status(string $code): string
    {
        return match ($code) {
            ''          => self::CHECK_OK,
            'forbidden' => self::CHECK_PERMISSION,
            'not_found' => self::CHECK_UNAVAILABLE,
            default     => self::CHECK_ERROR,
        };
    }

    /**
     * Valeur à enregistrer pour un test : date et code de chaque prérequis de la liste.
     *
     * @param list<string> $keys
     * @param array<string, string> $results
     */
    public static function encode(array $keys, array $results, string $date): string
    {
        $codes = [];
        foreach ($keys as $key) {
            $codes[$key] = (string) ($results[$key] ?? '');
        }

        return (string) json_encode(['date' => $date, 'results' => $codes]);
    }

    /**
     * Lignes du tableau : clé, droit ou rôle à donner, état de la dernière vérification (tout
     * « non vérifié » sans vérification).
     *
     * @param array<string, string> $permissions clé => droit ou rôle exigé
     * @return array{date: string, rows: list<array{key: string, permission: string, status: string}>}
     */
    public static function decode(string $stored, array $permissions): array
    {
        $stored = json_decode($stored, true);
        $stored = is_array($stored) ? $stored : [];
        $results = is_array($stored['results'] ?? null) ? $stored['results'] : [];
        $rows = [];
        foreach ($permissions as $key => $permission) {
            $code = $results[$key] ?? null;
            $rows[] = [
                'key'        => $key,
                'permission' => $permission,
                'status'     => is_string($code) ? self::status($code) : self::CHECK_UNCHECKED,
            ];
        }

        return ['date' => is_string($stored['date'] ?? null) ? $stored['date'] : '', 'rows' => $rows];
    }
}
