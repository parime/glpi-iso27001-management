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

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #1876 : ISO/IEC 27036-2:2022, sécurité des relations avec les fournisseurs. Un point par
 * processus de l'article 6 (gérer l'ensemble des relations) et de l'article 7 (la vie d'une relation).
 *
 * Droits : document protégé (© ISO/IEC, reproduction interdite sans licence). Seuls les numéros
 * d'articles sont repris ; leur objet est résumé avec les mots de ce projet, jamais le texte ni les
 * intitulés de la norme. Numéros et édition vérifiés le 28/12/2026 sur le sommaire publié par le DIN et
 * sur les extraits gratuits du VDE et d'iTeh (TOC_URLS), identiques. La fiche ISO (SOURCE_URLS) refuse
 * la lecture automatique.
 *
 * Choix du projet, à ne pas lire comme la norme :
 * - un seul point par processus : les objectifs, données d'entrée, activités et résultats que la norme
 *   numérote en dessous ne sont pas détaillés, faute de texte public complet ;
 * - les parties 1 (vue d'ensemble), 3 (chaîne d'approvisionnement) et 4 (cloud) ne sont pas couvertes ;
 * - les correspondances (Annexe A d'ISO/IEC 27001:2022, NIS2, DORA, NIST CSF 2.0) sont indicatives.
 *
 * Données dans resources/iso27036.json ; code « 2-7.1 » : partie 2, article 7.1. PHP pur.
 */
final class Iso27036Catalog
{
    /** Partie couverte et page de l'éditeur. */
    public const SOURCE_URLS = ['ISO/IEC 27036-2:2022' => 'https://www.iso.org/standard/82060.html'];

    /** Sommaires publics qui ont servi à vérifier les numéros. */
    public const TOC_URLS = [
        'https://www.din.de/de/mitwirken/normenausschuesse/nia/veroeffentlichungen/'
            . 'wdc-beuth:din21:356393158/toc-3369899/download',
        'https://www.vde-verlag.de/iec-normen/preview-pdf/info_isoiec27036-2{ed2.0}en.pdf',
        'https://standards.iteh.ai/catalog/standards/iso/823b3291-3806-4a9d-b1eb-ebc91528c4c9/iso-iec-27036-2-2022',
    ];

    /** Thème des étapes d'une relation, suivies aussi pour chaque fournisseur. */
    public const RELATIONSHIP = 'relationship';

    /** Thèmes, dans l'ordre. */
    public const THEMES = ['strategy', 'organization', 'steering', 'needs', self::RELATIONSHIP];

    /** Écrans qu'un point peut citer (liens résolus par Iso27036Requirement). */
    public const MODULES = [
        'risks', 'general_risks', 'questionnaires', 'policies', 'customer_questionnaires', 'obligations',
        'trainings', 'responsibilities', 'nonconformities', 'reviews', 'sbom', 'indicators', 'audits',
        'contracts', 'dora',
    ];

    /** Référentiels proches : clé de FrameworkSelection, qui est aussi celle des données. */
    public const RELATED = ['nis2', 'dora', 'nist_csf'];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $points = null;

    /**
     * Points du catalogue. Un fichier absent ou illisible donne un catalogue vide, sans erreur.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function requirements(): array
    {
        if (self::$points !== null) {
            return self::$points;
        }
        $json = @file_get_contents(dirname(__DIR__, 3) . '/resources/iso27036.json');
        $points = $json === false ? null : json_decode($json, true);

        return self::$points = is_array($points) ? $points : [];
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map(strval(...), array_keys(self::requirements()));
    }

    /**
     * Étapes de la vie d'une relation (article 7), dans l'ordre.
     *
     * @return list<string>
     */
    public static function steps(): array
    {
        return array_values(array_filter(
            self::codes(),
            static fn (string $code): bool => self::themeOf($code) === self::RELATIONSHIP
        ));
    }

    /** « 2-7.1 » => « 27036-2, 7.1 ». */
    public static function reference(string $code): string
    {
        return (string) preg_replace('/^(\d)-(\d.*)$/', '27036-$1, $2', $code);
    }

    public static function themeOf(string $code): string
    {
        return (string) (self::requirements()[$code]['group'] ?? '');
    }

    /** Résumé du point dans la langue de la session (sinon anglais). */
    public static function title(string $code, ?string $language = null): string
    {
        return CatalogLanguage::pick(self::requirements()[$code] ?? [], '', $language);
    }

    /**
     * Mesures de l'Annexe A, écrans ou exigences proches d'un point ; vide pour une autre clé.
     *
     * @return list<string>
     */
    public static function listOf(string $code, string $name): array
    {
        $values = self::requirements()[$code][$name] ?? [];

        return is_array($values) ? array_values(array_map(strval(...), $values)) : [];
    }

    /**
     * Points reliés à une mesure de l'Annexe A.
     *
     * @return list<string>
     */
    public static function codesForControl(string $control): array
    {
        $codes = [];
        foreach (self::codes() as $code) {
            if (in_array($control, self::listOf($code, 'annex_a'), true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }
}
