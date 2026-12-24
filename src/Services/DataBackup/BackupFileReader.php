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

namespace GlpiPlugin\Grcmanager\Services\DataBackup;

use Generator;
use RuntimeException;

/**
 * Issue #1800 : lecture d'un fichier écrit par BackupFileWriter, au fil de l'eau, PHP pur.
 *
 * header() lit l'en-tête ; tables() parcourt les tables, chacune avec un générateur de ses lignes
 * (valeurs décodées, associées aux noms de colonnes). Toute incohérence (format inconnu, ligne
 * illisible, nombre de lignes différent de celui annoncé, fin absente) lève une RuntimeException :
 * un fichier tronqué ou modifié n'est jamais restauré à moitié sans qu'on le sache.
 */
final class BackupFileReader
{
    /** @var array<string, mixed>|null */
    private ?array $header = null;

    public function __construct(private readonly string $path)
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Backup file not found or not readable: ' . $path);
        }
    }

    /** @return array<string, mixed> */
    public function header(): array
    {
        if ($this->header === null) {
            $handle = $this->open();
            try {
                $this->header = $this->readHeader($handle);
            } finally {
                gzclose($handle);
            }
        }

        return $this->header;
    }

    /**
     * Parcourt les tables du fichier. Pour chacune : nom, mode, colonnes et lignes. Les lignes d'une
     * table doivent être consommées (ou abandonnées) avant de passer à la table suivante.
     *
     * @return Generator<int, array{
     *     table: string,
     *     mode: string,
     *     columns: list<string>,
     *     rows: Generator<int, array<string, mixed>>
     * }>
     */
    public function tables(): Generator
    {
        $handle = $this->open();
        try {
            $this->header = $this->readHeader($handle);
            $complete = false;
            while (($line = $this->next($handle)) !== null) {
                if (isset($line['complete'])) {
                    $complete = true;
                    break;
                }
                if (
                    !isset($line['table'], $line['columns'])
                    || !is_string($line['table'])
                    || !is_array($line['columns'])
                ) {
                    throw new RuntimeException('Unexpected line in the backup file (table expected)');
                }
                $table = $line['table'];
                $columns = array_values(array_map('strval', $line['columns']));
                $state = ['done' => false];
                $rows = $this->rows($handle, $table, $columns, $state);
                yield [
                    'table'   => $table,
                    'mode'    => (string) ($line['mode'] ?? 'replace'),
                    'columns' => $columns,
                    'rows'    => $rows,
                ];
                // Lignes non consommées par l'appelant : on les lit pour avancer jusqu'à la table suivante.
                // (pas de foreach : un générateur déjà entamé ne se rembobine pas).
                while (!$state['done'] && $rows->valid()) {
                    $rows->next();
                }
            }
            if (!$complete) {
                throw new RuntimeException('Incomplete backup file (end marker missing): ' . $this->path);
            }
        } finally {
            gzclose($handle);
        }
    }

    public static function decodeValue(mixed $value): mixed
    {
        if (is_array($value) && isset($value['b64']) && is_string($value['b64'])) {
            $decoded = base64_decode($value['b64'], true);
            if ($decoded === false) {
                throw new RuntimeException('Invalid base64 value in the backup file');
            }

            return $decoded;
        }
        if (is_array($value)) {
            throw new RuntimeException('Unexpected value in the backup file');
        }

        return $value;
    }

    /**
     * @param resource $handle
     * @param list<string> $columns
     * @param array{done: bool} $state
     * @return Generator<int, array<string, mixed>>
     */
    private function rows($handle, string $table, array $columns, array &$state): Generator
    {
        $count = 0;
        while (($line = $this->next($handle)) !== null) {
            if (array_key_exists('r', $line)) {
                if (!is_array($line['r']) || count($line['r']) !== count($columns)) {
                    throw new RuntimeException('Row with a wrong number of values in table ' . $table);
                }
                $values = array_map([self::class, 'decodeValue'], array_values($line['r']));
                $count++;
                yield array_combine($columns, $values);
                continue;
            }
            if (($line['end'] ?? null) === $table) {
                if ((int) ($line['rows'] ?? -1) !== $count) {
                    throw new RuntimeException('Row count mismatch in table ' . $table);
                }
                $state['done'] = true;

                return;
            }
            throw new RuntimeException('Unexpected line in table ' . $table);
        }
        throw new RuntimeException('Incomplete backup file: table ' . $table . ' is not terminated');
    }

    /**
     * @param resource $handle
     * @return array<string, mixed>
     */
    private function readHeader($handle): array
    {
        $header = $this->next($handle);
        if (
            $header === null
            || ($header['format'] ?? null) !== BackupFileWriter::FORMAT
            || (int) ($header['format_version'] ?? 0) !== BackupFileWriter::FORMAT_VERSION
        ) {
            throw new RuntimeException('Not a GRC Manager data backup file: ' . $this->path);
        }

        return $header;
    }

    /** @return resource */
    private function open()
    {
        $handle = @gzopen($this->path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot open the backup file ' . $this->path);
        }

        return $handle;
    }

    /**
     * @param resource $handle
     * @return array<string, mixed>|null
     */
    private function next($handle): ?array
    {
        $raw = gzgets($handle);
        if ($raw === false) {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('Unreadable line in the backup file ' . $this->path);
        }

        return $data;
    }
}
