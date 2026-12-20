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

use GlpiPlugin\Grcmanager\ActiveStandards;
use Migration;

/**
 * Issue #1531 : normes actives. Aucune table : le réglage est dans le contexte de configuration du
 * plugin (supprimé avec lui à la désinstallation). L'installation ou la mise à jour enregistre les
 * normes d'avant le réglage (le SMSI, et le RGPD si son registre sert déjà) : rien ne change à
 * l'écran ; un choix déjà fait n'est jamais modifié.
 *
 * Issue #1568 : une installation neuve laisse le choix « à confirmer » (première étape de la liste de
 * démarrage) ; une mise à jour le tient pour confirmé.
 */
final class ActiveStandardsTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        ActiveStandards::storeDefaultsIfMissing();
        ActiveStandards::storeConfirmationIfMissing(self::isUpdate());
    }

    /** Mise à jour d'une installation existante (le plugin était déjà installé dans GLPI). */
    private static function isUpdate(): bool
    {
        $plugin = new \Plugin();

        return $plugin->getFromDBbyDir('grcmanager') && (int) $plugin->fields['state'] !== \Plugin::NOTINSTALLED;
    }

    public static function uninstall(Migration $migration): void
    {
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
