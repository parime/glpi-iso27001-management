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

namespace GlpiPlugin\Grcmanager\Services\Care;

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\HdsCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfCatalogDefaults;

/**
 * Issue #1883 : programme CaRE (Cybersécurité accélération et Résilience des Établissements), ministère
 * de la Santé et Agence du numérique en santé. Prérequis et objectifs des domaines dont l'arrêté a été lu
 * au Journal officiel (données ouvertes de la DILA, Licence Ouverte) :
 * - domaine 1, « Annuaires techniques et exposition sur internet », précisé par le guide v1.9 du 18 mars
 *   2025 diffusé par l'ARS Normandie ;
 * - domaine 1 bis, périmètre complémentaire du domaine 1 : mêmes objectifs et mêmes cibles, autres dates ;
 * - domaine 2, « Stratégie de continuité et de reprise d'activité », version du 8 septembre 2025, précisé
 *   par la fiche de l'ARS Normandie.
 * Les domaines annoncés sans arrêté publié (accès distants, supervision des postes) ne sont pas codés.
 *
 * Les codes (D1.O1.A...) et les valeurs cibles viennent de ces documents. Les intitulés, les preuves et
 * les conditions sont écrits par ce projet avec ses propres mots : seuls les arrêtés et les guides de
 * l'Agence font foi. Rien ici ne dit si un établissement peut être financé.
 *
 * `annex_a` et `nis2` : correspondances indicatives établies par ce projet. `modules` : écrans du plugin
 * où les preuves existent déjà (clés de CareModules). `target` : [sens, valeur, unité], null quand le
 * texte ne donne pas de valeur ; sens vide : valeur à calculer, sans seuil.
 *
 * Logique pure, sans GLPI.
 */
final class CareCatalogDefaults
{
    /** Présentation du programme par l'Agence du numérique en santé. */
    public const PROGRAMME_URL = 'https://esante.gouv.fr/produits-services/cybersecurite/programme-care';

    /** Date à laquelle les textes et les dates ci-dessous ont été vérifiés. */
    public const CHECKED_ON = '2026-12-28';

    private const JORF_URL = 'https://www.legifrance.gouv.fr/jorf/id/';

    /**
     * `objectives` : début des codes du domaine. `sources` : textes à consulter. `calendar` : étape =>
     * [début, fin] ; la phase opérationnelle s'arrête au plus tard à la fin de la déclaration.
     *
     * @var array<array-key, array{fr: string, en: string, objectives: string,
     *     sources: list<array{fr: string, en: string, url: string}>,
     *     calendar: array<string, array{0: string, 1: string}>}>
     */
    public const DOMAINS = [
        '1' => [
            'fr' => 'Domaine 1 : annuaires techniques et exposition sur internet',
            'en' => 'Domain 1: technical directories and internet exposure',
            'objectives' => 'D1',
            'sources' => [
                [
                    'fr' => 'Arrêté du 18 mars 2024',
                    'en' => 'Order of 18 March 2024',
                    'url' => self::JORF_URL . 'JORFTEXT000049309790',
                ],
                [
                    'fr' => 'Annexes remplacées par l\'arrêté du 22 janvier 2025',
                    'en' => 'Annexes replaced by the order of 22 January 2025',
                    'url' => self::JORF_URL . 'JORFTEXT000051058973',
                ],
                [
                    'fr' => 'Guide des prérequis et objectifs v1.9 (ARS Normandie)',
                    'en' => 'Guide to the prerequisites and objectives v1.9 (ARS Normandie)',
                    'url' => 'https://www.normandie.ars.sante.fr/media/139269/download',
                ],
            ],
            'calendar' => [
                'application' => ['2024-03-22', '2024-04-19'],
                'work'        => ['2024-03-22', '2025-06-30'],
                'declaration' => ['2024-07-31', '2025-06-30'],
                'payment'     => ['2024-07-31', '2025-12-31'],
            ],
        ],
        '1b' => [
            'fr' => 'Domaine 1 bis : périmètre complémentaire du domaine 1',
            'en' => 'Domain 1 bis: additional scope of domain 1',
            'objectives' => 'D1',
            'sources' => [
                [
                    'fr' => 'Arrêté du 27 janvier 2026',
                    'en' => 'Order of 27 January 2026',
                    'url' => self::JORF_URL . 'JORFTEXT000053417291',
                ],
            ],
            'calendar' => [
                'application' => ['2026-02-13', '2026-03-13'],
                'work'        => ['2026-01-30', '2027-03-31'],
                'declaration' => ['2026-10-29', '2027-03-31'],
                'payment'     => ['2026-11-29', '2027-11-15'],
            ],
        ],
        '2' => [
            'fr' => 'Domaine 2 : stratégie de continuité et de reprise d\'activité',
            'en' => 'Domain 2: business continuity and recovery strategy',
            'objectives' => 'D2',
            'sources' => [
                [
                    'fr' => 'Arrêté du 3 juillet 2025',
                    'en' => 'Order of 3 July 2025',
                    'url' => self::JORF_URL . 'JORFTEXT000051894987',
                ],
                [
                    'fr' => 'Annexes remplacées par l\'arrêté du 8 septembre 2025',
                    'en' => 'Annexes replaced by the order of 8 September 2025',
                    'url' => self::JORF_URL . 'JORFTEXT000052229271',
                ],
                [
                    'fr' => 'Fiche des prérequis et objectifs (ARS Normandie)',
                    'en' => 'Sheet of the prerequisites and objectives (ARS Normandie)',
                    'url' => 'https://www.normandie.ars.sante.fr/media/143722/download?inline',
                ],
            ],
            'calendar' => [
                'application' => ['2025-09-02', '2025-10-31'],
                'work'        => ['2025-07-16', '2026-11-18'],
                'declaration' => ['2026-01-16', '2026-11-18'],
                'payment'     => ['2026-02-16', '2027-09-15'],
            ],
        ],
    ];

