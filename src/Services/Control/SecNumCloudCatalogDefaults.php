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
 * Issue #1813 : référentiel SecNumCloud de l'ANSSI, « Prestataires de services d'informatique en
 * nuage (SecNumCloud), référentiel d'exigences », version 3.2 du 8 mars 2022 (diffusion publique),
 * version en vigueur au 24/12/2026 ; un arrêté du 12 août 2026 l'a approuvé pour les services cloud
 * de l'État (NOR PRMD2617964A, cité par la presse spécialisée, texte non relu par ce projet).
 *
 * Droits : document public de l'ANSSI sans mention de licence (aucune Licence Ouverte relevée sur le
 * document). Seuls les numéros de chapitre et de section sont repris ; chaque exigence est résumée
 * avec les mots de ce projet, les lettres a), b)... citées sont celles du document. Seul le
 * référentiel publié par l'ANSSI fait foi.
 *
 * Deux perspectives (réglage SecNumCloudConfig) :
 * - prestataire : les sections 5.1 à 19.6, toutes les exigences ;
 * - client : CUSTOMER_CHECKS, ce qu'un client vérifie chez son prestataire qualifié, chaque point
 *   justifié par les lettres du texte qui le fondent (`basis`) : avertissements du chapitre 3.3,
 *   clauses de la convention de service (19.1), localisation (19.2), fin de contrat (19.4),
 *   protection vis-à-vis du droit extra-européen (19.6), informations dues au client (5.3, 12.2,
 *   12.6, 15.1, 16.2...) et recommandations de l'annexe 2 aux commanditaires (codes « A2.x »).
 *
 * Correspondance `annex_a` : le référentiel « reprend la structure de l'annexe A » d'ISO/IEC
 * 27001:2013 (§ 1.1.1) ; ses chapitres 5 à 18 suivent donc les domaines A.5 à A.18 de 2013. Les
 * mesures d'ISO/IEC 27001:2022 citées ici sont une correspondance indicative établie par ce projet à
 * partir de cette structure. `extra_eu` repère les exigences de protection vis-à-vis du droit
 * extra-européen, ce qui distingue SecNumCloud d'ISO 27001.
 */
final class SecNumCloudCatalogDefaults
{
    public const SOURCE_URL = 'https://cyber.gouv.fr/sites/default/files/document/'
        . 'secnumcloud-referentiel-exigences-v3.2.pdf';

    public const VERSION = '3.2';

    public const PERSPECTIVE_PROVIDER = 'provider';
    public const PERSPECTIVE_CUSTOMER = 'customer';
    public const PERSPECTIVES = [self::PERSPECTIVE_PROVIDER, self::PERSPECTIVE_CUSTOMER];

    /**
     * @var array<int|string, array{fr: string, en: string}> Chapitre du référentiel => intitulé résumé
     *     (clés numériques, donc int en PHP).
     */
    public const CHAPTERS = [
        '5' => [
            'fr' => 'Politiques de sécurité et gestion du risque',
            'en' => 'Security policies and risk management',
        ],
        '6'  => ['fr' => 'Organisation de la sécurité', 'en' => 'Organisation of security'],
        '7'  => ['fr' => 'Sécurité des ressources humaines', 'en' => 'Human resources security'],
        '8'  => ['fr' => 'Gestion des actifs', 'en' => 'Asset management'],
        '9'  => ['fr' => 'Contrôle d’accès et identités', 'en' => 'Access control and identities'],
        '10' => ['fr' => 'Cryptologie', 'en' => 'Cryptography'],
        '11' => ['fr' => 'Sécurité physique et environnementale', 'en' => 'Physical and environmental security'],
        '12' => ['fr' => 'Sécurité de l’exploitation', 'en' => 'Operations security'],
        '13' => ['fr' => 'Sécurité des communications', 'en' => 'Communications security'],
        '14' => [
            'fr' => 'Acquisition, développement et maintenance',
            'en' => 'Acquisition, development and maintenance',
        ],
        '15' => ['fr' => 'Relations avec les tiers', 'en' => 'Third-party relationships'],
        '16' => ['fr' => 'Gestion des incidents de sécurité', 'en' => 'Security incident management'],
        '17' => ['fr' => 'Continuité d’activité', 'en' => 'Business continuity'],
        '18' => ['fr' => 'Conformité', 'en' => 'Compliance'],
        '19' => ['fr' => 'Exigences supplémentaires', 'en' => 'Additional requirements'],
    ];

    /**
     * @var array<string, array{fr: string, en: string}> Regroupements de la perspective client.
     */
    public const CUSTOMER_CHAPTERS = [
        'qualification' => ['fr' => 'Qualification du service', 'en' => 'Qualification of the service'],
        'contract'      => ['fr' => 'Convention de service', 'en' => 'Service agreement'],
        'sovereignty'   => [
            'fr' => 'Localisation et droit extra-européen',
            'en' => 'Location and non-European laws',
        ],
        'operations' => [
            'fr' => 'Information et coopération en cours de service',
            'en' => 'Information and cooperation during the service',
        ],
        'exit' => [
            'fr' => 'Fin de contrat et protection des données',
            'en' => 'End of contract and data protection',
        ],
    ];

    /** Modules du plugin qu'une exigence peut citer (liens résolus par front/referentiels.php). */
    public const MODULES = [
        'policies', 'risks', 'riskcatalog', 'processing', 'dpia', 'trainings', 'accessreviews',
        'accounthygiene', 'networkflows', 'vulnerabilities', 'suppliers', 'incidents', 'impactanalysis',
        'exercises', 'audits', 'requests',
    ];

