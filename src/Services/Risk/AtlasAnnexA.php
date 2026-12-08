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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #880 : correspondance INDICATIVE entre les mesures d'atténuation MITRE ATLAS et les
 * mesures de l'Annexe A d'ISO/IEC 27001:2022.
 *
 * Cette correspondance n'est PAS publiée par MITRE : elle est proposée par GRC Manager, à partir du
 * nom et de la description officiels de chaque mesure ATLAS (resources/mitre-atlas.json), et
 * présentée comme telle à l'écran, avec sa justification. Elle sert à retrouver dans la SoA les
 * mesures déjà en place ou à renforcer ; elle ne remplace pas l'analyse du risque. Une mesure ATLAS
 * absente d'ici n'a simplement pas de correspondance proposée.
 *
 * Justification : quelques mots, en français et en anglais (CatalogLanguage::pick()).
 *
 * @phpstan-type Mapping array{controls: list<string>, fr: string, en: string}
 */
final class AtlasAnnexA
{
    /**
     * Mesure ATLAS (AML.M####) => mesures de l'Annexe A et justification.
     *
     * @var array<string, Mapping>
     */
    public const MAPPING = [
        'AML.M0000' => [
            'controls' => ['A.5.12', 'A.5.14'],
            'fr'       => 'Décider ce qui peut être publié sur la pile d\'IA relève de la classification de '
                . 'l\'information et des règles de transfert.',
            'en'       => 'Deciding what may be published about the AI stack is a matter of information '
                . 'classification and transfer rules.',
        ],
        'AML.M0001' => [
            'controls' => ['A.5.12', 'A.5.14', 'A.8.12'],
            'fr'       => 'Modèles, données et architectures sont des informations à classifier, dont la diffusion '
                . 'et les fuites se maîtrisent.',
            'en'       => 'Models, data and architectures are information to classify, whose release and leakage '
                . 'must be controlled.',
        ],
        'AML.M0002' => [
            'controls' => ['A.8.11', 'A.8.26'],
            'fr'       => 'Réduire le détail des réponses du modèle revient à masquer des données et à l\'exiger '
                . 'de l\'application.',
            'en'       => 'Reducing the detail of model outputs amounts to data masking, required from the '
                . 'application.',
        ],
        'AML.M0003' => [
            'controls' => ['A.8.25', 'A.8.27'],
            'fr'       => 'La robustesse du modèle se conçoit pendant le développement, comme un principe '
                . 'd\'ingénierie sécurisée.',
            'en'       => 'Model robustness is designed during development, as a secure engineering principle.',
        ],
        'AML.M0004' => [
            'controls' => ['A.8.6', 'A.8.26'],
            'fr'       => 'Limiter le volume et le rythme des requêtes relève de la gestion des capacités et des '
                . 'exigences de sécurité de l\'application.',
            'en'       => 'Limiting query volume and rate belongs to capacity management and application security '
                . 'requirements.',
        ],
        'AML.M0005' => [
            'controls' => ['A.5.15', 'A.5.18', 'A.8.3'],
            'fr'       => 'Restreindre l\'accès aux registres de modèles et aux données d\'entraînement est du '
                . 'contrôle d\'accès.',
            'en'       => 'Restricting access to model registries and training data is access control.',
        ],
        'AML.M0006' => [
            'controls' => ['A.8.27'],
            'fr'       => 'Combiner plusieurs modèles différents est un choix d\'architecture.',
            'en'       => 'Combining several different models is an architecture choice.',
        ],
        'AML.M0007' => [
            'controls' => ['A.8.25', 'A.8.26'],
            'fr'       => 'Contrôler les données avant l\'entraînement fait partie du cycle de développement et de '
                . 'la validation des entrées.',
            'en'       => 'Screening data before training is part of the development life cycle and input '
                . 'validation.',
        ],
        'AML.M0008' => [
            'controls' => ['A.8.29', 'A.8.32'],
            'fr'       => 'Évaluer le modèle avant la mise en production et après chaque changement correspond aux '
                . 'tests de sécurité et à la gestion des changements.',
            'en'       => 'Evaluating the model before deployment and after each change matches security testing '
                . 'and change management.',
        ],
        'AML.M0009' => [
            'controls' => ['A.8.27'],
            'fr'       => 'Ne pas dépendre d\'un seul capteur est un choix d\'architecture.',
            'en'       => 'Not relying on a single sensor is an architecture choice.',
        ],
        'AML.M0010' => [
            'controls' => ['A.8.26'],
            'fr'       => 'Prétraiter les entrées du modèle est une exigence de sécurité de l\'application.',
            'en'       => 'Preprocessing model inputs is an application security requirement.',
        ],
        'AML.M0011' => [
            'controls' => ['A.8.7', 'A.8.19'],
            'fr'       => 'Empêcher le chargement de code non fiable protège contre les codes malveillants et '
                . 'encadre ce qui s\'installe en production.',
            'en'       => 'Preventing untrusted code loading protects against malware and governs what is '
                . 'installed in production.',
        ],
        'AML.M0012' => [
            'controls' => ['A.8.24'],
            'fr'       => 'Chiffrer les modèles et les données sensibles relève de l\'usage de la cryptographie.',
            'en'       => 'Encrypting models and sensitive data falls under the use of cryptography.',
        ],
        'AML.M0013' => [
            'controls' => ['A.8.19', 'A.8.24'],
            'fr'       => 'La signature vérifiée avant exécution encadre l\'installation de logiciels et repose '
                . 'sur la cryptographie.',
            'en'       => 'Signature checking before execution governs software installation and relies on '
                . 'cryptography.',
        ],
        'AML.M0014' => [
            'controls' => ['A.5.21', 'A.8.19'],
            'fr'       => 'Vérifier l\'intégrité des artefacts reçus relève de la chaîne d\'approvisionnement TIC '
                . 'et de l\'installation en production.',
            'en'       => 'Checking the integrity of received artefacts belongs to the ICT supply chain and '
                . 'installation in production.',
        ],
        'AML.M0015' => [
            'controls' => ['A.8.16', 'A.8.26'],
            'fr'       => 'Détecter et bloquer les entrées malveillantes associe surveillance et exigences de '
                . 'l\'application.',
            'en'       => 'Detecting and blocking adversarial inputs combines monitoring and application '
                . 'requirements.',
        ],
        'AML.M0016' => [
            'controls' => ['A.8.8'],
            'fr'       => 'Rechercher les vulnérabilités, y compris dans les fichiers de modèles, est la gestion '
                . 'des vulnérabilités techniques.',
            'en'       => 'Scanning for vulnerabilities, model files included, is technical vulnerability '
                . 'management.',
        ],
        'AML.M0017' => [
            'controls' => ['A.8.1', 'A.8.27'],
            'fr'       => 'Choisir où servir le modèle (nuage ou équipement en périphérie) touche à l\'architecture '
                . 'et aux terminaux.',
            'en'       => 'Choosing where to serve the model (cloud or edge device) concerns architecture and '
                . 'endpoint devices.',
        ],
        'AML.M0018' => [
            'controls' => ['A.6.3'],
            'fr'       => 'Former les développeurs et les utilisateurs est la sensibilisation et la formation.',
            'en'       => 'Training developers and users is awareness, education and training.',
        ],
        'AML.M0019' => [
            'controls' => ['A.5.15', 'A.8.5', 'A.8.16'],
            'fr'       => 'Authentifier l\'accès au modèle et surveiller les requêtes relève du contrôle d\'accès, '
                . 'de l\'authentification et de la surveillance.',
            'en'       => 'Authenticating model access and monitoring queries belongs to access control, '
                . 'authentication and monitoring.',
        ],
        'AML.M0020' => [
            'controls' => ['A.8.12', 'A.8.26'],
            'fr'       => 'Filtrer requêtes et réponses est une exigence de l\'application qui limite aussi les '
                . 'fuites de données.',
            'en'       => 'Filtering prompts and outputs is an application requirement that also limits data '
                . 'leakage.',
        ],
        'AML.M0021' => [
            'controls' => ['A.8.26'],
            'fr'       => 'Les consignes données au modèle sont des exigences de sécurité de l\'application.',
            'en'       => 'Instructions given to the model are application security requirements.',
        ],
        'AML.M0022' => [
            'controls' => ['A.8.25'],
            'fr'       => 'Aligner le modèle se fait pendant son entraînement, dans le cycle de développement.',
            'en'       => 'Model alignment happens during training, within the development life cycle.',
        ],
        'AML.M0023' => [
            'controls' => ['A.5.9', 'A.5.21'],
            'fr'       => 'La nomenclature de l\'IA est un inventaire des actifs qui éclaire la chaîne '
                . 'd\'approvisionnement.',
            'en'       => 'The AI bill of materials is an asset inventory that informs the supply chain.',
        ],
        'AML.M0024' => [
            'controls' => ['A.8.15', 'A.8.16'],
            'fr'       => 'Journaliser et surveiller le cycle de vie de l\'IA correspond à la journalisation et à '
                . 'la surveillance.',
            'en'       => 'Logging and monitoring the AI life cycle matches logging and monitoring activities.',
        ],
        'AML.M0025' => [
            'controls' => ['A.5.9', 'A.5.33'],
            'fr'       => 'L\'historique des jeux de données est un enregistrement à conserver sur des actifs '
                . 'inventoriés.',
            'en'       => 'Dataset history is a record to keep about inventoried assets.',
        ],
        'AML.M0026' => [
            'controls' => ['A.5.15', 'A.5.18', 'A.8.2'],
            'fr'       => 'Limiter les droits d\'un agent de service relève du contrôle d\'accès et des droits '
                . 'à privilèges.',
            'en'       => 'Limiting a service agent\'s permissions belongs to access control and privileged '
                . 'access rights.',
        ],
        'AML.M0027' => [
            'controls' => ['A.5.15', 'A.5.18'],
            'fr'       => 'Le moindre privilège d\'un agent délégué par un utilisateur est du contrôle d\'accès.',
            'en'       => 'Least privilege for a user-delegated agent is access control.',
        ],
        'AML.M0028' => [
            'controls' => ['A.5.15', 'A.8.3'],
            'fr'       => 'Restreindre ce que les outils d\'un agent peuvent atteindre est une restriction '
                . 'd\'accès à l\'information.',
            'en'       => 'Restricting what an agent\'s tools can reach is information access restriction.',
        ],
        'AML.M0029' => [
            'controls' => ['A.8.26'],
            'fr'       => 'Faire approuver une action par une personne est une exigence de sécurité de '
                . 'l\'application (autorisation des transactions).',
            'en'       => 'Having a person approve an action is an application security requirement '
                . '(authorisation of transactions).',
        ],
        'AML.M0030' => [
            'controls' => ['A.8.26'],
            'fr'       => 'Limiter les outils quand des données non fiables sont en jeu est une exigence de '
                . 'l\'application.',
            'en'       => 'Limiting tools when untrusted data is involved is an application requirement.',
        ],
        'AML.M0031' => [
            'controls' => ['A.8.26'],
            'fr'       => 'Protéger la mémoire persistante d\'un agent est une exigence de sécurité de '
                . 'l\'application.',
            'en'       => 'Protecting an agent\'s persistent memory is an application security requirement.',
        ],
        'AML.M0032' => [
            'controls' => ['A.8.22', 'A.8.27'],
            'fr'       => 'Isoler outils, données et exécution d\'un agent relève du cloisonnement et de '
                . 'l\'architecture.',
            'en'       => 'Isolating an agent\'s tools, data and execution belongs to segregation and '
                . 'architecture.',
        ],
        'AML.M0033' => [
            'controls' => ['A.8.26', 'A.8.28'],
            'fr'       => 'Valider entrées et sorties est une exigence de l\'application et une règle de codage '
                . 'sécurisé.',
            'en'       => 'Validating inputs and outputs is an application requirement and a secure coding rule.',
        ],
        'AML.M0034' => [
            'controls' => ['A.8.5'],
            'fr'       => 'Détecter les hypertrucages protège notamment la vérification biométrique, donc '
                . 'l\'authentification.',
            'en'       => 'Deepfake detection protects biometric verification in particular, hence '
                . 'authentication.',
        ],
        'AML.M0035' => [
            'controls' => ['A.8.8', 'A.8.29'],
            'fr'       => 'Les exercices d\'équipe rouge sont des tests de sécurité qui alimentent la gestion des '
                . 'vulnérabilités.',
            'en'       => 'Red-teaming exercises are security tests that feed vulnerability management.',
        ],
        'AML.M0036' => [
            'controls' => ['A.8.6'],
            'fr'       => 'Borner les ressources consommées par une requête relève de la gestion des capacités.',
            'en'       => 'Bounding the resources a request consumes belongs to capacity management.',
        ],
        'AML.M0037' => [
            'controls' => ['A.5.18', 'A.8.2'],
            'fr'       => 'Empêcher un agent d\'élargir lui-même ses droits relève de la gestion des droits '
                . 'd\'accès et des privilèges.',
            'en'       => 'Preventing an agent from expanding its own authority belongs to access rights and '
                . 'privilege management.',
        ],
        'AML.M0038' => [
            'controls' => ['A.8.16'],
            'fr'       => 'Vérifier en continu que l\'agent reste dans son objectif est une activité de '
                . 'surveillance.',
            'en'       => 'Continuously checking the agent stays on its objective is a monitoring activity.',
        ],
        'AML.M0039' => [
            'controls' => ['A.5.7', 'A.8.16'],
            'fr'       => 'Les leurres surveillés détectent l\'attaquant et renseignent sur la menace.',
            'en'       => 'Monitored decoys detect the adversary and provide threat intelligence.',
        ],
        'AML.M0040' => [
            'controls' => ['A.8.11', 'A.8.12'],
            'fr'       => 'Dégrader les réponses en cas d\'extraction suspectée masque les données et limite les '
                . 'fuites.',
            'en'       => 'Degrading responses when extraction is suspected masks data and limits leakage.',
        ],
        'AML.M0041' => [
            'controls' => ['A.5.34', 'A.8.11'],
            'fr'       => 'Les techniques préservant la vie privée protègent les données personnelles, notamment '
                . 'par masquage.',
            'en'       => 'Privacy-preserving techniques protect personal data, notably through masking.',
        ],
        'AML.M0042' => [
            'controls' => ['A.5.7'],
            'fr'       => 'Un programme de renseignement sur la menace correspond directement à cette mesure.',
            'en'       => 'A threat intelligence programme maps directly to this control.',
        ],
        'AML.M0043' => [
            'controls' => ['A.5.9', 'A.8.10'],
            'fr'       => 'Les ressources créées par un agent sont des actifs à inventorier et à supprimer en fin '
                . 'de vie.',
            'en'       => 'Resources created by an agent are assets to inventory and delete at end of life.',
        ],
    ];

    /**
     * Mesures de l'Annexe A proposées pour une mesure ATLAS (vide si aucune).
     *
     * @return list<string>
     */
    public static function controls(string $mitigationId): array
    {
        return self::MAPPING[$mitigationId]['controls'] ?? [];
    }

    /**
     * Mesures de l'Annexe A proposées pour une liste de mesures ATLAS, sans doublon, triées.
     *
     * @param list<string> $mitigationIds
     * @return list<string>
     */
    public static function controlsFor(array $mitigationIds): array
    {
        $codes = [];
        foreach ($mitigationIds as $id) {
            foreach (self::controls($id) as $code) {
                $codes[$code] = true;
            }
        }
        $codes = array_keys($codes);
        usort($codes, 'strnatcmp');

        return $codes;
    }
}
