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

/**
 * Issue #1494 : acteurs en tête du registre des traitements, par entité, comme dans le modèle de la
 * CNIL (onglet « Liste des traitements » et cadre « Acteurs » de chaque fiche) : responsable de
 * traitement, représentant dans l'Union (responsable établi hors UE) et délégué à la protection des
 * données. Règles sans dépendance à GLPI (testées unitairement) ; lecture et enregistrement dans
 * \GlpiPlugin\Grcmanager\Services\PrivacyRegister\RegisterActorsStore.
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
}
