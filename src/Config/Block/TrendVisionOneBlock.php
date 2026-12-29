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
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneConfig;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;
use GlpiPlugin\Grcmanager\TrendVisionOneAlert;
use Session;

/**
 * Issue #1918 : connecteur Trend Vision One en lecture seule (Configuration > Plugins > GRC Manager >
 * Connecteurs). Région, clé d'API (chiffrée, jamais réaffichée), entité par défaut, délai
 * d'attente, activation de la lecture automatique, test de la connexion et état des prérequis. La
 * lecture à la demande et la revue des alertes sont dans Assistance > Incidents de sécurité >
 * Import des alertes EDR. Droits : lecture du plugin pour voir, modification pour enregistrer.
 */
final class TrendVisionOneBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-trend-vision-one';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function order(): int
    {
        return 14;
    }

    public static function after(): string
    {
        return 'CrowdStrikeFalcon';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_trend_vision_one.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['trendv1' => ConnectorDraft::apply(self::ANCHOR, TrendVisionOneAlert::configData())];
    }

    public static function handle(): bool
    {
        $save = isset($_POST['save_trendv1']);
        if (!$save && !isset($_POST['test_trendv1'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if ($save) {
            self::save();
        } else {
            self::test();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    private static function save(): void
    {
        $current = TrendVisionOneConfig::entityId();
        $entity = (int) ($_POST['trendv1_entities_id'] ?? $current);
        $changes = TrendVisionOneConfig::save(
            !empty($_POST['trendv1_enabled']),
            (string) ($_POST['trendv1_region'] ?? ''),
            (string) ($_POST['trendv1_api_key'] ?? ''),
            !empty($_POST['trendv1_clear_key']),
            Session::haveAccessToEntity($entity) ? $entity : $current,
            (string) ($_POST['trendv1_timeout'] ?? '')
        );
        if ($changes === null) {
            ConnectorDraft::refused(SecretBinding::ERROR_SECRET_REQUIRED, self::ANCHOR, [
                'enabled'     => !empty($_POST['trendv1_enabled']),
                'region'      => (string) ($_POST['trendv1_region'] ?? ''),
                'entities_id' => Session::haveAccessToEntity($entity) ? $entity : $current,
                'timeout'     => (string) ($_POST['trendv1_timeout'] ?? ''),
            ]);

            return;
        }
        // La tâche automatique suit l'interrupteur : désactivée tant que le connecteur l'est.
        TrendVisionOneAlert::syncCronState(TrendVisionOneConfig::isEnabled());
        if ($changes !== []) {
            // Clé : seulement le fait qu'elle ait changé, jamais sa valeur.
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Trend Vision One settings saved.', 'grcmanager')));
    }

    /** Test de la connexion enregistrée : état de chaque lecture, gardé pour l'écran. */
    private static function test(): void
    {
        if (!TrendVisionOneConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(TrendVisionOneAlert::missingKeyMessage()), false, ERROR);

            return;
        }
        $test = TrendVisionOneConfig::client()->testConnection(TrendVisionOneConfig::alertsFrom());
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        TrendVisionOneConfig::saveChecks($test['checks'], $now);
        $error = TrendVisionOneAlert::errorLabel($test['error']);
        if (!$test['ok']) {
            Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);

            return;
        }
        $message = sprintf(
            __(
                'Connection to Trend Vision One succeeded: %1$s endpoint(s) and %2$s alert(s) to read.',
                'grcmanager'
            ),
            (string) ($test['endpoints'] ?? '?'),
            (string) ($test['alerts'] ?? '?')
        );
        Session::addMessageAfterRedirect(
            htmlescape(trim($message . ' ' . $error)),
            false,
            $error === '' ? INFO : WARNING
        );
    }
}
