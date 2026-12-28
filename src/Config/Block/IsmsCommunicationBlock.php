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
use GlpiPlugin\Grcmanager\IsmsCommunication;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationConfig;
use Session;

/**
 * Issue #1866 : réglages du plan de communication (exigence 7.4) : délai de rappel avant l'échéance et
 * pièce jointe obligatoire. Réglage global : droit de modifier la configuration du plugin.
 */
final class IsmsCommunicationBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 16;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_isms_communication.html.twig';
    }

    public static function anchors(): array
    {
        return ['grc-isms-communication-config'];
    }

    public static function data(): array
    {
        return [
            'isms_communication' => [
                'lead_days'  => IsmsCommunicationConfig::leadDays(),
                'min_lead'   => IsmsCommunicationConfig::MIN_LEAD,
                'max_lead'   => IsmsCommunicationConfig::MAX_LEAD,
                'attachment' => IsmsCommunicationConfig::attachmentRequired(),
                'list_url'   => IsmsCommunication::getSearchURL(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_isms_communication_config'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        IsmsCommunicationConfig::save(
            $_POST['isms_communication_lead_days'] ?? null,
            !empty($_POST['isms_communication_attachment_required'])
        );
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        // Html::redirect() termine la requête : méthode séparée, pour garder « return true » (GLPI 11 et 12).
        MovedSettings::redirect('grc-isms-communication-config');

        return true;
    }
}
