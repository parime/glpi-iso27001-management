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
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\IsmsScope;
use GlpiPlugin\Grcmanager\Services\Scope\IsmsScopeRules;
use Session;
use User;

/**
 * Issue #1863 : réglages du périmètre du SMSI : fréquence de revue (date proposée à chaque demande
 * d'approbation, rappel dans « Mon espace GRC ») et approbateurs proposés par défaut.
 */
final class IsmsScopeBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-isms-scope-config';

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 15;
    }

    public static function after(): string
    {
        return 'IsmsRoles';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_isms_scope.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'isms_scope' => [
                'months'            => IsmsScope::reviewMonths(),
                'min'               => IsmsScopeRules::MIN_REVIEW_MONTHS,
                'max'               => IsmsScopeRules::MAX_REVIEW_MONTHS,
                'approver_dropdown' => (string) User::dropdown([
                    'name'     => 'isms_scope_approvers[]',
                    'value'    => IsmsScope::defaultApprovers(),
                    'values'   => IsmsScope::defaultApprovers(),
                    'multiple' => true,
                    'right'    => 'all',
                    'width'    => '100%',
                    'display'  => false,
                ]),
                'page_url'          => IsmsScope::getPageURL(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_isms_scope_config'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        IsmsScope::saveConfig(
            $_POST['isms_scope_review_months'] ?? null,
            (array) ($_POST['isms_scope_approvers'] ?? [])
        );
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => ['isms_scope']]);
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
