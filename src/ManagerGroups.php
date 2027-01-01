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
use Entity;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Group;
use Session;

/**
 * Issue #2058 : groupes des responsables (rôles communs et normes) créés à la demande depuis le bloc des
 * rôles. Jamais à l'installation, à la mise à jour ni à l'activation d'une norme.
 *
 * - Création par l'objet Group de GLPI, avec le droit GLPI de créer un groupe dans l'entité choisie. Le
 *   groupe est vide et notifiable : ses membres s'ajoutent ensuite dans GLPI.
 * - Un groupe du même nom dans l'entité n'est jamais doublé : il est proposé à la place.
 * - Un groupe déjà choisi n'est jamais remplacé.
 * - Le groupe RSSI garde le nom et le réglage de Configuration GLPI Auto (groupe « RSSI » de l'entité
 *   racine, clé ciso_groups_id), pour que les deux plugins n'en créent qu'un.
 */
final class ManagerGroups
{
    /** Nom du groupe créé par Configuration GLPI Auto (GrcmanagerCisoGroupBuilder::GROUP_NAME). */
    public const CGA_CISO_GROUP = 'RSSI';

    public const CREATED = 'created';
    public const USED = 'used';
    /** Un groupe du même nom existe : à choisir, pas à doubler. */
    public const EXISTS = 'exists';
    /** La place a déjà un groupe, ou n'est pas proposée. */
    public const FILLED = 'filled';
    public const REFUSED = 'refused';
    public const NO_NAME = 'no_name';

    private const ROLE = 'role:';
    private const STANDARD = 'standard:';

    /**
     * Rôles et normes sans groupe choisi, avec le nom proposé et le groupe du même nom s'il existe déjà.
     *
     * @return array<string, array{slot: string, label: string, name: string, existing_id: int,
     *     existing_name: string, covered: bool}> place (« role:dpo », « standard:iso9001 ») => proposition
     */
    public static function missing(int $entity): array
    {
        $slots = [];
        foreach (IsmsRoles::getRoles() as $role => $label) {
            if (!self::isGroup(IsmsRoles::groupId($role))) {
                $slots[self::ROLE . $role] = self::proposal(self::ROLE . $role, $label, self::names($role), $entity);
            }
        }
        foreach (StandardManagers::configData()['rows'] as $row) {
            if (!self::isGroup((int) $row['groups_id'])) {
                $slot = self::STANDARD . $row['key'];
                $slots[$slot] = self::proposal($slot, (string) $row['label'], self::names($row['key']), $entity);
                // Le responsable commun répond déjà de la norme : groupe propre facultatif.
                $slots[$slot]['covered'] = $row['common_group'] !== '';
            }
        }

        return $slots;
    }

    /**
     * @param list<string> $names noms cherchés ; le premier est proposé
     * @return array{slot: string, label: string, name: string, existing_id: int, existing_name: string,
     *     covered: bool}
     */
    private static function proposal(string $slot, string $label, array $names, int $entity): array
    {
        $existing = ['id' => 0, 'name' => ''];
        foreach ($names as $name) {
            $id = self::findByName($name, $entity);
            if ($id > 0 && (new Group())->can($id, READ)) {
                $existing = ['id' => $id, 'name' => $name];
                break;
            }
        }

        return [
            'slot' => $slot, 'label' => $label, 'name' => $names[0], 'existing_id' => $existing['id'],
            'existing_name' => $existing['name'], 'covered' => false,
        ];
    }

    /** @return list<string> noms du groupe d'un rôle ou d'une norme, le nom proposé en premier */
    private static function names(string $key): array
    {
        $ciso = _x('group', 'CISO', 'grcmanager');

        return match ($key) {
            IsmsRoles::ROLE_CISO    => array_values(array_unique(
                NotificationSupport::isCgaActive() ? [self::CGA_CISO_GROUP] : [$ciso, self::CGA_CISO_GROUP]
            )),
            IsmsRoles::ROLE_DPO     => [_x('group', 'DPO', 'grcmanager')],
            IsmsRoles::ROLE_MANAGER => [__('Management system manager', 'grcmanager')],
            StandardRules::ISO9001  => [__('Quality manager', 'grcmanager')],
            StandardRules::ISO14001 => [__('Environment manager', 'grcmanager')],
            StandardRules::ISO50001 => [__('Energy manager', 'grcmanager')],
            StandardRules::ISO45001 => [__('Health and safety manager', 'grcmanager')],
            StandardRules::ISO37301 => [__('Compliance manager', 'grcmanager')],
            StandardRules::ISO37001 => [__('Anti-corruption manager', 'grcmanager')],
            StandardRules::TAPA     => [__('Supply chain security manager', 'grcmanager')],
            StandardRules::SAPIN2   => [__('Sapin II law manager', 'grcmanager')],
            default                 => [ActiveStandards::label($key)],
        };
    }

