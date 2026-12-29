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
use GlpiPlugin\Grcmanager\Config\ConnectorDraft;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\MfaCoverage;
use GlpiPlugin\Grcmanager\Services\Access\MfaScheduleConfig;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaConfig;
use Session;
use User;

/**
 * Issue #917 : lecture des facteurs MFA d'Okta (domaine de l'organisation, jeton d'API chiffré jamais
 * réaffiché, lecture planifiée désactivée par défaut). La lecture sur clic et les résultats sont sur la
 * page « Couverture MFA ». Droits de la couverture MFA : lecture du plugin et des utilisateurs pour voir,
 * modification du plugin pour enregistrer ou tester.
 */
final class OktaMfaConnectorBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-okta-mfa-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 81;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_okta_mfa_connector.html.twig';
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
            'okta_mfa' => ConnectorDraft::apply(self::ANCHOR, [
                // Le jeton n'est jamais renvoyé, seulement sa présence.
                'domain'     => OktaMfaConfig::domain(),
                'has_token'  => OktaMfaConfig::hasToken(),
                'configured' => OktaMfaConfig::isConfigured(),
                'last_read'  => MfaCoverage::lastRead('okta'),
                'schedule'   => MfaScheduleConfig::blockData('okta'),
            ]),
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_mfa_okta']) && !isset($_POST['test_mfa_okta'])) {
            return false;
        }
        Session::checkRight(MfaCoverage::RIGHTNAME, UPDATE);
        Session::checkRight(User::$rightname, READ);
        if (isset($_POST['save_mfa_okta'])) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $saved = OktaMfaConfig::save(
            (string) ($_POST['mfa_okta_domain'] ?? ''),
            (string) ($_POST['mfa_okta_token'] ?? ''),
            !empty($_POST['mfa_okta_clear_token'])
        );
        $typed = [
            'domain'   => (string) ($_POST['mfa_okta_domain'] ?? ''),
            'schedule' => [
                'enabled'     => !empty($_POST['mfa_auto_okta']),
                'entities_id' => (int) ($_POST['mfa_auto_entities_id_okta'] ?? MfaScheduleConfig::entity('okta')),
            ] + MfaScheduleConfig::blockData('okta'),
        ];
        if (ConnectorDraft::refused($saved['error'] ?? '', self::ANCHOR, $typed)) {
            return;
        }
        if (!$saved['saved']) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Not saved: the Okta domain must be a domain name such as example.okta.com.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $changes = $saved['changes'] + MfaScheduleConfig::saveFromPost('okta', $_POST);
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Okta settings saved.', 'grcmanager')));
    }

    /** Essai de la connexion enregistrée : une page d'un compte, rien n'est enregistré. */
    private static function test(): void
    {
        $error = OktaMfaConfig::client()->test();
        if ($error !== '') {
            Session::addMessageAfterRedirect(
                htmlescape(MfaCoverage::providerErrorMessage('okta', $error)),
                false,
                ERROR
            );

            return;
        }
        Session::addMessageAfterRedirect(htmlescape(__('Connection to Okta succeeded.', 'grcmanager')));
    }
}
