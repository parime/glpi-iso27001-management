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
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Config\EntityRegisterBlock;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftCampaign;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftRules;
use GlpiPlugin\Grcmanager\SwiftAttestation;
use GlpiPlugin\Grcmanager\SwiftRequirement;
use Html;
use Session;
use Toolbox;

/**
 * Issue #1886 : entités GLPI suivies pour Swift, avec leur type d'architecture, et dates de la campagne
 * d'attestation. Affiché quand le référentiel est coché.
 */
final class SwiftBlock extends EntityRegisterBlock
{
    public static function order(): int
    {
        return 91;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_swift.html.twig';
    }

    public static function anchors(): array
    {
        return [SwiftRules::CONFIG_ANCHOR];
    }

    public static function data(): array
    {
        $enabled = SwiftRequirement::isFrameworkEnabled();
        $campaign = [];
        foreach ($enabled ? SwiftAttestation::settings() : [] as $key => $date) {
            [$month, $day] = array_map('intval', explode('-', $date));
            $campaign[$key] = ['month' => $month, 'day' => $day];
        }

        return [
            'swift_enabled'       => $enabled,
            'swift_entities'      => $enabled ? SwiftRequirement::configRows() : [],
            'swift_architectures' => SwiftRequirement::scopeLabels(),
            'swift_campaign'      => $campaign,
            'swift_months'        => $enabled ? Toolbox::getMonthsOfYearArray() : [],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_swift_campaign'])) {
            return parent::handle();
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $before = SwiftAttestation::settings();
        $saved = SwiftAttestation::saveSettings(
            SwiftCampaign::dayOfYear($_POST['swift_opening_month'] ?? null, $_POST['swift_opening_day'] ?? null),
            SwiftCampaign::dayOfYear($_POST['swift_closing_month'] ?? null, $_POST['swift_closing_day'] ?? null)
        );
        $after = SwiftAttestation::settings();
        if ($after !== $before) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => [
                SwiftAttestation::CONFIG_KEY => ['old' => $before, 'new' => $after],
            ]]);
        }
        Session::addMessageAfterRedirect(
            htmlescape($saved
                ? __('Settings saved.', 'grcmanager')
                : __(
                    'Nothing was saved: the campaign must open before it closes, on days that exist every year.',
                    'grcmanager'
                )),
            false,
            $saved ? INFO : ERROR
        );
        Html::redirect(ConfigTabs::anchorUrl(SwiftRules::CONFIG_ANCHOR));
    }

    protected static function register(): string
    {
        return SwiftRequirement::class;
    }

    protected static function field(): string
    {
        return 'swift_architecture';
    }

    protected static function action(): string
    {
        return 'update_swift_entities';
    }

    protected static function savedMessage(int $created): string
    {
        return sprintf(__('Architecture types saved; %d requirement record(s) created.', 'grcmanager'), $created);
    }
}
