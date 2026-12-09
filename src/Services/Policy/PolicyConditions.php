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

namespace GlpiPlugin\Grcmanager\Services\Policy;

use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Access\GoogleMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\PrivilegedVaultConfig;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use Throwable;

/**
 * Issue #882 : liste fermée des conditions d'un bloc de politique et leur état actuel. Les
 * référentiels sont ceux de la configuration (onglet Référentiels, intégrés et personnalisés) ; les
 * connecteurs sont ceux de l'onglet Connecteurs, « configurés » quand leur adresse et leur secret
 * sont enregistrés (même test que leur bloc de configuration). Aucun réglage nouveau.
 *
 * NOTE : dépend de la configuration de GLPI (hors phpstan, comme FrameworkConfig) ; le rendu est
 * testé dans PolicyConditionalText.
 */
final class PolicyConditions
{
    /** @var array<string, bool>|null état lu une fois par requête */
    private static ?array $state = null;

    /**
     * Connecteurs proposés : clé => nom du produit (nom propre, non traduit).
     *
     * @return array<string, string>
     */
    public static function connectorLabels(): array
    {
        return [
            'entra_id'         => 'Microsoft Entra ID',
            'google_workspace' => 'Google Workspace',
            'okta'             => 'Okta',
            'bitwarden'        => 'Bitwarden',
            'veeam'            => 'Veeam Backup & Replication',
            'code_hosting'     => 'GitHub / GitLab / Forgejo',
            'sentinelone'      => 'SentinelOne',
            'log_platform'     => 'Graylog / Elastic / Splunk',
            'monitoring'       => 'Zabbix / LibreNMS / PRTG / OpManager',
            'uptime_kuma'      => 'Uptime Kuma',
            'mantra'           => 'Mantra',
            'virtualization'   => 'VMware vCenter / Proxmox VE',
        ];
    }

    /**
     * @return array<string, callable(): bool>
     */
    private static function connectorChecks(): array
    {
        return [
            'entra_id'         => static fn (): bool => EntraGraphConfig::isConfigured(),
            'google_workspace' => static fn (): bool => GoogleMfaConfig::isConfigured(),
            'okta'             => static fn (): bool => OktaMfaConfig::isConfigured(),
            'bitwarden'        => static fn (): bool => PrivilegedVaultConfig::isConfigured(),
            'veeam'            => static fn (): bool => VeeamConfig::isConfigured(),
            'code_hosting'     => static fn (): bool => CodeSecurityConfig::isConfigured(),
            'sentinelone'      => static fn (): bool => SentinelOneConfig::isConfigured(),
            'log_platform'     => static fn (): bool => LogApiConfig::configured() !== [],
            'monitoring'       => static fn (): bool => ZabbixConfig::isConfigured(),
            'uptime_kuma'      => static fn (): bool => UptimeKumaConfig::isConfigured(),
            'mantra'           => static fn (): bool => MantraConfig::isConfigured(),
            'virtualization'   => static fn (): bool => VirtualizationConfig::configuredSources() !== [],
        ];
    }

    /**
     * Conditions proposées dans l'éditeur, par type : identifiant (« framework:nis2 ») => libellé.
     *
     * @return array<string, array<string, string>>
     */
    public static function choices(): array
    {
        $choices = [PolicyConditionalText::TYPE_FRAMEWORK => [], PolicyConditionalText::TYPE_CONNECTOR => []];
        foreach (FrameworkConfig::frameworks() as $key => $label) {
            $choices[PolicyConditionalText::TYPE_FRAMEWORK][
                PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_FRAMEWORK, (string) $key)
            ] = $label;
        }
        foreach (self::connectorLabels() as $key => $label) {
            $choices[PolicyConditionalText::TYPE_CONNECTOR][
                PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_CONNECTOR, $key)
            ] = $label;
        }

        return $choices;
    }

    /** Libellé d'une condition, sa clé brute si elle est inconnue. */
    public static function label(string $type, string $key): string
    {
        return self::choices()[$type][PolicyConditionalText::conditionId($type, $key)] ?? $key;
    }

    /**
     * État actuel : identifiant => vrai (référentiel activé, connecteur configuré) ou faux.
     *
     * @return array<string, bool>
     */
    public static function state(): array
    {
        if (self::$state !== null) {
            return self::$state;
        }
        $state = [];
        $enabled = FrameworkConfig::enabled();
        foreach (FrameworkConfig::keys() as $key) {
            $state[PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_FRAMEWORK, $key)]
                = in_array($key, $enabled, true);
        }
        foreach (self::connectorChecks() as $key => $check) {
            try {
                $configured = $check();
            } catch (Throwable) {
                // Réglage illisible : le connecteur n'est pas considéré comme configuré.
                $configured = false;
            }
            $state[PolicyConditionalText::conditionId(PolicyConditionalText::TYPE_CONNECTOR, $key)] = $configured;
        }

        return self::$state = $state;
    }

    /** Relit l'état à la prochaine demande (tests, enregistrement d'un réglage). */
    public static function reset(): void
    {
        self::$state = null;
    }

    /** Texte rendu selon l'état actuel. */
    public static function renderText(string $text): string
    {
        return PolicyConditionalText::renderText($text, self::state());
    }

    /**
     * Aperçu pour l'auteur : blocs avec leur libellé et leur raison, erreurs, texte rendu.
     *
     * @return array{text: string, blocks: list<array<string, mixed>>, errors: list<array{error: string, line: int}>}
     */
    public static function preview(string $text): array
    {
        $result = PolicyConditionalText::render($text, self::state());
        foreach ($result['blocks'] as &$block) {
            $block['label'] = self::label($block['type'], $block['key']);
        }
        unset($block);

        return $result;
    }
}
