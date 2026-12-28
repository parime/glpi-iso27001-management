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
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAvailabilityRules as Availability;

/**
 * Issue #1900 : réglages de la disponibilité et de la capacité des services (configuration du plugin,
 * onglet des référentiels). Ce sont des valeurs proposées ou des délais ; aucun ne change un mois déjà
 * confirmé.
 */
final class ServiceAssuranceConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const TARGET = 'service_assurance_target';

    /** Réglages numériques : clé => [minimum, maximum, défaut]. */
    public const NUMBERS = [
        'service_assurance_months'         => [3, 24, 12],
        'service_assurance_threshold'      => [1, 100, 80],
        'service_assurance_measure_months' => [1, 24, 3],
        'service_assurance_horizon_months' => [1, 36, 6],
        'service_assurance_review_months'  => [1, 36, 12],
    ];

    /**
     * @return array{months: int, threshold: int, measure_months: int, horizon_months: int,
     *     review_months: int, target: int|null}
     */
    public static function load(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT, [self::TARGET, ...array_keys(self::NUMBERS)]);
        $number = static fn (string $name): int
            => self::number('service_assurance_' . $name, $values['service_assurance_' . $name] ?? null);

        return [
            'months'         => $number('months'),
            'threshold'      => $number('threshold'),
            'measure_months' => $number('measure_months'),
            'horizon_months' => $number('horizon_months'),
            'review_months'  => $number('review_months'),
            'target'         => Availability::parseRate($values[self::TARGET] ?? ''),
        ];
    }

    /** @param array<string, mixed> $input */
    public static function save(array $input): void
    {
        $target = Availability::parseRate($input[self::TARGET] ?? '');
        $settings = [self::TARGET => $target === null ? '' : Availability::toDecimal($target)];
        foreach (array_keys(self::NUMBERS) as $key) {
            $settings[$key] = (string) self::number($key, $input[$key] ?? null);
        }
        Config::setConfigurationValues(self::CONTEXT, $settings);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $settings]);
    }

    /** Valeur ramenée dans ses bornes, ou valeur par défaut si ce n'est pas un nombre. */
    public static function number(string $key, mixed $raw): int
    {
        [$min, $max, $default] = self::NUMBERS[$key];

        return is_numeric($raw) ? max($min, min($max, (int) $raw)) : $default;
    }
}
