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
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Iso27035Requirement;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Incident\Iso27035Rules;
use Html;
use Session;

/** Issue #1877 : entités qui tiennent un registre ISO/IEC 27035. Affiché quand le référentiel est coché. */
final class Iso27035Block extends ConfigBlock
{
    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 74;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_iso27035.html.twig';
    }

    public static function anchors(): array
    {
        return [Iso27035Rules::CONFIG_ANCHOR];
    }

    public static function data(): array
    {
        $enabled = Iso27035Requirement::isFrameworkEnabled();

        return [
            'iso27035_enabled'  => $enabled,
            'iso27035_entities' => $enabled ? Iso27035Requirement::configRows() : [],
        ];
    }

    /**
     * Entités suivies. Le formulaire envoie 0 ou 1 pour chaque entité affichée ; seules celles de la
     * session sont modifiables, et ne plus suivre une entité ne supprime aucune fiche.
     */
    public static function handle(): bool
    {
        if (!isset($_POST['update_iso27035_entities'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        FrameworkConfig::checkEnabled(FrameworkSelection::ISO27035);

        $changes = [];
        foreach ((array) ($_POST['iso27035_followed'] ?? []) as $id => $followed) {
            $category = $followed === '1' ? Iso27035Rules::FOLLOWED : '';
            if (
                !Session::haveAccessToEntity((int) $id)
                || $category === Iso27035Requirement::categoryOf((int) $id)
            ) {
                continue;
            }
            Iso27035Requirement::setCategory((int) $id, $category);
            $changes['iso27035_entity_' . (int) $id] = $category;
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            Session::addMessageAfterRedirect(__('ISO/IEC 27035: entities saved.', 'grcmanager'));
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
