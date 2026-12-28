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
use GlpiPlugin\Grcmanager\Iso27036Requirement;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Rules;
use Html;
use Session;

/** Issue #1876 : entités qui tiennent un registre ISO/IEC 27036. Affiché quand le référentiel est coché. */
final class Iso27036Block extends ConfigBlock
{
    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 79;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_iso27036.html.twig';
    }

    public static function anchors(): array
    {
        return [Iso27036Rules::CONFIG_ANCHOR];
    }

    public static function data(): array
    {
        return ['iso27036_entities' => Iso27036Requirement::isFrameworkEnabled()
            ? Iso27036Requirement::configRows() : null];
    }

    /**
     * Le formulaire envoie 0 ou 1 pour chaque entité affichée ; seules celles de la session sont
     * modifiables, et ne plus suivre une entité ne supprime aucune fiche.
     */
    public static function handle(): bool
    {
        if (!isset($_POST['update_iso27036_entities'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        FrameworkConfig::checkEnabled(FrameworkSelection::ISO27036);

        $changes = [];
        foreach ((array) ($_POST['iso27036_followed'] ?? []) as $id => $value) {
            $entityId = (int) $id;
            $wanted = $value === '1' ? Iso27036Rules::FOLLOWED : '';
            if (
                Session::haveAccessToEntity($entityId)
                && Iso27036Requirement::categoryOf($entityId) !== $wanted
            ) {
                Iso27036Requirement::setCategory($entityId, $wanted);
                $changes['iso27036_entity_' . $entityId] = $wanted;
            }
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            Session::addMessageAfterRedirect(__('ISO/IEC 27036: entities saved.', 'grcmanager'));
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
