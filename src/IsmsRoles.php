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

use Config;
use Dropdown;
use Group;
use Group_User;
use GlpiPlugin\Grcmanager\Services\Competence\DefaultCompetences;
use GlpiPlugin\Grcmanager\Services\People\IsmsRoleRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Session;
use User;

/**
 * Issue #1054 : rôles du SMSI (mesure A.5.2), RSSI et DPO. Pour chacun, un groupe GLPI (titulaires
 * et suppléants : droits, notifications) et une adresse e-mail générique, stable quand la personne
 * change (documents publiés, destinataire de notification). Le groupe RSSI reste celui des audits
 * internes (AuditTeam::CISO_GROUP_KEY, renseigné aussi par Configuration GLPI Auto) : un seul
 * réglage, lu partout. Remplace l'ancien champ texte « DPO » (issue #375), repris par la migration.
 */
final class IsmsRoles
{
    public const ROLE_CISO = 'ciso';
    public const ROLE_DPO = 'dpo';
    /** Issue #1565 : responsable du système de management (ISO 9001, 14001, 45001, TAPA). */
    public const ROLE_MANAGER = 'system_manager';

    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const CISO_EMAIL_KEY = 'ciso_email';
    public const DPO_GROUP_KEY = 'dpo_groups_id';
    public const DPO_EMAIL_KEY = 'dpo_email';
    public const MANAGER_GROUP_KEY = 'system_manager_groups_id';
    public const MANAGER_EMAIL_KEY = 'system_manager_email';
    /** Reste de l'ancien champ texte qui n'était pas une adresse : affiché « à reprendre ». */
    public const DPO_NOTE_KEY = 'dpo_contact_note';
    /** Ancien champ texte du DPO (issue #375), supprimé une fois repris. */
    public const LEGACY_DPO_KEY = 'gdpr_dpo_contact';

    /**
     * Cibles de notification communes, hors de la plage du cœur (sinon GLPI n'appelle jamais
     * addSpecificTargets()) ; voir Services\Notification\IsmsRoleTargets.
     */
    public const TARGET_CISO_EMAIL = 1890;
    public const TARGET_DPO_GROUP = 1891;
    public const TARGET_DPO_EMAIL = 1892;

    /**
     * Rôles proposés, selon les normes actives (issue #1565) : RSSI avec ISO 27001, DPO avec le
     * RGPD, responsable du système de management avec ISO 9001, 14001, 45001 ou TAPA. Un rôle non
     * proposé garde son groupe et son adresse.
     *
     * Issue #1567, lot 4 : sans ISO 27001, le groupe RSSI (« groupe d'accès à tous les audits ») ne
     * figure pas ici : il se choisit dans le bloc Audits internes (issue #1671, AuditTeamBlock).
     *
     * @return array<string, string> rôle => libellé
     */
    public static function getRoles(): array
    {
        $active = ActiveStandards::all();

        return array_filter(
            [
                self::ROLE_CISO    => CisoGroupWording::roleLabel(),
                self::ROLE_DPO     => __('Data protection officer (DPO)', 'grcmanager'),
                self::ROLE_MANAGER => __('Management system manager', 'grcmanager'),
            ],
            static fn (string $role): bool => DefaultCompetences::offered($role, $active),
            ARRAY_FILTER_USE_KEY
        );
    }

    public static function groupId(string $role): int
    {
        if ($role === self::ROLE_CISO) {
            return AuditTeam::getCisoGroupId();
        }
        $key = $role === self::ROLE_MANAGER ? self::MANAGER_GROUP_KEY : self::DPO_GROUP_KEY;

        return (int) (self::values()[$key] ?? 0);
    }

    public static function email(string $role): string
    {
        return (string) (self::values()[self::emailKey($role)] ?? '');
    }

    private static function emailKey(string $role): string
    {
        return [
            self::ROLE_CISO    => self::CISO_EMAIL_KEY,
            self::ROLE_MANAGER => self::MANAGER_EMAIL_KEY,
        ][$role] ?? self::DPO_EMAIL_KEY;
    }

    public static function dpoNote(): string
    {
        return (string) (self::values()[self::DPO_NOTE_KEY] ?? '');
    }

    /**
     * Enregistrement du bloc « Rôles du SMSI ». Une adresse au format invalide est refusée (le
     * réglage précédent est gardé) et son rôle renvoyé dans « invalid ».
     *
     * @param array<string, mixed> $post
     * @return array{changes: array<string, bool>, invalid: list<string>}
     */
    public static function save(array $post): array
    {
        $changes = [];
        $invalid = [];
        $values = [];
        $roles = self::getRoles();

        // Issue #1565 : seuls les rôles proposés sont enregistrés ; les autres gardent leur réglage.
        foreach (array_keys($roles) as $role) {
            $field = $role . '_groups_id';
            // Issue #1567, lot 4 : un champ absent du formulaire ne change rien (rôle ajouté au bloc).
            if (!array_key_exists($field, $post)) {
                continue;
            }
            $group = max(0, (int) $post[$field]);
            if ($group === self::groupId($role)) {
                continue;
            }
            $changes[$field] = true;
            if ($role === self::ROLE_CISO) {
                AuditTeam::setCisoGroupId($group);
            } else {
                $values[$field] = $group;
            }
        }
        foreach (array_keys($roles) as $role) {
            $key = self::emailKey($role);
            if (!array_key_exists($key, $post)) {
                continue;
            }
            $email = IsmsRoleRules::normalizeEmail($post[$key]);
            if ($email === null) {
                $invalid[] = $roles[$role];
                continue;
            }
            if ($email !== self::email($role)) {
                $values[$key] = $email;
                $changes[$key] = true;
            }
        }
        if (isset($roles[self::ROLE_DPO]) && !empty($post['clear_dpo_note']) && self::dpoNote() !== '') {
            $values[self::DPO_NOTE_KEY] = '';
            $changes[self::DPO_NOTE_KEY] = true;
        }
        if ($values !== []) {
            Config::setConfigurationValues(self::CONFIG_CONTEXT, $values);
        }

        return ['changes' => $changes, 'invalid' => $invalid];
    }

