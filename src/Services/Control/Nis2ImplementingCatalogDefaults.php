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
 * Issue #617 : règlement d'exécution (UE) 2024/2690 de la Commission du 17 octobre 2024 (JO L du
 * 18.10.2024, CELEX 32024R2690), qui précise pour les fournisseurs de services DNS, registres de
 * noms de domaine de premier niveau, fournisseurs d'informatique en nuage, de centres de données,
 * de réseaux de diffusion de contenu, de services gérés et de services de sécurité gérés, places de
 * marché en ligne, moteurs de recherche, réseaux sociaux et prestataires de services de confiance :
 * - les exigences techniques et méthodologiques des mesures de l'article 21, paragraphe 2, de la
 *   directive (UE) 2022/2555 (annexe du règlement, treize thèmes) ;
 * - les cas où un incident est important au sens de l'article 23, paragraphe 3 (articles 3 à 14).
 *
 * Droits : texte législatif de l'Union publié sur EUR-Lex, réutilisation autorisée sous réserve de
 * mentionner la source (décision 2011/833/UE de la Commission, « © Union européenne,
 * https://eur-lex.europa.eu/ »). Les intitulés des thèmes et des points de l'annexe, ainsi que les
 * critères d'incident important (articles 3 à 14), sont recopiés des versions linguistiques
 * officielles française et anglaise du Journal officiel ; le résumé de chaque point de l'annexe
 * est écrit par ce projet. Seule la version publiée au Journal officiel fait foi.
 *
 * Correspondances, toutes rattachées à un point précis de l'annexe :
 * - `nis2` : point de l'article 21, paragraphe 2, de la directive cité par l'intitulé du thème de
 *   l'annexe (« article 21, paragraphe 2, point a) ») ou par la phrase « Aux fins de l'article 21,
 *   paragraphe 2, point ... » de son premier point. Le thème 11 cite les points i) et j) : j)
 *   (authentification à plusieurs facteurs) n'est retenu que pour 11.3 (point 11.3.2 a)) et 11.7 ;
 *   le thème 13 cite c), e) et i) : un par sous-thème, comme ses points 13.1.1, 13.2.1 et 13.3.1 ;
 * - `annex_a` : mesure de l'Annexe A d'ISO/IEC 27001:2022 => point de l'annexe qui la justifie
 *   (correspondance indicative établie par ce projet ; la Commission n'en publie aucune).
 */
final class Nis2ImplementingCatalogDefaults
{
    public const SOURCE_URL = 'https://eur-lex.europa.eu/eli/reg_impl/2024/2690/oj';

    /** Date de la version reprise : publication au Journal officiel (aucune version consolidée depuis). */
    public const VERSION_DATE = '2024-10-18';

    /** Modules du plugin qu'un point peut citer (liens résolus par front/referentiels.php). */
    public const MODULES = [
        'policies', 'reviews', 'risks', 'riskcatalog', 'audits', 'incidents', 'nonconformities',
        'businessprocesses', 'impactanalysis', 'exercises', 'suppliers', 'vulnerabilities', 'networkflows',
        'trainings', 'accessreviews', 'accounthygiene',
    ];

    /**
     * Thèmes de l'annexe : intitulé officiel (sans la référence à la directive) et point de
     * l'article 21, paragraphe 2, cité par cet intitulé.
     *
     * @var array<int|string, array{fr: string, en: string, nis2: list<string>}>
     */
    public const THEMES = [
        '1'  => [
            'fr'   => 'Politique relative à la sécurité des réseaux et des systèmes d\'information',
            'en'   => 'Policy on the security of network and information systems',
            'nis2' => ['21.2.a'],
        ],
        '2'  => ['fr' => 'Politique de gestion des risques', 'en' => 'Risk management policy', 'nis2' => ['21.2.a']],
        '3'  => ['fr' => 'Gestion des incidents', 'en' => 'Incident handling', 'nis2' => ['21.2.b']],
        '4'  => [
            'fr'   => 'Continuité des activités et gestion des crises',
            'en'   => 'Business continuity and crisis management',
            'nis2' => ['21.2.c'],
        ],
        '5'  => [
            'fr'   => 'Sécurité de la chaîne d\'approvisionnement',
            'en'   => 'Supply chain security',
            'nis2' => ['21.2.d'],
        ],
        '6'  => [
            'fr'   => 'Sécurité de l\'acquisition, du développement et de la maintenance des réseaux et des '
                . 'systèmes d\'information',
            'en'   => 'Security in network and information systems acquisition, development and maintenance',
            'nis2' => ['21.2.e'],
        ],
        '7'  => [
            'fr'   => 'Politiques et procédures visant à évaluer l\'efficacité des mesures de gestion des risques '
                . 'en matière de cybersécurité',
            'en'   => 'Policies and procedures to assess the effectiveness of cybersecurity risk-management measures',
            'nis2' => ['21.2.f'],
        ],
        '8'  => [
            'fr'   => 'Pratiques de base en matière de cyberhygiène et formation à la sécurité',
            'en'   => 'Basic cyber hygiene practices and security training',
            'nis2' => ['21.2.g'],
        ],
        '9'  => ['fr' => 'Cryptographie', 'en' => 'Cryptography', 'nis2' => ['21.2.h']],
        '10' => [
            'fr'   => 'Sécurité des ressources humaines',
            'en'   => 'Human resources security',
            'nis2' => ['21.2.i'],
        ],
        '11' => ['fr' => 'Contrôle d\'accès', 'en' => 'Access control', 'nis2' => ['21.2.i', '21.2.j']],
        '12' => ['fr' => 'Gestion des actifs', 'en' => 'Asset management', 'nis2' => ['21.2.i']],
        '13' => [
            'fr'   => 'Sécurité environnementale et physique',
            'en'   => 'Environmental and physical security',
            'nis2' => ['21.2.c', '21.2.e', '21.2.i'],
        ],
    ];

    /**
     * Points de l'annexe suivis : intitulé officiel (title_fr, title_en ; pour les thèmes 7 et 9, sans
     * sous-titre, celui du thème), résumé de ce projet (fr, en), articles NIS2, mesures de l'Annexe A
     * avec le point qui les justifie, modules du plugin. Clés numériques (« 7 », « 9 »), donc int en PHP.
     *
     * @var array<int|string, array{theme: string, title_fr: string, title_en: string, fr: string, en: string,
     *     nis2: list<string>, annex_a: array<string, string>, modules: list<string>}>
     */
    public const REQUIREMENTS = [
        '1.1'  => [
            'theme'    => '1',
            'title_fr' => 'Politique relative à la sécurité des réseaux et des systèmes d\'information',
            'title_en' => 'Policy on the security of network and information systems',
            'fr'       => 'Politique approuvée par la direction : approche, objectifs, engagement d\'amélioration '
                . 'continue et de moyens, rôles, documents à conserver, politiques thématiques, indicateurs ; '
                . 'réexamen au moins annuel.',
            'en'       => 'Policy approved by management: approach, objectives, commitment to continual improvement '
                . 'and resources, roles, documents to keep, topic-specific policies, indicators; reviewed at '
                . 'least annually.',
            'nis2'     => ['21.2.a'],
            'annex_a'  => ['A.5.1' => '1.1.1'],
            'modules'  => ['policies', 'reviews'],
        ],
        '1.2'  => [
            'theme'    => '1',
            'title_fr' => 'Rôles, responsabilités et pouvoirs',
            'title_en' => 'Roles, responsibilities and authorities',
            'fr'       => 'Responsabilités attribuées à des rôles, au moins une personne rendant compte directement '
                . 'à la direction, tâches incompatibles séparées, réexamen à intervalles planifiés.',
            'en'       => 'Responsibilities assigned to roles, at least one person reporting directly to '
                . 'management, conflicting duties segregated, review at planned intervals.',
            'nis2'     => ['21.2.a'],
            'annex_a'  => ['A.5.2' => '1.2.1', 'A.5.4' => '1.2.2', 'A.5.3' => '1.2.5'],
            'modules'  => [],
        ],
        '2.1'  => [
            'theme'    => '2',
            'title_fr' => 'Cadre de gestion des risques',
            'title_en' => 'Risk management framework',
            'fr'       => 'Méthode de gestion des risques, seuil de tolérance et critères, identification (tiers, '
                . 'points de défaillance uniques), analyse avec le renseignement sur les menaces, plan de '
                . 'traitement, acceptation des risques résiduels par la direction, réexamen au moins annuel.',
            'en'       => 'Risk management methodology, tolerance level and criteria, identification (third '
                . 'parties, single points of failure), analysis using threat intelligence, treatment plan, '
                . 'acceptance of residual risks by management, reviewed at least annually.',
            'nis2'     => ['21.2.a'],
            'annex_a'  => ['A.5.7' => '2.1.2(e)'],
            'modules'  => ['risks', 'riskcatalog'],
        ],
        '2.2'  => [
            'theme'    => '2',
            'title_fr' => 'Contrôle de la conformité',
            'title_en' => 'Compliance monitoring',
            'fr'       => 'Contrôle régulier du respect des politiques, règles et normes, et compte rendu à la '
                . 'direction sur l\'état de la sécurité.',
            'en'       => 'Regular review of compliance with policies, rules and standards, and reporting to '
                . 'management on the state of security.',
            'nis2'     => ['21.2.a'],
            'annex_a'  => ['A.5.36' => '2.2.1'],
            'modules'  => ['audits', 'reviews'],
        ],
        '2.3'  => [
            'theme'    => '2',
            'title_fr' => 'Réexamen indépendant de la sécurité de l\'information et des réseaux',
            'title_en' => 'Independent review of information and network security',
            'fr'       => 'Réexamen indépendant par des personnes compétentes en audit, hors de la ligne '
                . 'hiérarchique concernée, résultats présentés à la direction.',
            'en'       => 'Independent review by people with audit competence, outside the line of authority '
                . 'under review, results reported to management.',
            'nis2'     => ['21.2.a'],
            'annex_a'  => ['A.5.35' => '2.3.1'],
            'modules'  => ['audits'],
        ],
        '3.1'  => [
            'theme'    => '3',
            'title_fr' => 'Politique de gestion des incidents',
            'title_en' => 'Incident handling policy',
            'fr'       => 'Rôles et procédures pour détecter, analyser, contenir, rétablir, documenter et signaler '
                . 'les incidents ; catégorisation, plans de communication et d\'escalade ; tests réguliers.',
            'en'       => 'Roles and procedures to detect, analyse, contain, recover from, document and report '
                . 'incidents; categorisation, communication and escalation plans; regular tests.',
            'nis2'     => ['21.2.b'],
            'annex_a'  => ['A.5.24' => '3.1.1'],
            'modules'  => ['incidents'],
        ],
        '3.2'  => [
            'theme'    => '3',
            'title_fr' => 'Surveillance et journalisation',
            'title_en' => 'Monitoring and logging',
            'fr'       => 'Surveillance, automatisée si possible, journaux des événements utiles (réseau, comptes, '
                . 'accès, administrateurs, outils de sécurité, accès physiques) protégés et conservés, seuils '
                . 'd\'alerte, horloges synchronisées.',
            'en'       => 'Monitoring, automated where feasible, logs of relevant events (network, accounts, access, '
                . 'administrators, security tools, physical access) protected and retained, alarm thresholds, '
                . 'synchronised clocks.',
            'nis2'     => ['21.2.b'],
            'annex_a'  => ['A.8.16' => '3.2.1', 'A.8.15' => '3.2.3', 'A.8.17' => '3.2.6'],
            'modules'  => [],
        ],
        '3.3'  => [
            'theme'    => '3',
            'title_fr' => 'Signalement des événements',
            'title_en' => 'Event reporting',
            'fr'       => 'Moyen simple pour que salariés, fournisseurs et clients signalent un événement suspect ; '
                . 'salariés formés à son usage.',
            'en'       => 'Simple mechanism for employees, suppliers and customers to report suspicious events; '
                . 'employees trained to use it.',
            'nis2'     => ['21.2.b'],
            'annex_a'  => ['A.6.8' => '3.3.1'],
            'modules'  => ['incidents'],
        ],
        '3.4'  => [
            'theme'    => '3',
            'title_fr' => 'Évaluation et classification des événements',
            'title_en' => 'Event assessment and classification',
            'fr'       => 'Évaluation des événements selon des critères établis à l\'avance, tri, recherche '
                . 'trimestrielle des incidents récurrents (article 4), corrélation des journaux, '
                . 'reclassification.',
            'en'       => 'Assessment of events against criteria set in advance, triage, quarterly check for '
                . 'recurring incidents (Article 4), log correlation, reclassification.',
            'nis2'     => ['21.2.b'],
            'annex_a'  => ['A.5.25' => '3.4.1'],
            'modules'  => ['incidents'],
        ],
        '3.5'  => [
            'theme'    => '3',
            'title_fr' => 'Réponse aux incidents',
            'title_en' => 'Incident response',
            'fr'       => 'Réponse selon des procédures documentées (confinement, éradication, rétablissement), '
                . 'communication avec le CSIRT ou l\'autorité compétente, actions et preuves consignées, tests '
                . 'réguliers.',
            'en'       => 'Response following documented procedures (containment, eradication, recovery), '
                . 'communication with the CSIRT or competent authority, actions and evidence recorded, regular '
                . 'tests.',
            'nis2'     => ['21.2.b'],
            'annex_a'  => ['A.5.26' => '3.5.1', 'A.5.5' => '3.5.3(a)', 'A.5.28' => '3.5.4'],
            'modules'  => ['incidents'],
        ],
        '3.6'  => [
            'theme'    => '3',
            'title_fr' => 'Examens postincident',
            'title_en' => 'Post-incident reviews',
            'fr'       => 'Examen après rétablissement : cause originelle, enseignements documentés qui améliorent '
                . 'les mesures et procédures.',
            'en'       => 'Review after recovery: root cause, documented lessons learned that improve measures '
                . 'and procedures.',
            'nis2'     => ['21.2.b'],
            'annex_a'  => ['A.5.27' => '3.6.1'],
            'modules'  => ['incidents', 'nonconformities'],
        ],
        '4.1'  => [
            'theme'    => '4',
            'title_fr' => 'Plan de continuité de l\'activité et de rétablissement',
            'title_en' => 'Business continuity and disaster recovery plan',
            'fr'       => 'Plan fondé sur l\'appréciation des risques (rôles, contacts, activation, ordre et '
                . 'objectifs de reprise, ressources) et sur un bilan d\'impact sur l\'activité ; testé et '
                . 'réexaminé.',
            'en'       => 'Plan based on the risk assessment (roles, contacts, activation, recovery order and '
                . 'objectives, resources) and on a business impact analysis; tested and reviewed.',
            'nis2'     => ['21.2.c'],
            'annex_a'  => ['A.5.29' => '4.1.1', 'A.5.30' => '4.1.3'],
            'modules'  => ['businessprocesses', 'impactanalysis'],
        ],
        '4.2'  => [
            'theme'    => '4',
            'title_fr' => 'Gestion des sauvegardes et des ressources redondantes',
            'title_en' => 'Backup and redundancy management',
            'fr'       => 'Sauvegardes complètes hors du réseau du système et à distance suffisante, accès '
                . 'contrôlés, contrôles d\'intégrité, redondance au moins partielle, tests de restauration '
                . 'documentés.',
            'en'       => 'Complete backups outside the system\'s network and at sufficient distance, controlled '
                . 'access, integrity checks, at least partial redundancy, documented recovery tests.',
            'nis2'     => ['21.2.c'],
            'annex_a'  => ['A.8.13' => '4.2.1', 'A.8.14' => '4.2.4'],
            'modules'  => [],
        ],
        '4.3'  => [
            'theme'    => '4',
            'title_fr' => 'Gestion des crises',
            'title_en' => 'Crisis management',
            'fr'       => 'Processus de gestion de crise : rôles, communication avec les autorités compétentes, '
                . 'maintien de la sécurité, exploitation des informations des CSIRT ; testé et réexaminé.',
            'en'       => 'Crisis management process: roles, communication with competent authorities, security '
                . 'maintained, use of information from CSIRTs; tested and reviewed.',
            'nis2'     => ['21.2.c'],
            'annex_a'  => ['A.5.5' => '4.3.2(b)', 'A.5.29' => '4.3.2(c)', 'A.5.7' => '4.3.3'],
            'modules'  => ['exercises'],
        ],
        '5.1'  => [
            'theme'    => '5',
            'title_fr' => 'Politique de sécurité de la chaîne d\'approvisionnement',
            'title_en' => 'Supply chain security policy',
            'fr'       => 'Politique envers les fournisseurs directs : critères de sélection, exigences '
                . 'contractuelles (notification des incidents, droit d\'audit, vulnérabilités, sous-traitance, '
                . 'fin de contrat), suivi des niveaux de service et des changements.',
            'en'       => 'Policy towards direct suppliers: selection criteria, contractual requirements (incident '
                . 'notification, right to audit, vulnerabilities, subcontracting, termination), monitoring of '
                . 'service levels and changes.',
            'nis2'     => ['21.2.d'],
            'annex_a'  => ['A.5.19' => '5.1.1', 'A.5.21' => '5.1.2', 'A.5.20' => '5.1.4', 'A.5.22' => '5.1.6'],
            'modules'  => ['suppliers'],
        ],
        '5.2'  => [
            'theme'    => '5',
            'title_fr' => 'Annuaire des fournisseurs et des prestataires de services',
            'title_en' => 'Directory of suppliers and service providers',
            'fr'       => 'Registre à jour des fournisseurs directs : points de contact et produits, services et '
                . 'processus TIC fournis.',
            'en'       => 'Up-to-date registry of direct suppliers: contact points and ICT products, services and '
                . 'processes provided.',
            'nis2'     => ['21.2.d'],
            'annex_a'  => ['A.5.19' => '5.2'],
            'modules'  => ['suppliers'],
        ],
        '6.1'  => [
            'theme'    => '6',
            'title_fr' => 'Sécurité de l\'acquisition des services TIC ou des produits TIC',
            'title_en' => 'Security in acquisition of ICT services or ICT products',
            'fr'       => 'Processus d\'achat des composants critiques : exigences de sécurité, mises à jour sur '
                . 'toute la durée de vie, description des composants et des fonctions de sécurité, validation '
                . 'documentée.',
            'en'       => 'Acquisition process for critical components: security requirements, updates over the '
                . 'whole lifetime, description of components and security functions, documented validation.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.5.21' => '6.1.1', 'A.8.26' => '6.1.2(a)', 'A.8.29' => '6.1.2(f)'],
            'modules'  => [],
        ],
        '6.2'  => [
            'theme'    => '6',
            'title_fr' => 'Cycle de vie du développement sécurisé',
            'title_en' => 'Secure development life cycle',
            'fr'       => 'Règles de développement sécurisé pour toutes les phases, en interne ou sous-traité : '
                . 'exigences dès la conception, principes d\'ingénierie et de codage sûrs, environnements, '
                . 'tests, données de test anonymisées.',
            'en'       => 'Secure development rules for all phases, in-house or outsourced: requirements from the '
                . 'design phase, secure engineering and coding principles, environments, tests, anonymised '
                . 'test data.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => [
                'A.8.25' => '6.2.1', 'A.8.26' => '6.2.2(a)', 'A.8.27' => '6.2.2(b)', 'A.8.28' => '6.2.2(b)',
                'A.8.31' => '6.2.2(c)', 'A.8.29' => '6.2.2(d)', 'A.8.33' => '6.2.2(e)', 'A.8.11' => '6.2.2(f)',
                'A.8.30' => '6.2.3',
            ],
            'modules'  => [],
        ],
        '6.3'  => [
            'theme'    => '6',
            'title_fr' => 'Gestion des configurations',
            'title_en' => 'Configuration management',
            'fr'       => 'Configurations sécurisées établies, documentées, appliquées par des outils et '
                . 'surveillées, pour le matériel, les logiciels, les services et les réseaux.',
            'en'       => 'Secure configurations established, documented, enforced with tools and monitored, for '
                . 'hardware, software, services and networks.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.8.9' => '6.3.1'],
            'modules'  => [],
        ],
        '6.4'  => [
            'theme'    => '6',
            'title_fr' => 'Gestion des changements, réparations et entretien',
            'title_en' => 'Change management, repairs and maintenance',
            'fr'       => 'Changements documentés, testés et évalués avant mise en œuvre, y compris d\'urgence '
                . '(raison de l\'écart consignée).',
            'en'       => 'Changes documented, tested and assessed before implementation, including emergency '
                . 'changes (reason for deviation recorded).',
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.8.32' => '6.4.1'],
            'modules'  => [],
        ],
        '6.5'  => [
            'theme'    => '6',
            'title_fr' => 'Tests de sécurité',
            'title_en' => 'Security testing',
            'fr'       => 'Politique de tests de sécurité : besoin, périmètre et fréquence selon les risques, '
                . 'méthode documentée, résultats et criticité consignés, corrections des constats critiques.',
            'en'       => 'Security testing policy: need, scope and frequency based on risks, documented method, '
                . 'results and criticality recorded, critical findings mitigated.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.8.29' => '6.5.1', 'A.8.8' => '6.5.2(d)'],
            'modules'  => ['vulnerabilities'],
        ],
        '6.6'  => [
            'theme'    => '6',
            'title_fr' => 'Gestion des correctifs de sécurité',
            'title_en' => 'Security patch management',
            'fr'       => 'Correctifs appliqués dans un délai raisonnable, testés, de source fiable ; décision de '
                . 'ne pas corriger justifiée, avec mesures complémentaires.',
            'en'       => 'Patches applied within a reasonable time, tested, from trusted sources; any decision '
                . 'not to patch substantiated, with additional measures.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.8.8' => '6.6.1(a)', 'A.8.19' => '6.6.1(b)'],
            'modules'  => ['vulnerabilities'],
        ],
        '6.7'  => [
            'theme'    => '6',
            'title_fr' => 'Sécurité des réseaux',
            'title_en' => 'Network security',
            'fr'       => 'Architecture documentée, accès et flux non nécessaires bloqués, accès à distance et des '
                . 'prestataires contrôlés et limités dans le temps, canaux de confiance, plans de transition '
                . 'vers les protocoles réseau et de messagerie récents, bonnes pratiques DNS et routage.',
            'en'       => 'Documented architecture, unneeded access and flows blocked, remote and service provider '
                . 'access controlled and time-limited, trusted channels, transition plans to recent network and '
                . 'e-mail protocols, DNS and routing best practices.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => [
                'A.8.20' => '6.7.1', 'A.6.7' => '6.7.2(d)', 'A.8.21' => '6.7.2(f)', 'A.8.1' => '6.7.2(g)',
                'A.8.24' => '6.7.2(i)', 'A.5.14' => '6.7.2(k)',
            ],
            'modules'  => ['networkflows'],
        ],
        '6.8'  => [
            'theme'    => '6',
            'title_fr' => 'Segmentation du réseau',
            'title_en' => 'Network segmentation',
            'fr'       => 'Réseaux découpés en zones selon les risques, séparés des tiers ; zone démilitarisée, '
                . 'réseau d\'administration dédié, production séparée du développement et des tests.',
            'en'       => 'Networks split into zones according to risks, separated from third parties; '
                . 'demilitarised zone, dedicated administration network, production separated from development '
                . 'and testing.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.8.22' => '6.8.1', 'A.8.31' => '6.8.2(h)'],
            'modules'  => ['networkflows'],
        ],
        '6.9'  => [
            'theme'    => '6',
            'title_fr' => 'Protection contre les logiciels malveillants ou non autorisés',
            'title_en' => 'Protection against malicious and unauthorised software',
            'fr'       => 'Mesures qui détectent ou empêchent les logiciels malveillants ou non autorisés ; '
                . 'logiciels de détection et de réponse tenus à jour.',
            'en'       => 'Measures that detect or prevent malicious or unauthorised software; detection and '
                . 'response software kept up to date.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.8.7' => '6.9.1', 'A.8.19' => '6.9.2'],
            'modules'  => [],
        ],
        '6.10' => [
            'theme'    => '6',
            'title_fr' => 'Gestion et divulgation des vulnérabilités',
            'title_en' => 'Vulnerability handling and disclosure',
            'fr'       => 'Veille sur les vulnérabilités (CSIRT, fournisseurs), analyses régulières, correction '
                . 'sans retard des vulnérabilités critiques, procédure de divulgation coordonnée.',
            'en'       => 'Vulnerability monitoring (CSIRTs, suppliers), regular scans, critical vulnerabilities '
                . 'addressed without undue delay, coordinated disclosure procedure.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.8.8' => '6.10.1', 'A.5.6' => '6.10.2(a)'],
            'modules'  => ['vulnerabilities'],
        ],
        '7'    => [
            'theme'    => '7',
            'title_fr' => 'Politiques et procédures visant à évaluer l\'efficacité des mesures de gestion des '
                . 'risques en matière de cybersécurité',
            'title_en' => 'Policies and procedures to assess the effectiveness of cybersecurity risk-management '
                . 'measures',
            'fr'       => 'Ce qui est mesuré, méthodes, fréquence, responsables de la mesure et de l\'analyse des '
                . 'résultats, en tenant compte des risques et des incidents importants passés.',
            'en'       => 'What is measured, methods, frequency, who measures and who analyses the results, taking '
                . 'into account risks and past significant incidents.',
            'nis2'     => ['21.2.f'],
            'annex_a'  => ['A.5.36' => '7.1'],
            'modules'  => ['audits'],
        ],
        '8.1'  => [
            'theme'    => '8',
            'title_fr' => 'Sensibilisation et pratiques de base en matière de cyberhygiène',
            'title_en' => 'Awareness raising and basic cyber hygiene practices',
            'fr'       => 'Programme de sensibilisation répété, direction et fournisseurs directs compris, sur les '
                . 'menaces, les mesures en place et la cyberhygiène ; efficacité testée.',
            'en'       => 'Repeated awareness programme, including management and direct suppliers, on threats, '
                . 'measures in place and cyber hygiene; effectiveness tested.',
            'nis2'     => ['21.2.g'],
            'annex_a'  => ['A.6.3' => '8.1.1'],
            'modules'  => ['trainings'],
        ],
        '8.2'  => [
            'theme'    => '8',
            'title_fr' => 'Formation de sécurité',
            'title_en' => 'Security training',
            'fr'       => 'Formation régulière des rôles qui demandent des compétences en sécurité, selon des '
                . 'critères, y compris lors d\'un changement de poste ; efficacité évaluée.',
            'en'       => 'Regular training of roles that require security skills, based on criteria, including '
                . 'on a change of position; effectiveness assessed.',
            'nis2'     => ['21.2.g'],
            'annex_a'  => ['A.6.3' => '8.2.1'],
            'modules'  => ['trainings'],
        ],
        '9'    => [
            'theme'    => '9',
            'title_fr' => 'Cryptographie',
            'title_en' => 'Cryptography',
            'fr'       => 'Politique de cryptographie selon la classification des actifs : type et robustesse des '
                . 'mesures, protocoles et algorithmes approuvés, gestion des clés de leur création à leur '
                . 'destruction.',
            'en'       => 'Cryptography policy based on asset classification: type and strength of measures, '
                . 'approved protocols and algorithms, key management from generation to destruction.',
            'nis2'     => ['21.2.h'],
            'annex_a'  => ['A.8.24' => '9.1'],
            'modules'  => [],
        ],
        '10.1' => [
            'theme'    => '10',
            'title_fr' => 'Sécurité des ressources humaines',
            'title_en' => 'Human resources security',
            'fr'       => 'Salariés et fournisseurs directs engagés sur leurs responsabilités de sécurité, '
                . 'administrateurs et direction compris ; recrutement de personnes qualifiées, affectations '
                . 'réexaminées au moins une fois par an.',
            'en'       => 'Employees and direct suppliers committed to their security responsibilities, '
                . 'administrators and management included; hiring of qualified people, assignments reviewed at '
                . 'least annually.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.6.2' => '10.1.1', 'A.5.4' => '10.1.2(c)', 'A.6.1' => '10.1.2(d)'],
            'modules'  => [],
        ],
        '10.2' => [
            'theme'    => '10',
            'title_fr' => 'Vérification des antécédents',
            'title_en' => 'Verification of background',
            'fr'       => 'Rôles réservés aux personnes vérifiées, vérification avant la prise de fonction, dans '
                . 'le respect du droit applicable et à proportion des risques.',
            'en'       => 'Roles reserved for verified people, verification before taking up the role, in line '
                . 'with applicable law and in proportion to the risks.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.6.1' => '10.2.1'],
            'modules'  => [],
        ],
        '10.3' => [
            'theme'    => '10',
            'title_fr' => 'Procédures en cas de cessation ou de changement d\'emploi',
            'title_en' => 'Termination or change of employment procedures',
            'fr'       => 'Obligations de sécurité qui survivent au départ (confidentialité notamment) inscrites '
                . 'au contrat et appliquées.',
            'en'       => 'Security duties that remain after departure (confidentiality in particular) written into '
                . 'the contract and enforced.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.6.5' => '10.3.1', 'A.6.6' => '10.3.2'],
            'modules'  => [],
        ],
        '10.4' => [
            'theme'    => '10',
            'title_fr' => 'Procédure disciplinaire',
            'title_en' => 'Disciplinary process',
            'fr'       => 'Procédure disciplinaire communiquée pour les manquements aux politiques de sécurité.',
            'en'       => 'Disciplinary process communicated for violations of security policies.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.6.4' => '10.4.1'],
            'modules'  => [],
        ],
        '11.1' => [
            'theme'    => '11',
            'title_fr' => 'Politique de contrôle des accès',
            'title_en' => 'Access control policy',
            'fr'       => 'Politiques d\'accès logique et physique pour les personnes (visiteurs et prestataires '
                . 'compris) et les systèmes, accès réservé aux utilisateurs authentifiés.',
            'en'       => 'Logical and physical access policies for people (visitors and providers included) and '
                . 'systems, access only for authenticated users.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.5.15' => '11.1.1', 'A.7.2' => '11.1.2(a)'],
            'modules'  => [],
        ],
        '11.2' => [
            'theme'    => '11',
            'title_fr' => 'Gestion des droits d\'accès',
            'title_en' => 'Management of access rights',
            'fr'       => 'Droits attribués selon le besoin d\'en connaître, le moindre privilège et la séparation '
                . 'des tâches, ajustés aux départs, limités pour les tiers, consignés et revus régulièrement.',
            'en'       => 'Rights granted on need-to-know, least privilege and separation of duties, adjusted on '
                . 'departure, limited for third parties, recorded and reviewed regularly.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.5.18' => '11.2.1', 'A.5.3' => '11.2.2(a)'],
            'modules'  => ['accessreviews'],
        ],
        '11.3' => [
            'theme'    => '11',
            'title_fr' => 'Comptes privilégiés et comptes d\'administration du système',
            'title_en' => 'Privileged accounts and system administration accounts',
            'fr'       => 'Authentification forte (plusieurs facteurs), comptes d\'administration dédiés et '
                . 'individuels, utilisés seulement sur les systèmes d\'administration, revus régulièrement.',
            'en'       => 'Strong (multi-factor) authentication, dedicated and individual administration accounts, '
                . 'used only on administration systems, reviewed regularly.',
            'nis2'     => ['21.2.i', '21.2.j'],
            'annex_a'  => ['A.8.2' => '11.3.1', 'A.8.5' => '11.3.2(a)'],
            'modules'  => ['accessreviews', 'accounthygiene'],
        ],
        '11.4' => [
            'theme'    => '11',
            'title_fr' => 'Systèmes d\'administration',
            'title_en' => 'Administration systems',
            'fr'       => 'Systèmes d\'administration réservés à cet usage, séparés logiquement des autres '
                . 'logiciels, accès authentifié et chiffré.',
            'en'       => 'Administration systems used only for that purpose, logically separated from other '
                . 'software, authenticated and encrypted access.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.8.18' => '11.4.1', 'A.8.5' => '11.4.2(c)'],
            'modules'  => [],
        ],
        '11.5' => [
            'theme'    => '11',
            'title_fr' => 'Identification',
            'title_en' => 'Identification',
            'fr'       => 'Identités uniques rattachées à une seule personne, comptes partagés approuvés et '
                . 'documentés, identités inutiles désactivées sans délai.',
            'en'       => 'Unique identities linked to a single person, shared accounts approved and documented, '
                . 'unneeded identities deactivated without delay.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.5.16' => '11.5.1'],
            'modules'  => ['accounthygiene'],
        ],
        '11.6' => [
            'theme'    => '11',
            'title_fr' => 'Authentification',
            'title_en' => 'Authentication',
            'fr'       => 'Authentification proportionnée à la classification, secrets protégés, changement en cas '
                . 'de compromission, blocage après échecs, fin des sessions inactives, identifiants séparés '
                . 'pour l\'administration.',
            'en'       => 'Authentication in proportion to classification, secrets protected, change on suspected '
                . 'compromise, lockout after failures, inactive sessions ended, separate credentials for '
                . 'administration.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.8.5' => '11.6.1', 'A.5.17' => '11.6.2(b)'],
            'modules'  => [],
        ],
        '11.7' => [
            'theme'    => '11',
            'title_fr' => 'Authentification à plusieurs facteurs',
            'title_en' => 'Multi-factor authentication',
            'fr'       => 'Authentification à plusieurs facteurs ou continue selon la classification de l\'actif '
                . 'auquel on accède.',
            'en'       => 'Multi-factor or continuous authentication according to the classification of the asset '
                . 'accessed.',
            'nis2'     => ['21.2.j'],
            'annex_a'  => ['A.8.5' => '11.7.1'],
            'modules'  => [],
        ],
        '12.1' => [
            'theme'    => '12',
            'title_fr' => 'Classification des actifs',
            'title_en' => 'Asset classification',
            'fr'       => 'Niveaux de classification pour tous les actifs, informations comprises, selon la '
                . 'confidentialité, l\'intégrité, l\'authenticité et la disponibilité ; revus périodiquement.',
            'en'       => 'Classification levels for all assets, information included, based on confidentiality, '
                . 'integrity, authenticity and availability; reviewed periodically.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.5.12' => '12.1.1'],
            'modules'  => [],
        ],
        '12.2' => [
            'theme'    => '12',
            'title_fr' => 'Gestion des actifs',
            'title_en' => 'Handling of assets',
            'fr'       => 'Règles d\'usage, de stockage, de transport, de transfert et de destruction sûre des '
                . 'actifs sur tout leur cycle de vie, communiquées aux utilisateurs.',
            'en'       => 'Rules for safe use, storage, transport, transfer and destruction of assets over their '
                . 'whole life cycle, communicated to users.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.5.10' => '12.2.1', 'A.7.14' => '12.2.2(b)', 'A.8.10' => '12.2.2(b)',
                'A.5.14' => '12.2.2(c)'],
            'modules'  => [],
        ],
        '12.3' => [
            'theme'    => '12',
            'title_fr' => 'Politique en matière de supports amovibles',
            'title_en' => 'Removable media policy',
            'fr'       => 'Branchement interdit techniquement sauf besoin, exécution automatique désactivée, '
                . 'analyse antivirus, protection en transit et chiffrement si approprié.',
            'en'       => 'Connection technically prohibited unless needed, self-execution disabled, malware '
                . 'scanning, protection in transit and encryption where appropriate.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.7.10' => '12.3.1'],
            'modules'  => [],
        ],
        '12.4' => [
            'theme'    => '12',
            'title_fr' => 'Inventaire des actifs',
            'title_en' => 'Asset inventory',
            'fr'       => 'Inventaire complet et à jour des activités, services et systèmes qui les supportent, '
                . 'avec l\'historique des modifications.',
            'en'       => 'Complete, up-to-date inventory of operations, services and supporting systems, with the '
                . 'history of changes.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.5.9' => '12.4.1'],
            'modules'  => ['businessprocesses'],
        ],
        '12.5' => [
            'theme'    => '12',
            'title_fr' => 'Dépôt, restitution ou suppression d\'actifs en cas de cessation d\'emploi',
            'title_en' => 'Deposit, return or deletion of assets upon termination of employment',
            'fr'       => 'Actifs restitués, déposés ou effacés au départ, et consignés ; à défaut, plus d\'accès '
                . 'au réseau et aux systèmes.',
            'en'       => 'Assets returned, deposited or deleted on departure, and recorded; failing that, no more '
                . 'access to the network and systems.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.5.11' => '12.5'],
            'modules'  => [],
        ],
        '13.1' => [
            'theme'    => '13',
            'title_fr' => 'Services d\'utilité publique',
            'title_en' => 'Supporting utilities',
            'fr'       => 'Protection contre les pannes d\'électricité, de télécommunications, de climatisation, '
                . 'redondance, câbles protégés, contrats d\'approvisionnement d\'urgence, tests réguliers.',
            'en'       => 'Protection against failures of power, telecommunications, air conditioning, redundancy, '
                . 'protected cabling, emergency supply contracts, regular tests.',
            'nis2'     => ['21.2.c'],
            'annex_a'  => ['A.7.11' => '13.1.1', 'A.7.12' => '13.1.2(c)', 'A.7.13' => '13.1.2(f)'],
            'modules'  => [],
        ],
        '13.2' => [
            'theme'    => '13',
            'title_fr' => 'Protection contre les menaces physiques et environnementales',
            'title_en' => 'Protection against physical and environmental threats',
            'fr'       => 'Mesures contre les catastrophes naturelles et autres menaces physiques, seuils de '
                . 'contrôle et surveillance des paramètres environnementaux.',
            'en'       => 'Measures against natural disasters and other physical threats, control thresholds and '
                . 'monitoring of environmental parameters.',
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.7.5' => '13.2.1'],
            'modules'  => [],
        ],
        '13.3' => [
            'theme'    => '13',
            'title_fr' => 'Périmètre et contrôle d\'accès physique',
            'title_en' => 'Perimeter and physical access control',
            'fr'       => 'Périmètres de sécurité, contrôles d\'entrée, sécurité des bureaux et salles, '
                . 'surveillance continue des accès physiques non autorisés.',
            'en'       => 'Security perimeters, entry controls, security of offices and rooms, continuous '
                . 'monitoring of unauthorised physical access.',
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.7.1' => '13.3.2(a)', 'A.7.2' => '13.3.2(b)', 'A.7.3' => '13.3.2(c)',
                'A.7.4' => '13.3.2(d)'],
            'modules'  => [],
        ],
    ];

    /**
     * Mesures de l'Annexe A reliées à un point (clés de `annex_a`).
     *
     * @return list<string>
     */
    public static function annexA(string $code): array
    {
        return array_keys(self::REQUIREMENTS[$code]['annex_a'] ?? []);
    }

    /**
     * Points prêts pour les catalogues communs (FrameworkCatalogMeasures, carte de la page Référentiels) :
     * `annex_a` en liste, `points` = mesure => point de l'annexe qui la justifie.
     *
     * @return array<string, array{theme: string, title_fr: string, title_en: string, fr: string, en: string,
     *     nis2: list<string>, annex_a: list<string>, points: array<string, string>, modules: list<string>}>
     */
    public static function requirements(): array
    {
        $result = [];
        foreach (self::REQUIREMENTS as $code => $requirement) {
            $result[(string) $code] = array_merge($requirement, [
                'annex_a' => array_keys($requirement['annex_a']),
                'points'  => $requirement['annex_a'],
            ]);
        }

        return $result;
    }

    /**
     * Correspondance inverse : mesure de l'Annexe A => points de l'annexe du règlement qui y renvoient.
     *
     * @return list<string>
     */
    public static function requirementsForControl(string $annexACode): array
    {
        $codes = [];
        foreach (self::REQUIREMENTS as $code => $requirement) {
            if (isset($requirement['annex_a'][$annexACode])) {
                $codes[] = (string) $code;
            }
        }

        return $codes;
    }

    /**
     * Correspondance vers le référentiel NIS2 : exigence NIS2 (« 21.2.a ») => points de l'annexe.
     *
     * @return array<string, list<string>>
     */
    public static function byNis2Requirement(): array
    {
        $result = [];
        foreach (self::REQUIREMENTS as $code => $requirement) {
            foreach ($requirement['nis2'] as $nis2) {
                $result[$nis2][] = (string) $code;
            }
        }

        return $result;
    }
}
