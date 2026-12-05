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

namespace GlpiPlugin\Grcmanager\Services\Monitoring;

use GlpiPlugin\Grcmanager\Install\OpManagerAlarmTables;

/**
 * Issue #1281 : mémoire locale des alarmes OpManager vues ouvertes.
 *
 * Constat vérifié sur une instance OpManager de production par un contributeur (issue #1254,
 * commentaire du 05/12, repris dans l'issue #1281) : une ligne de listAlarms n'a NI heure de début
 * NI heure de fin, seulement modTimeLong (dernière modification) ; alertType=ActiveAlarms ne renvoie
 * que les alarmes non effacées ; une alarme effacée garde son identifiant avec numericSeverity 5 (sa
 * gravité d'origine est alors perdue).
 *
 * Le plugin observe donc lui-même les alarmes ouvertes à chaque lecture :
 * - DÉBUT : première lecture où l'alarme est vue dans ActiveAlarms, ou sa dernière modification
 *   (modTimeLong) si elle est plus ancienne (une alarme ouverte l'est au moins depuis sa dernière
 *   modification : son ouverture en est une) ;
 * - FIN : première lecture où l'alarme n'est plus dans ActiveAlarms ;
 * - gravité et texte : ceux vus quand l'alarme était ouverte.
 * Précision : l'intervalle entre deux lectures (tâche automatique quotidienne, ou lecture sur clic).
 *
 * Point encore ouvert (en attente du test du contributeur, rien n'est supposé) : modTimeLong d'une
 * alarme effacée est-il l'heure de l'effacement ? Si oui, il donnerait une fin plus précise ; il
 * n'est pas utilisé tant que ce n'est pas confirmé.
 *
 * Une même alarme est désignée par alarmId (entity est unique par alarme). La récurrence (« la même
 * alarme qui revient ») se repère par l'appareil et alarmcode, pas ici (voir OpManagerDriver::code()).
 *
 * @phpstan-type MemoryEntry array{eventid: string, hostid: string, code: string, name: string,
 *     severity: int, capacity: string, first_seen: int, last_seen: int, cleared: ?int}
 * @phpstan-type ActiveRow array{eventid: string, hostid: string, code: string, name: string,
 *     severity: int, capacity: string, clock: int}
 */
final class OpManagerAlarmMemory
{
    /** Alarmes gardées en mémoire au plus (les plus récentes). */
    public const MAX_ENTRIES = 20000;

    /**
     * Calcul pur : mémoire mise à jour par une lecture des alarmes ouvertes.
     *
     * @param array<string, MemoryEntry> $known mémoire précédente, par alarmId
     * @param list<ActiveRow> $active alarmes ouvertes lues (ActiveAlarms), déjà mises en forme
     * @param int $keepFrom les alarmes effacées avant cette date sont oubliées (début de la période)
     * @return array<string, MemoryEntry>
     */
    public static function merge(array $known, array $active, int $now, int $keepFrom): array
    {
        $seen = [];
        foreach ($active as $row) {
            $id = $row['eventid'];
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $modified = $row['clock'] > 0 ? min($now, $row['clock']) : $now;
            $previous = $known[$id] ?? null;
            // Alarme déjà vue ouverte : on garde son début. Déjà vue effacée puis de nouveau ouverte
            // sous le même identifiant : nouvelle occurrence.
            $first = $previous !== null && $previous['cleared'] === null
                ? min($previous['first_seen'], $modified) : $modified;
            $severity = $row['severity'] > ZabbixRules::SEVERITY_NOT_CLASSIFIED
                ? $row['severity'] : (int) ($previous['severity'] ?? ZabbixRules::SEVERITY_NOT_CLASSIFIED);
            $known[$id] = [
                'eventid'    => $id,
                'hostid'     => $row['hostid'],
                'code'       => $row['code'],
                'name'       => $row['name'],
                'severity'   => $severity,
                'capacity'   => $row['capacity'],
                'first_seen' => $first,
                'last_seen'  => $now,
                'cleared'    => null,
            ];
        }
        foreach ($known as $id => $entry) {
            if (isset($seen[$id])) {
                continue;
            }
            // Plus dans ActiveAlarms : effacée depuis la lecture précédente.
            if ($entry['cleared'] === null) {
                $known[$id]['cleared'] = $now;
            } elseif ($entry['cleared'] < $keepFrom) {
                unset($known[$id]);
            }
        }
        if (count($known) > self::MAX_ENTRIES) {
            uasort($known, static fn (array $a, array $b): int => $b['last_seen'] <=> $a['last_seen']);
            $known = array_slice($known, 0, self::MAX_ENTRIES, true);
        }

        return $known;
    }

    /**
     * Lecture, mise à jour et enregistrement de la mémoire en base (appelé par le pilote après une
     * lecture complète seulement).
     *
     * @param list<ActiveRow> $active
     * @return array<string, MemoryEntry>
     */
    public static function observe(array $active, int $now, int $keepFrom): array
    {
        global $DB;

        $known = [];
        $ids = [];
        foreach ($DB->request(['FROM' => OpManagerAlarmTables::ALARMS]) as $row) {
            $id = (string) $row['alarmid'];
            $ids[$id] = (int) $row['id'];
            $known[$id] = [
                'eventid'    => $id,
                'hostid'     => (string) $row['hostid'],
                'code'       => (string) $row['alarmcode'],
                'name'       => (string) $row['name'],
                'severity'   => (int) $row['severity'],
                'capacity'   => (string) $row['capacity'],
                'first_seen' => self::time($row['date_first_seen']) ?? $now,
                'last_seen'  => self::time($row['date_last_seen']) ?? $now,
                'cleared'    => self::time($row['date_cleared']),
            ];
        }
        $updated = self::merge($known, $active, $now, $keepFrom);

        $gone = array_values(array_diff_key($ids, $updated));
        if ($gone !== []) {
            $DB->delete(OpManagerAlarmTables::ALARMS, ['id' => $gone]);
        }
        foreach ($updated as $id => $entry) {
            if (isset($known[$id]) && $known[$id] === $entry) {
                continue;
            }
            $fields = [
                'hostid'          => $entry['hostid'],
                'alarmcode'       => $entry['code'],
                'name'            => $entry['name'],
                'severity'        => $entry['severity'],
                'capacity'        => $entry['capacity'],
                'date_first_seen' => date('Y-m-d H:i:s', $entry['first_seen']),
                'date_last_seen'  => date('Y-m-d H:i:s', $entry['last_seen']),
                'date_cleared'    => $entry['cleared'] !== null ? date('Y-m-d H:i:s', $entry['cleared']) : null,
            ];
            if (isset($ids[$id])) {
                $DB->update(OpManagerAlarmTables::ALARMS, $fields, ['id' => $ids[$id]]);
            } else {
                $DB->insert(OpManagerAlarmTables::ALARMS, ['alarmid' => (string) $id] + $fields);
            }
        }

        return $updated;
    }

    /** Oublie toutes les alarmes observées (« Effacer les lectures »). */
    public static function forget(): void
    {
        global $DB;

        if ($DB->tableExists(OpManagerAlarmTables::ALARMS)) {
            $DB->delete(OpManagerAlarmTables::ALARMS, ['id' => ['>', 0]]);
        }
    }

    private static function time(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $time = strtotime((string) $value);

        return $time === false ? null : $time;
    }
}
