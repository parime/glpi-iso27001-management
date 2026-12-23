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

namespace GlpiPlugin\Grcmanager\Services\Settings;

use Config;

/**
 * Briques communes aux classes de réglages des connecteurs (Mantra, Dependency-Track,
 * Tenable.sc...) : bilan du dernier passage et secret saisi dans le formulaire. Les noms de
 * clés restent propres à chaque connecteur ; le chiffrement du secret reste celui de GLPI
 * (clé déclarée « configuration sécurisée » dans setup.php).
 */
final class ConnectorSettings
{
    public const CONTEXT = 'plugin:grcmanager';

    /**
     * Bilan du dernier passage enregistré (JSON), ou null s'il est absent ou illisible.
     *
     * @return array{date: string, steps: array<mixed>}|null
     */
    public static function decodeRun(mixed $stored): ?array
    {
        $run = json_decode((string) $stored, true);

        return is_array($run) && isset($run['date'], $run['steps']) && is_array($run['steps']) ? $run : null;
    }

    /**
     * Enregistre le bilan d'un passage, daté de la session.
     *
     * @param array<mixed> $steps
     */
    public static function storeRun(string $key, array $steps): void
    {
        Config::setConfigurationValues(self::CONTEXT, [$key => (string) json_encode([
            'date'  => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'steps' => $steps,
        ])]);
    }

    /**
     * Secret saisi dans le formulaire : $clear l'efface, une saisie vide garde celui enregistré
     * (jamais réaffiché). Ajoute la valeur à écrire dans $values et renvoie true si le secret
     * enregistré change ; seul ce fait est journalisé, jamais la valeur.
     *
     * @param array<string, mixed> $values
     */
    public static function applySecret(
        array &$values,
        string $key,
        #[\SensitiveParameter] string $secret,
        bool $clear,
        bool $stored
    ): bool {
        if ($clear) {
            $values[$key] = '';

            return $stored;
        }
        if ($secret === '') {
            return false;
        }
        $values[$key] = $secret;

        return true;
    }
}
