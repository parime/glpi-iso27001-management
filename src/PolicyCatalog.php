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
use Dropdown;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyCatalogRules as Rules;

/**
 * Issue #1783 (lot 2) : types de politique du catalogue de « Mes politiques ».
 *
 * La liste proposée sur la fiche d'une politique est réglée dans la configuration du plugin
 * (onglet Personnes, bloc PolicyLibraryTypesBlock), à côté des domaines des procédures
 * d'exploitation : types par défaut cochés, plus des types propres à l'organisation. Un type retiré
 * de la liste n'est jamais perdu en silence : la fiche qui le porte le garde et le propose encore.
 */
final class PolicyCatalog
{
    public const CONFIG_KEY = 'policy_library_types';

    /**
     * Libellés des types proposés par défaut.
     *
     * @return array<string, string>
     */
    public static function defaultTypeLabels(): array
    {
        return [
            'information_security' => __('Information security', 'grcmanager'),
            'data_protection'      => __('Personal data protection', 'grcmanager'),
            'health_safety'        => __('Health and safety', 'grcmanager'),
            'human_resources'      => __('Human resources', 'grcmanager'),
            'quality'              => __('Quality', 'grcmanager'),
            'environment'          => __('Environment', 'grcmanager'),
            'governance'           => __('Governance', 'grcmanager'),
        ];
    }

    /** Libellé d'un type ou d'un groupe du catalogue : traduit pour un type par défaut, tel quel sinon. */
    public static function typeLabel(string $type): string
    {
        return match ($type) {
            Rules::GROUP_PROCEDURES => OperatingProcedure::getTypeName(2),
            Rules::GROUP_OTHER      => __('Other policies', 'grcmanager'),
            default                 => self::defaultTypeLabels()[$type] ?? $type,
        };
    }

    /**
     * Types réglés, dans leur ordre ; la liste par défaut tant que rien n'est réglé.
     *
     * @return list<string>
     */
    public static function types(): array
    {
        $values = Config::getConfigurationValues(PolicyApprovalConfig::CONTEXT, [self::CONFIG_KEY]);
        $raw = $values[self::CONFIG_KEY] ?? null;
        if ($raw === null || $raw === '') {
            return Rules::DEFAULT_TYPES;
        }
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? Rules::sanitizeTypes($decoded) : Rules::DEFAULT_TYPES;
    }

    /**
     * @param list<string> $types
     */
    public static function saveTypes(array $types): void
    {
        $types = Rules::sanitizeTypes($types);
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [
            self::CONFIG_KEY => (string) json_encode($types),
        ]);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', [
            'changes' => [self::CONFIG_KEY => $types],
        ]);
    }

    /**
     * Choix du type sur la fiche d'une politique : types réglés, plus le type actuel s'il n'est plus
     * réglé.
     *
     * @return array<string, string>
     */
    public static function typeChoices(string $current = ''): array
    {
        $choices = ['' => Dropdown::EMPTY_VALUE];
        foreach (self::types() as $type) {
            $choices[$type] = self::typeLabel($type);
        }
        if ($current !== '' && !isset($choices[$current])) {
            $choices[$current] = self::typeLabel($current);
        }

        return $choices;
    }

    /**
     * Données du réglage pour le formulaire de configuration.
     *
     * @return array{defaults: list<array{key: string, label: string, checked: bool}>, others: string}
     */
    public static function configForm(): array
    {
        $types = self::types();
        $defaults = [];
        foreach (self::defaultTypeLabels() as $key => $label) {
            $defaults[] = ['key' => $key, 'label' => $label, 'checked' => in_array($key, $types, true)];
        }

        return ['defaults' => $defaults, 'others' => implode("\n", Rules::customTypes($types))];
    }
}
