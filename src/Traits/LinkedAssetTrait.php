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
use GlpiPlugin\Grcmanager\FormPreset;

/**
 * Lien facultatif vers un élément du parc (champs itemtype et items_id) limité aux types de la
 * constante ITEMTYPES de la classe : biens confiés (EntrustedProperty) et relevés d'énergie
 * (EnergyConsumption, issue #1812).
 */
trait LinkedAssetTrait
{
    /**
     * Éléments du parc que la session peut lire (choix de la fiche).
     *
     * @return list<string>
     */
    public static function readableItemtypes(): array
    {
        return array_values(array_filter(
            self::ITEMTYPES,
            static fn (string $itemtype): bool => (bool) $itemtype::canView()
        ));
    }

    /**
     * Élément du parc : type de la liste ITEMTYPES et élément lisible, sinon aucun lien. Un lien déjà
     * enregistré et inchangé est gardé.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function checkLinkedItem(array $input): array
    {
        if (!array_key_exists('itemtype', $input) && !array_key_exists('items_id', $input)) {
            return $input;
        }
        $itemtype = (string) ($input['itemtype'] ?? $this->fields['itemtype'] ?? '');
        $itemsId = (int) ($input['items_id'] ?? $this->fields['items_id'] ?? 0);
        $kept = $itemtype === (string) ($this->fields['itemtype'] ?? '')
            && $itemsId === (int) ($this->fields['items_id'] ?? 0);
        if (!$kept && self::readableItem($itemtype, $itemsId) === null) {
            $itemsId = 0;
        }
        $input['itemtype'] = $itemsId > 0 ? $itemtype : '';
        $input['items_id'] = $itemsId;

        return $input;
    }

    /** Élément du parc de la liste ITEMTYPES, lisible par la session ; null sinon. */
    private static function readableItem(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if (!in_array($itemtype, self::ITEMTYPES, true) || FormPreset::readableId($itemtype, $itemsId) === 0) {
            return null;
        }
        $item = new $itemtype();
        $item->getFromDB($itemsId);

        return $item;
    }
}
