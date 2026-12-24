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

namespace GlpiPlugin\Grcmanager\Services\Control;

/**
 * Issue #1810 : ISO/IEC 20000-1:2018, système de management des services IT (SMS). Structure de haut
 * niveau commune aux normes de système de management (articles 4 à 10) ; l'essentiel du métier est à
 * l'article 8 (fonctionnement du SMS), regroupé ici par processus (8.1 à 8.7).
 *
 * Droits : document protégé (© ISO/IEC 2018, reproduction interdite sans licence). Seuls les numéros
 * d'articles sont repris ; leur objet est résumé avec les mots de ce projet, jamais le texte ni les
 * intitulés de la norme. Numéros vérifiés sur le sommaire public de l'aperçu de la norme
 * (https://standards.iteh.ai/catalog/standards/iso/903ab242-c4e0-41ca-b2fb-a5cbac49ea20/iso-iec-20000-1-2018)
 * et la page ISO (SOURCE_URL).
 *
 * La correspondance `annex_a` avec ISO/IEC 27001:2022 est indicative, établie par ce projet, et
 * limitée aux rapprochements évidents (même objet des deux côtés) ; un article sans rapprochement
 * évident n'en a pas. `evidence` : indicateurs calculés sur les données ITIL de GLPI
 * (Iso20000GlpiEvidence::INDICATORS). Les exigences sont dans resources/iso20000-1.json (une même
 * structure par article) ; les groupes et la logique restent ici.
 *
 * Mention affichée sous la carte ISO/IEC 20000-1 de templates/referentiels.html.twig.
 */
final class Iso20000CatalogDefaults
{
    public const SOURCE_URL = 'https://www.iso.org/standard/70636.html';

    /**
     * @var array<int|string, array{fr: string, en: string}> Article, ou processus de l'article 8 => thème
     * (mots de ce projet) ; « 4 » à « 10 » sont des clés entières en PHP.
     */
    public const GROUPS = [
        '4'   => ['fr' => 'Contexte et périmètre du système', 'en' => 'Context and scope of the system'],
        '5'   => ['fr' => 'Engagement de la direction', 'en' => 'Management commitment'],
        '6'   => ['fr' => 'Risques, objectifs et plan du système', 'en' => 'Risks, objectives and system plan'],
        '7'   => ['fr' => 'Moyens, compétences et documents', 'en' => 'Resources, skills and documents'],
        '8.1' => ['fr' => 'Pilotage des activités', 'en' => 'Steering the activities'],
        '8.2' => ['fr' => 'Portefeuille des services', 'en' => 'Service portfolio'],
        '8.3' => ['fr' => 'Relations et engagements', 'en' => 'Relationships and commitments'],
        '8.4' => ['fr' => 'Offre et demande', 'en' => 'Supply and demand'],
        '8.5' => ['fr' => 'Conception, changements et mises en production', 'en' => 'Design, changes and releases'],
        '8.6' => ['fr' => 'Résolution et réalisation', 'en' => 'Resolution and fulfilment'],
        '8.7' => ['fr' => 'Assurance des services', 'en' => 'Service assurance'],
        '9'   => ['fr' => 'Mesure, audit et revue', 'en' => 'Measurement, audit and review'],
        '10'  => ['fr' => 'Amélioration', 'en' => 'Improvement'],
    ];

    /** Modules du plugin qu'une exigence peut citer (liens résolus par front/referentiels.php). */
    public const MODULES = [
        'risks', 'audits', 'reviews', 'incidents', 'suppliers', 'nonconformities', 'policies', 'trainings',
        'exercises', 'businessprocesses',
    ];

    /**
     * Exigences du catalogue : données hors du code (même structure pour chaque article, inutile de la
     * répéter en PHP).
     */
    private const DATA_FILE = '/resources/iso20000-1.json';

    /**
     * Exigences lues dans DATA_FILE (null tant qu'elles ne sont pas lues).
     *
     * @var array<string, array{group: string, fr: string, en: string, annex_a: list<string>,
     *     modules: list<string>, evidence: list<string>}>|null
     */
    private static ?array $requirements = null;

    /**
     * Article => groupe, objet résumé par ce projet (fr, en), mesures de l'Annexe A ISO 27001
     * concernées, modules du plugin qui y répondent et indicateurs GLPI qui en apportent la preuve.
     *
     * @return array<string, array{group: string, fr: string, en: string, annex_a: list<string>,
     *     modules: list<string>, evidence: list<string>}>
     */
    public static function requirements(): array
    {
        return self::$requirements ??= self::load();
    }

    /**
     * Articles ISO/IEC 20000-1 reliés à une mesure de l'Annexe A ISO 27001.
     *
     * @return list<string>
     */
    public static function requirementsForControl(string $annexACode): array
    {
        $codes = [];
        foreach (self::requirements() as $code => $requirement) {
            if (in_array($annexACode, $requirement['annex_a'], true)) {
                $codes[] = (string) $code;
            }
        }

        return $codes;
    }

    /**
     * Articles qui citent l'indicateur GLPI $indicator, dans l'ordre du catalogue.
     *
     * @return list<string>
     */
    public static function requirementsForIndicator(string $indicator): array
    {
        $codes = [];
        foreach (self::requirements() as $code => $requirement) {
            if (in_array($indicator, $requirement['evidence'], true)) {
                $codes[] = (string) $code;
            }
        }

        return $codes;
    }

    /**
     * Lit le fichier de données ; un fichier absent ou illisible donne un catalogue vide (le
     * référentiel n'affiche alors aucune exigence, sans erreur).
     *
     * @return array<string, array{group: string, fr: string, en: string, annex_a: list<string>,
     *     modules: list<string>, evidence: list<string>}>
     */
    private static function load(): array
    {
        $file = dirname(__DIR__, 3) . self::DATA_FILE;
        $raw = is_readable($file) ? file_get_contents($file) : false;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $requirements = [];
        foreach ((array) (is_array($decoded) ? $decoded : []) as $code => $row) {
            if (!is_array($row)) {
                continue;
            }
            $requirements[(string) $code] = [
                'group'    => (string) ($row['group'] ?? ''),
                'fr'       => (string) ($row['fr'] ?? ''),
                'en'       => (string) ($row['en'] ?? ''),
                'annex_a'  => self::strings($row['annex_a'] ?? []),
                'modules'  => self::strings($row['modules'] ?? []),
                'evidence' => self::strings($row['evidence'] ?? []),
            ];
        }

        return $requirements;
    }

    /** @return list<string> */
    private static function strings(mixed $values): array
    {
        return array_values(array_map('strval', array_filter((array) $values, 'is_scalar')));
    }
}
