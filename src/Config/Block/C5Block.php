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
use GlpiPlugin\Grcmanager\C5Requirement;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\C5\C5Rules;
use Html;
use Session;

/**
 * Issue #1872 : rôle de chaque entité GLPI pour le registre BSI C5 (prestataire cloud ou client).
 * Affiché quand le référentiel est coché.
 */
final class C5Block extends ConfigBlock
{
    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 75;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_c5.html.twig';
    }

    public static function anchors(): array
    {
        return [C5Requirement::CONFIG_ANCHOR];
    }

    public static function data(): array
    {
        $enabled = C5Requirement::isFrameworkEnabled();

        return [
            'c5_enabled'    => $enabled,
            'c5_entities'   => $enabled ? C5Requirement::configRows() : [],
            'c5_roles'      => C5Requirement::roleLabels(),
        ];
    }

    /**
     * Rôle de chaque entité, qui crée son registre. Seules les entités de la session sont
     * modifiables ; rien n'est supprimé.
     */
    public static function handle(): bool
    {
        if (!isset($_POST['update_c5_entities'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);

        $changes = [];
        $created = 0;
        foreach ((array) ($_POST['c5_role'] ?? []) as $entityId => $category) {
            $entityId = (int) $entityId;
            if (!Session::haveAccessToEntity($entityId)) {
                continue;
            }
            $category = C5Rules::normalizeCategory($category);
            if ($category === C5Requirement::categoryOf($entityId)) {
                continue;
            }
            $created += C5Requirement::setCategory($entityId, $category);
            $changes['c5_role_' . $entityId] = $category;
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Role saved; %d criterion record(s) created.', 'grcmanager'),
                $created
            )));
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
