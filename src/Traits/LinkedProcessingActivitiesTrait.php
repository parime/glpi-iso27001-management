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

namespace GlpiPlugin\Grcmanager\Traits;

use GlpiPlugin\Grcmanager\ProcessingActivity;

/**
 * Issues #620 et #1899 : traitements concernés par une fiche d'un registre RGPD (violations,
 * communications à des tiers). La classe déclare sa table de liens (ACTIVITIES_TABLE), le champ du
 * formulaire (ACTIVITIES_FIELD) et son marqueur (LISTS_MARKER).
 */
trait LinkedProcessingActivitiesTrait
{
    /**
     * @return list<int>
     */
    public static function getActivityIds(int $itemId): array
    {
        global $DB;

        if ($itemId <= 0) {
            return [];
        }
        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => 'plugin_grcmanager_processingactivities_id',
                'FROM'   => self::ACTIVITIES_TABLE,
                'WHERE'  => [self::getForeignKeyField() => $itemId],
            ]) as $row
        ) {
            $ids[] = (int) $row['plugin_grcmanager_processingactivities_id'];
        }

        return $ids;
    }

    /**
     * Traitements liés que l'utilisateur peut lire (nom et lien), et le nombre des autres.
     *
     * @return array{visible: list<array{id: int, name: string, url: string}>, hidden: int}
     */
    public static function getVisibleActivities(int $itemId): array
    {
        $visible = [];
        $hidden = 0;
        foreach (self::getActivityIds($itemId) as $activityId) {
            $activity = new ProcessingActivity();
            if (!$activity->getFromDB($activityId)) {
                continue;
            }
            if (!$activity->can($activityId, READ)) {
                $hidden++;
                continue;
            }
            $visible[] = [
                'id'   => $activityId,
                'name' => (string) $activity->fields['name'],
                'url'  => ProcessingActivity::getFormURLWithID($activityId),
            ];
        }

        return ['visible' => $visible, 'hidden' => $hidden];
    }

    /**
     * Fiches du registre des traitements que la personne peut lire (hors corbeille).
     *
     * @return array<int, string>
     */
    protected static function activityChoices(): array
    {
        global $DB;

        $table = ProcessingActivity::getTable();
        $choices = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => $table,
                'WHERE'  => ['is_deleted' => 0] + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }

        return $choices;
    }

    /**
     * Le formulaire envoie le marqueur des listes : seule cette saisie remplace les traitements liés.
     * Seules les fiches lisibles sont ajoutées ou retirées ; les liens vers des fiches invisibles pour
     * la personne restent en place.
     */
    private function syncActivitiesFromInput(): void
    {
        global $DB;

        if (!isset($this->input[self::LISTS_MARKER]) && !isset($this->input[self::ACTIVITIES_FIELD])) {
            return;
        }
        $itemId = (int) $this->getID();
        $wanted = array_values(array_unique(array_map('intval', (array) ($this->input[self::ACTIVITIES_FIELD] ?? []))));
        $existing = self::getActivityIds($itemId);
        $readable = static fn (int $id): bool => $id > 0 && (new ProcessingActivity())->can($id, READ);
        foreach (array_diff($existing, $wanted) as $activityId) {
            if ($readable($activityId)) {
                $DB->delete(self::ACTIVITIES_TABLE, [
                    self::getForeignKeyField()                  => $itemId,
                    'plugin_grcmanager_processingactivities_id' => $activityId,
                ]);
            }
        }
        foreach (array_diff($wanted, $existing) as $activityId) {
            if ($readable($activityId)) {
                $DB->insert(self::ACTIVITIES_TABLE, [
                    self::getForeignKeyField()                  => $itemId,
                    'plugin_grcmanager_processingactivities_id' => $activityId,
                    'date_creation'                             => date('Y-m-d H:i:s'),
                ]);
            }
        }
    }

    /**
     * Fiche du registre des traitements supprimée définitivement : plus citée par ce registre.
     */
    public static function forgetActivity(int $activityId): void
    {
        global $DB;

        if ($DB->tableExists(self::ACTIVITIES_TABLE)) {
            $DB->delete(self::ACTIVITIES_TABLE, ['plugin_grcmanager_processingactivities_id' => $activityId]);
        }
    }
}
