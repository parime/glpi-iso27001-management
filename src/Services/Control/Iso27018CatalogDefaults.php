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
 * Issue #1689 : ISO/IEC 27018:2025, protection des données personnelles dans le cloud public quand
 * le fournisseur agit comme sous-traitant. La troisième édition (août 2025) suit ISO/IEC 27002:2022 :
 * ses recommandations complètent les mesures de l'Annexe A d'ISO 27001, et son annexe A ajoute des
 * mesures propres aux données personnelles, rangées selon les principes de protection de la vie
 * privée d'ISO/IEC 29100.
 *
 * Droits : document protégé (© ISO/IEC 2025, reproduction interdite sans licence). Le catalogue
 * suit ces principes, numérotés PII.1 à PII.11 dans l'ordre d'ISO/IEC 29100 : ces repères sont
 * ceux de ce projet, pas les numéros des mesures de la norme, que l'organisation retrouve dans
 * son exemplaire (son annexe B donne la correspondance avec l'édition 2019). Seuls les principes
 * qui portent des mesures propres au cloud sont repris ; leur objet est résumé avec les mots de ce
 * projet, jamais le texte de la norme. La correspondance `annex_a` avec ISO/IEC 27001:2022 est
 * indicative et établie par ce projet. Le texte détenu par l'organisation s'importe à part, en
 * référentiel personnalisé (CSV ou OSCAL).
 */
final class Iso27018CatalogDefaults
{
    use AnnexAObjectivesTrait;

    public const SOURCE_URL = 'https://www.iso.org/standard/27018';

    /**
     * @var array<string, array{fr: string, en: string}> Groupe => objet (mots de ce projet).
     */
    public const GROUPS = [
        'A' => [
            'fr' => 'Mesures propres aux données personnelles, par principe de protection de la vie privée',
            'en' => 'Controls specific to personal data, by privacy principle',
        ],
    ];

    /** Modules du plugin qu'une mesure peut citer (liens résolus par front/referentiels.php). */
    public const MODULES = ['processing', 'requests', 'incidents', 'suppliers', 'accessreviews'];

    /**
     * Principe => groupe, objet résumé par ce projet (fr, en), mesures de l'Annexe A ISO 27001
     * concernées et modules du plugin qui y répondent.
     *
     * @var array<string, array{group: string, fr: string, en: string, annex_a: list<string>,
     *     modules: list<string>}>
     */
    public const OBJECTIVES = [
        'PII.1' => [
            'group'   => 'A',
            'fr'      => 'Consentement et choix : aider le client à répondre aux demandes des personnes '
                . 'concernées.',
            'en'      => 'Consent and choice: help the customer answer the requests of data subjects.',
            'annex_a' => ['A.5.34'],
            'modules' => ['requests'],
        ],
        'PII.2' => [
            'group'   => 'A',
            'fr'      => 'Finalité : traiter les données pour les seules fins du client, jamais pour de la '
                . 'publicité ou un usage commercial propre sans son accord.',
            'en'      => 'Purpose: process data only for the customer\'s purposes, never for advertising or '
                . 'own commercial use without consent.',
            'annex_a' => ['A.5.31', 'A.5.34'],
            'modules' => ['processing'],
        ],
        'PII.4' => [
            'group'   => 'A',
            'fr'      => 'Minimisation : effacer les fichiers temporaires dans un délai fixé.',
            'en'      => 'Minimisation: erase temporary files within a set period.',
            'annex_a' => ['A.5.34', 'A.8.10'],
            'modules' => [],
        ],
        'PII.5' => [
            'group'   => 'A',
            'fr'      => 'Communication limitée : prévenir le client des demandes de communication des données '
                . 'qui s\'imposent au fournisseur et garder la trace des communications.',
            'en'      => 'Limited disclosure: warn the customer of disclosure requests binding on the provider '
                . 'and keep a record of disclosures.',
            'annex_a' => ['A.5.31', 'A.5.33', 'A.5.34'],
            'modules' => ['processing'],
        ],
        'PII.7' => [
            'group'   => 'A',
            'fr'      => 'Transparence : déclarer au client les sous-traitants ultérieurs avant de leur confier '
                . 'des données.',
            'en'      => 'Transparency: declare sub-processors to the customer before handing them any data.',
            'annex_a' => ['A.5.19', 'A.5.20', 'A.5.21'],
            'modules' => ['suppliers'],
        ],
        'PII.9' => [
            'group'   => 'A',
            'fr'      => 'Responsabilité : notifier au client les violations de données, conserver les '
                . 'politiques de sécurité et restituer ou détruire les données en fin de contrat.',
            'en'      => 'Accountability: notify data breaches to the customer, keep the security policies and '
                . 'return or destroy the data at the end of the contract.',
            'annex_a' => ['A.5.24', 'A.5.26', 'A.5.33', 'A.8.10'],
            'modules' => ['incidents'],
        ],
        'PII.10' => [
            'group'   => 'A',
            'fr'      => 'Sécurité : confidentialité du personnel, supports et copies papier maîtrisés, '
                . 'restaurations tracées, chiffrement sur les réseaux publics, identifiants uniques et '
                . 'stockage réutilisé effacé.',
            'en'      => 'Security: staff confidentiality, controlled media and paper copies, logged restores, '
                . 'encryption over public networks, unique user IDs and erased reused storage.',
            'annex_a' => ['A.6.6', 'A.7.10', 'A.7.14', 'A.8.13', 'A.8.24', 'A.5.16', 'A.5.18'],
            'modules' => ['accessreviews'],
        ],
        'PII.11' => [
            'group'   => 'A',
            'fr'      => 'Conformité : indiquer au client les pays où les données sont stockées et traitées, et '
                . 'leurs destinations.',
            'en'      => 'Compliance: tell the customer the countries where data is stored and processed, and '
                . 'its destinations.',
            'annex_a' => ['A.5.14', 'A.5.34'],
            'modules' => ['processing', 'suppliers'],
        ],
    ];
}
