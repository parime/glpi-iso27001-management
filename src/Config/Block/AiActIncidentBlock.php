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
use GlpiPlugin\Grcmanager\Services\Incident\AiActReportingConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use Session;

/** Issue #1888 : signalement des incidents graves de l'AI Act, après les incidents de sécurité. */
final class AiActIncidentBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'risks';
    }

    public static function after(): string
    {
        return 'SecurityIncidents';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_ai_act_incident.html.twig';
    }

    public static function anchors(): array
    {
        return ['grc-ai-act-incident-config'];
    }

    public static function data(): array
    {
        return [
            'ai_act_incident' => [
                'option'    => AiActReportingConfig::isOptionOn(),
                'framework' => AiActReportingConfig::isFrameworkOn(),
                'module'    => !empty(SecurityIncidentModuleConfig::load()['securityincident_enabled']),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_ai_act_incident'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $before = AiActReportingConfig::isOptionOn();
        $after = isset($_POST['ai_act_incident_reporting']);
        AiActReportingConfig::save($after);
        if ($before !== $after) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [AiActReportingConfig::CONFIG_KEY => (int) $after],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        // Html::redirect() termine la requête : méthode séparée, comme les autres blocs.
        MovedSettings::redirect('grc-ai-act-incident-config');

        return true;
    }
}
