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
 * Issue #1809 : Cyber Resilience Act, règlement (UE) 2024/2847 concernant des exigences de
 * cybersécurité horizontales pour les produits comportant des éléments numériques. Exigences
 * essentielles de l'Annexe I : partie I (propriétés du produit, points 1 et 2 a) à m)) et partie II
 * (gestion des vulnérabilités, points 1 à 8), évaluées produit par produit (CraProduct).
 *
 * Numérotation vérifiée sur le texte publié au Journal officiel (JO L, 20/11/2024, Cellar
 * CELEX 32024R2847). Dates de l'article 71, paragraphe 2 : application générale le 11/12/2027,
 * article 14 (signalement) dès le 11/09/2026, chapitre IV (organismes notifiés) dès le 11/06/2026.
 *
 * Droits : texte législatif de l'Union publié sur EUR-Lex, réutilisation autorisée sous réserve de
 * mentionner la source (décision 2011/833/UE). Les exigences sont résumées par ce projet, avec ses
 * propres mots ; seule la version publiée au Journal officiel de l'UE fait foi. Correspondance
 * `annex_a` indicative, établie par ce projet.
 *
 * Logique pure, sans GLPI.
 */
final class CraCatalogDefaults
{
    public const SOURCE_URL = 'https://eur-lex.europa.eu/eli/reg/2024/2847/oj';

    /** Article 71, paragraphe 2 : obligations de signalement (article 14). */
    public const REPORTING_FROM = '2026-09-11';

    /** Article 71, paragraphe 2 : dispositions relatives aux organismes notifiés (chapitre IV). */
    public const NOTIFIED_BODIES_FROM = '2026-06-11';

    /** Article 71, paragraphe 2 : application générale du règlement. */
    public const APPLIES_FROM = '2027-12-11';

    public const PART_PRODUCT = 'I';
    public const PART_VULNERABILITIES = 'II';

    /** Preuves que le plugin tient déjà et qu'une exigence peut citer (CraProduct::evidenceLinks()). */
    public const LINK_SBOM = 'sbom';
    public const LINK_VEX = 'vex';
    public const LINK_CONTACT = 'contact';
    public const LINK_SUPPORT = 'support';

    /** @var array<string, array{fr: string, en: string}> */
    public const PARTS = [
        self::PART_PRODUCT         => [
            'fr' => 'Partie I : propriétés de cybersécurité du produit',
            'en' => 'Part I: cybersecurity properties of the product',
        ],
        self::PART_VULNERABILITIES => [
            'fr' => 'Partie II : gestion des vulnérabilités',
            'en' => 'Part II: vulnerability handling',
        ],
    ];

