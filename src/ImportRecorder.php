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

use CommonDBTM;
use GlpiPlugin\Grcmanager\ImportUndo\ImportedType;
use GlpiPlugin\Grcmanager\Services\Import\ImportChanges;

/**
 * Suit un import confirmé pour le journal (ImportJournal), quel que soit le type importé :
 *
 * 1. watch() avant l'import : valeurs des éléments qu'il peut modifier ;
 * 2. collect() après : un élément qui n'était pas suivi est créé, un autre est modifié si ses valeurs ont changé ;
 * 3. save() : une ligne dans le journal, si l'import a changé quelque chose.
 */
final class ImportRecorder
{
    /** @var array<string, array<int, array<string, mixed>>> valeurs avant l'import */
    private array $before = [];

    /** @var array<string, list<int>> */
    private array $created = [];

    /** @var array<string, array<int, array<string, array{old: mixed, new: mixed}>>> */
    private array $changed = [];

    public function __construct(private readonly string $kind)
    {
    }

    /** @param list<int> $ids */
    public function watch(string $type, array $ids): void
    {
        $this->before[$type] = (ImportedType::get($type)?->values($ids) ?? []) + ($this->before[$type] ?? []);
    }

    /** @param list<int> $ids */
    public function collect(string $type, array $ids): void
    {
        $before = $this->before[$type] ?? [];
        foreach (ImportedType::get($type)?->values($ids) ?? [] as $id => $after) {
            if (!isset($before[$id])) {
                $this->created[$type][] = $id;
                continue;
            }
            $changes = ImportChanges::diff($before[$id], $after);
            if ($changes !== []) {
                $this->changed[$type][$id] = $changes;
            }
        }
    }

    /**
     * @param CommonDBTM|null $owner fiche à laquelle l'import appartient (campagne, application, fournisseur)
     * @param string $note ce que l'annulation ne pourra pas remettre (ImportedType::noteLabel())
     * @param int $completed éléments modifiés que l'annulation ne traite pas
     * @return int identifiant, 0 si l'import n'a rien changé
     */
    public function save(string $file, ?CommonDBTM $owner = null, string $note = '', int $completed = 0): int
    {
        return ImportJournal::record($this->kind, $this->created, $this->changed, $file, $owner, $note, $completed);
    }
}
