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

namespace GlpiPlugin\Grcmanager\Services\Rgs;

use GlpiPlugin\Grcmanager\Services\Accreditation\SystemCatalog;

/**
 * Issue #1882 : référentiel général de sécurité (RGS), version 2.0 du 13 juin 2014, corps du texte :
 * chapitres 1 à 7, dans l'ordre et avec la numérotation du document. Les chapitres 1 à 6 posent les
 * règles, le chapitre 7 des recommandations. Les libellés sont écrits par ce projet : ce ne sont pas des
 * extraits, seul le texte officiel fait foi. `annex_a` : correspondance indicative du projet.
 *
 * Non repris : la transition depuis la version 1 (chapitre 8, périmée), la liste des annexes et les
 * références (chapitres 9 et 10), et le contenu des annexes A1 à A5, B1 à B3 et C, seulement citées.
 *
 * Base légale : l'article 9 de l'ordonnance n° 2005-1516 est abrogé par la loi n° 2026-1234 du
 * 23 décembre 2026 (LEGAL_URL, dossier législatif du Sénat).
 *
 * Données dans resources/rgs.json. Logique pure, sans GLPI.
 */
final class RgsCatalog extends SystemCatalog
{
    public const LAW = 'RGS 2.0';
    public const VERSION_DATE = '13/06/2014';
    public const SOURCE_URL = 'https://cyber.gouv.fr/reglementation/reglementation-identite-confiance-numerique/'
        . 'securite-echanges-voie-electronique/referentiel-general-de-securite/'
        . 'documents-referentiel-general-de-securite/';
    public const LEGAL_URL = 'https://www.senat.fr/dossier-legislatif/pjl24-033.html';

    /** @var array<string, array{fr: string, en: string}> chapitre => titre (nos mots) */
    public const THEMES = [
        'chap1' => ['fr' => 'Chapitre 1 : démarche', 'en' => 'Chapter 1: approach'],
        'chap2' => ['fr' => 'Chapitre 2 : étapes de la mise en conformité', 'en' => 'Chapter 2: compliance steps'],
        'chap3' => [
            'fr' => 'Chapitre 3 : cryptographie et échanges électroniques',
            'en' => 'Chapter 3: cryptography and electronic exchanges',
        ],
        'chap4' => ['fr' => 'Chapitre 4 : accusés envoyés aux usagers', 'en' => 'Chapter 4: acknowledgements to users'],
        'chap5' => ['fr' => 'Chapitre 5 : produits et prestataires', 'en' => 'Chapter 5: products and providers'],
        'chap6' => ['fr' => 'Chapitre 6 : validation des certificats', 'en' => 'Chapter 6: certificate validation'],
        'chap7' => ['fr' => 'Chapitre 7 : recommandations', 'en' => 'Chapter 7: recommendations'],
    ];

    protected const DATA_FILE = '/resources/rgs.json';

    /** @return array{law: string, version_date: string, source_url: string, legal_url: string} */
    public static function sources(): array
    {
        return parent::sources() + ['legal_url' => self::LEGAL_URL];
    }
}
