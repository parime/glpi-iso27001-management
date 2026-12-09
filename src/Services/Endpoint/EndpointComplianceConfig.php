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

namespace GlpiPlugin\Grcmanager\Services\Endpoint;

use Config;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;

/**
 * Issue #839 : réglages de la lecture de la conformité des postes (Microsoft Intune et Microsoft
 * Defender for Endpoint), dans le bloc « Microsoft Entra ID et Microsoft Graph » de l'onglet
 * Connecteurs : la même application Entra ID sert, pas de second jeu d'identifiants. Chaque lecture
 * est activée à part (désactivée par défaut) ; la lecture automatique quotidienne aussi.
 *
 * Contexte plugin:grcmanager (supprimé à la désinstallation). Aucun secret ici : seulement des
 * interrupteurs et le bilan de la dernière lecture (date, nombres, code d'erreur).
 */
final class EndpointComplianceConfig
{
    public const CONTEXT = EntraGraphConfig::CONTEXT;
    public const INTUNE_KEY = 'endpoint_intune_enabled';
    public const DEFENDER_KEY = 'endpoint_defender_enabled';
    public const AUTO_KEY = 'endpoint_auto_read';
    public const LAST_READ_KEY = 'endpoint_last_read';
    /** Issue #1410 : vulnérabilités Defender versées dans le suivi du parc (activé par défaut). */
    public const PARK_KEY = 'endpoint_defender_park_vulnerabilities';

    public const SOURCE_INTUNE = 'intune';
    public const SOURCE_DEFENDER = 'defender';
    public const SOURCES = [self::SOURCE_INTUNE, self::SOURCE_DEFENDER];

    /** Noms des produits (non traduits). */
    public const SOURCE_NAMES = [
        self::SOURCE_INTUNE   => 'Microsoft Intune',
        self::SOURCE_DEFENDER => 'Microsoft Defender for Endpoint',
    ];

    public static function isSourceEnabled(string $source): bool
    {
        $key = $source === self::SOURCE_DEFENDER ? self::DEFENDER_KEY : self::INTUNE_KEY;

        return !empty(self::values()[$key]);
    }

    /**
     * Sources activées dont la lecture peut être lancée (application Entra ID configurée).
     *
     * @return list<string>
     */
    public static function enabledSources(): array
    {
        if (!EntraGraphConfig::isConfigured()) {
            return [];
        }

        return array_values(array_filter(self::SOURCES, self::isSourceEnabled(...)));
    }

    /**
     * Fonctions dont les prérequis sont vérifiés et montrés (EntraGraphClient::PREREQUISITES).
     *
     * @return list<string>
     */
    public static function features(): array
    {
        $features = EntraGraphClient::BASE_FEATURES;
        foreach (self::SOURCES as $source) {
            if (self::isSourceEnabled($source)) {
                $features[] = $source;
            }
        }

        return $features;
    }

    /**
     * Issue #1410 : les vulnérabilités lues dans Defender for Endpoint alimentent le suivi des
     * vulnérabilités du parc. Activé par défaut, seulement si la lecture de Defender l'est.
     */
    public static function isParkFeedEnabled(): bool
    {
        return self::isSourceEnabled(self::SOURCE_DEFENDER) && self::isParkFeedChecked();
    }

    /** Case du réglage (cochée tant qu'elle n'a jamais été décochée), lecture de Defender à part. */
    public static function isParkFeedChecked(): bool
    {
        return (self::values()[self::PARK_KEY] ?? '1') !== '0';
    }

    public static function isAutoRead(): bool
    {
        return !empty(self::values()[self::AUTO_KEY]);
    }

    /**
     * Enregistre les interrupteurs envoyés avec le bloc Microsoft Graph. Rien ne change si le
     * formulaire ne les porte pas (ancien envoi de la page MFA).
     *
     * @param array<string, mixed> $post
     * @return array<string, string> changements, pour le journal d'audit
     */
    public static function saveFromPost(array $post): array
    {
        if (!array_key_exists('endpoint_settings', $post)) {
            return [];
        }
        $current = self::values();
        $changes = [];
        $values = [];
        foreach ([self::INTUNE_KEY, self::DEFENDER_KEY, self::AUTO_KEY] as $key) {
            $wanted = !empty($post[$key]) ? '1' : '0';
            if ($wanted !== (!empty($current[$key]) ? '1' : '0')) {
                $values[$key] = $wanted;
                $changes[$key] = $wanted;
            }
        }
        // Issue #1410 : activé tant qu'il n'a jamais été décoché.
        $wanted = !empty($post[self::PARK_KEY]) ? '1' : '0';
        if ($wanted !== (($current[self::PARK_KEY] ?? '1') !== '0' ? '1' : '0')) {
            $values[self::PARK_KEY] = $wanted;
            $changes[self::PARK_KEY] = $wanted;
        }
        if ($values !== []) {
            Config::setConfigurationValues(self::CONTEXT, $values);
        }

        return $changes;
    }

    /**
     * Bilan de la dernière lecture d'une source.
     *
     * @return array{date: string, error: string, devices: int, failed_at: string}
     */
    public static function lastRead(string $source): array
    {
        $raw = json_decode((string) (self::values()[self::LAST_READ_KEY] ?? ''), true);
        $raw = is_array($raw) && is_array($raw[$source] ?? null) ? $raw[$source] : [];

        return [
            'date'      => (string) ($raw['date'] ?? ''),
            'error'     => (string) ($raw['error'] ?? ''),
            'devices'   => (int) ($raw['devices'] ?? 0),
            'failed_at' => (string) ($raw['failed_at'] ?? ''),
        ];
    }

    /**
     * @param array{date?: string, error?: string, devices?: int, failed_at?: string} $lastRead
     */
    public static function saveLastRead(string $source, array $lastRead): void
    {
        $raw = json_decode((string) (self::values()[self::LAST_READ_KEY] ?? ''), true);
        $raw = is_array($raw) ? $raw : [];
        $raw[$source] = $lastRead;
        Config::setConfigurationValues(self::CONTEXT, [self::LAST_READ_KEY => (string) json_encode($raw)]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::INTUNE_KEY, self::DEFENDER_KEY, self::AUTO_KEY, self::LAST_READ_KEY, self::PARK_KEY,
        ]);
    }
}
