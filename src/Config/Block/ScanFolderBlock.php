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

use Config;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables;
use GlpiPlugin\Grcmanager\ScanFolder;
use GlpiPlugin\Grcmanager\ScannerImport;
use GlpiPlugin\Grcmanager\Services\Scanner\ScanFolderAccess;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports;
use Session;

/**
 * Issue #2017 : dossiers surveillés des rapports ZAP, Nuclei, Nmap et Burp Suite, onglet Parc, après la clôture
 * des constats. Réglages seulement : le journal des lectures est sur la page des rapports de scanners. Régler un
 * dossier du serveur demande aussi la modification de la configuration de GLPI.
 */
final class ScanFolderBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-scan-folder-settings';

    public static function tab(): string
    {
        return 'assets';
    }

    public static function after(): string
    {
        return 'PentestFindings';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_scan_folder.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return ScanFolder::canViewSettings();
    }

    public static function data(): array
    {
        $canEdit = ScanFolder::canEditSettings();

        return [
            'scan_folder' => [
                // Chemins du serveur : seulement à qui peut les régler.
                'roots'       => $canEdit ? ScanFolder::access()->roots() : [],
                'constant'    => ScanFolder::ROOTS_CONSTANT,
                'folders'     => array_map(
                    static fn (array $row): array => $canEdit ? $row : ['folder' => ''] + $row,
                    ScanFolder::listing()
                ),
                'events'      => $canEdit ? ScanFolder::eventChoices() : [],
                'event_field' => ScannerImportTables::EVENT_FK,
                'after_read'  => ScanFolder::afterReadLabels(),
                'entity'      => (int) Session::getActiveEntity(),
                'can_edit'    => $canEdit,
                'task_label'  => ScanFolder::cronInfo(ScanFolder::CRON_NAME)['description'] ?? '',
                'extensions'  => '.' . implode(', .', ScanFolderAccess::EXTENSIONS),
                'max_mb'      => intdiv(ScannerReports::MAX_BYTES, 1048576),
                'quiet'       => intdiv(ScanFolderAccess::QUIET, 60),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_scan_folder']) && !isset($_POST['delete_scan_folder'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(ScannerImport::RIGHTNAME, UPDATE);
        Session::checkRight(Config::$rightname, UPDATE);
        if (!ScanFolder::canEditSettings()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        $folder = new ScanFolder();
        $id = (int) ($_POST['scan_folder'] ?? 0);
        if (
            $id > 0
            && (!$folder->getFromDB($id) || !Session::haveAccessToEntity((int) $folder->fields['entities_id']))
        ) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        if (isset($_POST['save_scan_folder'])) {
            self::save($folder);
        } elseif ($id > 0) {
            self::delete($folder);
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(ScanFolder $folder): void
    {
        $input = [
            'name'        => (string) ($_POST['scan_name'] ?? ''),
            'folder'      => (string) ($_POST['scan_folder_path'] ?? ''),
            'entities_id' => (int) ($_POST['scan_entities_id'] ?? -1),
            'after_read'  => (string) ($_POST['scan_after_read'] ?? ''),
            'is_active'   => empty($_POST['scan_is_active']) ? 0 : 1,
            ScannerImportTables::EVENT_FK => (int) ($_POST['scan_event'] ?? 0),
        ];
        if ($folder->isNewItem()) {
            $saved = (int) $folder->add($input) > 0;
        } else {
            // Test d'intrusion que la personne ne peut pas lire : gardé, jamais effacé sans le dire.
            $current = (int) $folder->fields[ScannerImportTables::EVENT_FK];
            if ($input[ScannerImportTables::EVENT_FK] === 0 && !empty($_POST['scan_event_hidden'])) {
                $input[ScannerImportTables::EVENT_FK] = $current;
            }
            $saved = (bool) $folder->update($input + ['id' => (int) $folder->getID()]);
        }
        if (!$saved) {
            return;
        }
        AuditLog::record('config_change', ScanFolder::class, (int) $folder->getID(), 0, 'success', [
            'changes' => $input,
        ]);
        Session::addMessageAfterRedirect(htmlescape(__('Watched folder settings saved.', 'grcmanager')));
    }

    private static function delete(ScanFolder $folder): void
    {
        $id = (int) $folder->getID();
        $entity = (int) $folder->fields['entities_id'];
        if ($folder->delete(['id' => $id], true)) {
            AuditLog::record('purge', ScanFolder::class, $id, entitiesId: $entity);
            Session::addMessageAfterRedirect(htmlescape(__(
                'Folder no longer watched. Its files and the findings already imported are kept.',
                'grcmanager'
            )));
        }
    }
}
