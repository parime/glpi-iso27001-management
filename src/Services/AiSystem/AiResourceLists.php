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

namespace GlpiPlugin\Grcmanager\Services\AiSystem;

use Config;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryExerciseRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;

/**
 * Issue #1892 : listes réglables des jeux de données d'IA (origine, usage). Les valeurs livrées restent
 * toujours proposées, traduites ; l'organisation ajoute les siennes, enregistrées telles que saisies.
 */
final class AiResourceLists
{
    public const ORIGINS = 'origins';
    public const PURPOSES = 'purposes';

    private const CONFIG_KEYS = [
        self::ORIGINS  => 'ai_dataset_origins',
        self::PURPOSES => 'ai_dataset_purposes',
    ];

    /** @return array<string, string> */
    private static function defaults(string $list): array
    {
        return $list === self::ORIGINS ? [
            'internal'  => __('Collected or produced by the organisation', 'grcmanager'),
            'supplier'  => __('Given or sold by a supplier', 'grcmanager'),
            'customer'  => __('Given by a customer', 'grcmanager'),
            'public'    => __('Public or open data', 'grcmanager'),
            'synthetic' => __('Generated (synthetic data)', 'grcmanager'),
        ] : [
            'training'   => __('Training of the model', 'grcmanager'),
            'validation' => __('Validation of the model', 'grcmanager'),
            'test'       => __('Test of the model', 'grcmanager'),
            'operation'  => __('Operation (data given to the system in use)', 'grcmanager'),
        ];
    }

    /**
     * Valeurs ajoutées par l'organisation.
     *
     * @return list<string>
     */
    public static function custom(string $list): array
    {
        $key = self::CONFIG_KEYS[$list];
        $raw = Config::getConfigurationValues(PolicyApprovalConfig::CONTEXT, [$key])[$key] ?? '';
        $values = json_decode((string) $raw, true);

        return is_array($values) ? RecoveryExerciseRules::sanitizeTypes($values) : [];
    }

    /** Enregistre les valeurs ajoutées, une par ligne (droit contrôlé par l'appelant). */
    public static function save(string $list, string $lines): void
    {
        $values = array_values(array_diff(
            RecoveryExerciseRules::sanitizeTypes(preg_split('/\R/u', $lines) ?: []),
            array_keys(self::defaults($list))
        ));
        $key = self::CONFIG_KEYS[$list];
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [$key => (string) json_encode($values)]);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => [$key => $values]]);
    }

    public static function label(string $list, string $value): string
    {
        return self::defaults($list)[$value] ?? $value;
    }

    /**
     * Choix proposés, avec la valeur déjà enregistrée même si elle a quitté la liste.
     *
     * @return array<string, string>
     */
    public static function choices(string $list, string $current = ''): array
    {
        $custom = self::custom($list);
        $choices = self::defaults($list) + array_combine($custom, $custom);
        if ($current !== '') {
            $choices += [$current => $current];
        }

        return $choices;
    }

    /** Valeur envoyée si elle est proposée (ou déjà enregistrée), sinon vide. */
    public static function choose(string $list, mixed $value, string $current = ''): string
    {
        return is_string($value) && isset(self::choices($list, $current)[$value]) ? $value : '';
    }
}
