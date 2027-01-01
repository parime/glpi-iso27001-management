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

use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Log;

/**
 * Éléments de GLPI rattachés à une fiche du plugin (zone IEC 62443, objet cible d'IT-Grundschutz) : liaison,
 * onglet de la fiche et nettoyage. La classe donne sa table (itemsTable()), sa fiche (constante RECORD), la
 * colonne qui la désigne (constante RECORD_FK), les types rattachables et les textes de l'onglet.
 *
 * Rattacher ou retirer exige de pouvoir modifier la fiche et lire l'élément. Un élément que la personne ne
 * peut pas lire n'est ni nommé ni compté : une phrase dit seulement qu'il en existe.
 *
 * Déclarée avec « addtabon » (setup.php), la classe montre aussi l'onglet retour sur l'équipement.
 */
trait RegisterItemsTrait
{
    abstract protected static function itemsTable(): string;

    /** @return list<string> */
    abstract public static function itemtypes(): array;

    /** @return array{intro: string, empty: string, hidden: string} */
    abstract protected static function texts(): array;

    public static function getIcon()
    {
        return 'ti ti-devices';
    }

    private static function newRecord(): CommonDBTM
    {
        $class = static::RECORD;

        return new $class();
    }

    /** @phpstan-assert-if-true =CommonDBTM $item */
    private static function isRecord(CommonGLPI $item): bool
    {
        return $item instanceof CommonDBTM && is_a($item, static::RECORD);
    }

    /** Équipement d'un type liable, lisible par la personne (droit du type et entité) ; null sinon. */
    private static function readable(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if ($itemsId <= 0 || !in_array($itemtype, static::itemtypes(), true)) {
            return null;
        }
        $item = getItemForItemtype($itemtype);

        return $item instanceof CommonDBTM && $item->can($itemsId, READ) ? $item : null;
    }

    /**
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    private static function rows(array $where): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'FROM' => static::itemsTable(), 'WHERE' => $where, 'ORDER' => ['itemtype', 'id'],
        ]), false);
    }

    /**
     * Équipements lisibles d'une fiche, avec les autres fiches lisibles où ils figurent aussi.
     *
     * @return array{items: list<array<string, mixed>>, has_hidden: bool}
     */
    public static function itemsOf(int $recordId): array
    {
        $items = [];
        $hasHidden = false;
        foreach (self::rows([static::RECORD_FK => $recordId]) as $row) {
            $itemtype = (string) $row['itemtype'];
            $itemsId = (int) $row['items_id'];
            $item = self::readable($itemtype, $itemsId);
            if ($item === null) {
                $hasHidden = true;
                continue;
            }
            $others = self::recordsOf($itemtype, $itemsId);
            unset($others[$recordId]);
            $items[] = [
                'link_id' => (int) $row['id'],
                'type'    => $itemtype::getTypeName(1),
                'name'    => $item->getName(),
                'url'     => $item->getLinkURL(),
                'others'  => $others,
            ];
        }

        return ['items' => $items, 'has_hidden' => $hasHidden];
    }

    /**
     * Fiches lisibles par la personne où figure un équipement.
     *
     * @return array<int, array{name: string, url: string}>
     */
    public static function recordsOf(string $itemtype, int $itemsId): array
    {
        $records = [];
        foreach (self::rows(['itemtype' => $itemtype, 'items_id' => $itemsId]) as $link) {
            $record = self::newRecord();
            $recordId = (int) $link[static::RECORD_FK];
            if ($record->can($recordId, READ)) {
                $records[$recordId] = ['name' => $record->getName(), 'url' => $record->getLinkURL()];
            }
        }

        return $records;
    }

    /**
     * Fiches à montrer sur un équipement (types déclarés dans setup.php) : aucune sans le droit du registre.
     *
     * @return array<int, array{name: string, url: string}>
     */
    private static function backLinks(CommonGLPI $item): array
    {
        return $item instanceof CommonDBTM && !$item->isNewItem()
            && in_array($item::class, static::itemtypes(), true) && (static::RECORD)::canView()
                ? self::recordsOf($item::class, (int) $item->getID()) : [];
    }

