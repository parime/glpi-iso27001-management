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

namespace GlpiPlugin\Grcmanager\Services\Ens;

use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Ens\EnsCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1874 : règles du registre ENS (Real Decreto 311/2022, annexes I et II), sans dépendance à
 * GLPI.
 *
 * La « catégorie » enregistrée par entité est sa catégorisation complète : le niveau de chaque
 * dimension, dans l'ordre C, I, T, A, D (« MBB-A » : B bajo, M medio, A alto, « - » dimension non
 * affectée). La catégorie du système en découle (Annexe I, paragraphe 4) : la plus haute des cinq.
 * Un niveau de dimension n'est pas relevé par la catégorie : une mesure exigée par dimension suit le
 * niveau de ses propres dimensions (le plus haut quand elle en cite plusieurs, interprétation de ce
 * projet : le texte ne le dit pas en toutes lettres).
 */
final class EnsRules implements NationalRegisterRules
{
    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-ens';

    /** Confidentialité, intégrité, traçabilité, authenticité, disponibilité (initiales officielles). */
    public const DIMENSIONS = ['C', 'I', 'T', 'A', 'D'];

    /** Niveaux BAJO, MEDIO, ALTO d'une dimension ; catégories BÁSICA, MEDIA, ALTA d'un système. */
    public const LEVELS = ['B', 'M', 'A'];

    private const NOT_AFFECTED = '-';

    public static function normalizeCategory(mixed $value): string
    {
        return is_string($value) && preg_match('/^[BMA-]{5}$/D', $value) === 1 && trim($value, '-') !== ''
            ? $value : '';
    }

    /**
     * Catégorisation à enregistrer pour les niveaux choisis ; '' quand aucune dimension n'est affectée.
     *
     * @param array<mixed> $levels dimension => niveau
     */
    public static function categorisation(array $levels): string
    {
        $value = '';
        foreach (self::DIMENSIONS as $dimension) {
            $level = $levels[$dimension] ?? null;
            $value .= in_array($level, self::LEVELS, true) ? $level : self::NOT_AFFECTED;
        }

        return self::normalizeCategory($value);
    }

    /**
     * Niveau de chaque dimension, '' si elle n'est pas affectée.
     *
     * @return array<string, string>
     */
    public static function levelsOf(string $categorisation): array
    {
        $value = self::normalizeCategory($categorisation);
        $levels = array_fill_keys(self::DIMENSIONS, '');
        foreach ($value === '' ? [] : self::DIMENSIONS as $position => $dimension) {
            $levels[$dimension] = $value[$position] === self::NOT_AFFECTED ? '' : $value[$position];
        }

        return $levels;
    }

    /** Catégorie du système (B, M ou A) ; '' sans catégorisation. */
    public static function systemCategory(string $categorisation): string
    {
        return self::highest(self::levelsOf($categorisation));
    }

    /**
     * Renforts exigés d'une mesure : null si la mesure n'est pas exigée, sinon une liste de groupes ;
     * il faut un renfort de chaque groupe (plusieurs renforts dans un groupe : au choix).
     *
     * @return list<list<string>>|null
     */
    public static function required(string $code, string $categorisation): ?array
    {
        $levels = self::levelsOf($categorisation);
        $dimensions = Catalog::dimensionsOf($code);
        if ($dimensions !== []) {
            $levels = array_intersect_key($levels, array_flip($dimensions));
        }
        $rule = Catalog::measures()[$code]['levels'][self::highest($levels)] ?? null;
        if ($rule === null) {
            return null;
        }

        return $rule === '' ? [] : array_map(
            static fn (string $group): array => explode('|', $group),
            explode('+', $rule)
        );
    }

    /**
     * Groupes de renforts exigés dont aucun renfort n'est en place.
     *
     * @param list<list<string>> $required voir required()
     * @param list<string> $inPlace
     * @return list<list<string>>
     */
    public static function missing(array $required, array $inPlace): array
    {
        return array_values(array_filter(
            $required,
            static fn (array $group): bool => array_intersect($group, $inPlace) === []
        ));
    }

    /**
     * Écriture courte des renforts : « [R2 / R3] + R5 » (au choix entre crochets).
     *
     * @param list<list<string>> $groups
     */
    public static function notation(array $groups): string
    {
        return implode(' + ', array_map(
            static fn (array $group): string => count($group) > 1 ? '[' . implode(' / ', $group) . ']' : $group[0],
            $groups
        ));
    }

    /**
     * Renforts connus de la mesure seulement, sans doublon, dans l'ordre du texte.
     *
     * @return list<string>
     */
    public static function reinforcements(string $code, mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', is_scalar($value) ? (string) $value : '');

        return array_values(array_intersect(Catalog::reinforcementsOf($code), array_filter($values, 'is_string')));
    }

    /**
     * Fiches des mesures exigées par la catégorisation, dans l'ordre de l'Annexe II, avec les renforts
     * exigés (`required`) et manquants (`missing`). Une mesure notée mise en œuvre à laquelle il manque
     * un renfort exigé compte comme en cours (l'état saisi reste dans `recorded_status`), sauf si une
     * mesure compensatoire est décrite (article 28.3) : passer à une catégorie supérieure ne laisse
     * donc pas croire que tout est conforme.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function inCatalog(array $rows, string $category): array
    {
        $byCode = array_column($rows, null, 'code');
        $kept = [];
        foreach (Catalog::codes() as $code) {
            $required = self::required($code, $category);
            if ($required === null || !isset($byCode[$code])) {
                continue;
            }
            $row = $byCode[$code];
            $status = AcnRules::normalizeStatus($row['implementation_status'] ?? '');
            $missing = trim((string) ($row['compensation'] ?? '')) === ''
                ? self::missing($required, self::reinforcements($code, $row['reinforcements'] ?? '')) : [];
            $row['recorded_status'] = $status;
            $row['required'] = $required;
            $row['missing'] = $missing;
            if ($missing !== [] && AcnRules::isDone($row)) {
                $row['implementation_status'] = 'in_progress';
            }
            $kept[] = $row;
        }

        return $kept;
    }

    /**
     * Mesures de l'Annexe II que la catégorisation n'exige pas.
     *
     * @return list<string>
     */
    public static function notRequired(string $categorisation): array
    {
        return array_values(array_filter(
            Catalog::codes(),
            static fn (string $code): bool => self::required($code, $categorisation) === null
        ));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{total: int, applicable: int, not_applicable: int, by_status: array<string, int>,
     *     rate: float|null, done: int, overdue: int, unassigned: int}
     */
    public static function summary(array $rows, string $today): array
    {
        return RecyfRules::summary($rows, $today);
    }

    /**
     * Mesures à créer pour qu'une entité ait toute l'Annexe II (changer de catégorisation ne perd ni ne
     * recrée rien).
     *
     * @param list<string> $existing codes déjà enregistrés
     * @return list<string>
     */
    public static function missingCodes(array $existing): array
    {
        return array_values(array_diff(Catalog::codes(), $existing));
    }

    /**
     * @param list<int> $chain entité puis ses parents jusqu'à la racine
     * @param array<int, string> $categories entité => catégorisation réglée
     */
    public static function registerEntity(array $chain, array $categories): ?int
    {
        foreach ($chain as $entityId) {
            if (self::normalizeCategory($categories[$entityId] ?? '') !== '') {
                return $entityId;
            }
        }

        return null;
    }

    /** @param array<string, string> $levels */
    private static function highest(array $levels): string
    {
        $highest = '';
        foreach (self::LEVELS as $level) {
            if (in_array($level, $levels, true)) {
                $highest = $level;
            }
        }

        return $highest;
    }
}
