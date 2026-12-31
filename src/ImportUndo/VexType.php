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

namespace GlpiPlugin\Grcmanager\ImportUndo;

use GlpiPlugin\Grcmanager\Install\SbomTables;
use GlpiPlugin\Grcmanager\ProductSbom;

/** Déclarations VEX ajoutées ou remplacées par l'import d'une nomenclature ou d'un document VEX. */
final class VexType extends SbomType
{
    /** Pas de classe GLPI : nom gardé dans le journal. */
    public const KEY = 'VexStatement';

    public function key(): string
    {
        return self::KEY;
    }

    public function table(): string
    {
        return SbomTables::VEX;
    }

    public function describe(array $row): array
    {
        return [
            'name' => trim(sprintf(
                __('VEX %1$s %2$s', 'grcmanager'),
                $row['vulnerability_id'],
                $row['component']
            )),
            'url'  => $this->ownerUrl($row),
        ];
    }

    public function extraLinks(array $ids): array
    {
        return [];
    }

    public function delete(int $id): bool
    {
        ProductSbom::deleteStatement($id);

        return true;
    }

    public function restore(int $id, array $values): bool
    {
        global $DB;

        return (bool) $DB->update(SbomTables::VEX, $values, ['id' => $id]);
    }

    /** Une déclaration est un tout : modifiée depuis, elle reste telle quelle. */
    public function held(array $row, array $current, array $restore, array $touched): array
    {
        return $touched !== [] ? array_fill_keys(array_keys($restore), self::HELD_TOUCHED) : [];
    }

    public function fieldLabel(string $field): string
    {
        return match ($field) {
            'status'        => __('Status', 'grcmanager'),
            'justification' => __('Justification', 'grcmanager'),
            'detail'        => __('Details', 'grcmanager'),
            'source'        => __('Source', 'grcmanager'),
            default         => '',
        };
    }

    public function fieldValue(string $field, mixed $value): string
    {
        $labels = match ($field) {
            'status'        => ProductSbom::statusLabels(),
            'justification' => ProductSbom::justificationLabels(),
            'source'        => ProductSbom::sourceLabels(),
            default         => [],
        };

        return (string) ($labels[(string) $value] ?? parent::fieldValue($field, $value));
    }
}
