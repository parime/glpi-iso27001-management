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

namespace GlpiPlugin\Grcmanager\Services\Backup;

/**
 * Issue #1637 : logique pure de l'alerte « sauvegarde attendue non arrivée », sans base de données.
 *
 * Un actif est en retard quand son profil de sauvegarde attendu (#1646) demande une sauvegarde
 * réussie au moins toutes les N heures et que la dernière réussite connue (photographie de la
 * couverture des sauvegardes) est plus ancienne, ou qu'aucune réussite n'est connue.
 *
 * Règle anti-répétition : un retard est signalé une seule fois pour une même dernière sauvegarde
 * réussie. Il est signalé de nouveau seulement s'il se résout (sauvegarde réussie dans les temps,
 * profil élargi ou retiré) puis revient, ou si une nouvelle sauvegarde réussie arrive et prend à son
 * tour du retard (la date de dernière réussite change).
 */
final class BackupAlertRules
{
    /** Écarts du profil qui déclenchent l'alerte (les tests de restauration n'en font pas partie). */
    public const ALERT_GAPS = [BackupProfileRules::GAP_NO_BACKUP, BackupProfileRules::GAP_FREQUENCY];

    /** Actifs cités dans un envoi : au-delà, le nombre seul est donné. */
    public const MAX_LISTED = 50;

    /**
     * Actifs en retard parmi les lignes annotées par BackupProfiles::annotate(), par clé d'actif.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, array{key: string, itemtype: string, id: int, entities_id: int, name: string,
     *     critical: bool, gap: string, last_success: string, age_hours: ?int, max_age_hours: int, profile: string}>
     */
    public static function overdue(array $rows): array
    {
        $overdue = [];
        foreach ($rows as $row) {
            $gaps = is_array($row['profile_gaps'] ?? null) ? $row['profile_gaps'] : [];
            $gap = null;
            foreach (self::ALERT_GAPS as $code) {
                if (in_array($code, $gaps, true)) {
                    $gap = $code;
                    break;
                }
            }
            $key = (string) ($row['key'] ?? '');
            if ($gap === null || $key === '' || (int) ($row['profile_id'] ?? 0) <= 0) {
                continue;
            }
            $overdue[$key] = [
                'key'           => $key,
                'itemtype'      => (string) ($row['itemtype'] ?? ''),
                'id'            => (int) ($row['id'] ?? 0),
                'entities_id'   => (int) ($row['entities_id'] ?? 0),
                'name'          => (string) ($row['name'] ?? ''),
                'critical'      => (bool) ($row['critical'] ?? false),
                'gap'           => $gap,
                'last_success'  => (string) ($row['last_success'] ?? ''),
                'age_hours'     => isset($row['age_hours']) ? (int) $row['age_hours'] : null,
                'max_age_hours' => (int) ($row['profile_max_age_hours'] ?? 0),
                'profile'       => (string) ($row['profile_name'] ?? ''),
            ];
        }

        return $overdue;
    }

    /**
     * Compare les retards du moment aux retards déjà signalés (clé d'actif => dernière réussite
     * signalée, '' si aucune) :
     * - new : retards à signaler (jamais signalés, ou dernière réussite différente) ;
     * - resolved : retards signalés qui n'existent plus, à oublier pour pouvoir les signaler s'ils reviennent.
     *
     * @param array<string, array{last_success: string}> $overdue
     * @param array<string, string> $signaled
     * @return array{new: list<string>, resolved: list<string>}
     */
    public static function plan(array $overdue, array $signaled): array
    {
        $new = [];
        foreach ($overdue as $key => $asset) {
            if (!array_key_exists($key, $signaled) || $signaled[$key] !== $asset['last_success']) {
                $new[] = (string) $key;
            }
        }
        $resolved = array_values(array_map(
            'strval',
            array_keys(array_diff_key($signaled, $overdue))
        ));

        return ['new' => $new, 'resolved' => $resolved];
    }

    /**
     * Retards à signaler regroupés par entité de l'actif (une alerte par entité, pour que GLPI
     * choisisse les destinataires et vérifie leurs droits dans cette entité), actifs critiques
     * d'abord puis par nom.
     *
     * @param array<string, array<string, mixed>> $overdue
     * @param list<string> $keys
     * @return array<int, list<array<string, mixed>>>
     */
    public static function byEntity(array $overdue, array $keys): array
    {
        $groups = [];
        foreach ($keys as $key) {
            if (isset($overdue[$key])) {
                $groups[(int) $overdue[$key]['entities_id']][] = $overdue[$key];
            }
        }
        ksort($groups);
        foreach ($groups as &$assets) {
            usort(
                $assets,
                static fn (array $a, array $b): int => [!$a['critical'], $a['name']] <=> [!$b['critical'], $b['name']]
            );
        }
        unset($assets);

        return $groups;
    }

    /**
     * Nombre de retards du moment par entité (rappelé dans l'alerte : nouveaux et déjà signalés).
     *
     * @param array<string, array<string, mixed>> $overdue
     * @return array<int, int>
     */
    public static function countByEntity(array $overdue): array
    {
        $counts = [];
        foreach ($overdue as $asset) {
            $entity = (int) $asset['entities_id'];
            $counts[$entity] = ($counts[$entity] ?? 0) + 1;
        }

        return $counts;
    }
}
