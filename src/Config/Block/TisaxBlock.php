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
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Tisax\TisaxRules;
use GlpiPlugin\Grcmanager\TisaxRequirement;
use Html;
use Session;

/**
 * Issue #1870 : niveau d'évaluation TISAX et modules du questionnaire VDA ISA de chaque entité GLPI.
 * Affiché quand le référentiel est coché.
 */
final class TisaxBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 80;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_tisax.html.twig';
    }

    public static function anchors(): array
    {
        return ['grcmanager-tisax'];
    }

    public static function data(): array
    {
        $enabled = TisaxRequirement::isFrameworkEnabled();
        $rows = [];
        foreach ($enabled ? TisaxRequirement::configRows() : [] as $row) {
            $rows[] = $row + [
                'level'   => TisaxRules::levelOf($row['category']),
                'modules' => TisaxRules::modulesOf($row['category']),
            ];
        }

        return [
            'tisax_enabled'  => $enabled,
            'tisax_entities' => $rows,
            'tisax_levels'   => TisaxRequirement::levelLabels(),
            'tisax_modules'  => TisaxRequirement::moduleLabels(),
        ];
    }

    /**
     * Périmètre de chaque entité, qui crée son registre. Seules les entités de la session sont
     * modifiables ; rien n'est supprimé.
     */
    public static function handle(): bool
    {
        if (!isset($_POST['update_tisax_entities'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);

        FrameworkConfig::checkEnabled(FrameworkSelection::TISAX);

        $changes = [];
        $created = 0;
        $modules = (array) ($_POST['tisax_modules'] ?? []);
        foreach ((array) ($_POST['tisax_level'] ?? []) as $id => $level) {
            $entityId = (int) $id;
            if (!Session::haveAccessToEntity($entityId)) {
                continue;
            }
            // Niveau choisi sans module : la sécurité de l'information, base du questionnaire.
            $perimeter = TisaxRules::perimeter($level, (array) ($modules[$id] ?? []) ?: ['info']);
            if ($perimeter === TisaxRequirement::categoryOf($entityId)) {
                continue;
            }
            $created += TisaxRequirement::setCategory($entityId, $perimeter);
            $changes['tisax_perimeter_' . $entityId] = $perimeter;
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('TISAX scope saved; %d question record(s) created.', 'grcmanager'),
                $created
            )));
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
