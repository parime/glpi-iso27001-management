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
 * - Recherche : par code, par nom et (lot 2) dans le texte approuvé figé, sans tenir compte de la
 *   casse ni des accents. Elle ne porte QUE sur la liste déjà filtrée par public
 *   (PolicyLibrary::getEntries()) : résultats, compteurs et suggestions sont calculés sur cette
 *   liste, jamais sur l'ensemble des politiques. Les politiques trouvées par leur code ou leur nom
 *   passent avant celles trouvées seulement dans leur texte ; pour ces dernières, un extrait du
 *   passage trouvé (texte brut découpé, échappé par le gabarit) montre le terme.
 * - État de l'accusé : confirmé (avec sa date), à confirmer (campagne ouverte), non confirmé
 *   (campagne close sans confirmation) ; « pour information » quand la politique est montrée sans
 *   avoir été diffusée à la personne (lot 3).
 * - Classification de confidentialité (lot 3), qui décide qui voit la politique en bibliothèque :
 *   publique (toute personne connectée de l'entité, même sans diffusion), interne (destinataires
 *   de la diffusion en vigueur : comportement du lot 1, valeur par défaut), restreinte
 *   (destinataires et gestionnaires de la politique).
 */
final class PolicyLibraryRules
{
    public const CODE_MAX_LENGTH = 32;

    public const ACK_CONFIRMED = 'confirmed';
    public const ACK_TO_CONFIRM = 'to_confirm';
    public const ACK_NOT_CONFIRMED = 'not_confirmed';
    /** Issue #1783 (lot 3) : politique montrée sans diffusion à la personne (aucun accusé attendu). */
    public const ACK_NOT_SENT = 'not_sent';

    /** Issue #1783 (lot 3) : classification de confidentialité d'une politique. */
    public const CONFIDENTIALITY_PUBLIC = 'public';
    public const CONFIDENTIALITY_INTERNAL = 'internal';
    public const CONFIDENTIALITY_RESTRICTED = 'restricted';

    /** @var list<string> */
    public const CONFIDENTIALITIES = [
        self::CONFIDENTIALITY_PUBLIC, self::CONFIDENTIALITY_INTERNAL, self::CONFIDENTIALITY_RESTRICTED,
    ];

    /** Longueur maximale de la recherche saisie (au-delà, coupée). */
    public const QUERY_MAX_LENGTH = 100;

    /** Issue #1783 (lot 2) : nombre de caractères gardés de part et d'autre du terme trouvé. */
    public const EXCERPT_RADIUS = 90;

    /**
     * Issue #1826 : durée de conservation du journal de consultation, en jours. 0 : sans limite.
     * Bornée pour qu'une saisie aberrante ne vide pas le journal ni ne le garde indéfiniment par
     * erreur de frappe (dix ans au plus).
     */
    public const CONSULTATION_RETENTION_DEFAULT_DAYS = 365;
    public const CONSULTATION_RETENTION_MAX_DAYS = 3650;

    private const CODE_PATTERN = '#^[A-Za-z0-9][A-Za-z0-9._/-]*$#';

    /**
     * Issue #1826 : durée saisie ou enregistrée, bornée entre 0 (sans limite) et le maximum. Une
     * valeur absente ou non numérique donne la durée par défaut (365 jours).
     */
    public static function normalizeConsultationRetention(mixed $days): int
    {
        if (is_string($days)) {
            $days = trim($days);
        }
        if (!is_numeric($days)) {
            return self::CONSULTATION_RETENTION_DEFAULT_DAYS;
        }

        return max(0, min(self::CONSULTATION_RETENTION_MAX_DAYS, (int) $days));
    }

    /**
     * Issue #1826 : instant (Y-m-d H:i:s) avant lequel une consultation a dépassé la durée de
     * conservation ; null sans limite (0) ou si l'instant courant est illisible.
     */
    public static function consultationRetentionLimit(int $days, string $now): ?string
    {
        $days = self::normalizeConsultationRetention($days);
        if ($days === 0 || strtotime($now) === false) {
            return null;
        }

        return (new \DateTimeImmutable($now))->modify('-' . $days . ' days')->format('Y-m-d H:i:s');
    }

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

    /** Classification enregistrée : une valeur connue, interne sinon (comportement du lot 1). */
    public static function sanitizeConfidentiality(mixed $value): string
    {
        return in_array($value, self::CONFIDENTIALITIES, true) ? (string) $value : self::CONFIDENTIALITY_INTERNAL;
    }

