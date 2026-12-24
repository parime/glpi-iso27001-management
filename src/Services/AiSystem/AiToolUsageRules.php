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

use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;

/**
 * Issue #1825 : règles pures des usages d'IA repérés sur le parc. Rapprochement des noms de
 * logiciels inventoriés avec le catalogue des outils d'IA connus, statut de chaque outil au regard
 * du registre des systèmes d'IA et des applications approuvées, synthèse des postes. Aucun accès à
 * la base : testé seul.
 */
final class AiToolUsageRules
{
    public const KIND_ASSISTANT = 'assistant';
    public const KIND_AGENT = 'agent';
    public const KIND_MCP_SERVER = 'mcp_server';
    public const KIND_LOCAL_MODEL = 'local_model';
    public const KINDS = [self::KIND_ASSISTANT, self::KIND_AGENT, self::KIND_MCP_SERVER, self::KIND_LOCAL_MODEL];

    /** Statut d'un outil repéré au regard des registres. */
    public const REGISTER_DECLARED = 'declared';
    public const REGISTER_REFUSED = 'refused';
    public const REGISTER_UNDECLARED = 'undeclared';

    /** Termes d'un outil au plus, et longueur d'un terme. */
    public const MAX_TERMS = 20;
    public const MAX_TERM_LENGTH = 100;

    /** Préfixe d'un terme qui exige le nom entier du logiciel. */
    public const EXACT_PREFIX = '=';

    public static function sanitizeKind(mixed $kind): string
    {
        $kind = is_string($kind) ? $kind : '';

        return in_array($kind, self::KINDS, true) ? $kind : self::KIND_ASSISTANT;
    }

    /**
     * Termes saisis (un par ligne ou séparés par des virgules), nettoyés, sans doublon, sans terme
     * qui ne garde aucune lettre ni chiffre.
     *
     * @return list<string>
     */
    public static function parseTerms(string $text): array
    {
        $terms = [];
        $seen = [];
        foreach (preg_split('/[\r\n,]+/', $text) ?: [] as $term) {
            $term = mb_substr(trim($term), 0, self::MAX_TERM_LENGTH);
            $key = self::termKey($term);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $terms[] = $term;
            if (count($terms) >= self::MAX_TERMS) {
                break;
            }
        }

        return $terms;
    }

    /**
     * Termes enregistrés (JSON) : liste de chaînes, vide si le contenu est illisible.
     *
     * @return list<string>
     */
    public static function decodeTerms(?string $json): array
    {
        $decoded = json_decode((string) $json, true);
        if (!is_array($decoded)) {
            return [];
        }

        return self::parseTerms(implode("\n", array_filter($decoded, 'is_string')));
    }

    /** Clé de comparaison d'un terme (exact ou non), vide si inutilisable. */
    private static function termKey(string $term): string
    {
        $exact = str_starts_with($term, self::EXACT_PREFIX);
        $normalized = ApprovedApplicationRules::normalizeName($exact ? substr($term, 1) : $term);

        return $normalized === '' ? '' : ($exact ? self::EXACT_PREFIX : '') . $normalized;
    }

    /**
     * Longueur du terme reconnu dans le nom du logiciel, 0 s'il n'y est pas : mots entiers, ou nom
     * entier pour un terme « =... ».
     */
    public static function termScore(string $softwareName, string $term): int
    {
        $name = ApprovedApplicationRules::normalizeName($softwareName);
        $key = self::termKey($term);
        if ($name === '' || $key === '') {
            return 0;
        }
        if (str_starts_with($key, self::EXACT_PREFIX)) {
            $exact = substr($key, 1);

            return $name === $exact ? strlen($exact) : 0;
        }

        return str_contains(' ' . $name . ' ', ' ' . $key . ' ') ? strlen($key) : 0;
    }

    /**
     * Outil du catalogue reconnu dans le nom d'un logiciel : celui dont le terme reconnu est le
     * plus long (« GitHub Copilot » plutôt que « Copilot »), à égalité le premier du catalogue.
     *
     * @param array<int, list<string>> $toolTerms Identifiant de l'outil => termes.
     */
    public static function matchTool(string $softwareName, array $toolTerms): ?int
    {
        $best = null;
        $bestScore = 0;
        foreach ($toolTerms as $toolId => $terms) {
            foreach ($terms as $term) {
                $score = self::termScore($softwareName, $term);
                if ($score > $bestScore) {
                    $best = (int) $toolId;
                    $bestScore = $score;
                }
            }
        }

        return $best;
    }

