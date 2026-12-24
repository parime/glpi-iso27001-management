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
 * Issue #1810 : ISO/IEC 20000-1:2018, système de management des services IT (SMS). Structure de haut
 * niveau commune aux normes de système de management (articles 4 à 10) ; l'essentiel du métier est à
 * l'article 8 (fonctionnement du SMS), regroupé ici par processus (8.1 à 8.7).
 *
 * Droits : document protégé (© ISO/IEC 2018, reproduction interdite sans licence). Seuls les numéros
 * d'articles sont repris ; leur objet est résumé avec les mots de ce projet, jamais le texte ni les
 * intitulés de la norme. Numéros vérifiés sur le sommaire public de l'aperçu de la norme
 * (https://standards.iteh.ai/catalog/standards/iso/903ab242-c4e0-41ca-b2fb-a5cbac49ea20/iso-iec-20000-1-2018)
 * et la page ISO (SOURCE_URL).
 *
 * La correspondance `annex_a` avec ISO/IEC 27001:2022 est indicative, établie par ce projet, et
 * limitée aux rapprochements évidents (même objet des deux côtés) ; un article sans rapprochement
 * évident n'en a pas. `evidence` : indicateurs calculés sur les données ITIL de GLPI
 * (Iso20000GlpiEvidence::INDICATORS).
 *
 * Mention affichée sous la carte ISO/IEC 20000-1 de templates/referentiels.html.twig.
 */
final class Iso20000CatalogDefaults
{
    public const SOURCE_URL = 'https://www.iso.org/standard/70636.html';

    /**
     * @var array<int|string, array{fr: string, en: string}> Article, ou processus de l'article 8 => thème
     * (mots de ce projet) ; « 4 » à « 10 » sont des clés entières en PHP.
     */
    public const GROUPS = [
        '4'   => ['fr' => 'Contexte et périmètre du système', 'en' => 'Context and scope of the system'],
        '5'   => ['fr' => 'Engagement de la direction', 'en' => 'Management commitment'],
        '6'   => ['fr' => 'Risques, objectifs et plan du système', 'en' => 'Risks, objectives and system plan'],
        '7'   => ['fr' => 'Moyens, compétences et documents', 'en' => 'Resources, skills and documents'],
        '8.1' => ['fr' => 'Pilotage des activités', 'en' => 'Steering the activities'],
        '8.2' => ['fr' => 'Portefeuille des services', 'en' => 'Service portfolio'],
        '8.3' => ['fr' => 'Relations et engagements', 'en' => 'Relationships and commitments'],
        '8.4' => ['fr' => 'Offre et demande', 'en' => 'Supply and demand'],
        '8.5' => ['fr' => 'Conception, changements et mises en production', 'en' => 'Design, changes and releases'],
        '8.6' => ['fr' => 'Résolution et réalisation', 'en' => 'Resolution and fulfilment'],
        '8.7' => ['fr' => 'Assurance des services', 'en' => 'Service assurance'],
        '9'   => ['fr' => 'Mesure, audit et revue', 'en' => 'Measurement, audit and review'],
        '10'  => ['fr' => 'Amélioration', 'en' => 'Improvement'],
    ];

    /** Modules du plugin qu'une exigence peut citer (liens résolus par front/referentiels.php). */
    public const MODULES = [
        'risks', 'audits', 'reviews', 'incidents', 'suppliers', 'nonconformities', 'policies', 'trainings',
        'exercises', 'businessprocesses',
    ];

    /**
     * Article => groupe, objet résumé par ce projet (fr, en), mesures de l'Annexe A ISO 27001
     * concernées, modules du plugin qui y répondent et indicateurs GLPI qui en apportent la preuve.
     *
     * @var array<string, array{group: string, fr: string, en: string, annex_a: list<string>,
     *     modules: list<string>, evidence: list<string>}>
     */
    public const REQUIREMENTS = [
        '4.1' => [
            'group' => '4', 'annex_a' => [], 'modules' => ['risks'], 'evidence' => [],
            'fr'    => 'Connaître l\'organisation, ses services et les enjeux qui pèsent sur leur fourniture.',
            'en'    => 'Know the organisation, its services and the issues that weigh on their delivery.',
        ],
        '4.2' => [
            'group' => '4', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Recenser les attentes des clients et des autres parties intéressées envers les services.',
            'en'    => 'List the expectations of customers and other interested parties towards the services.',
        ],
        '4.3' => [
            'group' => '4', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Fixer le périmètre du système : services couverts, sites et organisations concernés.',
            'en'    => 'Set the scope of the system: services covered, sites and organisations concerned.',
        ],
        '4.4' => [
            'group' => '4', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Mettre en place le système de management des services et le faire vivre.',
            'en'    => 'Set up the service management system and keep it alive.',
        ],
        '5.1' => [
            'group' => '5', 'annex_a' => [], 'modules' => ['reviews'], 'evidence' => [],
            'fr'    => 'Une direction qui porte le système, y consacre des moyens et en suit les résultats.',
            'en'    => 'Management that backs the system, gives it resources and follows its results.',
        ],
        '5.2' => [
            'group' => '5', 'annex_a' => ['A.5.1'], 'modules' => ['policies'], 'evidence' => [],
            'fr'    => 'Une politique de gestion des services approuvée par la direction et communiquée.',
            'en'    => 'A service management policy approved by management and communicated.',
        ],
        '5.3' => [
            'group' => '5', 'annex_a' => ['A.5.2'], 'modules' => [], 'evidence' => [],
            'fr'    => 'Des rôles et responsabilités attribués pour chaque service et chaque processus.',
            'en'    => 'Roles and responsibilities assigned for each service and each process.',
        ],
        '6.1' => [
            'group' => '6', 'annex_a' => [], 'modules' => ['risks'], 'evidence' => [],
            'fr'    => 'Apprécier les risques et les opportunités qui touchent le système et les services.',
            'en'    => 'Assess the risks and opportunities that affect the system and the services.',
        ],
        '6.2' => [
            'group' => '6', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Des objectifs de gestion des services mesurables et un plan pour les atteindre.',
            'en'    => 'Measurable service management objectives and a plan to reach them.',
        ],
        '6.3' => [
            'group' => '6', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Un plan du système : services, processus, interfaces, moyens et calendrier.',
            'en'    => 'A system plan: services, processes, interfaces, resources and schedule.',
        ],
        '7.1' => [
            'group' => '7', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Des moyens humains, techniques et financiers suffisants pour le système.',
            'en'    => 'Sufficient human, technical and financial resources for the system.',
        ],
        '7.2' => [
            'group' => '7', 'annex_a' => [], 'modules' => ['trainings'], 'evidence' => [],
            'fr'    => 'Des personnes compétentes pour leur rôle dans les services, formées si besoin.',
            'en'    => 'People competent for their role in the services, trained when needed.',
        ],
        '7.3' => [
            'group' => '7', 'annex_a' => ['A.6.3'], 'modules' => ['trainings'], 'evidence' => [],
            'fr'    => 'Des personnes sensibilisées à la politique et à leur contribution aux services.',
            'en'    => 'People aware of the policy and of their contribution to the services.',
        ],
        '7.4' => [
            'group' => '7', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Savoir quoi communiquer, à qui, quand et comment, en interne comme aux clients.',
            'en'    => 'Know what to communicate, to whom, when and how, internally and to customers.',
        ],
        '7.5' => [
            'group' => '7', 'annex_a' => ['A.5.37'], 'modules' => ['policies'], 'evidence' => [],
            'fr'    => 'Des documents du système tenus à jour, approuvés et protégés.',
            'en'    => 'System documents kept up to date, approved and protected.',
        ],
        '7.6' => [
            'group' => '7', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Conserver et partager les connaissances utiles à la fourniture des services.',
            'en'    => 'Keep and share the knowledge needed to deliver the services.',
        ],
        '8.1' => [
            'group' => '8.1', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Planifier et maîtriser les activités de fourniture des services, y compris celles '
                . 'confiées à d\'autres.',
            'en'    => 'Plan and control the service delivery activities, including those entrusted to others.',
        ],
        '8.2.1' => [
            'group' => '8.2', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Fournir les services comme prévu et en garder la trace.',
            'en'    => 'Deliver the services as planned and keep a record of it.',
        ],
        '8.2.2' => [
            'group' => '8.2', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Planifier les services : besoins, dépendances et priorités.',
            'en'    => 'Plan the services: needs, dependencies and priorities.',
        ],
        '8.2.3' => [
            'group' => '8.2', 'annex_a' => ['A.5.19'], 'modules' => ['suppliers'], 'evidence' => [],
            'fr'    => 'Encadrer les autres parties (fournisseurs, équipes internes) qui interviennent sur les '
                . 'services.',
            'en'    => 'Govern the other parties (suppliers, internal teams) that take part in the services.',
        ],
        '8.2.4' => [
            'group' => '8.2', 'annex_a' => [], 'modules' => [], 'evidence' => ['catalogue'],
            'fr'    => 'Tenir à jour la liste des services proposés et de ce qui les relie.',
            'en'    => 'Keep the list of the services offered, and what links them, up to date.',
        ],
        '8.2.5' => [
            'group' => '8.2', 'annex_a' => ['A.5.9'], 'modules' => [], 'evidence' => ['assets'],
            'fr'    => 'Recenser et suivre les actifs qui servent à fournir les services.',
            'en'    => 'List and follow the assets used to deliver the services.',
        ],
        '8.2.6' => [
            'group' => '8.2', 'annex_a' => ['A.8.9'], 'modules' => [], 'evidence' => ['configuration'],
            'fr'    => 'Décrire les éléments de configuration et leurs liens, et garder cette description exacte.',
            'en'    => 'Describe the configuration items and their links, and keep this description accurate.',
        ],
        '8.3.1' => [
            'group' => '8.3', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Organiser les relations avec les clients, les utilisateurs et les fournisseurs.',
            'en'    => 'Organise the relationships with customers, users and suppliers.',
        ],
        '8.3.2' => [
            'group' => '8.3', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Suivre la satisfaction des clients, leurs réclamations et l\'évolution de leurs besoins.',
            'en'    => 'Follow customer satisfaction, complaints and changing needs.',
        ],
        '8.3.3' => [
            'group' => '8.3', 'annex_a' => [], 'modules' => [], 'evidence' => ['service_levels'],
            'fr'    => 'Convenir des niveaux de service avec les clients, les mesurer et en rendre compte.',
            'en'    => 'Agree service levels with customers, measure them and report on them.',
        ],
        '8.3.4' => [
            'group' => '8.3', 'annex_a' => ['A.5.19', 'A.5.20', 'A.5.22'], 'modules' => ['suppliers'],
            'evidence' => [],
            'fr'    => 'Lier les fournisseurs par des engagements cohérents avec les niveaux de service et '
                . 'suivre leurs performances.',
            'en'    => 'Bind suppliers with commitments consistent with the service levels and follow their '
                . 'performance.',
        ],
        '8.4.1' => [
            'group' => '8.4', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Prévoir et suivre le coût des services.',
            'en'    => 'Forecast and follow the cost of the services.',
        ],
        '8.4.2' => [
            'group' => '8.4', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Anticiper la demande de services et ses variations.',
            'en'    => 'Anticipate the demand for services and its variations.',
        ],
        '8.4.3' => [
            'group' => '8.4', 'annex_a' => ['A.8.6'], 'modules' => [], 'evidence' => [],
            'fr'    => 'Prévoir les capacités humaines, techniques et financières qui tiennent les niveaux de '
                . 'service.',
            'en'    => 'Plan the human, technical and financial capacity that keeps the service levels.',
        ],
        '8.5.1' => [
            'group' => '8.5', 'annex_a' => ['A.8.32'], 'modules' => [], 'evidence' => ['changes'],
            'fr'    => 'Évaluer, approuver et suivre chaque changement avant sa réalisation.',
            'en'    => 'Assess, approve and follow each change before it is carried out.',
        ],
        '8.5.2' => [
            'group' => '8.5', 'annex_a' => ['A.5.8'], 'modules' => [], 'evidence' => [],
            'fr'    => 'Concevoir les services nouveaux ou modifiés et vérifier qu\'ils répondent aux besoins '
                . 'avant leur mise en service.',
            'en'    => 'Design new or changed services and check that they meet the needs before going live.',
        ],
        '8.5.3' => [
            'group' => '8.5', 'annex_a' => ['A.8.32'], 'modules' => [], 'evidence' => ['releases'],
            'fr'    => 'Planifier, tester et déployer les mises en production, avec un moyen de revenir en '
                . 'arrière.',
            'en'    => 'Plan, test and deploy releases, with a way to roll back.',
        ],
        '8.6.1' => [
            'group' => '8.6', 'annex_a' => ['A.5.26'], 'modules' => ['incidents'], 'evidence' => ['incidents'],
            'fr'    => 'Enregistrer, classer, traiter et clore les incidents dans les délais convenus.',
            'en'    => 'Record, classify, handle and close incidents within the agreed time.',
        ],
        '8.6.2' => [
            'group' => '8.6', 'annex_a' => [], 'modules' => [], 'evidence' => ['requests'],
            'fr'    => 'Enregistrer et satisfaire les demandes de service dans les délais convenus.',
            'en'    => 'Record and fulfil service requests within the agreed time.',
        ],
        '8.6.3' => [
            'group' => '8.6', 'annex_a' => ['A.5.27'], 'modules' => [], 'evidence' => ['problems'],
            'fr'    => 'Rechercher la cause des incidents récurrents ou graves et suivre les erreurs connues.',
            'en'    => 'Find the cause of recurring or serious incidents and follow the known errors.',
        ],
        '8.7.1' => [
            'group' => '8.7', 'annex_a' => ['A.8.14'], 'modules' => [], 'evidence' => [],
            'fr'    => 'Fixer des objectifs de disponibilité des services, les mesurer et réagir aux écarts.',
            'en'    => 'Set service availability targets, measure them and act on the gaps.',
        ],
        '8.7.2' => [
            'group' => '8.7', 'annex_a' => ['A.5.29', 'A.5.30'], 'modules' => ['businessprocesses', 'exercises'],
            'evidence' => [],
            'fr'    => 'Préparer et exercer la continuité des services en cas d\'interruption majeure.',
            'en'    => 'Prepare and exercise service continuity in case of a major disruption.',
        ],
        '8.7.3' => [
            'group' => '8.7', 'annex_a' => ['A.5.1', 'A.5.24'], 'modules' => ['risks', 'incidents', 'policies'],
            'evidence' => [],
            'fr'    => 'Protéger l\'information des services : politique, risques, mesures et incidents de '
                . 'sécurité.',
            'en'    => 'Protect the information of the services: policy, risks, controls and security incidents.',
        ],
        '9.1' => [
            'group' => '9', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Mesurer et analyser la performance du système et des services.',
            'en'    => 'Measure and analyse the performance of the system and of the services.',
        ],
        '9.2' => [
            'group' => '9', 'annex_a' => ['A.5.35'], 'modules' => ['audits'], 'evidence' => [],
            'fr'    => 'Auditer le système de gestion des services à intervalles planifiés.',
            'en'    => 'Audit the service management system at planned intervals.',
        ],
        '9.3' => [
            'group' => '9', 'annex_a' => [], 'modules' => ['reviews'], 'evidence' => [],
            'fr'    => 'Revue de direction : performance des services, audits, écarts et évolutions décidées.',
            'en'    => 'Management review: service performance, audits, gaps and decided changes.',
        ],
        '9.4' => [
            'group' => '9', 'annex_a' => [], 'modules' => [], 'evidence' => [],
            'fr'    => 'Rendre compte régulièrement de la performance des services aux parties intéressées.',
            'en'    => 'Report regularly on service performance to the interested parties.',
        ],
        '10.1' => [
            'group' => '10', 'annex_a' => [], 'modules' => ['nonconformities'], 'evidence' => [],
            'fr'    => 'Traiter les écarts et leurs causes par des actions correctives.',
            'en'    => 'Handle nonconformities and their causes with corrective actions.',
        ],
        '10.2' => [
            'group' => '10', 'annex_a' => [], 'modules' => ['nonconformities'], 'evidence' => [],
            'fr'    => 'Améliorer en continu le système et les services.',
            'en'    => 'Continually improve the system and the services.',
        ],
    ];

    /**
     * Articles ISO/IEC 20000-1 reliés à une mesure de l'Annexe A ISO 27001.
     *
     * @return list<string>
     */
    public static function requirementsForControl(string $annexACode): array
    {
        $codes = [];
        foreach (self::REQUIREMENTS as $code => $requirement) {
            if (in_array($annexACode, $requirement['annex_a'], true)) {
                $codes[] = (string) $code;
            }
        }

        return $codes;
    }

    /**
     * Articles qui citent l'indicateur GLPI $indicator, dans l'ordre du catalogue.
     *
     * @return list<string>
     */
    public static function requirementsForIndicator(string $indicator): array
    {
        $codes = [];
        foreach (self::REQUIREMENTS as $code => $requirement) {
            if (in_array($indicator, $requirement['evidence'], true)) {
                $codes[] = (string) $code;
            }
        }

        return $codes;
    }
}
