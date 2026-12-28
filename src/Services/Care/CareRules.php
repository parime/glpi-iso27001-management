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

namespace GlpiPlugin\Grcmanager\Services\Care;

use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Care\CareCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1883 : règles du registre CaRE, sans dépendance à GLPI.
 *
 * La « catégorie » enregistrée par entité dit qui répond et à quels domaines, par exemple « ght+1+2 » :
 * forme de l'établissement (TYPES), puis domaines suivis (CareCatalogDefaults::DOMAINS). La forme écarte
 * les objectifs réservés aux GHT. Les domaines 1 et 1 bis partagent leurs objectifs : un seul des deux.
 */
final class CareRules implements NationalRegisterRules
{
    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-care';

    public const TYPE_GROUP = 'ght';

    /** GHT, établissement public hors GHT, établissement privé. */
    public const TYPES = [self::TYPE_GROUP, 'public', 'private'];

    /** États calculés d'une valeur atteinte face à la valeur demandée. */
    public const VALUE_NONE = 'none';
    public const VALUE_MISSING = 'missing';
    public const VALUE_MET = 'met';
    public const VALUE_MISSED = 'missed';

    /** Plus grande valeur acceptée (colonne decimal(8,2)). */
    private const MAX_VALUE = 999999.99;

    /**
     * Catégorie à enregistrer ; '' (entité non suivie) si la forme est inconnue ou sans domaine.
     *
     * @param array<mixed> $domains
     */
    public static function category(mixed $type, array $domains): string
    {
        $kept = array_values(array_filter(
            array_map('strval', array_keys(Catalog::DOMAINS)),
            static fn (string $domain): bool => in_array($domain, $domains, true)
        ));
        if (in_array('1', $kept, true)) {
            $kept = array_values(array_diff($kept, ['1b']));
        }

        return in_array($type, self::TYPES, true) && $kept !== [] ? $type . '+' . implode('+', $kept) : '';
    }

    public static function normalizeCategory(mixed $value): string
    {
        $parts = explode('+', is_string($value) ? $value : '');

        return self::category($parts[0], array_slice($parts, 1));
    }

    public static function typeOf(string $category): string
    {
        return explode('+', self::normalizeCategory($category))[0];
    }

    /** @return list<string> */
    public static function domainsOf(string $category): array
    {
        return array_slice(explode('+', self::normalizeCategory($category)), 1);
    }

    /**
     * Objectifs demandés à une entité.
     *
     * @return list<string>
     */
    public static function codesFor(string $category): array
    {
        $isGroup = self::typeOf($category) === self::TYPE_GROUP;

        return array_values(array_filter(
            array_merge(...array_map(Catalog::codesOf(...), self::domainsOf($category))),
            static fn (string $code): bool => $isGroup || !Catalog::isGroupOnly($code)
        ));
    }

    /** Domaine par lequel l'entité suit un objectif ; à défaut, premier domaine qui le contient. */
    public static function domainFor(string $code, string $category): string
    {
        $domains = [...self::domainsOf($category), ...array_map('strval', array_keys(Catalog::DOMAINS))];
        foreach ($domains as $domain) {
            if (in_array($code, Catalog::codesOf($domain), true)) {
                return $domain;
            }
        }

        return '';
    }

    /** Valeur saisie : nombre positif, virgule acceptée ; null si vide ou illisible. */
    public static function normalizeValue(mixed $value): ?float
    {
        $value = is_scalar($value) ? str_replace([',', ' '], ['.', ''], trim((string) $value)) : '';

        return is_numeric($value) && (float) $value >= 0 && (float) $value <= self::MAX_VALUE
            ? round((float) $value, 2) : null;
    }

    /**
     * Valeur atteinte face à la valeur demandée. Une valeur absente n'est pas un échec : certaines ne
     * concernent que des cas précis (annuaire réservé aux sauvegardes, plusieurs établissements).
     */
    public static function valueState(string $code, ?float $value): string
    {
        $target = Catalog::target($code);
        if ($target === null) {
            return self::VALUE_NONE;
        }
        if ($value === null) {
            return self::VALUE_MISSING;
        }
        [$direction, $limit] = $target;
        $met = match ($direction) {
            '>='    => $value >= $limit,
            '<='    => $value <= $limit,
            '<'     => $value < $limit,
            default => true,
        };

        return $met ? self::VALUE_MET : self::VALUE_MISSED;
    }

    /**
     * Fiches des objectifs demandés, dans l'ordre du texte, avec l'état de leur valeur (`value_state`).
     * Un objectif noté mis en œuvre dont la valeur n'atteint pas la cible compte comme en cours ; l'état
     * saisi reste dans `recorded_status`.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function inCatalog(array $rows, string $category): array
    {
        $byCode = array_column($rows, null, 'code');
        $kept = [];
        foreach (array_intersect(self::codesFor($category), array_keys($byCode)) as $code) {
            $row = $byCode[$code];
            $row['achieved'] = self::normalizeValue($row['achieved'] ?? null);
            $row['value_state'] = self::valueState($code, $row['achieved']);
            $row['recorded_status'] = AcnRules::normalizeStatus($row['implementation_status'] ?? '');
            if ($row['value_state'] === self::VALUE_MISSED && AcnRules::isDone($row)) {
                $row['implementation_status'] = 'in_progress';
            }
            $kept[] = $row;
        }

        return $kept;
    }

    /**
     * Synthèse commune des registres, plus les valeurs sous la cible et celles à renseigner (objectifs
     * applicables seulement).
     *
     * @param list<array<string, mixed>> $rows voir inCatalog()
     * @return array<string, mixed>
     */
    public static function summary(array $rows, string $today): array
    {
        $states = array_count_values(array_column(
            array_filter($rows, static fn (array $row): bool => AcnRules::isApplicable($row)),
            'value_state'
        ));

        return RecyfRules::summary($rows, $today) + [
            'missed'  => $states[self::VALUE_MISSED] ?? 0,
            'missing' => $states[self::VALUE_MISSING] ?? 0,
        ];
    }

    /**
     * Objectifs à créer pour qu'une entité ait tout le catalogue (changer de réglage ne perd ni ne recrée
     * rien).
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
     * @param array<int, string> $categories entité => catégorie réglée
     */
    public static function registerEntity(array $chain, array $categories): ?int
    {
        $followed = array_filter(
            $chain,
            static fn (int $entityId): bool => self::normalizeCategory($categories[$entityId] ?? '') !== ''
        );

        return $followed === [] ? null : reset($followed);
    }

    /**
     * Étapes d'un domaine avec leur état au jour donné : passée, en cours, à venir.
     *
     * @return list<array{key: string, start: string, end: string, state: string}>
     */
    public static function calendar(string $domain, string $today): array
    {
        $steps = [];
        foreach (Catalog::DOMAINS[$domain]['calendar'] ?? [] as $key => [$start, $end]) {
            $steps[] = [
                'key'   => $key,
                'start' => $start,
                'end'   => $end,
                'state' => match (true) {
                    $today > $end   => 'past',
                    $today < $start => 'coming',
                    default         => 'open',
                },
            ];
        }

        return $steps;
    }
}
