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

namespace GlpiPlugin\Grcmanager\Services\Import;

/**
 * Valeurs qu'un import a changées, et celles que son annulation peut remettre : comparaisons sans GLPI ni base.
 *
 * Un champ se remet seulement s'il a encore la valeur posée par l'import. Vide, null et chaîne vide se valent : la
 * base et les formulaires ne les distinguent pas.
 */
final class ImportChanges
{
    public static function same(mixed $a, mixed $b): bool
    {
        return self::normalize($a) === self::normalize($b);
    }

    /**
     * Champs changés entre deux états d'un élément.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $value) {
            if (array_key_exists($field, $before) && !self::same($before[$field], $value)) {
                $changes[$field] = ['old' => $before[$field], 'new' => $value];
            }
        }

        return $changes;
    }

    /**
     * Champs à remettre (ancienne valeur) et champs changés de nouveau depuis l'import.
     *
     * @param array<string, array{old: mixed, new: mixed}> $changes
     * @param array<string, mixed> $current
     * @return array{restore: array<string, mixed>, touched: list<string>}
     */
    public static function split(array $changes, array $current): array
    {
        $split = ['restore' => [], 'touched' => []];
        foreach ($changes as $field => $change) {
            if (array_key_exists($field, $current) && self::same($current[$field], $change['new'])) {
                $split['restore'][$field] = $change['old'];
            } else {
                $split['touched'][] = $field;
            }
        }

        return $split;
    }

    /** @param array<string, array{old: mixed, new: mixed}> $changes */
    public static function encode(array $changes): string
    {
        return (string) json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Changements enregistrés ; null pour un élément que l'import a créé.
     *
     * @return array<string, array{old: mixed, new: mixed}>|null
     */
    public static function decode(?string $stored): ?array
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        $changes = [];
        foreach ((array) json_decode($stored, true) as $field => $change) {
            if (is_array($change) && array_key_exists('old', $change) && array_key_exists('new', $change)) {
                $changes[(string) $field] = ['old' => $change['old'], 'new' => $change['new']];
            }
        }

        return $changes;
    }

    private static function normalize(mixed $value): string
    {
        if (is_array($value)) {
            return $value === [] ? '' : (string) json_encode(array_map('strval', array_values($value)));
        }

        return is_bool($value) ? (string) (int) $value : (string) $value;
    }
}
