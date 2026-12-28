<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager\Services\Regulatory;

use GlpiPlugin\Grcmanager\Services\Cve\CertFrRules;
use GlpiPlugin\Grcmanager\Services\Cve\SafeUrl;

/**
 * Issue #1869 : sources publiques de la veille réglementaire (flux RSS 2.0), PHP pur. Liste fermée de
 * sites officiels, tous désactivés par défaut ; les adresses ne sont pas saisies par l'administrateur
 * (aucune adresse libre à appeler). Adresses vérifiées le 28/12/2026 :
 *
 * - EUR-Lex, flux prédéfinis « 1 - All Parliament and Council legislation » (rssId=162) et
 *   « 5 - Acts of the Official Journal L » (rssId=222, qui comprend les actes d'exécution) :
 *   https://eur-lex.europa.eu/content/help/my-eurlex/my-rss-feeds.html
 *   réutilisation : https://eur-lex.europa.eu/content/help/data-reuse/reuse-contents-eurlex-details.html
 * - CNIL, flux « Actualités CNIL » : https://www.cnil.fr/fr/rss.xml
 * - Comité européen de la protection des données, flux annoncé par
 *   https://www.edpb.europa.eu/news/news_en : https://www.edpb.europa.eu/feed/news_en
 * - Commission européenne, « Shaping Europe's digital future » (NIS2, CRA, AI Act) :
 *   https://digital-strategy.ec.europa.eu/en/rss.xml
 *
 * L'ENISA et l'ANSSI n'offrent pas de flux de leurs actualités lisible par un serveur à cette date
 * (page absente, contrôle anti-robot) : ces évolutions se saisissent à la main.
 *
 * Le contenu reçu n'est pas de confiance : XML sans DTD ni réseau, taille et nombre d'éléments
 * limités, texte sans balise, liens https sur les hôtes de la source seulement.
 */
final class RegulatoryFeedRules
{
    /** Réponse plus grande : refusée sans être analysée. */
    public const MAX_BYTES = 3_000_000;
    public const MAX_ITEMS = 200;
    public const MAX_KEYWORDS = 60;

    public const ERROR_SIZE = 'too_large';
    public const ERROR_FORMAT = 'not_rss';

    /**
     * Sources : nom propre de l'émetteur (non traduit), adresse du flux, hôtes admis pour les liens,
     * `broad` si le flux couvre tous les domaines du droit (seuls les éléments qui citent un mot-clé
     * sont alors gardés).
     */
    public const SOURCES = [
        'eurlex_legislation' => [
            'label' => 'EUR-Lex - Parliament and Council legislation',
            'url'   => 'https://eur-lex.europa.eu/EN/display-feed.rss?rssId=162',
            'hosts' => ['eur-lex.europa.eu'],
            'broad' => true,
        ],
        'eurlex_oj_l'        => [
            'label' => 'EUR-Lex - Official Journal, L series',
            'url'   => 'https://eur-lex.europa.eu/EN/display-feed.rss?rssId=222',
            'hosts' => ['eur-lex.europa.eu'],
            'broad' => true,
        ],
        'cnil'               => [
            'label' => 'CNIL',
            'url'   => 'https://www.cnil.fr/fr/rss.xml',
            'hosts' => ['www.cnil.fr', 'cnil.fr'],
            'broad' => false,
        ],
        'edpb'               => [
            'label' => 'EDPB / CEPD',
            'url'   => 'https://www.edpb.europa.eu/feed/news_en',
            'hosts' => ['www.edpb.europa.eu', 'edpb.europa.eu'],
            'broad' => false,
        ],
        'ec_digital'         => [
            'label' => 'European Commission - Digital strategy',
            'url'   => 'https://digital-strategy.ec.europa.eu/en/rss.xml',
            'hosts' => ['digital-strategy.ec.europa.eu'],
            'broad' => false,
        ],
    ];