    /**
     * Exigence => partie, référence (point de l'Annexe I), intitulé et résumé de ce projet (fr, en),
     * mesures de l'Annexe A d'ISO 27001 (indicatif), preuves du plugin, et si l'exigence peut être
     * jugée non applicable d'après l'analyse de risque du produit (partie I, point 2 : « le cas
     * échéant », sur la base de l'évaluation des risques de l'article 13, paragraphe 2).
     *
     * @var array<string, array{part: string, title_fr: string, title_en: string, fr: string, en: string,
     *     annex_a: list<string>, links: list<string>, optional: bool}>
     */
    public const REQUIREMENTS = [
        'I.1'    => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Sécurité proportionnée aux risques',
            'title_en' => 'Security proportionate to the risks',
            'fr'       => 'Concevoir, développer et fabriquer le produit pour qu\'il offre un niveau de cybersécurité '
                . 'adapté à ses risques.',
            'en'       => 'Design, develop and produce the product so that it offers a level of cybersecurity suited '
                . 'to its risks.',
            'annex_a'  => ['A.5.8', 'A.8.25', 'A.8.27'],
            'links'    => [],
            'optional' => false,
        ],
        'I.2.a'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Aucune vulnérabilité exploitable connue',
            'title_en' => 'No known exploitable vulnerability',
            'fr'       => 'Ne mettre le produit à disposition qu\'une fois corrigées les vulnérabilités exploitables '
                . 'connues.',
            'en'       => 'Make the product available only once the known exploitable vulnerabilities are fixed.',
            'annex_a'  => ['A.8.8', 'A.8.29'],
            'links'    => [self::LINK_SBOM, self::LINK_VEX],
            'optional' => true,
        ],
        'I.2.b'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Configuration sécurisée par défaut',
            'title_en' => 'Secure by default configuration',
            'fr'       => 'Livrer une configuration sûre par défaut, avec la possibilité de revenir à l\'état '
                . 'd\'origine (sauf accord pour un produit sur mesure destiné à un utilisateur professionnel).',
            'en'       => 'Ship a secure configuration by default, with a way to reset the product to its original '
                . 'state (unless agreed otherwise for a tailor-made product for a business user).',
            'annex_a'  => ['A.8.9', 'A.8.27'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.c'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Mises à jour de sécurité',
            'title_en' => 'Security updates',
            'fr'       => 'Permettre de corriger les vulnérabilités par des mises à jour de sécurité, automatiques par '
                . 'défaut le cas échéant, avec une désactivation simple, l\'annonce des mises à jour disponibles et '
                . 'la possibilité de les reporter temporairement.',
            'en'       => 'Allow vulnerabilities to be fixed through security updates, automatic by default where '
                . 'relevant, with a simple opt-out, notice of available updates and the option to postpone them '
                . 'for a while.',
            'annex_a'  => ['A.8.8', 'A.8.32'],
            'links'    => [self::LINK_SUPPORT],
            'optional' => true,
        ],
        'I.2.d'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Protection contre les accès non autorisés',
            'title_en' => 'Protection from unauthorised access',
            'fr'       => 'Contrôler les accès (authentification, gestion des identités et des droits) et signaler '
                . 'les accès non autorisés possibles.',
            'en'       => 'Control access (authentication, identity and access management) and report possible '
                . 'unauthorised access.',
            'annex_a'  => ['A.5.15', 'A.5.17', 'A.8.5'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.e'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Confidentialité des données',
            'title_en' => 'Confidentiality of data',
            'fr'       => 'Protéger la confidentialité des données stockées, transmises ou traitées, notamment en '
                . 'chiffrant les données sensibles au repos et en transit avec des mécanismes à l\'état de l\'art.',
            'en'       => 'Protect the confidentiality of stored, transmitted or processed data, for instance by '
                . 'encrypting sensitive data at rest and in transit with state-of-the-art mechanisms.',
            'annex_a'  => ['A.5.14', 'A.8.24'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.f'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Intégrité des données et des programmes',
            'title_en' => 'Integrity of data and programs',
            'fr'       => 'Protéger l\'intégrité des données, commandes, programmes et de la configuration contre '
                . 'toute modification non autorisée par l\'utilisateur, et signaler les altérations.',
            'en'       => 'Protect the integrity of data, commands, programs and configuration against any change '
                . 'not authorised by the user, and report corruptions.',
            'annex_a'  => ['A.8.24', 'A.8.26'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.g'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Minimisation des données',
            'title_en' => 'Data minimisation',
            'fr'       => 'Ne traiter que les données adéquates, pertinentes et limitées à ce qu\'exige l\'usage prévu '
                . 'du produit.',
            'en'       => 'Process only the data that are adequate, relevant and limited to what the intended use of '
                . 'the product requires.',
            'annex_a'  => ['A.5.34', 'A.8.11'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.h'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Disponibilité des fonctions essentielles',
            'title_en' => 'Availability of essential functions',
            'fr'       => 'Préserver la disponibilité des fonctions essentielles et de base, y compris après un '
                . 'incident, notamment par la résilience et des protections contre les dénis de service.',
            'en'       => 'Keep essential and basic functions available, also after an incident, through resilience '
                . 'and protections against denial-of-service attacks.',
            'annex_a'  => ['A.8.6', 'A.8.14', 'A.8.20'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.i'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Impact limité sur les autres services',
            'title_en' => 'Limited impact on other services',
            'fr'       => 'Limiter l\'effet du produit et des appareils connectés sur la disponibilité des services '
                . 'd\'autres appareils ou réseaux.',
            'en'       => 'Limit the effect of the product and connected devices on the availability of services '
                . 'provided by other devices or networks.',
            'annex_a'  => ['A.8.20', 'A.8.22'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.j'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Surface d\'attaque limitée',
            'title_en' => 'Limited attack surface',
            'fr'       => 'Concevoir le produit pour réduire sa surface d\'attaque, interfaces externes comprises.',
            'en'       => 'Design the product to reduce its attack surface, external interfaces included.',
            'annex_a'  => ['A.8.9', 'A.8.27'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.k'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Atténuation de l\'exploitation',
            'title_en' => 'Exploitation mitigation',
            'fr'       => 'Réduire l\'impact d\'un incident par des mécanismes et techniques appropriés d\'atténuation '
                . 'de l\'exploitation.',
            'en'       => 'Reduce the impact of an incident through suitable exploitation mitigation mechanisms and '
                . 'techniques.',
            'annex_a'  => ['A.8.27', 'A.8.28'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.l'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Journalisation et surveillance',
            'title_en' => 'Logging and monitoring',
            'fr'       => 'Enregistrer et surveiller l\'activité interne utile (accès aux données, services ou '
                . 'fonctions et leurs modifications), avec une possibilité de désactivation pour l\'utilisateur.',
            'en'       => 'Record and monitor relevant internal activity (access to or changes of data, services or '
                . 'functions), with an opt-out for the user.',
            'annex_a'  => ['A.8.15', 'A.8.16'],
            'links'    => [],
            'optional' => true,
        ],
        'I.2.m'  => [
            'part'     => self::PART_PRODUCT,
            'title_fr' => 'Effacement sûr des données',
            'title_en' => 'Secure data removal',
            'fr'       => 'Permettre à l\'utilisateur d\'effacer simplement et définitivement ses données et réglages, '
                . 'et de les transférer de façon sûre quand c\'est possible.',
            'en'       => 'Let users remove their data and settings easily and permanently, and transfer them '
                . 'securely where possible.',
            'annex_a'  => ['A.8.10'],
            'links'    => [],
            'optional' => true,
        ],
        'II.1'   => [
            'part'     => self::PART_VULNERABILITIES,
            'title_fr' => 'Inventaire des composants et SBOM',
            'title_en' => 'Component inventory and SBOM',
            'fr'       => 'Recenser et documenter les vulnérabilités et les composants du produit, notamment par une '
                . 'nomenclature logicielle (SBOM) dans un format courant lisible par machine, couvrant au moins '
                . 'les dépendances de premier niveau.',
            'en'       => 'Identify and document the vulnerabilities and components of the product, including through '
                . 'a software bill of materials (SBOM) in a common machine-readable format covering at least the '
                . 'top-level dependencies.',
            'annex_a'  => ['A.5.9', 'A.5.21', 'A.8.8'],
            'links'    => [self::LINK_SBOM],
            'optional' => false,
        ],
        'II.2'   => [
            'part'     => self::PART_VULNERABILITIES,
            'title_fr' => 'Correction sans délai',
            'title_en' => 'Remediation without delay',
            'fr'       => 'Traiter et corriger les vulnérabilités sans délai au regard des risques, notamment par des '
                . 'mises à jour de sécurité, séparées si possible des évolutions fonctionnelles.',
            'en'       => 'Address and remediate vulnerabilities without delay in view of the risks, including through '
                . 'security updates kept separate from feature updates where feasible.',
            'annex_a'  => ['A.8.8', 'A.8.32'],
            'links'    => [self::LINK_VEX],
            'optional' => false,
        ],
        'II.3'   => [
            'part'     => self::PART_VULNERABILITIES,
            'title_fr' => 'Tests et revues de sécurité réguliers',
            'title_en' => 'Regular security tests and reviews',
            'fr'       => 'Tester et revoir la sécurité du produit de façon efficace et régulière.',
            'en'       => 'Test and review the security of the product effectively and regularly.',
            'annex_a'  => ['A.8.8', 'A.8.29'],
            'links'    => [],
            'optional' => false,
        ],
        'II.4'   => [
            'part'     => self::PART_VULNERABILITIES,
            'title_fr' => 'Publication des vulnérabilités corrigées',
            'title_en' => 'Disclosure of fixed vulnerabilities',
            'fr'       => 'Une fois la mise à jour disponible, publier les vulnérabilités corrigées : description, '
                . 'produits touchés, impact, gravité et moyens d\'y remédier ; un report est possible si la '
                . 'publication présente plus de risques que d\'avantages, le temps que les utilisateurs appliquent '
                . 'le correctif.',
            'en'       => 'Once an update is available, publish the fixed vulnerabilities: description, affected '
                . 'products, impact, severity and how to remediate; publication may be delayed until users could '
                . 'patch when it would bring more risk than benefit.',
            'annex_a'  => ['A.5.24', 'A.8.8'],
            'links'    => [self::LINK_VEX],
            'optional' => false,
        ],
        'II.5'   => [
            'part'     => self::PART_VULNERABILITIES,
            'title_fr' => 'Politique de divulgation coordonnée',
            'title_en' => 'Coordinated vulnerability disclosure policy',
            'fr'       => 'Adopter et appliquer une politique de divulgation coordonnée des vulnérabilités.',
            'en'       => 'Adopt and enforce a coordinated vulnerability disclosure policy.',
            'annex_a'  => ['A.5.1', 'A.8.8'],
            'links'    => [self::LINK_CONTACT],
            'optional' => false,
        ],
        'II.6'   => [
            'part'     => self::PART_VULNERABILITIES,
            'title_fr' => 'Adresse de signalement des vulnérabilités',
            'title_en' => 'Vulnerability reporting contact',
            'fr'       => 'Faciliter le partage d\'informations sur les vulnérabilités du produit et de ses composants '
                . 'tiers, notamment en indiquant une adresse de contact pour les signaler.',
            'en'       => 'Make it easy to share information on vulnerabilities of the product and its third-party '
                . 'components, including by giving a contact address to report them.',
            'annex_a'  => ['A.5.6', 'A.8.8'],
            'links'    => [self::LINK_CONTACT],
            'optional' => false,
        ],
        'II.7'   => [
            'part'     => self::PART_VULNERABILITIES,
            'title_fr' => 'Distribution sûre des mises à jour',
            'title_en' => 'Secure distribution of updates',
            'fr'       => 'Prévoir des mécanismes de distribution sûrs des mises à jour, pour corriger ou atténuer les '
                . 'vulnérabilités à temps, automatiquement le cas échéant pour les mises à jour de sécurité.',
            'en'       => 'Provide secure mechanisms to distribute updates so that vulnerabilities are fixed or '
                . 'mitigated in time, automatically for security updates where relevant.',
            'annex_a'  => ['A.8.19', 'A.8.24', 'A.8.32'],
            'links'    => [self::LINK_SUPPORT],
            'optional' => false,
        ],
        'II.8'   => [
            'part'     => self::PART_VULNERABILITIES,
            'title_fr' => 'Mises à jour diffusées sans délai et gratuitement',
            'title_en' => 'Updates released without delay and free of charge',
            'fr'       => 'Diffuser sans délai les mises à jour de sécurité disponibles, gratuitement (sauf accord '
                . 'pour un produit sur mesure destiné à un utilisateur professionnel), avec un avis qui explique aux '
                . 'utilisateurs les actions à mener.',
            'en'       => 'Release available security updates without delay and free of charge (unless agreed '
                . 'otherwise for a tailor-made product for a business user), with an advisory telling users what '
                . 'to do.',
            'annex_a'  => ['A.8.8'],
            'links'    => [self::LINK_SUPPORT],
            'optional' => false,
        ],
    ];

    /** @return list<string> codes dans l'ordre de l'Annexe I */
    public static function codes(): array
    {
        return array_map('strval', array_keys(self::REQUIREMENTS));
    }

    public static function exists(string $code): bool
    {
        return isset(self::REQUIREMENTS[$code]);
    }

    public static function partOf(string $code): string
    {
        return self::REQUIREMENTS[$code]['part'] ?? '';
    }

    /** Intitulé de ce projet dans la langue de la session (sinon anglais, puis français). */
    public static function title(string $code, ?string $language = null): string
    {
        return isset(self::REQUIREMENTS[$code])
            ? CatalogLanguage::pick(self::REQUIREMENTS[$code], 'title_', $language) : '';
    }

    /** Résumé de l'exigence, écrit par ce projet. */
    public static function summary(string $code, ?string $language = null): string
    {
        return isset(self::REQUIREMENTS[$code]) ? CatalogLanguage::pick(self::REQUIREMENTS[$code], '', $language) : '';
    }

    public static function partTitle(string $part, ?string $language = null): string
    {
        return isset(self::PARTS[$part]) ? CatalogLanguage::pick(self::PARTS[$part], '', $language) : '';
    }

    /**
     * Point de l'Annexe I sous sa forme officielle : « 2 a) » pour I.2.a, « 1 » pour II.1.
     */
    public static function point(string $code): string
    {
        $pieces = explode('.', $code);
        if (count($pieces) === 3) {
            return $pieces[1] . ' ' . $pieces[2] . ')';
        }

        return $pieces[1] ?? '';
    }

    /** @return list<string> */
    public static function annexAFor(string $code): array
    {
        return self::REQUIREMENTS[$code]['annex_a'] ?? [];
    }

    /** @return list<string> */
    public static function linksOf(string $code): array
    {
        return self::REQUIREMENTS[$code]['links'] ?? [];
    }

    /** L'exigence peut-elle être jugée non applicable d'après l'analyse de risque du produit ? */
    public static function canBeNotApplicable(string $code): bool
    {
        return (bool) (self::REQUIREMENTS[$code]['optional'] ?? false);
    }

    /** @return list<string> codes d'une partie */
    public static function codesOf(string $part): array
    {
        return array_values(array_filter(
            self::codes(),
            static fn (string $code): bool => self::partOf($code) === $part
        ));
    }
}
