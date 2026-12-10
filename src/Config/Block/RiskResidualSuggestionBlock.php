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
use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionRules;
use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionSettings;
use Html;
use Session;

/**
 * Issue #1444 : réglages de la cotation résiduelle proposée (onglet « Risques », après la
 * validation des modifications de cotation) : affichage de la proposition et baisse maximale de la
 * probabilité. La formule est rappelée dans le bloc ; la proposition se consulte sur la fiche du
 * risque.
 */
final class RiskResidualSuggestionBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-risk-residual-suggestion-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 13;
    }

    public static function after(): string
    {
        return 'RiskRatingApproval';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_risk_residual_suggestion.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'risk_residual_suggestion' => [
                'enabled'   => ResidualSuggestionSettings::isEnabled(),
                'max_steps' => ResidualSuggestionSettings::maxSteps(),
                'choices'   => range(ResidualSuggestionRules::MIN_MAX_STEPS, ResidualSuggestionRules::MAX_MAX_STEPS),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_risk_residual_suggestion'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        ResidualSuggestionSettings::save(
            !empty($_POST['risk_residual_suggestion_enabled']),
            ResidualSuggestionRules::normalizeMaxSteps($_POST['risk_residual_suggestion_max_steps'] ?? null)
        );
        Session::addMessageAfterRedirect(htmlescape(__('Suggested residual risk settings saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
