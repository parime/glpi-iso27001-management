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
 * Issue #1878 : ISO/IEC 23894:2023, lignes directrices (non certifiables) pour gérer les risques liés à
 * l'IA, sur la base de l'ISO 31000.
 *
 * Droits : document protégé (© ISO/IEC 2023). Seuls des numéros d'articles et d'annexes sont repris ;
 * intitulés, questions, thèmes et correspondances sont écrits par ce projet, sans reprise du texte. Numéros
 * vérifiés dans les sommaires publics de TOC_URLS (articles : DIN et VDE ; annexes A et B : Standards
 * Australia). Les articles « généralités » (5.1, 6.1, 6.3.1, 6.4.1, 6.5.1, A.1, B.1) ne sont pas repris.
 */
final class Iso23894CatalogDefaults
{
    public const SOURCE_URL = 'https://www.iso.org/standard/77304.html';

    /** Sommaires publics qui ont servi à vérifier les numéros. */
    public const TOC_URLS = [
        'https://www.din.de/de/mitwirken/normenausschuesse/nia/veroeffentlichungen/'
            . 'wdc-beuth:din21:364902415/toc-3418165/download',
        'https://www.vde-verlag.de/iec-normen/preview-pdf/info_isoiec23894{ed1.0}en.pdf',
        'https://store.standards.org.au/product/as-iso-iec-23894-2023',
    ];

    /** Annexe B : d'où vient le risque. */
    public const GROUP_SOURCE = 'source';

    /** Annexe A : ce que le risque peut toucher. */
    public const GROUP_STAKE = 'stake';

    /** @var array<string, array{fr: string, en: string}> regroupement de ce projet */
    public const THEMES = [
        'frame'   => ['fr' => 'Principes et organisation', 'en' => 'Principles and organisation'],
        'process' => ['fr' => 'Apprécier, traiter et suivre les risques', 'en' => 'Assess, treat and follow up risks'],
    ];

    /** Écrans qu'un article peut citer (liens résolus par front/referentiels.php). */
    public const MODULES = [
        'risks', 'riskcatalog', 'aisystems', 'aisystemrisks', 'aitools', 'policies', 'reviews', 'audits', 'trainings',
        'incidents', 'nonconformities', 'suppliers', 'dpia',
    ];

