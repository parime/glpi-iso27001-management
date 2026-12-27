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
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\DocumentDownload;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Access\DocumentDownloadRules;
use Session;

/**
 * Issue #1823 : journal facultatif des téléchargements de tous les documents (désactivé par
 * défaut), sa durée de conservation et les comptes techniques exclus. Réglage seulement : la
 * lecture se fait dans « Accès et comptes > Activité d'un compte ». Modification réservée à qui
 * peut modifier la configuration du plugin et les registres sensibles (données personnelles).
 */
final class DocumentDownloadLogBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-document-download-log-config';

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 27;
    }

    public static function after(): string
    {
        return 'MfaRemoteAccess';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_document_download_log.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(Installer::SENSITIVE_RIGHT, READ);
    }

    public static function data(): array
    {
        return [
            'document_download_log' => DocumentDownload::settings() + [
                'enabled_key'   => DocumentDownload::ENABLED_KEY,
                'retention_key' => DocumentDownload::RETENTION_KEY,
                'excluded_key'  => DocumentDownload::EXCLUDED_KEY,
                'min'           => DocumentDownloadRules::RETENTION_MIN_DAYS,
                'max'           => DocumentDownloadRules::RETENTION_MAX_DAYS,
                'default'       => DocumentDownloadRules::RETENTION_DEFAULT_DAYS,
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_document_download_log'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(Installer::SENSITIVE_RIGHT, UPDATE);
        DocumentDownload::saveSettings($_POST);
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
