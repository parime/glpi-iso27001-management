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

namespace GlpiPlugin\Grcmanager\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;

/**
 * Issue #617 : critères d'incident important du règlement d'exécution (UE) 2024/2690, articles 3 à
 * 14, rappelés sur la qualification d'un incident de sécurité quand ce référentiel est activé. Le
 * plugin ne décide rien : l'équipe compare l'incident aux critères, puis coche « Soumis à NIS2 ».
 *
 * Texte recopié des versions linguistiques officielles française et anglaise du Journal officiel
 * (JO L du 18.10.2024, CELEX 32024R2690) ; réutilisation autorisée avec mention de la source
 * (décision 2011/833/UE). Seule la version publiée au Journal officiel fait foi.
 *
 * Logique pure, sans GLPI.
 */
final class Nis2SignificantIncidentCriteria
{
    /**
     * Article 3, paragraphe 1, points a) à e) : critères communs à toutes les entités concernées.
     *
     * @var array<string, array{fr: string, en: string}>
     */
    public const GENERAL = [
        'a' => [
            'fr' => 'l\'incident a causé ou est susceptible de causer à l\'entité concernée une perte financière '
                . 'directe supérieure à 500 000 EUR ou à 5 % du chiffre d\'affaires annuel total de l\'entité '
                . 'concernée au cours de l\'exercice complet précédent, le montant le plus faible étant retenu;',
            'en' => 'the incident has caused or is capable of causing direct financial loss for the relevant entity '
                . 'that exceeds EUR 500 000 or 5 % of the relevant entity\'s total annual turnover in the preceding '
                . 'financial year, whichever is lower;',
        ],
        'b' => [
            'fr' => 'l\'incident a causé ou est susceptible de provoquer l\'exfiltration de secrets d\'affaires de '
                . 'l\'entité concernée, au sens de l\'article 2, point 1), de la directive (UE) 2016/943;',
            'en' => 'the incident has caused or is capable of causing the exfiltration of trade secrets as set out in '
                . 'Article 2 point (1), of Directive (EU) 2016/943 of the relevant entity;',
        ],
        'c' => [
            'fr' => 'l\'incident a causé ou est susceptible de causer la mort d\'une personne physique;',
            'en' => 'the incident has caused or is capable of causing the death of a natural person;',
        ],
        'd' => [
            'fr' => 'l\'incident a causé ou est susceptible de causer des dommages considérables à la santé d\'une '
                . 'personne physique;',
            'en' => 'the incident has caused or is capable of causing considerable damage to a natural person\'s '
                . 'health;',
        ],
        'e' => [
            'fr' => 'il y a eu un accès non autorisé effectif au réseau et aux systèmes d\'information d\'une entité '
                . 'concernée, qui est suspecté d\'être malveillant et est susceptible de causer une perturbation '
                . 'opérationnelle grave;',
            'en' => 'a successful, suspectedly malicious and unauthorised access to network and information systems '
                . 'occurred, which is capable of causing severe operational disruption;',
        ],
    ];

    /**
     * Article 3, paragraphe 2 : ce qui n'est pas un incident important.
     *
     * @var array{fr: string, en: string}
     */
    public const EXCLUSION = [
        'fr' => 'Les interruptions de service programmées et les conséquences prévues des opérations de maintenance '
            . 'programmées effectuées par les entités concernées ou pour leur compte ne sont pas considérées comme '
            . 'des incidents importants.',
        'en' => 'Scheduled interruptions of service and planned consequences of scheduled maintenance operations '
            . 'carried out by or on behalf of the relevant entities shall not be considered to be significant '
            . 'incidents.',
    ];

    /**
     * Article 4 : incidents récurrents (tous les critères).
     *
     * @var array<string, array{fr: string, en: string}>
     */
    public const RECURRING = [
        'a' => [
            'fr' => 'ils se sont produits au moins deux fois en six mois;',
            'en' => 'they have occurred at least twice within 6 months;',
        ],
        'b' => [
            'fr' => 'ils ont la même cause originelle apparente;',
            'en' => 'they have the same apparent root cause;',
        ],
        'c' => [
            'fr' => 'ils répondent collectivement aux critères énoncés à l\'article 3, paragraphe 1, point a).',
            'en' => 'they collectively meet the criteria set out in Article 3(1)(a).',
        ],
    ];

