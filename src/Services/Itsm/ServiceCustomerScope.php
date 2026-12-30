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

namespace GlpiPlugin\Grcmanager\Services\Itsm;

use CommonDBTM;
use Entity;
use GlpiPlugin\Grcmanager\Install\ServiceAgreementTables;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use Session;

/**
 * Issue #1901 : cloisonnement par client des accords de service. Entités comptées pour un client, objets
 * qu'un accord peut citer, et nom d'un objet lié, montré seulement à qui peut lire cet objet.
 */
final class ServiceCustomerScope
{
    /**
     * Entités du client, sans celles d'un autre client ; null si le client n'est pas une entité : rien
     * ne distingue alors ses tickets de ceux des autres.
     *
     * @param array<string, mixed> $agreement champs de l'accord
     * @return array{entities: list<int>, excluded: int}|null
     */
    public static function perimeter(array $agreement): ?array
    {
        global $DB;

        if (($agreement['customer_type'] ?? '') !== Rules::CUSTOMER_ENTITY) {
            return null;
        }
        $entity = (int) $agreement['entities_id'];
        $withChildren = (bool) ($agreement['with_children'] ?? false);
        if (!$withChildren) {
            return Rules::perimeter($entity, false, [], []);
        }
        $sons = self::sonsOf($entity);
        $others = [];
        foreach (
            $DB->request([
                'SELECT'   => ['entities_id'],
                'DISTINCT' => true,
                'FROM'     => ServiceAgreementTables::AGREEMENTS,
                'WHERE'    => ['customer_type' => Rules::CUSTOMER_ENTITY, 'entities_id' => $sons],
            ]) as $row
        ) {
            $others[(int) $row['entities_id']] = self::sonsOf((int) $row['entities_id']);
        }
        unset($others[$entity]);

        return Rules::perimeter($entity, true, $sons, $others);
    }

    /** @return list<int> */
    private static function sonsOf(int $entity): array
    {
        return array_values(array_map('intval', getSonsOf(Entity::getTable(), $entity)));
    }

    /** La session voit-elle toutes ces entités ? @param list<int> $entities */
    public static function sessionSees(array $entities): bool
    {
        return Session::haveAccessToAllOfEntities($entities);
    }

    /**
     * L'accord peut-il citer cet objet ? Il faut pouvoir le lire, et qu'il soit au client (ses entités)
     * ou commun (entité au-dessus, visible des sous-entités) : jamais celui d'un autre client.
     *
     * @param class-string $itemtype
     * @param array<string, mixed> $agreement champs de l'accord
     */
    public static function accepts(string $itemtype, int $id, array $agreement): bool
    {
        $item = self::readable($itemtype, $id);
        if ($item === null) {
            return false;
        }
        if (!$item->isEntityAssign()) {
            return true;
        }
        $entity = (int) ($item->fields['entities_id'] ?? 0);
        $own = (int) $agreement['entities_id'];
        if (in_array($entity, self::perimeter($agreement)['entities'] ?? [$own], true)) {
            return true;
        }

        return (bool) ($item->fields['is_recursive'] ?? false)
            && in_array($entity, array_map('intval', getAncestorsOf(Entity::getTable(), $own)), true);
    }

    /** @param class-string $itemtype */
    public static function isReadable(string $itemtype, int $id): bool
    {
        return self::readable($itemtype, $id) !== null;
    }

    /** @param class-string $itemtype */
    private static function readable(string $itemtype, int $id): ?CommonDBTM
    {
        $item = $id > 0 && $itemtype::canView() ? getItemForItemtype($itemtype) : false;

        return $item instanceof CommonDBTM && $item->getFromDB($id) && $item->can($item->getID(), READ) ? $item : null;
    }

    /**
     * Objet lié prêt à afficher. Nom vide si la personne ne peut pas le lire. Un objet supprimé depuis
     * garde le nom figé dans le rapport, pour qui peut lire les objets de ce type.
     *
     * @param class-string $itemtype
     * @return array{name: string, url: string}
     */
    public static function link(string $itemtype, int $id, string $frozenName = ''): array
    {
        $item = self::readable($itemtype, $id);
        if ($item !== null) {
            return [
                'name' => $frozenName !== '' ? $frozenName : (string) $item->getName(),
                'url'  => (string) $itemtype::getFormURLWithID($id),
            ];
        }
        $probe = $itemtype::canView() ? getItemForItemtype($itemtype) : false;
        $deleted = $probe instanceof CommonDBTM && !$probe->getFromDB($id);

        return ['name' => $deleted ? $frozenName : '', 'url' => ''];
    }
}
