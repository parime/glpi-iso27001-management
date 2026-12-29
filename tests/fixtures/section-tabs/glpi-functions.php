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

/*
 * Issue #1949 : fonctions globales de GLPI appelées en lisant le menu du plugin (SectionTabsWidthTest).
 * Les traductions viennent du catalogue courant (PoCatalog).
 */

use GlpiPlugin\Grcmanager\Tests\Navigation\PoCatalog;

function __(string $text, string $domain = 'glpi'): string
{
    return PoCatalog::current()->translate($text);
}

function _x(string $context, string $text, string $domain = 'glpi'): string
{
    return PoCatalog::current()->translate($text, $context);
}

function _n(string $singular, string $plural, int $number, string $domain = 'glpi'): string
{
    return PoCatalog::current()->translatePlural($singular, $plural, $number);
}

function _nx(string $context, string $singular, string $plural, int $number, string $domain = 'glpi'): string
{
    return PoCatalog::current()->translatePlural($singular, $plural, $number, $context);
}

function countElementsInTable(mixed $table, mixed $condition = []): int
{
    return 0;
}
