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

use CronTask;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\CrisisAlert;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Continuity\CrisisAlertRules as Rules;
use Html;
use Session;

/**
 * Issue #1897 : alertes de crise (désactivées par défaut), délai avant le suppléant et suite automatique.
 */
final class CrisisAlertBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-crisis-alert-config';

    public static function tab(): string
    {
        return 'risks';
    }

    /** Même place demandée que « État des services », affiché le premier des deux (ordre des fichiers). */
    public static function after(): string
    {
        return 'ContinuityPlan';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_crisis_alert.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $task = new CronTask();
        $found = $task->getFromDBByCrit(['itemtype' => CrisisAlert::class, 'name' => CrisisAlert::CRON_NAME]);

        return [
            'crisis_alert_settings' => CrisisAlert::settings() + [
                'min'      => Rules::MIN_DELAY,
                'max'      => Rules::MAX_DELAY,
                'cron_url' => $found && (bool) Session::haveRight('config', READ)
                    ? CronTask::getFormURLWithID((int) $task->getID()) : '',
                'last_run' => $found && !empty($task->fields['lastrun'])
                    ? (string) Html::convDateTime((string) $task->fields['lastrun']) : '',
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_crisis_alert_settings'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        CrisisAlert::saveSettings([
            'enabled' => $_POST['crisis_alert_enabled'] ?? '',
            'delay'   => $_POST['crisis_alert_delay'] ?? null,
            'auto'    => $_POST['crisis_alert_auto'] ?? '',
        ]);
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
