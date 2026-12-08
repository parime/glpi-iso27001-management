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
use GlpiPlugin\Grcmanager\Services\Risk\MonteCarloRules;
use GlpiPlugin\Grcmanager\Services\Risk\MonteCarloSettings;
use Html;
use Session;

/**
 * Issue #1183 : simulation de Monte-Carlo (onglet « Risques »), juste après l'estimation financière :
 * nombre d'années simulées et graine des tirages. Réglages seulement : la simulation elle-même est
 * dans la rubrique « Analyses de risques ».
 */
final class MonteCarloBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-montecarlo-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 17;
    }

    public static function after(): string
    {
        return 'FinancialEstimate';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_montecarlo.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $settings = MonteCarloSettings::load();

        return [
            'montecarlo_iterations'     => $settings['iterations'],
            'montecarlo_seed'           => $settings['seed'],
            'montecarlo_iterations_min' => MonteCarloRules::ITERATIONS_MIN,
            'montecarlo_iterations_max' => MonteCarloRules::ITERATIONS_MAX,
            'montecarlo_seed_max'       => MonteCarloRules::SEED_MAX,
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_montecarlo'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        MonteCarloSettings::save($_POST['montecarlo_iterations'] ?? null, $_POST['montecarlo_seed'] ?? null);
        Session::addMessageAfterRedirect(htmlescape(__('Monte Carlo simulation settings saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
