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
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\PolicyCatalog;
use GlpiPlugin\Grcmanager\PolicyConsultation;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyCatalogRules;
use Html;
use Session;

/**
 * Issue #1783 (lot 2) : types de politique du catalogue de « Mes politiques ».
 * Issue #1826 : durée de conservation du journal de consultation des politiques.
 */
final class PolicyLibraryTypesBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 55;
    }

    public static function after(): string
    {
        return 'OperatingProcedures';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_policy_library_types.html.twig';
    }

    public static function anchors(): array
    {
        return ['grc-policy-library-types-config'];
    }

    public static function data(): array
    {
        return [
            'policy_library_types'          => PolicyCatalog::configForm(),
            'policy_consultation_retention' => PolicyConsultation::retentionConfig(),
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_policy_library_types']) && !isset($_POST['update_policy_consultation_retention'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (isset($_POST['update_policy_consultation_retention'])) {
            // Issue #1826 : durée de conservation du journal de consultation.
            PolicyConsultation::saveRetention($_POST['policy_consultation_retention_days'] ?? null);
        } else {
            PolicyCatalog::saveTypes(PolicyCatalogRules::fromForm(
                (array) ($_POST['policy_library_types'] ?? []),
                is_string($_POST['policy_library_type_others'] ?? null) ? $_POST['policy_library_type_others'] : ''
            ));
        }
        Html::back(); // never : revient sur l'onglet
    }
}
