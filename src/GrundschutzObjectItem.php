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

use CommonGLPI;
use GlpiPlugin\Grcmanager\Install\GrundschutzTables;
use GlpiPlugin\Grcmanager\Traits\RegisterItemsTrait;
use Location;

/**
 * Issue #1873 : applications, processus, matériels, lieux et fournisseurs de GLPI que regroupe un objet cible
 * d'IT-Grundschutz (des éléments semblables se vérifient ensemble).
 */
final class GrundschutzObjectItem extends CommonGLPI
{
    use RegisterItemsTrait;

    public const RECORD = GrundschutzObject::class;
    public const RECORD_FK = 'plugin_grcmanager_grundschutzobjects_id';

    public static function getTypeName($nb = 0)
    {
        return __('GLPI items', 'grcmanager');
    }

    protected static function itemsTable(): string
    {
        return GrundschutzTables::ITEMS;
    }

    /** @return list<string> */
    public static function itemtypes(): array
    {
        return array_values(array_unique([
            ...BusinessProcessItem::getItemtypes(), BusinessProcess::class, Location::class,
        ]));
    }

    protected static function texts(): array
    {
        return [
            'intro'  => __(
                'Applications, business processes, devices, locations or suppliers that this target object stands '
                    . 'for. Group similar items: ten identical workstations are checked once.',
                'grcmanager'
            ),
            'empty'  => __('No item to show.', 'grcmanager'),
            'hidden' => __('Some items are not shown: you do not have the right to see them.', 'grcmanager'),
        ];
    }
}