    /**
     * Article => thème, objet résumé par ce projet, mesures de l'Annexe A ISO 27001 proches (indicatif) et écrans.
     *
     * @var array<int|string, array{theme: string, fr: string, en: string, annex_a: list<string>,
     *     modules: list<string>}>
     */
    public const OBJECTIVES = [
        '4' => [
            'theme'   => 'frame',
            'fr'      => 'Garder quelques règles simples pour les risques d\'IA : associer les bonnes '
                . 'personnes, tenir compte des changements, s\'améliorer.',
            'en'      => 'Keep a few simple rules for AI risks: involve the right people, allow for '
                . 'change, keep improving.',
            'annex_a' => ['A.5.1'],
            'modules' => ['policies'],
        ],
        '5.2' => [
            'theme'   => 'frame',
            'fr'      => 'La direction porte le sujet, donne les moyens et le fait savoir.',
            'en'      => 'Management owns the subject, provides the means and says so.',
            'annex_a' => ['A.5.1', 'A.5.4'],
            'modules' => ['reviews'],
        ],
        '5.3' => [
            'theme'   => 'frame',
            'fr'      => 'Traiter les risques d\'IA avec les autres risques, pas à part.',
            'en'      => 'Handle AI risks together with the other risks, not on the side.',
            'annex_a' => ['A.5.8'],
            'modules' => ['risks'],
        ],
        '5.4.1' => [
            'theme'   => 'frame',
            'fr'      => 'Savoir où l\'IA est utilisée, par qui, et quelles lois et attentes s\'appliquent.',
            'en'      => 'Know where AI is used, by whom, and which laws and expectations apply.',
            'annex_a' => ['A.5.9', 'A.5.31'],
            'modules' => ['aisystems', 'aitools'],
        ],
        '5.4.2' => [
            'theme'   => 'frame',
            'fr'      => 'Écrire et diffuser l\'engagement pris sur les risques d\'IA.',
            'en'      => 'Write down and share the commitment made on AI risks.',
            'annex_a' => ['A.5.1'],
            'modules' => ['policies'],
        ],
        '5.4.3' => [
            'theme'   => 'frame',
            'fr'      => 'Dire qui décide, qui suit et qui rend compte pour chaque système.',
            'en'      => 'State who decides, who follows up and who reports for each system.',
            'annex_a' => ['A.5.2'],
            'modules' => ['aisystems'],
        ],
        '5.4.4' => [
            'theme'   => 'frame',
            'fr'      => 'Prévoir le temps, les compétences et les outils nécessaires.',
            'en'      => 'Plan the time, skills and tools required.',
            'annex_a' => ['A.5.4', 'A.6.3'],
            'modules' => ['trainings'],
        ],
        '5.4.5' => [
            'theme'   => 'frame',
            'fr'      => 'Organiser les échanges avec les personnes concernées et le signalement des problèmes.',
            'en'      => 'Organise exchanges with the people concerned and the reporting of problems.',
            'annex_a' => ['A.6.8'],
            'modules' => ['incidents'],
        ],
        '5.5' => [
            'theme'   => 'frame',
            'fr'      => 'Mettre la démarche en route, avec un calendrier et les décisions attendues.',
            'en'      => 'Put the approach in motion, with a schedule and the decisions expected.',
            'annex_a' => ['A.5.8', 'A.5.37'],
            'modules' => [],
        ],
        '5.6' => [
            'theme'   => 'frame',
            'fr'      => 'Vérifier de temps en temps que la démarche sert vraiment.',
            'en'      => 'Check from time to time that the approach is really useful.',
            'annex_a' => ['A.5.35'],
            'modules' => ['audits', 'reviews'],
        ],
        '5.7.1' => [
            'theme'   => 'frame',
            'fr'      => 'Ajuster la démarche quand l\'organisation ou ses usages de l\'IA changent.',
            'en'      => 'Adjust the approach when the organisation or its uses of AI change.',
            'annex_a' => ['A.5.36'],
            'modules' => ['reviews'],
        ],
        '5.7.2' => [
            'theme'   => 'frame',
            'fr'      => 'Corriger les faiblesses trouvées et garder ce qui marche.',
            'en'      => 'Fix the weaknesses found and keep what works.',
            'annex_a' => ['A.5.27'],
            'modules' => ['nonconformities'],
        ],
        '6.2' => [
            'theme'   => 'process',
            'fr'      => 'Parler des risques d\'IA avec ceux qui les connaissent et ceux qui les subissent.',
            'en'      => 'Talk about AI risks with those who know them and those who bear them.',
            'annex_a' => ['A.6.8'],
            'modules' => ['incidents'],
        ],
        '6.3.2' => [
            'theme'   => 'process',
            'fr'      => 'Choisir ce que l\'appréciation couvre : quel système, quelle étape, quelles décisions.',
            'en'      => 'Choose what the assessment covers: which system, which stage, which decisions.',
            'annex_a' => ['A.5.9'],
            'modules' => ['aisystems'],
        ],
        '6.3.3' => [
            'theme'   => 'process',
            'fr'      => 'Décrire l\'entourage du système : lois, clients, fournisseurs, organisation interne.',
            'en'      => 'Describe what surrounds the system: laws, customers, suppliers, internal organisation.',
            'annex_a' => ['A.5.21', 'A.5.31'],
            'modules' => ['aisystems', 'suppliers'],
        ],
        '6.3.4' => [
            'theme'   => 'process',
            'fr'      => 'Fixer à l\'avance comment on mesure un risque et à partir de quand il n\'est '
                . 'plus acceptable.',
            'en'      => 'Set in advance how a risk is measured and when it stops being acceptable.',
            'annex_a' => ['A.5.12'],
            'modules' => ['risks'],
        ],
        '6.4.2' => [
            'theme'   => 'process',
            'fr'      => 'Chercher, pour chaque système, d\'où peut venir un problème et qui il toucherait.',
            'en'      => 'For each system, look for where a problem could come from and whom it would affect.',
            'annex_a' => ['A.5.7', 'A.5.9', 'A.8.8'],
            'modules' => ['aisystemrisks', 'riskcatalog'],
        ],
        '6.4.3' => [
            'theme'   => 'process',
            'fr'      => 'Estimer la gravité pour l\'organisation, pour les personnes et pour la '
                . 'société, et la probabilité.',
            'en'      => 'Estimate the severity for the organisation, for people and for society, and '
                . 'the likelihood.',
            'annex_a' => ['A.5.7', 'A.8.8'],
            'modules' => ['risks', 'dpia'],
        ],
        '6.4.4' => [
            'theme'   => 'process',
            'fr'      => 'Comparer aux limites fixées et décider ce qui passe en premier.',
            'en'      => 'Compare with the limits set and decide what comes first.',
            'annex_a' => ['A.8.8'],
            'modules' => ['risks'],
        ],
        '6.5.2' => [
            'theme'   => 'process',
            'fr'      => 'Choisir quoi faire du risque : l\'éviter, le réduire, le partager ou l\'accepter.',
            'en'      => 'Choose what to do with the risk: avoid, reduce, share or accept it.',
            'annex_a' => ['A.5.20', 'A.8.26'],
            'modules' => ['risks'],
        ],
        '6.5.3' => [
            'theme'   => 'process',
            'fr'      => 'Écrire les actions, leur responsable et leur date, puis les réaliser.',
            'en'      => 'Write down the actions, who does them and when, then carry them out.',
            'annex_a' => ['A.5.8', 'A.8.32'],
            'modules' => ['risks'],
        ],
        '6.6' => [
            'theme'   => 'process',
            'fr'      => 'Surveiller le système en service et revoir ses risques, surtout après un changement.',
            'en'      => 'Watch the system in use and review its risks, above all after a change.',
            'annex_a' => ['A.5.22', 'A.5.36', 'A.8.16'],
            'modules' => ['aisystemrisks', 'risks'],
        ],
        '6.7' => [
            'theme'   => 'process',
            'fr'      => 'Garder la trace des appréciations et informer ceux qui décident.',
            'en'      => 'Keep a record of the assessments and inform those who decide.',
            'annex_a' => ['A.5.33', 'A.5.37'],
            'modules' => ['risks', 'reviews'],
        ],
    ];