    /**
     * Section du référentiel => chapitre, exigences résumées par ce projet (lettres du texte entre
     * parenthèses), mesures de l'Annexe A ISO 27001:2022 (indicatif), modules et repère droit
     * extra-européen.
     *
     * @var array<string, array{chapter: string, fr: string, en: string, annex_a: list<string>,
     *     modules: list<string>, extra_eu?: bool}>
     */
    public const REQUIREMENTS = [
        '5.1'    => [
            'chapter' => '5',
            'fr'      => 'Principes : service à l’état de l’art, logiciels maintenus et bien paramétrés (a), guide '
                . 'd’hygiène de l’ANSSI au niveau renforcé (b).',
            'en'      => 'Principles: state-of-the-art service, maintained and well-configured software (a), ANSSI '
                . 'hygiene guide at the reinforced level (b).',
            'annex_a' => ['A.5.1', 'A.8.8', 'A.8.9'],
            'modules' => ['policies', 'vulnerabilities'],
        ],
        '5.2'    => [
            'chapter' => '5',
            'fr'      => 'Politique de sécurité du service, documentée, couvrant les chapitres 6 à 19 et les '
                . 'engagements légaux, approuvée par la direction et revue chaque année et à chaque changement '
                . 'majeur (a à e).',
            'en'      => 'Security policy of the service, documented, covering chapters 6 to 19 and legal '
                . 'commitments, approved by management and reviewed yearly and at each major change (a to e).',
            'annex_a' => ['A.5.1'],
            'modules' => ['policies'],
        ],
        '5.3'    => [
            'chapter'  => '5',
            'fr'       => 'Appréciation des risques documentée et reproductible sur tout le service, avec des '
                . 'risques imposés (cloisonnement, effacement, interfaces exposées, tiers, sinistres...) ; risques '
                . 'résiduels liés aux lois extra-européennes listés à part et communiqués au client sur demande ; '
                . 'acceptation par la direction, revue annuelle (a à h).',
            'en'       => 'Documented and repeatable risk assessment over the whole service, with mandated risks '
                . '(isolation, erasure, exposed interfaces, third parties, disasters...); residual risks from '
                . 'non-European laws listed separately and given to the customer on request; acceptance by '
                . 'management, yearly review (a to h).',
            'annex_a'  => ['A.5.23', 'A.5.31'],
            'modules'  => ['risks', 'riskcatalog'],
            'extra_eu' => true,
        ],
        '6.1'    => [
            'chapter' => '6',
            'fr'      => 'Organisation de la sécurité, RSSI et responsable de la sécurité physique désignés, rôles '
                . 'attribués ; responsabilités RGPD, délégué à la protection des données et analyse d’impact si '
                . 'nécessaire (a à h).',
            'en'      => 'Security organisation, CISO and physical security officer appointed, roles assigned; GDPR '
                . 'responsibilities, data protection officer and impact assessment when needed (a to h).',
            'annex_a' => ['A.5.2', 'A.5.34'],
            'modules' => ['processing', 'dpia'],
        ],
        '6.2'    => [
            'chapter' => '6',
            'fr'      => 'Repérer les cumuls de tâches risqués, les intégrer à l’appréciation des risques et les '
                . 'réduire.',
            'en'      => 'Identify risky combinations of duties, include them in the risk assessment and reduce '
                . 'them.',
            'annex_a' => ['A.5.3'],
            'modules' => ['risks'],
        ],
        '6.3'    => [
            'chapter' => '6',
            'fr'      => 'Recommandé : relations avec les autorités compétentes (sécurité, données personnelles, '
                . 'secteur).',
            'en'      => 'Recommended: relations with the competent authorities (security, personal data, sector).',
            'annex_a' => ['A.5.5'],
            'modules' => [],
        ],
        '6.4'    => [
            'chapter' => '6',
            'fr'      => 'Recommandé : contacts avec des groupes de spécialistes pour suivre les nouvelles menaces.',
            'en'      => 'Recommended: contacts with specialist groups to follow new threats.',
            'annex_a' => ['A.5.6', 'A.5.7'],
            'modules' => [],
        ],
        '6.5'    => [
            'chapter' => '6',
            'fr'      => 'Estimer les risques avant tout projet touchant le service ; prévenir le client par écrit '
                . 'si son niveau de sécurité peut en être affecté (a, b).',
            'en'      => 'Estimate risks before any project affecting the service; warn the customer in writing if '
                . 'its security level may be affected (a, b).',
            'annex_a' => ['A.5.8'],
            'modules' => ['risks'],
        ],
        '7.1'    => [
            'chapter' => '7',
            'fr'      => 'Vérifier les informations sur le personnel, renforcées pour les administrateurs à '
                . 'privilèges élevés (a, b).',
            'en'      => 'Screen staff, with stronger checks for administrators with high privileges (a, b).',
            'annex_a' => ['A.6.1'],
            'modules' => [],
        ],
        '7.2'    => [
            'chapter' => '7',
            'fr'      => 'Charte d’éthique dans le règlement intérieur, signée par tous ; engagement de '
                . 'responsabilité des administrateurs à privilèges ; documents remis au client sur demande (a à d).',
            'en'      => 'Code of ethics in the internal rules, signed by everyone; liability commitment of '
                . 'privileged administrators; documents given to the customer on request (a to d).',
            'annex_a' => ['A.6.2', 'A.6.6'],
            'modules' => ['policies'],
        ],
        '7.3'    => [
            'chapter' => '7',
            'fr'      => 'Sensibiliser tout le personnel du service, plan de formation sécurité validé par le RSSI '
                . '(a à c).',
            'en'      => 'Raise the awareness of all service staff, security training plan approved by the CISO (a '
                . 'to c).',
            'annex_a' => ['A.6.3'],
            'modules' => ['trainings'],
        ],
        '7.4'    => [
            'chapter' => '7',
            'fr'      => 'Processus disciplinaire en cas d’infraction à la politique, sanctions communiquées au '
                . 'client sur demande (a, b).',
            'en'      => 'Disciplinary process for policy breaches, sanctions given to the customer on request (a, '
                . 'b).',
            'annex_a' => ['A.6.4'],
            'modules' => [],
        ],
        '7.5'    => [
            'chapter' => '7',
            'fr'      => 'Rôles et responsabilités définis pour la fin ou la modification de tout contrat de '
                . 'travail.',
            'en'      => 'Roles and responsibilities defined for the end or change of any employment contract.',
            'annex_a' => ['A.6.5'],
            'modules' => [],
        ],
        '8.1'    => [
            'chapter' => '8',
            'fr'      => 'Inventaire à jour des équipements (identifiants, fonction, modèle, lieu, propriétaire, '
                . 'besoin de sécurité) et des logiciels avec leur version ; licences valides (a à c).',
            'en'      => 'Up-to-date inventory of equipment (identifiers, function, model, location, owner, '
                . 'security need) and of software with its version; valid licences (a to c).',
            'annex_a' => ['A.5.9', 'A.5.32'],
            'modules' => [],
        ],
        '8.2'    => [
            'chapter' => '8',
            'fr'      => 'Procédure de restitution des actifs en fin d’emploi ou de contrat.',
            'en'      => 'Procedure for returning assets at the end of employment or contract.',
            'annex_a' => ['A.5.11'],
            'modules' => [],
        ],
        '8.3'    => [
            'chapter' => '8',
            'fr'      => 'Identifier les besoins de sécurité des informations, y compris ceux des données '
                . 'réglementées confiées par le client (a, b).',
            'en'      => 'Identify the security needs of information, including those of regulated data entrusted '
                . 'by the customer (a, b).',
            'annex_a' => ['A.5.12'],
            'modules' => [],
        ],
        '8.4'    => [
            'chapter' => '8',
            'fr'      => 'Recommandé : marquage et manipulation des informations selon leur besoin de sécurité.',
            'en'      => 'Recommended: labelling and handling of information according to its security need.',
            'annex_a' => ['A.5.13', 'A.5.10'],
            'modules' => [],
        ],
        '8.5'    => [
            'chapter' => '8',
            'fr'      => 'Procédure pour les supports amovibles, dédiés à un usage sur l’infrastructure ou '
                . 'l’administration.',
            'en'      => 'Procedure for removable media, dedicated to one use on the infrastructure or '
                . 'administration.',
            'annex_a' => ['A.7.10'],
            'modules' => [],
        ],
        '9.1'    => [
            'chapter' => '9',
            'fr'      => 'Politique de contrôle d’accès fondée sur les risques et le partage des responsabilités, '
                . 'revue chaque année (a, b).',
            'en'      => 'Access control policy based on risks and on shared responsibilities, reviewed yearly (a, '
                . 'b).',
            'annex_a' => ['A.5.15'],
            'modules' => ['policies'],
        ],
        '9.2'    => [
            'chapter' => '9',
            'fr'      => 'Enregistrement et désinscription des utilisateurs, comptes nominatifs, suppression de '
                . 'tous les accès et des données prévues au départ (a à c).',
            'en'      => 'User registration and de-registration, named accounts, removal of all access and of the '
                . 'planned data on departure (a to c).',
            'annex_a' => ['A.5.16', 'A.5.18'],
            'modules' => ['accounthygiene'],
        ],
        '9.3'    => [
            'chapter' => '9',
            'fr'      => 'Gestion des droits d’accès : rôles différenciés pour le client, inventaire des '
                . 'administrateurs, liste des accès par ressource et par utilisateur, droits incompatibles, '
                . 'révocation (a à g).',
            'en'      => 'Access rights management: differentiated roles for the customer, inventory of '
                . 'administrators, list of access per resource and per user, incompatible rights, revocation (a to '
                . 'g).',
            'annex_a' => ['A.5.18', 'A.8.2', 'A.5.3'],
            'modules' => ['accessreviews'],
        ],
        '9.4'    => [
            'chapter' => '9',
            'fr'      => 'Revue annuelle des droits, outil de revue fourni au client, revue trimestrielle des '
                . 'utilisateurs des comptes techniques (a à c).',
            'en'      => 'Yearly review of rights, review tool given to the customer, quarterly review of the users '
                . 'of technical accounts (a to c).',
            'annex_a' => ['A.5.18'],
            'modules' => ['accessreviews'],
        ],
        '9.5'    => [
            'chapter' => '9',
            'fr'      => 'Procédures d’authentification et multifacteur, blocage après échecs, multifacteur proposé '
                . 'aux utilisateurs SaaS, comptes techniques atteints via un compte nominatif (a à d).',
            'en'      => 'Authentication and multi-factor procedures, lockout after failures, multi-factor offered '
                . 'to SaaS users, technical accounts reached through a named account (a to d).',
            'annex_a' => ['A.5.17', 'A.8.5'],
            'modules' => ['accounthygiene'],
        ],
        '9.6'    => [
            'chapter' => '9',
            'fr'      => 'Interfaces d’administration du prestataire séparées de celles du client et inaccessibles '
                . 'depuis un réseau public, multifacteur fort, authentification avant toute interaction, ressources '
                . 'du prestataire invisibles des autres clients (a à k).',
            'en'      => 'Provider administration interfaces separate from the customer\'s and unreachable from a '
                . 'public network, strong multi-factor, authentication before any interaction, provider resources '
                . 'hidden from other customers (a to k).',
            'annex_a' => ['A.8.2', 'A.8.5', 'A.8.22'],
            'modules' => [],
        ],
        '9.7'    => [
            'chapter'  => '9',
            'fr'       => 'Cloisonnement entre clients, avec les autres SI et avec l’administration ; accès du '
                . 'support aux données du client seulement avec son accord explicite, par une passerelle supervisée '
                . 'si l’intervenant est hors de l’Union européenne (a à d).',
            'en'       => 'Isolation between customers, from other systems and from administration; support access '
                . 'to customer data only with explicit consent, through a supervised gateway if the person is '
                . 'outside the European Union (a to d).',
            'annex_a'  => ['A.8.3', 'A.8.22', 'A.8.2'],
            'modules'  => [],
            'extra_eu' => true,
        ],
        '10.1'   => [
            'chapter' => '10',
            'fr'      => 'Chiffrer les données stockées (au moins une clé par client) pour empêcher leur '
                . 'récupération à la réallocation ou au retrait d’un support, selon les règles cryptographiques de '
                . 'l’ANSSI ; supports qui sortent du site chiffrés (a à d).',
            'en'      => 'Encrypt stored data (at least one key per customer) so that it cannot be recovered on '
                . 'reallocation or removal of media, following the ANSSI cryptographic rules; media leaving the '
                . 'site encrypted (a to d).',
            'annex_a' => ['A.8.24', 'A.8.10'],
            'modules' => [],
        ],
        '10.2'   => [
            'chapter' => '10',
            'fr'      => 'Chiffrement des flux conforme aux règles de l’ANSSI et à ses notes TLS, IPsec et SSH (a à '
                . 'e).',
            'en'      => 'Encryption of flows following the ANSSI rules and its TLS, IPsec and SSH notes (a to e).',
            'annex_a' => ['A.8.24', 'A.5.14'],
            'modules' => ['networkflows'],
        ],
        '10.3'   => [
            'chapter' => '10',
            'fr'      => 'Ne stocker que l’empreinte salée des mots de passe, avec une fonction de hachage conforme '
                . '(a à d).',
            'en'      => 'Store only the salted hash of passwords, with a compliant hash function (a to d).',
            'annex_a' => ['A.8.24', 'A.5.17'],
            'modules' => [],
        ],
        '10.4'   => [
            'chapter' => '10',
            'fr'      => 'Signature électronique, si elle est utilisée, conforme aux règles cryptographiques (a, b).',
            'en'      => 'Electronic signature, when used, following the cryptographic rules (a, b).',
            'annex_a' => ['A.8.24'],
            'modules' => [],
        ],
        '10.5'   => [
            'chapter' => '10',
            'fr'      => 'Clés conformes aux règles de gestion des clés ; secrets de chiffrement et '
                . 'd’administration protégés dans un conteneur de sécurité (a à d).',
            'en'      => 'Keys following the key management rules; encryption and administration secrets protected '
                . 'in a security container (a to d).',
            'annex_a' => ['A.8.24'],
            'modules' => [],
        ],
        '10.6'   => [
            'chapter'  => '10',
            'fr'       => 'Sur l’infrastructure, uniquement des certificats d’une autorité d’un État membre de '
                . 'l’Union européenne, clés maîtresses générées dans l’Union.',
            'en'       => 'On the infrastructure, only certificates from an authority of an EU Member State, master '
                . 'keys generated in the Union.',
            'annex_a'  => ['A.8.24'],
            'modules'  => [],
            'extra_eu' => true,
        ],
        '11.1'   => [
            'chapter' => '11',
            'fr'      => 'Périmètres de sécurité physique marqués : zones publiques (aucune ressource du service), '
                . 'privées (administration, développement) et sensibles (production) (11.1 à 11.1.3).',
            'en'      => 'Marked physical security perimeters: public areas (no service resource), private areas '
                . '(administration, development) and sensitive areas (production) (11.1 to 11.1.3).',
            'annex_a' => ['A.7.1', 'A.7.3'],
            'modules' => [],
        ],
        '11.2.1' => [
            'chapter' => '11',
            'fr'      => 'Zones privées : accès par au moins un facteur, accès d’urgence, horaires par profil, '
                . 'visiteurs accompagnés et tracés, tiers supervisés, détection des intrusions (a à h).',
            'en'      => 'Private areas: access with at least one factor, emergency access, hours per profile, '
                . 'visitors escorted and recorded, third parties supervised, intrusion detection (a to h).',
            'annex_a' => ['A.7.2', 'A.7.4'],
            'modules' => [],
        ],
        '11.2.2' => [
            'chapter' => '11',
            'fr'      => 'Zones sensibles : mêmes règles avec deux facteurs, journal des accès revu chaque mois, '
                . 'aucun accès direct depuis une zone publique (a à j).',
            'en'      => 'Sensitive areas: same rules with two factors, access log reviewed monthly, no direct '
                . 'access from a public area (a to j).',
            'annex_a' => ['A.7.2', 'A.7.4'],
            'modules' => [],
        ],
        '11.3'   => [
            'chapter' => '11',
            'fr'      => 'Protection contre les sinistres : incendie, eau, coupure électrique, climatisation, tests '
                . 'des équipements de détection (a à e).',
            'en'      => 'Protection against disasters: fire, water, power cut, air conditioning, tests of the '
                . 'detection equipment (a to e).',
            'annex_a' => ['A.7.5', 'A.7.11'],
            'modules' => [],
        ],
        '11.4'   => [
            'chapter' => '11',
            'fr'      => 'Sécurité physique dans la politique et les risques, procédures de travail en zones '
                . 'privées et sensibles (a, b).',
            'en'      => 'Physical security in the policy and risks, working procedures in private and sensitive '
                . 'areas (a, b).',
            'annex_a' => ['A.7.6'],
            'modules' => [],
        ],
        '11.5'   => [
            'chapter' => '11',
            'fr'      => 'Zones de livraison traitées comme publiques, isolées des zones privées et sensibles (a, '
                . 'b).',
            'en'      => 'Delivery areas treated as public, isolated from private and sensitive areas (a, b).',
            'annex_a' => ['A.7.2'],
            'modules' => [],
        ],
        '11.6'   => [
            'chapter' => '11',
            'fr'      => 'Câblage protégé des dommages et de l’interception, plan de câblage à jour (a à c).',
            'en'      => 'Cabling protected from damage and interception, up-to-date cabling plan (a to c).',
            'annex_a' => ['A.7.12'],
            'modules' => [],
        ],
        '11.7'   => [
            'chapter' => '11',
            'fr'      => 'Maintenance compatible avec la convention de service, contrats donnant les mises à jour '
                . 'de sécurité, supports rendus à un tiers seulement chiffrés ou effacés (a à d).',
            'en'      => 'Maintenance compatible with the service agreement, contracts giving security updates, '
                . 'media returned to a third party only if encrypted or wiped (a to d).',
            'annex_a' => ['A.7.13'],
            'modules' => [],
        ],
        '11.8'   => [
            'chapter' => '11',
            'fr'      => 'Sortie de données, équipements ou logiciels autorisée par écrit par la direction et '
                . 'protégée pendant le transport.',
            'en'      => 'Removal of data, equipment or software authorised in writing by management and protected '
                . 'during transport.',
            'annex_a' => ['A.7.10', 'A.7.9'],
            'modules' => [],
        ],
        '11.9'   => [
            'chapter' => '11',
            'fr'      => 'Effacement sécurisé de tout support mis à disposition d’un client, ou effacement de la '
                . 'clé si le support est chiffré.',
            'en'      => 'Secure wiping of any media made available to a customer, or erasure of the key if the '
                . 'media is encrypted.',
            'annex_a' => ['A.7.14', 'A.8.10'],
            'modules' => [],
        ],
        '11.10'  => [
            'chapter' => '11',
            'fr'      => 'Protection du matériel en attente d’utilisation.',
            'en'      => 'Protection of equipment awaiting use.',
            'annex_a' => ['A.7.8'],
            'modules' => [],
        ],
        '12.1'   => [
            'chapter' => '12',
            'fr'      => 'Procédures d’exploitation documentées, à jour et accessibles.',
            'en'      => 'Documented, up-to-date and accessible operating procedures.',
            'annex_a' => ['A.5.37'],
            'modules' => ['policies'],
        ],
        '12.2'   => [
            'chapter' => '12',
            'fr'      => 'Gestion des changements ; prévenir au plus tôt les clients des opérations touchant la '
                . 'sécurité ou la disponibilité et des pertes de fonctionnalité (a à d).',
            'en'      => 'Change management; tell customers as early as possible about operations affecting '
                . 'security or availability and about lost features (a to d).',
            'annex_a' => ['A.8.32'],
            'modules' => [],
        ],
        '12.3'   => [
            'chapter' => '12',
            'fr'      => 'Séparer physiquement la production des autres environnements, dont le développement.',
            'en'      => 'Physically separate production from other environments, development included.',
            'annex_a' => ['A.8.31'],
            'modules' => [],
        ],
        '12.4'   => [
            'chapter' => '12',
            'fr'      => 'Protection contre les codes malveillants (postes et flux entrants compris) et '
                . 'sensibilisation (a, b).',
            'en'      => 'Protection against malware (workstations and incoming flows included) and awareness (a, '
                . 'b).',
            'annex_a' => ['A.8.7'],
            'modules' => [],
        ],
        '12.5'   => [
            'chapter' => '12',
            'fr'      => 'Sauvegarde quotidienne, protégée, testée, sur un site distant soumis aux mêmes règles de '
                . 'localisation et de sécurité, liaison chiffrée (a à d).',
            'en'      => 'Daily backup, protected, tested, on a remote site under the same location and security '
                . 'rules, encrypted link (a to d).',
            'annex_a' => ['A.8.13'],
            'modules' => [],
        ],
        '12.6'   => [
            'chapter' => '12',
            'fr'      => 'Politique de journalisation, événements de sécurité collectés, conservation d’au moins '
                . 'six mois, événements du client fournis sur demande (a à e).',
            'en'      => 'Logging policy, security events collected, kept at least six months, customer events '
                . 'given on request (a to e).',
            'annex_a' => ['A.8.15'],
            'modules' => [],
        ],
        '12.7'   => [
            'chapter' => '12',
            'fr'      => 'Journaux protégés, dimensionnés, centralisés sur une machine distincte, sauvegardés, '
                . 'accès restreint (a à e).',
            'en'      => 'Logs protected, sized, centralised on a separate machine, backed up, restricted access (a '
                . 'to e).',
            'annex_a' => ['A.8.15'],
            'modules' => [],
        ],
        '12.8'   => [
            'chapter' => '12',
            'fr'      => 'Horloges synchronisées sur des sources cohérentes, événements horodatés (a, b).',
            'en'      => 'Clocks synchronised on consistent sources, time-stamped events (a, b).',
            'annex_a' => ['A.8.17'],
            'modules' => [],
        ],
        '12.9'   => [
            'chapter' => '12',
            'fr'      => 'Analyse et corrélation des événements sur six mois, alarmes acquittées chaque jour (a à '
                . 'c).',
            'en'      => 'Analysis and correlation of events over six months, alarms acknowledged daily (a to c).',
            'annex_a' => ['A.8.16'],
            'modules' => [],
        ],
        '12.10'  => [
            'chapter' => '12',
            'fr'      => 'Installation de logiciels contrôlée, configuration des environnements du client '
                . 'maintenue, entrants inspectés dans une zone cloisonnée (a à c).',
            'en'      => 'Controlled software installation, configuration of customer environments maintained, '
                . 'incoming items inspected in an isolated zone (a to c).',
            'annex_a' => ['A.8.19', 'A.8.9'],
            'modules' => [],
        ],
        '12.11'  => [
            'chapter' => '12',
            'fr'      => 'Veille sur les vulnérabilités techniques et traitement selon l’exposition (a, b).',
            'en'      => 'Watch on technical vulnerabilities and treatment according to exposure (a, b).',
            'annex_a' => ['A.8.8'],
            'modules' => ['vulnerabilities'],
        ],
        '12.12'  => [
            'chapter' => '12',
            'fr'      => 'Postes d’administration dédiés et durcis ; nomadisme des administrateurs encadré (tunnel '
                . 'chiffré non contournable, disque chiffré) (a à c).',
            'en'      => 'Dedicated and hardened administration workstations; mobile administrators framed '
                . '(encrypted tunnel that cannot be bypassed, encrypted disk) (a to c).',
            'annex_a' => ['A.8.2', 'A.8.1', 'A.6.7'],
            'modules' => [],
        ],
        '12.13'  => [
            'chapter' => '12',
            'fr'      => 'Télémaintenance : intervenant vérifié ou supervisé en temps réel par une passerelle, '
                . 'actions journalisées comme de l’administration, accès retiré à la fin.',
            'en'      => 'Remote maintenance: person screened or supervised in real time through a gateway, actions '
                . 'logged as administration, access removed at the end.',
            'annex_a' => ['A.8.2', 'A.7.13'],
            'modules' => [],
        ],
        '12.14'  => [
            'chapter' => '12',
            'fr'      => 'Flux sortants de l’infrastructure inspectés et expurgés des données des clients, dans une '
                . 'zone cloisonnée.',
            'en'      => 'Outgoing flows of the infrastructure inspected and cleaned of customer data, in an '
                . 'isolated zone.',
            'annex_a' => ['A.8.12', 'A.8.16'],
            'modules' => [],
        ],
        '13.1'   => [
            'chapter' => '13',
            'fr'      => 'Cartographie du SI du service (ressources, applications, schéma réseau, matrice des flux '
                . 'autorisés), revue chaque année (a, b).',
            'en'      => 'Map of the service system (resources, applications, network diagram, matrix of allowed '
                . 'flows), reviewed yearly (a, b).',
            'annex_a' => ['A.8.20', 'A.5.9'],
            'modules' => ['networkflows'],
        ],
        '13.2'   => [
            'chapter' => '13',
            'fr'      => 'Cloisonnement des réseaux par sensibilité, nature et domaine ; flux d’administration '
                . 'chiffrés ; pare-feu applicatif et filtrage des interfaces d’administration (a à e).',
            'en'      => 'Network isolation by sensitivity, nature and domain; encrypted administration flows; '
                . 'application firewall and filtering of administration interfaces (a to e).',
            'annex_a' => ['A.8.22', 'A.8.20'],
            'modules' => ['networkflows'],
        ],
        '13.3'   => [
            'chapter' => '13',
            'fr'      => 'Sondes de détection sur chaque interconnexion, reliées à la corrélation des événements.',
            'en'      => 'Detection probes on every interconnection, feeding the event correlation.',
            'annex_a' => ['A.8.16'],
            'modules' => [],
        ],
        '14.1'   => [
            'chapter' => '14',
            'fr'      => 'Règles de développement sécurisé et formation des développeurs (a, b).',
            'en'      => 'Secure development rules and developer training (a, b).',
            'annex_a' => ['A.8.25', 'A.8.28'],
            'modules' => [],
        ],
        '14.2'   => [
            'chapter' => '14',
            'fr'      => 'Contrôle des changements, validation en préproduction, historique des versions pour '
                . 'reconstituer un environnement passé (a à c).',
            'en'      => 'Change control, validation in pre-production, version history to rebuild a past '
                . 'environment (a to c).',
            'annex_a' => ['A.8.32'],
            'modules' => [],
        ],
        '14.3'   => [
            'chapter' => '14',
            'fr'      => 'Tester les applications avant mise en production après un changement de plateforme.',
            'en'      => 'Test applications before going live after a platform change.',
            'annex_a' => ['A.8.32', 'A.8.29'],
            'modules' => [],
        ],
        '14.4'   => [
            'chapter' => '14',
            'fr'      => 'Environnement de développement sécurisé, inclus dans l’appréciation des risques (a, b).',
            'en'      => 'Secure development environment, included in the risk assessment (a, b).',
            'annex_a' => ['A.8.31', 'A.8.25'],
            'modules' => ['risks'],
        ],
        '14.5'   => [
            'chapter' => '14',
            'fr'      => 'Développement externalisé supervisé, au même niveau de sécurité qu’en interne.',
            'en'      => 'Outsourced development supervised, at the same security level as in-house.',
            'annex_a' => ['A.8.30'],
            'modules' => ['suppliers'],
        ],
        '14.6'   => [
            'chapter' => '14',
            'fr'      => 'Tests de conformité et de sécurité pendant le développement, procédure de test documentée.',
            'en'      => 'Compliance and security tests during development, documented test procedure.',
            'annex_a' => ['A.8.29'],
            'modules' => [],
        ],
        '14.7'   => [
            'chapter' => '14',
            'fr'      => 'Données de test intègres ; données de production du client seulement avec son accord et '
                . 'anonymisées (a, b).',
            'en'      => 'Test data integrity; customer production data only with consent and anonymised (a, b).',
            'annex_a' => ['A.8.33'],
            'modules' => [],
        ],
        '15.1'   => [
            'chapter' => '15',
            'fr'      => 'Liste exhaustive des tiers du service (sous-traitance en cascade comprise), liste des '
                . 'tiers ayant accès aux données tenue à disposition du client, changement de sous-traitant annoncé '
                . '(a, b).',
            'en'      => 'Full list of the service\'s third parties (chains of subcontractors included), list of '
                . 'third parties with access to data available to the customer, change of subcontractor announced '
                . '(a, b).',
            'annex_a' => ['A.5.19', 'A.5.21'],
            'modules' => ['suppliers'],
        ],
        '15.2'   => [
            'chapter' => '15',
            'fr'      => 'Exiger des tiers un niveau de sécurité équivalent, clauses d’audit, rôles en fin de '
                . 'contrat (a à c).',
            'en'      => 'Require an equivalent security level from third parties, audit clauses, roles at contract '
                . 'end (a to c).',
            'annex_a' => ['A.5.20'],
            'modules' => ['suppliers'],
        ],
        '15.3'   => [
            'chapter' => '15',
            'fr'      => 'Contrôler régulièrement les mesures des tiers.',
            'en'      => 'Regularly check the measures of third parties.',
            'annex_a' => ['A.5.22'],
            'modules' => ['suppliers'],
        ],
        '15.4'   => [
            'chapter' => '15',
            'fr'      => 'Suivre les changements des tiers ; prévenir sans délai les clients si le niveau de '
                . 'sécurité baisse et le rétablir (a, b).',
            'en'      => 'Follow third-party changes; tell customers without delay if the security level drops and '
                . 'restore it (a, b).',
            'annex_a' => ['A.5.22'],
            'modules' => ['suppliers'],
        ],
        '15.5'   => [
            'chapter' => '15',
            'fr'      => 'Revoir chaque année les engagements de confidentialité des tiers.',
            'en'      => 'Review the third parties\' confidentiality commitments every year.',
            'annex_a' => ['A.6.6'],
            'modules' => ['suppliers'],
        ],
        '16.1'   => [
            'chapter' => '16',
            'fr'      => 'Procédure de réponse aux incidents avec moyens et délais d’information des clients ; '
                . 'violations de données documentées et notifiées (a à c).',
            'en'      => 'Incident response procedure with the means and delays for informing customers; data '
                . 'breaches documented and notified (a to c).',
            'annex_a' => ['A.5.24'],
            'modules' => ['incidents'],
        ],
        '16.2'   => [
            'chapter' => '16',
            'fr'      => 'Signalement des incidents par le personnel, les tiers et les clients ; information sans '
                . 'délai des clients selon le niveau de gravité qu’ils choisissent ; autorités informées (a à d).',
            'en'      => 'Incident reporting by staff, third parties and customers; customers told without delay '
                . 'according to the severity level they choose; authorities informed (a to d).',
            'annex_a' => ['A.6.8', 'A.5.26'],
            'modules' => ['incidents'],
        ],
        '16.3'   => [
            'chapter' => '16',
            'fr'      => 'Qualifier les événements avec des échelles partagées avec le client, classification '
                . 'incluant les violations de données (a, b).',
            'en'      => 'Qualify events with scales shared with the customer, classification including data '
                . 'breaches (a, b).',
            'annex_a' => ['A.5.25'],
            'modules' => ['incidents'],
        ],
        '16.4'   => [
            'chapter' => '16',
            'fr'      => 'Traiter les incidents jusqu’à leur résolution, archiver, recourir si besoin à un PRIS '
                . 'qualifié (a à c).',
            'en'      => 'Handle incidents until resolved, archive, call on a qualified PRIS if needed (a to c).',
            'annex_a' => ['A.5.26'],
            'modules' => ['incidents'],
        ],
        '16.5'   => [
            'chapter' => '16',
            'fr'      => 'Amélioration continue à partir des incidents déjà traités.',
            'en'      => 'Continual improvement from incidents already handled.',
            'annex_a' => ['A.5.27'],
            'modules' => ['incidents'],
        ],
        '16.6'   => [
            'chapter' => '16',
            'fr'      => 'Recueil des éléments de preuve des incidents.',
            'en'      => 'Collection of evidence from incidents.',
            'annex_a' => ['A.5.28'],
            'modules' => ['incidents'],
        ],
        '17.1'   => [
            'chapter' => '17',
            'fr'      => 'Plan de continuité intégrant la sécurité, revu chaque année et à chaque changement majeur '
                . '(a, b).',
            'en'      => 'Continuity plan including security, reviewed yearly and at each major change (a, b).',
            'annex_a' => ['A.5.29', 'A.5.30'],
            'modules' => ['impactanalysis'],
        ],
        '17.2'   => [
            'chapter' => '17',
            'fr'      => 'Procédures de maintien ou de reprise aux niveaux et délais promis dans la convention de '
                . 'service.',
            'en'      => 'Procedures to keep or restore the service at the levels and delays promised in the '
                . 'service agreement.',
            'annex_a' => ['A.5.29', 'A.5.30'],
            'modules' => ['impactanalysis'],
        ],
        '17.3'   => [
            'chapter' => '17',
            'fr'      => 'Tester le plan de continuité.',
            'en'      => 'Test the continuity plan.',
            'annex_a' => ['A.5.30'],
            'modules' => ['exercises'],
        ],
        '17.4'   => [
            'chapter' => '17',
            'fr'      => 'Mesures pour atteindre la disponibilité promise dans la convention de service.',
            'en'      => 'Measures to reach the availability promised in the service agreement.',
            'annex_a' => ['A.8.14'],
            'modules' => [],
        ],
        '17.5'   => [
            'chapter' => '17',
            'fr'      => 'Sauvegarde hors ligne de la configuration de l’infrastructure.',
            'en'      => 'Offline backup of the infrastructure configuration.',
            'annex_a' => ['A.8.13', 'A.8.9'],
            'modules' => [],
        ],
        '17.6'   => [
            'chapter' => '17',
            'fr'      => 'Proposer au client un service de sauvegarde de ses données.',
            'en'      => 'Offer the customer a backup service for its data.',
            'annex_a' => ['A.8.13'],
            'modules' => [],
        ],
        '18.1'   => [
            'chapter' => '18',
            'fr'      => 'Identifier et suivre les exigences légales et contractuelles (données personnelles, '
                . 'secrets, code pénal), justifier les mesures RGPD, procédures remises au client sur demande (a à '
                . 'e).',
            'en'      => 'Identify and follow legal and contractual requirements (personal data, secrecy, criminal '
                . 'code), justify GDPR measures, procedures given to the customer on request (a to e).',
            'annex_a' => ['A.5.31', 'A.5.34'],
            'modules' => ['processing'],
        ],
        '18.2.1' => [
            'chapter' => '18',
            'fr'      => 'Programme d’audit sur trois ans avec un audit PASSI qualifié par an (configuration, tests '
                . 'd’intrusion, code) (a, b).',
            'en'      => 'Three-year audit programme with one qualified PASSI audit a year (configuration, '
                . 'penetration tests, code) (a, b).',
            'annex_a' => ['A.5.35'],
            'modules' => ['audits'],
        ],
        '18.2.2' => [
            'chapter' => '18',
            'fr'      => 'Revue initiale par un PASSI qualifié avant l’évaluation pour qualification.',
            'en'      => 'Initial review by a qualified PASSI before the qualification assessment.',
            'annex_a' => ['A.5.35'],
            'modules' => ['audits'],
        ],
        '18.2.3' => [
            'chapter' => '18',
            'fr'      => 'Revue par un PASSI qualifié à chaque changement majeur.',
            'en'      => 'Review by a qualified PASSI at each major change.',
            'annex_a' => ['A.5.35'],
            'modules' => ['audits'],
        ],
        '18.3'   => [
            'chapter' => '18',
            'fr'      => 'Le RSSI vérifie régulièrement l’application des procédures de sécurité.',
            'en'      => 'The CISO regularly checks that the security procedures are applied.',
            'annex_a' => ['A.5.36'],
            'modules' => ['audits'],
        ],
        '18.4'   => [
            'chapter' => '18',
            'fr'      => 'Politique de vérification de la conformité technique (objectifs, méthodes, fréquences, '
                . 'corrections).',
            'en'      => 'Technical compliance check policy (objectives, methods, frequencies, corrections).',
            'annex_a' => ['A.5.36', 'A.8.8'],
            'modules' => ['vulnerabilities'],
        ],
        '19.1'   => [
            'chapter'  => '19',
            'fr'       => 'Convention de service avec chaque client : responsabilités, localisation, droit d’un '
                . 'État membre de l’Union, résiliation sans pénalité en cas de perte de la qualification, '
                . 'réversibilité, disponibilité, sauvegarde, accès distant, mention de la qualification et des '
                . 'audits (a à r).',
            'en'       => 'Service agreement with every customer: responsibilities, location, law of an EU Member '
                . 'State, termination without penalty if the qualification is lost, reversibility, availability, '
                . 'backup, remote access, statement of the qualification and of audits (a to r).',
            'annex_a'  => ['A.5.20', 'A.5.23'],
            'modules'  => ['suppliers'],
            'extra_eu' => true,
        ],
        '19.2'   => [
            'chapter'  => '19',
            'fr'       => 'Données du client et données techniques stockées et traitées dans l’Union européenne, '
                . 'administration depuis l’Union, support hors Union limité à des opérations listées et contrôlées '
                . '(a à e).',
            'en'       => 'Customer data and technical data stored and processed in the European Union, '
                . 'administration from the Union, support outside the Union limited to listed and controlled '
                . 'operations (a to e).',
            'annex_a'  => ['A.5.23', 'A.5.34', 'A.5.31'],
            'modules'  => ['processing'],
            'extra_eu' => true,
        ],
        '19.3'   => [
            'chapter' => '19',
            'fr'      => 'Interfaces du client et support de premier niveau en français (a, b).',
            'en'      => 'Customer interfaces and first-level support in French (a, b).',
            'annex_a' => ['A.5.20'],
            'modules' => [],
        ],
        '19.4'   => [
            'chapter' => '19',
            'fr'      => 'Fin de contrat : effacement sécurisé de toutes les données du client après un préavis de '
                . '21 jours, suppression de ses données techniques (a, b).',
            'en'      => 'End of contract: secure erasure of all customer data after 21 days\' notice, deletion of '
                . 'its technical data (a, b).',
            'annex_a' => ['A.8.10', 'A.5.23'],
            'modules' => [],
        ],
        '19.5'   => [
            'chapter' => '19',
            'fr'      => 'Principes et droits RGPD justifiés pour les traitements du prestataire ; alerte du client '
                . 'si une instruction viole les règles, en tant que sous-traitant (a à c).',
            'en'      => 'GDPR principles and rights justified for the provider\'s own processing; warning to the '
                . 'customer if an instruction breaks the rules, as a processor (a to c).',
            'annex_a' => ['A.5.34'],
            'modules' => ['processing', 'requests'],
        ],
        '19.6'   => [
            'chapter'  => '19',
            'fr'       => 'Immunité au droit extra-européen : siège et établissement principal dans l’Union, '
                . 'capital et droits de vote hors Union plafonnés (24 % seul, 39 % ensemble), sans veto ni majorité '
                . 'des organes ; tiers hors Union sans accès technique aux données ; autonomie d’exploitation ; '
                . 'respect des droits fondamentaux ; client prévenu sous un mois de tout changement (a à f).',
            'en'       => 'Immunity from non-European laws: head office and main establishment in the Union, non-EU '
                . 'capital and voting rights capped (24% alone, 39% together), with no veto or board majority; '
                . 'non-EU third parties with no technical access to data; operational autonomy; fundamental rights '
                . 'respected; customer told within one month of any change (a to f).',
            'annex_a'  => ['A.5.23', 'A.5.31', 'A.5.19'],
            'modules'  => ['suppliers'],
            'extra_eu' => true,
        ],
    ];

