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

namespace GlpiPlugin\Grcmanager\Services\CyberEssentials;

use GlpiPlugin\Grcmanager\Services\Acn\ThemedCatalog;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #1884 : Cyber Essentials (NCSC, Royaume-Uni), « Requirements for IT Infrastructure » v3.3, en vigueur depuis le
 * 27 avril 2026, lu en entier dans le PDF publié par le NCSC (SOURCE_URL). Cinq thèmes, 32 exigences.
 *
 * Repères : le document numérote les cinq thèmes (1 à 5), pas les exigences. « FW-01 », « UM-04 »...
 * sont donc des repères de ce plugin, jamais des numéros officiels ; une exigence suit l'ordre du texte.
 *
 * Droits : droit d'auteur de la Couronne, réutilisable sous Open Government Licence v3.0 (conditions
 * d'utilisation du site du NCSC), avec mention de la source. Les libellés sont écrits par ce projet, qui
 * n'est affilié ni au NCSC ni à IASME.
 *
 * `annex_a`, `cis` (mesures CIS v8) et `anssi` (guide d'hygiène) : correspondances indicatives, établies
 * par ce projet. `evidence` : données déjà connues du plugin à proposer comme preuves (CeEvidence).
 * Logique pure, sans GLPI.
 */
final class CeCatalogDefaults implements ThemedCatalog
{
    public const VERSION = '3.3';
    public const SOURCE_URL = 'https://www.ncsc.gov.uk/cyberessentials/resources';
    public const LICENSE = 'Open Government Licence v3.0';
    public const LICENSE_URL = 'https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/';

    /** Délai demandé pour les mises à jour critiques ou à haut risque (thème 3), en jours. */
    public const UPDATE_DAYS = 14;

    /** Périmètre évalué : toute l'organisation, ou un sous-ensemble délimité et géré à part. */
    public const SCOPE_WHOLE = 'whole';
    public const SCOPE_SUBSET = 'subset';
    public const SCOPES = [self::SCOPE_WHOLE, self::SCOPE_SUBSET];

    /** @var array<string, array{number: int, fr: string, en: string}> repère => numéro officiel et thème */
    public const THEMES = [
        'FW' => ['number' => 1, 'fr' => 'Pare-feu', 'en' => 'Firewalls'],
        'SC' => ['number' => 2, 'fr' => 'Configuration sécurisée', 'en' => 'Secure configuration'],
        'UM' => ['number' => 3, 'fr' => 'Mises à jour de sécurité', 'en' => 'Security updates'],
        'AC' => ['number' => 4, 'fr' => 'Comptes et accès', 'en' => 'Accounts and access'],
        'MP' => ['number' => 5, 'fr' => 'Protection contre les logiciels malveillants', 'en' => 'Malware protection'],
    ];

    /**
     * @var array<string, array{fr: string, en: string, annex_a: list<string>, cis: list<string>,
     *     anssi: list<int>, evidence: list<string>}>
     */
    public const REQUIREMENTS = [
        'FW-01' => [
            'fr' => 'Chaque appareil du périmètre est protégé par un pare-feu bien réglé',
            'en' => 'Every device in scope sits behind a properly configured firewall',
            'annex_a' => ['A.8.20', 'A.8.22'],
            'cis' => ['4.4', '4.5'],
            'anssi' => [17, 22],
            'evidence' => [],
        ],
        'FW-02' => [
            'fr' => 'Mots de passe d\'administration d\'origine des pare-feu remplacés, ou administration '
                . 'à distance coupée',
            'en' => 'Factory administration passwords of firewalls replaced, or remote administration '
                . 'switched off',
            'annex_a' => ['A.5.17', 'A.8.9', 'A.8.20'],
            'cis' => ['4.7'],
            'anssi' => [12],
            'evidence' => [],
        ],
        'FW-03' => [
            'fr' => 'Administration des pare-feu fermée depuis internet ; sinon, besoin écrit et accès '
                . 'protégé (MFA, ou adresses autorisées et mots de passe gérés)',
            'en' => 'Firewall administration closed from the internet; otherwise a written need and a '
                . 'protected access (MFA, or allowed addresses with managed passwords)',
            'annex_a' => ['A.8.2', 'A.8.5', 'A.8.20'],
            'cis' => ['4.6', '6.5', '12.3'],
            'anssi' => [13, 28],
            'evidence' => ['surface'],
        ],
        'FW-04' => [
            'fr' => 'Connexions entrantes non authentifiées refusées par défaut',
            'en' => 'Unauthenticated incoming connections refused by default',
            'annex_a' => ['A.8.20', 'A.8.21'],
            'cis' => ['4.4', '4.5'],
            'anssi' => [17, 22],
            'evidence' => ['surface'],
        ],
        'FW-05' => [
            'fr' => 'Règles entrantes validées par une personne habilitée et écrites avec leur besoin',
            'en' => 'Incoming rules approved by an authorised person and written down with their purpose',
            'annex_a' => ['A.8.20', 'A.8.32'],
            'cis' => ['4.2'],
            'anssi' => [22],
            'evidence' => [],
        ],
        'FW-06' => [
            'fr' => 'Règles devenues inutiles retirées ou coupées',
            'en' => 'Rules that are no longer needed removed or switched off',
            'annex_a' => ['A.8.9', 'A.8.20'],
            'cis' => ['4.2'],
            'anssi' => [22],
            'evidence' => [],
        ],
        'FW-07' => [
            'fr' => 'Pare-feu logiciel actif sur les appareils utilisés sur des réseaux non maîtrisés '
                . '(Wi-Fi public)',
            'en' => 'Software firewall active on devices used on networks you do not control (public Wi-Fi)',
            'annex_a' => ['A.6.7', 'A.8.1', 'A.8.20'],
            'cis' => ['4.5'],
            'anssi' => [17, 32],
            'evidence' => [],
        ],
        'SC-01' => [
            'fr' => 'Comptes inutiles retirés ou désactivés sur les ordinateurs et équipements (invité, '
                . 'administration non utilisée)',
            'en' => 'Accounts without a purpose removed or disabled on computers and equipment (guest, '
                . 'unused administration)',
            'annex_a' => ['A.5.16', 'A.5.18', 'A.8.9'],
            'cis' => ['4.7', '5.3'],
            'anssi' => [6, 14],
            'evidence' => ['accounts'],
        ],
        'SC-02' => [
            'fr' => 'Mots de passe d\'origine ou faciles à deviner remplacés',
            'en' => 'Factory or easy to guess passwords replaced',
            'annex_a' => ['A.5.17', 'A.8.9'],
            'cis' => ['4.7', '5.2'],
            'anssi' => [10, 12],
            'evidence' => [],
        ],
        'SC-03' => [
            'fr' => 'Logiciels, utilitaires et services réseau inutiles retirés ou coupés',
            'en' => 'Programs, utilities and network services without a purpose removed or switched off',
            'annex_a' => ['A.8.9', 'A.8.19'],
            'cis' => ['2.3', '4.8'],
            'anssi' => [14],
            'evidence' => ['applications'],
        ],
        'SC-04' => [
            'fr' => 'Aucun fichier ne se lance seul sans l\'accord de l\'utilisateur',
            'en' => 'No file starts on its own without the user agreeing',
            'annex_a' => ['A.8.7', 'A.8.9'],
            'cis' => ['10.3'],
            'anssi' => [15],
            'evidence' => [],
        ],
        'SC-05' => [
            'fr' => 'Utilisateurs authentifiés avant d\'atteindre les données ou les services de l\'organisation',
            'en' => 'Users authenticated before they reach the data or services of the organisation',
            'annex_a' => ['A.5.15', 'A.8.5'],
            'cis' => ['6.7'],
            'anssi' => [8],
            'evidence' => [],
        ],
        'SC-06' => [
            'fr' => 'Appareils verrouillés : biométrie, mot de passe ou code avant tout usage sur place',
            'en' => 'Devices locked: biometrics, password or PIN before any use in person',
            'annex_a' => ['A.7.7', 'A.8.1', 'A.8.5'],
            'cis' => ['4.3'],
            'anssi' => [14],
            'evidence' => [],
        ],
        'SC-07' => [
            'fr' => 'Déverrouillage protégé contre les essais répétés : 10 essais au plus en 5 minutes, ou '
                . 'blocage après 10 échecs ; sinon, réglage de l\'éditeur',
            'en' => 'Unlocking protected against repeated guesses: at most 10 tries in 5 minutes, or a '
                . 'lock after 10 failures; otherwise the vendor setting',
            'annex_a' => ['A.8.1', 'A.8.5'],
            'cis' => ['4.10'],
            'anssi' => [10, 14],
            'evidence' => [],
        ],
        'SC-08' => [
            'fr' => 'Code de déverrouillage d\'au moins 6 caractères ; règles complètes des mots de passe '
                . 's\'il sert aussi à s\'authentifier ailleurs',
            'en' => 'Unlock code of 6 characters or more; full password rules when it also signs in elsewhere',
            'annex_a' => ['A.5.17', 'A.8.1'],
            'cis' => ['5.2'],
            'anssi' => [10],
            'evidence' => [],
        ],
        'UM-01' => [
            'fr' => 'Logiciels sous licence et encore maintenus par leur éditeur',
            'en' => 'Software licensed and still maintained by its vendor',
            'annex_a' => ['A.5.32', 'A.8.8', 'A.8.19'],
            'cis' => ['2.2'],
            'anssi' => [35],
            'evidence' => ['eol', 'licences'],
        ],
        'UM-02' => [
            'fr' => 'Logiciels en fin de support retirés, ou isolés dans un sous-ensemble sans aucun '
                . 'échange avec internet',
            'en' => 'Software past its end of support removed, or isolated in a sub-set with no exchange '
                . 'with the internet',
            'annex_a' => ['A.8.8', 'A.8.22'],
            'cis' => ['2.2', '2.3'],
            'anssi' => [19, 35],
            'evidence' => ['eol'],
        ],
        'UM-03' => [
            'fr' => 'Mises à jour automatiques activées partout où c\'est possible',
            'en' => 'Automatic updates switched on wherever possible',
            'annex_a' => ['A.8.8', 'A.8.19'],
            'cis' => ['7.3', '7.4'],
            'anssi' => [34],
            'evidence' => [],
        ],
        'UM-04' => [
            'fr' => 'Mises à jour critiques ou à haut risque (CVSS 7 ou plus, ou gravité non précisée) '
                . 'posées en 14 jours au plus',
            'en' => 'Critical or high-risk updates (CVSS 7 or more, or severity not stated) installed '
                . 'within 14 days',
            'annex_a' => ['A.8.8'],
            'cis' => ['7.3', '7.4', '7.7'],
            'anssi' => [34],
            'evidence' => ['patches'],
        ],
        'AC-01' => [
            'fr' => 'Création et validation des comptes selon une procédure, y compris pour les tiers',
            'en' => 'Accounts created and approved through a procedure, including those of third parties',
            'annex_a' => ['A.5.16', 'A.5.18'],
            'cis' => ['6.1'],
            'anssi' => [6],
            'evidence' => [],
        ],
        'AC-02' => [
            'fr' => 'Identifiants propres à chaque utilisateur, vérifiés avant l\'accès aux applications '
                . 'et appareils',
            'en' => 'Credentials specific to each user, checked before access to applications and devices',
            'annex_a' => ['A.5.16', 'A.8.5'],
            'cis' => ['5.2', '6.7'],
            'anssi' => [8],
            'evidence' => [],
        ],
        'AC-03' => [
            'fr' => 'Comptes devenus inutiles retirés ou désactivés (départ, longue inactivité)',
            'en' => 'Accounts no longer needed removed or disabled (leaver, long inactivity)',
            'annex_a' => ['A.5.16', 'A.5.18', 'A.6.5'],
            'cis' => ['5.3', '6.2'],
            'anssi' => [6],
            'evidence' => ['accounts'],
        ],
        'AC-04' => [
            'fr' => 'Authentification multifacteur partout où elle existe, et toujours pour les services cloud',
            'en' => 'Multi-factor authentication wherever it exists, and always for cloud services',
            'annex_a' => ['A.8.5'],
            'cis' => ['6.3', '6.4', '6.5'],
            'anssi' => [13],
            'evidence' => ['mfa'],
        ],
        'AC-05' => [
            'fr' => 'Compte séparé pour administrer, sans messagerie ni navigation',
            'en' => 'Separate account for administration, without email or browsing',
            'annex_a' => ['A.8.2', 'A.8.18'],
            'cis' => ['5.4'],
            'anssi' => [8, 27, 29],
            'evidence' => [],
        ],
        'AC-06' => [
            'fr' => 'Droits étendus retirés dès qu\'ils ne servent plus (changement de poste)',
            'en' => 'Extended privileges withdrawn as soon as they are no longer used (change of job)',
            'annex_a' => ['A.5.18', 'A.8.2'],
            'cis' => ['6.2'],
            'anssi' => [5, 6],
            'evidence' => ['reviews'],
        ],
        'AC-07' => [
            'fr' => 'Mots de passe protégés contre les essais répétés : MFA, essais ralentis ou blocage '
                . 'après 10 échecs',
            'en' => 'Passwords protected against repeated guesses: MFA, slowed down tries or a lock after '
                . '10 failures',
            'annex_a' => ['A.5.17', 'A.8.5'],
            'cis' => ['4.10', '6.3'],
            'anssi' => [10, 13],
            'evidence' => [],
        ],
        'AC-08' => [
            'fr' => 'Qualité des mots de passe imposée : MFA, 12 caractères ou plus, ou 8 avec refus des '
                . 'mots de passe courants',
            'en' => 'Password quality enforced: MFA, 12 characters or more, or 8 with common passwords refused',
            'annex_a' => ['A.5.17'],
            'cis' => ['5.2'],
            'anssi' => [10],
            'evidence' => [],
        ],
        'AC-09' => [
            'fr' => 'Utilisateurs aidés à choisir des mots de passe uniques : conseils, coffre, ni '
                . 'changement périodique ni complexité imposés',
            'en' => 'Users helped to choose unique passwords: advice, vault, no forced periodic change or '
                . 'complexity',
            'annex_a' => ['A.5.17', 'A.6.3'],
            'cis' => ['5.2', '14.3'],
            'anssi' => [2, 10, 11],
            'evidence' => [],
        ],
        'AC-10' => [
            'fr' => 'Changement rapide d\'un mot de passe ou d\'un compte compromis, selon une procédure connue',
            'en' => 'Compromised password or account changed quickly, through a known procedure',
            'annex_a' => ['A.5.17', 'A.5.26'],
            'cis' => ['17.4'],
            'anssi' => [40],
            'evidence' => [],
        ],
        'MP-01' => [
            'fr' => 'Protection active contre les logiciels malveillants sur chaque appareil (MP-02 ou '
                . 'MP-03 au moins)',
            'en' => 'Active protection against malware on every device (at least MP-02 or MP-03)',
            'annex_a' => ['A.8.1', 'A.8.7'],
            'cis' => ['10.1'],
            'anssi' => [14],
            'evidence' => ['edr', 'antivirus'],
        ],
        'MP-02' => [
            'fr' => 'Option antimalware (Windows, macOS) : à jour, bloque les programmes et codes '
                . 'malveillants et les sites dangereux',
            'en' => 'Anti-malware option (Windows, macOS): up to date, blocks malicious programs, code and '
                . 'dangerous websites',
            'annex_a' => ['A.8.7', 'A.8.23'],
            'cis' => ['9.3', '10.1', '10.2'],
            'anssi' => [14],
            'evidence' => ['edr', 'antivirus'],
        ],
        'MP-03' => [
            'fr' => 'Option liste d\'applications autorisées : applications signées et approuvées avant '
                . 'déploiement, liste à jour',
            'en' => 'Allowed applications option: applications signed and approved before deployment, list '
                . 'kept current',
            'annex_a' => ['A.8.7', 'A.8.19'],
            'cis' => ['2.1', '2.5'],
            'anssi' => [14],
            'evidence' => ['applications'],
        ],
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::REQUIREMENTS);
    }

    /** @return list<string> */
    public static function themes(): array
    {
        return array_keys(self::THEMES);
    }

    /** Repère du thème (« FW » pour « FW-01 »). */
    public static function themeOf(string $code): string
    {
        return explode('-', $code, 2)[0];
    }

    /** Numéro officiel et nom du thème (« 1. Pare-feu »), '' pour un thème inconnu. */
    public static function themeTitle(string $theme, ?string $language = null): string
    {
        $entry = self::THEMES[$theme] ?? null;
        if ($entry === null) {
            return '';
        }
        $names = ['fr' => $entry['fr'], 'en' => $entry['en']];

        return $entry['number'] . '. ' . CatalogLanguage::pick($names, '', $language);
    }

    public static function title(string $code, ?string $language = null): string
    {
        $entry = self::REQUIREMENTS[$code] ?? null;

        return $entry === null ? ''
            : CatalogLanguage::pick(['fr' => $entry['fr'], 'en' => $entry['en']], '', $language);
    }

    /** @return list<string> */
    public static function annexAFor(string $code): array
    {
        return self::REQUIREMENTS[$code]['annex_a'] ?? [];
    }

    /** @return list<string> mesures CIS Controls v8 */
    public static function cisFor(string $code): array
    {
        return self::REQUIREMENTS[$code]['cis'] ?? [];
    }

    /** @return list<int> mesures du guide d'hygiène de l'ANSSI */
    public static function anssiFor(string $code): array
    {
        return self::REQUIREMENTS[$code]['anssi'] ?? [];
    }

    /** @return list<string> sources de preuves proposées, voir CeEvidence */
    public static function evidenceFor(string $code): array
    {
        return self::REQUIREMENTS[$code]['evidence'] ?? [];
    }
}
