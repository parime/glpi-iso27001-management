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

namespace GlpiPlugin\Grcmanager\Services\Risk;

use Config;
use GlpiPlugin\Grcmanager\Services\Dora\RegisterRules;
use Html;

/**
 * Issue #541 : réglages de l'estimation financière des risques (Configuration > Plugins > GRC
 * Manager, onglet « Risques ») : activation, désactivée par défaut, et devise des montants (code
 * ISO 4217, EUR par défaut). GLPI n'a pas de devise : les montants suivent le format des nombres de
 * GLPI (préférence de chaque personne) suivis de ce code.
 */
final class FinancialEstimateSettings
{
    private const CONTEXT = 'plugin:grcmanager';
    private const ENABLED_KEY = 'financial_estimate_enabled';
    private const CURRENCY_KEY = 'financial_estimate_currency';
    public const DEFAULT_CURRENCY = 'EUR';

    /** @var array{enabled: bool, currency: string}|null */
    private static ?array $cache = null;

    /**
     * @return array{enabled: bool, currency: string}
     */
    public static function load(): array
    {
        if (self::$cache === null) {
            $values = Config::getConfigurationValues(self::CONTEXT, [self::ENABLED_KEY, self::CURRENCY_KEY]);
            $currency = RegisterRules::currency($values[self::CURRENCY_KEY] ?? '');
            self::$cache = [
                'enabled'  => (int) ($values[self::ENABLED_KEY] ?? 0) === 1,
                'currency' => $currency !== '' ? $currency : self::DEFAULT_CURRENCY,
            ];
        }

        return self::$cache;
    }

    public static function enabled(): bool
    {
        return self::load()['enabled'];
    }

    public static function currency(): string
    {
        return self::load()['currency'];
    }

    /**
     * Enregistre les réglages ; une devise invalide garde la précédente.
     *
     * @return bool faux si la devise envoyée n'est pas un code ISO 4217
     */
    public static function save(bool $enabled, mixed $currency): bool
    {
        $code = RegisterRules::currency($currency);
        $values = [self::ENABLED_KEY => $enabled ? '1' : '0'];
        if ($code !== '') {
            $values[self::CURRENCY_KEY] = $code;
        }
        Config::setConfigurationValues(self::CONTEXT, $values);
        self::$cache = null;

        return $code !== '';
    }

    /**
     * Montant au format des nombres de GLPI, suivi de la devise ; vide sans montant.
     */
    public static function format(?float $amount): string
    {
        if ($amount === null) {
            return '';
        }

        return sprintf(
            _x('amount with currency', '%1$s %2$s', 'grcmanager'),
            Html::formatNumber($amount),
            self::currency()
        );
    }

    /**
     * Suppression à la désinstallation.
     */
    public static function uninstall(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, [self::ENABLED_KEY, self::CURRENCY_KEY]);
        self::$cache = null;
    }

    /**
     * Tests : relire la configuration après une modification directe.
     */
    public static function reset(): void
    {
        self::$cache = null;
    }
}
