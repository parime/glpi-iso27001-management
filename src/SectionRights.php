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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Session;

/**
 * Issue #1478 : droits propres à une rubrique du menu, à la place du droit commun du SMSI
 * (« Gouvernance de la sécurité »), réglés par profil dans l'onglet GRC Manager des profils.
 *
 * Chaque droit ouvre les écrans d'une rubrique (lecture, création, modification, corbeille,
 * suppression) et rien d'autre : un profil qui n'a que ce droit ne voit aucune autre rubrique du
 * plugin. Les écrans de la rubrique déclarent ce droit dans leur constante RIGHTNAME ; le menu, la
 * page d'accueil de la rubrique, les onglets, les listes, les actions massives et l'API de GLPI
 * suivent ainsi le droit de chaque classe.
 *
 * À sa création (Install\SectionRightsTables), chaque droit reprend pour chaque profil la valeur
 * du droit commun : personne ne gagne ni ne perd un accès à la mise à jour. Une rubrique ajoutée
 * à cette liste plus tard est reprise de la même façon à la mise à jour qui l'apporte.
 *
 * Issue #1481 : un droit peut reprendre un autre droit que le droit commun (source()) quand les
 * écrans de sa rubrique suivaient déjà un droit dédié : la rubrique « Risques » reprend le droit des
 * registres sensibles, que le registre des risques exigeait jusque-là ; de même pour la rubrique
 * « Sécurité des fournisseurs ».
 *
 * Issue #1507 : un droit peut ne rien reprendre (source() vide) quand sa rubrique apporte des registres
 * nouveaux : seul le Super-Admin le reçoit à sa création.
 */
final class SectionRights
{
    /** Rubrique « Personnes et sensibilisation » : formations, hameçonnage, compétences, conformité. */
    public const PEOPLE = 'plugin_grcmanager_people';

    /**
     * Issue #1481 : rubriques « Risques » et « Analyses de risques » : registre des risques,
     * signalements, appétence, indicateurs de risque, liens de cause à effet, études EBIOS RM,
     * analyses d'impact, événements de perte. Repris du droit des registres sensibles.
     */
    public const RISK = 'plugin_grcmanager_risk';

    /**
     * Issue #1481 : rubrique « Sécurité des fournisseurs » : risques fournisseurs, évaluations,
     * questionnaires et leurs modèles, posture, signalements des fournisseurs. Repris du droit des
     * registres sensibles.
     */
    public const SUPPLIER = 'plugin_grcmanager_supplier';

    /**
     * Issue #1481 : audits de la rubrique « Audits et preuves » : audits, programme d'audit, équipe,
     * demandes de preuves des auditeurs, constats, réponses et échantillonnage de certification.
     * Repris du droit commun du SMSI. Les preuves des mesures (Evidence, dossiers de preuves, règles
     * de couverture) relèvent de la rubrique des mesures (CONTROL).
     */
    public const AUDIT = 'plugin_grcmanager_audit';

    /**
     * Issue #1481 : rubrique « Non-conformités et amélioration » : non-conformités et actions
     * correctives, stock d'écarts, objectifs de sécurité et leurs mesures, revues de direction et
     * leurs actions. Repris du droit commun du SMSI.
     */
    public const IMPROVEMENT = 'plugin_grcmanager_improvement';

    /**
     * Issue #1481 : rubrique « Politiques et procédures » : politiques, modèles, versions et
     * approbations, campagnes de prise de connaissance, procédures d'exploitation, couverture des
     * mesures par les politiques, applications approuvées. Repris du droit commun du SMSI.
     */
    public const POLICY = 'plugin_grcmanager_policy';

    /**
     * Issue #1481 : rubrique « Mesures de sécurité (SoA) » : mesures de l'Annexe A, cadrage et
     * versions de la SoA, tests et blocages des mesures, dérogations, preuves des mesures (dossiers,
     * règles de couverture, sources), registre d'informations DORA. Repris du droit commun du SMSI.
     */
    public const CONTROL = 'plugin_grcmanager_control';

