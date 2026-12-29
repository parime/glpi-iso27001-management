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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\AuditWorksheetReview;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use Html;
use Session;

/**
 * Issue #1905 : relecture des feuilles de travail exigée ou non pour terminer un audit interne.
 */
final class AuditWorksheetBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-audit-worksheet-config';

    public static function tab(): string
    {
        return 'controls';
    }

    public static function order(): int
    {
        return 15;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_audit_worksheet.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['worksheet_closure_needs_review' => AuditWorksheetReview::closureNeedsReview()];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_audit_worksheet'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $needed = !empty($_POST[AuditWorksheetReview::CONFIG_KEY]);
        if ($needed !== AuditWorksheetReview::closureNeedsReview()) {
            AuditWorksheetReview::setClosureNeedsReview($needed);
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [AuditWorksheetReview::CONFIG_KEY => $needed],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        Html::redirect(ConfigTabs::url('controls', self::ANCHOR));
    }
}
