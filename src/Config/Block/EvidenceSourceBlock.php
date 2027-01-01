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
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Config\EvidenceSourceSettings;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\EvidenceSource;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Access\EntraGraphConfig;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceFolder;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceSourceRules;
use Html;
use Session;

/**
 * Issue #1449 : sources surveillées des preuves. L'administrateur choisit le dossier des preuves
 * (sous le dossier des fichiers de GLPI), les bibliothèques SharePoint que les preuves peuvent
 * désigner (lues par la connexion Microsoft Entra ID existante), la taille maximale d'un fichier et
 * l'interrupteur de la tâche automatique « evidencesourcewatch » (désactivée par défaut). Chaque
 * preuve choisit ensuite sa source dans l'onglet « Validités des preuves » de son élément.
 * Voir : lecture du plugin ; enregistrer : modification du plugin et de la configuration de GLPI
 * (chemin sur le serveur).
 */
final class EvidenceSourceBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-evidence-sources';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 88;
    }

    public static function after(): string
    {
        return 'ConfigScanImport';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_evidence_source.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return EvidenceSourceSettings::canView();
    }

    public static function data(): array
    {
        $last = EvidenceSourceSettings::lastRun();
        $relative = EvidenceSourceSettings::relativeDir();

        return [
            'evidence_source' => [
                'relative'        => $relative,
                'default'         => EvidenceSourceFolder::DEFAULT_RELATIVE,
                'found'           => $relative !== '' && EvidenceSourceSettings::directory() !== null,
                'libraries'       => EvidenceSourceRules::formatLibraries(EvidenceSourceSettings::libraries()),
                'library_count'   => count(EvidenceSourceSettings::libraries()),
                'graph_ready'     => EntraGraphConfig::isConfigured(),
                'graph_url'       => ConfigTabs::anchorUrl(EntraGraphConnectorBlock::ANCHOR),
                'max_mb'          => EvidenceSourceSettings::maxMb(),
                'max_max_mb'      => EvidenceSourceRules::MAX_MAX_MB,
                'extensions'      => implode(', ', array_map(
                    static fn (string $ext): string => '.' . $ext,
                    EvidenceSourceRules::EXTENSIONS
                )),
                'enabled'         => EvidenceSourceSettings::isEnabled(),
                'task_label'      => EvidenceSource::cronInfo(EvidenceSourceSettings::CRON_NAME)['description'] ?? '',
                'can_edit'        => EvidenceSourceSettings::canEdit(),
                'last_date'       => $last['date'] !== '' ? (string) Html::convDateTime($last['date']) : '',
                'last'            => $last,
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_evidence_sources'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(Config::$rightname, UPDATE);
        self::save();
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $saved = EvidenceSourceSettings::save(
            (string) ($_POST['evidence_source_dir'] ?? ''),
            (string) ($_POST['evidence_source_libraries'] ?? ''),
            (int) ($_POST['evidence_source_max_mb'] ?? 0),
            !empty($_POST['evidence_source_enabled'])
        );
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(match ($saved['error']) {
                'empty'  => __(
                    'Set the evidence folder or at least one SharePoint library before enabling the automatic check.',
                    'grcmanager'
                ),
                'create' => __(
                    'Not saved: the folder could not be created under the GLPI files folder. Check the rights of '
                        . 'the web server.',
                    'grcmanager'
                ),
                default  => __(
                    'Not saved: give a folder relative to the GLPI files folder, made of simple names (letters, '
                        . 'digits, dot, dash, underscore) separated by /, without "..".',
                    'grcmanager'
                ),
            }), false, ERROR);

            return;
        }
        if ($saved['invalid'] > 0) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __(
                    '%d SharePoint line(s) ignored: write one library per line as '
                        . '"https://tenant.sharepoint.com/sites/Site | Library".',
                    'grcmanager'
                ),
                $saved['invalid']
            )), false, WARNING);
        }
        if ($saved['changes'] !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $saved['changes']]);
        }
        EvidenceSourceSettings::syncCronState(EvidenceSourceSettings::isEnabled());
        Session::addMessageAfterRedirect(htmlescape(__('Evidence source settings saved.', 'grcmanager')));
    }
}