    /**
     * Points de la grille par système d'IA : annexe B (sources) puis annexe A (ce qui peut être touché).
     * `people` : touche directement des personnes. `scenarios` : risques types du catalogue
     * (InfrastructureRiskCatalog). `related` : points proches d'autres référentiels (indicatif).
     *
     * @var array<string, array{group: string, people: bool, title_fr: string, title_en: string, fr: string,
     *     en: string, scenarios: list<string>, related: array<string, list<string>>}>
     */
    public const TOPICS = [
        'B.2' => [
            'group'     => self::GROUP_SOURCE,
            'people'    => false,
            'title_fr'  => 'Situations rencontrées',
            'title_en'  => 'Situations met',
            'fr'        => 'Le système travaille dans des situations variées, changeantes ou mal connues.',
            'en'        => 'The system works in varied, changing or poorly known situations.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.6', 'A.9'],
                FrameworkSelection::AI_ACT => ['9', '15'],
            ],
        ],
        'B.3' => [
            'group'     => self::GROUP_SOURCE,
            'people'    => false,
            'title_fr'  => 'Fonctionnement opaque',
            'title_en'  => 'Opaque operation',
            'fr'        => 'Personne ne sait expliquer comment le système arrive à sa réponse.',
            'en'        => 'Nobody can explain how the system reaches its answer.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.8'],
                FrameworkSelection::AI_ACT => ['13'],
            ],
        ],
        'B.4' => [
            'group'     => self::GROUP_SOURCE,
            'people'    => false,
            'title_fr'  => 'Autonomie du système',
            'title_en'  => 'Autonomy of the system',
            'fr'        => 'Le système agit ou décide avec peu de contrôle humain.',
            'en'        => 'The system acts or decides with little human control.',
            'scenarios' => ['ai_prompt_injection'],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.9'],
                FrameworkSelection::ISO27090 => ['5.3', '6.9'],
                FrameworkSelection::AI_ACT => ['14'],
            ],
        ],
        'B.5' => [
            'group'     => self::GROUP_SOURCE,
            'people'    => false,
            'title_fr'  => 'Apprentissage automatique',
            'title_en'  => 'Machine learning',
            'fr'        => 'L\'apprentissage fausse le modèle, ou ses réponses se dégradent avec le temps.',
            'en'        => 'Training skews the model, or its answers get worse over time.',
            'scenarios' => ['ai_data_poisoning'],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.6', 'A.7'],
                FrameworkSelection::ISO27090 => ['6.2', '6.7', '7.4'],
                FrameworkSelection::AI_ACT => ['10', '15'],
            ],
        ],
        'B.6' => [
            'group'     => self::GROUP_SOURCE,
            'people'    => false,
            'title_fr'  => 'Matériel et hébergement',
            'title_en'  => 'Hardware and hosting',
            'fr'        => 'Une panne, un manque de puissance ou un changement de matériel perturbe le système.',
            'en'        => 'A failure, a lack of power or a hardware change disrupts the system.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.4'],
                FrameworkSelection::AI_ACT => ['15'],
            ],
        ],
        'B.7' => [
            'group'     => self::GROUP_SOURCE,
            'people'    => false,
            'title_fr'  => 'Étapes de la vie du système',
            'title_en'  => 'Stages of the system\'s life',
            'fr'        => 'Une étape a été négligée : conception, tests, mise en service, mises à jour ou '
                . 'retrait.',
            'en'        => 'A stage was neglected: design, tests, go-live, updates or withdrawal.',
            'scenarios' => ['ai_no_inventory', 'ai_supply_chain'],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.6', 'A.10'],
                FrameworkSelection::ISO27090 => ['5.4', '5.5', '7.3'],
                FrameworkSelection::AI_ACT => ['17'],
            ],
        ],
        'B.8' => [
            'group'     => self::GROUP_SOURCE,
            'people'    => false,
            'title_fr'  => 'Technologie récente',
            'title_en'  => 'New technology',
            'fr'        => 'La technologie est trop récente pour que ses limites soient bien connues.',
            'en'        => 'The technology is too new for its limits to be well known.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.6'],
                FrameworkSelection::AI_ACT => ['9'],
            ],
        ],
        'A.2' => [
            'group'     => self::GROUP_STAKE,
            'people'    => false,
            'title_fr'  => 'Responsabilité',
            'title_en'  => 'Accountability',
            'fr'        => 'Personne ne répond clairement des décisions prises avec le système.',
            'en'        => 'Nobody clearly answers for the decisions made with the system.',
            'scenarios' => ['ai_no_inventory'],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.3', 'A.10'],
                FrameworkSelection::ISO27090 => ['5.2'],
                FrameworkSelection::AI_ACT => ['26'],
            ],
        ],
        'A.3' => [
            'group'     => self::GROUP_STAKE,
            'people'    => false,
            'title_fr'  => 'Compétences',
            'title_en'  => 'Skills',
            'fr'        => 'Ceux qui conçoivent ou utilisent le système ne le connaissent pas assez.',
            'en'        => 'Those who design or use the system do not know it well enough.',
            'scenarios' => ['ai_public_services'],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.4'],
                FrameworkSelection::AI_ACT => ['4'],
            ],
        ],
        'A.4' => [
            'group'     => self::GROUP_STAKE,
            'people'    => false,
            'title_fr'  => 'Données d\'apprentissage et de test',
            'title_en'  => 'Training and test data',
            'fr'        => 'Les données sont incomplètes, trop anciennes ou d\'origine douteuse.',
            'en'        => 'The data is incomplete, too old or of doubtful origin.',
            'scenarios' => ['ai_data_poisoning', 'ai_supply_chain'],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.7'],
                FrameworkSelection::ISO27090 => ['5.5', '6.2'],
                FrameworkSelection::AI_ACT => ['10'],
            ],
        ],
        'A.5' => [
            'group'     => self::GROUP_STAKE,
            'people'    => false,
            'title_fr'  => 'Environnement',
            'title_en'  => 'Environment',
            'fr'        => 'Le système consomme beaucoup d\'énergie, d\'eau ou de matériel.',
            'en'        => 'The system uses a lot of energy, water or equipment.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.5'],
            ],
        ],
        'A.6' => [
            'group'     => self::GROUP_STAKE,
            'people'    => true,
            'title_fr'  => 'Équité',
            'title_en'  => 'Fairness',
            'fr'        => 'Des personnes sont moins bien traitées que d\'autres sans raison valable.',
            'en'        => 'Some people are treated worse than others for no good reason.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.5', 'A.7'],
                FrameworkSelection::AI_ACT => ['10', '27'],
            ],
        ],
        'A.7' => [
            'group'     => self::GROUP_STAKE,
            'people'    => false,
            'title_fr'  => 'Corrections et évolutions',
            'title_en'  => 'Fixes and changes',
            'fr'        => 'Le système est difficile à corriger ou à faire évoluer.',
            'en'        => 'The system is hard to fix or to change.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.6'],
                FrameworkSelection::ISO27090 => ['7.3'],
            ],
        ],
        'A.8' => [
            'group'     => self::GROUP_STAKE,
            'people'    => true,
            'title_fr'  => 'Vie privée',
            'title_en'  => 'Privacy',
            'fr'        => 'Des données personnelles sont utilisées à tort, devinées ou dévoilées.',
            'en'        => 'Personal data is misused, guessed or disclosed.',
            'scenarios' => ['ai_public_services', 'ai_sensitive_output'],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.5', 'A.7'],
                FrameworkSelection::ISO27090 => ['6.4', '6.6', '6.8'],
                FrameworkSelection::AI_ACT => ['10', '27'],
            ],
        ],
        'A.9' => [
            'group'     => self::GROUP_STAKE,
            'people'    => false,
            'title_fr'  => 'Fiabilité',
            'title_en'  => 'Reliability',
            'fr'        => 'Le système se trompe dès que la demande sort de l\'ordinaire.',
            'en'        => 'The system gets it wrong as soon as a request is out of the ordinary.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.6'],
                FrameworkSelection::ISO27090 => ['6.3'],
                FrameworkSelection::AI_ACT => ['15'],
            ],
        ],
        'A.10' => [
            'group'     => self::GROUP_STAKE,
            'people'    => true,
            'title_fr'  => 'Sécurité des personnes',
            'title_en'  => 'Safety of people',
            'fr'        => 'Une erreur du système peut blesser quelqu\'un ou causer des dégâts.',
            'en'        => 'An error of the system can hurt someone or cause damage.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.5'],
                FrameworkSelection::AI_ACT => ['9', '14'],
            ],
        ],
        'A.11' => [
            'group'     => self::GROUP_STAKE,
            'people'    => false,
            'title_fr'  => 'Attaques',
            'title_en'  => 'Attacks',
            'fr'        => 'Le système peut être détourné, trompé ou volé.',
            'en'        => 'The system can be hijacked, fooled or stolen.',
            'scenarios' => ['ai_prompt_injection', 'ai_model_theft'],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.6'],
                FrameworkSelection::ISO27090 => ['6.5', '6.9', '6.10'],
                FrameworkSelection::AI_ACT => ['15'],
            ],
        ],
        'A.12' => [
            'group'     => self::GROUP_STAKE,
            'people'    => true,
            'title_fr'  => 'Information des personnes',
            'title_en'  => 'Informing people',
            'fr'        => 'Les personnes ne savent pas qu\'une IA intervient, ou ne comprennent pas son résultat.',
            'en'        => 'People do not know that an AI is involved, or do not understand its result.',
            'scenarios' => [],
            'related'   => [
                FrameworkSelection::ISO42001 => ['A.8'],
                FrameworkSelection::AI_ACT => ['13', '50'],
            ],
        ],
    ];

    /**
     * Articles reliés à une mesure de l'Annexe A ISO 27001.
     *
     * @return list<string>
     */
    public static function objectivesForControl(string $annexACode): array
    {
        return array_map('strval', array_keys(array_filter(
            self::OBJECTIVES,
            static fn (array $objective): bool => in_array($annexACode, $objective['annex_a'], true)
        )));
    }
}
