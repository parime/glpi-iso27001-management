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

use Migration;
use RuntimeException;
use Session;
use Throwable;

/**
 * Issue #1800 : export des données avant la désinstallation, refus de désinstaller si l'export échoue.
 *
 * GLPI ignore la valeur rendue par la fonction de désinstallation d'un plugin (Plugin::uninstall()) :
 * seule une exception l'arrête avant qu'il ne marque le plugin « non installé ». Le refus passe donc
 * par une exception, précédée d'un message affiché à l'administrateur.
 */
final class UninstallBackup
{
    /**
     * @return array{path: string, tables: int, rows: int, seconds: float, bytes: int}
     */
    public static function exportOrRefuse(?string $directory = null): array
    {
        $directory ??= DataBackup::directory();
        try {
            $result = DataBackup::export($directory);
        } catch (Throwable $e) {
            $message = sprintf(
                __('Uninstallation refused: the plugin data could not be exported (%s).', 'grcmanager'),
                $e->getMessage()
            ) . ' ' . sprintf(
                __(
                    'Nothing was deleted. Free disk space or make this folder writable, then try again: %s',
                    'grcmanager'
                ),
                $directory
            );
            self::restoreAutomaticActions();
            Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

            throw new RuntimeException($message, 0, $e);
        }
        Session::addMessageAfterRedirect(htmlescape(
            sprintf(__('The plugin data was exported before uninstalling to %s.', 'grcmanager'), $result['path'])
            . ' ' . sprintf(
                __('To restore it after reinstalling the plugin: %s', 'grcmanager'),
                'php bin/console plugins:grcmanager:backup:restore <file> --apply'
            )
        ), false, INFO);

        return $result;
    }

    /**
     * GLPI retire les tâches automatiques du plugin avant d'appeler sa désinstallation : après un
     * refus, l'installation (sans effet sur un schéma à jour) les enregistre de nouveau.
     */
    private static function restoreAutomaticActions(): void
    {
        try {
            (new Installer())->install(new Migration(PLUGIN_GRCMANAGER_VERSION));
        } catch (Throwable) {
            // Le refus reste prioritaire : les tâches se réenregistrent à la prochaine mise à jour.
        }
    }
}