    /** Issue #2026 : la personne est-elle membre du groupe de ce rôle ? */
    public static function isMember(string $role, int $usersId): bool
    {
        $groupsId = self::groupId($role);

        return $groupsId > 0 && $usersId > 0
            && countElementsInTable(Group_User::getTable(), ['groups_id' => $groupsId, 'users_id' => $usersId]) > 0;
    }

    /**
     * Membres actifs du groupe (titulaires et suppléants), par nom.
     *
     * @return list<string>
     */
    public static function members(int $groupsId): array
    {
        global $DB;

        if ($groupsId <= 0) {
            return [];
        }
        $names = [];
        foreach (
            $DB->request([
                'SELECT'     => [User::getTable() . '.id'],
                'FROM'       => Group_User::getTable(),
                'INNER JOIN' => [
                    User::getTable() => ['ON' => [Group_User::getTable() => 'users_id', User::getTable() => 'id']],
                ],
                'WHERE'      => [
                    Group_User::getTable() . '.groups_id' => $groupsId,
                    User::getTable() . '.is_active'       => 1,
                    User::getTable() . '.is_deleted'      => 0,
                ],
            ]) as $row
        ) {
            $names[] = (string) getUserName((int) $row['id']);
        }
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    /**
     * Responsabilités affichées (matrice des responsabilités et son PDF) : un élément par rôle.
     *
     * @return list<array{key: string, label: string, group_id: int, group_name: string, group_url: string,
     *     members: list<string>, email: string, note: string}>
     */
    public static function summary(): array
    {
        $canViewGroups = (bool) Group::canView();
        $rows = [];
        foreach (self::getRoles() as $role => $label) {
            $groupsId = self::groupId($role);
            // Groupe supprimé de GLPI : le rôle est à redéfinir, pas de lien vide.
            if ($groupsId > 0 && !(new Group())->getFromDB($groupsId)) {
                $groupsId = 0;
            }
            $groupName = $groupsId > 0 ? (string) Dropdown::getDropdownName(Group::getTable(), $groupsId) : '';
            $rows[] = [
                'key'        => $role,
                'label'      => $label,
                'group_id'   => $groupsId,
                'group_name' => $groupName,
                'group_url'  => $groupsId > 0 && $canViewGroups ? Group::getFormURLWithID($groupsId) : '',
                'members'    => self::members($groupsId),
                'email'      => self::email($role),
                'note'       => $role === self::ROLE_DPO ? self::dpoNote() : '',
            ];
        }

        return $rows;
    }

    /**
     * Contact du DPO sur les registres (article 30, violations) : groupe, membres et adresse
     * générique ; l'ancienne note tant qu'aucun des deux n'est choisi.
     */
    public static function dpoContactText(): string
    {
        // Issue #2058 : DPO de l'entité active, s'il diffère de celui de l'installation.
        $dpo = StandardManagers::contact(StandardRules::GDPR, EntityPerimeter::activeEntity());
        $groupsId = $dpo['group_id'];

        return IsmsRoleRules::contactText(
            $groupsId > 0 ? (string) Dropdown::getDropdownName(Group::getTable(), $groupsId) : '',
            self::members($groupsId),
            $dpo['email'],
            self::dpoNote()
        );
    }

    /**
     * Migration (rejouable) : l'ancien champ texte du DPO est repris puis supprimé. Une adresse
     * trouvée devient l'adresse générique (si aucune n'est encore saisie), le reste la note « à
     * reprendre ». Une adresse qui ne peut pas être reprise reste dans la note : rien n'est perdu.
     */
    public static function migrateLegacyDpoContact(): bool
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::LEGACY_DPO_KEY]);
        if (!array_key_exists(self::LEGACY_DPO_KEY, $values)) {
            return false;
        }
        $legacy = (string) $values[self::LEGACY_DPO_KEY];
        $split = IsmsRoleRules::splitLegacyContact($legacy);
        $new = [];
        $note = $split['note'];
        if ($split['email'] !== '') {
            if (self::email(self::ROLE_DPO) === '') {
                $new[self::DPO_EMAIL_KEY] = $split['email'];
            } else {
                $note = trim($note . ' ' . $split['email']);
            }
        }
        if ($note !== '') {
            $previous = self::dpoNote();
            $new[self::DPO_NOTE_KEY] = mb_substr(
                $previous === '' ? $note : $previous . ' ' . $note,
                0,
                IsmsRoleRules::NOTE_MAX_LENGTH
            );
        }
        if ($new !== []) {
            Config::setConfigurationValues(self::CONFIG_CONTEXT, $new);
        }
        Config::deleteConfigurationValues(self::CONFIG_CONTEXT, [self::LEGACY_DPO_KEY]);

        return true;
    }

    /** Droit de modifier les rôles : celui de la configuration du plugin. */
    public static function canEdit(): bool
    {
        return (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE);
    }

    /** @return array<string, mixed> */
    private static function values(): array
    {
        return Config::getConfigurationValues(
            self::CONFIG_CONTEXT,
            [
                self::CISO_EMAIL_KEY, self::DPO_GROUP_KEY, self::DPO_EMAIL_KEY, self::DPO_NOTE_KEY,
                self::MANAGER_GROUP_KEY, self::MANAGER_EMAIL_KEY,
            ]
        );
    }
}
