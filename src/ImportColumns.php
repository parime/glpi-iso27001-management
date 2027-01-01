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

namespace GlpiPlugin\Grcmanager;

use Config;
use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;
use Session;

/**
 * Colonnes choisies au dernier import CSV, gardées par type d'import et reproposées au suivant (idée reprise de
 * Configuration GLPI Auto). Seuls les noms des colonnes sont gardés, jamais une ligne du fichier. Rien n'est
 * appliqué sans l'étape de vérification : la personne peut tout changer, et son choix remplace le précédent.
 *
 * Commun aux personnes qui font cet import : le format dépend de l'outil, pas de la personne.
 */
final class ImportColumns
{
    public const EDR = 'edr';
    public const PHISHING = 'phishing';

    private const KEY_PREFIX = 'import_columns_';

    private const MAX_HEADER = 255;

    /**
     * @param array<string, int> $mapping champ => numéro de colonne
     * @param list<string> $fields tous les champs de l'import : un champ absent est « non importé »
     * @param list<string> $headers
     */
    public static function remember(string $type, array $mapping, array $fields, array $headers): void
    {
        $columns = [];
        foreach ($fields as $field) {
            $index = $mapping[$field] ?? null;
            $columns[$field] = $index === null ? null : [
                'index' => $index, 'header' => mb_substr($headers[$index] ?? '', 0, self::MAX_HEADER),
            ];
        }
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [
            self::KEY_PREFIX . $type => (string) json_encode([
                'date'    => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
                'columns' => $columns,
            ], JSON_UNESCAPED_UNICODE),
        ]);
    }

    /**
     * Colonnes à proposer pour ce fichier. Une colonne gardée est retrouvée par son nom, où qu'elle soit. Si
     * toutes y sont, le choix gardé est repris tel quel, champs non importés compris ; sinon les champs restants
     * suivent la reconnaissance automatique. Si aucune n'y est, le fichier vient d'un autre outil : rien n'est repris.
     *
     * @param list<string> $headers
     * @param array<string, int> $guess reconnaissance automatique
     * @return array{mapping: array<string, int>, date: string, missing: list<string>} « date » vide : rien de repris
     */
    public static function recall(string $type, array $headers, array $guess): array
    {
        $key = self::KEY_PREFIX . $type;
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [$key]);
        $saved = json_decode((string) ($values[$key] ?? ''), true);

        return self::merge(is_array($saved) ? $saved : [], $headers, $guess);
    }

    /**
     * @param array<mixed> $saved
     * @param list<string> $headers
     * @param array<string, int> $guess
     * @return array{mapping: array<string, int>, date: string, missing: list<string>}
     */
    public static function merge(array $saved, array $headers, array $guess): array
    {
        $found = [];
        $skipped = [];
        $missing = [];
        foreach (is_array($saved['columns'] ?? null) ? $saved['columns'] : [] as $field => $column) {
            if (!is_array($column) || !is_string($column['header'] ?? null)) {
                $skipped[(string) $field] = true;
                continue;
            }
            $index = self::find($column['header'], (int) ($column['index'] ?? -1), $headers);
            if ($index === null) {
                $missing[] = $column['header'];
            } else {
                $found[(string) $field] = $index;
            }
        }
        if ($found === []) {
            return ['mapping' => $guess, 'date' => '', 'missing' => []];
        }
        $rest = array_diff_key($guess, $found);
        $rest = $missing === []
            ? array_diff_key($rest, $skipped)
            : array_filter($rest, static fn (int $index): bool => !in_array($index, $found, true));

        return [
            'mapping' => $found + $rest,
            'date'    => is_string($saved['date'] ?? null) ? $saved['date'] : '',
            'missing' => array_values(array_unique($missing)),
        ];
    }

    /**
     * Même place si le nom y est encore (deux colonnes du même nom), sinon la première de ce nom, sans tenir
     * compte de la casse ni des accents.
     *
     * @param list<string> $headers
     */
    private static function find(string $name, int $index, array $headers): ?int
    {
        $name = mb_substr($name, 0, self::MAX_HEADER);
        $cut = array_map(static fn (string $header): string => mb_substr($header, 0, self::MAX_HEADER), $headers);
        if (($cut[$index] ?? null) === $name) {
            return $index;
        }
        $exact = array_search($name, $cut, true);
        if ($exact !== false) {
            return (int) $exact;
        }
        $wanted = EdrCsvImport::normalizeHeader($name);
        $close = $wanted === '' ? false
            : array_search($wanted, array_map([EdrCsvImport::class, 'normalizeHeader'], $cut), true);

        return $close === false ? null : (int) $close;
    }
}
