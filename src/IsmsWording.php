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
                'No group with access to all audits is set (management system roles, People and policies tab, or '
                    . 'Configuration GLPI Auto): only the test plan owner is reminded.',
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
}
