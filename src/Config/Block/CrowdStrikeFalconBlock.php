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
use GlpiPlugin\Grcmanager\CrowdStrikeFalconAlert;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconConfig;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;
use Session;

/**
 * Issue #850 : connecteur CrowdStrike Falcon en lecture seule (Configuration > Plugins > GRC
 * Manager > Connecteurs). Cloud, identifiant et secret du client d'API (chiffré, jamais
 * réaffiché), entité par défaut, délai d'attente, activation de la lecture automatique, test de la
 * connexion et état des prérequis. La lecture à la demande et la revue des alertes sont dans
 * Assistance > Incidents de sécurité > Import des alertes EDR. Droits : lecture du plugin pour
 * voir, modification pour enregistrer.
 */
final class CrowdStrikeFalconBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-crowdstrike-falcon';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 13;
    }

    public static function after(): string
    {
        return 'EsetProtect';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_crowdstrike_falcon.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['falcon' => ConnectorDraft::apply(self::ANCHOR, CrowdStrikeFalconAlert::configData())];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_falcon']) && !isset($_POST['test_falcon'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (isset($_POST['save_falcon'])) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $entity = (int) ($_POST['falcon_entities_id'] ?? CrowdStrikeFalconConfig::entityId());
        if (!Session::haveAccessToEntity($entity)) {
            $entity = CrowdStrikeFalconConfig::entityId();
        }
        $changes = CrowdStrikeFalconConfig::save(
            !empty($_POST['falcon_enabled']),
            (string) ($_POST['falcon_cloud'] ?? ''),
            (string) ($_POST['falcon_client_id'] ?? ''),
            (string) ($_POST['falcon_client_secret'] ?? ''),
            !empty($_POST['falcon_clear_secret']),
            $entity,
            (string) ($_POST['falcon_timeout'] ?? '')
        );
        if ($changes === null) {
            ConnectorDraft::refused(SecretBinding::ERROR_SECRET_REQUIRED, self::ANCHOR, [
                'enabled'     => !empty($_POST['falcon_enabled']),
                'cloud'       => (string) ($_POST['falcon_cloud'] ?? ''),
                'client_id'   => (string) ($_POST['falcon_client_id'] ?? ''),
                'entities_id' => $entity,
                'timeout'     => (string) ($_POST['falcon_timeout'] ?? ''),
            ]);

            return;
        }
        // La tâche automatique suit l'interrupteur : désactivée tant que le connecteur l'est.
        CrowdStrikeFalconAlert::syncCronState(CrowdStrikeFalconConfig::isEnabled());
        if ($changes !== []) {
            // Secret : seulement le fait qu'il ait changé, jamais sa valeur.
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('CrowdStrike Falcon settings saved.', 'grcmanager')));
    }

    /** Test de la connexion enregistrée : état de chaque prérequis, gardé pour l'écran. */
    private static function test(): void
    {
        if (!CrowdStrikeFalconConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Enter the client ID and the secret of the CrowdStrike API client first.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $test = CrowdStrikeFalconConfig::client()->testConnection();
        CrowdStrikeFalconConfig::saveChecks(
            $test['checks'],
            (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'))
        );
        if (!$test['ok']) {
            Session::addMessageAfterRedirect(
                htmlescape(CrowdStrikeFalconAlert::errorLabel($test['error'])),
                false,
                ERROR
            );

            return;
        }
        $message = sprintf(
            __('Connection to CrowdStrike Falcon succeeded: %1$s host(s) and %2$s alert(s) visible.', 'grcmanager'),
            $test['devices'] === null ? '?' : (string) $test['devices'],
            $test['alerts'] === null ? '?' : (string) $test['alerts']
        );
        if ($test['error'] !== '') {
            $message .= ' ' . CrowdStrikeFalconAlert::errorLabel($test['error']);
        }
        Session::addMessageAfterRedirect(htmlescape($message), false, $test['error'] === '' ? INFO : WARNING);
    }
}