    /** @var array<string, array{fr: string, en: string}> */
    public const GROUPS = [
        'D1.P'  => ['fr' => 'Prérequis du domaine 1', 'en' => 'Domain 1 prerequisites'],
        'D1.O1' => ['fr' => 'Annuaires Active Directory', 'en' => 'Active Directory'],
        'D1.O2' => ['fr' => 'Exposition sur internet', 'en' => 'Internet exposure'],
        'D1.O3' => ['fr' => 'Exercice de crise', 'en' => 'Crisis exercise'],
        'D1.O4' => ['fr' => 'Auto-évaluation', 'en' => 'Self-assessment'],
        'D1.O5' => ['fr' => 'Budget numérique', 'en' => 'Digital budget'],
        'D1.O6' => ['fr' => 'Travail commun du GHT', 'en' => 'Joint work of the hospital group (GHT)'],
        'D2.P'  => ['fr' => 'Prérequis du domaine 2', 'en' => 'Domain 2 prerequisites'],
        'D2.O1' => ['fr' => 'Pilotage, crise et plans', 'en' => 'Steering, crisis and plans'],
        'D2.O2' => ['fr' => 'Règles et plans de sauvegarde', 'en' => 'Backup rules and plans'],
        'D2.O3' => ['fr' => 'Protection des sauvegardes', 'en' => 'Backup protection'],
        'D2.O4' => ['fr' => 'Essais de restauration', 'en' => 'Restore trials'],
    ];

