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
use Config;
use Dropdown;
use Entity;
use GlpiPlugin\Grcmanager\Compat\ReAuthentication;
use GlpiPlugin\Grcmanager\Config\Block\IsmsRolesBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\StandardManagersTables;
use GlpiPlugin\Grcmanager\Services\People\IsmsRoleRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Group;
use Group_User;
use Session;

/**
 * Issue #2058 : responsable de chaque norme, un groupe GLPI et une adresse e-mail générique. La qualité,
 * l'environnement, la sûreté TAPA, le DPO et le RSSI sont rarement les mêmes personnes.
 *
 * Le groupe et l'adresse se cherchent séparément, dans cet ordre, et le premier renseigné l'emporte :
 * 1. l'exception de l'entité, puis de ses entités parentes (table StandardManagersTables) ;
 * 2. le responsable par défaut de la norme (réglage du plugin) ;
 * 3. le rôle commun (IsmsRoles) : RSSI pour ISO 27001, DPO pour le RGPD, responsable du système de
 *    management pour les autres. Sans choix, rien ne change donc.
 * ISO 27001 et le RGPD n'ont pas de réglage propre en 2 : leur rôle en tient lieu.
 *
 * Un groupe supprimé de GLPI ou une adresse invalide compte comme non renseigné.
 */
final class StandardManagers
{
    public const TABLE = StandardManagersTables::TABLE;
    public const CONFIG_CONTEXT = IsmsRoles::CONFIG_CONTEXT;

    /**
     * Destinataires des notifications, hors de la plage du cœur (sinon GLPI n'appelle jamais
     * addSpecificTargets()) ; voir Services\Notification\StandardManagerTargets.
     */
    public const TARGET_GROUP = 2058;
    public const TARGET_EMAIL = 2059;

    /** Type de destinataire d'une adresse générique, inconnu de GLPI (NotificationTarget::GLPI_USER...). */
    public const GENERIC_USERTYPE = 2058;

    /** Origine d'une valeur : exception d'une entité, réglage de la norme, rôle commun. */
    public const FROM_ENTITY = 'entity';
    public const FROM_STANDARD = 'standard';
    public const FROM_ROLE = 'role';

    /** Objets qui relèvent du SMSI sans rattachement propre. */
    private const ISMS_ITEMTYPES = [Control::class, Evidence::class, IsmsChange::class, ReadinessAlert::class];

    /** Lois : pas de système de management, donc hors du calcul d'une fiche sans rattachement. */
    private const LAWS = [StandardRules::GDPR, StandardRules::SAPIN2];

    /** @var array<string, array<int, array{groups_id: int, email: string}>>|null norme => entité => exception */
    private static ?array $exceptions = null;

    // ------------------------------------------------------------------ Réglages.

    public static function groupKey(string $standard): string
    {
        return 'standard_manager_' . $standard . '_groups_id';
    }

    public static function emailKey(string $standard): string
    {
        return 'standard_manager_' . $standard . '_email';
    }

    /** Rôle commun qui répond de la norme sans autre choix. */
    public static function roleOf(string $standard): string
    {
        return match ($standard) {
            StandardRules::ISO27001 => IsmsRoles::ROLE_CISO,
            StandardRules::GDPR     => IsmsRoles::ROLE_DPO,
            default                 => IsmsRoles::ROLE_MANAGER,
        };
    }

    /**
     * Normes qui ont un réglage par défaut propre (toutes sauf ISO 27001 et le RGPD, réglées par leur rôle).
     *
     * @return list<string>
     */
    public static function configurable(): array
    {
        return array_values(array_filter(
            StandardRules::KNOWN,
            static fn (string $standard): bool => self::roleOf($standard) === IsmsRoles::ROLE_MANAGER
        ));
    }

