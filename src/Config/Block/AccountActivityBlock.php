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
use GlpiPlugin\Grcmanager\DocumentDownloadLog;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\AccountActivity\AccountActivityRules;
use Html;
use Session;

/**
 * Issue #1823 : traçabilité facultative du téléchargement de tous les documents (désactivée par
 * défaut), durée de conservation et comptes techniques exclus. Modifier exige le droit de modifier la
 * configuration du plugin et celui des registres sensibles (la vue « Activité d'un compte » en dépend).
 */
final class AccountActivityBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'general';
    }

    public static function order(): int
    {
        return 900;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_account_activity.html.twig';
    }

    public static function anchors(): array
    {
        return ['grc-account-activity-config'];
    }

    public static function data(): array
    {
        return [
            'account_activity' => DocumentDownloadLog::config() + [
                'max'     => AccountActivityRules::RETENTION_MAX_DAYS,
                'default' => AccountActivityRules::RETENTION_DEFAULT_DAYS,
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_account_activity'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(Installer::SENSITIVE_RIGHT, UPDATE);
        DocumentDownloadLog::saveConfig(
            $_POST['account_activity_log_all_downloads'] ?? '0',
            $_POST['account_activity_download_retention_days'] ?? null,
            $_POST['account_activity_excluded_accounts'] ?? ''
        );
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        Html::back(); // never : revient sur l'onglet
    }
}
