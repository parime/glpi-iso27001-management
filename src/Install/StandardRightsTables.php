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

use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\StandardRights;
use Migration;
use ProfileRight;

/**
 * Issue #1529 : droits par norme (StandardRights). Aucune table.
 *
 * Chaque droit est créé une seule fois (sa présence sert de repère) :
 * - accès au SMSI : chaque profil qui a déjà un accès au module (au moins un bit du droit commun ou
 *   d'un droit de rubrique) le reçoit. Toutes les données existantes relèvent du SMSI : personne ne
 *   gagne ni ne perd un accès ;
 * - autres normes : personne, sauf le Super-Admin, qui reçoit toutes les normes ;
 * - première installation : seul le Super-Admin les reçoit, comme le droit commun.
 * Ensuite, une mise à jour ne touche plus jamais aux droits réglés par l'administrateur.
 */
final class StandardRightsTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        foreach (StandardRights::names() as $right) {
            self::create($right);
        }
    }

    /** Crée le droit $right s'il n'existe pas (voir la règle de la classe). */
    public static function create(string $right): void
    {
        global $DB;

        if ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => $right]])->count() > 0) {
            return;
        }
        $granted = $right === StandardRights::ISO27001 ? self::profilesWithAccess() : [];
        $superAdmins = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_profiles',
            'WHERE'  => ['name' => 'Super-Admin'],
        ]);
        foreach ($superAdmins as $row) {
            $granted[] = (int) $row['id'];
        }
        ProfileRight::addProfileRights([$right]);
        foreach (array_unique($granted) as $profile) {
            $DB->update('glpi_profilerights', ['rights' => READ], ['profiles_id' => $profile, 'name' => $right]);
        }
    }

    /**
     * Profils qui ont au moins un bit du droit commun ou d'un droit de rubrique.
     *
     * @return list<int>
     */
    public static function profilesWithAccess(): array
    {
        global $DB;

        $profiles = [];
        $rows = $DB->request([
            'SELECT' => ['profiles_id'],
            'FROM'   => 'glpi_profilerights',
            'WHERE'  => [
                'name'   => array_merge([Installer::RIGHT_NAME], SectionRights::names()),
                'rights' => ['>', 0],
            ],
        ]);
        foreach ($rows as $row) {
            $profiles[] = (int) $row['profiles_id'];
        }

        return array_values(array_unique($profiles));
    }

    public static function uninstall(Migration $migration): void
    {
        ProfileRight::deleteProfileRights(StandardRights::names());
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
