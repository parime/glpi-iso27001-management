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

namespace GlpiPlugin\Grcmanager\Tests\Navigation\Core;

/** Issue #1949 : base de données vide. */
class FakeDatabase
{
    /** @return \ArrayIterator<int, array<string, mixed>> */
    public function request(mixed ...$criteria): \ArrayIterator
    {
        return new \ArrayIterator([]);
    }

    public function tableExists(string $table): bool
    {
        return false;
    }

    public function fieldExists(string $table, string $field): bool
    {
        return false;
    }
}