    /**
     * Articles 5 à 14 : critères propres à chaque type d'entité (un ou plusieurs suffisent).
     *
     * @var array<int, array{title_fr: string, title_en: string, criteria: array<string, array{fr: string,
     *     en: string}>}>
     */
    public const BY_ENTITY = [
        5  => [
            'title_fr' => 'Fournisseurs de services DNS',
            'title_en' => 'DNS service providers',
            'criteria' => [
                'a' => [
                    'fr' => 'un service de résolution de noms de domaine récursif ou faisant autorité est totalement '
                        . 'indisponible pendant plus de 30 minutes;',
                    'en' => 'a recursive or authoritative domain name resolution service is completely unavailable '
                        . 'for more than 30 minutes;',
                ],
                'b' => [
                    'fr' => 'pendant une période de plus d\'une heure, un service de résolution de noms de domaine '
                        . 'récursif ou faisant autorité a un temps de réponse moyen aux demandes DNS supérieur à 10 '
                        . 'secondes;',
                    'en' => 'for a period of more than one hour, the average response time of a recursive or '
                        . 'authoritative domain name resolution service to DNS requests is more than 10 seconds;',
                ],
                'c' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture du service de résolution de nom de domaine faisant autorité '
                        . 'est compromise, sauf dans les cas où les données de moins de 1 000 noms de domaine gérées '
                        . 'par le fournisseur de services DNS, ne représentant pas plus de 1 % des noms de domaine '
                        . 'gérés par ce fournisseur, ne sont pas correctes en raison d\'une mauvaise configuration.',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of the authoritative domain name resolution service is '
                        . 'compromised, except in cases where the data of fewer than 1 000 domain names managed by '
                        . 'the DNS service provider, amounting to no more than 1 % of the domain names managed by the '
                        . 'DNS service provider, are not correct because of misconfiguration.',
                ],
            ],
        ],
        6  => [
            'title_fr' => 'Registres de noms de domaine de premier niveau',
            'title_en' => 'TLD name registries',
            'criteria' => [
                'a' => [
                    'fr' => 'un service de résolution de noms de domaine faisant autorité est totalement indisponible;',
                    'en' => 'an authoritative domain name resolution service is completely unavailable;',
                ],
                'b' => [
                    'fr' => 'pendant une période de plus d\'une heure, un service de résolution de noms de domaine '
                        . 'faisant autorité a un temps de réponse moyen aux demandes DNS supérieur à 10 secondes;',
                    'en' => 'for a period of more than one hour, the average response time of an authoritative domain '
                        . 'name resolution service to DNS requests is more than 10 seconds,',
                ],
                'c' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées au fonctionnement technique du domaine de premier niveau est compromise.',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the technical operation of the TLD is compromised.',
                ],
            ],
        ],
        7  => [
            'title_fr' => 'Fournisseurs de services d\'informatique en nuage',
            'title_en' => 'Cloud computing service providers',
            'criteria' => [
                'a' => [
                    'fr' => 'un service d\'informatique en nuage est totalement indisponible pendant plus de 30 '
                        . 'minutes;',
                    'en' => 'a cloud computing service provided is completely unavailable for more than 30 minutes;',
                ],
                'b' => [
                    'fr' => 'la disponibilité d\'un service d\'informatique en nuage d\'un fournisseur est limitée '
                        . 'pour plus de 5 % des utilisateurs de ce service dans l\'Union, ou pour plus de 1 million '
                        . 'd\'utilisateurs de ce service dans l\'Union, le plus petit nombre étant retenu, pendant '
                        . 'plus d\'une heure;',
                    'en' => 'the availability of a cloud computing service of a provider is limited for more than 5 % '
                        . 'of the cloud computing service\'s users in the Union, or for more than 1 million of the '
                        . 'cloud computing service\'s users in the Union, whichever number is smaller, for a duration '
                        . 'of more than one hour;',
                ],
                'c' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un service d\'informatique en nuage est compromise par '
                        . 'une action suspectée d\'être malveillante,',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a cloud computing service is compromised as a result of a '
                        . 'suspectedly malicious action,',
                ],
                'd' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un service d\'informatique en nuage est compromise, ce '
                        . 'qui a un impact sur plus de 5 % des utilisateurs de ce service dans l\'Union, ou sur plus '
                        . 'de 1 million d\'utilisateurs de ce service dans l\'Union, le plus petit nombre étant '
                        . 'retenu.',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a cloud computing service is compromised with an impact on '
                        . 'more than 5 % of that cloud computing service\'s users in the Union, or on more than 1 '
                        . 'million of that cloud computing service\'s users in the Union, whichever number is smaller.',
                ],
            ],
        ],
        8  => [
            'title_fr' => 'Fournisseurs de services de centres de données',
            'title_en' => 'Data centre service providers',
            'criteria' => [
                'a' => [
                    'fr' => 'un service d\'un centre de données exploité par le fournisseur est totalement '
                        . 'indisponible;',
                    'en' => 'a data centre service of a data centre operated by the provider is completely '
                        . 'unavailable;',
                ],
                'b' => [
                    'fr' => 'la disponibilité d\'un service d\'un centre de données exploité par le fournisseur est '
                        . 'limitée pendant plus d\'une heure;',
                    'en' => 'the availability of a data centre service of a data centre operated by the provider is '
                        . 'limited for a duration of more than one hour;',
                ],
                'c' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un service de centre de données est compromise par une '
                        . 'action suspectée d\'être malveillante,',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a data centre service is compromised as a result of a '
                        . 'suspectedly malicious action;',
                ],
                'd' => [
                    'fr' => 'l\'accès physique à un centre de données exploité par le fournisseur est compromis.',
                    'en' => 'physical access to a data centre operated by the provider is compromised.',
                ],
            ],
        ],
        9  => [
            'title_fr' => 'Fournisseurs de réseaux de diffusion de contenu',
            'title_en' => 'Content delivery network providers',
            'criteria' => [
                'a' => [
                    'fr' => 'un réseau de diffusion de contenu est totalement indisponible pendant plus de 30 minutes;',
                    'en' => 'a content delivery network is completely unavailable for more than 30 minutes;',
                ],
                'b' => [
                    'fr' => 'la disponibilité d\'un réseau de diffusion de contenu est limitée pour plus de 5 % des '
                        . 'utilisateurs de ce réseau dans l\'Union, ou pour plus de 1 million d\'utilisateurs de ce '
                        . 'réseau dans l\'Union, le plus petit nombre étant retenu, pendant plus d\'une heure;',
                    'en' => 'the availability of a content delivery network is limited for more than 5 % of the '
                        . 'content delivery network\'s users in the Union, or for more than 1 million of the content '
                        . 'delivery network\'s users in the Union, whichever number is smaller, for a duration of '
                        . 'more than one hour;',
                ],
                'c' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un réseau de diffusion de contenu est compromise par une '
                        . 'action suspectée d\'être malveillante,',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a content delivery network is compromised as a result of a '
                        . 'suspectedly malicious action;',
                ],
                'd' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un réseau de diffusion de contenu est compromise, ce qui '
                        . 'a un impact sur plus de 5 % des utilisateurs de ce réseau dans l\'Union, ou sur plus de 1 '
                        . 'million d\'utilisateurs de ce réseau dans l\'Union, le plus petit nombre étant retenu.',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a content delivery network is compromised with an impact on '
                        . 'more than 5 % of that content delivery network\'s users in the Union, or on more than 1 '
                        . 'million of that content delivery network\'s users in the Union, whichever number is '
                        . 'smaller.',
                ],
            ],
        ],
        10 => [
            'title_fr' => 'Fournisseurs de services gérés et fournisseurs de services de sécurité gérés',
            'title_en' => 'Managed service providers and managed security service providers',
            'criteria' => [
                'a' => [
                    'fr' => 'un service géré ou un service de sécurité géré est totalement indisponible pendant plus '
                        . 'de 30 minutes;',
                    'en' => 'a managed service or managed security service is completely unavailable for more than 30 '
                        . 'minutes;',
                ],
                'b' => [
                    'fr' => 'la disponibilité d\'un service géré ou d\'un service de sécurité géré est limitée pour '
                        . 'plus de 5 % des utilisateurs de ce service dans l\'Union, ou pour plus de 1 million '
                        . 'd\'utilisateurs de ce service dans l\'Union, le plus petit nombre étant retenu, pendant '
                        . 'plus d\'une heure;',
                    'en' => 'the availability of a managed service or managed security service is limited for more '
                        . 'than 5 % of the service\'s users in the Union, or for more than 1 million of the '
                        . 'service\'s users in the Union, whichever number is smaller, for a duration of more than '
                        . 'one hour;',
                ],
                'c' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un service géré ou d\'un service de sécurité géré est '
                        . 'compromise par une action suspectée d\'être malveillante,',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a managed service or managed security service is compromised '
                        . 'as a result of a suspectedly malicious action;',
                ],
                'd' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un service géré ou d\'un service de sécurité géré est '
                        . 'compromise, ce qui a un impact sur plus de 5 % des utilisateurs de ce service géré ou '
                        . 'service de sécurité géré dans l\'Union, ou sur plus de 1 million d\'utilisateurs de ces '
                        . 'services dans l\'Union, le plus petit nombre étant retenu.',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a managed service or a managed security service, is '
                        . 'compromised with an impact on more than 5 % of that managed service\'s or that managed '
                        . 'security service\'s users in the Union, or on more than 1 million of the service users in '
                        . 'the Union, whichever number is smaller.',
                ],
            ],
        ],
        11 => self::PLATFORMS['marketplace'],
        12 => self::PLATFORMS['search'],
        13 => self::PLATFORMS['social'],
        14 => [
            'title_fr' => 'Fournisseurs de services de confiance',
            'title_en' => 'Trust service providers',
            'criteria' => [
                'a' => [
                    'fr' => 'un service de confiance est totalement indisponible pendant plus de 20 minutes;',
                    'en' => 'a trust service is completely unavailable for more than 20 minutes;',
                ],
                'b' => [
                    'fr' => 'un service de confiance est indisponible pour les utilisateurs ou les parties '
                        . 'utilisatrices pendant plus d\'une heure, le calcul étant effectué sur la base d\'une '
                        . 'semaine civile;',
                    'en' => 'a trust service is unavailable to users, or relying parties, for more than one hour '
                        . 'calculated on a calendar week basis;',
                ],
                'c' => [
                    'fr' => 'plus de 1 % des utilisateurs ou des parties utilisatrices dans l\'Union, ou plus de 200 '
                        . '000 utilisateurs ou parties utilisatrices dans l\'Union, le plus petit nombre étant '
                        . 'retenu, sont touchés par la disponibilité limitée de ce service de confiance;',
                    'en' => 'more than 1 % of the users or relying parties in the Union, or more than 200 000 users '
                        . 'or relying parties in the Union, whichever number is smaller, are impacted by limited '
                        . 'availability of a trust service;',
                ],
                'd' => [
                    'fr' => 'l\'accès physique à une zone où sont situés des réseaux et des systèmes d\'information '
                        . 'et dont l\'accès est limité au personnel de confiance du fournisseur de services de '
                        . 'confiance, ou bien la protection de cet accès physique, est compromis;',
                    'en' => 'physical access to an area where network and information systems are located and to '
                        . 'which access is restricted to trusted personnel of the trust service provider, or the '
                        . 'protection of such physical access, is compromised;',
                ],
                'e' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un service de confiance est compromise, ce qui a un '
                        . 'impact sur plus de 0,1 % des utilisateurs ou des parties utilisatrices, ou sur plus de 100 '
                        . 'utilisateurs ou parties utilisatrices de ce service de confiance dans l\'Union, le plus '
                        . 'petit nombre étant retenu.',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a trust service is compromised with an impact on more than 0,1 '
                        . '% of users or relying parties, or more than 100 of users or relying parties, whichever '
                        . 'number is smaller, of the trust service in the Union.',
                ],
            ],
        ],
    ];

    /**
     * Articles 11 à 13 (places de marché, moteurs de recherche, réseaux sociaux) : même construction,
     * texte officiel propre à chaque article.
     *
     * @var array<string, array{title_fr: string, title_en: string, criteria: array<string, array{fr: string,
     *     en: string}>}>
     */
    private const PLATFORMS = [
        'marketplace' => [
            'title_fr' => 'Fournisseurs de places de marché en ligne',
            'title_en' => 'Providers of online marketplaces',
            'criteria' => [
                'a' => [
                    'fr' => 'une place de marché en ligne est totalement indisponible pour plus de 5 % des '
                        . 'utilisateurs de cette place de marché en ligne dans l\'Union, ou pour plus de 1 million '
                        . 'd\'utilisateurs de cette place de marché en ligne dans l\'Union, le plus petit nombre '
                        . 'étant retenu;',
                    'en' => 'an online marketplace is completely unavailable for more than 5 % of an online '
                        . 'marketplace\'s users in the Union, or for more than 1 million of an online marketplace\'s '
                        . 'users in the Union, whichever number is smaller;',
                ],
                'b' => [
                    'fr' => 'plus de 5 % des utilisateurs d\'une place de marché en ligne dans l\'Union, ou plus de 1 '
                        . 'million d\'utilisateurs d\'une place de marché en ligne dans l\'Union, le plus petit '
                        . 'nombre étant retenu, sont touchés par la disponibilité limitée de cette place de marché en '
                        . 'ligne;',
                    'en' => 'more than 5 % of an online marketplace\'s users in the Union, or more than 1 million of '
                        . 'an online marketplace\'s users in the Union, whichever number is smaller, are impacted by '
                        . 'limited availability of that online marketplace;',
                ],
                'c' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'une place de marché en ligne est compromise par une '
                        . 'action suspectée d\'être malveillante,',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of an online marketplace is compromised as a result of a '
                        . 'suspectedly malicious action;',
                ],
                'd' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'une place de marché en ligne est compromise, ce qui a un '
                        . 'impact sur plus de 5 % des utilisateurs de cette place de marché en ligne dans l\'Union, '
                        . 'ou sur plus de 1 million d\'utilisateurs de cette place de marché en ligne dans l\'Union, '
                        . 'le plus petit nombre étant retenu.',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of an online marketplace is compromised with an impact on more '
                        . 'than 5 % of that online marketplace\'s users in the Union, or on more than 1 million of '
                        . 'that online marketplace\'s users in the Union, whichever number is smaller.',
                ],
            ],
        ],
        'search'      => [
            'title_fr' => 'Fournisseurs de moteurs de recherche en ligne',
            'title_en' => 'Providers of online search engines',
            'criteria' => [
                'a' => [
                    'fr' => 'un moteur de recherche en ligne est totalement indisponible pour plus de 5 % des '
                        . 'utilisateurs de ce moteur de recherche en ligne dans l\'Union, ou pour plus de 1 million '
                        . 'd\'utilisateurs de ce moteur de recherche en ligne dans l\'Union, le plus petit nombre '
                        . 'étant retenu;',
                    'en' => 'an online search engine is completely unavailable for more than 5 % of that online '
                        . 'search engine\'s users in the Union, or for more than 1 million of that online search '
                        . 'engine\'s users in the Union, whichever number is smaller;',
                ],
                'b' => [
                    'fr' => 'plus de 5 % des utilisateurs d\'un moteur de recherche en ligne dans l\'Union, ou plus '
                        . 'de 1 million d\'utilisateurs d\'un moteur de recherche en ligne dans l\'Union, le plus '
                        . 'petit nombre étant retenu, sont touchés par la disponibilité limitée de ce moteur de '
                        . 'recherche en ligne;',
                    'en' => 'more than 5 % of an online search engine\'s users in the Union, or more than 1 million '
                        . 'of an online search engine\'s users in the Union, whichever number is smaller, are '
                        . 'impacted by limited availability of that online search engine;',
                ],
                'c' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un moteur de recherche en ligne est compromise par une '
                        . 'action suspectée d\'être malveillante,',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of an online search engine is compromised as a result of a '
                        . 'suspectedly malicious action;',
                ],
                'd' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'un moteur de recherche en ligne est compromise, ce qui a '
                        . 'un impact sur plus de 5 % des utilisateurs de ce moteur de recherche en ligne dans '
                        . 'l\'Union, ou sur plus de 1 million d\'utilisateurs de ce moteur de recherche en ligne dans '
                        . 'l\'Union, le plus petit nombre étant retenu.',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of an online search engine is compromised with an impact on more '
                        . 'than 5 % of that online search engine\'s users in the Union, or on more than 1 million of '
                        . 'that online search engine\'s users in the Union, whichever number is smaller.',
                ],
            ],
        ],
        'social'      => [
            'title_fr' => 'Fournisseurs de plateformes de services de réseaux sociaux',
            'title_en' => 'Providers of social networking services platforms',
            'criteria' => [
                'a' => [
                    'fr' => 'une plateforme de services de réseaux sociaux est totalement indisponible pour plus de 5 '
                        . '% des utilisateurs de cette plateforme dans l\'Union, ou pour plus de 1 million '
                        . 'd\'utilisateurs de cette plateforme dans l\'Union, le plus petit nombre étant retenu;',
                    'en' => 'a social networking service platform is completely unavailable for more than 5 % of that '
                        . 'social networking service platform\'s users in the Union, or for more than 1 million of '
                        . 'that social networking service platform\'s users in the Union, whichever number is smaller;',
                ],
                'b' => [
                    'fr' => 'plus de 5 % des utilisateurs d\'une plateforme de services de réseaux sociaux dans '
                        . 'l\'Union, ou plus de 1 million d\'utilisateurs d\'une plateforme de services de réseaux '
                        . 'sociaux dans l\'Union, le plus petit nombre étant retenu, sont touchés par la '
                        . 'disponibilité limitée de cette plateforme;',
                    'en' => 'more than 5 % of a social networking service platform\'s users in the Union, or more '
                        . 'than 1 million of a social networking service platform\'s users in the Union, whichever '
                        . 'number is smaller, are impacted by limited availability of that social networking service '
                        . 'platform;',
                ],
                'c' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'une plateforme de services de réseaux sociaux est '
                        . 'compromise par une action suspectée d\'être malveillante,',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a social networking service platform is compromised as a '
                        . 'result of a suspectedly malicious action;',
                ],
                'd' => [
                    'fr' => 'l\'intégrité, la confidentialité ou l\'authenticité des données stockées, transmises ou '
                        . 'traitées liées à la fourniture d\'une plateforme de services de réseaux sociaux est '
                        . 'compromise, ce qui a un impact sur plus de 5 % des utilisateurs de cette plateforme dans '
                        . 'l\'Union, ou sur plus de 1 million d\'utilisateurs de cette plateforme dans l\'Union, le '
                        . 'plus petit nombre étant retenu.',
                    'en' => 'the integrity, confidentiality or authenticity of stored, transmitted or processed data '
                        . 'related to the provision of a social networking service platform is compromised with an '
                        . 'impact on more than 5 % of that social networking service platform\'s users in the Union, '
                        . 'or on more than 1 million of that social networking service platform\'s users in the '
                        . 'Union, whichever number is smaller.',
                ],
            ],
        ],
    ];

    /**
     * Critères prêts à afficher, dans la langue retenue (CatalogLanguage : langue de l'utilisateur si
     * le texte existe, sinon anglais).
     *
     * @return array{general: list<array{point: string, text: string}>, exclusion: string,
     *     recurring: list<array{point: string, text: string}>,
     *     entities: list<array{article: int, title: string, criteria: list<array{point: string, text: string}>}>}
     */
    public static function describe(?string $language = null): array
    {
        $list = static function (array $criteria) use ($language): array {
            $rows = [];
            foreach ($criteria as $point => $criterion) {
                $rows[] = ['point' => (string) $point, 'text' => CatalogLanguage::pick($criterion, '', $language)];
            }

            return $rows;
        };
        $entities = [];
        foreach (self::BY_ENTITY as $article => $entity) {
            $entities[] = [
                'article'  => $article,
                'title'    => CatalogLanguage::pick($entity, 'title_', $language),
                'criteria' => $list($entity['criteria']),
            ];
        }

        return [
            'general'   => $list(self::GENERAL),
            'exclusion' => CatalogLanguage::pick(self::EXCLUSION, '', $language),
            'recurring' => $list(self::RECURRING),
            'entities'  => $entities,
        ];
    }
}
