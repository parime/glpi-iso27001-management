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
use GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules;
use GlpiPlugin\Grcmanager\TrustCenter;
use Session;

/**
 * Issue #874 : réglages de la page de confiance (désactivée par défaut) : activation, adresse
 * publique de GLPI, nom affiché en titre, durée par défaut des liens d'accès. Le choix de ce qui est
 * publié se fait dans l'exploitation (GRC > Organisation du SMSI), pas ici.
 */
final class TrustCenterBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-trust-center-config';

    public static function tab(): string
    {
        return 'general';
    }

    public static function order(): int
    {
        return 45;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_trust_center.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'trust_center' => TrustCenter::settings() + [
                'max_days'   => TrustCenterRules::MAX_DAYS,
                'can_enable' => (bool) Session::haveRight('config', UPDATE),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_trust_center'])) {
            return false;
        }
        // Réglage global qui ouvre une page publique : droit de configuration de GLPI exigé en plus
        // du droit du plugin, qu'un gestionnaire limité à une entité peut avoir (comme #865).
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight('config', UPDATE);
        $error = TrustCenter::saveSettings($_POST);
        Session::addMessageAfterRedirect(
            htmlescape($error ?? __('Settings saved.', 'grcmanager')),
            false,
            $error === null ? INFO : ERROR
        );
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
