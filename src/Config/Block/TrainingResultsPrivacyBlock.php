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
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Training\ResultsPrivacy;
use GlpiPlugin\Grcmanager\TrainingResultsPrivacy;
use Session;

/**
 * Issue #1426 : seuil minimal de répondants des formations, sous lequel les taux de réussite et
 * les statistiques par question sont masqués (pages, tableau de bord, PDF et CSV). Réglage
 * seulement : les résultats se lisent sur la fiche des formations.
 */
final class TrainingResultsPrivacyBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-training-results-privacy-config';

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 36;
    }

    public static function after(): string
    {
        return 'TrainingReminders';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_training_results_privacy.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'training_privacy' => [
                'min_respondents' => TrainingResultsPrivacy::minRespondents(),
                'lowest'          => ResultsPrivacy::MIN_RESPONDENTS_LOWEST,
                'highest'         => ResultsPrivacy::MIN_RESPONDENTS_HIGHEST,
                'default'         => ResultsPrivacy::DEFAULT_MIN_RESPONDENTS,
                'key'             => TrainingResultsPrivacy::CONFIG_KEY,
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_training_results_privacy'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        TrainingResultsPrivacy::saveMinRespondents($_POST);
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
