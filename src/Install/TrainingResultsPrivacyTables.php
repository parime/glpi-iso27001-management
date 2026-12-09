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

use GlpiPlugin\Grcmanager\TrainingResultsPrivacy;
use Migration;
use ProfileRight;

/**
 * Issue #1426 : droit distinct « Lire les résultats nominatifs » des formations.
 *
 * Aucune table. À sa création (une seule fois : la présence du droit sert de repère), chaque
 * profil qui lit aujourd'hui les formations (lecture du droit commun du SMSI) le reçoit : personne
 * ne perd de fonction à la mise à jour. Le Super-Admin le reçoit aussi à l'installation. Ensuite,
 * une mise à jour ne touche plus jamais aux droits réglés par l'administrateur.
 */
final class TrainingResultsPrivacyTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        $right = TrainingResultsPrivacy::RIGHT;
        if ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => $right]])->count() > 0) {
            return;
        }
        ProfileRight::addProfileRights([$right]);
        $readers = [];
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => Installer::RIGHT_NAME]]) as $row) {
            if (((int) $row['rights'] & READ) !== 0) {
                $readers[] = (int) $row['profiles_id'];
            }
        }
        $superAdmins = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_profiles',
            'WHERE'  => ['name' => 'Super-Admin'],
        ]);
        foreach ($superAdmins as $row) {
            $readers[] = (int) $row['id'];
        }
        foreach (array_unique($readers) as $profileId) {
            $DB->update('glpi_profilerights', ['rights' => READ], ['profiles_id' => $profileId, 'name' => $right]);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        ProfileRight::deleteProfileRights([TrainingResultsPrivacy::RIGHT]);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
