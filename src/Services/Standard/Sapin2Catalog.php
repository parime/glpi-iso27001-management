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

namespace GlpiPlugin\Grcmanager\Services\Standard;

/**
 * Issue #1881 : les huit mesures de l'article 17, II de la loi française n° 2016-1691 du 9 décembre 2016
 * (« Sapin II »). Numéro « 17.n » pour le n° de la liste de la loi ; résumés rédigés par le projet
 * (Sapin2Measures::titles()).
 *
 * Sources lues le 28/12/2026 :
 * - article 17 en vigueur depuis le 15 juin 2025 (LEGIARTI000051752923), dans les données ouvertes
 *   officielles LEGI de la DILA : https://echanges.dila.gouv.fr/OPENDATA/LEGI/ ; c'est cette version qui
 *   ajoute au I les exploitants de certaines installations portuaires (3°), sans critère de taille ;
 * - pages de l'Agence française anticorruption (SCOPE_URL) et ses recommandations du 12 janvier 2021
 *   (GUIDELINES_URL), qui ne créent pas d'obligation juridique (paragraphe 8).
 * Le plugin rappelle les critères ; il ne conclut ni que la loi s'applique, ni qu'elle est respectée.
 */
final class Sapin2Catalog implements RequirementCatalog
{
    /** Seuils de l'article 17, I : au moins 500 salariés ET plus de 100 millions d'euros de chiffre d'affaires. */
    public const MIN_EMPLOYEES = 500;
    public const TURNOVER_MILLIONS = 100;

    /** Pages officielles montrées à l'utilisateur. */
    public const LAW_URL = 'https://www.legifrance.gouv.fr/loda/id/JORFTEXT000033558528/';
    public const SCOPE_URL = 'https://www.agence-francaise-anticorruption.gouv.fr/acteurs-economiques/'
        . 'les-entreprises-qui-ont-lobligation-de-mettre-en-place-un-dispositif';
    public const GUIDELINES_URL = 'https://www.agence-francaise-anticorruption.gouv.fr/toutes-les-ressources/'
        . 'les-recommandations-de-lafa';

    /**
     * Numéro => écran, articles d'ISO 27001, mesures de l'Annexe A, articles d'ISO 37001 (listes
     * séparées par une espace) ; correspondances indicatives, choisies par le projet.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    private const ROWS = [
        '17.1' => ['Policy', '5.2', 'A.5.1', '5.2 8.7'],
        '17.2' => ['WhistleblowReport', '', 'A.6.8', '8.9 8.10'],
        '17.3' => ['Risk', '6.1.2 8.2', '', '4.5'],
        '17.4' => ['SupplierRisk', '', 'A.5.19', '8.2 8.5'],
        '17.5' => ['OperatingProcedure', '', 'A.5.3', '8.3'],
        '17.6' => ['Training', '7.2 7.3', 'A.6.3', '7.3.2'],
        '17.7' => ['PersonnelCompliance', '', 'A.6.4', '7.2.2 8.10'],
        '17.8' => ['Audit', '9.1 9.2.1', 'A.5.35', '9.1 9.2.1'],
    ];

    public static function edition(): string
    {
        return 'Loi n° 2016-1691, art. 17, II';
    }

    public static function sourceUrl(): string
    {
        return self::LAW_URL;
    }

    public static function requirements(): array
    {
        return array_map(static fn (array $row): array => [
            'module'  => $row[0],
            'isms'    => self::codes($row[1]),
            'annex_a' => self::codes($row[2]),
            'gdpr'    => [],
        ], self::ROWS);
    }

    /**
     * Articles d'ISO 37001 proches d'une mesure (indicatif).
     *
     * @return list<string>
     */
    public static function iso37001(string $code): array
    {
        return self::codes(self::ROWS[$code][3] ?? '');
    }

    /** Numéro tel que la loi l'écrit : « II, 3° ». */
    public static function label(string $code): string
    {
        return 'II, ' . substr($code, 3) . '°';
    }

    /** @return list<string> */
    private static function codes(string $list): array
    {
        return $list === '' ? [] : explode(' ', $list);
    }
}
