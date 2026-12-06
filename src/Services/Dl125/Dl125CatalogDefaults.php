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

namespace GlpiPlugin\Grcmanager\Services\Dl125;

use GlpiPlugin\Grcmanager\Services\Control\CatalogLanguage;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;

/**
 * Issue #1255 : déclinaison portugaise de NIS2. Regime Jurídico da Cibersegurança (RJC) approuvé par
 * le Decreto-Lei n.º 125/2025 du 4 décembre 2025 (Diário da República, 1.ª série, n.º 234), précisé
 * par le Regulamento n.º 756/2026 du CNCS (Diário da República, 2.ª série, n.º 118, 22 juin 2026),
 * qui approuve le Quadro Nacional de Referência para a Cibersegurança (QNRCS) et les mesures
 * minimales des entités publiques pertinentes (annexe IV).
 *
 * Catalogue proposé par spyki77 (issue #1255) : 34 exigences, chacune avec ses articles sources
 * (`source`, en portugais, tels que cités) et ses références QNRCS (`qnrcs`). Intitulés et résumés
 * portugais repris du fichier du contributeur ; traductions anglaise et française faites par ce
 * projet. Ils ne remplacent pas le texte publié au Diário da República, seul authentique. Langue
 * affichée : CatalogLanguage (langue de l'utilisateur, sinon anglais, sinon français).
 *
 * Champ d'application (`entities`), d'après les articles cités :
 * - entités essentielles et importantes : toutes les exigences sauf celles de l'annexe IV ;
 * - entités publiques pertinentes (article 7 du RJC), groupes A et B : enregistrement et liste des
 *   actifs exposés (article 35 du RJC, articles 11 et 32 du règlement), notification des incidents
 *   et communication aux destinataires (articles 40 à 44 et 48 du RJC, article 20 du règlement),
 *   supervision et exécution (article 33, n.º 3, du RJC) et mesures de l'annexe IV ; le groupe A
 *   applique aussi celles du groupe B (article 30, n.º 3, du règlement).
 *
 * `annex_a` : correspondance indicative avec l'Annexe A d'ISO/IEC 27001 proposée par le contributeur.
 * `nis2` : renvoi indicatif, établi par ce projet, vers les exigences de la directive (UE) 2022/2555
 * (clés de Nis2CatalogDefaults::REQUIREMENTS).
 *
 * Logique pure, sans GLPI.
 */
final class Dl125CatalogDefaults
{
    public const LAW = 'Decreto-Lei n.º 125/2025';
    public const REGULATION = 'Regulamento n.º 756/2026';
    /** Pages du Diário da República (texte officiel). */
    public const SOURCE_LAW = 'https://diariodarepublica.pt/dr/detalhe/decreto-lei/125-2025-962603401';
    public const SOURCE_REGULATION = 'https://diariodarepublica.pt/dr/detalhe/regulamento/756-2026-1134399056';

    public const CATEGORY_ESSENTIAL = 'essential';
    public const CATEGORY_IMPORTANT = 'important';
    /** Entités públicas relevantes, grupos A et B (article 7 du RJC). */
    public const CATEGORY_PUBLIC_A = 'public_a';
    public const CATEGORY_PUBLIC_B = 'public_b';
    public const CATEGORIES_ENTITY = [
        self::CATEGORY_ESSENTIAL, self::CATEGORY_IMPORTANT, self::CATEGORY_PUBLIC_A, self::CATEGORY_PUBLIC_B,
    ];

    /**
     * Thèmes du catalogue, par numéro.
     *
     * @var array<int, array{pt: string, en: string, fr: string}>
     */
    public const THEMES = [
        1 => [
            'pt' => 'Qualificação, Registo e Governação',
            'en' => 'Qualification, registration and governance',
            'fr' => 'Qualification, enregistrement et gouvernance',
        ],
        2 => [
            'pt' => 'Gestão de Riscos e Medidas Técnicas',
            'en' => 'Risk management and technical measures',
            'fr' => 'Gestion des risques et mesures techniques',
        ],
        3 => [
            'pt' => 'Notificação de Incidentes Significativos',
            'en' => 'Notification of significant incidents',
            'fr' => 'Notification des incidents importants',
        ],
        4 => [
            'pt' => 'Entidades Públicas Relevantes (Anexo IV Reg. 756/2026)',
            'en' => 'Relevant public entities (Annex IV, Reg. 756/2026)',
            'fr' => 'Entités publiques pertinentes (annexe IV du règl. 756/2026)',
        ],
        5 => [
            'pt' => 'Supervisão, Auditoria e Cooperação',
            'en' => 'Supervision, audit and cooperation',
            'fr' => 'Supervision, audit et coopération',
        ],
    ];

