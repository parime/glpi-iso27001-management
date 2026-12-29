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

use DBmysql;
use Glpi\DBAL\QueryExpression;
use Throwable;

/**
 * Compteur de limitation de débit, commun aux pages publiques et au serveur MCP. Tables : une ligne par
 * compartiment (`bucket`, clé unique), `hits` et `window_start`.
 *
 * Une seule requête d'écriture incrémente le compteur, ouvre une nouvelle fenêtre si la précédente est
 * écoulée et rend la valeur obtenue par CETTE requête (LAST_INSERT_ID(valeur), propre à la connexion) :
 * des requêtes simultanées reçoivent chacune un rang différent, et la limite est tenue exactement.
 */
final class ThrottleCounter
{
    /** Essais en cas de création simultanée de la ligne ou d'interblocage. */
    private const ATTEMPTS = 6;

    /**
     * Compte une requête. $now : début de la fenêtre à ouvrir si la précédente est écoulée. Si le compteur
     * ne peut pas être écrit, la requête est refusée.
     *
     * @return array{hits: int, allowed: bool}
     */
    public static function hit(string $table, string $bucket, string $now, int $limit, int $windowSeconds): array
    {
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            try {
                $hits = self::increment($table, $bucket, $now, $windowSeconds) ?? self::create($table, $bucket, $now);

                return ['hits' => $hits, 'allowed' => $hits <= $limit];
            } catch (Throwable) {
                // Ligne créée entre-temps par une autre requête (clé unique) ou interblocage : nouvel essai.
                usleep(random_int(1000, 15000));
            }
        }

        return ['hits' => PHP_INT_MAX, 'allowed' => false];
    }

    /** Requêtes déjà comptées dans la fenêtre en cours, sans en compter une. */
    public static function count(string $table, string $bucket, string $now, int $windowSeconds): int
    {
        $row = self::row($table, $bucket);

        return $row === null || self::isOver($row['window_start'], $now, $windowSeconds) ? 0 : (int) $row['hits'];
    }

    /** Secondes avant la fin de la fenêtre en cours, au moins une. */
    public static function retryAfter(string $table, string $bucket, string $now, int $windowSeconds): int
    {
        $row = self::row($table, $bucket);
        if ($row === null || self::isOver($row['window_start'], $now, $windowSeconds)) {
            return 1;
        }

        return max(1, (int) strtotime((string) $row['window_start']) + $windowSeconds - (int) strtotime($now));
    }

    /** Oublie les compartiments dont la fenêtre a commencé avant $before. */
    public static function purge(string $table, string $before): void
    {
        global $DB;

        $old = ['window_start' => ['<', $before]];
        try {
            // Lecture d'abord : une suppression sans objet verrouillerait l'index à chaque requête.
            if (countElementsInTable($table, $old) > 0) {
                $DB->delete($table, $old);
            }
        } catch (Throwable) {
            // Nettoyage repris à la requête suivante.
        }
    }

    /** Valeur obtenue par l'incrément, null si le compartiment n'existe pas encore. */
    private static function increment(string $table, string $bucket, string $now, int $windowSeconds): ?int
    {
        global $DB;

        $start = DBmysql::quoteName('window_start');
        $hits = DBmysql::quoteName('hits');
        $limit = DBmysql::quoteValue(date('Y-m-d H:i:s', (int) strtotime($now) - $windowSeconds));
        $over = "($start IS NULL OR $start <= $limit)";
        // Ordre voulu : les affectations se font de gauche à droite, `hits` lit l'ancien début de fenêtre.
        $DB->update($table, [
            'hits'         => new QueryExpression("LAST_INSERT_ID(IF($over, 1, $hits + 1))"),
            'window_start' => new QueryExpression("IF($over, " . DBmysql::quoteValue($now) . ", $start)"),
        ], ['bucket' => $bucket]);

        return $DB->affectedRows() === 1 ? (int) $DB->insertId() : null;
    }

    private static function create(string $table, string $bucket, string $now): int
    {
        global $DB;

        $DB->insert($table, ['bucket' => $bucket, 'hits' => 1, 'window_start' => $now]);

        return 1;
    }

    /** @return array<string, mixed>|null */
    private static function row(string $table, string $bucket): ?array
    {
        global $DB;

        $row = $DB->request(['FROM' => $table, 'WHERE' => ['bucket' => $bucket], 'LIMIT' => 1])->current();

        return is_array($row) ? $row : null;
    }

    private static function isOver(mixed $windowStart, string $now, int $windowSeconds): bool
    {
        return (string) $windowStart === ''
            || (int) strtotime((string) $windowStart) + $windowSeconds <= (int) strtotime($now);
    }
}
