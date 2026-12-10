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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFile;
use GlpiPlugin\Grcmanager\Services\Settings\SettingsFileStore;

/**
 * Issue #1450 : réglages en fichier (export et import YAML). Onglet « Général » : le fichier couvre
 * les réglages de tous les onglets (risques, mesures, personnes, incidents, connecteurs, parc), il
 * n'appartient donc à aucun d'eux en particulier. Les formulaires envoient vers
 * front/settingsfile.php (téléchargement, puis aperçu des différences avant application).
 */
final class SettingsFileBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-settings-file';

    public static function tab(): string
    {
        return 'general';
    }

    public static function order(): int
    {
        return 10;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_settings_file.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    /** Montré seulement à qui peut modifier la configuration du plugin (droit de l'export). */
    public static function canView(): bool
    {
        return SettingsFileStore::canUse();
    }

    public static function data(): array
    {
        return [
            'settings_file_url'       => self::pageUrl(),
            'settings_file_can_apply' => SettingsFileStore::canApply(),
            'settings_file_max_kb'    => intdiv(SettingsFile::MAX_BYTES, 1024),
        ];
    }

    public static function pageUrl(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/settingsfile.php';
    }
}
