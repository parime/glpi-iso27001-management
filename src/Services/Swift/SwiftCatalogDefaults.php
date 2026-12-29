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

namespace GlpiPlugin\Grcmanager\Services\Swift;

use GlpiPlugin\Grcmanager\Services\Acn\ThemedCatalog;
use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #1886 : Customer Security Controls Framework (CSCF) v2026 de Swift, identifiants seulement.
 *
 * Swift réserve le document complet à ses utilisateurs : rien n'en est recopié. Les libellés, les noms des
 * principes et les correspondances sont écrits par ce projet, qui n'est pas affilié à Swift.
 *
 * Ce qui a été lu dans des sources publiques :
 * - 32 identifiants, dont 6 recommandés (suffixe « A ») et 26 obligatoires :
 *   https://nhimg.org/swift-customer-security-programme-guide (liste v2022 et totaux v2026),
 *   https://www.deloitte.com/ca/en/Industries/consumer/perspectives/swift-csp-compliance.html (totaux v2026) ;
 * - passage de 2.4 à « obligatoire » en v2026 :
 *   https://www.usd.de/en/swift-cscfv2026-assessment-changes/ ;
 * - types d'architecture et caractère de 1.5, 2.8, 2.5A, 2.11A, 5.3A, 6.5A, 7.3A et 7.4A : extraits de
 *   documents de Swift affichés par un moteur de recherche, le document lui-même n'ayant pas été ouvert.
 *
 * Ce qui n'est PAS vérifié, donc laissé à l'organisation : les mesures applicables à chaque type
 * d'architecture, et le caractère d'une mesure quand il change selon ce type (SwiftRules::levelOf()).
 *
 * `annex_a`, `nist_csf`, `dora` (articles) et `pci_dss` : correspondances indicatives. Logique pure, sans GLPI.
 */
final class SwiftCatalogDefaults implements ThemedCatalog
{
    public const VERSION = 'v2026';
    public const SOURCE_URL = 'https://www.swift.com/myswift/customer-security-programme/understand-controls';

    public const MANDATORY = 'mandatory';
    public const ADVISORY = 'advisory';
    public const LEVELS = [self::MANDATORY, self::ADVISORY];

    /** Types d'architecture de Swift, du plus complet au plus simple. */
    public const ARCHITECTURES = ['A1', 'A2', 'A3', 'A4', 'B'];

    /** @var array<int, array{fr: string, en: string}> numéro du principe => nom écrit par ce projet */
    public const THEMES = [
        '1' => [
            'fr' => 'Séparer l\'environnement Swift du reste du système d\'information',
            'en' => 'Keep the Swift environment apart from the rest of the information system',
        ],
        '2' => [
            'fr' => 'Réduire les points faibles',
            'en' => 'Reduce the weak points',
        ],
        '3' => [
            'fr' => 'Protéger les locaux et le matériel',
            'en' => 'Protect the premises and the equipment',
        ],
        '4' => [
            'fr' => 'Protéger les identifiants',
            'en' => 'Protect the credentials',
        ],
        '5' => [
            'fr' => 'Gérer les identités et séparer les droits',
            'en' => 'Manage identities and separate rights',
        ],
        '6' => [
            'fr' => 'Repérer les activités anormales',
            'en' => 'Spot abnormal activity',
        ],
        '7' => [
            'fr' => 'Se préparer aux incidents',
            'en' => 'Prepare for incidents',
        ],
    ];

