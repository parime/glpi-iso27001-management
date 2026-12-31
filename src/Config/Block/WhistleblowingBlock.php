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
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowDigest;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use Session;

/**
 * Issue #1441 : réglages du canal de signalement anonyme (désactivé par défaut), dans l'onglet
 * Général, à côté des autres pages publiques (page de confiance, lien fournisseur). Le registre des
 * signalements relève de l'exploitation (GRC > Organisation du SMSI).
 */
final class WhistleblowingBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-whistleblowing-config';

    public static function tab(): string
    {
        return 'general';
    }

    public static function after(): string
    {
        return 'TrustCenter';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_whistleblowing.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $settings = WhistleblowChannel::settings();

        return [
            'whistleblowing' => $settings + [
                'public_url' => WhistleblowChannel::publicURL(),
                'entities'   => WhistleblowChannel::entityChoices(),
                'max_intro'  => WhistleblowChannel::MAX_INTRO,
                'task'       => WhistleblowDigest::taskState(),
                'can_enable' => (bool) Session::haveRight('config', UPDATE),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_whistleblowing'])) {
            return false;
        }
        // Réglage global qui ouvre une page publique : droit de configuration de GLPI exigé en plus
        // du droit du plugin (comme la page de confiance, #874).
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight('config', UPDATE);
        $error = WhistleblowChannel::saveSettings($_POST);
        Session::addMessageAfterRedirect(
            htmlescape($error ?? __('Settings saved.', 'grcmanager')),
            false,
            $error === null ? INFO : ERROR
        );
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
