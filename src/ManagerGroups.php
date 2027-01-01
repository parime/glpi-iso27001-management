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
use GlpiPlugin\Grcmanager\Compat\ReAuthentication;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Group;
use Session;

/**
 * Issue #2058 : groupes des responsables (rôles communs et normes), créés à la demande. Jamais à
 * l'installation, à la mise à jour ni à l'activation d'une norme.
 *
 * CONTRAT PUBLIC (version self::CONTRACT), commun à GRC Manager et à Configuration GLPI Auto (CGA). Ces
 * membres gardent leur nom, leurs paramètres et leur réponse ; un changement incompatible augmente CONTRACT.
 * ManagerGroupsContractTest les vérifie.
 *
 * - defaultEntity(): int                          entité des groupes créés ;
 * - canCreateIn(int $entity): bool                la session peut-elle y créer un groupe et régler GRC ;
 * - roles(int $entity): array                     rôles attendus d'après les normes actives ;
 * - missing(int $entity): array                   ceux de roles() qui n'ont pas de groupe ;
 * - checkReAuthentication(): void                à appeler avant create() (GLPI 12) ;
 * - create(string $slot, string $name, int $entity, int $acceptedId = 0): array   crée et rattache ;
 * - attach(string $slot, int $groupsId): string   rattache un groupe existant ;
 * - membersUrl(int $groupsId): string             onglet des membres du groupe.
 *
 * Règles, contrôlées ici et non par l'appelant :
 * - droits : réglages de GRC, droit GLPI de créer (create) ou de lire (attach) le groupe, entité accessible à
 *   la session ; sans eux, la réponse est REFUSED et rien n'est écrit ;
 * - un groupe déjà choisi n'est jamais remplacé (FILLED) : rejouer un appel ne change donc rien ;
 * - un groupe du même nom dans l'entité n'est jamais doublé (EXISTS), sauf accord explicite ($acceptedId) :
 *   il est alors repris (USED) ;
 * - le groupe est créé par l'objet Group de GLPI, vide et notifiable ;
 * - le groupe RSSI garde le nom et le réglage de CGA (« RSSI », entité racine, clé ciso_groups_id), pour
 *   qu'un CGA plus ancien, qui le crée seul, n'en fasse pas un second.
 *
 * CAPACITÉ ATTENDUE DE CGA. Actif et compatible, CGA s'occupe des groupes : GRC renvoie vers son assistant et
 * n'affiche pas ses boutons. CGA le déclare par la classe self::CGA_CAPABILITY :
 *     public const MANAGER_GROUPS_CONTRACT = 1;             version de ce contrat qu'il utilise
 *     public static function managerGroupsUrl(): string;    adresse de l'étape, '' sans droit de l'ouvrir
 * CGA absent, inactif, ou sans cette capacité (il ne crée que « RSSI ») : GRC s'en charge.
 */
final class ManagerGroups
{
    /** Version du contrat public ci-dessus. */
    public const CONTRACT = 1;

    /** Classe par laquelle CGA déclare qu'il crée les groupes des responsables. */
    public const CGA_CAPABILITY = 'GlpiPlugin\\Configurationglpiauto\\GrcmanagerManagerGroups';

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

    /** Pour les tests : classe qui tient lieu de self::CGA_CAPABILITY. */
    public static ?string $capabilityClass = null;

    /**
     * CGA s'occupe-t-il des groupes ? null : non, GRC s'en charge ; sinon l'adresse de son étape ('' : la
     * personne n'y a pas accès).
     */
    public static function cgaUrl(): ?string
    {
        $class = self::$capabilityClass ?? self::CGA_CAPABILITY;
        if (
            !NotificationSupport::isCgaActive()
            || !class_exists($class)
            || !defined($class . '::MANAGER_GROUPS_CONTRACT')
            || constant($class . '::MANAGER_GROUPS_CONTRACT') !== self::CONTRACT
            || !is_callable([$class, 'managerGroupsUrl'])
        ) {
            return null;
        }

        return (string) $class::managerGroupsUrl();
    }

    /**
     * Rôles attendus d'après les normes actives : rôles communs (« role:ciso », « role:dpo »,
     * « role:system_manager »), puis normes qui ont leur propre réglage (« standard:iso9001 »...).
     *
     * - label : nom du rôle ; name : nom de groupe proposé, dans la langue de la session ;
     * - group_id : groupe déjà choisi, 0 sinon ;
     * - existing_id, existing_name : groupe du même nom dans l'entité, lisible par la session (0 et '' sinon) ;
     * - covered : sans groupe propre, mais quelqu'un répond déjà du rôle ; un groupe est alors facultatif.
     *
     * @return array<string, array{slot: string, label: string, name: string, group_id: int,
     *     existing_id: int, existing_name: string, covered: bool}> place => rôle
     */
    public static function roles(int $entity): array
    {
        $rows = StandardManagers::configData()['rows'];
        $withoutOwn = array_filter($rows, static fn (array $row): bool => !self::isGroup((int) $row['groups_id']));
        $roles = [];
        foreach (IsmsRoles::getRoles() as $role => $label) {
            // Chaque norme a son responsable : le responsable commun n'est plus nécessaire.
            $covered = $role === IsmsRoles::ROLE_MANAGER && $rows !== [] && $withoutOwn === [];
            $roles[self::ROLE . $role] = self::role(
                self::ROLE . $role,
                $label,
                self::names($role),
                IsmsRoles::groupId($role),
                $entity,
                $covered
            );
        }
        foreach ($rows as $row) {
            $slot = self::STANDARD . $row['key'];
            $roles[$slot] = self::role(
                $slot,
                (string) $row['label'],
                self::names($row['key']),
                (int) $row['groups_id'],
                $entity,
                $row['common_group'] !== ''
            );
        }

        return $roles;
    }

