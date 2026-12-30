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

namespace GlpiPlugin\Grcmanager\Services\Accreditation;

use GlpiPlugin\Grcmanager\Services\Control\AnssiHygieneCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\MonServiceSecuriseCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults;

/**
 * Issue #1882 : catalogue d'un texte suivi par système homologué (II 901, RGS), lu dans un fichier de
 * resources/. Codes officiels, libellés du projet, correspondances indicatives. Logique pure, sans GLPI.
 */
abstract class SystemCatalog
{
    public const LAW = '';
    public const VERSION_DATE = '';
    public const SOURCE_URL = '';

    /** @var array<string, array{fr: string, en: string}> thème => titre (nos mots) */
    public const THEMES = [];

    /** Chemin du fichier de données depuis la racine du plugin. */
    protected const DATA_FILE = '';

    /**
     * @var array<class-string, array<string, array{part: string, objective?: int, fr: string, en: string,
     *     annex_a: list<string>}>>
     */
    private static array $rules = [];

    /** Partie du texte dont vient la règle ; '' si le code est inconnu. */
    public static function part(string $code): string
    {
        return static::rules()[$code]['part'] ?? '';
    }

    /** Thème d'affichage de la règle : sa partie, sauf si le texte en décide autrement. */
    public static function themeOf(string $code): string
    {
        return static::part($code);
    }

    /**
     * Articles et règles, par code officiel, dans l'ordre du texte. Un fichier absent ou illisible
     * donne un catalogue vide.
     *
     * @return array<string, array{part: string, objective?: int, fr: string, en: string, annex_a: list<string>}>
     */
    public static function rules(): array
    {
        if (!isset(self::$rules[static::class])) {
            $file = dirname(__DIR__, 3) . static::DATA_FILE;
            $json = is_readable($file) ? (string) file_get_contents($file) : '';
            self::$rules[static::class] = json_decode($json, true) ?? [];
        }

        return self::$rules[static::class];
    }

    public static function themeTitle(string $theme, ?string $language = null): string
    {
        return CatalogLanguage::pick(static::THEMES[$theme] ?? [], '', $language);
    }

    public static function title(string $code, ?string $language = null): string
    {
        return CatalogLanguage::pick(static::rules()[$code] ?? [], '', $language);
    }

    /** Numéro d'objectif de la règle quand le texte en donne un, sinon 0. */
    public static function objective(string $code): int
    {
        return static::rules()[$code]['objective'] ?? 0;
    }

    /** @return list<string> */
    public static function annexAFor(string $code): array
    {
        return static::rules()[$code]['annex_a'] ?? [];
    }

    /**
     * Règles reliées à une mesure de l'Annexe A d'ISO 27001.
     *
     * @return list<string>
     */
    public static function rulesForControl(string $annexACode): array
    {
        return array_keys(array_filter(
            static::rules(),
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
        foreach (static::annexAFor($code) as $control) {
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

    /** @return array{law: string, version_date: string, source_url: string} */
    public static function sources(): array
    {
        return [
            'law'          => static::LAW,
            'version_date' => static::VERSION_DATE,
            'source_url'   => static::SOURCE_URL,
        ];
    }
}
