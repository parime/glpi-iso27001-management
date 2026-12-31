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

use GlpiPlugin\Grcmanager\Install\Installer;
use Notification;
use NotificationTarget;
use Session;

/**
 * Issue #2026 : groupe DPO proposé comme destinataire des notifications déjà présentes. Une mise à jour ne
 * modifie jamais une notification existante : celles créées avant les rôles du SMSI n'ont pas ce
 * destinataire. L'administrateur l'ajoute ici en un clic, notification par notification ; rien n'est
 * ajouté sans choix, retiré ni activé.
 */
final class DpoNotifications
{
    /** Notifications du plugin qui acceptent le groupe DPO comme destinataire. */
    private const EVENTS = [
        [BreachExposure::class, BreachExposure::NEW_EXPOSURES_EVENT],
        [DataSubjectRequest::class, DataSubjectRequest::NEW_EVENT],
        [DataSubjectRequest::class, DataSubjectRequest::DEADLINE_EVENT],
        [DataBreach::class, DataBreach::NEW_EVENT],
        [DataBreach::class, DataBreach::DEADLINE_EVENT],
    ];

    /** Droit de modifier le plugin, et les notifications de GLPI. */
    public static function canAdd(): bool
    {
        return Session::haveRight(Installer::RIGHT_NAME, UPDATE) && Notification::canUpdate();
    }

    /**
     * Notifications sans le groupe DPO, que la personne peut modifier. Vide tant qu'aucun groupe n'est
     * choisi pour le DPO, ou sans la norme RGPD.
     *
     * @return array<int, array{id: int, name: string, active: bool, url: string}>
     */
    public static function missing(): array
    {
        global $DB;

        if (
            !self::canAdd() || !isset(IsmsRoles::getRoles()[IsmsRoles::ROLE_DPO])
            || IsmsRoles::groupId(IsmsRoles::ROLE_DPO) <= 0
        ) {
            return [];
        }
        $events = [];
        foreach (self::EVENTS as [$itemtype, $event]) {
            $events[] = ['itemtype' => $itemtype, 'event' => $event];
        }
        $rows = [];
        $request = $DB->request([
            'FROM' => Notification::getTable(), 'WHERE' => ['OR' => $events], 'ORDER' => ['name', 'id'],
        ]);
        foreach ($request as $row) {
            $id = (int) $row['id'];
            $target = [
                'notifications_id' => $id,
                'type'             => Notification::USER_TYPE,
                'items_id'         => IsmsRoles::TARGET_DPO_GROUP,
            ];
            if (
                countElementsInTable(NotificationTarget::getTable(), $target) === 0
                && (new Notification())->can($id, UPDATE)
            ) {
                $rows[$id] = [
                    'id'     => $id,
                    'name'   => (string) $row['name'],
                    'active' => !empty($row['is_active']),
                    'url'    => Notification::getFormURLWithID($id),
                ];
            }
        }

        return $rows;
    }

    /**
     * Ajoute le groupe DPO aux notifications choisies parmi celles proposées.
     *
     * @param list<int> $ids
     * @return int nombre de notifications complétées
     */
    public static function add(array $ids): int
    {
        $added = [];
        foreach (array_keys(self::missing()) as $id) {
            if (!in_array($id, $ids, true)) {
                continue;
            }
            $targetId = (new NotificationTarget())->add([
                'notifications_id' => $id,
                'type'             => Notification::USER_TYPE,
                'items_id'         => IsmsRoles::TARGET_DPO_GROUP,
            ]);
            if ($targetId) {
                $added[] = $id;
            }
        }
        if ($added !== []) {
            AuditLog::record('config_change', Notification::class, 0, 0, 'success', [
                'dpo_group_added_to' => $added,
            ]);
        }

        return count($added);
    }
}
