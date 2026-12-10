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
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\ControlAutoTest;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Control\ControlAutoTestRules;
use Html;
use Session;

/**
 * Issue #1440 : escalade des tests automatiques des mesures (nombre de jours d'échec avant de
 * prévenir le groupe RSSI, 0 : jamais). Lecture avec le droit de lire le plugin, enregistrement
 * avec celui de le modifier. Les tests eux-mêmes se gèrent sur la fiche de chaque mesure.
 */
final class ControlAutoTestBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-controlautotest-settings';

    public static function tab(): string
    {
        return 'controls';
    }

    public static function order(): int
    {
        return 35;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_control_auto_test.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'controlautotest_escalation_days' => ControlAutoTest::escalationDays(),
            'controlautotest_max_days'        => ControlAutoTestRules::MAX_ESCALATION_DAYS,
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_controlautotest_settings'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (ControlAutoTest::saveEscalationDays($_POST['controlautotest_escalation_days'] ?? '')) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                ControlAutoTest::ESCALATION_KEY => ControlAutoTest::escalationDays(),
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Automated test settings saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
