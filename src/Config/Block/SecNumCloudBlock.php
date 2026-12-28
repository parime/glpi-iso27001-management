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
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudConfig;

/**
 * Issue #1813 : perspective du référentiel SecNumCloud (prestataire ou client), affichée quand le
 * référentiel est actif.
 */
final class SecNumCloudBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-secnumcloud-config';

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 75;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_secnumcloud.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $enabled = FrameworkConfig::isEnabled(FrameworkSelection::SECNUMCLOUD);

        return ['secnumcloud' => [
            'enabled'     => $enabled,
            'perspective' => $enabled ? SecNumCloudConfig::perspective() : '',
            'provider'    => SecNumCloudCatalogDefaults::PERSPECTIVE_PROVIDER,
            'customer'    => SecNumCloudCatalogDefaults::PERSPECTIVE_CUSTOMER,
            'provider_count' => count(SecNumCloudCatalogDefaults::REQUIREMENTS),
            'customer_count' => count(SecNumCloudCatalogDefaults::CUSTOMER_CHECKS),
        ]];
    }
}
