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
use GlpiPlugin\Grcmanager\Dl125Requirement;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Dl125\Dl125Rules;
use Html;
use Session;

/**
 * Issue #1255 : catégorie de chaque entité GLPI pour le registre NIS2 Portugal (DL n.º 125/2025),
 * après les blocs ReCyF et NIS2 Italia. Affiché quand la déclinaison Portugal de NIS2 est cochée.
 */
final class Dl125Block extends ConfigBlock
{
    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 100;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_dl125.html.twig';
    }

    public static function anchors(): array
    {
        return ['grcmanager-dl125'];
    }

    public static function data(): array
    {
        $enabled = Dl125Requirement::isFrameworkEnabled();

        return [
            'dl125_enabled'    => $enabled,
            'dl125_entities'   => $enabled ? Dl125Requirement::configRows() : [],
            'dl125_categories' => Dl125Requirement::getCategories(),
        ];
    }

    /**
     * Catégorie de chaque entité, qui crée son registre. Seules les entités de la session sont
     * modifiables ; rien n'est supprimé.
     */
    public static function handle(): bool
    {
        if (!isset($_POST['update_dl125_entities'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);

        $changes = [];
        $created = 0;
        foreach ((array) ($_POST['dl125_category'] ?? []) as $entityId => $category) {
            $entityId = (int) $entityId;
            if (!Session::haveAccessToEntity($entityId)) {
                continue;
            }
            $category = Dl125Rules::normalizeCategory($category);
            if ($category === Dl125Requirement::categoryOf($entityId)) {
                continue;
            }
            $created += Dl125Requirement::setCategory($entityId, $category);
            $changes['dl125_category_' . $entityId] = $category;
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Classification saved; %d requirement record(s) created.', 'grcmanager'),
                $created
            )));
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