    /** Mots-clés par défaut des sources générales (flux en anglais). */
    public const DEFAULT_KEYWORDS = [
        'cyber', 'information security', 'network and information', 'data protection', 'personal data', 'privacy',
        'artificial intelligence', 'operational resilience', 'critical entities', 'digital', 'cloud',
        'electronic identification', 'electronic communications', 'trust services',
    ];

    /** @return list<string> */
    public static function sources(mixed $value): array
    {
        return array_values(array_intersect(array_keys(self::SOURCES), is_array($value) ? $value : []));
    }

    /**
     * Mots-clés saisis, un par ligne : sans doublon, 3 lettres au moins.
     *
     * @return list<string>
     */
    public static function keywords(string $text): array
    {
        $keywords = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = mb_substr(trim($line), 0, 100);
            if (mb_strlen($line) >= 3) {
                $keywords[CertFrRules::normalize($line)] = $line;
            }
        }

        return array_slice(array_values($keywords), 0, self::MAX_KEYWORDS);
    }

    /** @param list<string> $keywords */
    public static function matches(string $text, array $keywords): bool
    {
        $text = CertFrRules::normalize($text);
        foreach ($keywords as $keyword) {
            if (str_contains($text, CertFrRules::normalize($keyword))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Éléments d'un flux RSS 2.0 d'une source connue. $error : ERROR_SIZE, ERROR_FORMAT ou null.
     *
     * @param list<string> $keywords filtre des sources générales (sans mot-clé : tout est gardé)
     * @return list<array{hash: string, title: string, link: string, summary: string, published: string|null}>
     */
    public static function parse(string $xml, string $source, array $keywords, ?string &$error = null): array
    {
        $error = null;
        $definition = self::SOURCES[$source] ?? null;
        if ($definition === null) {
            $error = self::ERROR_FORMAT;

            return [];
        }
        if (strlen($xml) > self::MAX_BYTES) {
            $error = self::ERROR_SIZE;

            return [];
        }
        // Aucun de ces flux n'a de DTD : un DOCTYPE (entités en cascade, entité externe) est refusé.
        if (trim($xml) === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            $error = self::ERROR_FORMAT;

            return [];
        }
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($doc === false || !isset($doc->channel)) {
            $error = self::ERROR_FORMAT;

            return [];
        }

        $items = [];
        $read = 0;
        foreach ($doc->channel->item as $item) {
            if (++$read > self::MAX_ITEMS) {
                break;
            }
            $title = self::plainText((string) $item->title, 255);
            $link = str_replace('/./', '/', trim((string) $item->link));
            if ($title === '' || strlen($link) > 500 || !SafeUrl::isWebUrl($link, true, $definition['hosts'])) {
                continue;
            }
            $summary = self::plainText((string) $item->description, 500);
            if ($definition['broad'] && $keywords !== [] && !self::matches($title . ' ' . $summary, $keywords)) {
                continue;
            }
            // Le lien identifie l'élément : un même acte présent dans deux flux n'arrive qu'une fois.
            $hash = hash('sha256', $link);
            $items[$hash] = [
                'hash'      => $hash,
                'title'     => $title,
                'link'      => $link,
                'summary'   => $summary,
                'published' => self::day((string) $item->pubDate),
            ];
        }

        return array_values($items);
    }

    /** Jour de publication tel que la source l'écrit (dans son fuseau), null si illisible. */
    private static function day(string $date): ?string
    {
        try {
            return trim($date) === '' ? null : (new \DateTimeImmutable(trim($date)))->format('Y-m-d');
        } catch (\Exception) {
            return null;
        }
    }

    /** Texte brut d'une ligne : entités décodées (deux fois : certains flux les doublent), sans balise. */
    public static function plainText(string $html, int $length): string
    {
        for ($i = 0; $i < 3; $i++) {
            $html = strip_tags(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return mb_strimwidth(trim((string) preg_replace('/[\s\x{00A0}\p{Cc}]+/u', ' ', $html)), 0, $length, '...');
    }
}
