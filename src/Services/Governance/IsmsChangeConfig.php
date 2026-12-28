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

namespace GlpiPlugin\Grcmanager\Services\Governance;

use Config;
use GlpiPlugin\Grcmanager\AuditLog;

/**
 * Issue #1864 : réglage des modifications du SMSI (page de configuration du plugin, onglet
 * « Général ») : les personnes qui approuvent les modifications. Sans approbateur réglé, toute
 * personne qui peut modifier le registre approuve, sauf le demandeur ; les approbateurs réglés sont
 * prévenus de chaque modification proposée.
 */
final class IsmsChangeConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const APPROVERS_KEY = 'isms_change_approvers';

    /** Nombre maximal d'approbateurs gardés (liste lisible, notification raisonnable). */
    public const MAX_APPROVERS = 20;

    /** @return list<int> */
    public static function approvers(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT, [self::APPROVERS_KEY]);
        $decoded = json_decode((string) ($values[self::APPROVERS_KEY] ?? ''), true);

        return self::sanitize(is_array($decoded) ? $decoded : []);
    }

    /**
     * Identifiants reçus d'un formulaire : entiers positifs, sans doublon, MAX_APPROVERS au plus.
     *
     * @param array<mixed> $ids
     * @return list<int>
     */
    public static function sanitize(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $id = is_numeric($id) ? (int) $id : 0;
            if ($id > 0 && !in_array($id, $clean, true)) {
                $clean[] = $id;
            }
        }

        return array_slice($clean, 0, self::MAX_APPROVERS);
    }

    /** @param array<mixed> $ids */
    public static function save(array $ids): void
    {
        $approvers = self::sanitize($ids);
        Config::setConfigurationValues(self::CONTEXT, [self::APPROVERS_KEY => (string) json_encode($approvers)]);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => [
            self::APPROVERS_KEY => $approvers,
        ]]);
    }
}
