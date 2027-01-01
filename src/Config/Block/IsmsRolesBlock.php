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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\DpoNotifications;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\ManagerGroups;
use GlpiPlugin\Grcmanager\Services\Notification\GenericAddressMessage;
use GlpiPlugin\Grcmanager\StandardManagers;
use Session;

/**
 * Issue #1054 : rôles du SMSI, RSSI et DPO (groupe GLPI et adresse générique de chacun). Remplace
 * le contact du DPO en texte libre (#375) et le choix du groupe RSSI du bloc des audits internes.
 *
 * Issue #2058 : responsable de chaque norme (StandardManagers), exceptions par entité, création des groupes
 * à la demande (ManagerGroups) et essai d'envoi vers une adresse générique.
 */
final class IsmsRolesBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-isms-roles-config';

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 10;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_isms_roles.html.twig';
    }

    public static function anchors(): array
    {
        // Ancien bloc « Délégué à la protection des données » (#375).
        return [self::ANCHOR, 'grc-dpo-config'];
    }

    public static function data(): array
    {
        $summary = array_map(
            static fn (array $role): array => $role + ['members_url' => ManagerGroups::membersUrl($role['group_id'])],
            IsmsRoles::summary()
        );
        $managers = StandardManagers::configData();
        foreach ($managers['rows'] as $index => $row) {
            $groupsId = (int) $row['groups_id'];
            $managers['rows'][$index] += [
                'members'     => count(IsmsRoles::members($groupsId)),
                'members_url' => ManagerGroups::membersUrl($groupsId),
            ];
        }

        return [
            'isms_roles' => $summary,
            // Issue #2026 : notifications existantes sans le groupe DPO.
            'dpo_notifications' => array_values(DpoNotifications::missing()),
            // Issue #2058 : responsable de chaque norme, et groupes à créer à la demande.
            'standard_managers' => $managers,
            'manager_groups'    => ManagerGroups::configData(),
            'mail_active'       => GenericAddressMessage::isMailActive(),
        ];
    }

    public static function handle(): bool
    {
        if (isset($_POST['add_dpo_notifications'])) {
            return self::addDpoNotifications();
        }
        $actions = [
            'update_isms_roles'         => self::saveRoles(...),
            // Le bouton d'une place est dans le formulaire des rôles : la saisie en cours est gardée aussi.
            'create_manager_group'      => static function (): void {
                ManagerGroups::checkReAuthentication();
                self::saveRoles(false);
                $slot = self::posted('create_manager_group');
                self::createGroups([$slot => self::postedList('group_names')[$slot] ?? '']);
            },
            'create_manager_groups'     => static function (): void {
                ManagerGroups::checkReAuthentication();
                $names = self::postedList('group_names');
                $chosen = array_flip(array_filter(self::postedList('slots'), is_string(...)));
                self::createGroups(array_intersect_key($names, $chosen));
            },
            'save_standard_exception'   => self::saveException(...),
            'delete_standard_exception' => static function (): void {
                [$standard, $entity] = self::standardAndEntity(self::posted('delete_standard_exception'));
                if (StandardManagers::deleteException($entity, $standard)) {
                    self::log(['standard_manager_removed' => ['standard' => $standard, 'entity' => $entity]]);
                    Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
                }
            },
            'test_generic_address'      => self::sendTest(...),
        ];
        foreach ($actions as $name => $action) {
            if (isset($_POST[$name])) {
                Session::checkRight(Installer::RIGHT_NAME, UPDATE);
                $action();
                MovedSettings::redirect(self::ANCHOR);

                return true;
            }
        }

        return false;
    }

    private static function posted(string $field): string
    {
        $value = $_POST[$field] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @return array<mixed> */
    private static function postedList(string $field): array
    {
        return is_array($_POST[$field] ?? null) ? $_POST[$field] : [];
    }

    /** @return array{0: string, 1: int} norme et entité d'une valeur « iso9001:3 » */
    private static function standardAndEntity(string $value): array
    {
        $parts = explode(':', $value, 2);

        return [$parts[0], (int) ($parts[1] ?? 0)];
    }

    /** @param array<string, mixed> $changes */
    private static function log(array $changes): void
    {
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
    }

    private static function error(string $message): void
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
    }

    private static function saveRoles(bool $confirm = true): void
    {
        $roles = IsmsRoles::save($_POST);
        $managers = StandardManagers::saveDefaults($_POST['standard_managers'] ?? null);
        $changes = $roles['changes'] + $managers['changes'];
        if ($changes !== []) {
            self::log($changes);
        }
        foreach ($roles['invalid'] as $label) {
            self::error(sprintf(
                __('%s: the generic e-mail address is not valid, it was not saved.', 'grcmanager'),
                $label
            ));
        }
        foreach ($managers['invalid'] as $label) {
            self::error(sprintf(
                __('%s: the group or the generic address is not valid, nothing was saved for it.', 'grcmanager'),
                $label
            ));
        }
        if ($confirm && $roles['invalid'] === [] && $managers['invalid'] === []) {
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        }
    }

    /**
     * Groupes demandés, un par place. Un groupe du même nom est repris seulement s'il était proposé à l'écran.
     *
     * @param array<mixed> $names place => nom
     */
    private static function createGroups(array $names): void
    {
        if (ManagerGroups::cgaUrl() !== null) {
            self::error(__('These groups are created in Configuration GLPI Auto.', 'grcmanager'));

            return;
        }
        $entity = ManagerGroups::defaultEntity();
        $accepted = self::postedList('existing_groups');
        $done = [];
        foreach ($names as $slot => $name) {
            $group = ManagerGroups::create(
                (string) $slot,
                is_string($name) ? $name : '',
                $entity,
                (int) ($accepted[$slot] ?? 0)
            );
            if (in_array($group['result'], [ManagerGroups::CREATED, ManagerGroups::USED], true)) {
                $done[] = $group['name'];
                self::log(['manager_group_' . $group['result'] => ['slot' => $slot, 'group' => $group['id']]]);
                continue;
            }
            self::error(match ($group['result']) {
                ManagerGroups::EXISTS  => sprintf(
                    __('A group named "%s" already exists: choose it in the list. No group was created.', 'grcmanager'),
                    $group['name']
                ),
                ManagerGroups::FILLED  => __('A group is already chosen here: it was not replaced.', 'grcmanager'),
                ManagerGroups::NO_NAME => __('Give the group a name.', 'grcmanager'),
                default                => __(
                    'The group could not be created: you need the GLPI right to create groups in this entity.',
                    'grcmanager'
                ),
            });
        }
        if ($done !== []) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Groups ready: %s. Now add their members: an empty group warns nobody.', 'grcmanager'),
                implode(', ', $done)
            )));
        } elseif ($names === []) {
            self::error(__('Tick at least one group.', 'grcmanager'));
        }
    }

    private static function saveException(): void
    {
        $standard = self::posted('exception_standard');
        $entity = (int) self::posted('exception_entities_id');
        $result = StandardManagers::saveException($entity, $standard, [
            'groups_id' => self::posted('exception_groups_id'), 'email' => self::posted('exception_email'),
        ]);
        if ($result === '') {
            self::log(['standard_manager' => ['standard' => $standard, 'entity' => $entity]]);
            Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));

            return;
        }
        self::error(match ($result) {
            'entity'   => __(
                'Choose an entity other than the root entity: the managers above apply to the root entity.',
                'grcmanager'
            ),
            'standard' => __('Choose an active standard.', 'grcmanager'),
            default    => __('The group or the generic address is not valid. Nothing was changed.', 'grcmanager'),
        });
    }

    /** Essai vers une adresse enregistrée, jamais vers une adresse saisie. */
    private static function sendTest(): void
    {
        [$standard, $entity] = self::standardAndEntity(self::posted('test_address'));
        $email = isset(StandardManagers::configData()['addresses'][$standard . ':' . $entity])
            ? StandardManagers::contact($standard, $entity)['email']
            : '';
        $url = rtrim((string) ($GLOBALS['CFG_GLPI']['url_base'] ?? ''), '/') . '/front/central.php';
        if ($email === '' || !GenericAddressMessage::sendTest($email, $url)) {
            self::error(__(
                'The test message could not be prepared: check the address and the GLPI e-mails.',
                'grcmanager'
            ));

            return;
        }
        self::log(['generic_address_test' => $standard . ':' . $entity]);
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __(
                'Test message for %s added to the GLPI mail queue. It leaves with the next automatic sending.',
                'grcmanager'
            ),
            $email
        )));
    }

    /** Issue #2026 : le groupe DPO rejoint les notifications cochées, et elles seules. */
    private static function addDpoNotifications(): bool
    {
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(\Notification::$rightname, UPDATE);
        $count = DpoNotifications::add(array_map('intval', array_values((array) ($_POST['notifications'] ?? []))));
        Session::addMessageAfterRedirect(htmlescape($count > 0
            ? sprintf(
                _n('DPO group added to %d notification.', 'DPO group added to %d notifications.', $count, 'grcmanager'),
                $count
            )
            : __('No notification was chosen: nothing has changed.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
