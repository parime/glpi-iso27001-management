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
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;
use Html;
use Session;

/**
 * Issue #541 : estimation financière des risques (onglet « Risques ») : activation, désactivée par
 * défaut (choix de méthode), et devise des montants. Réglages seulement : la saisie est sur la
 * fiche du risque (onglet « Estimation financière »).
 */
final class FinancialEstimateBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-financial-estimate-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 16;
    }

    public static function after(): string
    {
        return 'LossCriteria';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_financial_estimate.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $settings = FinancialEstimateSettings::load();

        return [
            'financial_estimate_enabled'  => $settings['enabled'],
            'financial_estimate_currency' => $settings['currency'],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_financial_estimate'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $valid = FinancialEstimateSettings::save(
            !empty($_POST['financial_estimate_enabled']),
            $_POST['financial_estimate_currency'] ?? ''
        );
        if ($valid) {
            Session::addMessageAfterRedirect(htmlescape(__('Financial estimate settings saved.', 'grcmanager')));
        } else {
            Session::addMessageAfterRedirect(
                htmlescape(__('The currency must be a three-letter ISO 4217 code, such as EUR or USD.', 'grcmanager')),
                false,
                ERROR
            );
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
