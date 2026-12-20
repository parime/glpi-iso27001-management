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

namespace GlpiPlugin\Grcmanager\Services\Sbom;

/**
 * Issue #1446 : règles de licence des composants des SBOM (calcul local, sans base de données).
 *
 * Politique : une règle par identifiant (licence de la liste SPDX, « licence WITH exception », ou
 * référence LicenseRef-...) : autorisée, à examiner ou interdite ; un statut pour les licences sans
 * règle (à examiner par défaut).
 *
 * Évaluation d'une expression SPDX (voir SpdxExpression) :
 * - une licence suivie de « + » (« cette version ou une ultérieure », D.3) suit la règle de la
 *   licence nommée ; « licence WITH exception » suit la règle écrite pour ce couple, sinon celle de
 *   la licence ;
 * - « A AND B » (D.4.3 : il faut respecter les deux) : le statut le plus strict ;
 * - « A OR B » (D.4.2 : choix entre les deux) : le statut le plus favorable, puisque l'organisation
 *   peut choisir la licence autorisée ;
 * - expression illisible (hors grammaire D.1) : à examiner, jamais autorisée ;
 * - plusieurs licences listées sans expression (CycloneDX : plusieurs entrées « licenses », jointes
 *   par une virgule à l'import) : choix prudent de GRC, chacune doit être respectée (comme AND) ;
 * - aucune licence déclarée (ou NOASSERTION / NONE en SPDX) : statut à part, « non déclarée ».
 */
final class LicensePolicyRules
{
    public const ALLOWED = 'allowed';
    public const REVIEW = 'review';
    public const FORBIDDEN = 'forbidden';

    /** Pas de licence dans le fichier. */
    public const NONE = 'none';

    /** Constat couvert par une dérogation en cours (#170). */
    public const WAIVED = 'waived';

    public const STATUSES = [self::ALLOWED, self::REVIEW, self::FORBIDDEN];

    /** Règles au plus : la liste SPDX compte quelques centaines de licences. */
    public const MAX_RULES = 1000;

    private const SEVERITY = [self::ALLOWED => 0, self::REVIEW => 1, self::FORBIDDEN => 2];

    /**
     * @param array<mixed>|null $stored
     * @return array{default: string, rules: array<string, string>}
     */
    public static function normalizePolicy(?array $stored): array
    {
        $default = is_string($stored['default'] ?? null) && in_array($stored['default'], self::STATUSES, true)
            ? $stored['default']
            : self::REVIEW;
        $rules = [];
        foreach (is_array($stored['rules'] ?? null) ? $stored['rules'] : [] as $key => $status) {
            if (!is_string($key) || !is_string($status) || !in_array($status, self::STATUSES, true)) {
                continue;
            }
            $canonical = self::canonicalKey($key);
            if ($canonical !== null && count($rules) < self::MAX_RULES) {
                $rules[$canonical] = $status;
            }
        }
        uksort($rules, static fn (string $a, string $b): int => strcasecmp($a, $b));

        return ['default' => $default, 'rules' => $rules];
    }

    /**
     * Clé de règle canonique : identifiant SPDX de la liste (« MIT »), couple « licence WITH
     * exception » de la liste, ou référence LicenseRef-... (gardée telle quelle) ; null sinon.
     */
    public static function canonicalKey(string $key): ?string
    {
        $key = trim((string) preg_replace('/\s+/', ' ', $key));
        if ($key === '' || strlen($key) > 255) {
            return null;
        }
        $tree = SpdxExpression::parse($key);
        if ($tree === null || $tree['type'] !== 'license' || !empty($tree['plus'])) {
            return null;
        }
        if (!empty($tree['ref'])) {
            return (string) $tree['id'];
        }
        if (!$tree['known'] || ((string) $tree['exception'] !== '' && !$tree['exception_known'])) {
            return null;
        }

        return SpdxExpression::leafText($tree);
    }