    /**
     * Perspective client : point à vérifier chez le prestataire => regroupement, vérification
     * résumée par ce projet, lettres du texte qui la fondent, mesures de l'Annexe A concernées
     * (relation fournisseur surtout), modules et repère droit extra-européen. « A2.x » : lettre de
     * l'annexe 2 (recommandations aux commanditaires).
     *
     * @var array<string, array{chapter: string, fr: string, en: string, basis: list<string>,
     *     annex_a: list<string>, modules: list<string>, extra_eu?: bool}>
     */
    public const CUSTOMER_CHECKS = [
        'A2.b'  => [
            'chapter' => 'qualification',
            'fr'      => 'Choisir le prestataire dans la liste des prestataires qualifiés publiée par l’ANSSI et '
                . 'noter la fin de validité de sa qualification.',
            'en'      => 'Choose the provider from the list of qualified providers published by ANSSI and record '
                . 'when its qualification ends.',
            'basis'   => ['Annexe 2 b)', 'Annexe 2 c)'],
            'annex_a' => ['A.5.19', 'A.5.23'],
            'modules' => ['suppliers'],
        ],
        'A2.c'  => [
            'chapter' => 'qualification',
            'fr'      => 'Exiger que la convention de service stipule que la prestation est qualifiée et joigne '
                . 'l’attestation : un prestataire qualifié peut aussi vendre des services non qualifiés.',
            'en'      => 'Require the service agreement to state that the service is qualified and to include the '
                . 'certificate: a qualified provider may also sell services that are not qualified.',
            'basis'   => ['Annexe 2 c)', '19.1 o)'],
            'annex_a' => ['A.5.20', 'A.5.23'],
            'modules' => ['suppliers'],
        ],
        '3.3.1' => [
            'chapter' => 'qualification',
            'fr'      => 'Service non qualifié : demander la liste des exigences SecNumCloud non couvertes, pour '
                . 'connaître les risques pris.',
            'en'      => 'Service not qualified: ask for the list of SecNumCloud requirements not covered, to know '
                . 'the risks taken.',
            'basis'   => ['3.3.1'],
            'annex_a' => ['A.5.19', 'A.5.23'],
            'modules' => ['suppliers', 'risks'],
        ],
        'A2.e'  => [
            'chapter' => 'qualification',
            'fr'      => 'Savoir qu’une réclamation peut être déposée auprès de l’ANSSI contre un prestataire '
                . 'qualifié qui ne respecte pas le référentiel.',
            'en'      => 'Know that a complaint can be filed with ANSSI against a qualified provider that does not '
                . 'comply with the framework.',
            'basis'   => ['Annexe 2 e)', '19.1 o)'],
            'annex_a' => ['A.5.22'],
            'modules' => ['suppliers'],
        ],
        '19.1'  => [
            'chapter'  => 'contract',
            'fr'       => 'Convention de service : droit d’un État membre de l’Union, localisation du service et du '
                . 'support, résiliation sans pénalité si la qualification est perdue, disponibilité, sauvegarde '
                . 'automatique ou non, accès distant autorisé ou non, audits possibles.',
            'en'       => 'Service agreement: law of an EU Member State, location of the service and of support, '
                . 'termination without penalty if the qualification is lost, availability, automatic backup or not, '
                . 'remote access allowed or not, possible audits.',
            'basis'    => ['19.1 b)', '19.1 c)', '19.1 g)', '19.1 j)', '19.1 m)', '19.1 n)', '19.1 q)'],
            'annex_a'  => ['A.5.20', 'A.5.23'],
            'modules'  => ['suppliers'],
            'extra_eu' => true,
        ],
        '19.1.h' => [
            'chapter' => 'contract',
            'fr'      => 'Clause de réversibilité : récupération de toutes les données, fournies ou produites, dans '
                . 'des formats documentés ou par une interface documentée.',
            'en'      => 'Reversibility clause: recovery of all data, supplied or produced, in documented formats '
                . 'or through a documented interface.',
            'basis'   => ['19.1 h)', '19.1 i)'],
            'annex_a' => ['A.5.20', 'A.5.23'],
            'modules' => ['suppliers'],
        ],
        '5.3.e' => [
            'chapter'  => 'sovereignty',
            'fr'       => 'Demander les éléments d’appréciation des risques liés à la soumission de ses données au '
                . 'droit d’un État hors Union européenne.',
            'en'       => 'Ask for the risk assessment elements on the exposure of its data to the law of a non-EU '
                . 'State.',
            'basis'    => ['5.3 d)', '5.3 e)', '19.1 e)'],
            'annex_a'  => ['A.5.23', 'A.5.31'],
            'modules'  => ['suppliers', 'risks'],
            'extra_eu' => true,
        ],
        '19.2'  => [
            'chapter'  => 'sovereignty',
            'fr'       => 'Localisation : données et données techniques stockées et traitées dans l’Union, '
                . 'administration depuis l’Union, liste des opérations de support faites hors Union et de leur '
                . 'contrôle.',
            'en'       => 'Location: data and technical data stored and processed in the Union, administration from '
                . 'the Union, list of support operations done outside the Union and of how they are controlled.',
            'basis'    => ['19.2 a)', '19.2 b)', '19.2 c)', '19.2 d)', '19.2 e)'],
            'annex_a'  => ['A.5.23', 'A.5.34'],
            'modules'  => ['suppliers', 'processing'],
            'extra_eu' => true,
        ],
        '19.6'  => [
            'chapter'  => 'sovereignty',
            'fr'       => 'Immunité au droit extra-européen : siège dans l’Union, contrôle du capital, tiers hors '
                . 'Union sans accès technique aux données ; être prévenu sous un mois de tout changement sur ces '
                . 'points.',
            'en'       => 'Immunity from non-European laws: head office in the Union, capital control, non-EU third '
                . 'parties with no technical access to data; be told within one month of any change on these points.',
            'basis'    => ['19.6 a)', '19.6 b)', '19.6 c)', '19.6 d)', '19.6 f)'],
            'annex_a'  => ['A.5.19', 'A.5.23', 'A.5.31'],
            'modules'  => ['suppliers'],
            'extra_eu' => true,
        ],
        '9.7.d' => [
            'chapter'  => 'operations',
            'fr'       => 'Accès du support à ses données seulement après son accord explicite, et par une '
                . 'passerelle supervisée depuis l’Union si l’intervenant est hors Union.',
            'en'       => 'Support access to its data only after its explicit consent, and through a gateway '
                . 'supervised from the Union if the person is outside the Union.',
            'basis'    => ['9.7 d)'],
            'annex_a'  => ['A.5.23', 'A.8.3'],
            'modules'  => ['suppliers'],
            'extra_eu' => true,
        ],
        '15.1.b' => [
            'chapter' => 'operations',
            'fr'      => 'Obtenir la liste des tiers pouvant accéder aux données et être prévenu de tout changement '
                . 'de sous-traitant, pour pouvoir s’y opposer.',
            'en'      => 'Get the list of third parties that can access the data and be told of any change of '
                . 'subcontractor, so as to be able to object.',
            'basis'   => ['15.1 b)'],
            'annex_a' => ['A.5.21', 'A.5.22', 'A.5.34'],
            'modules' => ['suppliers'],
        ],
        '12.2.b' => [
            'chapter' => 'operations',
            'fr'      => 'Être prévenu au plus tôt des opérations et changements qui touchent la sécurité, la '
                . 'disponibilité ou les fonctionnalités, y compris chez les tiers du prestataire.',
            'en'      => 'Be told as early as possible of operations and changes affecting security, availability '
                . 'or features, including at the provider\'s third parties.',
            'basis'   => ['6.5 b)', '12.2 b)', '12.2 d)', '15.4 b)'],
            'annex_a' => ['A.5.22', 'A.8.32'],
            'modules' => ['suppliers'],
        ],
        '16.2.c' => [
            'chapter' => 'operations',
            'fr'      => 'Incidents : canal de signalement, information sans délai selon les niveaux de gravité '
                . 'choisis, échelles partagées, violations de données notifiées.',
            'en'      => 'Incidents: reporting channel, information without delay according to the chosen severity '
                . 'levels, shared scales, data breaches notified.',
            'basis'   => ['16.1 c)', '16.2 b)', '16.2 c)', '16.3 a)'],
            'annex_a' => ['A.5.24', 'A.5.26', 'A.6.8'],
            'modules' => ['incidents', 'suppliers'],
        ],
        '12.6.d' => [
            'chapter' => 'operations',
            'fr'      => 'Pouvoir obtenir sur demande les journaux d’événements qui le concernent.',
            'en'      => 'Be able to obtain on request the event logs that concern it.',
            'basis'   => ['12.6 d)'],
            'annex_a' => ['A.8.15', 'A.5.23'],
            'modules' => [],
        ],
        '9.4.b' => [
            'chapter' => 'operations',
            'fr'      => 'Utiliser l’outil de revue des droits fourni et le multifacteur des interfaces '
                . 'd’administration ; administrer depuis des postes dédiés.',
            'en'      => 'Use the rights review tool provided and the multi-factor authentication of administration '
                . 'interfaces; administer from dedicated workstations.',
            'basis'   => ['9.4 b)', '9.5 c)', '9.6 f)', 'Annexe 2 i)'],
            'annex_a' => ['A.5.18', 'A.8.5', 'A.8.2'],
            'modules' => ['accessreviews'],
        ],
        '17.6'  => [
            'chapter' => 'exit',
            'fr'      => 'Vérifier si ses données sont sauvegardées automatiquement ; sinon, souscrire le service '
                . 'de sauvegarde proposé ou sauvegarder soi-même.',
            'en'      => 'Check whether its data is backed up automatically; if not, subscribe to the backup '
                . 'service offered or back it up itself.',
            'basis'   => ['17.6 a)', '19.1 m)'],
            'annex_a' => ['A.8.13', 'A.5.23'],
            'modules' => [],
        ],
        '19.4'  => [
            'chapter' => 'exit',
            'fr'      => 'Fin de contrat : préavis de 21 jours avant l’effacement sécurisé de toutes ses données, '
                . 'données techniques supprimées ; récupérer ses données avant.',
            'en'      => 'End of contract: 21 days\' notice before the secure erasure of all its data, technical '
                . 'data deleted; recover its data before.',
            'basis'   => ['19.4 a)', '19.4 b)'],
            'annex_a' => ['A.8.10', 'A.5.23'],
            'modules' => ['suppliers'],
        ],
        '3.3.2' => [
            'chapter' => 'exit',
            'fr'      => 'La qualification ne protège pas techniquement contre un accès du prestataire : chiffrer '
                . 'soi-même les données qui le demandent ; données de santé ou Diffusion Restreinte soumises à '
                . 'leurs propres règles.',
            'en'      => 'The qualification gives no technical protection against access by the provider: encrypt '
                . 'sensitive data yourself; health or Restricted data remain under their own rules.',
            'basis'   => ['3.3.2', 'Annexe 2 h)'],
            'annex_a' => ['A.8.24', 'A.5.31', 'A.5.23'],
            'modules' => ['risks'],
        ],
    ];

