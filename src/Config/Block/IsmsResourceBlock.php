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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\IsmsResources;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceRules;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceSettings;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;
use Session;
use Toolbox;

/**
 * Issue #1865 : réglages des ressources du SMSI : devise (la même que l'estimation financière des
 * risques), mois de début d'exercice et jours travaillés par an.
 */
final class IsmsResourceBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-isms-resource-config';

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 17;
    }

    public static function after(): string
    {
        return 'IsmsRoles';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_isms_resource.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'isms_resource' => [
                'currency'     => FinancialEstimateSettings::currency(),
                'start_month'  => IsmsResourceSettings::startMonth(),
                'months'       => Toolbox::getMonthsOfYearArray(),
                'working_days' => IsmsResourceSettings::workingDays(),
                'min_days'     => IsmsResourceRules::MIN_WORKING_DAYS,
                'max_days'     => IsmsResourceRules::MAX_WORKING_DAYS,
                'page_url'     => IsmsResources::canView() ? IsmsResources::getSearchURL() : '',
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_isms_resource_config'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        IsmsResourceSettings::save(
            $_POST['isms_resource_start_month'] ?? null,
            $_POST['isms_resource_working_days'] ?? null
        );
        // Une devise invalide garde la précédente.
        $valid = FinancialEstimateSettings::save(
            FinancialEstimateSettings::enabled(),
            $_POST['isms_resource_currency'] ?? ''
        );
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => ['isms_resource']]);
        if ($valid) {
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        } else {
            Session::addMessageAfterRedirect(
                htmlescape(__('The currency must be a three-letter ISO 4217 code, such as EUR or USD.', 'grcmanager')),
                false,
                ERROR
            );
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
