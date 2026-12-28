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

namespace GlpiPlugin\Grcmanager\Services\Control;

use Config;

/**
 * Issue #1813 : perspective du référentiel SecNumCloud, choisie dans l'onglet Référentiels de la
 * configuration : prestataire (toutes les exigences) ou client (points à vérifier chez son
 * prestataire qualifié). Prestataire tant que rien n'est enregistré.
 */
final class SecNumCloudConfig
{
    public const CONFIG_KEY = 'secnumcloud_perspective';

    /** lu une fois par requête, oublié à l'enregistrement */
    private static ?string $perspective = null;

    public static function perspective(): string
    {
        if (self::$perspective === null) {
            $values = Config::getConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [self::CONFIG_KEY]);
            self::$perspective = SecNumCloudCatalogDefaults::normalizePerspective($values[self::CONFIG_KEY] ?? null);
        }

        return self::$perspective;
    }

    public static function isCustomer(): bool
    {
        return self::perspective() === SecNumCloudCatalogDefaults::PERSPECTIVE_CUSTOMER;
    }

    /** Enregistre la perspective (valeur inconnue : prestataire) et la renvoie. */
    public static function save(mixed $perspective): string
    {
        $perspective = SecNumCloudCatalogDefaults::normalizePerspective($perspective);
        Config::setConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [self::CONFIG_KEY => $perspective]);
        self::$perspective = $perspective;

        return $perspective;
    }

    public static function reset(): void
    {
        self::$perspective = null;
    }
}
