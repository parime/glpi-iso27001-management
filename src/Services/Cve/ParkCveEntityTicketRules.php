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

namespace GlpiPlugin\Grcmanager\Services\Cve;

/**
 * Issue #1963 : règles pures des tickets par CVE et par entité, sans base ni GLPI.
 *
 * Un groupe est un couple (CVE, entité) : les logiciels du parc que la CVE touche dans cette entité, avec
 * leurs versions et leurs machines. Une machine n'est comptée que dans sa propre entité.
 */
final class ParkCveEntityTicketRules
{
    /** Ticket ni résolu, ni clos, ni supprimé. */
    public const TICKET_OPEN = 'open';

    /** Ticket résolu ou clos. */
    public const TICKET_DONE = 'done';

    /** Aucun ticket, ou ticket supprimé (corbeille comprise). */
    public const TICKET_NONE = 'none';

    /**
     * Délai, en jours, entre la résolution d'un ticket et la création du suivant si des actifs restent
     * vulnérables : l'inventaire a le temps de constater la correction.
     */
    public const REOPEN_DELAY_DAYS = 7;

    /** Clé d'un couple, la même que celle des tickets de SentinelOne et Defender (#1410). */
    public static function key(string $cveId, int $entityId): string
    {
        return EndpointVulnerabilityRules::groupKey($cveId, $entityId);
    }

    /**
     * Couples (CVE, entité) des lignes du parc, dans l'ordre reçu (les plus graves d'abord). Sont
     * écartés, pour un logiciel et une entité donnés :
     * - une CVE exclue (#1621) qui couvre l'entité ;
     * - une CVE déjà suivie, dans cette même entité, par un ticket ouvert d'un autre regroupement
     *   ($covered), sauf si le couple a déjà son ticket ouvert.
     *
     * @param list<array<string, mixed>> $rows Lignes de ParkVulnerability::getVulnerabilityRows(), avec
     *        `by_entity` : par entité, les versions touchées et les listes de machines.
     * @param array<string, array<int, int>> $excluded ParkCveExclusion::activeKeys()
     * @param array<string, int> $open Ticket ouvert par key().
     * @param callable(int, string, int): bool $covered Produit, CVE, entité.
     * @return array<string, array{cve_id: string, entities_id: int, rows: list<array<string, mixed>>,
     *     lists: list<list<array{itemtype: string, items_id: int, entities_id: int}>>}>
     */
    public static function groups(array $rows, array $excluded, array $open, callable $covered): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $canonicalId = (int) $row['canonical_id'];
            $cveId = (string) $row['cve_id'];
            $byEntity = (array) $row['by_entity'];
            unset($row['by_entity']);
            foreach ($byEntity as $entityId => $affected) {
                $entityId = (int) $entityId;
                $key = self::key($cveId, $entityId);
                if (
                    ParkCveExclusionRules::covers($excluded, $canonicalId, $cveId, $entityId)
                    || (!isset($open[$key]) && $covered($canonicalId, $cveId, $entityId))
                ) {
                    continue;
                }
                $groups[$key] ??= ['cve_id' => $cveId, 'entities_id' => $entityId, 'rows' => [], 'lists' => []];
                $groups[$key]['rows'][] = ['versions' => $affected['versions']] + $row;
                array_push($groups[$key]['lists'], ...$affected['lists']);
            }
        }

        return $groups;
    }

    /**
     * Machines d'un groupe, chacune une seule fois même si plusieurs logiciels ou versions la touchent.
     *
     * @param list<list<array{itemtype: string, items_id: int, entities_id: int}>> $lists
     * @return list<array{itemtype: string, items_id: int, entities_id: int}>
     */
    public static function machines(array $lists): array
    {
        $machines = [];
        foreach ($lists as $list) {
            foreach ($list as $machine) {
                $machines[$machine['itemtype'] . "\0" . $machine['items_id']] ??= $machine;
            }
        }

        return array_values($machines);
    }

    /**
     * État d'un ticket.
     *
     * @param int|null $status Null : le ticket n'existe pas (ou plus).
     * @param list<int> $doneStatuses Statuts résolus et clos de GLPI.
     */
    public static function ticketState(?int $status, bool $isDeleted, array $doneStatuses): string
    {
        if ($status === null || $isDeleted) {
            return self::TICKET_NONE;
        }

        return in_array($status, $doneStatuses, true) ? self::TICKET_DONE : self::TICKET_OPEN;
    }

    /**
     * La tâche planifiée peut-elle créer un ticket pour un couple qui en a déjà eu un ? Jamais s'il est
     * ouvert ; s'il est résolu ou clos, seulement REOPEN_DELAY_DAYS jours après sa résolution ; s'il a
     * été supprimé, tout de suite. Un ticket résolu ou clos n'est jamais rouvert ni complété.
     */
    public static function mayReplace(string $state, ?string $solvedAt, string $now): bool
    {
        if ($state !== self::TICKET_DONE) {
            return $state === self::TICKET_NONE;
        }
        $solved = $solvedAt === null || $solvedAt === '' ? false : strtotime($solvedAt);

        return $solved === false
            || $solved + self::REOPEN_DELAY_DAYS * 86400 <= (int) strtotime($now);
    }

    /**
     * La CVE est-elle exclue dans l'entité, pour au moins un logiciel ? Sert au texte du suivi quand plus
     * aucune machine ne compte.
     *
     * @param array<string, array<int, int>> $excluded ParkCveExclusion::activeKeys()
     */
    public static function isExcludedIn(array $excluded, string $cveId, int $entityId): bool
    {
        foreach ($excluded as $key => $entities) {
            if (isset($entities[$entityId]) && str_ends_with((string) $key, "\0" . strtoupper($cveId))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Logiciels touchés, avec leurs versions dans l'entité.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array{name: string, versions: list<string>}>
     */
    public static function products(array $rows): array
    {
        $products = [];
        foreach ($rows as $row) {
            $versions = array_values(array_unique(array_map('strval', (array) $row['versions'])));
            sort($versions);
            $products[] = ['name' => (string) $row['product'], 'versions' => $versions];
        }

        return $products;
    }
}