    /**
     * Issue #1481 : rubrique « Réglementations » : page des référentiels, évaluation des autres
     * référentiels, registres ReCyF, ACN et DL 125/2025, référentiels personnalisés et leurs
     * exigences, registre des systèmes d'IA, homologations. Repris du droit commun du SMSI.
     */
    public const REGULATION = 'plugin_grcmanager_regulation';

    /**
     * Issue #1481 : rubrique « Accès et comptes » : revues des accès, revues périodiques, hygiène des
     * comptes, couverture MFA, accès aux partages de fichiers, coffre des comptes à privilèges.
     * Repris du droit commun du SMSI. L'audit de l'Active Directory reste un registre sensible.
     */
    public const ACCESS = 'plugin_grcmanager_access';

    /**
     * Issue #1481 : rubrique « Sécurité du parc » : page de la rubrique et vue sécurité de chaque
     * équipement, produits et références CPE, rapports de scanners, fin de vie, correctifs, licences,
     * durcissement, cloud, postes, journalisation, supervision, virtualisation, sauvegardes,
     * messagerie, surface d'attaque, sécurité physique, développement sécurisé (et décision de mise en
     * production), sécurité du code. Repris du droit commun du SMSI. Les vulnérabilités du parc et
     * les flux réseau restent des registres sensibles.
     */
    public const ASSET = 'plugin_grcmanager_asset';

    /**
     * Issue #1481 : rubrique « Organisation du SMSI » : contexte et parties intéressées, exigences
     * des clauses 4 à 10, matrice des responsabilités et ses versions, délégations, contacts
     * officiels, obligations, centre de confiance. Repris du droit commun du SMSI. Les signalements
     * (lanceurs d'alerte) gardent leur droit dédié.
     */
    public const ORGANISATION = 'plugin_grcmanager_organisation';

    /**
     * Issue #1481 : rubrique « Pilotage » : maturité et campagnes de maturité, calendrier de
     * conformité, contrôles de cohérence, préparation à la certification et à NIS2. Repris du droit
     * commun du SMSI. La page du tableau de bord s'ouvre à tout profil qui a une rubrique, chaque
     * carte restant sous le droit de ce qu'elle compte.
     */
    public const PILOTAGE = 'plugin_grcmanager_pilotage';

    /**
     * Issue #1600 : modèles de messages de crise et leurs listes de diffusion, dans la rubrique « Crise
     * et continuité » mais sortis du droit commun, désormais réservé aux réglages. Repris du droit
     * commun : aucun profil ne gagne ni ne perd d'accès.
     */
    public const CRISIS_TEMPLATE = 'plugin_grcmanager_crisistemplate';

    /**
     * Issue #1507 : rubrique « Qualité (ISO 9001) » : équipements de surveillance et de mesure (7.1.5),
     * puis éléments de sortie non conformes (8.7) et satisfaction du client (9.1.2). Ne reprend aucun
     * droit : ces registres n'existaient pas, seul le Super-Admin le reçoit à sa création. Un écran
     * de la rubrique exige aussi l'accès à la norme ISO 9001, active (standard()).
     */
    public const QUALITY = 'plugin_grcmanager_quality';

    /**
     * Issue #1508 : rubrique « Santé et sécurité au travail (ISO 45001) » : dangers et risques
     * professionnels (6.1.2), puis accidents, incidents et presque-accidents. Registres nouveaux :
     * seul le Super-Admin le reçoit à sa création. Un écran de la rubrique exige aussi l'accès à la
     * norme ISO 45001, active (standard()).
     */
    public const HSE = 'plugin_grcmanager_hse';

    /**
     * Issue #1506 : rubrique « Environnement (ISO 14001) » : aspects et impacts environnementaux
     * (6.1.2), puis situations d'urgence et indicateurs. Registres nouveaux : seul le Super-Admin le
     * reçoit à sa création. Un écran de la rubrique exige aussi l'accès à la norme ISO 14001, active
     * (standard()).
     */
    public const ENVIRONMENT = 'plugin_grcmanager_environment';

    /**
     * Issue #1812 : rubrique « Énergie (ISO 50001) » : usages énergétiques significatifs (6.3),
     * indicateurs de performance énergétique et situation de référence (6.4, 6.5), plans d'action
     * énergie (6.2). Registres nouveaux : seul le Super-Admin le reçoit à sa création. Un écran de la
     * rubrique exige aussi l'accès à la norme ISO 50001, active (standard()).
     */
    public const ENERGY = 'plugin_grcmanager_energy';

