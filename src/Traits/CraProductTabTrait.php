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

namespace GlpiPlugin\Grcmanager\Traits;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\PageHelp;

/**
 * Issue #1895 : onglet de la fiche d'un produit du Cyber Resilience Act. Droits et entité du produit ; rien
 * n'est montré quand le référentiel est désactivé (CraProduct::canView()).
 */
trait CraProductTabTrait
{
    /** Clé de l'aide de l'onglet (PageHelp). */
    abstract private static function helpKey(): string;

    abstract private static function template(): string;

    /** Nombre affiché sur l'onglet. */
    abstract private static function tabCount(int $productId): int;

    /** @return array<string, mixed> */
    abstract public static function tabData(CraProduct $product): array;

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CraProduct || $item->isNewItem() || !CraProduct::canView()) {
            return '';
        }
        $count = $_SESSION['glpishow_count_on_tabs'] ? self::tabCount((int) $item->getID()) : 0;

        return [1 => self::createTabEntry(self::getTypeName(1), $count, null, self::getIcon())];
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !$item instanceof CraProduct || $item->isNewItem() || !CraProduct::canView()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        PageHelp::show(self::helpKey());
        TemplateRenderer::getInstance()->display(self::template(), self::tabData($item));

        return true;
    }

    /** Adresse de l'onglet, pour les liens et le retour après un enregistrement. */
    public static function tabUrl(int $productId): string
    {
        return CraProduct::getFormURLWithID($productId) . '&forcetab=' . rawurlencode(self::class . '$1');
    }
}
