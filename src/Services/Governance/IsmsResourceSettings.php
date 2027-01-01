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

namespace GlpiPlugin\Grcmanager\Services\Governance;

use Config;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceRules as Rules;

/**
 * Issue #1865 : réglages des ressources du SMSI (page de configuration du plugin) : mois de début
 * d'exercice et jours travaillés par an d'une personne. La devise est celle des montants du plugin
 * (FinancialEstimateSettings), pour ne jamais en avoir deux.
 */
final class IsmsResourceSettings
{
    private const CONTEXT = 'plugin:grcmanager';
    public const START_MONTH = 'isms_resources_start_month';
    public const WORKING_DAYS = 'isms_resources_working_days';

    /** Mois de début d'exercice, demandé pour chaque action : lu une fois par page. */
    private static ?int $startMonth = null;

    public static function startMonth(): int
    {
        return self::$startMonth ??= Rules::normalizeStartMonth(
            Config::getConfigurationValues(self::CONTEXT, [self::START_MONTH])[self::START_MONTH] ?? null
        );
    }

    public static function workingDays(): int
    {
        $values = Config::getConfigurationValues(self::CONTEXT, [self::WORKING_DAYS]);

        return Rules::normalizeWorkingDays($values[self::WORKING_DAYS] ?? null);
    }

    public static function save(mixed $startMonth, mixed $workingDays): void
    {
        Config::setConfigurationValues(self::CONTEXT, [
            self::START_MONTH  => (string) Rules::normalizeStartMonth($startMonth),
            self::WORKING_DAYS => (string) Rules::normalizeWorkingDays($workingDays),
        ]);
        self::$startMonth = null;
    }

    /** Exercice en cours. */
    public static function currentYear(): int
    {
        $today = date('Y-m-d');

        return Rules::yearOf($today, self::startMonth()) ?? (int) date('Y');
    }

    /** Suppression à la désinstallation. */
    public static function uninstall(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, [self::START_MONTH, self::WORKING_DAYS]);
        self::$startMonth = null;
    }
}
