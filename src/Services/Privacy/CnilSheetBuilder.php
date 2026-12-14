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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

/**
 * Issue #1494 : lignes d'une feuille en construction (fiche de registre du modèle de la CNIL), avec
 * les indices des lignes de titre à mettre en gras.
 */
final class CnilSheetBuilder
{
    /** @var list<list<string|null>> */
    private array $rows = [];

    /** @var list<int> */
    private array $titles = [];

    /**
     * @param list<string|null> $cells
     */
    public function row(array $cells): void
    {
        $this->rows[] = array_values($cells);
    }

    /**
     * @param list<string|null> $cells
     */
    public function title(array $cells): void
    {
        $this->titles[] = count($this->rows);
        $this->row($cells);
    }

    public function blank(): void
    {
        $this->rows[] = [];
    }

    /**
     * @return list<list<string|null>>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    /**
     * @return list<int>
     */
    public function titles(): array
    {
        return $this->titles;
    }
}
