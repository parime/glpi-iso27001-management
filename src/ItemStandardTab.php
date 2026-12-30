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
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;
use MassiveAction;

/**
 * Issue #1529 (lot C) : onglet « Normes » des objets communs (ItemStandard::ITEMTYPES). La personne
 * coche les normes auxquelles elle a accès ; les autres normes de l'objet sont affichées sans être
 * modifiables (ItemStandardRules). Enregistré par front/itemstandard.form.php.
 */
class ItemStandardTab extends CommonGLPI
{
    /** Issue #1505 (lot 2) : action massive « Rattacher à une norme ». */
    public const MASSIVE_ACTION = 'link_standard';

    /** Ajouter la norme choisie aux objets sélectionnés. */
    public const OPERATION_ADD = 'add';

    /** Retirer la norme choisie des objets sélectionnés. */
    public const OPERATION_REMOVE = 'remove';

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
        if (!$item instanceof CommonDBTM || !self::concerns($item) || !$item->can($item->getID(), READ)) {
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
            'can_edit' => $item->can($item->getID(), UPDATE),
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

    /**
     * Issue #1505 (lot 2) : action massive des listes des objets communs (StandardFilteredTrait),
     * proposée à qui peut modifier la classe et a accès à au moins une norme active.
     *
     * @return array<string, string>
     */
    public static function massiveActions(string $itemtype): array
    {
        if (
            !in_array($itemtype, ItemStandard::ITEMTYPES, true)
            || StandardRights::granted() === []
            || !(bool) $itemtype::canUpdate()
        ) {
            return [];
        }

        return [
            self::class . MassiveAction::CLASS_ACTION_SEPARATOR . self::MASSIVE_ACTION
                => Fragment::text(__('Link to a standard', 'grcmanager'), 'ti-certificate'),
        ];
    }

    public static function showMassiveActionsSubForm(MassiveAction $ma)
    {
        if ($ma->getAction() !== self::MASSIVE_ACTION) {
            return false;
        }
        $describe = array_column(ActiveStandards::describe(), null, 'key');
        $standards = [];
        foreach (StandardRights::granted() as $key) {
            $standards[] = ['key' => $key, 'label' => (string) ($describe[$key]['label'] ?? $key)];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/massive_item_standard.html.twig', [
            'standards'  => $standards,
            'operations' => [
                self::OPERATION_ADD    => __('Add this standard', 'grcmanager'),
                self::OPERATION_REMOVE => __('Remove this standard', 'grcmanager'),
            ],
        ]);

        return true;
    }

    /**
     * Mêmes contrôles que l'onglet : droit de modifier chaque objet (rubrique, entité et normes de
     * l'objet), norme active à laquelle la session a accès ; retirer la dernière norme d'un objet est
     * refusé (ItemStandardRules::merge()).
     *
     * @param array<int, mixed> $ids
     */
    public static function processMassiveActionsForOneItemtype(MassiveAction $ma, CommonDBTM $item, array $ids)
    {
        if ($ma->getAction() !== self::MASSIVE_ACTION) {
            foreach ($ids as $id) {
                $ma->itemDone($item::class, $id, MassiveAction::ACTION_KO);
            }

            return;
        }
        $input = $ma->getInput();
        $standard = (string) ($input['standard'] ?? '');
        $operation = (string) ($input['operation'] ?? '');
        $valid = in_array($standard, StandardRights::granted(), true)
            && in_array($operation, [self::OPERATION_ADD, self::OPERATION_REMOVE], true)
            && in_array($item::class, ItemStandard::ITEMTYPES, true)
            && (bool) $item::canUpdate();
        $messages = [];
        foreach ($ids as $id) {
            $result = $valid ? self::applyTo($item::class, (int) $id, $standard, $operation) : null;
            if ($result === null) {
                $ma->itemDone($item::class, $id, MassiveAction::ACTION_NORIGHT);
                $messages['right'] = $item->getErrorMessage(ERROR_RIGHT);
            } elseif ($result) {
                $ma->itemDone($item::class, $id, MassiveAction::ACTION_OK);
            } else {
                $ma->itemDone($item::class, $id, MassiveAction::ACTION_KO);
                $messages['last'] = __(
                    'An item linked to standards must keep at least one: without any, it would be visible to every '
                        . 'profile. Nothing was changed.',
                    'grcmanager'
                );
            }
        }
        foreach ($messages as $message) {
            $ma->addMessage($message);
        }
    }

    /**
     * Ajoute ou retire la norme $standard de l'objet $itemtype n° $id. Null si l'objet n'existe pas
     * ou ne peut pas être modifié par la session, faux si le changement est refusé.
     */
    public static function applyTo(string $itemtype, int $id, string $standard, string $operation): ?bool
    {
        $object = getItemForItemtype($itemtype);
        if (!$object instanceof CommonDBTM || !$object->getFromDB($id) || !$object->can($object->getID(), UPDATE)) {
            return null;
        }
        $existing = ItemStandard::of($itemtype, $id);
        $submitted = $operation === self::OPERATION_ADD
            ? array_merge($existing, [$standard])
            : array_values(array_diff($existing, [$standard]));

        return self::save($object, array_values(array_intersect($submitted, StandardRights::granted())));
    }
}
