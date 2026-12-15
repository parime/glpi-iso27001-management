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

use GlpiPlugin\Grcmanager\Services\Cve\RejectedCvePurge;
use Migration;

/**
 * Issue #1619 : à la mise à jour, purge des CVE rejetées par NVD enregistrées avant le correctif
 * (cache d'enrichissement, CVE du parc et leurs liens, voir RejectedCvePurge). Aucune table :
 * migration de données seule, rejouable (sans CVE rejetée en base, rien n'est écrit). La tâche
 * planifiée des vulnérabilités du parc refait la même purge à chaque passage.
 */
final class RejectedCveTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        RejectedCvePurge::purgeStored();
    }

    public static function uninstall(Migration $migration): void
    {
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