    /** Perspective connue, prestataire par défaut. */
    public static function normalizePerspective(mixed $perspective): string
    {
        return is_string($perspective) && in_array($perspective, self::PERSPECTIVES, true)
            ? $perspective : self::PERSPECTIVE_PROVIDER;
    }

    /**
     * Exigences ou points de contrôle de la perspective, dans l'ordre du catalogue.
     *
     * @return array<string, array{chapter: string, fr: string, en: string, annex_a: list<string>,
     *     modules: list<string>, extra_eu?: bool, basis?: list<string>}>
     */
    public static function entries(string $perspective): array
    {
        return self::normalizePerspective($perspective) === self::PERSPECTIVE_CUSTOMER
            ? self::CUSTOMER_CHECKS : self::REQUIREMENTS;
    }

    /**
     * Regroupements de la perspective.
     *
     * @return array<int|string, array{fr: string, en: string}>
     */
    public static function chapters(string $perspective): array
    {
        return self::normalizePerspective($perspective) === self::PERSPECTIVE_CUSTOMER
            ? self::CUSTOMER_CHAPTERS : self::CHAPTERS;
    }

    /**
     * Tous les codes connus, des deux perspectives (tables de correspondance).
     *
     * @return array<string, array{fr: string, en: string}>
     */
    public static function allEntries(): array
    {
        return self::REQUIREMENTS + array_diff_key(self::CUSTOMER_CHECKS, self::REQUIREMENTS);
    }

    /**
     * Codes de la perspective reliés à une mesure de l'Annexe A ISO 27001.
     *
     * @return list<string>
     */
    public static function requirementsForControl(string $annexACode, string $perspective): array
    {
        $codes = [];
        foreach (self::entries($perspective) as $code => $entry) {
            if (in_array($annexACode, $entry['annex_a'], true)) {
                $codes[] = (string) $code;
            }
        }

        return $codes;
    }
}
