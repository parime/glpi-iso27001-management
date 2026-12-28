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

use GlpiPlugin\Grcmanager\AiDataset;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceLists as Lists;
use Html;
use Session;

/**
 * Issue #1892 : origines et usages des jeux de données d'IA propres à l'organisation, ajoutés à ceux du
 * plugin. Visible avec la lecture de la rubrique Réglementations quand le registre des systèmes d'IA
 * existe ; modifiable avec sa modification.
 */
final class AiDatasetListsBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'assets';
    }

    public static function order(): int
    {
        return 210;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_ai_dataset_lists.html.twig';
    }

    public static function anchors(): array
    {
        return ['grc-ai-dataset-lists'];
    }

    public static function canView(): bool
    {
        return parent::canView() && AiSystem::isModuleEnabled()
            && (bool) Session::haveRight(AiDataset::RIGHTNAME, READ);
    }

    public static function data(): array
    {
        return [
            'ai_dataset_lists' => [
                'origins'    => implode("\n", Lists::custom(Lists::ORIGINS)),
                'purposes'   => implode("\n", Lists::custom(Lists::PURPOSES)),
                'can_manage' => AiDataset::canUpdate(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_ai_dataset_lists'])) {
            return false;
        }
        Session::checkRight(AiDataset::RIGHTNAME, UPDATE);
        if (!AiSystem::isModuleEnabled()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        foreach ([Lists::ORIGINS, Lists::PURPOSES] as $list) {
            $lines = $_POST['ai_dataset_' . $list] ?? '';
            Lists::save($list, is_string($lines) ? $lines : '');
        }
        Session::addMessageAfterRedirect(htmlescape(__('Saved.', 'grcmanager')));
        Html::back();
    }
}
