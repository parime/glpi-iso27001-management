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
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScConfig;
use GlpiPlugin\Grcmanager\TenableSc;
use Session;

/**
 * Issue #1480 : connecteur Tenable Security Center en lecture seule (Configuration > Plugins > GRC
 * Manager > Connecteurs). Adresse, clé d'accès et clé secrète (chiffrées, jamais réaffichées),
 * vérification du certificat, délai, entité des constats, dépôts lus, activation de la lecture
 * automatique, test de la connexion et état de chaque lecture. La lecture à la demande et les
 * résultats sont dans la page des rapports de scanners. Droits : lecture du plugin pour voir,
 * modification pour enregistrer.
 */
final class TenableScBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-tenable-sc-config';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 87;
    }

    public static function after(): string
    {
        return 'DependencyTrack';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_tenable_sc.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['tenablesc' => ConnectorDraft::apply(self::ANCHOR, TenableSc::configData())];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_tenablesc']) && !isset($_POST['test_tenablesc'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (isset($_POST['save_tenablesc'])) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $repositories = $_POST['tenablesc_repositories'] ?? [];
        $result = TenableScConfig::save(
            !empty($_POST['tenablesc_enabled']),
            (string) ($_POST['tenablesc_url'] ?? ''),
            (string) ($_POST['tenablesc_access_key'] ?? ''),
            (string) ($_POST['tenablesc_secret_key'] ?? ''),
            !empty($_POST['tenablesc_clear_keys']),
            !empty($_POST['tenablesc_verify_tls']),
            (string) ($_POST['tenablesc_timeout'] ?? ''),
            (int) ($_POST['tenablesc_entities_id'] ?? 0),
            is_array($repositories) ? array_values($repositories) : []
        );
        $typed = [
            'enabled'      => !empty($_POST['tenablesc_enabled']),
            'url'          => (string) ($_POST['tenablesc_url'] ?? ''),
            'verify_tls'   => !empty($_POST['tenablesc_verify_tls']),
            'timeout'      => (string) ($_POST['tenablesc_timeout'] ?? ''),
            'entity'       => (int) ($_POST['tenablesc_entities_id'] ?? 0),
            'repositories' => is_array($repositories) ? array_map('intval', array_values($repositories)) : [],
        ];
        if (ConnectorDraft::refused($result['invalid'][0] ?? '', self::ANCHOR, $typed)) {
            return;
        }
        // La tâche automatique suit l'interrupteur : désactivée tant que le connecteur l'est.
        TenableSc::syncCronState(TenableScConfig::isEnabled());
        if ($result['changes'] !== []) {
            // Clés : seulement le fait qu'elles aient changé, jamais leur valeur.
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $result['changes']]);
        }
        if (in_array('url', $result['invalid'], true)) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Address refused: enter an https:// address without user name, parameters or fragment.',
                'grcmanager'
            )), false, ERROR);
        }
        if (in_array('keys', $result['invalid'], true)) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Keys refused: enter both the access key and the secret key, as shown by Tenable Security Center.',
                'grcmanager'
            )), false, ERROR);
        }
        if ($result['invalid'] === []) {
            Session::addMessageAfterRedirect(htmlescape(__('Tenable Security Center settings saved.', 'grcmanager')));
        }
    }

    /** Test de la connexion enregistrée : version, compte, rôle et chaque lecture, gardés pour l'écran. */
    private static function test(): void
    {
        if (!TenableScConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(TenableSc::errorLabel('not_configured')), false, ERROR);

            return;
        }
        $test = TenableScConfig::client()->testConnection();
        TenableScConfig::saveTest($test, (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')));
        if (!$test['ok']) {
            Session::addMessageAfterRedirect(htmlescape(TenableSc::errorLabel($test['error'])), false, ERROR);

            return;
        }
        $message = sprintf(
            __(
                'Connection to Tenable Security Center succeeded: %1$s vulnerability(ies) visible to the account %2$s.',
                'grcmanager'
            ),
            $test['vulnerabilities'] === null ? '?' : (string) $test['vulnerabilities'],
            $test['user']
        );
        $warning = array_filter($test['checks'], static fn (string $code): bool => $code !== '') !== [];
        Session::addMessageAfterRedirect(htmlescape($message), false, $warning ? WARNING : INFO);
    }
}
