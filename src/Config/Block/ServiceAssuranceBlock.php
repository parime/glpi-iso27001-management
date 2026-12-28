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
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ServiceAssurance;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAssuranceConfig as Settings;
use Session;

/** Issue #1900 : période affichée, seuils et délais de la disponibilité et de la capacité des services. */
final class ServiceAssuranceBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-service-assurance-config';

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 83;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_service_assurance.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $labels = [
            'service_assurance_months'         => __('Months shown in the tab', 'grcmanager'),
            'service_assurance_threshold'      => __('Default alert threshold of a resource (%)', 'grcmanager'),
            'service_assurance_measure_months' => __('A measure is too old after (months)', 'grcmanager'),
            'service_assurance_horizon_months' => __('Alert when saturation is expected within (months)', 'grcmanager'),
            'service_assurance_review_months'  => __(
                'Default time between two reviews of the plan (months)',
                'grcmanager'
            ),
        ];
        $settings = Settings::load();
        $fields = [];
        foreach (Settings::NUMBERS as $key => [$min, $max]) {
            $fields[] = [
                'name'  => $key,
                'label' => $labels[$key],
                'min'   => $min,
                'max'   => $max,
                'value' => $settings[substr($key, strlen('service_assurance_'))],
            ];
        }

        return [
            'service_assurance' => [
                'enabled'  => ServiceAssurance::isFrameworkEnabled(),
                'fields'   => $fields,
                'target'   => $settings['target'] === null ? '' : $settings['target'] / 1000,
                'can_edit' => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_service_assurance_settings'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Settings::save($_POST);
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
