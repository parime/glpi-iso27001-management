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

namespace GlpiPlugin\Grcmanager\Services\Mapping;

/**
 * Issue #1448 : nature d'une correspondance entre une exigence d'un référentiel source et une
 * exigence d'un référentiel cible. Relations ensemblistes, dans l'esprit des correspondances du
 * programme OLIR du NIST (NIST IR 8278 Rev. 1, « set theory relationship mapping »,
 * https://csrc.nist.gov/pubs/ir/8278/r1/final) ; les noms sont ceux du plugin, pas une reprise
 * d'un vocabulaire publié.
 */
final class MappingRelationship
{
    /** Les deux exigences demandent la même chose. */
    public const EQUIVALENT = 'equivalent';
    /** L'exigence source est entièrement couverte par la cible, qui demande davantage. */
    public const SOURCE_IN_TARGET = 'source_in_target';
    /** L'exigence source couvre entièrement la cible, et demande davantage. */
    public const TARGET_IN_SOURCE = 'target_in_source';
    /** Les deux exigences se recoupent en partie. */
    public const PARTIAL = 'partial';
    /** Lien sans nature précisée par la table importée. */
    public const RELATED = 'related';

    public const ALL = [
        self::EQUIVALENT,
        self::SOURCE_IN_TARGET,
        self::TARGET_IN_SOURCE,
        self::PARTIAL,
        self::RELATED,
    ];

    /**
     * Valeurs acceptées dans la colonne « relationship » d'un fichier, après mise en forme
     * (minuscules, sans accent, mots séparés par « _ »). Une cellule vide vaut RELATED.
     */
    private const ALIASES = [
        self::EQUIVALENT       => ['equivalent', 'equal', 'equals', 'equivalent_to', 'egal', 'identique', '='],
        self::SOURCE_IN_TARGET => ['source_in_target', 'subset', 'subset_of', 'inclus', 'incluse', 'inclus_dans',
            'incluse_dans', '<'],
        self::TARGET_IN_SOURCE => ['target_in_source', 'superset', 'superset_of', 'englobe', 'contient', '>'],
        self::PARTIAL          => ['partial', 'intersects', 'intersects_with', 'intersection', 'partiel', 'partielle',
            'recoupe', '~'],
        self::RELATED          => ['related', 'related_to', 'lie', 'liee', 'lien', 'voir'],
    ];

    /** Relation reconnue dans une cellule, '' si inconnue ; cellule vide : RELATED. */
    public static function fromCell(string $cell): string
    {
        $cell = trim($cell);
        if ($cell === '') {
            return self::RELATED;
        }
        $slug = in_array($cell, ['=', '<', '>', '~'], true) ? $cell : self::slug($cell);
        foreach (self::ALIASES as $relationship => $aliases) {
            if (in_array($slug, $aliases, true)) {
                return $relationship;
            }
        }

        return '';
    }

    /**
     * Relation enregistrée telle quelle si elle est connue, sinon « liée » (valeur sûre pour une
     * ligne venue d'ailleurs que de l'analyse du CSV).
     */
    public static function known(mixed $relationship): string
    {
        return is_string($relationship) && in_array($relationship, self::ALL, true)
            ? $relationship
            : self::RELATED;
    }

    /**
     * Même lien lu dans l'autre sens (de la cible vers la source) : l'inclusion s'inverse, les
     * autres relations sont symétriques.
     */
    public static function inverse(string $relationship): string
    {
        return match ($relationship) {
            self::SOURCE_IN_TARGET => self::TARGET_IN_SOURCE,
            self::TARGET_IN_SOURCE => self::SOURCE_IN_TARGET,
            default                => $relationship,
        };
    }

    /**
     * Couverture complète de l'exigence lue : l'autre exigence la couvre entièrement (équivalente,
     * ou plus large qu'elle).
     */
    public static function coversFully(string $relationship): bool
    {
        return in_array($relationship, [self::EQUIVALENT, self::SOURCE_IN_TARGET], true);
    }

    private static function slug(string $value): string
    {
        $value = mb_strtolower($value);
        $value = strtr($value, [
            'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $value), '_');
    }
}