    /**
     * Fiches qui ont au moins un équipement.
     *
     * @return list<int>
     */
    public static function recordsWithItems(): array
    {
        return array_values(array_unique(array_map('intval', array_column(self::rows([]), static::RECORD_FK))));
    }

    /** Rattache un équipement ; faux s'il est illisible, d'un autre type ou déjà rattaché. */
    public static function link(CommonDBTM $record, string $itemtype, int $itemsId): bool
    {
        global $DB;

        $recordId = (int) $record->getID();
        $link = [static::RECORD_FK => $recordId, 'itemtype' => $itemtype, 'items_id' => $itemsId];
        if (
            !$record->can($recordId, UPDATE) || self::readable($itemtype, $itemsId) === null
            || self::rows($link) !== []
        ) {
            return false;
        }
        $DB->insert(static::itemsTable(), $link + ['date_creation' => date('Y-m-d H:i:s')]);
        self::note($recordId, ['', $itemtype . ' #' . $itemsId], Log::HISTORY_ADD_SUBITEM);

        return true;
    }

    /** Retire un équipement lisible de la fiche. */
    public static function unlink(CommonDBTM $record, int $linkId): bool
    {
        global $DB;

        $recordId = (int) $record->getID();
        $row = self::rows(['id' => $linkId, static::RECORD_FK => $recordId])[0] ?? null;
        if (
            $row === null || !$record->can($recordId, UPDATE)
            || self::readable((string) $row['itemtype'], (int) $row['items_id']) === null
        ) {
            return false;
        }
        $DB->delete(static::itemsTable(), ['id' => $linkId]);
        self::note($recordId, [$row['itemtype'] . ' #' . $row['items_id'], ''], Log::HISTORY_DELETE_SUBITEM);

        return true;
    }

    /** @param array{0: string, 1: string} $change */
    private static function note(int $recordId, array $change, int $action): void
    {
        Log::history($recordId, static::RECORD, [0, ...$change], static::class, $action);
    }

    public static function forgetRecord(int $recordId): void
    {
        global $DB;

        $DB->delete(static::itemsTable(), [static::RECORD_FK => $recordId]);
    }

    /** Hooks::ITEM_PURGE (hook.php) : un équipement supprimé définitivement quitte ses fiches. */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if ($DB->tableExists(static::itemsTable())) {
            $DB->delete(static::itemsTable(), ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]);
        }
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0): string
    {
        if (!self::isRecord($item)) {
            // Sur un équipement, l'onglet n'apparaît que s'il figure dans une fiche lisible.
            $records = self::backLinks($item);

            return $records === [] ? '' : self::createTabEntry(
                (static::RECORD)::getTypeName(2),
                count($records),
                $item::class,
                (static::RECORD)::getIcon()
            );
        }
        if ($item->isNewItem() || !(static::RECORD)::canView()) {
            return '';
        }

        return self::createTabEntry(
            static::getTypeName(2),
            count(self::itemsOf((int) $item->getID())['items']),
            $item::class,
            static::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (!$item instanceof CommonDBTM || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        if (!self::isRecord($item)) {
            $records = self::backLinks($item);
            if ($records !== []) {
                TemplateRenderer::getInstance()->display('@grcmanager/tabs/item_registers.html.twig', [
                    'title'   => (static::RECORD)::getTypeName(2),
                    'icon'    => (static::RECORD)::getIcon(),
                    'records' => $records,
                ]);
            }

            return $records !== [];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/register_items.html.twig', [
            'record_id' => (int) $item->getID(),
            'label'     => static::getTypeName(2),
            'texts'     => static::texts(),
            'itemtypes' => array_values(array_filter(
                static::itemtypes(),
                static fn (string $itemtype): bool => is_a($itemtype, CommonDBTM::class, true) && $itemtype::canView()
            )),
            'can_edit'  => $item->can((int) $item->getID(), UPDATE),
            'form_url'  => (static::RECORD)::getFormURL(),
        ] + self::itemsOf((int) $item->getID()));

        return true;
    }
}
