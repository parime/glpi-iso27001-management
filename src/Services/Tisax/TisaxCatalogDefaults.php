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

namespace GlpiPlugin\Grcmanager\Services\Tisax;

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #1870 : questionnaire VDA ISA, sur lequel reposent les évaluations TISAX de la filière
 * automobile (association ENX, publication VDA). Version suivie : 2027.1 du 30 septembre 2026,
 * applicable aux évaluations commandées à partir du 1er janvier 2027.
 *
 * Droits : œuvre de l'ENX sous licence CC BY-ND 4.0 (onglet « License » du catalogue). Aucun texte n'est repris, ni
 * traduit : seulement les numéros des questions, le module dont elles relèvent et le fait qu'une
 * exigence supplémentaire existe pour un besoin de protection élevé ou très élevé. Les libellés
 * courts sont écrits par ce projet et ne remplacent pas le questionnaire officiel.
 *
 * Correspondances (`annex_a`, `clauses`, `iso27701`, `gdpr`) indicatives, établies par ce projet.
 * Les questions sont dans resources/tisax-isa.json. La question 3.1.2, remplacée dans le catalogue
 * officiel par 1.6.3, 5.2.8 et 5.2.9, n'y figure pas.
 *
 * Sources : https://enx.com/en-US/TISAX/ISA/ et https://enx.com/news/isa-2027.1
 */
final class TisaxCatalogDefaults
{
    public const VERSION = '2027.1';

    public const SOURCE_URL = 'https://enx.com/en-US/TISAX/ISA/';
    public const HANDBOOK_URL = 'https://www.enx.com/handbook/tisax-participant-handbook.html';

    public const MODULE_INFO = 'info';
    public const MODULE_PROTOTYPE = 'proto';
    public const MODULE_DATA = 'data';
    public const MODULES = [self::MODULE_INFO, self::MODULE_PROTOTYPE, self::MODULE_DATA];

    /** Besoins de protection pour lesquels une question peut avoir des exigences supplémentaires. */
    public const NEED_HIGH = 'high';
    public const NEED_VERY_HIGH = 'very_high';

    /**
     * Chapitres du questionnaire : module et thème (mots de ce projet). Les prototypes ont deux
     * domaines (8.1 et 8.2).
     *
     * @var array<int|string, array{module: string, fr: string, en: string}>
     */
    public const CHAPTERS = [
        '1'   => ['module' => 'info', 'fr' => 'Gouvernance, actifs, risques et incidents',
            'en' => 'Governance, assets, risks and incidents'],
        '2'   => ['module' => 'info', 'fr' => 'Personnel', 'en' => 'Staff'],
        '3'   => ['module' => 'info', 'fr' => 'Locaux et équipements', 'en' => 'Premises and equipment'],
        '4'   => ['module' => 'info', 'fr' => 'Comptes et droits d\'accès', 'en' => 'Accounts and access rights'],
        '5'   => ['module' => 'info', 'fr' => 'Sécurité informatique', 'en' => 'Security of information systems'],
        '6'   => ['module' => 'info', 'fr' => 'Fournisseurs et partenaires', 'en' => 'Suppliers and partners'],
        '7'   => ['module' => 'info', 'fr' => 'Obligations et vie privée', 'en' => 'Obligations and privacy'],
        '8.1' => ['module' => 'proto', 'fr' => 'Prototypes : organisation', 'en' => 'Prototypes: organisation'],
        '8.2' => ['module' => 'proto', 'fr' => 'Prototypes : sites et bâtiments',
            'en' => 'Prototypes: sites and buildings'],
        '9'   => ['module' => 'data', 'fr' => 'Données personnelles (sous-traitant)',
            'en' => 'Personal data (processor)'],
    ];

    private const DATA_FILE = '/resources/tisax-isa.json';

    /**
     * @var array<string, array{fr: string, en: string, annex_a: list<string>, needs: list<string>,
     *     clauses: list<string>, iso27701: list<string>, gdpr: list<string>}>|null
     */
    private static ?array $questions = null;

    /**
     * Question => libellé court (fr, en), mesures de l'Annexe A, besoins de protection qui ajoutent
     * des exigences, articles ISO 27001, objectifs ISO 27701 et articles du RGPD proches.
     *
     * @return array<string, array{fr: string, en: string, annex_a: list<string>, needs: list<string>,
     *     clauses: list<string>, iso27701: list<string>, gdpr: list<string>}>
     */
    public static function questions(): array
    {
        return self::$questions ??= self::load();
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map('strval', array_keys(self::questions()));
    }

    /** Chapitre d'une question (« 5 », « 8.1 »...), '' si elle est inconnue. */
    public static function chapterOf(string $code): string
    {
        if (!isset(self::questions()[$code])) {
            return '';
        }
        $parts = explode('.', $code);

        return isset(self::CHAPTERS[$parts[0]]) ? $parts[0] : $parts[0] . '.' . $parts[1];
    }

    /** Module d'une question, '' si elle est inconnue. */
    public static function moduleOf(string $code): string
    {
        return self::CHAPTERS[self::chapterOf($code)]['module'] ?? '';
    }

    public static function chapterTitle(string $chapter): string
    {
        return CatalogLanguage::pick(self::CHAPTERS[$chapter] ?? []);
    }

    public static function title(string $code): string
    {
        return CatalogLanguage::pick(self::questions()[$code] ?? []);
    }

    /**
     * Questions reliées à une mesure de l'Annexe A ISO 27001.
     *
     * @return list<string>
     */
    public static function questionsForControl(string $annexACode): array
    {
        $codes = [];
        foreach (self::questions() as $code => $question) {
            if (in_array($annexACode, $question['annex_a'], true)) {
                $codes[] = (string) $code;
            }
        }

        return $codes;
    }

    /**
     * Lit le fichier de données ; absent ou illisible, le catalogue est vide (aucune erreur).
     *
     * @return array<string, array{fr: string, en: string, annex_a: list<string>, needs: list<string>,
     *     clauses: list<string>, iso27701: list<string>, gdpr: list<string>}>
     */
    private static function load(): array
    {
        $file = dirname(__DIR__, 3) . self::DATA_FILE;
        $raw = is_readable($file) ? file_get_contents($file) : false;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $questions = [];
        foreach (is_array($decoded) ? $decoded : [] as $code => $row) {
            if (!is_array($row)) {
                continue;
            }
            $questions[(string) $code] = [
                'fr'       => (string) ($row['fr'] ?? ''),
                'en'       => (string) ($row['en'] ?? ''),
                'annex_a'  => self::strings($row['annex_a'] ?? []),
                'needs'    => self::strings($row['needs'] ?? []),
                'clauses'  => self::strings($row['clauses'] ?? []),
                'iso27701' => self::strings($row['iso27701'] ?? []),
                'gdpr'     => self::strings($row['gdpr'] ?? []),
            ];
        }

        return $questions;
    }

    /** @return list<string> */
    private static function strings(mixed $values): array
    {
        return array_values(array_map('strval', array_filter((array) $values, 'is_scalar')));
    }
}
