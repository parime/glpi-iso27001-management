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

namespace GlpiPlugin\Grcmanager\Install;

use GlpiPlugin\Grcmanager\CrisisExerciseReview;
use GlpiPlugin\Grcmanager\ReleaseValidation;
use PluginGrcmanagerSecurityIncident;
use ProfileRight;

/**
 * Droits du plugin à leur création (issue #1717, règle de glpi-plugin-template) : chaque droit est
 * créé à 0 pour tous les profils, puis accordé au profil d'id 4 (Super-Admin livré par GLPI, même
 * renommé) et au profil actif de la personne qui installe ; la session est mise à jour, le menu
 * apparaît sans se reconnecter. Un droit qui existe déjà n'est jamais réécrit : une mise à jour garde
 * les réglages faits dans Administration > Profils, y compris un Super-Admin volontairement
 * restreint. Avant, les droits étaient accordés à chaque mise à jour au profil nommé « Super-Admin »,
 * introuvable s'il avait été renommé.
 */
final class InitialRights
{
    /** Profil Super-Admin livré par GLPI. */
    public const SUPER_ADMIN_PROFILE = 4;

    /**
     * Profils qui reçoivent un droit à sa création : le Super-Admin et le profil actif, s'ils existent.
     *
     * @return list<int>
     */
    public static function profiles(): array
    {
        $candidates = [self::SUPER_ADMIN_PROFILE, (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0)];
        $profiles = [];
        foreach (array_unique($candidates) as $id) {
            if ($id > 0 && countElementsInTable('glpi_profiles', ['id' => $id]) > 0) {
                $profiles[] = $id;
            }
        }

        return $profiles;
    }

    /**
     * Accorde $value pour $right aux profils de profiles(), session comprise. Appelé juste après
     * ProfileRight::addProfileRights() : la ligne existe, elle est mise à jour directement.
     * ProfileRight::updateProfileRights() recalculerait le cache des droits possibles de GLPI au
     * milieu de l'installation (droits pas encore tous créés) et le laisserait incomplet.
     */
    public static function grant(string $right, int $value): void
    {
        global $DB;

        $activeProfile = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
        foreach (self::profiles() as $id) {
            $DB->update('glpi_profilerights', ['rights' => $value], ['profiles_id' => $id, 'name' => $right]);
            if ($id === $activeProfile) {
                $_SESSION['glpiactiveprofile'][$right] = $value;
            }
        }
    }

    /** Droit absent de la base : à créer (et accorder) maintenant. */
    public static function isNew(string $right): bool
    {
        return countElementsInTable('glpi_profilerights', ['name' => $right]) === 0;
    }

    /**
     * Droits principaux du plugin, créés une seule fois : ProfileRight::addProfileRights() insère sans
     * vérifier et échouerait sur la clé unique à une installation rejouée.
     */
    public static function installMainRights(): void
    {
        if (self::isNew(Installer::RIGHT_NAME)) {
            ProfileRight::addProfileRights([Installer::RIGHT_NAME]);
            // Issue #140 : notes de travail ; issue #777 : décision de mise en production.
            self::grant(Installer::RIGHT_NAME, ALLSTANDARDRIGHT | READNOTE | UPDATENOTE | ReleaseValidation::DECIDE);
        }

        // Registres sensibles : à sa création, le droit reprend pour chaque profil la valeur du droit
        // général (READ à PURGE) ; rien ne change pour personne tant que l'administrateur ne le
        // restreint pas dans l'onglet GRC Manager des profils.
        if (self::isNew(Installer::SENSITIVE_RIGHT)) {
            ProfileRight::addProfileRights([Installer::SENSITIVE_RIGHT]);
            self::copy(Installer::RIGHT_NAME, Installer::SENSITIVE_RIGHT);
            self::grant(Installer::SENSITIVE_RIGHT, ALLSTANDARDRIGHT);
        }

        // Issue #377 : continuité d'activité. À sa création, il reprend pour chaque profil la valeur
        // du droit des registres sensibles : personne n'obtient un accès qu'il n'avait pas.
        if (self::isNew(Installer::CONTINUITY_RIGHT)) {
            ProfileRight::addProfileRights([Installer::CONTINUITY_RIGHT]);
            self::copy(Installer::SENSITIVE_RIGHT, Installer::CONTINUITY_RIGHT);
            // Issue #732 : validation des bilans d'exercice de crise, droit dédié.
            self::grant(Installer::CONTINUITY_RIGHT, ALLSTANDARDRIGHT | CrisisExerciseReview::VALIDATE);
        }

        // Issue #375 : registre des traitements (RGPD). À sa création, seuls le Super-Admin et la
        // personne qui installe l'ont : l'administrateur le donne au DPO dans l'onglet des profils.
        if (self::isNew(Installer::GDPR_RIGHT)) {
            ProfileRight::addProfileRights([Installer::GDPR_RIGHT]);
            self::grant(Installer::GDPR_RIGHT, ALLSTANDARDRIGHT);
        }

        // Incidents de sécurité (objet ITIL absorbé de glpi-security-incidents) : ALLSTANDARDRIGHT
        // seul ne suffit pas, getRights() ajoute READALL (sans lui, 403 sur un incident dont on n'est
        // pas acteur). `rule_grcmanager_securityincident` est requis par convention du cœur.
        $incidentRights = [
            Installer::SECURITY_INCIDENT_RIGHT      => ALLSTANDARDRIGHT | PluginGrcmanagerSecurityIncident::READALL,
            Installer::SECURITY_INCIDENT_RULE_RIGHT => ALLSTANDARDRIGHT,
        ];
        foreach ($incidentRights as $right => $value) {
            if (self::isNew($right)) {
                ProfileRight::addProfileRights([$right]);
                self::grant($right, $value);
            }
        }
    }

    /** Recopie dans $to la valeur de $from pour chaque profil, limitée aux droits standards. */
    private static function copy(string $from, string $to): void
    {
        global $DB;

        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => $from]]) as $row) {
            $DB->update(
                'glpi_profilerights',
                ['rights' => (int) $row['rights'] & ALLSTANDARDRIGHT],
                ['profiles_id' => (int) $row['profiles_id'], 'name' => $to]
            );
        }
    }
}
