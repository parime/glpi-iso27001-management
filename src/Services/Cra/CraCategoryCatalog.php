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

namespace GlpiPlugin\Grcmanager\Services\Cra;

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #1895 : catégories de produits importants (Annexe III, classes I et II) et critiques (Annexe IV)
 * du règlement (UE) 2024/2847, avec leur description technique, fixée par le règlement d'exécution
 * (UE) 2025/2392 (annexes I et II, pris en application de l'article 7, paragraphe 4).
 *
 * Noms et descriptions : textes officiels publiés au Journal officiel, dans les sept langues du plugin,
 * extraits du dépôt Cellar de l'Office des publications le 28/12/2026 et rangés dans
 * resources/cra-product-categories.json (réutilisation autorisée avec mention de la source, décision
 * 2011/833/UE). Le nom français du point 6 de la classe I suit le rectificatif 32024R2847R(06) :
 * « systèmes de gestion de réseau », et non « de la qualité », encore écrit dans 2025/2392.
 *
 * Logique pure, sans GLPI.
 */
final class CraCategoryCatalog
{
    public const DESCRIPTIONS_URL = 'https://eur-lex.europa.eu/eli/reg_impl/2025/2392/oj';

    /** Orientations de la Commission sur l'application du règlement (section 6 : classement, article 32). */
    public const GUIDANCE_URL = 'https://eur-lex.europa.eu/eli/C/2026/6013/oj';

    private const FILE = __DIR__ . '/../../../resources/cra-product-categories.json';

    /** Début du code (annexe et classe) => classe du produit. */
    private const CLASSES = [
        'III.I.'  => CraConformityRules::CLASS_IMPORTANT_1,
        'III.II.' => CraConformityRules::CLASS_IMPORTANT_2,
        'IV.'     => CraConformityRules::CLASS_CRITICAL,
    ];

    /** @var array<string, array{name: array<string, string>, description: array<string, list<string>>}>|null */
    private static ?array $categories = null;

    /**
     * @return array<string, array{name: array<string, string>, description: array<string, list<string>>}>
     */
    private static function categories(): array
    {
        if (self::$categories === null) {
            $data = json_decode((string) file_get_contents(self::FILE), true);
            self::$categories = is_array($data) ? ($data['categories'] ?? []) : [];
        }

        return self::$categories;
    }

    /** @return list<string> codes dans l'ordre des annexes III et IV */
    public static function codes(): array
    {
        return array_map('strval', array_keys(self::categories()));
    }

    /** Classe qui découle de la catégorie retenue ; vide si rien n'est choisi ou si le code est inconnu. */
    public static function classOf(string $code): string
    {
        if ($code === CraConformityRules::CATEGORY_NONE) {
            return CraConformityRules::CLASS_DEFAULT;
        }
        if (!isset(self::categories()[$code])) {
            return CraConformityRules::CLASS_UNDECIDED;
        }
        foreach (self::CLASSES as $prefix => $class) {
            if (str_starts_with($code, $prefix)) {
                return $class;
            }
        }

        return CraConformityRules::CLASS_UNDECIDED;
    }

    /** Point de l'annexe : « 6 » pour III.I.6. */
    public static function point(string $code): string
    {
        $pieces = explode('.', $code);

        return (string) end($pieces);
    }

    public static function name(string $code, ?string $language = null): string
    {
        return CatalogLanguage::pick(self::categories()[$code]['name'] ?? [], '', $language);
    }

    /** @return list<string> paragraphes de la description technique */
    public static function description(string $code, ?string $language = null): array
    {
        $entry = self::categories()[$code] ?? null;

        return $entry === null
            ? []
            : ($entry['description'][CatalogLanguage::resolve($entry['name'], '', $language)] ?? []);
    }
}