    private static function isGroup(int $groupsId): bool
    {
        return $groupsId > 0 && countElementsInTable(Group::getTable(), ['id' => $groupsId]) > 0;
    }

    private static function findByName(string $name, int $entity): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => Group::getTable(),
            'WHERE'  => ['name' => $name, 'entities_id' => $entity],
            'ORDER'  => ['id'],
            'LIMIT'  => 1,
        ])->current();

        return (int) ($row['id'] ?? 0);
    }

    /**
     * Entité des groupes créés : la racine si la session y a accès (rôles de toute l'installation, comme
     * Configuration GLPI Auto), sinon l'entité active.
     */
    public static function defaultEntity(): int
    {
        return Session::haveAccessToEntity(0) ? 0 : EntityPerimeter::activeEntity();
    }

    /** Droit GLPI de créer un groupe dans l'entité, et droit de régler le plugin. */
    public static function canCreateIn(int $entity): bool
    {
        $input = ['name' => '', 'entities_id' => $entity, 'is_recursive' => 1];

        return IsmsRoles::canEdit() && Session::haveAccessToEntity($entity) && (new Group())->can(-1, CREATE, $input);
    }

    /**
     * Crée le groupe d'une place vide et le choisit. Un groupe du même nom n'est repris que si c'est celui
     * proposé à l'écran ($acceptedId).
     *
     * @return array{result: string, id: int, name: string}
     */
    public static function create(string $slot, string $name, int $entity, int $acceptedId = 0): array
    {
        $name = mb_substr(trim($name), 0, 255);
        $answer = static fn (string $result, int $id = 0): array => ['result' => $result, 'id' => $id, 'name' => $name];
        if (!isset(self::missing($entity)[$slot])) {
            return $answer(self::FILLED);
        }
        if ($name === '') {
            return $answer(self::NO_NAME);
        }
        $existing = self::findByName($name, $entity);
        if ($existing > 0) {
            if ($existing !== $acceptedId) {
                return $answer(self::EXISTS, $existing);
            }

            return $answer(self::choose($slot, $existing) ? self::USED : self::REFUSED, $existing);
        }
        if (!self::canCreateIn($entity)) {
            return $answer(self::REFUSED);
        }
        $id = (int) (new Group())->add([
            'name' => $name, 'entities_id' => $entity, 'is_recursive' => 1, 'is_notify' => 1,
        ]);

        return $answer($id > 0 && self::choose($slot, $id) ? self::CREATED : self::REFUSED, $id);
    }

    private static function choose(string $slot, int $groupsId): bool
    {
        if (!IsmsRoles::canEdit() || !(new Group())->can($groupsId, READ)) {
            return false;
        }
        if (str_starts_with($slot, self::STANDARD)) {
            $key = StandardManagers::groupKey(substr($slot, strlen(self::STANDARD)));
            Config::setConfigurationValues(IsmsRoles::CONFIG_CONTEXT, [$key => (string) $groupsId]);

            return true;
        }

        return IsmsRoles::save([substr($slot, strlen(self::ROLE)) . '_groups_id' => $groupsId])['changes'] !== [];
    }

    /**
     * Données du bloc de réglage.
     *
     * @return array{missing: array<string, array<string, mixed>>, entity_id: int, entity: string,
     *     can_create: bool}
     */
    public static function configData(): array
    {
        $entity = self::defaultEntity();

        return [
            'missing'    => self::missing($entity),
            'entity_id'  => $entity,
            'entity'     => (string) Dropdown::getDropdownName(Entity::getTable(), $entity),
            'can_create' => self::canCreateIn($entity),
        ];
    }

    /** Onglet des membres d'un groupe, '' sans droit de le lire. */
    public static function membersUrl(int $groupsId): string
    {
        return $groupsId > 0 && (new Group())->can($groupsId, READ)
            ? Group::getFormURLWithID($groupsId) . '&forcetab=' . rawurlencode('Group_User$1')
            : '';
    }
}
