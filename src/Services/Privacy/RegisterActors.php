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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

use GlpiPlugin\Grcmanager\Install\PrivacyRegisterTables;

/**
 * Issue #1494 : acteurs en tête du registre des traitements, par entité, comme dans le modèle de la
 * CNIL (onglet « Liste des traitements » et cadre « Acteurs » de chaque fiche) : responsable de
 * traitement, représentant dans l'Union (responsable établi hors UE) et délégué à la protection des
 * données. Une entité sans fiche reprend celle de l'entité parente la plus proche.
 *
 * Les droits (registre RGPD, entité) sont contrôlés par l'appelant.
 */
final class RegisterActors
{
    public const ROLE_CONTROLLER = 'controller';

    public const ROLE_REPRESENTATIVE = 'representative';

    public const ROLE_DPO = 'dpo';

    public const ROLES = [self::ROLE_CONTROLLER, self::ROLE_REPRESENTATIVE, self::ROLE_DPO];

    /** @var array<string, int> champ => longueur maximale */
    public const FIELDS = [
        'lastname'  => 255,
        'firstname' => 255,
        'company'   => 255,
        'address'   => 1000,
        'postcode'  => 32,
        'town'      => 255,
        'country'   => 255,
        'phone'     => 64,
        'email'     => 255,
    ];

    /** Nom du tableau des champs dans le formulaire : actors[<rôle>][<champ>]. */
    public const FORM_KEY = 'actors';

    /**
     * Valeurs vides d'un acteur.
     *
     * @return array<string, string>
     */
    public static function blank(): array
    {
        return array_fill_keys(array_keys(self::FIELDS), '');
    }

    /**
     * Saisie du formulaire nettoyée : rôles et champs connus seulement, espaces retirés, longueur
     * bornée ; une adresse e-mail invalide n'est pas gardée et son rôle est signalé.
     *
     * @param mixed $posted actors[<rôle>][<champ>]
     * @return array{values: array<string, array<string, string>>, invalid: list<string>}
     */
    public static function sanitize(mixed $posted): array
    {
        $posted = is_array($posted) ? $posted : [];
        $values = [];
        $invalid = [];
        foreach (self::ROLES as $role) {
            $input = is_array($posted[$role] ?? null) ? $posted[$role] : [];
            $actor = self::blank();
            foreach (self::FIELDS as $field => $max) {
                $raw = $input[$field] ?? '';
                $actor[$field] = is_scalar($raw) ? mb_substr(trim((string) $raw), 0, $max) : '';
            }
            if ($actor['email'] !== '' && filter_var($actor['email'], FILTER_VALIDATE_EMAIL) === false) {
                $actor['email'] = '';
                $invalid[] = $role;
            }
            $values[$role] = $actor;
        }

        return ['values' => $values, 'invalid' => $invalid];
    }

    /**
     * @param array<string, string> $actor
     */
    public static function isEmpty(array $actor): bool
    {
        foreach (array_keys(self::FIELDS) as $field) {
            if (trim((string) ($actor[$field] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Nom affiché : prénom et nom, sinon l'organisme.
     *
     * @param array<string, string> $actor
     */
    public static function displayName(array $actor): string
    {
        $name = trim(($actor['firstname'] ?? '') . ' ' . ($actor['lastname'] ?? ''));

        return $name !== '' ? $name : trim((string) ($actor['company'] ?? ''));
    }

    /**
     * Fiche enregistrée pour l'entité elle-même (valeurs vides pour un rôle non renseigné).
     *
     * @return array<string, array<string, string>>
     */
    public static function forEntity(int $entityId): array
    {
        global $DB;

        $actors = array_fill_keys(self::ROLES, self::blank());
        if (!$DB->tableExists(PrivacyRegisterTables::ACTORS)) {
            return $actors;
        }
        foreach ($DB->request(['FROM' => PrivacyRegisterTables::ACTORS, 'WHERE' => ['entities_id' => $entityId]]) as $row) {
            $role = (string) $row['role'];
            if (!isset($actors[$role])) {
                continue;
            }
            foreach (array_keys(self::FIELDS) as $field) {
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

        return self::pickNearest(array_map(self::forEntity(...), array_values(array_unique($chain))));
    }

    /**
     * Pour chaque rôle, le premier acteur renseigné dans la liste (de l'entité vers la racine).
     *
     * @param list<array<string, array<string, string>>> $levels
     * @return array<string, array<string, string>>
     */
    public static function pickNearest(array $levels): array
    {
        $actors = array_fill_keys(self::ROLES, self::blank());
        foreach (self::ROLES as $role) {
            foreach ($levels as $level) {
                if (isset($level[$role]) && !self::isEmpty($level[$role])) {
                    $actors[$role] = $level[$role] + self::blank();
                    break;
                }
            }
        }

        return $actors;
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
        foreach (self::ROLES as $role) {
            $actor = ($values[$role] ?? []) + self::blank();
            foreach (array_keys(self::FIELDS) as $field) {
                if ($actor[$field] !== $before[$role][$field]) {
                    $changes[] = $role . '.' . $field;
                }
            }
            $where = ['entities_id' => $entityId, 'role' => $role];
            if (self::isEmpty($actor)) {
                $DB->delete(PrivacyRegisterTables::ACTORS, $where);
                continue;
            }
            $DB->updateOrInsert(
                PrivacyRegisterTables::ACTORS,
                array_intersect_key($actor, self::FIELDS) + ['date_mod' => date('Y-m-d H:i:s')],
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
            self::ROLE_CONTROLLER     => __('Controller', 'grcmanager'),
            self::ROLE_REPRESENTATIVE => __('Representative in the European Union', 'grcmanager'),
            self::ROLE_DPO            => __('Data protection officer (DPO)', 'grcmanager'),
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
