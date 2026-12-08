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

use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Services\Accreditation\AccreditationRules;
use Html;
use Session;

/**
 * Issue #547 : réglages des homologations de sécurité (RGS, PSSIE) : délai du rappel avant
 * l'échéance, durée de validité et autorité d'homologation proposées pour un nouveau dossier.
 * Lecture avec le droit de lire le plugin, enregistrement avec celui de le modifier.
 */
final class AccreditationBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-accreditation-settings';

    public static function tab(): string
    {
        return 'controls';
    }

    public static function order(): int
    {
        return 70;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_accreditation.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $settings = Accreditation::settings();

        return [
            'accreditation_title'           => Accreditation::getTypeName(Session::getPluralNumber()),
            'accreditation_reminder_days'   => $settings['reminder_days'],
            'accreditation_validity_months' => $settings['validity_months'],
            'accreditation_authority'       => $settings['users_id_authority'],
            'accreditation_authority_title' => $settings['authority_title'],
            'accreditation_max_days'        => AccreditationRules::MAX_REMINDER_DAYS,
            'accreditation_max_months'      => AccreditationRules::MAX_VALIDITY_MONTHS,
            'accreditation_can_edit'        => (bool) Session::haveRight(Accreditation::RIGHTNAME, UPDATE),
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_accreditation_settings'])) {
            return false;
        }
        Session::checkRight(Accreditation::RIGHTNAME, UPDATE);
        Accreditation::saveSettings($_POST);
        Session::addMessageAfterRedirect(__('Accreditation settings saved.', 'grcmanager'));
        Html::back(); // never : redirige vers l'onglet
    }
}
