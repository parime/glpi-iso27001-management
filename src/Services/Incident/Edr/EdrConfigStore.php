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

namespace GlpiPlugin\Grcmanager\Services\Incident\Edr;

use Config;
use GLPIKey;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #850 : lecture et écriture communes des réglages d'un connecteur EDR (contexte
 * plugin:grcmanager) : valeurs simples, secret chiffré par GLPI, bilan du dernier passage et
 * résultat du dernier test de connexion. Les noms de clés restent propres à chaque connecteur.
 */
final class EdrConfigStore
{
    public const CONTEXT = 'plugin:grcmanager';

    /**
     * @param list<string> $keys toutes les clés du connecteur, lues en une fois
     */
    public function __construct(private readonly array $keys)
    {
    }

    public function text(string $key): string
    {
        $values = Config::getConfigurationValues(self::CONTEXT, $this->keys);

        return (string) ($values[$key] ?? '');
    }

    public function isOn(string $key): bool
    {
        return $this->text($key) === '1';
    }

    public function positive(string $key): int
    {
        return max(0, (int) $this->text($key));
    }

    /** Secret déchiffré (clé de GLPI), '' s'il n'y en a pas. Jamais renvoyé au navigateur. */
    public function decrypted(string $key): string
    {
        $cipher = $this->text($key);

        return $cipher !== '' ? (string) (new GLPIKey())->decrypt($cipher) : '';
    }

    /**
     * @param array<string, string> $values
     */
    public function write(array $values): void
    {
        Config::setConfigurationValues(self::CONTEXT, $values);
    }

    /**
     * Enregistre les réglages d'un formulaire. Autre destination sans secret saisi de nouveau
     * (SecretBinding) : rien n'est écrit et false est renvoyé.
     *
     * @param array<string, string> $values
     */
    public function writeSettings(#[\SensitiveParameter] array $values): bool
    {
        if (SecretBinding::guard(Config::getConfigurationValues(self::CONTEXT, $this->keys), $values) === null) {
            return false;
        }
        Config::setConfigurationValues(self::CONTEXT, $values);

        return true;
    }

    /**
     * Bilan du dernier passage, ou null.
     *
     * @return array{date: string, steps: array<string, array{items: int, complete: bool, error: string}>}|null
     */
    public function run(string $key): ?array
    {
        $decoded = json_decode($this->text($key), true);
        if (!is_array($decoded) || !isset($decoded['date'], $decoded['steps']) || !is_array($decoded['steps'])) {
            return null;
        }

        return $decoded;
    }

    /**
     * Enregistre le bilan d'un passage, daté de la session.
     *
     * @param array<string, array{items: int, complete: bool, error: string}> $steps
     */
    public function writeRun(string $key, array $steps): void
    {
        $date = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $this->write([$key => (string) json_encode(['date' => $date, 'steps' => $steps])]);
    }

    /**
     * Enregistre le résultat d'un test de connexion, prérequis par prérequis.
     *
     * @param array<string, string> $permissions droit de chaque prérequis
     * @param array<string, string> $results code d'erreur de chaque prérequis
     */
    public function writeChecks(string $key, array $permissions, array $results, string $date): void
    {
        $this->write([$key => EdrPrerequisites::encode(array_keys($permissions), $results, $date)]);
    }

    /**
     * Prérequis pour l'écran de réglage.
     *
     * @param array<string, string> $permissions
     * @return array{date: string, rows: list<array{key: string, permission: string, status: string}>}
     */
    public function readChecks(string $key, array $permissions): array
    {
        return EdrPrerequisites::decode($this->text($key), $permissions);
    }
}
