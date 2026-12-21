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

use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1567 : textes des modules communs à toutes les normes. Ils parlent du SMSI quand ISO 27001
 * est une norme active, comme avant, et du « système de management » sinon (ISO 9001 seule, par
 * exemple). Même règle que le nom de la rubrique « Organisation du SMSI » (#1531) et que les
 * chapitres de la préparation à la certification (#1566).
 *
 * Les deux textes sont écrits en entier à l'appel (__() de chaque côté) pour rester extraits dans le
 * .pot. Dans un gabarit Twig : {% set isms = call('GlpiPlugin\\Grcmanager\\IsmsWording::isms') %}.
 */
final class IsmsWording
{
    /** Les textes communs parlent-ils du SMSI (ISO 27001 active) ? */
    public static function isms(): bool
    {
        return ActiveStandards::isActive(StandardRules::ISO27001);
    }

    /** Texte du SMSI si ISO 27001 est active, texte neutre sinon. */
    public static function pick(string $isms, string $neutral): string
    {
        return self::isms() ? $isms : $neutral;
    }

    /** Nom d'un type d'objet commun ('function', 'activity'), au singulier ou au pluriel. */
    public static function typeName(string $key, int $nb): string
    {
        [$isms, $neutral] = match ($key) {
            'function' => [
                _n('ISMS function', 'ISMS functions', $nb, 'grcmanager'),
                _n('Management system function', 'Management system functions', $nb, 'grcmanager'),
            ],
            default => [
                _n('ISMS activity', 'ISMS activities', $nb, 'grcmanager'),
                _n('Management system activity', 'Management system activities', $nb, 'grcmanager'),
            ],
        };

        return self::pick($isms, $neutral);
    }

    /** Activité par défaut « audit interne » de la matrice des responsabilités. */
    public static function activityInternalAudit(): string
    {
        return self::pick(
            __('Internal audit of the ISMS', 'grcmanager'),
            __('Internal audit of the management system', 'grcmanager')
        );
    }

    /** Activité par défaut « définition du périmètre ». */
    public static function activityScope(): string
    {
        return self::pick(
            __('Definition of the ISMS scope', 'grcmanager'),
            __('Definition of the management system scope', 'grcmanager')
        );
    }

    /** Activité par défaut « documents et enregistrements ». */
    public static function activityDocuments(): string
    {
        return self::pick(
            __('Management of ISMS documents and records', 'grcmanager'),
            __('Management of documents and records of the management system', 'grcmanager')
        );
    }

    /** Activité par défaut « communication de crise et externe ». */
    public static function activityCommunication(): string
    {
        return self::pick(
            __('Crisis communication and external communication of the ISMS', 'grcmanager'),
            __('Crisis communication and external communication of the management system', 'grcmanager')
        );
    }

    /** Compétence par défaut « audit interne ». */
    public static function competenceInternalAudit(): string
    {
        return self::pick(
            __('ISMS internal audit', 'grcmanager'),
            __('Internal audit of the management system', 'grcmanager')
        );
    }

    /** Titre du PDF de la matrice des responsabilités. */
    public static function matrixTitle(): string
    {
        return self::pick(
            __('ISMS responsibility matrix', 'grcmanager'),
            __('Responsibility matrix of the management system', 'grcmanager')
        );
    }

    /** Nom du document archivé de la matrice (%s : date). */
    public static function matrixDocument(): string
    {
        return self::pick(
            __('ISMS responsibility matrix - %s', 'grcmanager'),
            __('Responsibility matrix of the management system - %s', 'grcmanager')
        );
    }

    /** Titre d'une version figée de la matrice (%d : numéro). */
    public static function matrixVersion(): string
    {
        return self::pick(
            __('ISMS responsibility matrix - version %d', 'grcmanager'),
            __('Responsibility matrix of the management system - version %d', 'grcmanager')
        );
    }

    /** Nom du document archivé des compétences (%s : date). */
    public static function competenceDocument(): string
    {
        return self::pick(
            __('ISMS competences - %s', 'grcmanager'),
            __('Management system competences - %s', 'grcmanager')
        );
    }

    // ------------------------------------------------------------------ Lot 3 : pilotage.

    /**
     * Noms par défaut du tableau de bord de GRC Manager : celui du SMSI, puis le nom neutre.
     *
     * @return array{0: string, 1: string}
     */
    public static function dashboardNames(): array
    {
        return [
            __('GRC Manager - ISMS overview', 'grcmanager'),
            __('GRC Manager - Overview', 'grcmanager'),
        ];
    }

    /** Nom par défaut du tableau de bord de GRC Manager. */
    public static function dashboardName(): string
    {
        return self::pick(...self::dashboardNames());
    }

    /** Carte des écarts de cohérence (nom proposé dans la liste des cartes). */
    public static function consistencyGapsCard(): string
    {
        return self::pick(
            __('ISMS consistency gaps', 'grcmanager'),
            __('Management system consistency gaps', 'grcmanager')
        );
    }

    /** Libellé du nombre d'écarts de cohérence (carte et dossier de revue de direction). */
    public static function consistencyGapsLabel(): string
    {
        return self::pick(
            __('ISMS consistency gaps to fix before the audit', 'grcmanager'),
            __('Management system consistency gaps to fix before the audit', 'grcmanager')
        );
    }

    /** Carte des objectifs par statut. */
    public static function objectivesByStatus(): string
    {
        return self::pick(
            __('ISMS objectives by status', 'grcmanager'),
            __('Management system objectives by status', 'grcmanager')
        );
    }

    /** Nom de la page des contrôles de cohérence. */
    public static function consistencyChecks(): string
    {
        return self::pick(
            __('ISMS consistency checks', 'grcmanager'),
            __('Management system consistency checks', 'grcmanager')
        );
    }

    /** Titre du rapport PDF des contrôles de cohérence. */
    public static function consistencyReportTitle(): string
    {
        return self::pick(
            __('ISMS consistency checks: audit readiness', 'grcmanager'),
            __('Management system consistency checks: audit readiness', 'grcmanager')
        );
    }

    /** Composante « mesures mises en œuvre » du score de maturité. */
    public static function maturityControls(): string
    {
        return self::pick(
            __('Annex A controls implemented (SoA)', 'grcmanager'),
            __('Applicable controls implemented', 'grcmanager')
        );
    }

    /** Composante « exigences des articles 4 à 10 » du score de maturité. */
    public static function maturityRequirements(): string
    {
        return self::pick(
            __('ISMS requirements (clauses 4 to 10) met', 'grcmanager'),
            __('Management system requirements (clauses 4 to 10) met', 'grcmanager')
        );
    }

    /** Titre du graphique de la mise en œuvre par thème (page de la maturité). */
    public static function maturityThemes(): string
    {
        return self::pick(
            __('Annex A implementation by theme', 'grcmanager'),
            __('Control implementation by theme', 'grcmanager')
        );
    }

    /** Graphique par thème vide (page de la maturité). */
    public static function maturityNoTheme(): string
    {
        return self::pick(
            __('No control declared applicable in the SoA.', 'grcmanager'),
            __('No applicable control.', 'grcmanager')
        );
    }

    /** Colonne « effet » des enjeux du rapport du contexte. */
    public static function contextEffect(): string
    {
        return self::pick(
            __('Effect on the ISMS', 'grcmanager'),
            __('Effect on the management system', 'grcmanager')
        );
    }

    /** Colonne « liens » du rapport du contexte. */
    public static function contextLinks(): string
    {
        return self::pick(
            __('Links with the ISMS', 'grcmanager'),
            __('Links with the management system', 'grcmanager')
        );
    }

    /** Colonne « exigences retenues » des parties intéressées du rapport du contexte. */
    public static function contextRequirements(): string
    {
        return self::pick(
            __('Requirements retained by the ISMS', 'grcmanager'),
            __('Requirements retained by the management system', 'grcmanager')
        );
    }

    /** Étape « droits d'un profil » de la liste de démarrage. */
    public static function startProfilesHelp(): string
    {
        return self::pick(
            __(
                'After installation, only the Super-Admin profile can use the plugin. Open a profile, then its '
                    . 'GRC Manager tab, to give the rights to the people who work on the ISMS.',
                'grcmanager'
            ),
            __(
                'After installation, only the Super-Admin profile can use the plugin. Open a profile, then its '
                    . 'GRC Manager tab, to give the rights to the people who work on the management system.',
                'grcmanager'
            )
        );
    }

    /** Réglage « prévenir aussi le groupe RSSI » des rappels des tests d'efficacité. */
    public static function testReminderGroup(): string
    {
        return self::pick(
            __('Also remind the CISO group', 'grcmanager'),
            __('Also remind the group with access to all audits', 'grcmanager')
        );
    }

    /** Aucun groupe RSSI : seul le responsable du plan de test est prévenu. */
    public static function testReminderNoGroup(): string
    {
        return self::pick(
            __(
                'No CISO group is set (ISMS roles, People and policies tab, or Configuration GLPI Auto): only the '
                    . 'test plan owner is reminded.',
                'grcmanager'
            ),
            __(
                'No group with access to all audits is set (Internal audits block, Controls, audits and evidence '
                    . 'tab, or Configuration GLPI Auto): only the test plan owner is reminded.',
                'grcmanager'
            )
        );
    }

    /** Aide du bloc des tests automatisés (configuration). */
    public static function autoTestHelp(): string
    {
        return self::pick(
            __(
                'Automated tests are added on each control ("Automated tests" tab). When a test fails, the owner '
                    . 'of its test plan is warned at once; if it is still failing after the number of days below, '
                    . 'the CISO group is warned too. 0 never warns the CISO group.',
                'grcmanager'
            ),
            __(
                'Automated tests are added on each control ("Automated tests" tab). When a test fails, the owner '
                    . 'of its test plan is warned at once; if it is still failing after the number of days below, '
                    . 'the group with access to all audits is warned too. 0 never warns this group.',
                'grcmanager'
            )
        );
    }

    /** Délai d'escalade des tests automatisés (configuration). */
    public static function autoTestEscalation(): string
    {
        return self::pick(
            __('Escalate to the CISO group after (days of failure)', 'grcmanager'),
            __('Escalate to the group with access to all audits after (days of failure)', 'grcmanager')
        );
    }

    /** Aide de l'onglet des tests automatisés d'une mesure (%d : jours). */
    public static function autoTestTabHelp(): string
    {
        return self::pick(
            __(
                'When a test fails, the owner of the test plan is warned; if it still fails after %d days, the CISO '
                    . 'group is warned too.',
                'grcmanager'
            ),
            __(
                'When a test fails, the owner of the test plan is warned; if it still fails after %d days, the group '
                    . 'with access to all audits is warned too.',
                'grcmanager'
            )
        );
    }

    /** Pastille d'un test automatisé escaladé. */
    public static function autoTestEscalated(): string
    {
        return self::pick(
            __('Escalated to the CISO group', 'grcmanager'),
            __('Escalated to the group with access to all audits', 'grcmanager')
        );
    }

    // Issue #1567, lot 2 : audits (programme, couverture, grille, échantillonnage, groupe des audits).

    /** Type de ligne de la grille d'audit et critère des règles de couverture. */
    public static function auditRequirement(): string
    {
        return self::pick(
            __('ISMS requirement', 'grcmanager'),
            __('Management system requirement', 'grcmanager')
        );
    }

    /** Groupe des articles 4 à 10 dans les exigences proposées pour la grille. */
    public static function auditRequirementGroup(): string
    {
        return self::pick(
            __('ISMS requirements (clauses 4 to 10)', 'grcmanager'),
            __('Management system requirements (clauses 4 to 10)', 'grcmanager')
        );
    }

    /** Aide de l'ajout d'exigences à la grille d'audit. */
    public static function auditCatalogHelp(): string
    {
        return self::pick(
            __(
                'ISMS requirements (clauses 4 to 10), applicable Annex A controls of the statement of '
                    . 'applicability, and requirements of the enabled custom frameworks. Requirements already in '
                    . 'the checklist are not offered again.',
                'grcmanager'
            ),
            __(
                'Management system requirements (clauses 4 to 10), applicable controls, and requirements of '
                    . 'the enabled custom frameworks. Requirements already in the checklist are not offered again.',
                'grcmanager'
            )
        );
    }

    /** Aide de la page de couverture du programme d'audit. */
    public static function auditCoverageHelp(): string
    {
        return self::pick(
            __(
                'The audit programme must cover the whole ISMS over the certification cycle. For each ISMS '
                    . 'requirement and each applicable control, this page shows the last internal audit that gave '
                    . 'it a result in its audit checklist, and lists first those never audited over the period. '
                    . 'Cancelled audits and lines left "Not audited" do not count; the date is the actual date of '
                    . 'the audit, otherwise its planned date.',
                'grcmanager'
            ),
            __(
                'The audit programme must cover the whole management system over the certification cycle. '
                    . 'For each management system requirement and each applicable control, this page shows the '
                    . 'last internal audit that gave it a result in its audit checklist, and lists first those '
                    . 'never audited over the period. Cancelled audits and lines left "Not audited" do not count; '
                    . 'the date is the actual date of the audit, otherwise its planned date.',
                'grcmanager'
            )
        );
    }

    /** Couverture vide. */
    public static function auditCoverageEmpty(): string
    {
        return self::pick(
            __('No ISMS requirement nor applicable control to show.', 'grcmanager'),
            __('No management system requirement nor applicable control to show.', 'grcmanager')
        );
    }

    /** Programme d'audit : exigences qu'aucune grille du cycle n'a couvertes. */
    public static function auditUncovered(): string
    {
        return self::pick(
            __('ISMS requirements not covered by any audit checklist of the cycle:', 'grcmanager'),
            __('Management system requirements not covered by any audit checklist of the cycle:', 'grcmanager')
        );
    }

    /** Programme d'audit sans processus. */
    public static function auditNoProcess(): string
    {
        return self::pick(
            __(
                'No ISMS process yet. The processes of the programme are the ISMS activities of the '
                    . 'responsibility matrix.',
                'grcmanager'
            ),
            __(
                'No management system process yet. The processes of the programme are the management system '
                    . 'activities of the responsibility matrix.',
                'grcmanager'
            )
        );
    }

    /** Onglet Programme et indépendance : origine des processus. */
    public static function auditProcessesHelp(): string
    {
        return self::pick(
            __(
                'The processes are the ISMS activities of the responsibility matrix. The processes chosen '
                    . 'here fill the multi-year audit programme and are used to check the independence of the '
                    . 'auditors.',
                'grcmanager'
            ),
            __(
                'The processes are the management system activities of the responsibility matrix. The '
                    . 'processes chosen here fill the multi-year audit programme and are used to check the '
                    . 'independence of the auditors.',
                'grcmanager'
            )
        );
    }

    /** Aucune activité dans l'entité de l'audit (programme et échantillonnage). */
    public static function auditNoActivity(): string
    {
        return self::pick(
            __(
                'No ISMS activity in the entity of the audit: create them in the responsibility matrix first.',
                'grcmanager'
            ),
            __(
                'No management system activity in the entity of the audit: create them in the responsibility '
                    . 'matrix first.',
                'grcmanager'
            )
        );
    }

    /** Communication des résultats de l'audit à la direction. */
    public static function auditReportingHelp(): string
    {
        return self::pick(
            __(
                'The results of the audit must be reported to management (ISO 27001 9.2.2). The delivery '
                    . 'date and the recipient appear in the management review dossier (9.3.2 d 3).',
                'grcmanager'
            ),
            __(
                'The results of the audit must be reported to management (clause 9.2.2 of the ISO management '
                    . 'system standards). The delivery date and the recipient appear in the management review '
                    . 'dossier (9.3.2).',
                'grcmanager'
            )
        );
    }

    /** Échantillonnage de certification sans processus. */
    public static function samplingNoProcess(): string
    {
        return self::pick(
            __(
                'No ISMS process yet. The processes of the audit plan are those of the internal audit '
                    . 'programme: the ISMS activities of the responsibility matrix (for example context and scope, '
                    . 'ISMS planning, customer relations and contracts, asset management, access control, physical '
                    . 'security, operations, continuity, incidents, human resources, suppliers, information '
                    . 'protection, legal compliance, evaluation and improvement).',
                'grcmanager'
            ),
            __(
                'No management system process yet. The processes of the audit plan are those of the internal '
                    . 'audit programme: the management system activities of the responsibility matrix (for example '
                    . 'context and scope, planning, customer relations and contracts, operations, human resources, '
                    . 'suppliers, legal compliance, evaluation and improvement).',
                'grcmanager'
            )
        );
    }

    /** Onglet d'échantillonnage d'un audit de certification : origine des processus. */
    public static function samplingProcessesHelp(): string
    {
        return self::pick(
            __(
                'Copy here the processes that the audit plan of the certification body announces for this '
                    . 'audit. They are the processes of the internal audit programme (ISMS activities of the '
                    . 'responsibility matrix).',
                'grcmanager'
            ),
            __(
                'Copy here the processes that the audit plan of the certification body announces for this '
                    . 'audit. They are the processes of the internal audit programme (management system activities '
                    . 'of the responsibility matrix).',
                'grcmanager'
            )
        );
    }

    /** Libellé du groupe qui lit les documents de tous les audits (« Groupe RSSI »). */
    public static function auditGroup(): string
    {
        return self::pick(
            __('CISO group', 'grcmanager'),
            __('Group with access to all audits', 'grcmanager')
        );
    }

    /** Onglet Équipe : le groupe qui lit tous les audits (%s : son nom). */
    public static function auditGroupAccess(): string
    {
        return self::pick(
            __('The CISO group (%s) can access them too.', 'grcmanager'),
            __('The group with access to all audits (%s) can access them too.', 'grcmanager')
        );
    }

    /** Onglet Équipe : aucun groupe qui lit tous les audits. */
    public static function auditGroupMissing(): string
    {
        return self::pick(
            __('No CISO group is set in the plugin configuration.', 'grcmanager'),
            __('No group with access to all audits is set in the plugin configuration.', 'grcmanager')
        );
    }

    /** Grille d'audit refusée hors de l'équipe. */
    public static function checklistReserved(): string
    {
        return self::pick(
            __(
                'The audit checklist is reserved to the audit team and the CISO group, like the documents of '
                    . 'the audit. Ask the audit owner to add you to the "Team" tab.',
                'grcmanager'
            ),
            __(
                'The audit checklist is reserved to the audit team and the group with access to all audits, '
                    . 'like the documents of the audit. Ask the audit owner to add you to the "Team" tab.',
                'grcmanager'
            )
        );
    }

    /** Aide de la grille d'audit. */
    public static function checklistHelp(): string
    {
        return self::pick(
            __(
                'One line per audited requirement: write the question you asked, who you interviewed, the '
                    . 'evidence you examined (text, and documents of the "Documents" tab), then the result. For a '
                    . 'non-conformity, an observation or an opportunity for improvement, "Create the finding" '
                    . 'opens a pre-filled non-conformity that you review and save yourself. Like the documents of '
                    . 'the audit, only the audit team and the CISO group see this checklist.',
                'grcmanager'
            ),
            __(
                'One line per audited requirement: write the question you asked, who you interviewed, the '
                    . 'evidence you examined (text, and documents of the "Documents" tab), then the result. For a '
                    . 'non-conformity, an observation or an opportunity for improvement, "Create the finding" '
                    . 'opens a pre-filled non-conformity that you review and save yourself. Like the documents of '
                    . 'the audit, only the audit team and the group with access to all audits see this checklist.',
                'grcmanager'
            )
        );
    }

    /** Onglet des téléchargements des documents d'un audit. */
    public static function documentAccessesHelp(): string
    {
        return self::pick(
            __(
                'Every download of a document of the audit or its findings, by a team member or the CISO '
                    . 'group.',
                'grcmanager'
            ),
            __(
                'Every download of a document of the audit or its findings, by a team member or the group '
                    . 'with access to all audits.',
                'grcmanager'
            )
        );
    }

    /** Référence de l'aide de la page des audits. */
    public static function helpAuditReference(): string
    {
        return self::pick(
            __('ISO 27001, 9.2', 'grcmanager'),
            __('Clause 9.2 of the ISO management system standards', 'grcmanager')
        );
    }

    /** Objet de l'aide de la page du programme d'audit. */
    public static function helpProgrammePurpose(): string
    {
        return self::pick(
            __(
                'The internal audit programme over the certification cycle: which ISMS process is audited '
                    . 'which year, and which one is not covered yet.',
                'grcmanager'
            ),
            __(
                'The internal audit programme over the certification cycle: which management system process '
                    . 'is audited which year, and which one is not covered yet.',
                'grcmanager'
            )
        );
    }

    /** Référence de l'aide de la page du programme d'audit. */
    public static function helpProgrammeReference(): string
    {
        return self::pick(
            __('ISO 27001, 9.2.2; ISO 19011, 5', 'grcmanager'),
            __('Clause 9.2.2 of the ISO management system standards; ISO 19011, 5', 'grcmanager')
        );
    }

    /** Objet de l'aide de la page d'échantillonnage de certification. */
    public static function helpSamplingPurpose(): string
    {
        return self::pick(
            __(
                'The certification body samples the processes of your security management system over its '
                    . 'three-year cycle: it does not audit them all every year. This page copies its sampling '
                    . 'programme (processes in rows, years in columns) and, for the audit of the year, lists the '
                    . 'sampled processes with their previous findings and the screens to prepare.',
                'grcmanager'
            ),
            __(
                'The certification body samples the processes of your management system over its three-year '
                    . 'cycle: it does not audit them all every year. This page copies its sampling programme '
                    . '(processes in rows, years in columns) and, for the audit of the year, lists the sampled '
                    . 'processes with their previous findings and the screens to prepare.',
                'grcmanager'
            )
        );
    }

    /** Attendu de l'aide de la page d'échantillonnage de certification. */
    public static function helpSamplingExpected(): string
    {
        return self::pick(
            __(
                'Record each certification audit of the cycle with its planned date. Then tick, in the '
                    . 'column of each audit, the processes announced by the audit plan of the body, and save. '
                    . 'Before the audit, go through each sampled process: lift its previous findings and check the '
                    . 'controls and registers it relies on. The processes are those of the internal audit '
                    . 'programme (ISMS activities of the responsibility matrix).',
                'grcmanager'
            ),
            __(
                'Record each certification audit of the cycle with its planned date. Then tick, in the '
                    . 'column of each audit, the processes announced by the audit plan of the body, and save. '
                    . 'Before the audit, go through each sampled process: lift its previous findings and check the '
                    . 'controls and registers it relies on. The processes are those of the internal audit '
                    . 'programme (management system activities of the responsibility matrix).',
                'grcmanager'
            )
        );
    }

    /** Référence de l'aide de la page d'échantillonnage de certification. */
    public static function helpSamplingReference(): string
    {
        return self::pick(
            __('ISO/IEC 27006-1 (certification audit programme), ISO/IEC 27001 clause 9.2', 'grcmanager'),
            __(
                'ISO/IEC 17021-1 (certification audit programme), clause 9.2 of the ISO management system '
                    . 'standards',
                'grcmanager'
            )
        );
    }
}