    /** Crée vides les réglages absents (installation et mise à jour, rejouable). */
    public static function createMissingSettings(): void
    {
        $defaults = [];
        foreach (self::configurable() as $standard) {
            $defaults[self::groupKey($standard)] = '0';
            $defaults[self::emailKey($standard)] = '';
        }
        $known = Config::getConfigurationValues(self::CONFIG_CONTEXT, array_keys($defaults));
        $missing = array_diff_key($defaults, $known);
        if ($missing !== []) {
            Config::setConfigurationValues(self::CONFIG_CONTEXT, $missing);
        }
    }

    /**
     * Réglage par défaut de chaque norme, tel qu'il est enregistré.
     *
     * @return array<string, array{groups_id: int, email: string}>
     */
    private static function defaults(): array
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT);
        $rows = [];
        foreach (self::configurable() as $standard) {
            $rows[$standard] = [
                'groups_id' => max(0, (int) ($values[self::groupKey($standard)] ?? 0)),
                'email'     => (string) ($values[self::emailKey($standard)] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * Enregistre le responsable par défaut des normes présentes dans le formulaire. Une adresse invalide ou
     * un groupe illisible est refusé, la valeur en place est gardée.
     *
     * @return array{changes: array<string, bool>, invalid: list<string>} normes refusées : leur libellé
     */
    public static function saveDefaults(mixed $submitted): array
    {
        $result = ['changes' => [], 'invalid' => []];
        if (!is_array($submitted)) {
            return $result;
        }
        $current = self::defaults();
        $values = [];
        foreach ($current as $standard => $before) {
            $row = $submitted[$standard] ?? null;
            if (!is_array($row) || !ActiveStandards::isActive($standard)) {
                continue;
            }
            $read = self::readRow($row, $before);
            if ($read === null) {
                $result['invalid'][] = ActiveStandards::label($standard);
                continue;
            }
            if ($read['groups_id'] !== $before['groups_id']) {
                $values[self::groupKey($standard)] = (string) $read['groups_id'];
            }
            if ($read['email'] !== $before['email']) {
                $values[self::emailKey($standard)] = $read['email'];
            }
        }
        if ($values !== []) {
            Config::setConfigurationValues(self::CONFIG_CONTEXT, $values);
            $result['changes'] = array_fill_keys(array_keys($values), true);
        }

        return $result;
    }

    /**
     * Groupe et adresse saisis, ou null si l'un des deux est refusé. Un champ absent garde sa valeur.
     *
     * @param array<mixed> $row
     * @param array{groups_id: int, email: string} $before
     * @return array{groups_id: int, email: string}|null
     */
    private static function readRow(array $row, array $before): ?array
    {
        $group = array_key_exists('groups_id', $row) ? max(0, (int) $row['groups_id']) : $before['groups_id'];
        $email = array_key_exists('email', $row)
            ? IsmsRoleRules::normalizeEmail($row['email'])
            : $before['email'];
        if (
            $email === null
            || ($group > 0 && $group !== $before['groups_id'] && !ReAuthentication::allows(new Group(), $group, READ))
        ) {
            return null;
        }

        return ['groups_id' => $group, 'email' => $email];
    }

    // ------------------------------------------------------------------ Exceptions par entité.

    /**
     * Enregistre le responsable d'une norme pour une entité et ses sous-entités. Groupe et adresse vides :
     * l'exception est retirée.
     *
     * @param array<mixed> $row groups_id, email
     * @return string '' si c'est enregistré, sinon « entity », « standard » ou « value »
     */
    public static function saveException(int $entity, string $standard, array $row): string
    {
        global $DB;

        // L'entité racine a les réglages par défaut : une exception y ferait double emploi.
        if ($entity <= 0 || !(new Entity())->getFromDB($entity) || !Session::haveAccessToEntity($entity)) {
            return 'entity';
        }
        if (!ActiveStandards::isActive($standard)) {
            return 'standard';
        }
        $before = self::exceptions()[$standard][$entity] ?? ['groups_id' => 0, 'email' => ''];
        $read = self::readRow($row, $before);
        if ($read === null) {
            return 'value';
        }
        $key = ['entities_id' => $entity, 'standard' => $standard];
        if ($read === ['groups_id' => 0, 'email' => '']) {
            $DB->delete(self::TABLE, $key);
        } else {
            $DB->updateOrInsert(self::TABLE, $read, $key);
        }
        self::reset();

        return '';
    }

    /** Retire l'exception d'une entité accessible : elle suit de nouveau son entité parente. */
    public static function deleteException(int $entity, string $standard): bool
    {
        global $DB;

        if (!Session::haveAccessToEntity($entity) || !isset(self::exceptions()[$standard][$entity])) {
            return false;
        }
        $DB->delete(self::TABLE, ['entities_id' => $entity, 'standard' => $standard]);
        self::reset();

        return true;
    }

    /** Une entité supprimée emporte ses exceptions. */
    public static function forgetEntity(int $entity): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['entities_id' => $entity]);
        self::reset();
    }

    /** @return array<string, array<int, array{groups_id: int, email: string}>> */
    private static function exceptions(): array
    {
        global $DB;

        if (self::$exceptions === null) {
            self::$exceptions = [];
            foreach ($DB->request(['FROM' => self::TABLE, 'ORDER' => ['standard', 'entities_id']]) as $row) {
                self::$exceptions[(string) $row['standard']][(int) $row['entities_id']] = [
                    'groups_id' => (int) $row['groups_id'],
                    'email'     => (string) $row['email'],
                ];
            }
        }

        return self::$exceptions;
    }

    /** Vide le cache (après un enregistrement, et dans les tests). */
    public static function reset(): void
    {
        self::$exceptions = null;
    }

    /**
     * Entité, puis ses entités parentes jusqu'à la racine.
     *
     * @return list<int>
     */
    private static function entityChain(int $entity): array
    {
        $chain = [];
        $item = new Entity();
        while (!in_array($entity, $chain, true) && $item->getFromDB($entity)) {
            $chain[] = $entity;
            if ($entity === 0) {
                break;
            }
            $entity = (int) $item->fields['entities_id'];
        }

        return $chain;
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Responsable de la norme dans l'entité, avec l'origine du groupe et de l'adresse ('' : aucun).
     *
     * @return array{standard: string, group_id: int, email: string, group_from: string, email_from: string,
     *     group_entity: int, email_entity: int}
     */
    public static function contact(string $standard, int $entity = 0): array
    {
        $sources = [];
        $exceptions = self::exceptions()[$standard] ?? [];
        foreach ($exceptions === [] ? [] : self::entityChain($entity) as $id) {
            if (isset($exceptions[$id])) {
                $sources[] = [self::FROM_ENTITY, $id, $exceptions[$id]];
            }
        }
        $default = self::defaults()[$standard] ?? null;
        if ($default !== null) {
            $sources[] = [self::FROM_STANDARD, 0, $default];
        }
        $role = self::roleOf($standard);
        $sources[] = [self::FROM_ROLE, 0, [
            'groups_id' => IsmsRoles::groupId($role), 'email' => IsmsRoles::email($role),
        ]];

        $found = [
            'standard' => $standard, 'group_id' => 0, 'email' => '', 'group_from' => '', 'email_from' => '',
            'group_entity' => 0, 'email_entity' => 0,
        ];
        foreach ($sources as [$from, $id, $values]) {
            if ($found['group_id'] === 0 && $values['groups_id'] > 0 && self::groupExists($values['groups_id'])) {
                $found['group_id'] = $values['groups_id'];
                $found['group_from'] = $from;
                $found['group_entity'] = $id;
            }
            $email = (string) IsmsRoleRules::normalizeEmail($values['email']);
            if ($found['email'] === '' && $email !== '') {
                $found['email'] = $email;
                $found['email_from'] = $from;
                $found['email_entity'] = $id;
            }
        }

        return $found;
    }

    private static function groupExists(int $groupsId): bool
    {
        return countElementsInTable(Group::getTable(), ['id' => $groupsId]) > 0;
    }

    /**
     * Responsables affichés (page de la norme, matrice des responsabilités et son PDF), dans l'ordre des
     * normes. Seules les normes actives sont gardées.
     *
     * @param list<string> $standards
     * @return list<array{standard: string, label: string, icon: string, group_id: int, group_name: string,
     *     group_url: string, members: list<string>, email: string, entity: string}>
     */
    public static function summary(array $standards, int $entity): array
    {
        $canViewGroups = (bool) Group::canView();
        $rows = [];
        foreach (ActiveStandards::describe() as $described) {
            if (!$described['active'] || !in_array($described['key'], $standards, true)) {
                continue;
            }
            $contact = self::contact($described['key'], $entity);
            $groupsId = $contact['group_id'];
            $own = $contact['group_from'] === self::FROM_ENTITY ? $contact['group_entity'] : $contact['email_entity'];
            $rows[] = [
                'standard'   => $described['key'],
                'label'      => $described['label'],
                'icon'       => $described['icon'],
                'group_id'   => $groupsId,
                'group_name' => $groupsId > 0
                    ? (string) Dropdown::getDropdownName(Group::getTable(), $groupsId)
                    : '',
                'group_url'  => $groupsId > 0 && $canViewGroups ? Group::getFormURLWithID($groupsId) : '',
                'members'    => IsmsRoles::members($groupsId),
                'email'      => $contact['email'],
                // Entité dont vient l'exception, '' pour le réglage commun à toute l'installation.
                'entity'     => $own > 0 ? (string) Dropdown::getDropdownName(Entity::getTable(), $own) : '',
            ];
        }

        return $rows;
    }

    /**
     * Données de _standard_contacts.html.twig pour l'entité active : normes actives auxquelles le profil a
     * accès, et lien vers le réglage pour qui peut le modifier.
     *
     * @param list<string> $standards
     * @return array{rows: list<array<string, mixed>>, config_url: string}
     */
    public static function contactsData(array $standards): array
    {
        return [
            'rows'       => self::summary(
                array_values(array_filter($standards, StandardRights::has(...))),
                EntityPerimeter::activeEntity()
            ),
            'config_url' => IsmsRoles::canEdit() ? ConfigTabs::anchorUrl(IsmsRolesBlock::ANCHOR) : '',
        ];
    }

    /**
     * Lignes de la matrice des responsabilités : normes dont le responsable n'est pas déjà dans les rôles
     * communs affichés au-dessus.
     *
     * @return list<array<string, mixed>>
     */
    public static function matrixRows(): array
    {
        return array_values(array_filter(
            self::contactsData(StandardRules::KNOWN)['rows'],
            static function (array $row): bool {
                $role = self::roleOf($row['standard']);

                return ($row['group_id'] > 0 || $row['email'] !== '')
                    && ($row['group_id'] !== IsmsRoles::groupId($role) || $row['email'] !== IsmsRoles::email($role));
            }
        ));
    }

    /**
     * Données du bloc de réglage (Config\Block\IsmsRolesBlock).
     *
     * @return array{rows: list<array<string, mixed>>, multi: bool, exceptions: list<array<string, mixed>>,
     *     standards: array<string, string>, addresses: array<string, string>}
     */
    public static function configData(): array
    {
        $defaults = self::defaults();
        $common = IsmsRoles::groupId(IsmsRoles::ROLE_MANAGER);
        $commonName = $common > 0 && self::groupExists($common)
            ? (string) Dropdown::getDropdownName(Group::getTable(), $common)
            : '';
        $commonEmail = IsmsRoles::email(IsmsRoles::ROLE_MANAGER);
        $rows = $exceptions = $standards = $addresses = [];
        foreach (ActiveStandards::describe() as $described) {
            $standard = $described['key'];
            if (!$described['active']) {
                continue;
            }
            $standards[$standard] = $described['label'];
            if (isset($defaults[$standard])) {
                $rows[] = $described + $defaults[$standard] + [
                    'common_group' => $commonName, 'common_email' => $commonEmail,
                ];
            }
            $email = self::contact($standard)['email'];
            if ($email !== '') {
                $addresses[$standard . ':0'] = sprintf(__('%1$s: %2$s'), $described['label'], $email);
            }
            foreach (self::exceptions()[$standard] ?? [] as $entity => $row) {
                if (!Session::haveAccessToEntity($entity)) {
                    continue;
                }
                $name = (string) Dropdown::getDropdownName(Entity::getTable(), $entity);
                $exceptions[] = [
                    'standard'   => $standard,
                    'label'      => $described['label'],
                    'entity_id'  => $entity,
                    'entity'     => $name,
                    'group_name' => $row['groups_id'] > 0 && self::groupExists($row['groups_id'])
                        ? (string) Dropdown::getDropdownName(Group::getTable(), $row['groups_id'])
                        : '',
                    'email'      => $row['email'],
                ];
                if ($row['email'] !== '') {
                    $addresses[$standard . ':' . $entity] = sprintf(
                        __('%1$s: %2$s'),
                        $described['label'] . ' (' . $name . ')',
                        $row['email']
                    );
                }
            }
        }
        // Une seule norme sans rôle dédié : le responsable du système de management est déjà le sien.
        $chosen = array_filter($rows, static fn (array $row): bool => $row['groups_id'] > 0 || $row['email'] !== '');
        // (Sapin II seule : ce rôle n'est pas proposé, elle garde son réglage propre.)
        if (count($rows) < 2 && $chosen === [] && isset(IsmsRoles::getRoles()[IsmsRoles::ROLE_MANAGER])) {
            $rows = [];
        }

        return [
            'rows'       => $rows,
            'multi'      => (bool) Session::isMultiEntitiesMode() || $exceptions !== [],
            'exceptions' => $exceptions,
            'standards'  => $standards,
            'addresses'  => $addresses,
        ];
    }

    // ------------------------------------------------------------------ Notifications.

    /**
     * Fiche dont les normes et les droits comptent : l'audit d'une demande de preuve, la politique d'une
     * version ; sinon l'objet notifié.
     */
    public static function subject(CommonGLPI $item): ?CommonDBTM
    {
        if (!$item instanceof CommonDBTM) {
            return null;
        }
        $parent = match (true) {
            $item instanceof AuditEvidenceRequest => [new Audit(), 'plugin_grcmanager_audits_id'],
            $item instanceof PolicyVersion        => [new Policy(), 'plugin_grcmanager_policies_id'],
            default                               => null,
        };
        if ($parent === null) {
            return $item;
        }

        return $parent[0]->getFromDB((int) ($item->fields[$parent[1]] ?? 0)) ? $parent[0] : null;
    }

    /**
     * Normes actives de la fiche ; null si elle n'est rattachée à aucune norme (une fiche rattachée aux
     * seules normes inactives donne une liste vide : personne n'est prévenu).
     *
     * @return list<string>|null
     */
    public static function standardsOf(CommonDBTM $item): ?array
    {
        $own = [$item::class, 'activeStandard'];
        $standards = match (true) {
            in_array($item::class, ItemStandard::ITEMTYPES, true)
                => ItemStandard::of($item::class, (int) ($item->fields['id'] ?? 0)),
            $item instanceof PhysicalSecurityAssessment => self::physicalStandards($item),
            in_array($item::class, self::ISMS_ITEMTYPES, true)
                => array_filter([StandardRules::ISO27001], ActiveStandards::isActive(...)),
            is_callable($own) => [(string) $own()],
            default => [],
        };
        if ($standards === []) {
            return null;
        }

        return array_values(array_filter($standards, ActiveStandards::isActive(...)));
    }

    /**
     * Évaluation de sécurité physique : ISO 27001 (mesures A.7), et TAPA si un niveau est visé sur le site.
     *
     * @return list<string>
     */
    private static function physicalStandards(PhysicalSecurityAssessment $assessment): array
    {
        $tapa = PhysicalSecurityTapa::get((int) ($assessment->fields['id'] ?? 0));
        $standards = [StandardRules::ISO27001];
        if (($tapa['level'] ?? '') !== '') {
            $standards[] = StandardRules::TAPA;
        }

        return array_values(array_filter($standards, ActiveStandards::isActive(...)));
    }

    /**
     * Responsables à prévenir pour la fiche, sans doublon. Sans rattachement : le responsable de la seule
     * norme de système de management active, sinon le responsable commun.
     *
     * @return list<array{standard: string, group_id: int, email: string}>
     */
    public static function contactsOf(CommonGLPI $item): array
    {
        $subject = self::subject($item);
        if ($subject === null) {
            return [];
        }
        $entity = max(0, (int) ($subject->fields['entities_id'] ?? 0));
        $standards = self::standardsOf($subject);
        if ($standards === null) {
            $systems = array_values(array_diff(ActiveStandards::all(), self::LAWS));
            if (count($systems) !== 1) {
                return [[
                    'standard' => '',
                    'group_id' => IsmsRoles::groupId(IsmsRoles::ROLE_MANAGER),
                    'email'    => (string) IsmsRoleRules::normalizeEmail(IsmsRoles::email(IsmsRoles::ROLE_MANAGER)),
                ]];
            }
            $standards = $systems;
        }
        $contacts = [];
        foreach ($standards as $standard) {
            $contact = self::contact($standard, $entity);
            $contacts[] = [
                'standard' => $standard, 'group_id' => $contact['group_id'], 'email' => $contact['email'],
            ];
        }

        return $contacts;
    }

    /**
     * Membres des groupes responsables de la fiche qui peuvent la lire : droit de l'écran et accès à la norme
     * sur un même profil valable dans son entité. Sans doublon ; un groupe qui refuse les notifications
     * (« Peut être notifié » à Non) n'en reçoit pas.
     *
     * @return list<int>
     */
    public static function groupRecipients(CommonGLPI $item): array
    {
        $subject = self::subject($item);
        if ($subject === null || !defined($subject::class . '::RIGHTNAME')) {
            return [];
        }
        $users = [];
        foreach (self::contactsOf($item) as $contact) {
            $rights = [(string) constant($subject::class . '::RIGHTNAME') => READ];
            if ($contact['standard'] !== '') {
                $rights[StandardRights::rightOf($contact['standard'])] = READ;
            }
            foreach (self::notifiedMembers($contact['group_id']) as $usersId) {
                if (
                    !isset($users[$usersId]) && NotificationSupport::canReceive(
                        $usersId,
                        (int) ($subject->fields['entities_id'] ?? 0),
                        !empty($subject->fields['is_recursive']),
                        $rights
                    )
                ) {
                    $users[$usersId] = $usersId;
                }
            }
        }

        return array_values($users);
    }

    /** @return list<int> */
    private static function notifiedMembers(int $groupsId): array
    {
        global $DB;

        if ($groupsId <= 0 || countElementsInTable(Group::getTable(), ['id' => $groupsId, 'is_notify' => 1]) === 0) {
            return [];
        }
        $users = [];
        foreach (
            $DB->request([
                'SELECT' => ['users_id'],
                'FROM'   => Group_User::getTable(),
                'WHERE'  => ['groups_id' => $groupsId],
                'ORDER'  => ['users_id'],
            ]) as $row
        ) {
            $users[] = (int) $row['users_id'];
        }

        return $users;
    }

    /**
     * Adresses génériques des responsables de la fiche, sans doublon.
     *
     * @return list<string>
     */
    public static function emailRecipients(CommonGLPI $item): array
    {
        return array_values(array_unique(array_filter(array_column(self::contactsOf($item), 'email'))));
    }
}
