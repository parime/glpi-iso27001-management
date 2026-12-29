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

namespace GlpiPlugin\Grcmanager\Services\Concurrency;

use GlpiPlugin\Grcmanager\AuditLog;
use Throwable;

/**
 * Traitement unique d'un élément source : une décision, ou la création d'un objet à partir de lui, ne se
 * fait qu'une fois, même si deux requêtes arrivent ensemble.
 *
 * La ligne source est verrouillée dans une transaction, puis relue : une seconde requête attend la fin de
 * la première et voit son résultat. L'action renvoie null pour tout annuler (objet créé compris) ; une
 * exception annule aussi. Les entrées du journal d'audit écrites pendant l'action ne sont enregistrées
 * qu'après la validation : la chaîne d'empreintes ne dépend jamais d'une transaction en cours.
 */
final class SourceLock
{
    /**
     * @template T
     * @param callable(array<string, mixed>): (T|null) $action reçoit la ligne relue sous verrou
     * @return T|null null si la ligne n'existe pas ou si l'action a tout annulé
     */
    public static function run(string $table, int $id, callable $action): mixed
    {
        global $DB;

        if ($id <= 0) {
            return null;
        }
        $DB->beginTransaction();
        $open = true;
        AuditLog::hold();
        try {
            // Écriture sans changement : pose le verrou exclusif de la ligne jusqu'à la fin de la transaction.
            // Première requête de la transaction, donc la relecture qui suit voit l'état validé le plus récent.
            $DB->update($table, ['id' => $id], ['id' => $id]);
            $row = $DB->request(['FROM' => $table, 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();
            $result = is_array($row) ? $action($row) : null;
            if ($result !== null) {
                $DB->commit();
                $open = false;
            }
        } catch (Throwable $e) {
            $DB->rollBack();
            AuditLog::release(false);

            throw $e;
        }
        if ($open) {
            $DB->rollBack();
        }
        AuditLog::release($result !== null);

        return $result;
    }
}
