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

use RuntimeException;

/**
 * Issue #1800 : écriture d'un fichier de sauvegarde des données du plugin, PHP pur.
 *
 * Format : JSON Lines compressé par gzip (`.jsonl.gz`), une ligne par enregistrement, écrit au fil de
 * l'eau (aucune table n'est chargée entière en mémoire) :
 * - en-tête `{"format": "grcmanager-data-backup", "format_version": 1, ...}` ;
 * - par table : `{"table": ..., "mode": ..., "columns": [...]}`, puis une ligne `{"r": [...]}` par
 *   enregistrement, puis `{"end": <table>, "rows": <nombre>}` ;
 * - fin : `{"complete": true, "tables": <nombre>, "rows": <nombre>}`. Sans cette ligne, le fichier est
 *   tronqué et la restauration le refuse.
 *
 * Les valeurs sont recopiées telles qu'elles sont en base : un secret chiffré par la clé de GLPI
 * (GLPIKey) reste chiffré. Une valeur qui n'est pas de l'UTF-8 valide (colonne binaire) est écrite
 * `{"b64": "..."}`. Le fichier est d'abord écrit sous un nom temporaire, puis renommé : un fichier
 * présent sous son nom définitif est toujours complet.
 */
final class BackupFileWriter
{
    public const FORMAT = 'grcmanager-data-backup';
    public const FORMAT_VERSION = 1;

    /** @var resource|null */
    private $handle;
    private string $temporary;
    private ?string $table = null;
    private int $tableRows = 0;
    private int $tables = 0;
    private int $rows = 0;

    /**
     * @param array<string, scalar|null> $header informations de l'en-tête (version du plugin, date...)
     */
    public function __construct(private readonly string $path, array $header, int $level = 6)
    {
        $this->temporary = $path . '.part';
        $handle = @gzopen($this->temporary, 'wb' . max(1, min(9, $level)));
        if ($handle === false) {
            throw new RuntimeException('Cannot create the backup file ' . $this->temporary);
        }
        $this->handle = $handle;
        $this->line(['format' => self::FORMAT, 'format_version' => self::FORMAT_VERSION] + $header);
    }

    /**
     * @param list<string> $columns
     */
    public function beginTable(string $table, string $mode, array $columns): void
    {
        if ($this->table !== null) {
            $this->endTable();
        }
        $this->table = $table;
        $this->tableRows = 0;
        $this->line(['table' => $table, 'mode' => $mode, 'columns' => $columns]);
    }

    /**
     * @param array<array-key, mixed> $values valeurs dans l'ordre des colonnes de beginTable()
     */
    public function row(array $values): void
    {
        if ($this->table === null) {
            throw new RuntimeException('Row written outside a table');
        }
        $encoded = [];
        foreach (array_values($values) as $value) {
            $encoded[] = self::encodeValue($value);
        }
        $this->line(['r' => $encoded]);
        $this->tableRows++;
        $this->rows++;
    }

    /**
     * Termine le fichier et le renomme sous son nom définitif.
     *
     * @return array{tables: int, rows: int}
     */
    public function finish(): array
    {
        if ($this->table !== null) {
            $this->endTable();
        }
        $this->line(['complete' => true, 'tables' => $this->tables, 'rows' => $this->rows]);
        $handle = $this->handle;
        $this->handle = null;
        if ($handle === null || !gzclose($handle)) {
            $this->removeTemporary();
            throw new RuntimeException('Cannot close the backup file ' . $this->temporary);
        }
        if (!@rename($this->temporary, $this->path)) {
            $this->removeTemporary();
            throw new RuntimeException('Cannot rename the backup file to ' . $this->path);
        }
        @chmod($this->path, 0640);

        return ['tables' => $this->tables, 'rows' => $this->rows];
    }

    /** Abandonne l'écriture : le fichier temporaire est supprimé, aucun fichier n'est laissé. */
    public function abort(): void
    {
        if ($this->handle !== null) {
            @gzclose($this->handle);
            $this->handle = null;
        }
        $this->removeTemporary();
    }

    public function __destruct()
    {
        $this->abort();
    }

    /**
     * Le fichier temporaire est un chemin construit par le plugin (dossier des sauvegardes et nom
     * horodaté, suffixe « .part »), jamais une donnée saisie par un utilisateur.
     */
    private function removeTemporary(): void
    {
        if (is_file($this->temporary)) {
            unlink($this->temporary); // nosemgrep: php.lang.security.unlink-use.unlink-use
        }
    }

    public static function encodeValue(mixed $value): mixed
    {
        if ($value === null || is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }
        $value = (string) $value;

        return preg_match('//u', $value) === 1 ? $value : ['b64' => base64_encode($value)];
    }

    private function endTable(): void
    {
        $this->line(['end' => $this->table, 'rows' => $this->tableRows]);
        $this->table = null;
        $this->tables++;
    }

    /** @param array<string, mixed> $data */
    private function line(array $data): void
    {
        if ($this->handle === null) {
            throw new RuntimeException('Backup file already closed');
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $written = gzwrite($this->handle, $json);
        if ($written === false || $written < strlen($json)) {
            throw new RuntimeException('Cannot write the backup file ' . $this->temporary . ' (disk full?)');
        }
    }
}