    /**
     * @var array<string, array{fr: string, en: string, evidence_fr: string, evidence_en: string,
     *     target: array{0: string, 1: int, 2: string}|null, measure_fr?: string, measure_en?: string,
     *     group_only?: bool, annex_a: list<string>, nis2: list<string>, modules: list<string>}>
     */
    public const OBJECTIVES = [
        'D1.P1' => [
            'fr' => 'Politique de sécurité, plan d\'action et responsable en place ; audit externe de l\'exposition '
                . 'sur internet déjà fait (socle repris du programme SUN-ES).',
            'en' => 'Security policy, action plan and security officer in place; external audit of the internet '
                . 'exposure already done (baseline taken from the SUN-ES programme).',
            'evidence_fr' => 'Politique, plan d\'action, organigramme avec le RSSI, procédure de remontée des '
                . 'incidents, attestation des rencontres RSSI et direction, attestation de l\'audit. Rien à fournir '
                . 'si la candidature SUN-ES a été validée.',
            'evidence_en' => 'Policy, action plan, organisation chart with the security officer, incident reporting '
                . 'procedure, attestation of the meetings between the security officer and management, audit '
                . 'attestation. Nothing to provide if the SUN-ES application was approved.',
            'target' => ['>=', 90, 'percent'],
            'measure_fr' => 'Part de l\'activité combinée portée par les établissements qui remplissent ce prérequis '
                . '(GHT et établissements privés ; l\'établissement support du GHT doit le remplir).',
            'measure_en' => 'Share of the combined activity held by the facilities that meet this prerequisite '
                . '(hospital groups and private facilities; the lead facility of the group must meet it).',
            'annex_a' => ['A.5.1', 'A.5.2', 'A.5.24', 'A.8.8'],
            'nis2' => ['20.1', '21.2.a', '21.2.b'],
            'modules' => ['policies', 'attack_surface'],
        ],
        'D1.O1.A' => [
            'fr' => 'Faire auditer chaque annuaire Active Directory par le service ADS de l\'ANSSI, tous les deux '
                . 'mois pendant la phase opérationnelle.',
            'en' => 'Have every Active Directory audited by the ADS service of ANSSI, every two months during the '
                . 'operational phase.',
            'evidence_fr' => 'Description de tous les annuaires et de leurs liaisons ; rapports ADS.',
            'evidence_en' => 'Description of all the directories and how they are linked; ADS reports.',
            'target' => ['<=', 60, 'days'],
            'measure_fr' => 'Plus long délai entre deux audits d\'un même annuaire.',
            'measure_en' => 'Longest gap between two audits of the same directory.',
            'annex_a' => ['A.5.15', 'A.5.35', 'A.8.2', 'A.8.8'],
            'nis2' => ['21.2.f', '21.2.i'],
            'modules' => ['ad_audit'],
        ],
        'D1.O1.B' => [
            'fr' => 'Corriger les annuaires jusqu\'au niveau ADS demandé, sur les deux derniers audits.',
            'en' => 'Fix the directories up to the requested ADS level, on the last two audits.',
            'evidence_fr' => 'Les deux derniers rapports ADS de chaque annuaire : le dernier a un mois au plus à la '
                . 'déclaration, le précédent a été fait 45 à 60 jours avant (guide du domaine 1).',
            'evidence_en' => 'The last two ADS reports of every directory: the latest is at most one month old when '
                . 'you declare, the previous one was made 45 to 60 days before (guide of domain 1).',
            'target' => ['>=', 2, 'level'],
            'measure_fr' => 'Niveau ADS (1 à 5) le plus bas des deux derniers audits, tous annuaires compris. Avec '
                . 'plusieurs établissements : l\'établissement support du GHT, et au moins deux établissements '
                . 'portant 66 % de l\'activité combinée. L\'ANSSI conseille le niveau 3.',
            'measure_en' => 'Lowest ADS level (1 to 5) of the last two audits, all directories included. With several '
                . 'facilities: the lead facility of the hospital group, and at least two facilities holding 66% of '
                . 'the combined activity. ANSSI recommends level 3.',
            'annex_a' => ['A.5.15', 'A.5.18', 'A.8.2', 'A.8.9'],
            'nis2' => ['21.2.e', '21.2.i'],
            'modules' => ['ad_audit'],
        ],
        'D1.O2.A' => [
            'fr' => 'Faire auditer tous les noms de domaine et adresses publiques, tous les deux mois pendant la '
                . 'phase opérationnelle.',
            'en' => 'Have all the domain names and public addresses audited, every two months during the operational '
                . 'phase.',
            'evidence_fr' => 'Liste des domaines, liste des adresses IP publiques, rapports d\'audit.',
            'evidence_en' => 'List of the domains, list of the public IP addresses, audit reports.',
            'target' => ['<=', 60, 'days'],
            'measure_fr' => 'Plus long délai entre deux audits faits avec une plateforme d\'audit. Avec le service '
                . 'SILENE de l\'ANSSI, c\'est la date d\'inscription qui compte : laissez la valeur vide.',
            'measure_en' => 'Longest gap between two audits made with an audit platform. With the SILENE service of '
                . 'ANSSI, the registration date is what counts: leave the value empty.',
            'annex_a' => ['A.5.35', 'A.8.8', 'A.8.20'],
            'nis2' => ['21.2.e', '21.2.f'],
            'modules' => ['attack_surface'],
        ],
        'D1.O2.B' => [
            'fr' => 'Ne plus avoir de vulnérabilité critique visible depuis internet sur les deux derniers audits.',
            'en' => 'Have no critical vulnerability left visible from the internet on the last two audits.',
            'evidence_fr' => 'Les deux derniers rapports d\'une plateforme conforme au cahier des charges de l\'Agence '
                . 'du numérique en santé (SILENE ne convient pas ici) : le dernier a un mois au plus à la '
                . 'déclaration, le précédent a été fait 45 à 60 jours avant (guide du domaine 1).',
            'evidence_en' => 'The last two reports of a platform that follows the specifications of the French digital '
                . 'health agency (SILENE does not qualify here): the latest is at most one month old when you '
                . 'declare, the previous one was made 45 to 60 days before (guide of domain 1).',
            'target' => ['<=', 0, 'vulnerabilities'],
            'measure_fr' => 'Vulnérabilités critiques (score CVSS au-dessus de 9) trouvées sur les deux derniers '
                . 'audits.',
            'measure_en' => 'Critical vulnerabilities (CVSS score above 9) found on the last two audits.',
            'annex_a' => ['A.8.8', 'A.8.20', 'A.8.21'],
            'nis2' => ['21.2.e'],
            'modules' => ['attack_surface'],
        ],
        'D1.O3' => [
            'fr' => 'Avoir entraîné la cellule de crise de chaque établissement à une attaque informatique.',
            'en' => 'Have trained the crisis team of every facility for a cyberattack.',
            'evidence_fr' => 'Compte rendu de l\'exercice selon le modèle des kits de l\'Agence, ou attestation du '
                . 'prestataire, de l\'ARS ou du GRADeS. Exercice fait depuis le 1er janvier 2023 (domaine 1) ou 2025 '
                . '(domaine 1 bis).',
            'evidence_en' => 'Exercise report based on the template of the agency kits, or attestation of the '
                . 'provider, the regional health agency (ARS) or the GRADeS. Exercise held since 1 January 2023 '
                . '(domain 1) '
                . 'or 2025 (domain 1 bis).',
            'target' => ['>=', 100, 'percent'],
            'measure_fr' => 'Part des établissements qui ont fait un exercice (entités juridiques dans le public, '
                . 'entités géographiques dans le privé).',
            'measure_en' => 'Share of the facilities that held an exercise (legal entities in the public sector, '
                . 'geographical entities in the private sector).',
            'annex_a' => ['A.5.24', 'A.5.29', 'A.6.3'],
            'nis2' => ['21.2.b', '21.2.c'],
            'modules' => ['exercises'],
        ],
        'D1.O4' => [
            'fr' => 'Remplir l\'observatoire national oSIS : budget numérique et 43 mesures prioritaires.',
            'en' => 'Fill in the national oSIS observatory: digital budget and 43 priority measures.',
            'evidence_fr' => 'Saisie dans oSIS, capture d\'écran possible. Seule la saisie complète est vérifiée, '
                . 'aucun '
                . 'niveau n\'est demandé.',
            'evidence_en' => 'Entry in oSIS, a screenshot may be provided. Only the completeness is checked, no level '
                . 'is requested.',
            'target' => ['>=', 100, 'percent'],
            'measure_fr' => 'Part des établissements dont la saisie est complète.',
            'measure_en' => 'Share of the facilities whose entry is complete.',
            'annex_a' => ['A.5.36'],
            'nis2' => ['21.2.f'],
            'modules' => ['assessment'],
        ],
        'D1.O5' => [
            'fr' => 'Calculer la part du numérique dans le budget et le nombre de postes consacrés à la sécurité.',
            'en' => 'Work out the digital share of the budget and the number of positions dedicated to security.',
            'evidence_fr' => 'Saisie dans oSIS pour chaque entité juridique, capture d\'écran possible. Notez les '
                . 'postes (en équivalent temps plein) dans les notes de la fiche.',
            'evidence_en' => 'Entry in oSIS for every legal entity, a screenshot may be provided. Write the positions '
                . '(full-time equivalents) in the notes of the record.',
            'target' => ['', 0, 'percent'],
            'measure_fr' => 'Dépenses numériques rapportées à toutes les dépenses, sur 2023 (guide du domaine 1). '
                . 'Le texte demande '
                . 'le calcul, sans fixer de seuil.',
            'measure_en' => 'Digital spending divided by the total spending, for 2023 (guide of domain 1). The '
                . 'text asks for the '
                . 'figure and sets no threshold.',
            'annex_a' => ['A.5.4'],
            'nis2' => ['20.1'],
            'modules' => [],
        ],
        'D1.O6.A' => [
            'fr' => 'Piloter le programme au niveau du GHT : un référent, une seule équipe pour les annuaires, une '
                . 'coordination entre DSI et RSSI.',
            'en' => 'Steer the programme at hospital group level: one lead, a single team for the directories, '
                . 'coordination between the IT department and the security officer.',
            'evidence_fr' => 'Composition de l\'équipe projet et schéma du pilotage.',
            'evidence_en' => 'Members of the project team and steering chart.',
            'target' => null,
            'group_only' => true,
            'annex_a' => ['A.5.2', 'A.5.4'],
            'nis2' => ['20.1'],
            'modules' => ['ad_audit'],
        ],
        'D1.O6.B' => [
            'fr' => 'Écrire et faire valider par le GHT la trajectoire de rapprochement des annuaires (la trajectoire '
                . 'est demandée, pas sa réalisation).',
            'en' => 'Write the path towards joined-up directories and have the hospital group approve it (the path is '
                . 'requested, not its completion).',
            'evidence_fr' => 'Document validé par le comité stratégique, avec un planning sur 18 mois au plus après '
                . 'l\'appel à financement, l\'organisation et le budget.',
            'evidence_en' => 'Document approved by the strategic committee, with a schedule within 18 months '
                . 'after the call for funding, the organisation and the budget.',
            'target' => null,
            'group_only' => true,
            'annex_a' => ['A.5.2', 'A.5.15'],
            'nis2' => ['20.1', '21.2.i'],
            'modules' => ['ad_audit'],
        ],
        'D2.P1' => [
            'fr' => 'Politique de sécurité (PSSI) écrite, relue récemment et signée par la direction.',
            'en' => 'Written security policy (PSSI), recently reviewed and signed by management.',
            'evidence_fr' => 'Politique signée. Sans politique unique, une par établissement, chacune signée.',
            'evidence_en' => 'Signed policy. Without a single policy, one per facility, each of them signed.',
            'target' => ['<=', 36, 'months'],
            'measure_fr' => 'Ancienneté de la dernière relecture au 16 juillet 2025 (publication de l\'arrêté) ; 0 si '
                . 'elle a été faite depuis, avant la candidature.',
            'measure_en' => 'Age of the last review on 16 July 2025 (publication of the order); 0 if it was made '
                . 'since, before the application.',
            'annex_a' => ['A.5.1'],
            'nis2' => ['21.2.a'],
            'modules' => ['policies'],
        ],
        'D2.P2' => [
            'fr' => 'Équipe et pilotage prévus pour construire le plan de continuité et de reprise, puis le tenir '
                . 'à jour.',
            'en' => 'Team and steering planned to build the continuity and recovery plan, then keep it up to date.',
            'evidence_fr' => 'Document présentant l\'équipe projet et son pilotage. Nommer un responsable de la '
                . 'continuité est conseillé, pas exigé ici.',
            'evidence_en' => 'Document presenting the project team and its steering. Naming a continuity manager is '
                . 'advised, not required here.',
            'target' => null,
            'annex_a' => ['A.5.2', 'A.5.29'],
            'nis2' => ['20.1', '21.2.c'],
            'modules' => ['continuity'],
        ],
        'D2.O1.A' => [
            'fr' => 'Pilotage durable de la continuité et de la reprise, avec un comité et des réunions régulières.',
            'en' => 'Lasting steering of continuity and recovery, with a committee and regular meetings.',
            'evidence_fr' => 'Schéma de gouvernance signé par la direction et compte rendu de l\'instance qui l\'a '
                . 'validé.',
            'evidence_en' => 'Governance document signed by management and minutes of the body that approved it.',
            'target' => null,
            'annex_a' => ['A.5.2', 'A.5.4', 'A.5.29'],
            'nis2' => ['20.1', '21.2.c'],
            'modules' => ['continuity'],
        ],
        'D2.O1.B' => [
            'fr' => 'Risques numériques prévus dans le plan blanc ; procédures de crise et de signalement écrites.',
            'en' => 'Digital risks covered by the hospital emergency plan (plan blanc); crisis and reporting '
                . 'procedures written.',
            'evidence_fr' => 'Plan blanc ou extrait montrant la cellule de crise, et procédure de signalement.',
            'evidence_en' => 'Emergency plan or extract showing the crisis team, and reporting procedure.',
            'target' => null,
            'annex_a' => ['A.5.24', 'A.5.26', 'A.6.8'],
            'nis2' => ['21.2.b', '21.2.c', '23.4.a'],
            'modules' => ['exercises'],
        ],
        'D2.O1.C' => [
            'fr' => 'Bilans d\'impact et plans de continuité et de reprise pour un service de soins, le plateau '
                . 'technique et le processus administratif le plus critique.',
            'en' => 'Impact analyses and continuity and recovery plans for a care unit, the technical facilities and '
                . 'the most critical administrative process.',
            'evidence_fr' => 'Un bilan d\'impact par périmètre (ou le motif de son absence), la liste des activités '
                . 'critiques et leurs plans.',
            'evidence_en' => 'One impact analysis per scope (or the reason why it is missing), the list of the '
                . 'critical '
                . 'activities and their plans.',
            'target' => ['>=', 66, 'percent'],
            'measure_fr' => 'Avec plusieurs établissements : part de l\'activité combinée portée par ceux qui ont '
                . 'leurs '
                . 'bilans d\'impact et leurs plans. Avec un seul établissement, laissez la valeur vide.',
            'measure_en' => 'With several facilities: share of the combined activity held by those that have their '
                . 'impact analyses and plans. With a single facility, leave the value empty.',
            'annex_a' => ['A.5.29', 'A.5.30'],
            'nis2' => ['21.2.c'],
            'modules' => ['continuity', 'processes'],
        ],
        'D2.O1.D' => [
            'fr' => 'Essayer sur le terrain au moins un plan de continuité, et programmer les exercices suivants.',
            'en' => 'Try out at least one continuity plan in the field, and schedule the next exercises.',
            'evidence_fr' => 'Plan utilisé, scénario, retour d\'expérience avec son plan d\'amélioration.',
            'evidence_en' => 'Plan used, scenario, lessons learned with their improvement plan.',
            'target' => ['>=', 66, 'percent'],
            'measure_fr' => 'Avec plusieurs établissements : part de l\'activité combinée portée par ceux qui ont fait '
                . 'l\'essai. Avec un seul établissement, laissez la valeur vide.',
            'measure_en' => 'With several facilities: share of the combined activity held by those that did the trial. '
                . 'With a single facility, leave the value empty.',
            'annex_a' => ['A.5.29', 'A.5.30'],
            'nis2' => ['21.2.c', '21.2.f'],
            'modules' => ['exercises', 'continuity'],
        ],
        'D2.O2.A' => [
            'fr' => 'Politique de sauvegarde et de restauration validée et à jour, valable aussi pour les prestataires '
                . 'et les logiciels en ligne.',
            'en' => 'Backup and restore policy approved and up to date, which also applies to providers and online '
                . 'software.',
            'evidence_fr' => 'Politique (données, priorités, fréquence, conservation, rôles, protection) ; contrat et '
                . 'plan d\'assurance sécurité du prestataire s\'il y en a un ; planning d\'harmonisation sur 18 mois '
                . 'pour les systèmes partagés.',
            'evidence_en' => 'Policy (data, priorities, frequency, retention, roles, protection); contract and '
                . 'security '
                . 'assurance plan of the provider if there is one; 18-month harmonisation schedule for shared systems.',
            'target' => ['<=', 36, 'months'],
            'measure_fr' => 'Ancienneté de la dernière mise à jour au 16 juillet 2025 (publication de l\'arrêté) ; '
                . '0 si '
                . 'elle a été faite depuis.',
            'measure_en' => 'Age of the last update on 16 July 2025 (publication of the order); 0 if it was made '
                . 'since.',
            'annex_a' => ['A.5.1', 'A.5.20', 'A.8.13'],
            'nis2' => ['21.2.a', '21.2.c', '21.2.d'],
            'modules' => ['policies', 'backups'],
        ],
        'D2.O2.B' => [
            'fr' => 'Plan de sauvegarde de chaque système critique, avec la façon de le tenir à jour.',
            'en' => 'Backup plan for every critical system, with the way to keep it up to date.',
            'evidence_fr' => 'Plans à jour (matériels, supports, type, fréquence, conservation, que faire en cas '
                . 'd\'échec) ; calendrier des essais ou engagements du prestataire.',
            'evidence_en' => 'Up-to-date plans (hardware, media, type, frequency, retention, what to do on failure); '
                . 'test schedule or commitments of the provider.',
            'target' => null,
            'annex_a' => ['A.5.37', 'A.8.13'],
            'nis2' => ['21.2.c'],
            'modules' => ['backups'],
        ],
        'D2.O3.A' => [
            'fr' => 'Comptes propres aux sauvegardes, séparés de l\'annuaire général, avec des droits réduits et une '
                . 'double authentification si l\'outil la permet.',
            'en' => 'Accounts specific to backups, separate from the general directory, with reduced rights and '
                . 'two-factor authentication if the tool allows it.',
            'evidence_fr' => 'Rôles de l\'opérateur et de l\'administrateur, gestion des accès, preuve de la double '
                . 'authentification ou raison de son absence.',
            'evidence_en' => 'Roles of the operator and the administrator, access management, proof of two-factor '
                . 'authentication or reason why it is missing.',
            'target' => ['>=', 3, 'level'],
            'measure_fr' => 'Seulement si un annuaire Active Directory est réservé aux sauvegardes : son niveau ADS (1 '
                . 'à 5), mesuré dans les 60 jours avant la déclaration. Sinon, laissez la valeur vide.',
            'measure_en' => 'Only if an Active Directory is dedicated to backups: its ADS level (1 to 5), measured '
                . 'within the 60 days before the declaration. Otherwise, leave the value empty.',
            'annex_a' => ['A.5.15', 'A.8.2', 'A.8.5', 'A.8.13'],
            'nis2' => ['21.2.c', '21.2.i', '21.2.j'],
            'modules' => ['backups', 'ad_audit'],
        ],
        'D2.O3.B' => [
            'fr' => 'Sauvegardes isolées du reste du réseau, ou trajectoire pour y arriver, et moyen de les couper en '
                . 'urgence.',
            'en' => 'Backups isolated from the rest of the network, or a path to get there, and a way to cut them off '
                . 'in an emergency.',
            'evidence_fr' => 'Schéma d\'architecture avec les flux, planning si la cible n\'est pas atteinte, '
                . 'procédure '
                . 'd\'isolement ou d\'arrêt.',
            'evidence_en' => 'Architecture diagram with the flows, schedule if the target is not reached, isolation or '
                . 'shutdown procedure.',
            'target' => ['<', 36, 'months'],
            'measure_fr' => 'Délai prévu pour atteindre le schéma cible ; 0 si c\'est déjà fait.',
            'measure_en' => 'Planned time to reach the target architecture; 0 if it is already done.',
            'annex_a' => ['A.8.13', 'A.8.20', 'A.8.22'],
            'nis2' => ['21.2.c', '21.2.e'],
            'modules' => ['backups'],
        ],
        'D2.O3.C' => [
            'fr' => 'Trajectoire et jalons vers la règle 3-2-1, avec une copie non modifiable hors ligne ou hors site.',
            'en' => 'Path and milestones towards the 3-2-1 rule, with a copy that cannot be altered, offline or '
                . 'off site.',
            'evidence_fr' => 'Schéma d\'architecture actuel et, si besoin, schéma cible avec ses jalons ; contrat et '
                . 'plan d\'assurance sécurité de l\'hébergeur s\'il y en a un.',
            'evidence_en' => 'Current architecture diagram and, if needed, target diagram with its milestones; '
                . 'contract '
                . 'and security assurance plan of the hosting provider if there is one.',
            'target' => null,
            'annex_a' => ['A.8.13', 'A.8.14'],
            'nis2' => ['21.2.c'],
            'modules' => ['backups'],
        ],
        'D2.O3.D' => [
            'fr' => 'Suivi des sauvegardes, avec la marche à suivre en cas d\'échec (alertes centralisées dans un '
                . 'GHT).',
            'en' => 'Backup monitoring, with what to do on failure (centralised alerts in a hospital group).',
            'evidence_fr' => 'Exemples d\'états de sauvegarde, procédure de traitement des alertes, contrôle par '
                . 'le GHT.',
            'evidence_en' => 'Samples of backup reports, alert handling procedure, control by the hospital group.',
            'target' => null,
            'annex_a' => ['A.8.13', 'A.8.16'],
            'nis2' => ['21.2.c'],
            'modules' => ['backups'],
        ],
        'D2.O4' => [
            'fr' => 'Restaurer pour de vrai une machine virtuelle ou une base de données d\'une activité critique, et '
                . 'désigner un correspondant métier par application critique.',
            'en' => 'Actually restore a virtual machine or a database of a critical activity, and name a business '
                . 'contact for every critical application.',
            'evidence_fr' => 'Périmètre des essais, cahier de tests (démarrage de la machine ou requête simple), liste '
                . 'des correspondants par fonction.',
            'evidence_en' => 'Scope of the trials, test log (machine start or simple query), list of the contacts by '
                . 'function.',
            'target' => ['>=', 1, 'trials'],
            'measure_fr' => 'Essais de sauvegarde et de restauration réussis pendant la phase opérationnelle.',
            'measure_en' => 'Successful backup and restore trials during the operational phase.',
            'annex_a' => ['A.5.30', 'A.8.13'],
            'nis2' => ['21.2.c', '21.2.f'],
            'modules' => ['backups', 'exercises'],
        ],
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::OBJECTIVES);
    }

    /**
     * Objectifs d'un domaine ; les domaines 1 et 1 bis ont les mêmes.
     *
     * @return list<string>
     */
    public static function codesOf(string $domain): array
    {
        $prefix = self::DOMAINS[$domain]['objectives'] ?? null;

        return $prefix === null ? [] : array_values(array_filter(
            self::codes(),
            static fn (string $code): bool => str_starts_with($code, $prefix . '.')
        ));
    }

    public static function domainTitle(string $domain): string
    {
        return CatalogLanguage::pick(self::DOMAINS[$domain] ?? []);
    }

    public static function isKnown(string $code): bool
    {
        return isset(self::OBJECTIVES[$code]);
    }

    /** Groupe de l'objectif : « D1.P » pour « D1.P1 », « D1.O1 » pour « D1.O1.A ». */
    public static function groupOf(string $code): string
    {
        return preg_match('/^(D\d+\.(?:P|O\d+))/', $code, $matches) === 1 ? $matches[1] : '';
    }

    public static function groupTitle(string $group): string
    {
        return CatalogLanguage::pick(self::GROUPS[$group] ?? []);
    }

    /** Texte d'un objectif dans la langue de l'utilisateur : intitulé, `evidence_` ou `measure_`. */
    public static function text(string $code, string $prefix = ''): string
    {
        return CatalogLanguage::pick(self::OBJECTIVES[$code] ?? [], $prefix);
    }

    /**
     * Valeur demandée ; null quand le texte n'en donne pas.
     *
     * @return array{0: string, 1: int, 2: string}|null
     */
    public static function target(string $code): ?array
    {
        return self::OBJECTIVES[$code]['target'] ?? null;
    }

    /** Objectif demandé aux seuls groupements hospitaliers de territoire. */
    public static function isGroupOnly(string $code): bool
    {
        return self::OBJECTIVES[$code]['group_only'] ?? false;
    }

    /** @return list<string> */
    public static function annexAFor(string $code): array
    {
        return self::OBJECTIVES[$code]['annex_a'] ?? [];
    }

    /** @return list<string> */
    public static function modulesFor(string $code): array
    {
        return self::OBJECTIVES[$code]['modules'] ?? [];
    }

    /**
     * Objectifs reliés à une mesure de l'Annexe A d'ISO 27001.
     *
     * @return list<string>
     */
    public static function objectivesForControl(string $annexACode): array
    {
        return array_keys(array_filter(
            self::OBJECTIVES,
            static fn (array $objective): bool => in_array($annexACode, $objective['annex_a'], true)
        ));
    }

    /**
     * Exigences proches des autres référentiels : NIS2 (choisies ici), ReCyF par NIS2, HDS par l'Annexe A.
     *
     * @return array<string, list<string>> clé du référentiel => références
     */
    public static function relatedFor(string $code): array
    {
        $nis2 = self::OBJECTIVES[$code]['nis2'] ?? [];
        $recyf = array_filter(
            RecyfCatalogDefaults::OBJECTIVES,
            static fn (array $objective): bool => array_intersect($nis2, $objective['nis2']) !== []
        );
        $hds = array_map(
            static fn (string $control): array => HdsCatalogDefaults::requirementsForControl($control),
            self::annexAFor($code)
        );

        return [
            FrameworkSelection::NIS2  => array_values(array_intersect(
                array_map('strval', array_keys(Nis2CatalogDefaults::REQUIREMENTS)),
                $nis2
            )),
            FrameworkSelection::RECYF => array_map('strval', array_keys($recyf)),
            FrameworkSelection::HDS   => array_values(array_unique(array_merge(...$hds))),
        ];
    }
}
