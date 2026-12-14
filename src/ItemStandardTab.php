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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Services\Standard\ItemStandardRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1529 (lot C) : onglet « Normes » des objets communs (ItemStandard::ITEMTYPES). La personne
 * coche les normes auxquelles elle a accès ; les autres normes de l'objet sont affichées sans être
 * modifiables (ItemStandardRules). Enregistré par front/itemstandard.form.php.
 */
class ItemStandardTab extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return _x('item standards tab', 'Standards', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-certificate';
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || !self::concerns($item) || StandardRights::granted() === []) {
            return '';
        }
        $count = (bool) ($_SESSION['glpishow_count_on_tabs'] ?? false)
            ? count(ItemStandard::of($item::class, (int) $item->getID())) : 0;

        return self::createTabEntry(self::getTypeName(2), $count, $item::class, self::getIcon());
    }

    /**
     * ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : les droits sont
     * vérifiés ici aussi.
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || !self::concerns($item) || !$item->canViewItem()) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/item_standards.html.twig', self::tabData($item));

        return true;
    }

    /** Objet commun déjà enregistré. */
    private static function concerns(CommonDBTM $item): bool
    {
        return in_array($item::class, ItemStandard::ITEMTYPES, true)
            && !$item->isNewItem();
    }

    /**
     * Données de l'onglet.
     *
     * @return array<string, mixed>
     */
    public static function tabData(CommonDBTM $item): array
    {
        global $CFG_GLPI;

        $existing = ItemStandard::of($item::class, (int) $item->getID());
        $choices = ItemStandardRules::choices($existing, StandardRights::granted());
        $describe = array_column(ActiveStandards::describe(), null, 'key');
        $row = static fn (string $key): array => [
            'key'     => $key,
            'label'   => (string) ($describe[$key]['label'] ?? $key),
            'icon'    => (string) ($describe[$key]['icon'] ?? 'ti-certificate'),
            'checked' => in_array($key, $existing, true),
        ];

        return [
            'itemtype' => $item::class,
            'items_id' => (int) $item->getID(),
            'editable' => array_map($row, $choices['editable']),
            'readonly' => array_map($row, $choices['readonly']),
            'linked'   => $existing !== [],
            'can_edit' => $item->canUpdateItem(),
            'action'   => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/itemstandard.form.php',
        ];
    }

    /**
     * Enregistre les normes cochées pour l'objet. Faux si le changement est refusé (dernière norme
     * retirée). L'appelant a vérifié le droit de modifier l'objet.
     *
     * @param list<string> $submitted
     */
    public static function save(CommonDBTM $item, array $submitted): bool
    {
        $result = ItemStandardRules::merge(
            ItemStandard::of($item::class, (int) $item->getID()),
            array_values(array_filter($submitted, StandardRules::isKnown(...))),
            StandardRights::granted()
        );
        if ($result === null) {
            return false;
        }
        ItemStandard::set($item::class, (int) $item->getID(), $result);

        return true;
    }
}
