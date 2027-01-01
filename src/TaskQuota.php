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

use CommonITILObject;
use CronTask;
use Ticket;

/**
 * Issue #2042 : plafond d'un passage pour une action automatique qui crée des tickets ou envoie des rappels.
 * Au premier passage sur un registre déjà rempli, tout est dû le même jour : la création des tickets par GLPI
 * occupait la file des actions automatiques plusieurs dizaines de secondes.
 *
 * Ce qui dépasse n'est pas marqué comme traité : le passage suivant le retrouve, sans oubli ni doublon.
 */
final class TaskQuota
{
    /** Rappels et tickets d'un passage. */
    public const PER_RUN = 100;

    private int $left;
    private int $postponed = 0;

    public function __construct(private readonly int $limit = self::PER_RUN)
    {
        $this->left = $limit;
    }

    /**
     * Réserve une place pour un élément dû ; false : il attend le passage suivant.
     *
     * @param bool $lastChance l'élément ne serait plus dû au passage suivant : traité même au-delà du plafond
     */
    public function take(bool $lastChance = false): bool
    {
        if ($this->left <= 0 && !$lastChance) {
            $this->postponed++;

            return false;
        }
        $this->left--;

        return true;
    }

    /**
     * Parmi des tickets de rappel, ceux qui existent et ne sont ni résolus ni clos, lus en une requête : tant
     * qu'un tel ticket est ouvert, l'action n'en crée pas d'autre.
     *
     * @param iterable<int|string|null> $ids
     * @return array<int, int> identifiants, en clé et en valeur
     */
    public static function openTicketIds(iterable $ids): array
    {
        global $DB;

        $wanted = [];
        foreach ($ids as $id) {
            $wanted[(int) $id] = (int) $id;
        }
        unset($wanted[0]);
        $open = [];
        foreach (
            $wanted === [] ? [] : $DB->request([
                'SELECT' => ['id'],
                'FROM'   => Ticket::getTable(),
                'WHERE'  => [
                    'id'  => $wanted,
                    'NOT' => ['status' => [CommonITILObject::SOLVED, CommonITILObject::CLOSED]],
                ],
            ]) as $ticket
        ) {
            $open[(int) $ticket['id']] = (int) $ticket['id'];
        }

        return $open;
    }

    public function postponed(): int
    {
        return $this->postponed;
    }

    /**
     * Note dans le journal de l'action ce qui reste à faire, et rend le code de retour attendu par GLPI : -1
     * (traitement partiel), 1 (fait) ou 0 (rien à faire).
     */
    public function finish(CronTask $task, int $done): int
    {
        if ($this->postponed === 0) {
            return $done > 0 ? 1 : 0;
        }
        $task->log(sprintf(
            __(
                'Limit of %1$d reminders and tickets per run reached: %2$d left, handled at the next runs.',
                'grcmanager'
            ),
            $this->limit,
            $this->postponed
        ));

        return -1;
    }
}
