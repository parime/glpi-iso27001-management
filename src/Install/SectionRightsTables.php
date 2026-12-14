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
use Migration;
use ProfileRight;

/**
 * Issue #1478 : droits par rubrique (SectionRights). Aucune table.
 *
 * Chaque droit est créé une seule fois (sa présence sert de repère) :
 * - mise à jour d'une instance où le droit commun du SMSI existe : chaque profil reçoit la valeur
 *   qu'il a aujourd'hui pour le droit commun (lecture, création, modification, corbeille,
 *   suppression), donc exactement les mêmes accès aux écrans de la rubrique qu'avant ;
 * - première installation (le droit commun n'existe pas encore) : seul le Super-Admin le reçoit,
 *   comme le droit commun.
 * Ensuite, une mise à jour ne touche plus jamais aux droits réglés par l'administrateur.
 *
 * Issue #1481 : le droit repris est SectionRights::source() (droit commun, ou droit dédié que la
 * rubrique suivait déjà, comme les registres sensibles pour les risques). Si ce droit dédié n'existe
 * pas encore (mise à jour d'une version qui ne l'avait pas, où la rubrique suivait le droit commun),
 * le droit commun est repris.
 */
final class SectionRightsTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        foreach (SectionRights::names() as $right) {
            self::create($right);
        }
    }

    /**
     * Crée le droit $right s'il n'existe pas, avec la valeur que chaque profil a pour le droit que la
     * rubrique suivait jusque-là (SectionRights::source()).
     */
    public static function create(string $right): void
    {
        global $DB;

        if ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => $right]])->count() > 0) {
            return;
        }
        $general = self::rowsOf(SectionRights::source($right));
        if ($general === []) {
            $general = self::rowsOf(Installer::RIGHT_NAME);
        }
        ProfileRight::addProfileRights([$right]);
        if ($general !== []) {
            foreach ($general as $row) {
                $DB->update(
                    'glpi_profilerights',
                    ['rights' => (int) $row['rights'] & ALLSTANDARDRIGHT],
                    ['profiles_id' => (int) $row['profiles_id'], 'name' => $right]
                );
            }

            return;
        }
        $superAdmins = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_profiles',
            'WHERE'  => ['name' => 'Super-Admin'],
        ]);
        foreach ($superAdmins as $row) {
            $DB->update(
                'glpi_profilerights',
                ['rights' => ALLSTANDARDRIGHT],
                ['profiles_id' => (int) $row['id'], 'name' => $right]
            );
        }
    }

    /**
     * Valeur du droit $name de chaque profil.
     *
     * @return list<array<string, mixed>>
     */
    private static function rowsOf(string $name): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'SELECT' => ['profiles_id', 'rights'],
            'FROM'   => 'glpi_profilerights',
            'WHERE'  => ['name' => $name],
        ]), false);
    }

    public static function uninstall(Migration $migration): void
    {
        ProfileRight::deleteProfileRights(SectionRights::names());
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
