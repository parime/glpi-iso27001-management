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
use GlpiPlugin\Grcmanager\Install\Iec62443ZoneTables;
use GlpiPlugin\Grcmanager\Traits\RegisterItemsTrait;

/**
 * Issue #1871 : équipements de GLPI rattachés à une zone ou à un conduit IEC 62443 (onglet
 * « Équipements » de la fiche). Mêmes types que le registre des risques.
 */
final class Iec62443ZoneItem extends CommonGLPI
{
    use RegisterItemsTrait;

    public const RECORD = Iec62443Zone::class;
    public const RECORD_FK = 'plugin_grcmanager_iec62443zones_id';

    public static function getTypeName($nb = 0)
    {
        return __('Devices', 'grcmanager');
    }

    protected static function itemsTable(): string
    {
        return Iec62443ZoneTables::ITEMS;
    }

    /** @return list<string> */
    public static function itemtypes(): array
    {
        return array_values(Risk::getLinkableItemtypes());
    }

    protected static function texts(): array
    {
        return [
            'intro'  => __(
                'Devices of this zone or conduit: controllers, workstations, network devices. A controller is '
                    . 'usually recorded in GLPI as a device (peripheral) or as an asset type of your own.',
                'grcmanager'
            ),
            'empty'  => __('No device to show.', 'grcmanager'),
            'hidden' => __('Some devices are not shown: you do not have the right to see them.', 'grcmanager'),
        ];
    }
}
