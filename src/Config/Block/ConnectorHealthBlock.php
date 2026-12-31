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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Config\ConnectorHealth;

/**
 * En tête de l'onglet Connecteurs : état de la dernière lecture de chaque connecteur réglé, raison d'un
 * échec et étape suivante. Lecture seule, aucun formulaire.
 */
final class ConnectorHealthBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-connector-health';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 1;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_connector_health.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['connector_health' => array_map(
            static fn (array $row): array => $row + ['url' => ConfigTabs::anchorUrl($row['anchor'])],
            ConnectorHealth::rows()
        )];
    }
}
