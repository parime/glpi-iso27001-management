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
use GlpiPlugin\Grcmanager\BusinessProcessCategory;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use Html;
use Session;

/**
 * Issue #1644 : catégories des processus métier (liste déroulante GLPI). Le bloc liste les
 * catégories avec leur nombre de processus et permet d'en ajouter ; chaque catégorie se renomme
 * ou se supprime sur sa fiche (page générique des intitulés de GLPI). Visible avec la lecture de
 * la configuration et de la rubrique continuité ; ajout avec le droit de création de la rubrique.
 */
final class BusinessProcessCategoryBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-business-process-categories';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 60;
    }

    public static function after(): string
    {
        return 'ContinuityPlan';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_business_process_categories.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return parent::canView() && BusinessProcessCategory::canView();
    }

    public static function data(): array
    {
        return [
            'process_categories' => [
                'rows'       => BusinessProcessCategory::configRows(),
                'can_create' => BusinessProcessCategory::canCreate(),
                'list_url'   => BusinessProcessCategory::getSearchURL(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['add_business_process_category'])) {
            return false;
        }
        if (!BusinessProcessCategory::canCreate()) {
            Html::displayRightError();
        }
        $name = trim((string) ($_POST['category_name'] ?? ''));
        if ($name === '') {
            Session::addMessageAfterRedirect(
                htmlescape(__('The category name is required.', 'grcmanager')),
                false,
                ERROR
            );
            Html::back();
        }
        $category = new BusinessProcessCategory();
        $id = (int) $category->add([
            'name'    => mb_substr($name, 0, 255),
            'comment' => trim((string) ($_POST['category_comment'] ?? '')),
        ]);
        if ($id > 0) {
            AuditLog::record('create', BusinessProcessCategory::class, $id);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Business process category "%s" added.', 'grcmanager'),
                $name
            )));
        }
        Html::back(); // never : revient sur l'onglet
    }
}
