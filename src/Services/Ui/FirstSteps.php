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

namespace GlpiPlugin\Grcmanager\Services\Ui;

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Config\StartChecklist;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskCatalog;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SoaScoping;
use Session;

/**
 * « Par où commencer ? » en tête du tableau de bord, tant qu'aucun risque, aucun audit et aucune
 * non-conformité n'existe dans les entités de la session : des cartes à zéro ne disent pas quoi faire.
 * Seules les étapes que le profil peut réaliser sont proposées.
 */
final class FirstSteps
{
    /** @return list<array{label: string, help: string, url: string, icon: string}> */
    public static function steps(): array
    {
        foreach ([Risk::class, Audit::class, Nonconformity::class] as $register) {
            if (!RegisterGuide::isEmpty($register)) {
                return [];
            }
        }
        $steps = [];
        if (Session::haveRight(Installer::RIGHT_NAME, UPDATE)) {
            $checklist = StartChecklist::build();
            if (!$checklist['complete']) {
                $steps[] = [
                    'label' => __('Finish the settings', 'grcmanager'),
                    'help'  => sprintf(
                        __('%1$d of %2$d steps done', 'grcmanager'),
                        $checklist['done'],
                        $checklist['total']
                    ),
                    'url'   => ConfigTabs::url('general', 'grc-start-checklist'),
                    'icon'  => 'ti-settings',
                ];
            }
        }
        if (ActiveStandards::isActive(StandardRules::ISO27001) && SoaScoping::canView()) {
            $steps[] = [
                'label' => __('Choose the controls that apply', 'grcmanager'),
                'help'  => __(
                    'A few questions about your organisation suggest the answer for each control.',
                    'grcmanager'
                ),
                'url'   => SoaScoping::getSearchURL(),
                'icon'  => 'ti-checklist',
            ];
        }
        if (Risk::canCreate()) {
            $steps[] = [
                'label' => __('Record the first risks', 'grcmanager'),
                'help'  => __('Tick the typical risks that concern you, then assess them.', 'grcmanager'),
                'url'   => RiskCatalog::getSearchURL(),
                'icon'  => 'ti-shield-exclamation',
            ];
        }
        if (Audit::canCreate()) {
            $steps[] = [
                'label' => __('Plan an audit', 'grcmanager'),
                'help'  => __('A title, a date and an auditor are enough to start.', 'grcmanager'),
                'url'   => Audit::getFormURL(),
                'icon'  => 'ti-clipboard-check',
            ];
        }

        return $steps;
    }
}
