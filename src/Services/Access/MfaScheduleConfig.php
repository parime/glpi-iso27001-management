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

namespace GlpiPlugin\Grcmanager\Services\Access;

use Config;
use GlpiPlugin\Grcmanager\MfaCoverage;
use Session;

/**
 * Issue #917 : lecture planifiée des fournisseurs d'identité (Microsoft Graph, Okta, Google Workspace).
 * Pour chacun : lecture automatique activée ou non (désactivée par défaut) et entité où ranger le
 * résultat (ses comptes et ceux de ses sous-entités sont rapprochés). Contexte plugin:grcmanager,
 * supprimé à la désinstallation.
 */
final class MfaScheduleConfig
{
    public const CONTEXT = 'plugin:grcmanager';

    /** Fournisseurs lisibles directement. */
    public const PROVIDERS = ['entra', 'okta', 'google'];

    public static function enabledKey(string $provider): string
    {
        return 'mfa_auto_' . $provider;
    }

    public static function entityKey(string $provider): string
    {
        return 'mfa_auto_entity_' . $provider;
    }

    public static function isEnabled(string $provider): bool
    {
        return in_array($provider, self::PROVIDERS, true)
            && (string) (self::values()[self::enabledKey($provider)] ?? '0') === '1';
    }

    public static function entity(string $provider): int
    {
        return max(0, (int) (self::values()[self::entityKey($provider)] ?? 0));
    }

    /** Au moins un fournisseur lu automatiquement : la tâche automatique doit tourner. */
    public static function anyEnabled(): bool
    {
        foreach (self::PROVIDERS as $provider) {
            if (self::isEnabled($provider)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string> changements (pour le journal d'audit)
     */
    public static function save(string $provider, bool $enabled, int $entity): array
    {
        if (!in_array($provider, self::PROVIDERS, true)) {
            return [];
        }
        $values = [
            self::enabledKey($provider) => $enabled ? '1' : '0',
            self::entityKey($provider)  => (string) max(0, $entity),
        ];
        $current = self::values();
        $changes = [];
        foreach ($values as $key => $value) {
            if ((string) ($current[$key] ?? '0') !== $value) {
                $changes[$key] = $value;
            }
        }
        if ($changes !== []) {
            Config::setConfigurationValues(self::CONTEXT, $changes);
        }

        return $changes;
    }

    /**
     * Champs « lecture planifiée » d'un bloc de connecteur (case et entité), envoyés par le formulaire
     * du bloc : l'entité doit être accessible à la personne, sinon la précédente est gardée. Met la
     * tâche automatique à jour.
     *
     * @param array<string, mixed> $post
     * @return array<string, string> changements (pour le journal d'audit)
     */
    public static function saveFromPost(string $provider, array $post): array
    {
        if (!array_key_exists('mfa_auto_' . $provider, $post)) {
            // Formulaire sans ces champs (ancien envoi de la page MFA) : rien ne change.
            return [];
        }
        $entity = (int) ($post['mfa_auto_entities_id_' . $provider] ?? self::entity($provider));
        if (!Session::haveAccessToEntity($entity)) {
            $entity = self::entity($provider);
        }
        $changes = self::save($provider, !empty($post['mfa_auto_' . $provider]), $entity);
        MfaCoverage::syncCron();

        return $changes;
    }

    /**
     * Données du gabarit commun des champs « lecture planifiée ».
     *
     * @return array{provider: string, enabled: bool, entities_id: int, cron_url: string, cron_active: bool}
     */
    public static function blockData(string $provider): array
    {
        $cron = MfaCoverage::cronState();

        return [
            'provider'    => $provider,
            'enabled'     => self::isEnabled($provider),
            'entities_id' => self::entity($provider),
            'cron_url'    => $cron['url'],
            'cron_active' => $cron['active'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        $keys = [];
        foreach (self::PROVIDERS as $provider) {
            $keys[] = self::enabledKey($provider);
            $keys[] = self::entityKey($provider);
        }

        return Config::getConfigurationValues(self::CONTEXT, $keys);
    }
}
