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

use GlpiPlugin\Grcmanager\Services\Accreditation\SystemCatalog;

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
final class Ii901Catalog extends SystemCatalog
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

    protected const DATA_FILE = '/resources/ii901.json';

    /** Thème d'affichage : la partie pour un article, le préfixe du code pour une règle de l'annexe 1. */
    public static function themeOf(string $code): string
    {
        $part = self::part($code);

        return $part === self::PART_ANNEX ? explode('-', $code, 2)[0] : $part;
    }
}
