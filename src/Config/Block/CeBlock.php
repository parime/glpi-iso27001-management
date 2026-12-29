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

use GlpiPlugin\Grcmanager\CeRequirement;
use GlpiPlugin\Grcmanager\Config\EntityRegisterBlock;
use GlpiPlugin\Grcmanager\Services\CyberEssentials\CeRules;

/**
 * Issue #1884 : entités GLPI suivies pour Cyber Essentials, avec le périmètre évalué. Affiché quand le
 * référentiel est coché.
 */
final class CeBlock extends EntityRegisterBlock
{
    public static function order(): int
    {
        return 77;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_ce.html.twig';
    }

    public static function anchors(): array
    {
        return [CeRules::CONFIG_ANCHOR];
    }

    public static function data(): array
    {
        $enabled = CeRequirement::isFrameworkEnabled();

        return [
            'ce_enabled'  => $enabled,
            'ce_entities' => $enabled ? CeRequirement::configRows() : [],
            'ce_scopes'   => CeRequirement::scopeLabels(),
        ];
    }

    protected static function register(): string
    {
        return CeRequirement::class;
    }

    protected static function field(): string
    {
        return 'ce_scope';
    }

    protected static function action(): string
    {
        return 'update_ce_entities';
    }

    protected static function savedMessage(int $created): string
    {
        return sprintf(__('Scope saved; %d requirement record(s) created.', 'grcmanager'), $created);
    }
}
