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

namespace GlpiPlugin\Grcmanager\Services\Ii901;

use GlpiPlugin\Grcmanager\Services\Control\AnssiHygieneCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\MonServiceSecuriseCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults;

/**
 * Issue #1882 : instruction interministérielle n° 901/SGDSN/ANSSI du 28 janvier 2015, protection des
 * systèmes d'information sensibles et Diffusion Restreinte. Articles 5 à 12 (titre II), articles 13 à
 * 18 (titre III, Diffusion Restreinte) et les 182 règles de l'annexe 1, dans l'ordre du texte.
 *
 * Codes et numéros d'objectif relevés sur le texte signé publié par la direction générale de
 * l'armement (SOURCE_URL), document numérisé. Les libellés sont écrits par ce projet : ce ne sont pas
 * des extraits, seul le texte officiel fait foi. `annex_a` : correspondance indicative du projet.
 *
 * Non repris : les définitions et principes (articles 1 à 4), les dérogations et dispositions finales
 * (articles 19 à 21), qui ne sont pas des mesures ; la PSSIE, que l'article 4 impose aux
 * administrations de l'État, est un autre texte.
 *
 * Données dans resources/ii901.json. Logique pure, sans GLPI.
 */
final class Ii901Catalog
{
    public const LAW = 'II 901/SGDSN/ANSSI';
    public const VERSION_DATE = '28/01/2015';
    public const SOURCE_URL = 'https://armement.defense.gouv.fr/sites/default/files/2022-03/'
        . '7.%20IGI%20901%20du%2028%2001%2015%20pour%20les%20SI%20sensibles_0.pdf';

    /** Parties du texte : titres II et III (articles), annexe 1 (règles). */
    public const PART_SENSITIVE = 'titre2';
    public const PART_RESTRICTED = 'titre3';
    public const PART_ANNEX = 'annexe1';

    /** @var array<string, array{fr: string, en: string}> préfixe des codes => thème (nos mots) */
    public const THEMES = [
        self::PART_SENSITIVE  => [
            'fr' => 'Titre II : tous les systèmes sensibles', 'en' => 'Title II: all sensitive systems',
        ],
        self::PART_RESTRICTED => [
            'fr' => 'Titre III : Diffusion Restreinte', 'en' => 'Title III: Restricted information',
        ],
        'ORG'   => ['fr' => 'Organisation et rôles', 'en' => 'Organisation and roles'],
        'RH'    => ['fr' => 'Personnes', 'en' => 'People'],
        'GDB'   => ['fr' => 'Inventaire et sensibilité', 'en' => 'Inventory and sensitivity'],
        'INT'   => ['fr' => 'Projets, homologation et prestataires', 'en' => 'Projects, accreditation and providers'],
        'PHY'   => ['fr' => 'Locaux', 'en' => 'Premises'],
        'RES'   => ['fr' => 'Réseaux', 'en' => 'Networks'],
        'ARCHI' => ['fr' => 'Architecture des centres informatiques', 'en' => 'Data centre architecture'],
        'EXP'   => ['fr' => 'Exploitation', 'en' => 'Operation'],
        'PDT'   => ['fr' => 'Postes, copieurs et téléphones', 'en' => 'Workstations, copiers and phones'],
        'DEV'   => ['fr' => 'Développement', 'en' => 'Development'],
        'TI'    => ['fr' => 'Incidents', 'en' => 'Incidents'],
        'PCA'   => ['fr' => 'Continuité', 'en' => 'Continuity'],
        'CONTR' => ['fr' => 'Contrôles', 'en' => 'Checks'],
    ];

    private const DATA_FILE = '/resources/ii901.json';

    /** @var array<string, array{part: string, objective: int, fr: string, en: string, annex_a: list<string>}>|null */
    private static ?array $rules = null;

    /**
     * Articles et règles, par code officiel, dans l'ordre du texte. Un fichier absent ou illisible
     * donne un catalogue vide.
     *
     * @return array<string, array{part: string, objective: int, fr: string, en: string, annex_a: list<string>}>
     */
    public static function rules(): array
    {
        if (self::$rules === null) {
            $file = dirname(__DIR__, 3) . self::DATA_FILE;
            self::$rules = json_decode(is_readable($file) ? (string) file_get_contents($file) : '', true) ?? [];
        }

        return self::$rules;
    }

    public static function part(string $code): string
    {
        return self::rules()[$code]['part'] ?? '';
    }

    /** Thème d'affichage : la partie pour un article, le préfixe du code pour une règle de l'annexe 1. */
    public static function themeOf(string $code): string
    {
        $part = self::part($code);

        return $part === self::PART_ANNEX ? explode('-', $code, 2)[0] : $part;
    }

    public static function themeTitle(string $theme, ?string $language = null): string
    {
        return CatalogLanguage::pick(self::THEMES[$theme] ?? [], '', $language);
    }

    public static function title(string $code, ?string $language = null): string
    {
        return CatalogLanguage::pick(self::rules()[$code] ?? [], '', $language);
    }

    /** Objectif de l'annexe 1 (1 à 34) dont dépend la règle ; 0 pour un article. */
    public static function objective(string $code): int
    {
        return self::rules()[$code]['objective'] ?? 0;
    }

    /** @return list<string> */
    public static function annexAFor(string $code): array
    {
        return self::rules()[$code]['annex_a'] ?? [];
    }

    /**
     * Règles reliées à une mesure de l'Annexe A d'ISO 27001.
     *
     * @return list<string>
     */
    public static function rulesForControl(string $annexACode): array
    {
        return array_keys(array_filter(
            self::rules(),
            static fn (array $rule): bool => in_array($annexACode, $rule['annex_a'], true)
        ));
    }

    /**
     * Références proches des référentiels voisins déjà présents dans le plugin : celles qui citent une
     * même mesure de l'Annexe A. Piste de lecture, jamais une équivalence.
     *
     * @return array<string, list<string>> clé du référentiel => références
     */
    public static function neighbours(string $code, string $secNumCloudPerspective): array
    {
        $related = [];
        foreach (self::annexAFor($code) as $control) {
            $found = [
                FrameworkSelection::ANSSI       => AnssiHygieneCatalogDefaults::measuresForControl($control),
                FrameworkSelection::MSS         => MonServiceSecuriseCatalogDefaults::themesForControl($control),
                FrameworkSelection::NIS2        => Nis2CatalogDefaults::requirementsForControl($control),
                FrameworkSelection::SECNUMCLOUD => SecNumCloudCatalogDefaults::requirementsForControl(
                    $control,
                    $secNumCloudPerspective
                ),
            ];
            foreach ($found as $framework => $references) {
                $related[$framework] = array_values(array_unique(array_merge(
                    $related[$framework] ?? [],
                    array_map('strval', $references)
                )));
            }
        }

        return $related;
    }
}
