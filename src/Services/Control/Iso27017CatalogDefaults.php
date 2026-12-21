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
 * Issue #1689 : ISO/IEC 27017:2026, mesures de sécurité de l'information pour les services cloud.
 * La deuxième édition (juillet 2026, remplace l'édition 2015) suit la structure d'ISO/IEC 27002:2022 :
 * ses recommandations propres au cloud complètent les mesures de l'Annexe A d'ISO 27001, qui restent
 * celles du plugin, et elle ajoute quelques mesures propres au cloud, repérées par le préfixe CLD.
 * Son annexe B (informative) traite de la surveillance des services cloud.
 *
 * Droits : document protégé (© ISO/IEC 2026, reproduction interdite sans licence). Seuls les numéros
 * des mesures CLD et de l'annexe sont repris ; leur objet est résumé avec les mots de ce projet,
 * jamais le texte de la norme. La correspondance `annex_a` avec ISO/IEC 27001:2022 est indicative
 * et établie par ce projet. Mention affichée sous la carte ISO/IEC 27017 de
 * templates/referentiels.html.twig. Le texte détenu par l'organisation s'importe à part, en
 * référentiel personnalisé (CSV ou OSCAL).
 */
final class Iso27017CatalogDefaults
{
    use AnnexAObjectivesTrait;

    public const SOURCE_URL = 'https://www.iso.org/standard/27017';

    /**
     * @var array<string, array{fr: string, en: string}> Groupe => objet (mots de ce projet).
     */
    public const GROUPS = [
        'CLD' => ['fr' => 'Mesures propres au cloud', 'en' => 'Cloud-specific controls'],
        'B'   => [
            'fr' => 'Surveillance des services cloud (annexe B)',
            'en' => 'Monitoring of cloud services (Annex B)',
        ],
    ];

    /** Modules du plugin qu'une mesure peut citer (liens résolus par front/referentiels.php). */
    public const MODULES = ['suppliers', 'networkflows', 'incidents', 'policies'];

    /**
     * Mesure => groupe, objet résumé par ce projet (fr, en), mesures de l'Annexe A ISO 27001
     * concernées et modules du plugin qui y répondent.
     *
     * @var array<string, array{group: string, fr: string, en: string, annex_a: list<string>,
     *     modules: list<string>}>
     */
    public const OBJECTIVES = [
        'CLD.5.38' => [
            'group'   => 'CLD',
            'fr'      => 'Répartir et écrire qui, du client ou du fournisseur cloud, assure chaque tâche de '
                . 'sécurité du service.',
            'en'      => 'Split and write down who, the cloud customer or the provider, handles each security '
                . 'task of the service.',
            'annex_a' => ['A.5.2', 'A.5.23'],
            'modules' => ['suppliers', 'policies'],
        ],
        'CLD.5.39' => [
            'group'   => 'CLD',
            'fr'      => 'Convenir des rôles des partenaires qui interviennent dans le service cloud '
                . '(intégrateur, revendeur, auditeur...).',
            'en'      => 'Agree on the roles of the partners involved in the cloud service (integrator, '
                . 'reseller, auditor...).',
            'annex_a' => ['A.5.19', 'A.5.20', 'A.5.23'],
            'modules' => ['suppliers'],
        ],
        'CLD.8.35' => [
            'group'   => 'CLD',
            'fr'      => 'Cloisonner les environnements virtuels des différents clients d\'un même service.',
            'en'      => 'Keep the virtual environments of the different customers of a service apart.',
            'annex_a' => ['A.8.20', 'A.8.22'],
            'modules' => ['networkflows'],
        ],
        'CLD.8.36' => [
            'group'   => 'CLD',
            'fr'      => 'Repérer et bloquer l\'usage de services cloud non autorisés par l\'organisation.',
            'en'      => 'Spot and block the use of cloud services that the organisation has not approved.',
            'annex_a' => ['A.5.23', 'A.8.16', 'A.8.23'],
            'modules' => ['suppliers'],
        ],
        'B' => [
            'group'   => 'B',
            'fr'      => 'Suivre le fonctionnement et la sécurité des services cloud utilisés ou fournis, '
                . 'journaux et alertes compris.',
            'en'      => 'Follow the operation and security of the cloud services used or provided, logs and '
                . 'alerts included.',
            'annex_a' => ['A.5.23', 'A.8.15', 'A.8.16'],
            'modules' => ['incidents'],
        ],
    ];
}
