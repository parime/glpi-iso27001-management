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
use GlpiPlugin\Grcmanager\DoraClassificationConfig;
use GlpiPlugin\Grcmanager\DoraClassificationForm;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Dora\MajorIncidentRules;
use Session;

/** Issue #1894 : seuils internes du classement DORA des incidents, montrés si DORA est activé. */
final class DoraClassificationBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-dora-classification-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function after(): string
    {
        return 'AiActIncident';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_dora_classification.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return DoraClassificationConfig::isEnabled() && Session::haveRight(Installer::RIGHT_NAME, READ);
    }

    public static function data(): array
    {
        return [
            'dora_classification' => [
                'thresholds' => DoraClassificationConfig::thresholds(),
                'legal'      => MajorIncidentRules::THRESHOLDS,
                'labels'     => DoraClassificationForm::thresholdLabels(),
                'source'     => DoraClassificationForm::SOURCE_URL,
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_dora_classification'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (!DoraClassificationConfig::isEnabled()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        $after = DoraClassificationConfig::clean($_POST);
        if ($after === null) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Thresholds not saved: each one must be a whole number, equal to or lower than the one in the '
                    . 'regulation.',
                'grcmanager'
            )), false, ERROR);
        } else {
            if ($after !== DoraClassificationConfig::thresholds()) {
                AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                    'changes' => [DoraClassificationConfig::CONFIG_KEY => $after],
                ]);
            }
            DoraClassificationConfig::save($after);
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        }
        // Html::redirect() termine la requête : méthode séparée, comme les autres blocs.
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
