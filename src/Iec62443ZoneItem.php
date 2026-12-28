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
use GlpiPlugin\Grcmanager\Install\Iec62443ZoneTables;
use Log;

/**
 * Issue #1871 : équipements de GLPI rattachés à une zone ou à un conduit IEC 62443 (onglet
 * « Équipements » de la fiche). Mêmes types que le registre des risques.
 *
 * Rattacher ou retirer exige de pouvoir modifier la zone et lire l'équipement. Un équipement que la
 * personne ne peut pas lire n'est ni nommé ni compté : une phrase dit seulement qu'il en existe.
 */
final class Iec62443ZoneItem extends CommonGLPI
{
    public const ZONE_FK = 'plugin_grcmanager_iec62443zones_id';

    public static function getTypeName($nb = 0)
    {
        return _n('Device', 'Devices', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-devices';
    }

    /** @return list<string> */
    public static function itemtypes(): array
    {
        return array_values(Risk::getLinkableItemtypes());
    }

    /** Équipement d'un type liable, lisible par la personne (droit du type et entité) ; null sinon. */
    private static function readable(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if ($itemsId <= 0 || !in_array($itemtype, self::itemtypes(), true)) {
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
            'FROM' => Iec62443ZoneTables::ITEMS, 'WHERE' => $where, 'ORDER' => ['itemtype', 'id'],
        ]), false);
    }

    /**
     * Équipements lisibles d'une zone, avec les autres zones lisibles où ils figurent aussi.
     *
     * @return array{items: list<array<string, mixed>>, has_hidden: bool}
     */
    public static function itemsOf(int $zoneId): array
    {
        $items = [];
        $hasHidden = false;
        foreach (self::rows([self::ZONE_FK => $zoneId]) as $row) {
            $itemtype = (string) $row['itemtype'];
            $itemsId = (int) $row['items_id'];
            $item = self::readable($itemtype, $itemsId);
            if ($item === null) {
                $hasHidden = true;
                continue;
            }
            $others = [];
            foreach (self::rows(['itemtype' => $itemtype, 'items_id' => $itemsId]) as $link) {
                $other = new Iec62443Zone();
                if ((int) $link[self::ZONE_FK] !== $zoneId && $other->can((int) $link[self::ZONE_FK], READ)) {
                    $others[] = ['name' => $other->getName(), 'url' => $other->getLinkURL()];
                }
            }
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
     * Zones qui ont au moins un équipement.
     *
     * @return list<int>
     */
    public static function zonesWithItems(): array
    {
        return array_values(array_unique(array_map('intval', array_column(self::rows([]), self::ZONE_FK))));
    }

    /** Rattache un équipement ; faux s'il est illisible, d'un autre type ou déjà rattaché. */
    public static function link(Iec62443Zone $zone, string $itemtype, int $itemsId): bool
    {
        global $DB;

        $zoneId = (int) $zone->getID();
        $link = [self::ZONE_FK => $zoneId, 'itemtype' => $itemtype, 'items_id' => $itemsId];
        if (
            !$zone->can($zoneId, UPDATE) || self::readable($itemtype, $itemsId) === null
            || self::rows($link) !== []
        ) {
            return false;
        }
        $DB->insert(Iec62443ZoneTables::ITEMS, $link + ['date_creation' => date('Y-m-d H:i:s')]);
        self::history($zoneId, ['', $itemtype . ' #' . $itemsId], Log::HISTORY_ADD_SUBITEM);

        return true;
    }

    /** Retire un équipement lisible de la zone. */
    public static function unlink(Iec62443Zone $zone, int $linkId): bool
    {
        global $DB;

        $zoneId = (int) $zone->getID();
        $row = self::rows(['id' => $linkId, self::ZONE_FK => $zoneId])[0] ?? null;
        if (
            $row === null || !$zone->can($zoneId, UPDATE)
            || self::readable((string) $row['itemtype'], (int) $row['items_id']) === null
        ) {
            return false;
        }
        $DB->delete(Iec62443ZoneTables::ITEMS, ['id' => $linkId]);
        self::history($zoneId, [$row['itemtype'] . ' #' . $row['items_id'], ''], Log::HISTORY_DELETE_SUBITEM);

        return true;
    }

    /** @param array{0: string, 1: string} $change */
    private static function history(int $zoneId, array $change, int $action): void
    {
        Log::history($zoneId, Iec62443Zone::class, [0, ...$change], self::class, $action);
    }

    public static function forgetZone(int $zoneId): void
    {
        global $DB;

        $DB->delete(Iec62443ZoneTables::ITEMS, [self::ZONE_FK => $zoneId]);
    }

    /** Hooks::ITEM_PURGE (hook.php) : un équipement supprimé définitivement quitte ses zones. */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if ($DB->tableExists(Iec62443ZoneTables::ITEMS)) {
            $DB->delete(Iec62443ZoneTables::ITEMS, ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]);
        }
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Iec62443Zone || $item->isNewItem() || !Iec62443Zone::canView()) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(2),
            count(self::itemsOf((int) $item->getID())['items']),
            $item::class,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droits revérifiés.
        if (!$item instanceof Iec62443Zone || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/iec62443_zone_items.html.twig', [
            'zone_id'   => (int) $item->getID(),
            'itemtypes' => array_values(array_filter(
                self::itemtypes(),
                static fn (string $itemtype): bool => is_a($itemtype, CommonDBTM::class, true) && $itemtype::canView()
            )),
            'can_edit'  => $item->can((int) $item->getID(), UPDATE),
            'form_url'  => Iec62443Zone::getFormURL(),
        ] + self::itemsOf((int) $item->getID()));

        return true;
    }
}
