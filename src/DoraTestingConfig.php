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

namespace GlpiPlugin\Grcmanager;

use Config;
use GlpiPlugin\Grcmanager\Install\DoraTestingTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Dora\TlptRules;

/**
 * Issue #1893 : réglages des tests DORA (configuration du plugin, onglet Référentiels) : l'établissement
 * est-il désigné par son autorité pour les TLPT (non par défaut : article 26, paragraphe 8, de DORA), fréquence
 * fixée par l'autorité (36 mois par défaut) et délai du rappel avant l'échéance.
 */
final class DoraTestingConfig
{
    public const CONFIG_KEY = 'dora_testing';

    /** @return array{designated: bool, months: int, alert_days: int} */
    public static function load(): array
    {
        $values = Config::getConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [self::CONFIG_KEY]);
        $stored = json_decode((string) ($values[self::CONFIG_KEY] ?? ''), true);

        return self::clean(is_array($stored) ? $stored : []);
    }

    /**
     * Enregistre les réglages ; la désignation crée le droit dédié s'il n'existe pas encore.
     *
     * @param array<string, mixed> $input
     */
    public static function save(array $input): void
    {
        $settings = self::clean($input);
        if ($settings['designated']) {
            DoraTestingTables::ensureTlptRight();
        }
        Config::setConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [
            self::CONFIG_KEY => (string) json_encode($settings),
        ]);
    }

    /** Le module TLPT est-il ouvert : référentiel DORA activé et établissement désigné ? */
    public static function tlptEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::DORA) && self::load()['designated'];
    }

    /** Au moins un profil peut-il lire les TLPT ? */
    public static function tlptRightGranted(): bool
    {
        global $DB;

        return $DB->request([
            'FROM'  => 'glpi_profilerights',
            'WHERE' => ['name' => DoraTestingTables::TLPT_RIGHT, 'rights' => ['>', 0]],
            'LIMIT' => 1,
        ])->count() > 0;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{designated: bool, months: int, alert_days: int}
     */
    private static function clean(array $input): array
    {
        return [
            'designated' => !empty($input['designated']),
            'months'     => TlptRules::months($input['months'] ?? null),
            'alert_days' => TlptRules::alertDays($input['alert_days'] ?? null),
        ];
    }
}
