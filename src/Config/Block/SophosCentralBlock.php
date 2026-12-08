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
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\SophosCentralAlert;
use Session;

/**
 * Issue #850 : connecteur Sophos Central en lecture seule (Configuration > Plugins > GRC Manager >
 * Connecteurs). Identifiant et secret du client d'API (secret chiffré, jamais réaffiché), entité
 * par défaut, délai d'attente, activation de la lecture automatique, test de la connexion et état
 * des prérequis. La lecture à la demande et la revue des alertes sont dans Assistance > Incidents
 * de sécurité > Import des alertes EDR. Droits : lecture du plugin pour voir, modification pour
 * enregistrer.
 */
final class SophosCentralBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-sophos-central';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 11;
    }

    public static function after(): string
    {
        return 'SentinelOne';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_sophos_central.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['sophos' => SophosCentralAlert::configData()];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_sophos']) && !isset($_POST['test_sophos'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (isset($_POST['save_sophos'])) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $entity = (int) ($_POST['sophos_entities_id'] ?? SophosCentralConfig::entityId());
        if (!Session::haveAccessToEntity($entity)) {
            $entity = SophosCentralConfig::entityId();
        }
        $changes = SophosCentralConfig::save(
            !empty($_POST['sophos_enabled']),
            (string) ($_POST['sophos_client_id'] ?? ''),
            (string) ($_POST['sophos_client_secret'] ?? ''),
            !empty($_POST['sophos_clear_secret']),
            $entity,
            (string) ($_POST['sophos_timeout'] ?? '')
        );
        // La tâche automatique suit l'interrupteur : désactivée tant que le connecteur l'est.
        SophosCentralAlert::syncCronState(SophosCentralConfig::isEnabled());
        if ($changes !== []) {
            // Secret : seulement le fait qu'il ait changé, jamais sa valeur.
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Sophos Central settings saved.', 'grcmanager')));
    }

    /** Test de la connexion enregistrée : état de chaque prérequis, gardé pour l'écran. */
    private static function test(): void
    {
        if (!SophosCentralConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Enter the client ID and the client secret of the Sophos Central API first.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $test = SophosCentralConfig::client()->testConnection();
        SophosCentralConfig::saveChecks(
            $test['checks'],
            (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'))
        );
        if (!$test['ok']) {
            Session::addMessageAfterRedirect(htmlescape(SophosCentralAlert::errorLabel($test['error'])), false, ERROR);

            return;
        }
        $message = sprintf(
            __(
                'Connection to Sophos Central succeeded: %1$s protected computer(s) and %2$s alert(s) visible.',
                'grcmanager'
            ),
            $test['endpoints'] === null ? '?' : (string) $test['endpoints'],
            $test['alerts'] === null ? '?' : (string) $test['alerts']
        );
        if ($test['error'] !== '') {
            $message .= ' ' . SophosCentralAlert::errorLabel($test['error']);
        }
        Session::addMessageAfterRedirect(htmlescape($message), false, $test['error'] === '' ? INFO : WARNING);
    }
}
