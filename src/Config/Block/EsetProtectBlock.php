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
use GlpiPlugin\Grcmanager\EsetProtectAlert;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectConfig;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;
use Session;

/**
 * Issue #850 : connecteur ESET PROTECT (ESET Connect) en lecture seule (Configuration > Plugins >
 * GRC Manager > Connecteurs). Région, compte API et mot de passe (chiffré, jamais réaffiché),
 * entité par défaut, délai d'attente, activation de la lecture automatique, test de la connexion
 * et état des prérequis. La lecture à la demande et la revue des détections sont dans Assistance >
 * Incidents de sécurité > Import des alertes EDR. Droits : lecture du plugin pour voir,
 * modification pour enregistrer.
 */
final class EsetProtectBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-eset-protect';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 12;
    }

    public static function after(): string
    {
        return 'SophosCentral';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_eset_protect.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['eset' => ConnectorDraft::apply(self::ANCHOR, EsetProtectAlert::configData())];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_eset']) && !isset($_POST['test_eset'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (isset($_POST['save_eset'])) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $entity = (int) ($_POST['eset_entities_id'] ?? EsetProtectConfig::entityId());
        if (!Session::haveAccessToEntity($entity)) {
            $entity = EsetProtectConfig::entityId();
        }
        $changes = EsetProtectConfig::save(
            !empty($_POST['eset_enabled']),
            (string) ($_POST['eset_region'] ?? ''),
            (string) ($_POST['eset_username'] ?? ''),
            (string) ($_POST['eset_password'] ?? ''),
            !empty($_POST['eset_clear_password']),
            $entity,
            (string) ($_POST['eset_timeout'] ?? '')
        );
        if ($changes === null) {
            ConnectorDraft::refused(SecretBinding::ERROR_SECRET_REQUIRED, self::ANCHOR, [
                'enabled'     => !empty($_POST['eset_enabled']),
                'region'      => (string) ($_POST['eset_region'] ?? ''),
                'username'    => (string) ($_POST['eset_username'] ?? ''),
                'entities_id' => $entity,
                'timeout'     => (string) ($_POST['eset_timeout'] ?? ''),
            ]);

            return;
        }
        // La tâche automatique suit l'interrupteur : désactivée tant que le connecteur l'est.
        EsetProtectAlert::syncCronState(EsetProtectConfig::isEnabled());
        if ($changes !== []) {
            // Mot de passe : seulement le fait qu'il ait changé, jamais sa valeur.
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('ESET PROTECT settings saved.', 'grcmanager')));
    }

    /** Test de la connexion enregistrée : état de chaque prérequis, gardé pour l'écran. */
    private static function test(): void
    {
        if (!EsetProtectConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Enter the email and the password of the ESET API user first.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $test = EsetProtectConfig::client()->testConnection();
        EsetProtectConfig::saveChecks(
            $test['checks'],
            (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'))
        );
        if (!$test['ok']) {
            Session::addMessageAfterRedirect(htmlescape(EsetProtectAlert::errorLabel($test['error'])), false, ERROR);

            return;
        }
        $devices = (string) $test['devices'] . ($test['devices_more'] ? '+' : '');
        $message = sprintf(
            __(
                'Connection to ESET PROTECT succeeded: %1$s managed computer(s) and %2$s detection(s) visible.',
                'grcmanager'
            ),
            $devices,
            $test['detections'] === null ? '?' : (string) $test['detections']
        );
        if ($test['error'] !== '') {
            $message .= ' ' . EsetProtectAlert::errorLabel($test['error']);
        }
        Session::addMessageAfterRedirect(htmlescape($message), false, $test['error'] === '' ? INFO : WARNING);
    }
}