    /**
     * Issue #1880 : rubrique « Conformité (ISO 37301) » : exigences évaluées par entité. Registre
     * nouveau : seul le Super-Admin le reçoit à sa création. Un écran de la rubrique exige aussi
     * l'accès à la norme ISO 37301, active (standard()). Le registre des obligations garde le sien.
     */
    public const COMPLIANCE = 'plugin_grcmanager_compliance';

    /**
     * Issue #1881 : rubrique « Anticorruption » : exigences d'ISO 37001 et mesures de la loi Sapin II.
     * Registre nouveau : seul le Super-Admin le reçoit à sa création. Chaque page exige aussi l'accès à
     * sa norme, active (standards()).
     */
    public const ANTIBRIBERY = 'plugin_grcmanager_antibribery';

    /**
     * Droits par rubrique, dans l'ordre de la matrice des profils, avec leur libellé.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            self::PEOPLE => __(
                'People and awareness (training, phishing simulations, skills, staff compliance)',
                'grcmanager'
            ),
            self::RISK => __(
                'Risks (register, reported risks, appetite, risk indicators, risk analyses, EBIOS RM, loss events)',
                'grcmanager'
            ),
            self::SUPPLIER => __(
                'Supplier security (supplier risks, assessments, questionnaires, posture, supplier reports)',
                'grcmanager'
            ),
            self::AUDIT => __(
                'Audits (audits, audit programme, evidence requests, certification findings and sampling)',
                'grcmanager'
            ),
            self::IMPROVEMENT => __(
                'Nonconformities and improvement (nonconformities, corrective actions, gap stock, objectives, '
                    . 'management reviews)',
                'grcmanager'
            ),
            self::POLICY => __(
                'Policies and procedures (policies, templates, approvals, acknowledgements, operating procedures, '
                    . 'approved applications)',
                'grcmanager'
            ),
            self::CONTROL => __(
                'Security controls (SoA, control tests and blockers, waivers, control evidence, DORA register)',
                'grcmanager'
            ),
            self::REGULATION => __(
                'Regulations (frameworks, framework assessments, national NIS2 registers, custom frameworks, '
                    . 'AI systems, accreditations)',
                'grcmanager'
            ),
            self::ACCESS => __(
                'Access and accounts (access reviews, periodic reviews, account hygiene, MFA coverage, file shares, '
                    . 'privileged vault)',
                'grcmanager'
            ),
            self::ASSET => __(
                'Asset security (products, scanner reports, end of life, patches, hardening, monitoring, backups, '
                    . 'attack surface, physical security, secure development, release decisions)',
                'grcmanager'
            ),
            // Issue #1567 : nom neutre quand ISO 27001 n'est pas active, comme la rubrique (#1531).
            self::ORGANISATION => IsmsWording::pick(
                __(
                    'ISMS organisation (context, clause requirements, responsibilities, delegations, official '
                        . 'contacts, obligations, trust center)',
                    'grcmanager'
                ),
                __(
                    'Management system organisation (context, clause requirements, responsibilities, delegations, '
                        . 'official contacts, obligations, trust center)',
                    'grcmanager'
                )
            ),
            self::PILOTAGE => __(
                'Steering (maturity, compliance calendar, consistency checks, certification and NIS2 readiness)',
                'grcmanager'
            ),
            self::CRISIS_TEMPLATE => __('Crisis message templates (messages and distribution lists)', 'grcmanager'),
            self::QUALITY => __(
                'Quality, ISO 9001 (measuring equipment and calibration, nonconforming outputs, customer satisfaction)',
                'grcmanager'
            ),
            self::HSE => __('Health and safety, ISO 45001 (occupational hazards and risks)', 'grcmanager'),
            self::ENVIRONMENT => __('Environment, ISO 14001 (environmental aspects and impacts)', 'grcmanager'),
            self::ENERGY => __(
                'Energy, ISO 50001 (significant energy uses, energy performance indicators, action plans)',
                'grcmanager'
            ),
            self::COMPLIANCE => __('Compliance, ISO 37301 (assessment of the requirements)', 'grcmanager'),
            self::ANTIBRIBERY => __('Anti-corruption, ISO 37001 and Sapin II law (assessments)', 'grcmanager'),
        ];
    }

    /**
     * Noms des droits par rubrique, sans libellé (installation, tests).
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return [
            self::PEOPLE, self::RISK, self::SUPPLIER, self::AUDIT, self::IMPROVEMENT, self::POLICY,
            self::CONTROL, self::REGULATION, self::ACCESS, self::ASSET, self::ORGANISATION,
            self::PILOTAGE, self::CRISIS_TEMPLATE, self::QUALITY, self::HSE, self::ENVIRONMENT, self::ENERGY,
            self::COMPLIANCE, self::ANTIBRIBERY,
        ];
    }

    /**
     * Issue #1481 : droit dont le nouveau droit reprend la valeur de chaque profil à sa création, celui
     * que les écrans de la rubrique exigeaient jusque-là : le droit commun du SMSI, sauf pour une
     * rubrique qui suivait déjà un droit dédié.
     */
    public static function source(string $right): string
    {
        return match ($right) {
            self::RISK, self::SUPPLIER => Installer::SENSITIVE_RIGHT,
            // Issues #1506, #1507, #1508, #1812, #1880 et #1881 : registres nouveaux, rien à reprendre
            // (Super-Admin seulement).
            self::QUALITY, self::HSE, self::ENVIRONMENT, self::ENERGY, self::COMPLIANCE, self::ANTIBRIBERY => '',
            default => Installer::RIGHT_NAME,
        };
    }

