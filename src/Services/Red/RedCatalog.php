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

namespace GlpiPlugin\Grcmanager\Services\Red;

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #1879 : cybersécurité des équipements radio. Exigences essentielles de l'article 3,
 * paragraphe 3, points d), e) et f) de la directive 2014/53/UE (RED), rendues applicables par le
 * règlement délégué (UE) 2022/30, et normes harmonisées EN 18031-1, -2 et -3:2024.
 *
 * Textes de l'Union lus le 28/12/2026 dans Cellar (dépôt de l'Office des publications) :
 * - règlement délégué (UE) 2022/30, articles 1 et 2 (équipements concernés et exclus) ;
 * - règlement délégué (UE) 2023/2444, article 1 : application à partir du 01/08/2025 ;
 * - règlement délégué (UE) 2026/339, article 1 : abrogation avec effet au 11/12/2027 ;
 * - décision d'exécution (UE) 2025/138, annexe : références des normes et leurs restrictions, inchangées
 *   dans la liste consolidée au 15/11/2026 (décision (UE) 2022/2191, annexe I, lignes 164 à 166) ;
 * - directive 2014/53/UE, articles 16 et 17 (présomption, procédures d'évaluation).
 *
 * Droits : les normes EN sont protégées (CEN, CENELEC). Seuls les codes d'exigences (ACM-1...) et les
 * numéros d'articles sont repris, vérifiés sur les sommaires publics des trois parties ; intitulés et
 * questions sont rédigés par ce projet et ne remplacent pas la norme. Ses arbres de décision et ses
 * critères d'évaluation ne sont pas repris. L'article 6.8.7 (GEC-7) de la partie 3 est vide dans la
 * norme : il ne figure pas ici. Correspondances `annex_a` et `cra` indicatives, établies par ce projet.
 *
 * Logique pure, sans GLPI. Exigences dans resources/en18031.json.
 */
final class RedCatalog
{
    /** Règlement délégué (UE) 2022/30, article 3, modifié par le règlement délégué (UE) 2023/2444. */
    public const APPLIES_FROM = '2025-08-01';

    /** Règlement délégué (UE) 2026/339, article 1 : jour de l'application générale du CRA. */
    public const REPEALED_FROM = '2027-12-11';

    /** Textes officiels cités à l'écran, par référence. */
    public const SOURCES = [
        '2014/53'   => 'https://eur-lex.europa.eu/eli/dir/2014/53/oj',
        '2022/30'   => 'https://eur-lex.europa.eu/eli/reg_del/2022/30/oj',
        '2023/2444' => 'https://eur-lex.europa.eu/eli/reg_del/2023/2444/oj',
        '2025/138'  => 'https://eur-lex.europa.eu/eli/dec_impl/2025/138/oj',
        '2026/339'  => 'https://eur-lex.europa.eu/eli/reg_del/2026/339/oj',
    ];

    /** Partie de la norme => point de l'article 3, paragraphe 3 de la directive. */
    public const PARTS = ['1' => 'd', '2' => 'e', '3' => 'f'];

    /** Famille d'exigences => numéro de son article dans chaque partie. */
    public const CLAUSES = [
        'ACM' => ['1' => '6.1', '2' => '6.1', '3' => '6.1'],
        'AUM' => ['1' => '6.2', '2' => '6.2', '3' => '6.2'],
        'SUM' => ['1' => '6.3', '2' => '6.3', '3' => '6.3'],
        'SSM' => ['1' => '6.4', '2' => '6.4', '3' => '6.4'],
        'SCM' => ['1' => '6.5', '2' => '6.5', '3' => '6.5'],
        'RLM' => ['1' => '6.6'],
        'NMM' => ['1' => '6.7'],
        'TCM' => ['1' => '6.8'],
        'LGM' => ['2' => '6.6', '3' => '6.6'],
        'DLM' => ['2' => '6.7'],
        'UNM' => ['2' => '6.8'],
        'CCK' => ['1' => '6.9', '2' => '6.9', '3' => '6.7'],
        'GEC' => ['1' => '6.10', '2' => '6.10', '3' => '6.8'],
        'CRY' => ['1' => '6.11', '2' => '6.11', '3' => '6.9'],
    ];

    /**
     * Restrictions de l'annexe de la décision (UE) 2025/138, « Notice » par « Notice ». Code
     * R<partie>.<numéro> => articles visés, exigences correspondantes et objet (libellé traduit par
     * RedAssessment::restrictionTexts()).
     */
    public const RESTRICTIONS = [
        'R1.1' => ['clauses' => [], 'codes' => [], 'subject' => 'guidance'],
        'R1.2' => ['clauses' => ['6.2.5.1', '6.2.5.2'], 'codes' => ['AUM-5'], 'subject' => 'password'],
        'R2.1' => ['clauses' => [], 'codes' => [], 'subject' => 'guidance'],
        'R2.2' => ['clauses' => ['6.2.5.1', '6.2.5.2'], 'codes' => ['AUM-5'], 'subject' => 'password'],
        'R2.3' => [
            'clauses' => ['6.1.3.4.2', '6.1.4.4.2', '6.1.5.4.2', '6.1.6.4.2'],
            'codes'   => ['ACM-3', 'ACM-4', 'ACM-5', 'ACM-6'],
            'subject' => 'parental',
        ],
        'R3.1' => ['clauses' => [], 'codes' => [], 'subject' => 'guidance'],
        'R3.2' => ['clauses' => ['6.2.5.1', '6.2.5.2'], 'codes' => ['AUM-5'], 'subject' => 'password'],
        'R3.3' => ['clauses' => ['6.3.2.4'], 'codes' => ['SUM-2'], 'subject' => 'update'],
    ];

    private const DATA_FILE = '/resources/en18031.json';

    /**
     * @var array<string, array{parts: list<string>, title_fr: string, title_en: string, fr: string,
     *     en: string, annex_a: list<string>, cra: list<string>}>|null
     */
    private static ?array $requirements = null;

    /**
     * Code de l'exigence => parties qui la portent, intitulé et question (fr, en), mesures de
     * l'Annexe A d'ISO 27001 et points de l'Annexe I du CRA (CraCatalogDefaults).
     *
     * @return array<string, array{parts: list<string>, title_fr: string, title_en: string, fr: string,
     *     en: string, annex_a: list<string>, cra: list<string>}>
     */
    public static function requirements(): array
    {
        if (self::$requirements === null) {
            $raw = file_get_contents(dirname(__DIR__, 3) . self::DATA_FILE);
            self::$requirements = (array) json_decode((string) $raw, true, 8, JSON_THROW_ON_ERROR);
        }

        return self::$requirements;
    }

    /**
     * Exigences des parties données, dans l'ordre du catalogue.
     *
     * @param list<string> $parts
     * @return list<string>
     */
    public static function codes(array $parts): array
    {
        return array_keys(array_filter(
            self::requirements(),
            static fn (array $entry): bool => array_intersect($entry['parts'], $parts) !== []
        ));
    }

    /**
     * Restrictions des parties données.
     *
     * @param list<string> $parts
     * @return list<string>
     */
    public static function restrictions(array $parts): array
    {
        return array_values(array_filter(
            array_keys(self::RESTRICTIONS),
            static fn (string $code): bool => in_array(self::partOfRestriction($code), $parts, true)
        ));
    }

    public static function partOfRestriction(string $code): string
    {
        return substr($code, 1, 1);
    }

    /** Numéro d'article d'une exigence dans une partie : « 6.8.8 » pour GEC-8 dans la partie 3. */
    public static function clause(string $code, string $part): string
    {
        [$family, $number] = explode('-', $code);

        return isset(self::CLAUSES[$family][$part]) ? self::CLAUSES[$family][$part] . '.' . $number : '';
    }

    public static function title(string $code, ?string $language = null): string
    {
        return CatalogLanguage::pick(self::requirements()[$code] ?? [], 'title_', $language);
    }

    public static function question(string $code, ?string $language = null): string
    {
        return CatalogLanguage::pick(self::requirements()[$code] ?? [], '', $language);
    }
}
