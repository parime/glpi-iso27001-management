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

namespace GlpiPlugin\Grcmanager\Services\Policy;

/**
 * Issue #1783 (lot 1) : règles pures (sans GLPI) de « Mes politiques », la bibliothèque en lecture
 * des politiques qui s'adressent à la personne connectée, et du code court d'une politique.
 *
 * - Code : court (POL-SI-001), lettres, chiffres, tiret, point, tiret bas et barre oblique ; vide
 *   permis (aucun code). L'unicité (par entité, sans tenir compte de la casse) est vérifiée par la
 *   politique, avec la base.
 * - Recherche : par code et par nom, sans tenir compte de la casse ni des accents. Elle ne porte
 *   QUE sur la liste déjà filtrée par public (PolicyLibrary::getEntries()) : résultats, compteurs
 *   et suggestions sont calculés sur cette liste, jamais sur l'ensemble des politiques.
 * - État de l'accusé : confirmé (avec sa date), à confirmer (campagne ouverte), non confirmé
 *   (campagne close sans confirmation).
 */
final class PolicyLibraryRules
{
    public const CODE_MAX_LENGTH = 32;

    public const ACK_CONFIRMED = 'confirmed';
    public const ACK_TO_CONFIRM = 'to_confirm';
    public const ACK_NOT_CONFIRMED = 'not_confirmed';

    /** Longueur maximale de la recherche saisie (au-delà, coupée). */
    public const QUERY_MAX_LENGTH = 100;

    private const CODE_PATTERN = '#^[A-Za-z0-9][A-Za-z0-9._/-]*$#';

    /** Code saisi, normalisé : espaces retirés aux bords ; chaîne vide pour « aucun code ». */
    public static function normalizeCode(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** Code acceptable (vide permis) : court, sans espace ni caractère spécial. */
    public static function isValidCode(string $code): bool
    {
        if ($code === '') {
            return true;
        }

        return mb_strlen($code) <= self::CODE_MAX_LENGTH && preg_match(self::CODE_PATTERN, $code) === 1;
    }

    /** Recherche saisie, normalisée (espaces réduits, longueur bornée). */
    public static function normalizeQuery(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $query = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return mb_substr($query, 0, self::QUERY_MAX_LENGTH);
    }

    /**
     * État de l'accusé de la personne pour la campagne en vigueur.
     */
    public static function ackState(?string $acknowledged, string $campaignStatus): string
    {
        if ($acknowledged !== null && $acknowledged !== '') {
            return self::ACK_CONFIRMED;
        }

        return $campaignStatus === AcknowledgementRules::STATUS_OPEN ? self::ACK_TO_CONFIRM : self::ACK_NOT_CONFIRMED;
    }

    /**
     * Filtre la liste (déjà réduite au public) par code et par nom. Une recherche vide rend la liste.
     * Chaque mot doit se trouver dans le code ou dans le nom.
     *
     * @template T of array{code: string, title: string}
     * @param list<T> $entries
     * @return list<T>
     */
    public static function search(array $entries, string $query): array
    {
        $words = array_values(array_filter(
            explode(' ', self::fold(self::normalizeQuery($query))),
            static fn (string $word): bool => $word !== ''
        ));
        if ($words === []) {
            return $entries;
        }

        return array_values(array_filter($entries, static function (array $entry) use ($words): bool {
            $haystack = self::fold($entry['code'] . ' ' . $entry['title']);
            foreach ($words as $word) {
                if (!str_contains($haystack, $word)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Suggestions de la zone de recherche : codes et noms de la liste déjà réduite au public, sans
     * doublon, triés.
     *
     * @param list<array{code: string, title: string}> $entries
     * @return list<string>
     */
    public static function suggestions(array $entries): array
    {
        $values = [];
        foreach ($entries as $entry) {
            foreach ([$entry['code'], $entry['title']] as $value) {
                $value = trim($value);
                if ($value !== '') {
                    $values[$value] = true;
                }
            }
        }
        $list = array_map('strval', array_keys($values));
        sort($list, SORT_NATURAL | SORT_FLAG_CASE);

        return $list;
    }

    /**
     * Ordre de la liste : par code (les politiques sans code après), puis par nom.
     *
     * @template T of array{code: string, title: string}
     * @param list<T> $entries
     * @return list<T>
     */
    public static function sort(array $entries): array
    {
        usort($entries, static function (array $a, array $b): int {
            if (($a['code'] === '') !== ($b['code'] === '')) {
                return $a['code'] === '' ? 1 : -1;
            }

            return strnatcasecmp($a['code'], $b['code']) ?: strnatcasecmp($a['title'], $b['title']);
        });

        return $entries;
    }

    /** Minuscules sans accents, pour comparer. */
    private static function fold(string $text): string
    {
        $text = mb_strtolower($text);
        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);
            if (is_string($decomposed)) {
                $text = (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
            }
        }

        return $text;
    }
}
