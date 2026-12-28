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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\EnergyNormalisation;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyBaselineModel;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;

/** Issue #1902 : seuil de R² des références énergétiques normalisées (ISO 50001). */
final class EnergyBaselineBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-energy-baseline-config';

    public static function tab(): string
    {
        return 'controls';
    }

    public static function order(): int
    {
        return 97;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_energy_baseline.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    /** Norme inactive : le réglage n'apparaît pas. */
    public static function canView(): bool
    {
        return parent::canView() && ActiveStandards::isActive(StandardRules::ISO50001);
    }

    public static function data(): array
    {
        return [
            'energy_baseline' => [
                'min_r2'  => (int) round(100 * EnergyNormalisation::minR2()),
                'default' => (int) round(100 * EnergyBaselineModel::DEFAULT_MIN_R2),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_energy_baseline'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $percent = $_POST['energy_baseline_min_r2'] ?? null;
        EnergyNormalisation::saveMinR2(is_numeric($percent) ? (float) $percent / 100 : null);
        Session::addMessageAfterRedirect(htmlescape(__('Energy baseline settings saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
