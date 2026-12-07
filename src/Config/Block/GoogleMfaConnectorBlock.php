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
use GlpiPlugin\Grcmanager\MfaCoverage;
use GlpiPlugin\Grcmanager\Services\Access\GoogleMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\GoogleWorkspaceMfaClient;
use GlpiPlugin\Grcmanager\Services\Access\MfaScheduleConfig;
use Session;
use User;

/**
 * Issue #917 : lecture de la validation en deux étapes des comptes Google Workspace (clé JSON d'un
 * compte de service avec délégation au niveau du domaine, chiffrée et jamais réaffichée ; adresse de
 * l'administrateur ; identifiant du compte ; lecture planifiée désactivée par défaut). La lecture sur
 * clic et les résultats sont sur la page « Couverture MFA ». Mêmes droits que la couverture MFA.
 */
final class GoogleMfaConnectorBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-google-mfa-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 83;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_google_mfa_connector.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return MfaCoverage::canView();
    }

    public static function data(): array
    {
        return [
            'google_mfa' => [
                // La clé n'est jamais renvoyée, seulement l'adresse du compte de service.
                'service_account' => GoogleMfaConfig::serviceAccount(),
                'has_key'         => GoogleMfaConfig::hasKey(),
                'admin'           => GoogleMfaConfig::admin(),
                'customer'        => GoogleMfaConfig::customer() === GoogleMfaConfig::DEFAULT_CUSTOMER
                    ? '' : GoogleMfaConfig::customer(),
                'configured'      => GoogleMfaConfig::isConfigured(),
                'openssl'         => function_exists('openssl_sign'),
                'scope'           => GoogleWorkspaceMfaClient::SCOPE,
                'last_read'       => MfaCoverage::lastRead('google'),
                'schedule'        => MfaScheduleConfig::blockData('google'),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_mfa_google']) && !isset($_POST['test_mfa_google'])) {
            return false;
        }
        Session::checkRight(MfaCoverage::RIGHTNAME, UPDATE);
        Session::checkRight(User::$rightname, READ);
        if (isset($_POST['save_mfa_google'])) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $saved = GoogleMfaConfig::save(
            (string) ($_POST['mfa_google_admin'] ?? ''),
            (string) ($_POST['mfa_google_customer'] ?? ''),
            (string) ($_POST['mfa_google_key'] ?? ''),
            !empty($_POST['mfa_google_clear_key'])
        );
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Not saved: paste the whole JSON key of a service account, enter an email address for the '
                    . 'administrator, and leave the customer ID empty or enter letters and digits only.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $changes = $saved['changes'] + MfaScheduleConfig::saveFromPost('google', $_POST);
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Google Workspace settings saved.', 'grcmanager')));
    }

    /** Essai de la connexion enregistrée : jeton et une page d'un compte, rien n'est enregistré. */
    private static function test(): void
    {
        $error = GoogleMfaConfig::client()->test();
        if ($error !== '') {
            Session::addMessageAfterRedirect(
                htmlescape(MfaCoverage::providerErrorMessage('google', $error)),
                false,
                ERROR
            );

            return;
        }
        Session::addMessageAfterRedirect(htmlescape(__('Connection to Google Workspace succeeded.', 'grcmanager')));
    }
}
