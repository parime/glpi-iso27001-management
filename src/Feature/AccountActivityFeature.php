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

namespace GlpiPlugin\Grcmanager\Feature;

use GlpiPlugin\Grcmanager\AccountActivity;
use GlpiPlugin\Grcmanager\AuditLog;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1823 : « Activité d'un compte ». Sous-page de la rubrique des incidents de sécurité (classe
 * parente PluginGrcmanagerSecurityIncident), après le journal d'audit : l'enquête sur un compte
 * nourrit un incident, auquel l'extrait se joint comme preuve. Aide de la page.
 */
final class AccountActivityFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            PluginGrcmanagerSecurityIncident::class => [
                AccountActivity::class => ['after' => AuditLog::class],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'accountactivity' => [
                'purpose'   => __(
                    'Shows what one account did in GLPI over a period: items created, modified or deleted, '
                        . 'logins (successful or refused), impersonations, and recorded document downloads. '
                        . 'Use it for an investigation (security incident, compromised account, contentious '
                        . 'departure) or to audit logging.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose the account and the period (30 days by default), then narrow by item type or by '
                        . 'action. Only the lines you are allowed to read are detailed; the others are counted. '
                        . 'Attach the extract to the security incident: it is frozen as CSV and PDF with its '
                        . 'SHA-256 fingerprint and sealed with the other evidence. Each consultation is written '
                        . 'to the security audit log.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.8.15 and A.5.28', 'grcmanager'),
            ],
        ];
    }
}