    /**
     * Exigences, dans l'ordre du catalogue.
     *
     * @var array<string, array{theme: int, entities: list<string>, pt: string, en: string, fr: string,
     *     summary: array{pt: string, en: string, fr: string}, source: string, qnrcs: list<string>,
     *     nis2: list<string>, annex_a: list<string>}>
     */
    public const MEASURES = [
        'DL125-ART08-1' => [
            'theme'    => 1,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Autoidentificação e atualização na plataforma eletrónica do CNCS (Art. 8.º e Art. 35.º)',
            'en'       => 'Self-identification and updates on the CNCS electronic platform (Art. 8 and Art. 35)',
            'fr'       => 'Auto-identification et mise à jour sur la plateforme électronique du CNCS (art. 8 et '
                . 'art. 35)',
            'summary'  => [
                'pt' => 'Proceder à autoidentificação na plataforma eletrónica do CNCS (MyCiber) no prazo de '
                    . '30/60 dias e manter permanentemente atualizados os dados de identificação, NIF, '
                    . 'contactos, gamas de IP e setores abrangidos.',
                'en' => 'Self-identify on the CNCS electronic platform (MyCiber) within 30/60 days and keep the '
                    . 'identification data, tax number, contacts, IP ranges and sectors concerned permanently up '
                    . 'to date.',
                'fr' => 'S\'auto-identifier sur la plateforme électronique du CNCS (MyCiber) dans un délai de '
                    . '30/60 jours et tenir à jour en permanence les données d\'identification, le numéro fiscal, '
                    . 'les contacts, les plages d\'adresses IP et les secteurs concernés.',
            ],
            'source'   => 'Art. 8.º, n.º 1 e Art. 35.º, n.ºs 1 e 3 do RJC; Art. 8.º e Art. 11.º do Reg. n.º '
                . '756/2026',
            'qnrcs'    => ['GR.CO-3'],
            'nis2'     => [],
            'annex_a'  => ['A.5.1', 'A.5.5', 'A.5.31'],
        ],
        'DL125-ART25-1A' => [
            'theme'    => 1,
            'entities' => ['essential', 'important'],
            'pt'       => 'Aprovação das medidas de gestão de riscos pelos órgãos de direção (Art. 25.º, n.º 1, '
                . 'al. a))',
            'en'       => 'Approval of the risk management measures by the management bodies (Art. 25(1)(a))',
            'fr'       => 'Approbation des mesures de gestion des risques par les organes de direction (art. '
                . '25, n° 1, al. a))',
            'summary'  => [
                'pt' => 'Os órgãos de gestão, direção e administração aprovam formalmente as medidas de gestão '
                    . 'dos riscos de cibersegurança adotadas nos termos do artigo 27.º, assumindo '
                    . 'responsabilidade indelegável exceto num dos seus titulares.',
                'en' => 'The management, direction and administration bodies formally approve the cybersecurity '
                    . 'risk management measures adopted under Article 27, with a responsibility that cannot be '
                    . 'delegated except to one of their members.',
                'fr' => 'Les organes de gestion, de direction et d\'administration approuvent formellement les '
                    . 'mesures de gestion des risques de cybersécurité adoptées en application de l\'article 27, '
                    . 'avec une responsabilité qui ne peut être déléguée qu\'à l\'un de leurs membres.',
            ],
            'source'   => 'Art. 25.º, n.ºs 1, al. a), 2 e 3 do RJC',
            'qnrcs'    => ['GR.FR-1', 'GR.PP-1'],
            'nis2'     => ['20.1'],
            'annex_a'  => ['A.5.1', 'A.5.2', 'A.5.4'],
        ],
        'DL125-ART25-1B' => [
            'theme'    => 1,
            'entities' => ['essential', 'important'],
            'pt'       => 'Supervisão da aplicação das medidas pela direção (Art. 25.º, n.º 1, al. b) e c))',
            'en'       => 'Supervision of the implementation of the measures by the management (Art. 25(1)(b) '
                . 'and (c))',
            'fr'       => 'Supervision de la mise en œuvre des mesures par la direction (art. 25, n° 1, al. b) '
                . 'et c))',
            'summary'  => [
                'pt' => 'Os órgãos de gestão, direção e administração supervisionam a execução das medidas de '
                    . 'gestão dos riscos de cibersegurança e asseguram o cumprimento das medidas de supervisão e '
                    . 'execução determinadas pelo CNCS.',
                'en' => 'The management, direction and administration bodies supervise the implementation of '
                    . 'the cybersecurity risk management measures and ensure compliance with the supervisory and '
                    . 'enforcement measures set by the CNCS.',
                'fr' => 'Les organes de gestion, de direction et d\'administration supervisent la mise en œuvre '
                    . 'des mesures de gestion des risques de cybersécurité et veillent au respect des mesures de '
                    . 'supervision et d\'exécution fixées par le CNCS.',
            ],
            'source'   => 'Art. 25.º, n.º 1, al. b) e c) do RJC',
            'qnrcs'    => ['GR.SP-1', 'GR.SP-3'],
            'nis2'     => ['20.1'],
            'annex_a'  => ['A.5.2', 'A.5.4', 'A.5.35'],
        ],
        'DL125-ART25-1D' => [
            'theme'    => 1,
            'entities' => ['essential', 'important'],
            'pt'       => 'Formação periódica em cibersegurança dos órgãos de direção (Art. 25.º, n.º 1, al. d))',
            'en'       => 'Regular cybersecurity training of the management bodies (Art. 25(1)(d))',
            'fr'       => 'Formation régulière à la cybersécurité des organes de direction (art. 25, n° 1, al. d))',
            'summary'  => [
                'pt' => 'Assegurar a realização regular de ações de formação em cibersegurança para os '
                    . 'titulares dos órgãos de gestão, direção e administração, promovendo uma cultura interna '
                    . 'de gestão de riscos.',
                'en' => 'Ensure regular cybersecurity training for the members of the management, direction and '
                    . 'administration bodies, fostering an internal risk management culture.',
                'fr' => 'Assurer des formations régulières à la cybersécurité pour les membres des organes de '
                    . 'gestion, de direction et d\'administration, en favorisant une culture interne de gestion '
                    . 'des risques.',
            ],
            'source'   => 'Art. 25.º, n.º 1, al. d) do RJC',
            'qnrcs'    => ['PR.FC-2'],
            'nis2'     => ['20.2'],
            'annex_a'  => ['A.5.4', 'A.6.3'],
        ],
        'DL125-ART30-1' => [
            'theme'    => 1,
            'entities' => ['essential', 'important'],
            'pt'       => 'Elaboração e submissão do Relatório Anual de Cibersegurança (Art. 30.º)',
            'en'       => 'Preparation and submission of the annual cybersecurity report (Art. 30)',
            'fr'       => 'Élaboration et transmission du rapport annuel de cybersécurité (art. 30)',
            'summary'  => [
                'pt' => 'Elaborar relatório anual com descrição das atividades de segurança, estatística '
                    . 'trimestral de incidentes, análise de incidentes significativos e melhorias, submetendo-o '
                    . 'ao CNCS até ao último dia útil de janeiro (entidades essenciais) ou mediante solicitação '
                    . '(entidades importantes).',
                'en' => 'Prepare an annual report describing the security activities, quarterly incident '
                    . 'statistics, the analysis of significant incidents and the improvements, and submit it to '
                    . 'the CNCS by the last working day of January (essential entities) or on request (important '
                    . 'entities).',
                'fr' => 'Élaborer un rapport annuel décrivant les activités de sécurité, les statistiques '
                    . 'trimestrielles des incidents, l\'analyse des incidents importants et les améliorations, et '
                    . 'le transmettre au CNCS au plus tard le dernier jour ouvré de janvier (entités '
                    . 'essentielles) ou sur demande (entités importantes).',
            ],
            'source'   => 'Art. 30.º do RJC; Art. 13.º do Reg. n.º 756/2026',
            'qnrcs'    => ['GR.SP-1'],
            'nis2'     => [],
            'annex_a'  => ['A.5.2', 'A.5.5', 'A.5.35'],
        ],
        'DL125-ART31-1' => [
            'theme'    => 1,
            'entities' => ['essential', 'important'],
            'pt'       => 'Designação e comunicação do Responsável de Cibersegurança (Art. 31.º)',
            'en'       => 'Appointment and notification of the cybersecurity officer (Art. 31)',
            'fr'       => 'Désignation et communication du responsable de la cybersécurité (art. 31)',
            'summary'  => [
                'pt' => 'Designar um Responsável de Cibersegurança que integre ou reporte diretamente aos '
                    . 'órgãos de gestão/direção para propor medidas, assegurar a gestão de riscos e elaborar o '
                    . 'relatório anual, comunicando-o ao CNCS no prazo de 20 dias úteis.',
                'en' => 'Appoint a cybersecurity officer who belongs to or reports directly to the management '
                    . 'or direction bodies, to propose measures, ensure risk management and prepare the annual '
                    . 'report, and notify the CNCS within 20 working days.',
                'fr' => 'Désigner un responsable de la cybersécurité, membre des organes de gestion ou de '
                    . 'direction ou rattaché directement à eux, chargé de proposer les mesures, d\'assurer la '
                    . 'gestion des risques et d\'élaborer le rapport annuel, et le communiquer au CNCS dans un '
                    . 'délai de 20 jours ouvrés.',
            ],
            'source'   => 'Art. 31.º do RJC; Art. 14.º do Reg. n.º 756/2026',
            'qnrcs'    => ['GR.FR-3'],
            'nis2'     => ['20.1'],
            'annex_a'  => ['A.5.2', 'A.5.5'],
        ],
        'DL125-ART32-1' => [
            'theme'    => 1,
            'entities' => ['essential', 'important'],
            'pt'       => 'Designação do Ponto de Contacto Permanente 24/7 (Art. 32.º)',
            'en'       => 'Appointment of the permanent 24/7 point of contact (Art. 32)',
            'fr'       => 'Désignation du point de contact permanent 24 h/24, 7 j/7 (art. 32)',
            'summary'  => [
                'pt' => 'Assegurar e comunicar ao CNCS, no prazo de 20 dias úteis, um Ponto de Contacto '
                    . 'Permanente (elemento ou equipa) com disponibilidade contínua 24/7 em períodos de ativação '
                    . 'e meios de contacto principais e alternativos.',
                'en' => 'Provide and notify to the CNCS, within 20 working days, a permanent point of contact '
                    . '(a person or a team) available 24/7 during activation periods, with main and alternative '
                    . 'means of contact.',
                'fr' => 'Assurer et communiquer au CNCS, dans un délai de 20 jours ouvrés, un point de contact '
                    . 'permanent (une personne ou une équipe) disponible 24 h/24 et 7 j/7 pendant les périodes '
                    . 'd\'activation, avec des moyens de contact principaux et de secours.',
            ],
            'source'   => 'Art. 32.º do RJC; Art. 15.º do Reg. n.º 756/2026',
            'qnrcs'    => ['GR.FR-3', 'RS.NC-1'],
            'nis2'     => [],
            'annex_a'  => ['A.5.2', 'A.5.5', 'A.5.24'],
        ],
        'DL125-ART35-1C' => [
            'theme'    => 1,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Comunicação anual da Lista de Ativos Publicamente Acessíveis (Art. 35.º, n.º 1, al. c))',
            'en'       => 'Annual notification of the list of publicly accessible assets (Art. 35(1)(c))',
            'fr'       => 'Communication annuelle de la liste des actifs accessibles publiquement (art. 35, n° '
                . '1, al. c))',
            'summary'  => [
                'pt' => 'Manter e comunicar anualmente ao CNCS (até 31 de janeiro), através da plataforma '
                    . 'eletrónica, a lista classificada (grau Reservado) de todos os ativos diretamente '
                    . 'acessíveis pela Internet, incluindo IPs, FQDNs, software, versões e dependências.',
                'en' => 'Keep and send to the CNCS every year (by 31 January), through the electronic platform, '
                    . 'the classified list (Restricted level) of all assets directly reachable from the '
                    . 'Internet, including IP addresses, FQDNs, software, versions and dependencies.',
                'fr' => 'Tenir à jour et transmettre chaque année au CNCS (avant le 31 janvier), par la '
                    . 'plateforme électronique, la liste classifiée (niveau Diffusion restreinte) de tous les '
                    . 'actifs directement accessibles depuis Internet, avec adresses IP, FQDN, logiciels, '
                    . 'versions et dépendances.',
            ],
            'source'   => 'Art. 35.º, n.º 1, al. c) do RJC; Art. 32.º do Reg. n.º 756/2026',
            'qnrcs'    => ['ID.GA-1', 'ID.GA-2', 'ID.GA-3'],
            'nis2'     => ['21.2.i'],
            'annex_a'  => ['A.5.9', 'A.5.12', 'A.8.9'],
        ],
        'DL125-ART26-1' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Abordagem sistémica e proporcional de gestão de riscos (Art. 26.º)',
            'en'       => 'Systemic and proportionate approach to risk management (Art. 26)',
            'fr'       => 'Approche systémique et proportionnée de la gestion des risques (art. 26)',
            'summary'  => [
                'pt' => 'Adotar medidas técnicas, operacionais e organizativas adequadas e proporcionais à '
                    . 'matriz de risco setorial e dimensão da entidade, protegendo todos os ativos e o ambiente '
                    . 'físico que suportam serviços essenciais.',
                'en' => 'Adopt technical, operational and organisational measures that are appropriate and '
                    . 'proportionate to the sector risk matrix and the size of the entity, protecting all the '
                    . 'assets and the physical environment that support essential services.',
                'fr' => 'Adopter des mesures techniques, opérationnelles et organisationnelles adaptées et '
                    . 'proportionnées à la matrice des risques du secteur et à la taille de l\'entité, en '
                    . 'protégeant tous les actifs et l\'environnement physique qui soutiennent les services '
                    . 'essentiels.',
            ],
            'source'   => 'Art. 26.º, n.ºs 1 a 5 do RJC; Art. 28.º e 30.º do Reg. n.º 756/2026',
            'qnrcs'    => ['GR.GR-2', 'GR.GR-5'],
            'nis2'     => ['21.2.a'],
            'annex_a'  => ['A.5.1', 'A.5.8', 'A.7.1'],
        ],
        'DL125-ART27-1A' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Políticas e procedimentos de tratamento de incidentes (Art. 27.º, n.º 1, al. a))',
            'en'       => 'Incident handling policies and procedures (Art. 27(1)(a))',
            'fr'       => 'Politiques et procédures de traitement des incidents (art. 27, n° 1, al. a))',
            'summary'  => [
                'pt' => 'Implementar processos documentados para prevenção, deteção, análise, contenção, '
                    . 'resposta e recuperação de incidentes de cibersegurança, alinhados com a taxonomia '
                    . 'nacional do CNCS.',
                'en' => 'Implement documented processes for the prevention, detection, analysis, containment, '
                    . 'response and recovery of cybersecurity incidents, in line with the national taxonomy of '
                    . 'the CNCS.',
                'fr' => 'Mettre en place des processus documentés de prévention, de détection, d\'analyse, de '
                    . 'confinement, de réponse et de rétablissement après les incidents de cybersécurité, '
                    . 'conformes à la taxonomie nationale du CNCS.',
            ],
            'source'   => 'Art. 27.º, n.º 1, al. a) do RJC',
            'qnrcs'    => ['GR.PP-2', 'DE.AE-1', 'RS.GI-1', 'RS.MI-1'],
            'nis2'     => ['21.2.b'],
            'annex_a'  => ['A.5.24', 'A.5.25', 'A.5.26', 'A.5.27', 'A.5.28', 'A.8.16'],
        ],
        'DL125-ART27-1B' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Continuidade das atividades, cópias de segurança e gestão de crises (Art. 27.º, n.º '
                . '1, al. b))',
            'en'       => 'Business continuity, backups and crisis management (Art. 27(1)(b))',
            'fr'       => 'Continuité des activités, sauvegardes et gestion de crise (art. 27, n° 1, al. b))',
            'summary'  => [
                'pt' => 'Estabelecer planos de continuidade de negócio, recuperação de desastres, gestão de '
                    . 'crises e realização/teste periódico de cópias de segurança armazenadas em sistemas '
                    . 'segregados e redundantes.',
                'en' => 'Establish business continuity, disaster recovery and crisis management plans, and make '
                    . 'and regularly test backups stored on segregated and redundant systems.',
                'fr' => 'Établir des plans de continuité d\'activité, de reprise après sinistre et de gestion de '
                    . 'crise, et réaliser et tester régulièrement des sauvegardes stockées sur des systèmes '
                    . 'séparés et redondants.',
            ],
            'source'   => 'Art. 27.º, n.º 1, al. b) do RJC',
            'qnrcs'    => ['GR.CO-5', 'GR.PP-3', 'PR.SD-5', 'PR.RI-4', 'RC.PR-1'],
            'nis2'     => ['21.2.c'],
            'annex_a'  => ['A.5.29', 'A.5.30', 'A.8.13', 'A.8.14'],
        ],
        'DL125-ART27-1C' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Segurança da cadeia de abastecimento e fornecedores diretos (Art. 27.º, n.º 1, al. '
                . 'c) e Art. 28.º)',
            'en'       => 'Security of the supply chain and of direct suppliers (Art. 27(1)(c) and Art. 28)',
            'fr'       => 'Sécurité de la chaîne d\'approvisionnement et des fournisseurs directs (art. 27, n° '
                . '1, al. c) et art. 28)',
            'summary'  => [
                'pt' => 'Avaliar vulnerabilidades e práticas de segurança de fornecedores diretos e prestadores '
                    . 'de serviços TIC, integrar cláusulas de cibersegurança nos contratos e cumprir as decisões '
                    . 'de restrição/exclusão de equipamentos de elevado risco.',
                'en' => 'Assess the vulnerabilities and security practices of direct suppliers and ICT service '
                    . 'providers, include cybersecurity clauses in the contracts and comply with the decisions '
                    . 'restricting or excluding high-risk equipment.',
                'fr' => 'Évaluer les vulnérabilités et les pratiques de sécurité des fournisseurs directs et '
                    . 'des prestataires de services TIC, intégrer des clauses de cybersécurité dans les contrats '
                    . 'et respecter les décisions de restriction ou d\'exclusion des équipements à haut risque.',
            ],
            'source'   => 'Art. 18.º, Art. 27.º, n.º 1, al. c) e Art. 28.º do RJC',
            'qnrcs'    => ['GR.CA-1', 'GR.CA-5', 'GR.CA-7'],
            'nis2'     => ['21.2.d'],
            'annex_a'  => ['A.5.19', 'A.5.20', 'A.5.21', 'A.5.22', 'A.5.23'],
        ],
        'DL125-ART27-1D' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Segurança na aquisição, desenvolvimento, manutenção e vulnerabilidades (Art. 27.º, '
                . 'n.º 1, al. d))',
            'en'       => 'Security in acquisition, development and maintenance, and vulnerability handling '
                . '(Art. 27(1)(d))',
            'fr'       => 'Sécurité de l\'acquisition, du développement et de la maintenance, et gestion des '
                . 'vulnérabilités (art. 27, n° 1, al. d))',
            'summary'  => [
                'pt' => 'Aplicar segurança desde a conceção na aquisição, desenvolvimento e manutenção de redes '
                    . 'e sistemas de informação, incluindo gestão de alterações, aplicação atempada de '
                    . 'atualizações (patches) e tratamento/divulgação coordenada de vulnerabilidades.',
                'en' => 'Apply security by design in the acquisition, development and maintenance of network '
                    . 'and information systems, including change management, timely installation of updates '
                    . '(patches) and coordinated handling and disclosure of vulnerabilities.',
                'fr' => 'Appliquer la sécurité dès la conception dans l\'acquisition, le développement et la '
                    . 'maintenance des réseaux et systèmes d\'information, y compris la gestion des changements, '
                    . 'l\'application rapide des mises à jour (correctifs) et le traitement et la divulgation '
                    . 'coordonnée des vulnérabilités.',
            ],
            'source'   => 'Art. 27.º, n.º 1, al. d) e Art. 38.º do RJC',
            'qnrcs'    => ['ID.GA-7', 'ID.GA-9', 'ID.AR-1', 'ID.AR-7', 'PR.SP-4'],
            'nis2'     => ['21.2.e'],
            'annex_a'  => ['A.8.8', 'A.8.9', 'A.8.19', 'A.8.25', 'A.8.27', 'A.8.28', 'A.8.29', 'A.8.31', 'A.8.32'],
        ],
        'DL125-ART27-1E' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Avaliação da eficácia das medidas de gestão de riscos (Art. 27.º, n.º 1, al. e))',
            'en'       => 'Assessment of the effectiveness of the risk management measures (Art. 27(1)(e))',
            'fr'       => 'Évaluation de l\'efficacité des mesures de gestion des risques (art. 27, n° 1, al. e))',
            'summary'  => [
                'pt' => 'Implementar políticas, indicadores, auditorias internas/independentes e exercícios '
                    . 'técnicos para avaliar periodicamente a eficácia das medidas de gestão dos riscos de '
                    . 'cibersegurança.',
                'en' => 'Implement policies, indicators, internal or independent audits and technical exercises '
                    . 'to regularly assess the effectiveness of the cybersecurity risk management measures.',
                'fr' => 'Mettre en place des politiques, des indicateurs, des audits internes ou indépendants '
                    . 'et des exercices techniques pour évaluer régulièrement l\'efficacité des mesures de '
                    . 'gestion des risques de cybersécurité.',
            ],
            'source'   => 'Art. 27.º, n.º 1, al. e) do RJC',
            'qnrcs'    => ['GR.SP-2', 'GR.SP-3', 'ID.MC-2', 'ID.MC-3'],
            'nis2'     => ['21.2.f'],
            'annex_a'  => ['A.5.35', 'A.5.36', 'A.8.8'],
        ],
        'DL125-ART27-1F' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Práticas básicas de ciber-higiene e formação do pessoal (Art. 27.º, n.º 1, al. f))',
            'en'       => 'Basic cyber hygiene practices and staff training (Art. 27(1)(f))',
            'fr'       => 'Pratiques de base de cyberhygiène et formation du personnel (art. 27, n° 1, al. f))',
            'summary'  => [
                'pt' => 'Assegurar programas contínuos de sensibilização, exercícios (incluindo simulações de '
                    . 'phishing) e práticas básicas de ciber-higiene abrangendo todos os trabalhadores e órgãos '
                    . 'máximos de gestão.',
                'en' => 'Ensure continuous awareness programmes, exercises (including phishing simulations) and '
                    . 'basic cyber hygiene practices covering all workers and the top management bodies.',
                'fr' => 'Assurer des programmes de sensibilisation continus, des exercices (dont des '
                    . 'simulations d\'hameçonnage) et des pratiques de base de cyberhygiène pour l\'ensemble des '
                    . 'travailleurs et les plus hauts organes de direction.',
            ],
            'source'   => 'Art. 27.º, n.º 1, al. f) do RJC',
            'qnrcs'    => ['PR.FC-1', 'PR.FC-2'],
            'nis2'     => ['21.2.g'],
            'annex_a'  => ['A.6.3', 'A.8.7'],
        ],
        'DL125-ART27-1G' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Políticas e procedimentos de utilização de criptografia e cifragem (Art. 27.º, n.º '
                . '1, al. g))',
            'en'       => 'Policies and procedures for the use of cryptography and encryption (Art. 27(1)(g))',
            'fr'       => 'Politiques et procédures d\'utilisation de la cryptographie et du chiffrement (art. '
                . '27, n° 1, al. g))',
            'summary'  => [
                'pt' => 'Definir e aplicar políticas e mecanismos criptográficos adequados para proteger a '
                    . 'confidencialidade, autenticidade e integridade dos dados em repouso e em trânsito.',
                'en' => 'Define and apply appropriate cryptographic policies and mechanisms to protect the '
                    . 'confidentiality, authenticity and integrity of data at rest and in transit.',
                'fr' => 'Définir et appliquer des politiques et des mécanismes cryptographiques adaptés pour '
                    . 'protéger la confidentialité, l\'authenticité et l\'intégrité des données au repos et en '
                    . 'transit.',
            ],
            'source'   => 'Art. 27.º, n.º 1, al. g) do RJC',
            'qnrcs'    => ['PR.SD-1', 'PR.SD-2'],
            'nis2'     => ['21.2.h'],
            'annex_a'  => ['A.8.24'],
        ],
        'DL125-ART27-1H' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Segurança dos recursos humanos, controlo de acessos e gestão de ativos (Art. 27.º, '
                . 'n.º 1, al. h))',
            'en'       => 'Human resources security, access control and asset management (Art. 27(1)(h))',
            'fr'       => 'Sécurité des ressources humaines, contrôle d\'accès et gestion des actifs (art. 27, '
                . 'n° 1, al. h))',
            'summary'  => [
                'pt' => 'Garantir segurança no ciclo de vida dos recursos humanos (admissão, alteração, '
                    . 'cessação), inventário e classificação de ativos, e controlo de acessos baseado nos '
                    . 'princípios do menor privilégio e segregação de funções.',
                'en' => 'Ensure security throughout the human resources life cycle (joining, change, leaving), '
                    . 'asset inventory and classification, and access control based on the principles of least '
                    . 'privilege and segregation of duties.',
                'fr' => 'Assurer la sécurité tout au long du cycle de vie des ressources humaines (arrivée, '
                    . 'changement, départ), l\'inventaire et la classification des actifs, et un contrôle d\'accès '
                    . 'fondé sur le moindre privilège et la séparation des tâches.',
            ],
            'source'   => 'Art. 27.º, n.º 1, al. h) do RJC',
            'qnrcs'    => ['GR.FR-4', 'ID.GA-1', 'ID.GA-2', 'ID.GA-5', 'PR.GA-1', 'PR.GA-5'],
            'nis2'     => ['21.2.i'],
            'annex_a'  => [
                'A.5.9', 'A.5.10', 'A.5.11', 'A.5.12', 'A.5.15', 'A.5.16', 'A.5.18', 'A.6.1', 'A.6.2', 'A.6.5',
                'A.8.2', 'A.8.3',
            ],
        ],
        'DL125-ART27-1I' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Autenticação multifator (MFA) e comunicações seguras de emergência (Art. 27.º, n.º '
                . '1, al. i))',
            'en'       => 'Multi-factor authentication (MFA) and secured emergency communications (Art. 27(1)(i))',
            'fr'       => 'Authentification multifacteur (MFA) et communications d\'urgence sécurisées (art. 27, '
                . 'n° 1, al. i))',
            'summary'  => [
                'pt' => 'Implementar autenticação multifator (MFA) ou autenticação contínua nos acessos '
                    . 'remotos, contas privilegiadas e sistemas críticos, bem como soluções de comunicações '
                    . 'seguras e sistemas seguros de comunicações de emergência.',
                'en' => 'Implement multi-factor authentication (MFA) or continuous authentication for remote '
                    . 'access, privileged accounts and critical systems, as well as secured communication '
                    . 'solutions and secured emergency communication systems.',
                'fr' => 'Mettre en place l\'authentification multifacteur (MFA) ou l\'authentification continue '
                    . 'pour les accès distants, les comptes à privilèges et les systèmes critiques, ainsi que '
                    . 'des solutions de communication sécurisées et des systèmes sécurisés de communication '
                    . 'd\'urgence.',
            ],
            'source'   => 'Art. 27.º, n.º 1, al. i) do RJC',
            'qnrcs'    => ['PR.GA-3', 'PR.GA-7', 'PR.RI-1'],
            'nis2'     => ['21.2.j'],
            'annex_a'  => ['A.5.14', 'A.5.17', 'A.8.5', 'A.8.20', 'A.8.21', 'A.8.22'],
        ],
        'DL125-ART27-2' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Adoção imediata de medidas corretivas de falhas ou omissões (Art. 27.º, n.º 2)',
            'en'       => 'Immediate corrective measures for failures or omissions (Art. 27(2))',
            'fr'       => 'Adoption immédiate de mesures correctives des défaillances ou omissions (art. 27, n° 2)',
            'summary'  => [
                'pt' => 'Adotar, sem demora injustificada, todas as medidas de cibersegurança corretivas '
                    . 'necessárias, adequadas e proporcionais para suprir falhas ou omissões detetadas no '
                    . 'cumprimento das medidas obrigatórias.',
                'en' => 'Adopt without undue delay all the necessary, appropriate and proportionate corrective '
                    . 'cybersecurity measures to remedy failures or omissions found in the compliance with the '
                    . 'mandatory measures.',
                'fr' => 'Adopter sans retard injustifié toutes les mesures correctives de cybersécurité '
                    . 'nécessaires, adaptées et proportionnées pour remédier aux défaillances ou omissions '
                    . 'constatées dans le respect des mesures obligatoires.',
            ],
            'source'   => 'Art. 27.º, n.º 2 do RJC',
            'qnrcs'    => ['ID.MC-3'],
            'nis2'     => [],
            'annex_a'  => ['A.5.36', 'A.8.8'],
        ],
        'DL125-ART29-1' => [
            'theme'    => 2,
            'entities' => ['essential', 'important'],
            'pt'       => 'Análise periódica de riscos e gestão documentada do risco residual (Art. 29.º)',
            'en'       => 'Regular risk analysis and documented management of the residual risk (Art. 29)',
            'fr'       => 'Analyse régulière des risques et gestion documentée du risque résiduel (art. 29)',
            'summary'  => [
                'pt' => 'Realizar análise e gestão de riscos (pelo menos anualmente e após alerta de risco '
                    . 'emergente pelo CNCS) sobre todos os ativos que suportam serviços essenciais, documentando '
                    . 'o tratamento dos riscos residuais.',
                'en' => 'Carry out a risk analysis and management (at least once a year and after an emerging '
                    . 'risk alert from the CNCS) on all the assets that support essential services, documenting '
                    . 'the treatment of the residual risks.',
                'fr' => 'Réaliser une analyse et une gestion des risques (au moins une fois par an et après une '
                    . 'alerte de risque émergent du CNCS) sur tous les actifs qui soutiennent les services '
                    . 'essentiels, en documentant le traitement des risques résiduels.',
            ],
            'source'   => 'Art. 29.º do RJC; Art. 31.º do Reg. n.º 756/2026',
            'qnrcs'    => ['ID.AR-3', 'ID.AR-4', 'ID.AR-5', 'ID.AR-6'],
            'nis2'     => ['21.2.a'],
            'annex_a'  => ['A.5.1', 'A.5.8', 'A.5.37'],
        ],
        'DL125-ART40-1' => [
            'theme'    => 3,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Identificação e notificação obrigatória de incidentes significativos (Art. 40.º e '
                . 'Art. 41.º)',
            'en'       => 'Identification and mandatory notification of significant incidents (Art. 40 and Art. '
                . '41)',
            'fr'       => 'Identification et notification obligatoire des incidents importants (art. 40 et art. '
                . '41)',
            'summary'  => [
                'pt' => 'Avaliar o impacto dos incidentes segundo os parâmetros legais (utilizadores afetados, '
                    . 'duração, gravidade e impacto socioeconómico) e submeter na plataforma eletrónica do CNCS '
                    . 'as notificações obrigatórias (salvo resolução nas primeiras 2 horas, caso em que apenas '
                    . 'se envia a notificação de fim de impacto).',
                'en' => 'Assess the impact of incidents against the legal criteria (users affected, duration, '
                    . 'severity and socio-economic impact) and submit the mandatory notifications on the CNCS '
                    . 'electronic platform (unless the incident is resolved within the first 2 hours, in which '
                    . 'case only the end-of-impact notification is sent).',
                'fr' => 'Évaluer l\'impact des incidents selon les critères légaux (utilisateurs touchés, durée, '
                    . 'gravité et impact socio-économique) et transmettre les notifications obligatoires sur la '
                    . 'plateforme électronique du CNCS (sauf résolution dans les 2 premières heures : seule la '
                    . 'notification de fin d\'impact est alors envoyée).',
            ],
            'source'   => 'Art. 40.º e Art. 41.º do RJC; Art. 20.º do Reg. n.º 756/2026',
            'qnrcs'    => ['DE.AE-3', 'DE.AE-6', 'RS.NC-1'],
            'nis2'     => ['23.4.a'],
            'annex_a'  => ['A.5.5', 'A.5.24', 'A.5.25'],
        ],
        'DL125-ART42-1' => [
            'theme'    => 3,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Notificação inicial (alerta precoce) até 24 horas (Art. 42.º, n.ºs 1 e 2)',
            'en'       => 'Initial notification (early warning) within 24 hours (Art. 42(1) and (2))',
            'fr'       => 'Notification initiale (alerte précoce) sous 24 heures (art. 42, n° 1 et 2)',
            'summary'  => [
                'pt' => 'Submeter ao CNCS a notificação inicial sem demora injustificada e no prazo máximo de '
                    . '24 horas após a verificação de um incidente significativo, indicando data/hora, descrição '
                    . 'segundo a taxonomia nacional, estimativa de impacto e contacto.',
                'en' => 'Submit the initial notification to the CNCS without undue delay and at the latest 24 '
                    . 'hours after a significant incident is detected, with the date and time, a description '
                    . 'according to the national taxonomy, an estimated impact and a contact.',
                'fr' => 'Transmettre au CNCS la notification initiale sans retard injustifié et au plus tard 24 '
                    . 'heures après la constatation d\'un incident important, avec la date et l\'heure, une '
                    . 'description selon la taxonomie nationale, une estimation de l\'impact et un contact.',
            ],
            'source'   => 'Art. 42.º, n.ºs 1 e 2 do RJC',
            'qnrcs'    => ['RS.NC-1'],
            'nis2'     => ['23.4.a'],
            'annex_a'  => ['A.5.5', 'A.5.24', 'A.5.26'],
        ],
        'DL125-ART42-3' => [
            'theme'    => 3,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Atualização da notificação inicial até 72 horas (Art. 42.º, n.º 3)',
            'en'       => 'Update of the initial notification within 72 hours (Art. 42(3))',
            'fr'       => 'Mise à jour de la notification initiale sous 72 heures (art. 42, n° 3)',
            'summary'  => [
                'pt' => 'Enviar ao CNCS, até 72 horas após a verificação do incidente significativo, uma '
                    . 'atualização da notificação inicial contendo uma avaliação inicial da gravidade, do '
                    . 'impacto e, quando disponíveis, dos indicadores de compromisso/exposição a riscos.',
                'en' => 'Send the CNCS, within 72 hours after the significant incident is detected, an update '
                    . 'of the initial notification with an initial assessment of the severity, the impact and, '
                    . 'where available, the indicators of compromise.',
                'fr' => 'Envoyer au CNCS, dans les 72 heures suivant la constatation de l\'incident important, '
                    . 'une mise à jour de la notification initiale avec une première évaluation de la gravité, '
                    . 'de l\'impact et, s\'ils sont disponibles, des indicateurs de compromission.',
            ],
            'source'   => 'Art. 42.º, n.º 3 do RJC',
            'qnrcs'    => ['RS.AI-4', 'RS.NC-1'],
            'nis2'     => ['23.4.b'],
            'annex_a'  => ['A.5.5', 'A.5.24', 'A.5.26'],
        ],
        'DL125-ART43-1' => [
            'theme'    => 3,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Notificação do fim de impacto significativo até 24 horas (Art. 43.º)',
            'en'       => 'Notification of the end of the significant impact within 24 hours (Art. 43)',
            'fr'       => 'Notification de la fin de l\'impact important sous 24 heures (art. 43)',
            'summary'  => [
                'pt' => 'Submeter ao CNCS, sem demora injustificada e dentro do prazo de 24 horas após o fim do '
                    . 'impacto significativo, a respetiva notificação com as medidas de resolução aplicadas, '
                    . 'impacto verificado e tempo estimado para recuperação total.',
                'en' => 'Submit to the CNCS, without undue delay and within 24 hours after the end of the '
                    . 'significant impact, the corresponding notification with the resolution measures applied, '
                    . 'the impact observed and the estimated time to full recovery.',
                'fr' => 'Transmettre au CNCS, sans retard injustifié et dans les 24 heures suivant la fin de '
                    . 'l\'impact important, la notification correspondante avec les mesures de résolution '
                    . 'appliquées, l\'impact constaté et le délai estimé de rétablissement complet.',
            ],
            'source'   => 'Art. 43.º do RJC',
            'qnrcs'    => ['RC.PR-6', 'RC.CO-1'],
            'nis2'     => [],
            'annex_a'  => ['A.5.5', 'A.5.26', 'A.5.30'],
        ],
        'DL125-ART44-1' => [
            'theme'    => 3,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Relatório final no prazo de 30 dias úteis e relatórios intercalares (Art. 44.º)',
            'en'       => 'Final report within 30 working days and interim reports (Art. 44)',
            'fr'       => 'Rapport final sous 30 jours ouvrés et rapports intermédiaires (art. 44)',
            'summary'  => [
                'pt' => 'Submeter ao CNCS o relatório final no prazo de 30 dias úteis após a notificação do fim '
                    . 'de impacto significativo (incluindo causa raiz, medidas mitigadoras e impacto residual), '
                    . 'ou apresentar relatórios intercalares semanais caso o incidente persista.',
                'en' => 'Submit the final report to the CNCS within 30 working days after the end-of-impact '
                    . 'notification (with root cause, mitigation measures and residual impact), or weekly '
                    . 'interim reports while the incident persists.',
                'fr' => 'Transmettre au CNCS le rapport final dans les 30 jours ouvrés suivant la notification '
                    . 'de fin d\'impact (cause première, mesures d\'atténuation et impact résiduel), ou des '
                    . 'rapports intermédiaires hebdomadaires tant que l\'incident persiste.',
            ],
            'source'   => 'Art. 44.º do RJC',
            'qnrcs'    => ['RS.AI-1', 'RS.NC-1', 'RC.PR-6'],
            'nis2'     => ['23.4.c', '23.4.d'],
            'annex_a'  => ['A.5.5', 'A.5.26', 'A.5.27', 'A.5.28'],
        ],
        'DL125-ART48-1' => [
            'theme'    => 3,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Comunicação de incidentes e ciberameaças aos destinatários dos serviços (Art. 48.º)',
            'en'       => 'Communication of incidents and cyber threats to the recipients of the services (Art. '
                . '48)',
            'fr'       => 'Communication des incidents et des cybermenaces aux destinataires des services (art. '
                . '48)',
            'summary'  => [
                'pt' => 'Comunicar gratuitamente e em linguagem acessível aos destinatários dos serviços '
                    . 'potencialmente afetados a ocorrência de incidentes significativos ou ciberameaças '
                    . 'significativas, indicando as medidas de proteção que podem adotar.',
                'en' => 'Inform the potentially affected recipients of the services, free of charge and in '
                    . 'plain language, of significant incidents or significant cyber threats, with the '
                    . 'protective measures they can take.',
                'fr' => 'Informer gratuitement et dans un langage accessible les destinataires des services '
                    . 'potentiellement touchés des incidents importants ou des cybermenaces importantes, en '
                    . 'indiquant les mesures de protection qu\'ils peuvent prendre.',
            ],
            'source'   => 'Art. 48.º do RJC',
            'qnrcs'    => ['DE.AE-4', 'RS.NC-1', 'RC.CO-2'],
            'nis2'     => [],
            'annex_a'  => ['A.5.26', 'A.5.30'],
        ],
        'DL125-ART33-GB-ORG' => [
            'theme'    => 4,
            'entities' => ['public_a', 'public_b'],
            'pt'       => 'EPR Grupo B - Governação base: contacto, ativos críticos, acessos e fornecedores '
                . '(O.CRI a O.PSF)',
            'en'       => 'Relevant public entities, group B - Basic governance: contact, critical assets, '
                . 'access and suppliers (O.CRI to O.PSF)',
            'fr'       => 'Entités publiques pertinentes, groupe B - Gouvernance de base : contact, actifs '
                . 'critiques, accès et fournisseurs (O.CRI à O.PSF)',
            'summary'  => [
                'pt' => 'Para Entidades Públicas Relevantes (75 a 249 trabalhadores): identificar ponto de '
                    . 'contacto de emergência (O.CRI), inventariar ativos críticos e dependências (O.IAC), '
                    . 'formalizar pedidos/aprovações de acessos (O.GAP), registar atribuição de equipamentos '
                    . '(O.GEC) e inventariar fornecedores com acesso a sistemas (O.PSF).',
                'en' => 'For relevant public entities (75 to 249 workers): identify an emergency point of '
                    . 'contact (O.CRI), inventory critical assets and dependencies (O.IAC), formalise access '
                    . 'requests and approvals (O.GAP), record the allocation of equipment (O.GEC) and inventory '
                    . 'the suppliers with access to the systems (O.PSF).',
                'fr' => 'Pour les entités publiques pertinentes (75 à 249 travailleurs) : désigner un point de '
                    . 'contact d\'urgence (O.CRI), inventorier les actifs critiques et leurs dépendances (O.IAC), '
                    . 'formaliser les demandes et approbations d\'accès (O.GAP), enregistrer l\'attribution des '
                    . 'équipements (O.GEC) et inventorier les fournisseurs qui accèdent aux systèmes (O.PSF).',
            ],
            'source'   => 'Art. 33.º do RJC; Anexo IV Grupo B do Reg. n.º 756/2026',
            'qnrcs'    => [],
            'nis2'     => [],
            'annex_a'  => ['A.5.5', 'A.5.9', 'A.5.15', 'A.5.18', 'A.5.19'],
        ],
        'DL125-ART33-GB-TEC' => [
            'theme'    => 4,
            'entities' => ['public_a', 'public_b'],
            'pt'       => 'EPR Grupo B - Medidas técnicas base: endpoints, MFA remoto, patches, backups e logs '
                . '(T.GPT a T.MA)',
            'en'       => 'Relevant public entities, group B - Basic technical measures: endpoints, remote MFA, '
                . 'patches, backups and logs (T.GPT to T.MA)',
            'fr'       => 'Entités publiques pertinentes, groupe B - Mesures techniques de base : postes, MFA à '
                . 'distance, correctifs, sauvegardes et journaux (T.GPT à T.MA)',
            'summary'  => [
                'pt' => 'Para Entidades Públicas Relevantes (Grupo B): proteger postos/servidores com antivírus '
                    . '(T.GPT, T.PPT), exigir VPN/VDI com MFA no acesso remoto (T.AR), segregar contas de '
                    . 'administração (T.PAS), aplicar patches (T.AS), proteger email/web (T.PEW), efetuar '
                    . 'backups (T.CS), ativar logs (T.RAR), assegurar proteção perimetral lógica/física (T.PPL, '
                    . 'T.PPF) e política de passwords (T.MA).',
                'en' => 'For relevant public entities (group B): protect workstations and servers with '
                    . 'antivirus software (T.GPT, T.PPT), require VPN or VDI with MFA for remote access (T.AR), '
                    . 'separate administration accounts (T.PAS), apply patches (T.AS), protect email and web '
                    . '(T.PEW), make backups (T.CS), enable logs (T.RAR), ensure logical and physical perimeter '
                    . 'protection (T.PPL, T.PPF) and a password policy (T.MA).',
                'fr' => 'Pour les entités publiques pertinentes (groupe B) : protéger postes et serveurs par un '
                    . 'antivirus (T.GPT, T.PPT), exiger un VPN ou un VDI avec MFA pour l\'accès distant (T.AR), '
                    . 'séparer les comptes d\'administration (T.PAS), appliquer les correctifs (T.AS), protéger '
                    . 'la messagerie et le web (T.PEW), faire des sauvegardes (T.CS), activer les journaux '
                    . '(T.RAR), assurer la protection périmétrique logique et physique (T.PPL, T.PPF) et une '
                    . 'politique de mots de passe (T.MA).',
            ],
            'source'   => 'Art. 33.º do RJC; Anexo IV Grupo B do Reg. n.º 756/2026',
            'qnrcs'    => [],
            'nis2'     => [],
            'annex_a'  => ['A.5.17', 'A.7.1', 'A.8.2', 'A.8.5', 'A.8.7', 'A.8.8', 'A.8.13', 'A.8.15', 'A.8.20'],
        ],
        'DL125-ART33-GB-HUM' => [
            'theme'    => 4,
            'entities' => ['public_a', 'public_b'],
            'pt'       => 'EPR Grupo B - Sensibilização e monitorização de fontes de ameaças (H.PF e H.FIC)',
            'en'       => 'Relevant public entities, group B - Awareness and monitoring of threat sources (H.PF '
                . 'and H.FIC)',
            'fr'       => 'Entités publiques pertinentes, groupe B - Sensibilisation et veille sur les sources '
                . 'de menaces (H.PF et H.FIC)',
            'summary'  => [
                'pt' => 'Para Entidades Públicas Relevantes (Grupo B): realizar ações de '
                    . 'sensibilização/formação em cibersegurança (H.PF) e consultar regularmente fontes de '
                    . 'informação fidedignas sobre ciberameaças e vulnerabilidades (H.FIC).',
                'en' => 'For relevant public entities (group B): run cybersecurity awareness and training '
                    . 'actions (H.PF) and regularly consult reliable sources of information on cyber threats and '
                    . 'vulnerabilities (H.FIC).',
                'fr' => 'Pour les entités publiques pertinentes (groupe B) : mener des actions de '
                    . 'sensibilisation et de formation à la cybersécurité (H.PF) et consulter régulièrement des '
                    . 'sources d\'information fiables sur les cybermenaces et les vulnérabilités (H.FIC).',
            ],
            'source'   => 'Art. 33.º do RJC; Anexo IV Grupo B do Reg. n.º 756/2026',
            'qnrcs'    => [],
            'nis2'     => [],
            'annex_a'  => ['A.5.7', 'A.6.3'],
        ],
        'DL125-ART33-GA-ORG' => [
            'theme'    => 4,
            'entities' => ['public_a'],
            'pt'       => 'EPR Grupo A - Políticas formais, classificação de informação e gestão de mudanças RH '
                . '(O.PSI a O.PSF)',
            'en'       => 'Relevant public entities, group A - Formal policies, information classification and '
                . 'HR changes (O.PSI to O.PSF)',
            'fr'       => 'Entités publiques pertinentes, groupe A - Politiques formelles, classification de '
                . 'l\'information et mouvements de personnel (O.PSI à O.PSF)',
            'summary'  => [
                'pt' => 'Para Entidades Públicas Relevantes do Grupo A (>= 250 trabalhadores, incluindo '
                    . 'Municípios): cumprir medidas do Grupo B e aprovar Política de Cibersegurança (O.PSI), '
                    . 'inventário completo de ativos (O.IAC), Política de Acessos (O.PAP), Política de '
                    . 'Utilização Aceitável (O.PUA), Política de Palavra-Passe (O.PP), Classificação da '
                    . 'Informação (O.PCF), sincronização TIC/RH na entrada/saída (O.GMO), funções críticas '
                    . '(O.ID) e Política de Segurança de Fornecedores (O.PSF).',
                'en' => 'For relevant public entities of group A (250 workers or more, including '
                    . 'municipalities): meet the group B measures and approve a cybersecurity policy (O.PSI), a '
                    . 'full asset inventory (O.IAC), an access policy (O.PAP), an acceptable use policy (O.PUA), '
                    . 'a password policy (O.PP), information classification (O.PCF), ICT and HR synchronisation '
                    . 'on joining and leaving (O.GMO), critical functions (O.ID) and a supplier security policy '
                    . '(O.PSF).',
                'fr' => 'Pour les entités publiques pertinentes du groupe A (250 travailleurs ou plus, communes '
                    . 'comprises) : respecter les mesures du groupe B et adopter une politique de cybersécurité '
                    . '(O.PSI), un inventaire complet des actifs (O.IAC), une politique d\'accès (O.PAP), une '
                    . 'politique d\'utilisation acceptable (O.PUA), une politique de mots de passe (O.PP), la '
                    . 'classification de l\'information (O.PCF), la synchronisation TIC et RH aux arrivées et '
                    . 'départs (O.GMO), les fonctions critiques (O.ID) et une politique de sécurité des '
                    . 'fournisseurs (O.PSF).',
            ],
            'source'   => 'Art. 7.º, n.º 2 e Art. 33.º do RJC; Anexo IV Grupo A do Reg. n.º 756/2026',
            'qnrcs'    => [],
            'nis2'     => [],
            'annex_a'  => ['A.5.1', 'A.5.9', 'A.5.10', 'A.5.12', 'A.5.15', 'A.5.17', 'A.5.19', 'A.6.5'],
        ],
        'DL125-ART33-GA-TEC' => [
            'theme'    => 4,
            'entities' => ['public_a'],
            'pt'       => 'EPR Grupo A - Cofre de senhas, MFA em apps críticas, segregação de backups e '
                . 'hardening (T.PPT a T.SC)',
            'en'       => 'Relevant public entities, group A - Password vault, MFA on critical applications, '
                . 'backup segregation and hardening (T.PPT to T.SC)',
            'fr'       => 'Entités publiques pertinentes, groupe A - Coffre de mots de passe, MFA sur les '
                . 'applications critiques, séparation des sauvegardes et durcissement (T.PPT à T.SC)',
            'summary'  => [
                'pt' => 'Para Entidades Públicas Relevantes do Grupo A: implementar perfil de trabalho em '
                    . 'dispositivos móveis (T.PPT), cofre de palavras-passe privilegiadas (T.GP), privilégios '
                    . 'diferenciados (T.PAD), MFA nas aplicações críticas (T.AM), autenticação de correio '
                    . 'eletrónico e cabeçalhos/certificados web (T.PEW), armazenamento segregado de backups '
                    . '(T.CS), salvaguarda de logs (T.RAR) e hardening de configurações (T.SC).',
                'en' => 'For relevant public entities of group A: set up a work profile on mobile devices '
                    . '(T.PPT), a vault for privileged passwords (T.GP), differentiated privileges (T.PAD), MFA '
                    . 'on critical applications (T.AM), email authentication and web headers and certificates '
                    . '(T.PEW), segregated backup storage (T.CS), log retention (T.RAR) and configuration '
                    . 'hardening (T.SC).',
                'fr' => 'Pour les entités publiques pertinentes du groupe A : mettre en place un profil '
                    . 'professionnel sur les appareils mobiles (T.PPT), un coffre pour les mots de passe à '
                    . 'privilèges (T.GP), des privilèges différenciés (T.PAD), la MFA sur les applications '
                    . 'critiques (T.AM), l\'authentification de la messagerie et les en-têtes et certificats web '
                    . '(T.PEW), un stockage séparé des sauvegardes (T.CS), la conservation des journaux (T.RAR) '
                    . 'et le durcissement des configurations (T.SC).',
            ],
            'source'   => 'Art. 33.º do RJC; Anexo IV Grupo A do Reg. n.º 756/2026',
            'qnrcs'    => [],
            'nis2'     => [],
            'annex_a'  => ['A.5.17', 'A.8.1', 'A.8.2', 'A.8.5', 'A.8.9', 'A.8.13', 'A.8.15', 'A.8.24'],
        ],
        'DL125-ART33-GA-HUM' => [
            'theme'    => 4,
            'entities' => ['public_a'],
            'pt'       => 'EPR Grupo A - Exercícios periódicos de phishing e plano estruturado de formação '
                . '(H.EC e H.PF)',
            'en'       => 'Relevant public entities, group A - Regular phishing exercises and structured '
                . 'training plan (H.EC and H.PF)',
            'fr'       => 'Entités publiques pertinentes, groupe A - Exercices réguliers d\'hameçonnage et plan '
                . 'de formation structuré (H.EC et H.PF)',
            'summary'  => [
                'pt' => 'Para Entidades Públicas Relevantes do Grupo A: garantir a realização periódica de '
                    . 'exercícios de simulação de phishing com análise de resultados (H.EC) e executar um plano '
                    . 'estruturado de ações de formação em cibersegurança (H.PF).',
                'en' => 'For relevant public entities of group A: run regular phishing simulation exercises '
                    . 'with an analysis of the results (H.EC) and carry out a structured cybersecurity training '
                    . 'plan (H.PF).',
                'fr' => 'Pour les entités publiques pertinentes du groupe A : organiser régulièrement des '
                    . 'exercices de simulation d\'hameçonnage avec analyse des résultats (H.EC) et mettre en '
                    . 'œuvre un plan structuré de formation à la cybersécurité (H.PF).',
            ],
            'source'   => 'Art. 33.º do RJC; Anexo IV Grupo A do Reg. n.º 756/2026',
            'qnrcs'    => [],
            'nis2'     => [],
            'annex_a'  => ['A.6.3'],
        ],
        'DL125-ART54-1' => [
            'theme'    => 5,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Cooperação em ações de supervisão, inspeções e auditorias de segurança (Arts. 54.º e '
                . '55.º)',
            'en'       => 'Cooperation in supervision actions, inspections and security audits (Art. 54 and 55)',
            'fr'       => 'Coopération aux actions de supervision, inspections et audits de sécurité (art. 54 '
                . 'et 55)',
            'summary'  => [
                'pt' => 'Colaborar com o CNCS ou autoridades setoriais em inspeções no local, supervisão '
                    . 'remota, auditorias regulares ou ad hoc e pedidos de informação/prova demonstrativos da '
                    . 'aplicação das medidas de cibersegurança.',
                'en' => 'Cooperate with the CNCS or the sector authorities in on-site inspections, remote '
                    . 'supervision, regular or ad hoc audits and requests for information or evidence showing '
                    . 'how the cybersecurity measures are applied.',
                'fr' => 'Coopérer avec le CNCS ou les autorités sectorielles lors des inspections sur place, de '
                    . 'la supervision à distance, des audits réguliers ou ponctuels et des demandes '
                    . 'd\'informations ou de preuves de l\'application des mesures de cybersécurité.',
            ],
            'source'   => 'Arts. 54.º e 55.º do RJC',
            'qnrcs'    => ['GR.CO-3', 'GR.SP-3'],
            'nis2'     => [],
            'annex_a'  => ['A.5.5', 'A.5.31', 'A.5.35', 'A.5.36'],
        ],
        'DL125-ART56-1' => [
            'theme'    => 5,
            'entities' => ['essential', 'important', 'public_a', 'public_b'],
            'pt'       => 'Cumprimento de ordens, instruções vinculativas e recomendações de auditoria (Art. 56.º)',
            'en'       => 'Compliance with binding orders and instructions and audit recommendations (Art. 56)',
            'fr'       => 'Respect des ordres, instructions contraignantes et recommandations d\'audit (art. 56)',
            'summary'  => [
                'pt' => 'Executar nos prazos fixados as ordens ou instruções vinculativas emitidas pela '
                    . 'autoridade de cibersegurança competente para prevenir, corrigir incidentes ou sanar '
                    . 'deficiências identificadas em auditoria.',
                'en' => 'Carry out within the set deadlines the binding orders or instructions issued by the '
                    . 'competent cybersecurity authority to prevent or remedy incidents or to correct '
                    . 'deficiencies found in an audit.',
                'fr' => 'Exécuter dans les délais fixés les ordres ou instructions contraignantes de l\'autorité '
                    . 'de cybersécurité compétente pour prévenir ou corriger des incidents ou remédier aux '
                    . 'insuffisances relevées lors d\'un audit.',
            ],
            'source'   => 'Art. 56.º, n.º 1, al. b) a f) do RJC',
            'qnrcs'    => ['GR.CO-3'],
            'nis2'     => [],
            'annex_a'  => ['A.5.5', 'A.5.36'],
        ],
    ];

    /** Thème d'une exigence, 0 si inconnue. */
    public static function themeOf(string $code): int
    {
        return self::MEASURES[$code]['theme'] ?? 0;
    }

    public static function themeTitle(int $theme, ?string $language = null): string
    {
        $entry = self::THEMES[$theme] ?? null;

        return $entry === null ? (string) $theme : CatalogLanguage::pick($entry, '', $language);
    }

    /** Intitulé court de l'exigence, avec ses articles. */
    public static function title(string $code, ?string $language = null): string
    {
        $entry = self::MEASURES[$code] ?? null;

        return $entry === null ? '' : CatalogLanguage::pick($entry, '', $language);
    }

    public static function summary(string $code, ?string $language = null): string
    {
        $entry = self::MEASURES[$code]['summary'] ?? null;

        return $entry === null ? '' : CatalogLanguage::pick($entry, '', $language);
    }

    /** Articles sources, tels que cités (RJC et Regulamento n.º 756/2026). */
    public static function source(string $code): string
    {
        return self::MEASURES[$code]['source'] ?? '';
    }

    /**
     * Références du QNRCS.
     *
     * @return list<string>
     */
    public static function qnrcs(string $code): array
    {
        return self::MEASURES[$code]['qnrcs'] ?? [];
    }

    /**
     * Mesures de l'Annexe A d'ISO/IEC 27001 (correspondance indicative).
     *
     * @return list<string>
     */
    public static function annexAFor(string $code): array
    {
        return self::MEASURES[$code]['annex_a'] ?? [];
    }

    /**
     * Catégories d'entité concernées par l'exigence.
     *
     * @return list<string>
     */
    public static function entitiesOf(string $code): array
    {
        return self::MEASURES[$code]['entities'] ?? [];
    }

    /** L'exigence fait-elle partie du catalogue de la catégorie d'entité ? */
    public static function inScope(string $code, string $category): bool
    {
        return in_array($category, self::CATEGORIES_ENTITY, true)
            && in_array($category, self::entitiesOf($code), true);
    }

    /**
     * Toutes les exigences, dans l'ordre du catalogue.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map('strval', array_keys(self::MEASURES));
    }

    /**
     * Exigences du catalogue d'une catégorie d'entité, dans l'ordre du catalogue.
     *
     * @return list<string>
     */
    public static function codesFor(string $category): array
    {
        return array_values(array_filter(
            self::codes(),
            static fn (string $code): bool => self::inScope($code, $category)
        ));
    }

    /**
     * Thèmes du catalogue d'une catégorie d'entité.
     *
     * @return list<int>
     */
    public static function themesFor(string $category): array
    {
        $themes = [];
        foreach (self::codesFor($category) as $code) {
            $themes[self::themeOf($code)] = true;
        }

        return array_keys($themes);
    }

    /**
     * Exigences NIS2 (UE) liées, avec leur texte dans la langue retenue.
     *
     * @return array<string, string>
     */
    public static function nis2For(string $code, ?string $language = null): array
    {
        $refs = [];
        $keys = array_flip(self::MEASURES[$code]['nis2'] ?? []);
        foreach (array_intersect_key(Nis2CatalogDefaults::REQUIREMENTS, $keys) as $key => $requirement) {
            $refs[(string) $key] = CatalogLanguage::pick($requirement, '', $language);
        }

        return $refs;
    }
}