    /**
     * Issue #1783 (lot 3) : la politique est-elle visible en bibliothèque pour cette personne ?
     * La personne destinataire de la diffusion en vigueur la voit toujours ; sinon, seulement une
     * politique publique (personne connectée de l'entité) ou restreinte (gestionnaire). Une politique
     * interne reste réservée aux destinataires.
     */
    public static function isVisible(string $confidentiality, bool $recipient, bool $inEntity, bool $manager): bool
    {
        if ($recipient) {
            return true;
        }

        return match (self::sanitizeConfidentiality($confidentiality)) {
            self::CONFIDENTIALITY_PUBLIC     => $inEntity,
            self::CONFIDENTIALITY_RESTRICTED => $manager,
            default                          => false,
        };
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
     * Filtre la liste (déjà réduite au public) par code, par nom et par texte approuvé. Une
     * recherche vide rend la liste. Chaque mot doit se trouver dans le code, le nom ou le texte ;
     * les politiques dont le code ou le nom contient tous les mots passent en premier.
     *
     * @template T of array{code: string, title: string, text?: string}
     * @param list<T> $entries
     * @return list<T>
     */
    public static function search(array $entries, string $query): array
    {
        $words = self::words($query);
        if ($words === []) {
            return $entries;
        }

        $byName = [];
        $byText = [];
        foreach ($entries as $entry) {
            $name = self::fold($entry['code'] . "\n" . $entry['title']);
            if (self::containsAll($name, $words)) {
                $byName[] = $entry;
                continue;
            }
            $text = self::fold($name . "\n" . (string) ($entry['text'] ?? ''));
            if (self::containsAll($text, $words)) {
                $byText[] = $entry;
            }
        }

        return array_merge($byName, $byText);
    }

    /**
     * Mots de la recherche, en minuscules sans accents.
     *
     * @return list<string>
     */
    public static function words(string $query): array
    {
        return array_values(array_filter(
            explode(' ', self::fold(self::normalizeQuery($query))),
            static fn (string $word): bool => $word !== ''
        ));
    }

    /**
     * Le texte contient-il un des mots de la recherche ? (sans tenir compte de la casse ni des accents)
     */
    public static function textMatches(string $text, string $query): bool
    {
        $folded = self::fold($text);
        foreach (self::words($query) as $word) {
            if (str_contains($folded, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Issue #1783 (lot 2) : extrait du texte autour du premier mot de la recherche qui s'y trouve.
     * Rendu en trois morceaux de texte brut (avant, terme tel qu'écrit dans le texte, après) : le
     * gabarit les échappe et met le terme en évidence, sans aucun HTML venu du texte. Les blancs sont
     * réduits à une espace ; un extrait coupé commence ou finit par « … ». Null si aucun mot n'est
     * dans le texte.
     *
     * @return array{before: string, match: string, after: string}|null
     */
    public static function excerpt(string $text, string $query, int $radius = self::EXCERPT_RADIUS): ?array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $words = self::words($query);
        if ($text === '' || $words === []) {
            return null;
        }
        $chars = mb_str_split($text);
        // Texte replié caractère par caractère, avec la position d'origine de chaque caractère replié.
        $folded = '';
        $origin = [];
        foreach ($chars as $index => $char) {
            foreach (mb_str_split(self::fold($char)) as $part) {
                $folded .= $part;
                $origin[] = $index;
            }
        }
        foreach ($words as $word) {
            $position = mb_strpos($folded, $word);
            if ($position === false) {
                continue;
            }
            $start = $origin[$position];
            $end = $origin[$position + mb_strlen($word) - 1] + 1;
            $from = max(0, $start - $radius);
            $to = min(count($chars), $end + $radius);
            $before = implode('', array_slice($chars, $from, $start - $from));
            $after = implode('', array_slice($chars, $end, $to - $end));
            if ($from > 0) {
                // Coupé au début : on repart au mot suivant.
                $space = mb_strpos($before, ' ');
                $before = '…' . ($space === false ? $before : mb_substr($before, $space + 1));
            }
            if ($to < count($chars)) {
                $space = mb_strrpos($after, ' ');
                $after = ($space === false ? $after : mb_substr($after, 0, $space)) . '…';
            }

            return [
                'before' => $before,
                'match'  => implode('', array_slice($chars, $start, $end - $start)),
                'after'  => $after,
            ];
        }

        return null;
    }

    /**
     * @param list<string> $words
     */
    private static function containsAll(string $haystack, array $words): bool
    {
        foreach ($words as $word) {
            if (!str_contains($haystack, $word)) {
                return false;
            }
        }

        return true;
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
