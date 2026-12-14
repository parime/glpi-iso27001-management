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

namespace GlpiPlugin\Grcmanager\Services\PrivacyRegister;

use GlpiPlugin\Grcmanager\Install\PrivacyRegisterTables;
use GlpiPlugin\Grcmanager\Services\Privacy\RegisterActors;

/**
 * Issue #1494 : lecture et enregistrement des acteurs du registre des traitements par entité
 * (responsable, représentant, DPO). Une entité sans fiche reprend celle de l'entité parente la plus
 * proche. Les droits (registre RGPD, entité) sont contrôlés par l'appelant.
 */
final class RegisterActorsStore
{
    /**
     * Fiche enregistrée pour l'entité elle-même (valeurs vides pour un rôle non renseigné).
     *
     * @return array<string, array<string, string>>
     */
    public static function forEntity(int $entityId): array
    {
        global $DB;

        $actors = array_fill_keys(RegisterActors::ROLES, RegisterActors::blank());
        if (!$DB->tableExists(PrivacyRegisterTables::ACTORS)) {
            return $actors;
        }
        $criteria = ['FROM' => PrivacyRegisterTables::ACTORS, 'WHERE' => ['entities_id' => $entityId]];
        foreach ($DB->request($criteria) as $row) {
            $role = (string) $row['role'];
            if (!isset($actors[$role])) {
                continue;
            }
            foreach (array_keys(RegisterActors::FIELDS) as $field) {
                $actors[$role][$field] = (string) ($row[$field] ?? '');
            }
        }

        return $actors;
    }

    /**
     * Fiche qui s'applique à l'entité : pour chaque rôle, celle de l'entité, sinon celle de l'entité
     * parente la plus proche qui le renseigne.
     *
     * @return array<string, array<string, string>>
     */
    public static function effective(int $entityId): array
    {
        $chain = [$entityId];
        if ($entityId > 0) {
            $ancestors = array_map('intval', array_values(getAncestorsOf('glpi_entities', $entityId)));
            // getAncestorsOf() renvoie de la racine vers l'entité : la plus proche en premier.
            $chain = array_merge($chain, array_reverse($ancestors));
        }

        return RegisterActors::pickNearest(array_map(self::forEntity(...), array_values(array_unique($chain))));
    }

    /**
     * Enregistre la fiche d'une entité (rôle vide : ligne supprimée). Renvoie les champs changés,
     * sous la forme « rôle.champ », pour le journal d'audit (sans les valeurs).
     *
     * @param array<string, array<string, string>> $values sortie de sanitize()
     * @return list<string>
     */
    public static function save(int $entityId, array $values): array
    {
        global $DB;

        $before = self::forEntity($entityId);
        $changes = [];
        foreach (RegisterActors::ROLES as $role) {
            $actor = ($values[$role] ?? []) + RegisterActors::blank();
            foreach (array_keys(RegisterActors::FIELDS) as $field) {
                if ($actor[$field] !== $before[$role][$field]) {
                    $changes[] = $role . '.' . $field;
                }
            }
            $where = ['entities_id' => $entityId, 'role' => $role];
            if (RegisterActors::isEmpty($actor)) {
                $DB->delete(PrivacyRegisterTables::ACTORS, $where);
                continue;
            }
            $DB->updateOrInsert(
                PrivacyRegisterTables::ACTORS,
                array_intersect_key($actor, RegisterActors::FIELDS) + ['date_mod' => date('Y-m-d H:i:s')],
                $where
            );
        }

        return $changes;
    }

    /**
     * @return array<string, string>
     */
    public static function roleLabels(): array
    {
        return [
            RegisterActors::ROLE_CONTROLLER     => __('Controller', 'grcmanager'),
            RegisterActors::ROLE_REPRESENTATIVE => __('Representative in the European Union', 'grcmanager'),
            RegisterActors::ROLE_DPO            => __('Data protection officer (DPO)', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function fieldLabels(): array
    {
        return [
            'lastname'  => __('Last name', 'grcmanager'),
            'firstname' => __('First name', 'grcmanager'),
            'company'   => __('Organisation', 'grcmanager'),
            'address'   => __('Address', 'grcmanager'),
            'postcode'  => __('Postcode', 'grcmanager'),
            'town'      => __('Town', 'grcmanager'),
            'country'   => __('Country', 'grcmanager'),
            'phone'     => __('Phone', 'grcmanager'),
            'email'     => __('Email', 'grcmanager'),
        ];
    }
}
