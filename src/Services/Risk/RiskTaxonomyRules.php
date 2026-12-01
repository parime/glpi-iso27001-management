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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #1181 : taxonomie hiérarchique des risques, sans dépendance à GLPI (testé unitairement).
 *
 * L'arbre a pour racines les familles du registre : les cinq familles d'origine (personnes,
 * processus, physique, tiers, technique) et les familles ajoutées par l'organisation (stratégique,
 * financier, conformité...). Sous chaque famille, des sous-catégories sur autant de niveaux que
 * voulu. L'appétence, la tolérance et la déclaration d'appétence se fixent à n'importe quel niveau ;
 * une sous-catégorie sans réglage propre hérite de son parent le plus proche qui en a un, jusqu'à la
 * famille (ISO 31000 : les critères de risque se déclinent du général au particulier).
 *
 * Vélocité (délai avant que le risque produise ses effets) et tendance (évolution attendue de
 * l'exposition) complètent la fiche du risque.
 */
final class RiskTaxonomyRules
{
    /** Préfixe de la clé d'une famille ajoutée : « tx » suivi de l'identifiant de sa ligne. */
    public const CUSTOM_FAMILY_PREFIX = 'tx';

    /** Profondeur maximale de l'arbre sous une famille (garde-fou contre un arbre illisible). */
    public const MAX_DEPTH = 5;

    public const VELOCITIES = ['immediate', 'weeks', 'months', 'years'];
    public const TRENDS = ['increasing', 'stable', 'decreasing'];

    public static function familyKey(int $nodeId): string
    {
        return self::CUSTOM_FAMILY_PREFIX . $nodeId;
    }

    /** Identifiant de la ligne d'une famille ajoutée, 0 pour une famille d'origine ou une clé inconnue. */
    public static function familyNodeId(string $key): int
    {
        return preg_match('/^' . self::CUSTOM_FAMILY_PREFIX . '([1-9]\d*)$/', $key, $m) === 1 ? (int) $m[1] : 0;
    }

    public static function normalizeVelocity(mixed $value): string
    {
        return is_string($value) && in_array($value, self::VELOCITIES, true) ? $value : '';
    }

    public static function normalizeTrend(mixed $value): string
    {
        return is_string($value) && in_array($value, self::TRENDS, true) ? $value : '';
    }

    /**
     * Chaîne des ancêtres d'un nœud, du nœud lui-même jusqu'à la racine de l'arbre. S'arrête sur un
     * parent inconnu ou sur une boucle (données abîmées) au lieu de tourner sans fin.
     *
     * @param array<int, array{parent: int}> $nodes identifiant => ['parent' => identifiant du parent, 0 = racine]
     * @return list<int>
     */
    public static function chain(array $nodes, int $id): array
    {
        $chain = [];
        while ($id > 0 && isset($nodes[$id]) && !in_array($id, $chain, true)) {
            $chain[] = $id;
            $id = (int) $nodes[$id]['parent'];
        }

        return $chain;
    }

    /**
     * Rattacher $id sous $parent créerait-il une boucle (le parent est le nœud lui-même ou l'un de
     * ses descendants) ?
     *
     * @param array<int, array{parent: int}> $nodes
     */
    public static function wouldCycle(array $nodes, int $id, int $parent): bool
    {
        return $id > 0 && in_array($id, self::chain($nodes, $parent), true);
    }

    /**
     * Profondeur d'un nœud sous sa famille : 1 pour un enfant direct d'une famille d'origine,
     * 0 pour une famille ajoutée (racine), etc.
     *
     * @param array<int, array{parent: int, is_family?: bool}> $nodes
     */
    public static function depth(array $nodes, int $id): int
    {
        $depth = 0;
        foreach (self::chain($nodes, $id) as $nodeId) {
            if (empty($nodes[$nodeId]['is_family'])) {
                $depth++;
            }
        }

        return $depth;
    }

    /**
     * Appétence effective d'un nœud : la sienne si elle est fixée, sinon celle de l'ancêtre le plus
     * proche qui en a une, sinon celle de la famille. Renvoie aussi d'où elle vient (identifiant du
     * nœud, 0 pour la famille) pour l'afficher (« héritée de... »).
     *
     * @param array<int, array{parent: int, appetite_level?: string, tolerance_level?: string,
     *     statement?: string}> $nodes
     * @param array{appetite_level?: string, tolerance_level?: string, statement?: string}|null $family
     * @return array{appetite: string, tolerance: string, statement: string, source: int, defined: bool}
     */
    public static function effective(array $nodes, int $id, ?array $family): array
    {
        foreach (self::chain($nodes, $id) as $nodeId) {
            $appetite = (string) ($nodes[$nodeId]['appetite_level'] ?? '');
            if (RiskAppetiteRules::isLevel($appetite)) {
                return [
                    'appetite'  => $appetite,
                    'tolerance' => (string) ($nodes[$nodeId]['tolerance_level'] ?? ''),
                    'statement' => (string) ($nodes[$nodeId]['statement'] ?? ''),
                    'source'    => $nodeId,
                    'defined'   => true,
                ];
            }
        }
        $appetite = (string) ($family['appetite_level'] ?? '');

        return [
            'appetite'  => $appetite,
            'tolerance' => (string) ($family['tolerance_level'] ?? ''),
            'statement' => (string) ($family['statement'] ?? ''),
            'source'    => 0,
            'defined'   => RiskAppetiteRules::isLevel($appetite),
        ];
    }

    /**
     * Libellé complet d'un nœud : « Famille > Parent > Nœud ».
     *
     * @param array<int, array{parent: int, name: string}> $nodes
     */
    public static function path(array $nodes, int $id, string $familyLabel, string $separator = ' > '): string
    {
        $names = array_reverse(array_map(
            static fn (int $nodeId): string => (string) $nodes[$nodeId]['name'],
            self::chain($nodes, $id)
        ));
        if ($familyLabel !== '' && ($names === [] || $names[0] !== $familyLabel)) {
            array_unshift($names, $familyLabel);
        }

        return implode($separator, $names);
    }

    /**
     * Ordre d'affichage en arbre (parcours en profondeur), chaque nœud suivi de ses enfants triés par
     * nom ; renvoie identifiant => profondeur depuis $root.
     *
     * @param array<int, array{parent: int, name: string}> $nodes
     * @return array<int, int>
     */
    public static function treeOrder(array $nodes, int $root = 0, int $depth = 0): array
    {
        $children = array_filter($nodes, static fn (array $n): bool => (int) $n['parent'] === $root);
        uasort(
            $children,
            static fn (array $a, array $b): int => strnatcasecmp((string) $a['name'], (string) $b['name'])
        );
        $order = [];
        foreach (array_keys($children) as $id) {
            if ($id === $root || $depth > self::MAX_DEPTH + 1) {
                continue;
            }
            $order[$id] = $depth;
            $order += self::treeOrder($nodes, $id, $depth + 1);
        }

        return $order;
    }
}