    /**
     * @var array<string, array{fr: string, en: string, annex_a: list<string>, nist_csf: list<string>,
     *     dora: list<string>, pci_dss: list<string>}>
     */
    public const REQUIREMENTS = [
        '1.1' => [
            'fr' => 'Isoler les composants Swift dans une zone protégée',
            'en' => 'Isolate the Swift components in a protected zone',
            'annex_a' => ['A.8.20', 'A.8.22'],
            'nist_csf' => ['PR.IR-01'],
            'dora' => ['9.2'],
            'pci_dss' => ['1'],
        ],
        '1.2' => [
            'fr' => 'Limiter et surveiller les comptes d\'administration des systèmes',
            'en' => 'Limit and watch the administration accounts of the systems',
            'annex_a' => ['A.8.2', 'A.8.18'],
            'nist_csf' => ['PR.AA-05'],
            'dora' => ['9.4'],
            'pci_dss' => ['7'],
        ],
        '1.3' => [
            'fr' => 'Protéger la virtualisation ou le cloud qui héberge les composants Swift',
            'en' => 'Protect the virtualisation or cloud that hosts the Swift components',
            'annex_a' => ['A.5.23', 'A.8.9'],
            'nist_csf' => ['PR.PS-01'],
            'dora' => ['9.2'],
            'pci_dss' => ['2'],
        ],
        '1.4' => [
            'fr' => 'Fermer ou filtrer l\'accès à Internet des postes et systèmes concernés',
            'en' => 'Close or filter Internet access for the machines concerned',
            'annex_a' => ['A.8.20', 'A.8.23'],
            'nist_csf' => ['PR.IR-01'],
            'dora' => ['9.2'],
            'pci_dss' => ['1'],
        ],
        '1.5' => [
            'fr' => 'Protéger la zone où se trouvent vos équipements de connexion',
            'en' => 'Protect the zone that holds your own connection equipment',
            'annex_a' => ['A.8.20', 'A.8.22'],
            'nist_csf' => ['PR.IR-01'],
            'dora' => ['9.2'],
            'pci_dss' => ['1'],
        ],
        '2.1' => [
            'fr' => 'Protéger les échanges entre les composants Swift locaux',
            'en' => 'Protect the exchanges between the local Swift components',
            'annex_a' => ['A.5.14', 'A.8.24'],
            'nist_csf' => ['PR.DS-02'],
            'dora' => ['9.2'],
            'pci_dss' => ['4'],
        ],
        '2.2' => [
            'fr' => 'Installer les correctifs de sécurité à temps',
            'en' => 'Install security fixes on time',
            'annex_a' => ['A.8.8', 'A.8.19'],
            'nist_csf' => ['PR.PS-02'],
            'dora' => ['9.4'],
            'pci_dss' => ['6'],
        ],
        '2.3' => [
            'fr' => 'Durcir la configuration des systèmes',
            'en' => 'Tighten the configuration of the systems',
            'annex_a' => ['A.8.9'],
            'nist_csf' => ['PR.PS-01'],
            'dora' => ['9.2'],
            'pci_dss' => ['2'],
        ],
        '2.4' => [
            'fr' => 'Protéger les échanges avec les applications internes de gestion',
            'en' => 'Protect the exchanges with the internal business applications',
            'annex_a' => ['A.5.14', 'A.8.21', 'A.8.24'],
            'nist_csf' => ['PR.DS-02'],
            'dora' => ['9.2'],
            'pci_dss' => ['4'],
        ],
        '2.5A' => [
            'fr' => 'Protéger les données Swift envoyées ou copiées hors de la zone protégée',
            'en' => 'Protect Swift data sent or copied outside the protected zone',
            'annex_a' => ['A.5.14', 'A.8.24'],
            'nist_csf' => ['PR.DS-01', 'PR.DS-02'],
            'dora' => ['9.4'],
            'pci_dss' => ['4'],
        ],
        '2.6' => [
            'fr' => 'Protéger les sessions des opérateurs',
            'en' => 'Protect the sessions of the operators',
            'annex_a' => ['A.8.5', 'A.8.24'],
            'nist_csf' => ['PR.DS-02'],
            'dora' => ['9.2'],
            'pci_dss' => ['8'],
        ],
        '2.7' => [
            'fr' => 'Rechercher régulièrement les vulnérabilités',
            'en' => 'Look for vulnerabilities regularly',
            'annex_a' => ['A.8.8'],
            'nist_csf' => ['ID.RA-01'],
            'dora' => ['25'],
            'pci_dss' => ['11'],
        ],
        '2.8' => [
            'fr' => 'Encadrer les activités critiques confiées à un prestataire',
            'en' => 'Keep control of critical activities given to a provider',
            'annex_a' => ['A.5.19', 'A.5.20', 'A.5.22'],
            'nist_csf' => ['GV.SC-05', 'GV.SC-07'],
            'dora' => ['28.4'],
            'pci_dss' => ['12'],
        ],
        '2.9' => [
            'fr' => 'Limiter les opérations à ce qui est attendu et repérer les autres',
            'en' => 'Limit transactions to what is expected and spot the others',
            'annex_a' => ['A.5.3', 'A.8.16'],
            'nist_csf' => ['DE.AE-02'],
            'dora' => ['10'],
            'pci_dss' => [],
        ],
        '2.10' => [
            'fr' => 'Durcir la configuration des applications Swift',
            'en' => 'Tighten the configuration of the Swift applications',
            'annex_a' => ['A.8.9', 'A.8.26'],
            'nist_csf' => ['PR.PS-01'],
            'dora' => ['9.2'],
            'pci_dss' => ['2'],
        ],
        '2.11A' => [
            'fr' => 'N\'échanger qu\'avec des correspondants autorisés et revus',
            'en' => 'Exchange only with authorised and reviewed counterparties',
            'annex_a' => ['A.5.15', 'A.5.18'],
            'nist_csf' => ['PR.AA-05'],
            'dora' => ['9.4'],
            'pci_dss' => [],
        ],
        '3.1' => [
            'fr' => 'Contrôler l\'accès aux locaux et aux équipements sensibles',
            'en' => 'Control access to sensitive premises and equipment',
            'annex_a' => ['A.7.1', 'A.7.2', 'A.7.3', 'A.7.8'],
            'nist_csf' => ['PR.AA-06'],
            'dora' => ['9.4'],
            'pci_dss' => ['9'],
        ],
        '4.1' => [
            'fr' => 'Imposer des mots de passe solides',
            'en' => 'Require strong passwords',
            'annex_a' => ['A.5.17'],
            'nist_csf' => ['PR.AA-01'],
            'dora' => ['9.4'],
            'pci_dss' => ['8'],
        ],
        '4.2' => [
            'fr' => 'Demander au moins deux facteurs d\'authentification',
            'en' => 'Ask for at least two authentication factors',
            'annex_a' => ['A.8.5'],
            'nist_csf' => ['PR.AA-03'],
            'dora' => ['9.4'],
            'pci_dss' => ['8'],
        ],
        '5.1' => [
            'fr' => 'Donner à chacun les seuls droits utiles et séparer les tâches',
            'en' => 'Give each person only the rights needed and separate duties',
            'annex_a' => ['A.5.3', 'A.5.15', 'A.5.18'],
            'nist_csf' => ['PR.AA-05'],
            'dora' => ['9.4'],
            'pci_dss' => ['7'],
        ],
        '5.2' => [
            'fr' => 'Suivre les jetons d\'authentification, de la remise au retrait',
            'en' => 'Track authentication tokens from issue to withdrawal',
            'annex_a' => ['A.5.9', 'A.5.17'],
            'nist_csf' => ['PR.AA-01'],
            'dora' => ['9.4'],
            'pci_dss' => ['8'],
        ],
        '5.3A' => [
            'fr' => 'Vérifier la fiabilité du personnel concerné',
            'en' => 'Check the reliability of the staff concerned',
            'annex_a' => ['A.6.1'],
            'nist_csf' => ['GV.RR-04'],
            'dora' => [],
            'pci_dss' => ['12'],
        ],
        '5.4' => [
            'fr' => 'Protéger les mots de passe conservés, sur papier ou en fichier',
            'en' => 'Protect stored passwords, on paper or in files',
            'annex_a' => ['A.5.17', 'A.8.24'],
            'nist_csf' => ['PR.AA-01'],
            'dora' => ['9.4'],
            'pci_dss' => ['8'],
        ],
        '6.1' => [
            'fr' => 'Protéger les systèmes des logiciels malveillants',
            'en' => 'Protect the systems against malware',
            'annex_a' => ['A.8.7'],
            'nist_csf' => ['DE.CM-09'],
            'dora' => ['10'],
            'pci_dss' => ['5'],
        ],
        '6.2' => [
            'fr' => 'Vérifier que les logiciels Swift n\'ont pas été modifiés',
            'en' => 'Check that the Swift software has not been altered',
            'annex_a' => ['A.8.19', 'A.8.32'],
            'nist_csf' => ['DE.CM-09'],
            'dora' => ['9.2'],
            'pci_dss' => ['11'],
        ],
        '6.3' => [
            'fr' => 'Vérifier que les bases de données Swift n\'ont pas été modifiées',
            'en' => 'Check that the Swift databases have not been altered',
            'annex_a' => ['A.8.3', 'A.8.16'],
            'nist_csf' => ['PR.DS-01'],
            'dora' => ['9.2'],
            'pci_dss' => [],
        ],
        '6.4' => [
            'fr' => 'Journaliser l\'activité et examiner les événements anormaux',
            'en' => 'Log the activity and examine abnormal events',
            'annex_a' => ['A.8.15', 'A.8.16'],
            'nist_csf' => ['PR.PS-04', 'DE.AE-02'],
            'dora' => ['10'],
            'pci_dss' => ['10'],
        ],
        '6.5A' => [
            'fr' => 'Détecter les intrusions sur le réseau et les systèmes',
            'en' => 'Detect intrusions on the network and the systems',
            'annex_a' => ['A.8.16', 'A.8.20'],
            'nist_csf' => ['DE.CM-01'],
            'dora' => ['10'],
            'pci_dss' => ['11'],
        ],
        '7.1' => [
            'fr' => 'Tenir et tester un plan de réponse aux incidents',
            'en' => 'Keep and test an incident response plan',
            'annex_a' => ['A.5.24', 'A.5.26'],
            'nist_csf' => ['RS.MA-01'],
            'dora' => ['11', '17'],
            'pci_dss' => ['12'],
        ],
        '7.2' => [
            'fr' => 'Former et sensibiliser les personnes concernées',
            'en' => 'Train the people concerned and raise their awareness',
            'annex_a' => ['A.6.3'],
            'nist_csf' => ['PR.AT-01', 'PR.AT-02'],
            'dora' => ['13'],
            'pci_dss' => ['12'],
        ],
        '7.3A' => [
            'fr' => 'Faire des tests d\'intrusion',
            'en' => 'Carry out penetration tests',
            'annex_a' => ['A.8.8', 'A.8.29'],
            'nist_csf' => ['ID.IM-02'],
            'dora' => ['24', '25'],
            'pci_dss' => ['11'],
        ],
        '7.4A' => [
            'fr' => 'Évaluer les risques à partir de scénarios d\'attaque',
            'en' => 'Assess the risks from attack scenarios',
            'annex_a' => ['A.5.7'],
            'nist_csf' => ['ID.RA-04', 'ID.RA-05'],
            'dora' => ['8.2'],
            'pci_dss' => ['12'],
        ],
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map('strval', array_keys(self::REQUIREMENTS));
    }

    /** @return list<string> */
    public static function themes(): array
    {
        return array_map('strval', array_keys(self::THEMES));
    }

    /** Numéro du principe (« 2 » pour « 2.11A »). */
    public static function themeOf(string $code): string
    {
        return explode('.', $code, 2)[0];
    }

    public static function themeTitle(string $theme, ?string $language = null): string
    {
        $entry = self::THEMES[(int) $theme] ?? null;

        return $entry === null ? '' : $theme . '. ' . CatalogLanguage::pick($entry, '', $language);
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

    /**
     * @param 'nist_csf'|'dora'|'pci_dss' $framework
     * @return list<string>
     */
    public static function relatedFor(string $code, string $framework): array
    {
        return self::REQUIREMENTS[$code][$framework] ?? [];
    }

    /** Caractère général d'une mesure : recommandée si son identifiant finit par « A ». */
    public static function levelFor(string $code): string
    {
        return str_ends_with($code, 'A') ? self::ADVISORY : self::MANDATORY;
    }
}
