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

namespace GlpiPlugin\Grcmanager\Services\Itsm;

use Config;
use GlpiPlugin\Grcmanager\AuditLog;

/**
 * Issue #1901 : valeurs proposées à la création d'un accord de service (configuration du plugin, onglet
 * des référentiels). Un accord existant n'est jamais modifié par ces réglages.
 */
final class ServiceAgreementConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const REPORT_KEY = 'service_agreement_report_months';
    public const REVIEW_KEY = 'service_agreement_review_months';
    public const TARGET_KEY = 'service_agreement_target_rate';

    /** @return array{report_months: int, review_months: int, target_rate: float|null} */
    public static function load(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT, [self::REPORT_KEY, self::REVIEW_KEY, self::TARGET_KEY]);

        return [
            'report_months' => ServiceAgreementRules::months($values[self::REPORT_KEY] ?? 3),
            'review_months' => ServiceAgreementRules::months($values[self::REVIEW_KEY] ?? 12),
            'target_rate'   => ServiceAgreementRules::target($values[self::TARGET_KEY] ?? ''),
        ];
    }

    /** @param array<string, mixed> $input */
    public static function save(array $input): void
    {
        $settings = [
            self::REPORT_KEY => (string) ServiceAgreementRules::months($input[self::REPORT_KEY] ?? 3),
            self::REVIEW_KEY => (string) ServiceAgreementRules::months($input[self::REVIEW_KEY] ?? 12),
            self::TARGET_KEY => (string) (ServiceAgreementRules::target($input[self::TARGET_KEY] ?? '') ?? ''),
        ];
        Config::setConfigurationValues(self::CONTEXT, $settings);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $settings]);
    }
}
