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
use GlpiPlugin\Grcmanager\IsmsChange;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeConfig;
use Session;

/**
 * Issue #1864 : approbateurs des modifications du SMSI (exigence 6.3). Sans approbateur, toute
 * personne qui peut modifier le registre approuve, sauf le demandeur. Réglage global : droit de
 * modifier la configuration du plugin.
 */
final class IsmsChangeBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'general';
    }

    public static function order(): int
    {
        return 90;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_isms_change.html.twig';
    }

    public static function anchors(): array
    {
        return ['grc-isms-change-config'];
    }

    public static function data(): array
    {
        return [
            'isms_change' => [
                'approvers'     => array_map('getUserName', IsmsChangeConfig::approvers()),
                'user_dropdown' => \User::dropdown([
                    'name'     => 'isms_change_approvers[]',
                    // Liste multiple : User::dropdown() lit « value » (un tableau), pas « values ».
                    'value'    => IsmsChangeConfig::approvers(),
                    'multiple' => true,
                    'right'    => IsmsChange::RIGHTNAME,
                    'width'    => '100%',
                    'display'  => false,
                    'rand'     => random_int(1, mt_getrandmax()),
                ]),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_isms_change_config'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        IsmsChangeConfig::save((array) ($_POST['isms_change_approvers'] ?? []));
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        // Html::redirect() termine la requête : méthode séparée, pour garder « return true » (GLPI 11 et 12).
        MovedSettings::redirect('grc-isms-change-config');

        return true;
    }
}