    /**
     * Logiciels inventoriés rattachés à chaque outil.
     *
     * @param array<int, string>       $softwares Identifiant du logiciel => nom.
     * @param array<int, list<string>> $toolTerms Identifiant de l'outil => termes.
     * @return array<int, array<int, string>> Identifiant de l'outil => (identifiant du logiciel => nom).
     */
    public static function matchSoftwares(array $softwares, array $toolTerms): array
    {
        $matches = [];
        foreach ($softwares as $softwareId => $name) {
            $toolId = self::matchTool((string) $name, $toolTerms);
            if ($toolId !== null) {
                $matches[$toolId][(int) $softwareId] = (string) $name;
            }
        }

        return $matches;
    }

    /**
     * Une fiche d'un registre (système d'IA ou application approuvée) concerne-t-elle l'outil ? Par
     * le logiciel de GLPI lié à la fiche, sinon par le nom de la fiche comparé au nom de l'outil et
     * des logiciels repérés (même règle que le rapprochement des applications approuvées).
     *
     * @param array<int, string> $softwares Logiciels repérés de l'outil.
     */
    public static function sheetConcerns(
        string $toolName,
        array $softwares,
        int $sheetSoftwareId,
        string $sheetName
    ): bool {
        if ($sheetSoftwareId > 0 && isset($softwares[$sheetSoftwareId])) {
            return true;
        }
        foreach (array_merge([$toolName], array_values($softwares)) as $name) {
            if (
                ApprovedApplicationRules::nameMatches((string) $name, $sheetName)
                || ApprovedApplicationRules::nameMatches($sheetName, (string) $name)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Statut de l'outil d'après les statuts des fiches qui le concernent : refusé si une fiche le
     * refuse, déclaré s'il figure à un registre (en évaluation, approuvé, avec restrictions), sinon
     * non déclaré.
     *
     * @param list<string> $statuses
     */
    public static function registerStatus(array $statuses): string
    {
        if ($statuses === []) {
            return self::REGISTER_UNDECLARED;
        }

        return in_array('refused', $statuses, true) ? self::REGISTER_REFUSED : self::REGISTER_DECLARED;
    }

    /**
     * Synthèse des installations d'un outil : postes distincts, utilisateurs distincts, plus
     * ancienne date d'installation connue, plus récent inventaire.
     *
     * @param list<array{computers_id: int, users_id: int, date_install: ?string,
     *     last_inventory: ?string}> $installs
     * @return array{computers: list<int>, users: list<int>, first_seen: ?string, last_seen: ?string}
     */
    public static function summarize(array $installs): array
    {
        $computers = [];
        $users = [];
        $first = null;
        $last = null;
        foreach ($installs as $install) {
            $computers[(int) $install['computers_id']] = true;
            if ((int) $install['users_id'] > 0) {
                $users[(int) $install['users_id']] = true;
            }
            $date = self::dateOrNull($install['date_install'] ?? null);
            if ($date !== null && ($first === null || $date < $first)) {
                $first = $date;
            }
            $seen = self::dateOrNull($install['last_inventory'] ?? null);
            if ($seen !== null && ($last === null || $seen > $last)) {
                $last = $seen;
            }
        }

        return [
            'computers'  => array_keys($computers),
            'users'      => array_keys($users),
            'first_seen' => $first,
            'last_seen'  => $last,
        ];
    }

    private static function dateOrNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' || str_starts_with($value, '0000') ? null : $value;
    }

    /**
     * Indicateurs de la liste : outils repérés, non déclarés, refusés encore installés, postes
     * concernés par un outil non déclaré.
     *
     * @param list<array{register: string, computers: int}> $rows
     * @return array{total: int, undeclared: int, refused: int, declared: int, undeclared_computers: int}
     */
    public static function indicators(array $rows): array
    {
        $counts = ['total' => 0, 'undeclared' => 0, 'refused' => 0, 'declared' => 0, 'undeclared_computers' => 0];
        foreach ($rows as $row) {
            $counts['total']++;
            $register = (string) $row['register'];
            if (isset($counts[$register])) {
                $counts[$register]++;
            }
            if ($register === self::REGISTER_UNDECLARED) {
                $counts['undeclared_computers'] += (int) $row['computers'];
            }
        }

        return $counts;
    }
}
