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

use GlpiPlugin\Grcmanager\C5Requirement;
use GlpiPlugin\Grcmanager\Config\EntityRegisterBlock;
use GlpiPlugin\Grcmanager\Services\C5\C5Rules;

/**
 * Issue #1872 : rôle de chaque entité GLPI pour le registre BSI C5 (prestataire cloud ou client).
 * Affiché quand le référentiel est coché.
 */
final class C5Block extends EntityRegisterBlock
{
    public static function order(): int
    {
        return 75;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_c5.html.twig';
    }

    public static function anchors(): array
    {
        return [C5Rules::CONFIG_ANCHOR];
    }

    public static function data(): array
    {
        $enabled = C5Requirement::isFrameworkEnabled();

        return [
            'c5_enabled'    => $enabled,
            'c5_entities'   => $enabled ? C5Requirement::configRows() : [],
            'c5_roles'      => C5Requirement::roleLabels(),
        ];
    }

    protected static function register(): string
    {
        return C5Requirement::class;
    }

    protected static function field(): string
    {
        return 'c5_role';
    }

    protected static function action(): string
    {
        return 'update_c5_entities';
    }

    protected static function savedMessage(int $created): string
    {
        return sprintf(__('Role saved; %d criterion record(s) created.', 'grcmanager'), $created);
    }
}
