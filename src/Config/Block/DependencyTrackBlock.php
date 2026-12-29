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
use GlpiPlugin\Grcmanager\DependencyTrack;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackConfig;
use Session;

/**
 * Issue #1442 : connecteur OWASP Dependency-Track en lecture seule (Configuration > Plugins > GRC
 * Manager > Connecteurs). Adresse du serveur d'API, clé d'API (chiffrée, jamais réaffichée),
 * laboratoire en HTTP, délai, activation de la lecture automatique, test de la connexion et état
 * des droits de l'équipe. La lecture à la demande et les résultats sont dans l'onglet « SBOM et
 * VEX » des applications et dans « Vulnérabilités du parc ». Droits : lecture du plugin pour voir,
 * modification pour enregistrer.
 */
final class DependencyTrackBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-dependency-track-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 86;
    }

    public static function after(): string
    {
        return 'CodeHostingConnector';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_dependency_track.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['dtrack' => ConnectorDraft::apply(self::ANCHOR, DependencyTrack::configData())];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_dtrack']) && !isset($_POST['test_dtrack'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (isset($_POST['save_dtrack'])) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $result = DependencyTrackConfig::save(
            !empty($_POST['dtrack_enabled']),
            (string) ($_POST['dtrack_url'] ?? ''),
            (string) ($_POST['dtrack_api_key'] ?? ''),
            !empty($_POST['dtrack_clear_key']),
            !empty($_POST['dtrack_allow_http']),
            (string) ($_POST['dtrack_timeout'] ?? '')
        );
        $typed = [
            'enabled'    => !empty($_POST['dtrack_enabled']),
            'url'        => (string) ($_POST['dtrack_url'] ?? ''),
            'allow_http' => !empty($_POST['dtrack_allow_http']),
            'timeout'    => (string) ($_POST['dtrack_timeout'] ?? ''),
        ];
        if (ConnectorDraft::refused($result['invalid'][0] ?? '', self::ANCHOR, $typed)) {
            return;
        }
        // La tâche automatique suit l'interrupteur : désactivée tant que le connecteur l'est.
        DependencyTrack::syncCronState(DependencyTrackConfig::isEnabled());
        if ($result['changes'] !== []) {
            // Clé : seulement le fait qu'elle ait changé, jamais sa valeur.
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $result['changes']]);
        }
        if ($result['invalid'] !== []) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Address refused: enter an https:// address without user name, parameters or fragment '
                    . '(http:// only for a declared test laboratory).',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        Session::addMessageAfterRedirect(htmlescape(__('Dependency-Track settings saved.', 'grcmanager')));
    }

    /** Test de la connexion enregistrée : version, équipe et droits de la clé, gardés pour l'écran. */
    private static function test(): void
    {
        if (!DependencyTrackConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(DependencyTrack::errorLabel('not_configured')), false, ERROR);

            return;
        }
        $test = DependencyTrackConfig::client()->testConnection();
        DependencyTrackConfig::saveTest($test, (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')));
        if (!$test['ok']) {
            Session::addMessageAfterRedirect(htmlescape(DependencyTrack::errorLabel($test['error'])), false, ERROR);

            return;
        }
        $message = sprintf(
            __('Connection to Dependency-Track %1$s succeeded: %2$s active project(s) visible.', 'grcmanager'),
            $test['version'],
            $test['projects'] === null ? '?' : (string) $test['projects']
        );
        $warning = in_array('forbidden', $test['checks'], true) || $test['extra'] !== [];
        if ($test['extra'] !== []) {
            $message .= ' ' . __(
                'The key can also change Dependency-Track: give its team the read permissions only.',
                'grcmanager'
            );
        }
        Session::addMessageAfterRedirect(htmlescape($message), false, $warning ? WARNING : INFO);
    }
}
