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
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\DoraTest;
use GlpiPlugin\Grcmanager\DoraTestingConfig;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Dora\TlptRules;
use Html;
use Session;

/**
 * Issue #1893 : réglages des tests DORA, à la suite de l'entité qui tient le registre : désignation pour les
 * TLPT, fréquence fixée par l'autorité, délai du rappel. Montré seulement si DORA est activé.
 */
final class DoraTestingBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-dora-testing-settings';

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function after(): string
    {
        return 'DoraRegister';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_dora_testing.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return parent::canView() && DoraTest::moduleEnabled();
    }

    public static function data(): array
    {
        $settings = DoraTestingConfig::load();

        return [
            'dora_testing' => $settings + [
                'nobody'         => $settings['designated'] && !DoraTestingConfig::tlptRightGranted(),
                'max_months'     => TlptRules::MAX_MONTHS,
                'max_alert_days' => TlptRules::MAX_ALERT_DAYS,
                'profiles_url'   => \Profile::canView() ? \Profile::getSearchURL() : '',
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_dora_testing'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (!DoraTest::moduleEnabled()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        $before = DoraTestingConfig::load();
        DoraTestingConfig::save([
            'designated' => !empty($_POST['tlpt_designated']),
            'months'     => $_POST['tlpt_months'] ?? null,
            'alert_days' => $_POST['tlpt_alert_days'] ?? null,
        ]);
        $after = DoraTestingConfig::load();
        if ($after !== $before) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => [
                DoraTestingConfig::CONFIG_KEY => ['old' => $before, 'new' => $after],
            ]]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('DORA testing settings saved.', 'grcmanager')));
        Html::redirect(ConfigTabs::url('frameworks', self::ANCHOR));
    }
}