    /**
     * Rôles de roles() sans groupe choisi.
     *
     * @return array<string, array{slot: string, label: string, name: string, group_id: int,
     *     existing_id: int, existing_name: string, covered: bool}> place => rôle
     */
    public static function missing(int $entity): array
    {
        return array_filter(self::roles($entity), static fn (array $role): bool => $role['group_id'] === 0);
    }

    /**
     * @param list<string> $names noms cherchés ; le premier est proposé
     * @return array{slot: string, label: string, name: string, group_id: int, existing_id: int,
     *     existing_name: string, covered: bool}
     */
    private static function role(
        string $slot,
        string $label,
        array $names,
        int $chosen,
        int $entity,
        bool $covered
    ): array {
        $role = [
            'slot' => $slot, 'label' => $label, 'name' => $names[0],
            'group_id' => self::isGroup($chosen) ? $chosen : 0,
            'existing_id' => 0, 'existing_name' => '', 'covered' => false,
        ];
        if ($role['group_id'] > 0) {
            return $role;
        }
        $role['covered'] = $covered;
        foreach ($names as $name) {
            $id = self::findByName($name, $entity);
            if ($id > 0 && ReAuthentication::allows(new Group(), $id, READ)) {
                $role['existing_id'] = $id;
                $role['existing_name'] = $name;
                break;
            }
        }

        return $role;
    }

    /** @return list<string> noms du groupe d'un rôle ou d'une norme, le nom proposé en premier */
    private static function names(string $key): array
    {
        $ciso = __('CISO', 'grcmanager');

        return match ($key) {
            IsmsRoles::ROLE_CISO    => array_values(array_unique(
                NotificationSupport::isCgaActive() ? [self::CGA_CISO_GROUP] : [$ciso, self::CGA_CISO_GROUP]
            )),
            IsmsRoles::ROLE_DPO     => [__('DPO', 'grcmanager')],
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

    /**
     * À appeler avant create(), au début de la requête : GLPI 12 fait ressaisir le mot de passe avant la
     * création d'un groupe, puis rejoue la requête. Sans cela, create() répond REFUSED. Sans effet en GLPI 11.
     */
    public static function checkReAuthentication(): void
    {
        ReAuthentication::check(Group::class);
    }

    /** Droit GLPI de créer un groupe dans l'entité, et droit de régler le plugin. */
    public static function canCreateIn(int $entity): bool
    {
        $input = ['name' => '', 'entities_id' => $entity, 'is_recursive' => 1];

        return IsmsRoles::canEdit() && Session::haveAccessToEntity($entity)
            && ReAuthentication::allows(new Group(), -1, CREATE, $input);
    }

    /**
     * Crée le groupe d'un rôle qui n'en a pas et le rattache. Un groupe du même nom n'est repris que si c'est
     * celui que la personne a accepté ($acceptedId, l'existing_id de roles()).
     *
     * @return array{result: string, id: int, name: string} result : CREATED, USED, EXISTS, FILLED, NO_NAME ou
     *     REFUSED ; id : groupe créé, repris ou déjà présent, 0 sinon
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

            return $answer(self::attach($slot, $existing), $existing);
        }
        // GLPI 12 : mot de passe à ressaisir avant de créer un groupe (checkReAuthentication()).
        if (!self::canCreateIn($entity) || ReAuthentication::isNeeded(Group::class)) {
            return $answer(self::REFUSED);
        }
        $id = (int) (new Group())->add([
            'name' => $name, 'entities_id' => $entity, 'is_recursive' => 1, 'is_notify' => 1,
        ]);

        return $answer($id > 0 && self::attach($slot, $id) === self::USED ? self::CREATED : self::REFUSED, $id);
    }

    /**
     * Rattache un groupe existant à un rôle qui n'en a pas.
     *
     * @return string USED, FILLED (rôle déjà pourvu ou non attendu) ou REFUSED
     */
    public static function attach(string $slot, int $groupsId): string
    {
        if (!isset(self::missing(self::defaultEntity())[$slot])) {
            return self::FILLED;
        }
        if (
            !IsmsRoles::canEdit() || !self::isGroup($groupsId)
            || !ReAuthentication::allows(new Group(), $groupsId, READ)
        ) {
            return self::REFUSED;
        }
        if (str_starts_with($slot, self::STANDARD)) {
            $key = StandardManagers::groupKey(substr($slot, strlen(self::STANDARD)));
            Config::setConfigurationValues(IsmsRoles::CONFIG_CONTEXT, [$key => (string) $groupsId]);

            return self::USED;
        }
        IsmsRoles::save([substr($slot, strlen(self::ROLE)) . '_groups_id' => $groupsId]);

        return self::USED;
    }

    /**
     * Données du bloc de réglage.
     *
     * @return array{missing: array<string, array<string, mixed>>, entity_id: int, entity: string,
     *     can_create: bool, cga_url: string|null}
     */
    public static function configData(): array
    {
        $entity = self::defaultEntity();

        return [
            'missing'    => self::missing($entity),
            'entity_id'  => $entity,
            'entity'     => (string) Dropdown::getDropdownName(Entity::getTable(), $entity),
            'can_create' => self::canCreateIn($entity),
            'cga_url'    => self::cgaUrl(),
        ];
    }

    /** Onglet des membres d'un groupe, '' sans droit de le lire. */
    public static function membersUrl(int $groupsId): string
    {
        return $groupsId > 0 && ReAuthentication::allows(new Group(), $groupsId, READ)
            ? Group::getFormURLWithID($groupsId) . '&forcetab=' . rawurlencode('Group_User$1')
            : '';
    }
}
