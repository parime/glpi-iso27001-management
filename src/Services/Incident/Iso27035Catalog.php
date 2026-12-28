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

namespace GlpiPlugin\Grcmanager\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #1877 : ISO/IEC 27035, gestion des incidents de sécurité. Points suivis des parties 1 (:2023,
 * principes et processus) et 2 (:2023, planifier et préparer la réponse), rangés par phase du processus.
 *
 * Droits : documents protégés (© ISO/IEC, reproduction interdite sans licence). Seuls les numéros
 * d'articles sont repris ; leur objet est résumé avec les mots de ce projet, jamais le texte ni les
 * intitulés de la norme. Numéros vérifiés le 28/12/2026 sur les sommaires publiés par le DIN pour ces
 * deux éditions (TOC_URLS). Les fiches ISO (SOURCE_URLS) refusent la lecture automatique : éditions des
 * parties 1, 3 et 4 relevées par un moteur de recherche qui les cite (iso.org/standard/78973, 74033 et
 * 80973), celle de la partie 2 par son sommaire.
 *
 * Choix du projet, à ne pas lire comme la norme :
 * - les articles de la partie 2 sont rangés dans la phase qu'ils servent le plus ;
 * - les articles d'introduction (« généralités ») et ceux sans action à suivre ne sont pas repris ;
 * - les parties 3 (opérations de réponse, 2020) et 4 (coordination, 2024) ne sont pas couvertes ;
 * - les correspondances (Annexe A d'ISO/IEC 27001:2022, NIS2, DORA, NIST CSF 2.0) sont indicatives.
 *
 * Données dans resources/iso27035.json ; code « 1-5.4 » : partie 1, article 5.4. PHP pur.
 */
final class Iso27035Catalog
{
    /** Parties couvertes et page de l'éditeur. */
    public const SOURCE_URLS = [
        'ISO/IEC 27035-1:2023' => 'https://www.iso.org/standard/78973.html',
        'ISO/IEC 27035-2:2023' => 'https://www.iso.org/standard/78974.html',
    ];

    /** Sommaires publics des deux parties, qui ont servi à vérifier les numéros. */
    public const TOC_URLS = [
        'https://www.din.de/de/mitwirken/normenausschuesse/nia/veroeffentlichungen/'
            . 'wdc-beuth:din21:365278140/toc-3419406/download',
        'https://www.din.de/de/mitwirken/normenausschuesse/nia/veroeffentlichungen/'
            . 'wdc-beuth:din21:365278150/toc-3419407/download',
    ];

    /** Phases du processus, dans l'ordre. */
    public const PHASES = ['plan', 'detect', 'assess', 'respond', 'learn'];

    /** Écrans du plugin qu'un point peut citer (liens résolus par Iso27035Requirement). */
    public const MODULES = [
        'incidents', 'playbooks', 'exercises', 'contacts', 'policies', 'trainings', 'nonconformities', 'risks',
        'reviews',
    ];

    /** Référentiels proches : clé de FrameworkSelection, qui est aussi celle des données. */
    public const RELATED = ['nis2', 'dora', 'nist_csf'];

    /** Listes de chaque point dans le fichier de données. */
    private const LISTS = ['annex_a', 'nis2', 'dora', 'nist_csf', 'modules', 'evidence'];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $requirements = null;

    /**
     * Points du catalogue : phase, résumé (fr, en) et listes de LISTS. Un fichier absent ou illisible
     * donne un catalogue vide, sans erreur.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function requirements(): array
    {
        if (self::$requirements === null) {
            $file = dirname(__DIR__, 3) . '/resources/iso27035.json';
            $decoded = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
            self::$requirements = is_array($decoded) ? $decoded : [];
        }

        return self::$requirements;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map('strval', array_keys(self::requirements()));
    }

    /** « 1-5.4 » => « 27035-1, 5.4 ». */
    public static function reference(string $code): string
    {
        [$part, $clause] = explode('-', $code, 2) + ['', ''];

        return $clause === '' ? $code : '27035-' . $part . ', ' . $clause;
    }

    public static function phaseOf(string $code): string
    {
        return (string) (self::requirements()[$code]['group'] ?? '');
    }

    /** Résumé du point dans la langue de la session (sinon anglais). */
    public static function title(string $code, ?string $language = null): string
    {
        return CatalogLanguage::pick(self::requirements()[$code] ?? [], '', $language);
    }

    /**
     * Liste $name (LISTS) d'un point.
     *
     * @return list<string>
     */
    public static function listOf(string $code, string $name): array
    {
        $values = in_array($name, self::LISTS, true) ? (self::requirements()[$code][$name] ?? []) : [];

        return array_values(array_map('strval', (array) $values));
    }

    /**
     * Points dont la liste $name cite $value : mesure de l'Annexe A, indicateur...
     *
     * @return list<string>
     */
    public static function codesCiting(string $name, string $value): array
    {
        return array_values(array_filter(
            self::codes(),
            static fn (string $code): bool => in_array($value, self::listOf($code, $name), true)
        ));
    }
}
