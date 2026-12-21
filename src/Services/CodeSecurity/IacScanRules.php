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

namespace GlpiPlugin\Grcmanager\Services\CodeSecurity;

/**
 * Issue #1447 : règles pures (sans base de données) des analyses d'infrastructure as code importées.
 *
 * - Gravité ramenée aux quatre niveaux de la sécurité du code (CodeSecurityRules).
 * - Suivi d'un rapport à l'autre, pour une application et un outil : un constat apparaît, reste
 *   présent, est corrigé (absent du nouveau rapport) ou réapparaît après correction. Le même rapport
 *   importé deux fois ne change rien.
 */
final class IacScanRules
{
    public const STATUS_OPEN = 'open';
    public const STATUS_FIXED = 'fixed';

    /** Identité stable d'un constat (empreinte SHA-256 de ses éléments). */
    public static function key(array $parts): string
    {
        return hash('sha256', implode("\x1F", array_map('strval', $parts)));
    }

    /**
     * Gravité nommée : KICS (CRITICAL, HIGH, MEDIUM, LOW, INFO, TRACE) et Trivy (CRITICAL, HIGH,
     * MEDIUM, LOW, UNKNOWN). INFO et TRACE comptent comme basses ; inconnue : moyenne.
     */
    public static function fromName(string $severity): string
    {
        return match (strtolower(trim($severity))) {
            'critical'                => CodeSecurityRules::CRITICAL,
            'high'                    => CodeSecurityRules::HIGH,
            'low', 'info', 'trace'    => CodeSecurityRules::LOW,
            default                   => CodeSecurityRules::MEDIUM,
        };
    }

    /**
     * Niveau SARIF (§3.27.10) : error, warning, note. Une erreur est haute, un avertissement moyen, une
     * note basse.
     */
    public static function fromSarifLevel(string $level): string
    {
        return match (strtolower(trim($level))) {
            'error' => CodeSecurityRules::HIGH,
            'note'  => CodeSecurityRules::LOW,
            default => CodeSecurityRules::MEDIUM,
        };
    }

    /**
     * Propriété « security-severity » d'une règle SARIF (note de 0 à 10), échelle de GitHub : au-delà
     * de 9,0 critique, de 7,0 à 8,9 haute, de 4,0 à 6,9 moyenne, de 0,1 à 3,9 basse. null si absente ou
     * illisible (le niveau SARIF s'applique alors).
     */
    public static function fromSecuritySeverity(mixed $score): ?string
    {
        if (is_string($score) && is_numeric(trim($score))) {
            $score = (float) trim($score);
        }
        if (!is_int($score) && !is_float($score)) {
            return null;
        }
        $score = (float) $score;
        if ($score <= 0.0 || $score > 10.0) {
            return null;
        }

        return match (true) {
            $score >= 9.0 => CodeSecurityRules::CRITICAL,
            $score >= 7.0 => CodeSecurityRules::HIGH,
            $score >= 4.0 => CodeSecurityRules::MEDIUM,
            default       => CodeSecurityRules::LOW,
        };
    }

    /**
     * Rapprochement d'un nouveau rapport avec les constats connus (même application, même outil).
     *
     * @param array<string, string> $known clé => état connu (open, fixed)
     * @param list<string> $keys clés du nouveau rapport
     * @return array{new: list<string>, still: list<string>, reopened: list<string>, fixed: list<string>}
     */
    public static function reconcile(array $known, array $keys): array
    {
        $out = ['new' => [], 'still' => [], 'reopened' => [], 'fixed' => []];
        $present = array_fill_keys($keys, true);
        foreach (array_keys($present) as $key) {
            $key = (string) $key;
            $state = $known[$key] ?? null;
            if ($state === null) {
                $out['new'][] = $key;
            } elseif ($state === self::STATUS_OPEN) {
                $out['still'][] = $key;
            } else {
                $out['reopened'][] = $key;
            }
        }
        foreach ($known as $key => $state) {
            if ($state === self::STATUS_OPEN && !isset($present[$key])) {
                $out['fixed'][] = (string) $key;
            }
        }

        return $out;
    }
}
