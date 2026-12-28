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
use GlpiPlugin\Grcmanager\EnsRequirement;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Ens\EnsRules;
use Html;
use Session;

/**
 * Issue #1874 : niveau des cinq dimensions de sécurité ENS de chaque entité GLPI, dont découle la
 * catégorie de son système. Affiché quand le référentiel est coché.
 */
final class EnsBlock extends ConfigBlock
{
    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const ANCHOR = 'grcmanager-ens';

    public static function tab(): string
    {
        return 'frameworks';
    }

    public static function order(): int
    {
        return 78;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_ens.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    /**
     * Entités déjà évaluées, une ligne chacune ; les autres dans la liste « Ajouter une entité » (cinq
     * listes par entité dépasseraient vite max_input_vars).
     */
    public static function data(): array
    {
        $enabled = EnsRequirement::isFrameworkEnabled();
        $rated = [];
        $others = [];
        foreach ($enabled ? EnsRequirement::configRows() : [] as $row) {
            if ($row['category'] === '') {
                $others[] = $row;
                continue;
            }
            $rated[] = $row + [
                'levels'        => EnsRules::levelsOf($row['category']),
                'category_name' => EnsRequirement::categoryName($row['category']),
            ];
        }

        return [
            'ens_enabled'        => $enabled,
            'ens_entities'       => $rated,
            'ens_other_entities' => $others,
            'ens_dimensions'     => EnsRequirement::dimensionLabels(),
            'ens_levels'         => EnsRequirement::levelLabels(),
        ];
    }

    /**
     * Niveaux de chaque entité, qui créent son registre. Seules les entités de la session sont
     * modifiables ; rien n'est supprimé.
     */
    public static function handle(): bool
    {
        if (!isset($_POST['update_ens_entities'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        FrameworkConfig::checkEnabled(FrameworkSelection::ENS_ES);

        $submitted = (array) ($_POST['ens_level'] ?? []);
        $newEntity = $_POST['ens_new_entity'] ?? '';
        if (is_numeric($newEntity) && !isset($submitted[(int) $newEntity])) {
            $submitted[(int) $newEntity] = $submitted['new'] ?? [];
        }
        unset($submitted['new']);

        $changes = [];
        $created = 0;
        foreach ($submitted as $id => $levels) {
            $entityId = (int) $id;
            if (!is_numeric($id) || !is_array($levels) || !Session::haveAccessToEntity($entityId)) {
                continue;
            }
            $categorisation = EnsRules::categorisation($levels);
            if ($categorisation === EnsRequirement::categoryOf($entityId)) {
                continue;
            }
            $created += EnsRequirement::setCategory($entityId, $categorisation);
            $changes['ens_dimensions_' . $entityId] = $categorisation;
        }
        if ($changes !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Security dimensions saved; %d measure record(s) created.', 'grcmanager'),
                $created
            )));
        }
        Html::back(); // never : redirige vers l'onglet
    }
}
