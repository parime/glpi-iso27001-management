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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AvailableStandards;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService;
use Html;
use Session;

/**
 * Issue #1531 : normes actives de l'installation (une case par système de management), en tête de
 * l'onglet Général. Au moins une norme reste active ; aucune donnée n'est supprimée.
 */
final class ActiveStandardsBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-active-standards-config';

    /** Nom du champ des cases (liste) et du bouton d'envoi. */
    public const FIELD = 'active_standards';
    public const SUBMIT = 'update_active_standards';

    public static function tab(): string
    {
        return 'general';
    }

    public static function order(): int
    {
        return 7;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_active_standards.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'active_standards' => [
                'rows'   => ActiveStandards::describe(),
                'field'  => self::FIELD,
                'submit' => self::SUBMIT,
                // Issue #2057 : ligne « Autres normes disponibles ».
                'line_shown' => !AvailableStandards::isHidden(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (isset($_POST['hide_available_standards'])) {
            Session::checkRight(Installer::RIGHT_NAME, UPDATE);
            AvailableStandards::hide(true);
            Session::addMessageAfterRedirect(htmlescape(__(
                'Line hidden. To show it again: plugin configuration, General tab, "Active standards" box.',
                'grcmanager'
            )));
            Html::back();
        }
        if (!isset($_POST[self::SUBMIT])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (ActiveStandards::save($_POST[self::FIELD] ?? [])) {
            if (isset($_POST['available_standards_sent'])) {
                AvailableStandards::hide(empty($_POST['available_standards_line']));
            }
            // Issue #1563 : cartes des normes nouvellement actives placées sur les tableaux de bord.
            DefaultDashboardService::seed();
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        } else {
            Session::addMessageAfterRedirect(
                htmlescape(__('Keep at least one standard active. Nothing was changed.', 'grcmanager')),
                false,
                ERROR
            );
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
