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
 * catégories avec leur nombre de processus, et permet de les ajouter, renommer et supprimer sans
 * quitter la page (la charte interdit les liens de la configuration vers d'autres écrans). Visible
 * avec la lecture de la configuration et de la rubrique continuité ; ajout, modification et
 * suppression avec les droits correspondants de la rubrique.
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
                'can_update' => BusinessProcessCategory::canUpdate(),
                'can_purge'  => BusinessProcessCategory::canPurge(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (isset($_POST['add_business_process_category'])) {
            Session::checkRight(BusinessProcessCategory::RIGHTNAME, CREATE);
            self::add();
        } elseif (isset($_POST['update_business_process_category'])) {
            Session::checkRight(BusinessProcessCategory::RIGHTNAME, UPDATE);
            self::update();
        } elseif (isset($_POST['purge_business_process_category'])) {
            Session::checkRight(BusinessProcessCategory::RIGHTNAME, PURGE);
            self::purge();
        } else {
            return false;
        }
        Html::back(); // never : revient sur l'onglet
    }

    /** Nom saisi, ou null (message d'erreur) s'il est vide. */
    private static function postedName(): ?string
    {
        $name = trim((string) ($_POST['category_name'] ?? ''));
        if ($name === '') {
            Session::addMessageAfterRedirect(
                htmlescape(__('The category name is required.', 'grcmanager')),
                false,
                ERROR
            );

            return null;
        }

        return mb_substr($name, 0, 255);
    }

    private static function add(): void
    {
        $name = self::postedName();
        if ($name === null) {
            return;
        }
        $id = (int) (new BusinessProcessCategory())->add([
            'name'    => $name,
            'comment' => trim((string) ($_POST['category_comment'] ?? '')),
        ]);
        if ($id > 0) {
            AuditLog::record('create', BusinessProcessCategory::class, $id);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Business process category "%s" added.', 'grcmanager'),
                $name
            )));
        }
    }

    /** Catégorie existante désignée par le formulaire, ou null. */
    private static function postedCategory(): ?BusinessProcessCategory
    {
        $category = new BusinessProcessCategory();

        return $category->getFromDB((int) ($_POST['category_id'] ?? 0)) ? $category : null;
    }

    private static function update(): void
    {
        $category = self::postedCategory();
        $name = self::postedName();
        if ($category === null || $name === null) {
            return;
        }
        if (
            $category->update([
                'id'      => $category->getID(),
                'name'    => $name,
                'comment' => trim((string) ($_POST['category_comment'] ?? '')),
            ])
        ) {
            AuditLog::record('update', BusinessProcessCategory::class, (int) $category->getID());
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Business process category "%s" saved.', 'grcmanager'),
                $name
            )));
        }
    }

    private static function purge(): void
    {
        $category = self::postedCategory();
        if ($category === null) {
            return;
        }
        $name = (string) $category->fields['name'];
        $id = (int) $category->getID();
        // Ses processus redeviennent « sans catégorie » (BusinessProcessCategory::cleanDBonPurge()).
        if ($category->delete(['id' => $id], true)) {
            AuditLog::record('purge', BusinessProcessCategory::class, $id);
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Business process category "%s" deleted.', 'grcmanager'),
                $name
            )));
        }
    }
}