    /**
     * Issue #1507 : norme propre à la rubrique (StandardRules), vide pour une rubrique commune. Le
     * droit d'une rubrique propre à une norme inactive n'est pas proposé dans l'onglet des profils
     * (ActiveStandards::filterRightsRows()).
     */
    public static function standard(string $right): string
    {
        return match ($right) {
            self::QUALITY     => StandardRules::ISO9001,
            // Issue #1508 : santé et sécurité au travail.
            self::HSE         => StandardRules::ISO45001,
            // Issue #1506 : environnement.
            self::ENVIRONMENT => StandardRules::ISO14001,
            // Issue #1812 : énergie.
            self::ENERGY      => StandardRules::ISO50001,
            // Issue #1880 : conformité.
            self::COMPLIANCE  => StandardRules::ISO37301,
            // Issue #1881 : anticorruption (norme principale, voir standards()).
            self::ANTIBRIBERY => StandardRules::ISO37001,
            default           => '',
        };
    }

    /**
     * Issue #1881 : normes propres à la rubrique ; son droit est proposé si l'une d'elles est active.
     * Liste vide pour une rubrique commune.
     *
     * @return list<string>
     */
    public static function standards(string $right): array
    {
        if ($right === self::ANTIBRIBERY) {
            return [StandardRules::ISO37001, StandardRules::SAPIN2];
        }
        $standard = self::standard($right);

        return $standard === '' ? [] : [$standard];
    }

    /**
     * Issue #1529 : point unique des gardes d'une rubrique. Vrai si la session a le bit $bit du droit
     * $right (READ par défaut) et, pour un élément donné, peut le lire.
     */
    public static function can(string $right, int $bit = READ, ?CommonDBTM $item = null): bool
    {
        if (!(bool) Session::haveRight($right, $bit)) {
            return false;
        }

        return $item === null || (!$item->isNewItem() && $item->can($item->getID(), READ));
    }

    /**
     * Issue #1481 : bits que le droit de la rubrique reprend du droit source et propose dans l'onglet
     * des profils. Les audits ont des notes de travail (issue #140) : leur droit garde la lecture et
     * la modification des notes, que le droit commun portait. Le parc garde la décision de mise en
     * production (issue #777).
     */
    public static function bits(string $right): int
    {
        return match ($right) {
            self::AUDIT => ALLSTANDARDRIGHT | READNOTE | UPDATENOTE,
            self::ASSET => ALLSTANDARDRIGHT | ReleaseValidation::DECIDE,
            default     => ALLSTANDARDRIGHT,
        };
    }
}
