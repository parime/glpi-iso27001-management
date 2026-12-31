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

use GlpiPlugin\Grcmanager\Install\AuditManagementTables as Tables;
use Group;
use NotificationEvent;
use Session;

/**
 * Issue #2013 : direction qui reçoit les rapports d'audit interne (ISO 27001, article 9.2.2), choisie
 * dans la configuration du plugin : des groupes, des personnes, ou les deux. Vide à l'installation : le
 * destinataire de la remise se choisit alors comme avant, parmi les utilisateurs de l'entité de l'audit,
 * et la notification n'a aucun destinataire.
 *
 * Ce réglage ne donne aucun droit : une personne de la direction qui ne peut pas lire l'audit ne reçoit
 * pas la notification (NotificationTargetAudit::validateSendTo()).
 */
final class AuditManagement
{
    public const EVENT = 'audit_report_delivered';

    /** @return list<int> */
    public static function ids(string $itemtype): array
    {
        global $DB;

        $ids = [];
        if ($DB->tableExists(Tables::RECIPIENTS)) {
            foreach (
                $DB->request([
                    'FROM'  => Tables::RECIPIENTS,
                    'WHERE' => ['itemtype' => $itemtype],
                    'ORDER' => 'id',
                ]) as $row
            ) {
                $ids[] = (int) $row['items_id'];
            }
        }

        return $ids;
    }

    /**
     * Enregistre la direction. Une personne ou un groupe ajouté doit être visible des entités de la
     * session ; ceux que la session ne voit pas ne peuvent pas être retirés non plus.
     *
     * @param array<mixed> $groupIds
     * @param array<mixed> $userIds
     */
    public static function save(array $groupIds, array $userIds): void
    {
        global $DB;

        foreach (['Group' => $groupIds, 'User' => $userIds] as $itemtype => $wanted) {
            $current = self::ids($itemtype);
            $wanted = array_unique(array_filter(array_map('intval', $wanted), static fn (int $id): bool => $id > 0));
            $visible = static fn (int $id): bool => self::isVisible($itemtype, $id);
            $added = array_filter(array_diff($wanted, $current), $visible);
            $removed = array_filter(array_diff($current, $wanted), $visible);
            foreach ($added as $id) {
                $DB->insert(Tables::RECIPIENTS, ['itemtype' => $itemtype, 'items_id' => $id]);
            }
            if ($removed !== []) {
                $DB->delete(Tables::RECIPIENTS, ['itemtype' => $itemtype, 'items_id' => array_values($removed)]);
            }
        }
    }

    private static function isVisible(string $itemtype, int $id): bool
    {
        if ($itemtype === 'Group') {
            $group = new Group();

            return !$group->getFromDB($id) || Session::haveAccessToEntity(
                (int) $group->fields['entities_id'],
                !empty($group->fields['is_recursive'])
            );
        }

        return countElementsInTable('glpi_users', ['id' => $id]) === 0
            || countElementsInTable(
                'glpi_profiles_users',
                ['users_id' => $id] + getEntitiesRestrictCriteria('glpi_profiles_users', '', '', true)
            ) > 0;
    }

    /**
     * Direction qui a un profil dans l'entité de l'audit : comptes actifs, choisis ou membres d'un groupe
     * choisi.
     *
     * @return array<int, string> compte => nom, par ordre alphabétique
     */
    public static function members(Audit $audit): array
    {
        global $DB;

        $ids = self::ids('User');
        $groups = self::ids('Group');
        if ($groups !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['users_id'],
                    'FROM'   => 'glpi_groups_users',
                    'WHERE'  => ['groups_id' => $groups],
                ]) as $row
            ) {
                $ids[] = (int) $row['users_id'];
            }
        }
        if ($ids === []) {
            return [];
        }
        $members = [];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_users',
                'WHERE'  => ['id' => array_values(array_unique($ids)), 'is_active' => 1, 'is_deleted' => 0],
            ]) as $row
        ) {
            if (EntityPerimeter::userReachesItem((int) $row['id'], $audit)) {
                $members[(int) $row['id']] = (string) getUserName((int) $row['id']);
            }
        }
        asort($members);

        return $members;
    }

    /**
     * Destinataires proposés pour la remise du rapport : la direction choisie, et le destinataire déjà
     * enregistré. Vide : tout utilisateur de l'entité de l'audit.
     *
     * @return array<int, string>
     */
    public static function recipientChoices(Audit $audit): array
    {
        $members = self::members($audit);
        $current = (int) (AuditProgramme::delivery($audit->getID())['users_id_recipient'] ?? 0);
        if ($members !== [] && $current > 0) {
            $members += [$current => (string) getUserName($current)];
        }

        return $members;
    }

    /** Remise enregistrée ou modifiée : notification de GLPI, inactive à l'installation. */
    public static function notifyDelivery(Audit $audit, string $date, int $recipientId): void
    {
        NotificationEvent::raiseEvent(self::EVENT, $audit, ['delivery_date' => $date, 'recipient' => $recipientId]);
    }
}
