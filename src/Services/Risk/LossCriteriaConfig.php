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

/**
 * Issue #1183 : critères quantitatifs qui traduisent l'historique des pertes en niveaux de la
 * matrice des risques, réglés dans la configuration (onglet « Risques ») :
 * - bornes financières de chaque niveau d'impact (critères d'impact économique de l'organisation) ;
 * - bornes de fréquence annuelle de chaque niveau de probabilité (valeurs proposées par défaut).
 * Stockés en JSON dans la configuration du plugin, par clé de niveau : un changement de taille de
 * la matrice garde les bornes des clés communes.
 */
final class LossCriteriaConfig
{
    private const CONTEXT = 'plugin:grcmanager';
    private const AMOUNT_KEY = 'loss_impact_amount_bounds';
    private const FREQUENCY_KEY = 'loss_probability_frequency_bounds';

    /**
     * @return array{amount: array<string, float|null>, frequency: array<string, float|null>}
     */
    public static function load(): array
    {
        $size = RiskMatrixConfig::size();
        $impactKeys = RiskScale::impactKeys($size);
        $probabilityKeys = RiskScale::probabilityKeys($size);
        $values = Config::getConfigurationValues(self::CONTEXT, [self::AMOUNT_KEY, self::FREQUENCY_KEY]);
        $amount = json_decode((string) ($values[self::AMOUNT_KEY] ?? ''), true);
        $frequency = json_decode((string) ($values[self::FREQUENCY_KEY] ?? ''), true);
        $frequencyBounds = LossEventRules::sanitizeBounds(
            $probabilityKeys,
            is_array($frequency) ? $frequency : []
        );
        if (!LossEventRules::boundsComplete($probabilityKeys, $frequencyBounds)) {
            // Jamais réglées, ou incohérentes : valeurs proposées par défaut.
            $frequencyBounds = LossEventRules::defaultFrequencyBounds($probabilityKeys);
        }

        return [
            'amount'    => LossEventRules::sanitizeBounds($impactKeys, is_array($amount) ? $amount : []),
            'frequency' => $frequencyBounds,
        ];
    }

    /**
     * Enregistre les bornes envoyées par le formulaire (valeurs vides : non renseignées).
     *
     * @param array<mixed, mixed> $amount
     * @param array<mixed, mixed> $frequency
     */
    public static function save(array $amount, array $frequency): void
    {
        $size = RiskMatrixConfig::size();
        $stored = Config::getConfigurationValues(self::CONTEXT, [self::AMOUNT_KEY, self::FREQUENCY_KEY]);
        $oldAmount = json_decode((string) ($stored[self::AMOUNT_KEY] ?? ''), true);
        $oldFrequency = json_decode((string) ($stored[self::FREQUENCY_KEY] ?? ''), true);
        // Les clés d'une autre taille de matrice déjà enregistrées sont gardées.
        $newAmount = array_merge(
            is_array($oldAmount) ? $oldAmount : [],
            LossEventRules::sanitizeBounds(RiskScale::impactKeys($size), $amount)
        );
        $newFrequency = array_merge(
            is_array($oldFrequency) ? $oldFrequency : [],
            LossEventRules::sanitizeBounds(RiskScale::probabilityKeys($size), $frequency)
        );
        Config::setConfigurationValues(self::CONTEXT, [
            self::AMOUNT_KEY    => (string) json_encode($newAmount),
            self::FREQUENCY_KEY => (string) json_encode($newFrequency),
        ]);
    }

    /**
     * Suppression à la désinstallation.
     */
    public static function uninstall(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, [self::AMOUNT_KEY, self::FREQUENCY_KEY]);
    }
}