    /**
     * Lit une saisie (identifiants séparés par des virgules, des points-virgules ou des retours à la
     * ligne) : clés reconnues et textes refusés.
     *
     * @return array{keys: list<string>, invalid: list<string>}
     */
    public static function parseKeys(string $text): array
    {
        $keys = [];
        $invalid = [];
        foreach (preg_split('/[,;\r\n]+/', $text) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $key = self::canonicalKey($part);
            if ($key === null) {
                $invalid[] = mb_substr($part, 0, 80);
            } elseif (!in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return ['keys' => $keys, 'invalid' => array_values(array_unique($invalid))];
    }

    /**
     * Statut d'une licence lue dans un SBOM.
     *
     * @param array{default: string, rules: array<string, string>} $policy
     * @return array{status: string, invalid: bool, licenses: list<array{text: string, status: string,
     *     known: bool, deprecated: bool, rule: bool, invalid: bool}>}
     */
    public static function evaluate(string $licenses, array $policy): array
    {
        $licenses = trim($licenses);
        if ($licenses === '') {
            return ['status' => self::NONE, 'invalid' => false, 'licenses' => []];
        }
        $index = [];
        foreach ($policy['rules'] as $key => $status) {
            $index[strtolower($key)] = $status;
        }
        $leaves = [];
        $statuses = [];
        $invalid = false;
        // Plusieurs entrées CycloneDX jointes à l'import : chacune doit être respectée.
        foreach (explode(',', $licenses) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $tree = SpdxExpression::parse($part);
            if ($tree === null) {
                $invalid = true;
                $statuses[] = self::REVIEW;
                $leaves[] = ['text' => mb_substr($part, 0, 120), 'status' => self::REVIEW, 'known' => false,
                    'deprecated' => false, 'rule' => false, 'invalid' => true];
                continue;
            }
            $statuses[] = self::node($tree, $index, $policy['default'], $leaves);
        }

        return [
            'status'   => $statuses === [] ? self::NONE : self::strictest($statuses),
            'invalid'  => $invalid,
            'licenses' => $leaves,
        ];
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, string> $index
     * @param list<array{text: string, status: string, known: bool, deprecated: bool, rule: bool,
     *     invalid: bool}> $leaves
     */
    private static function node(array $node, array $index, string $default, array &$leaves): string
    {
        if ($node['type'] === 'license') {
            $text = SpdxExpression::leafText($node);
            $base = (string) $node['id'];
            $withKey = $node['exception'] !== '' ? strtolower($base . ' WITH ' . $node['exception']) : '';
            $rule = $withKey !== '' && isset($index[$withKey]) ? $index[$withKey] : ($index[strtolower($base)] ?? null);
            $status = $rule ?? $default;
            $leaves[] = [
                'text'       => $text,
                'status'     => $status,
                'known'      => (bool) $node['known'] || (bool) $node['ref'],
                'deprecated' => (bool) $node['known'] && SpdxLicenseList::isDeprecated($base),
                'rule'       => $rule !== null,
                'invalid'    => false,
            ];

            return $status;
        }
        $statuses = [];
        foreach ($node['args'] as $arg) {
            $statuses[] = self::node($arg, $index, $default, $leaves);
        }

        return $node['type'] === 'or' ? self::mostFavourable($statuses) : self::strictest($statuses);
    }

    /** @param list<string> $statuses */
    public static function strictest(array $statuses): string
    {
        $best = self::ALLOWED;
        foreach ($statuses as $status) {
            if ((self::SEVERITY[$status] ?? 1) > self::SEVERITY[$best]) {
                $best = $status;
            }
        }

        return $best;
    }

    /** @param list<string> $statuses */
    public static function mostFavourable(array $statuses): string
    {
        $best = self::FORBIDDEN;
        foreach ($statuses as $status) {
            if ((self::SEVERITY[$status] ?? 1) < self::SEVERITY[$best]) {
                $best = $status;
            }
        }

        return $best;
    }

    /**
     * Compteurs d'une liste de constats (statut effectif de chaque composant).
     *
     * @param list<string> $statuses
     * @return array{allowed: int, review: int, forbidden: int, none: int, waived: int, total: int}
     */
    public static function counts(array $statuses): array
    {
        $counts = [self::ALLOWED => 0, self::REVIEW => 0, self::FORBIDDEN => 0, self::NONE => 0, self::WAIVED => 0];
        foreach ($statuses as $status) {
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }

        return $counts + ['total' => count($statuses)];
    }
}
