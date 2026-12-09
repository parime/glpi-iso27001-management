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

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ServiceStatus;
use Html;
use Session;

/**
 * Issue #862 : réglages de l'état des services (désactivé par défaut) : activation et services
 * affichés (processus métier de la BIA). Les états eux-mêmes se changent dans l'exploitation
 * (Assistance > Crise et continuité > État des services), pas ici.
 */
final class ServiceStatusBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-service-status-settings';

    public static function tab(): string
    {
        return 'risks';
    }

    /** Juste après les plans de continuité, avec les autres réglages des incidents et de la continuité. */
    public static function after(): string
    {
        return 'ContinuityPlan';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_service_status.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return ['service_status_settings' => ServiceStatus::settingsData()];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_service_status_settings'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        ServiceStatus::saveSettings($_POST);
        Session::addMessageAfterRedirect(htmlescape(__('Settings of the service status saved.', 'grcmanager')));
        Html::back(); // never : redirige vers l'onglet
    }
}
