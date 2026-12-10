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

namespace GlpiPlugin\Grcmanager\Services\Responsibility;

/**
 * Issue #1414 : règles pures (sans GLPI) de la prise de connaissance des responsabilités.
 *
 * Les affectations d'une personne (directes ou par un groupe) forment une « version » : son
 * empreinte ne dépend que des couples activité et rôle, triés et sans doublon. Une personne
 * affectée deux fois au même rôle (en direct et par un groupe) n'a qu'une ligne ; une activité
 * ajoutée, retirée ou un rôle changé donne une autre empreinte, donc une nouvelle prise de
 * connaissance. Renommer une activité ou changer de groupe sans changer de rôle n'en demande pas.
 */
final class AcknowledgementRules
{
    public const STATUS_ACKNOWLEDGED = 'acknowledged';
    /** Jamais confirmé. */
    public const STATUS_PENDING = 'pending';
    /** Confirmé, mais les affectations ont changé depuis. */
    public const STATUS_CHANGED = 'changed';

    /** Taux à partir duquel la prise de connaissance est jugée bonne (vert), puis moyenne (orange). */
    public const GOOD_RATE = 90;
    public const FAIR_RATE = 50;

    /**
     * Couples « activité:rôle » triés et sans doublon.
     *
     * @param iterable<array{activities_id: int, role: string}> $assignments
     * @return list<string>
     */
    public static function pairs(iterable $assignments): array
    {
        $pairs = [];
        foreach ($assignments as $row) {
            $activityId = (int) $row['activities_id'];
            $role = (string) $row['role'];
            if ($activityId <= 0 || !in_array($role, ResponsibilityRules::ROLES, true)) {
                continue;
            }
            $pairs[$activityId . ':' . $role] = true;
        }
        $pairs = array_keys($pairs);
        usort($pairs, static function (string $a, string $b): int {
            [$activityA, $roleA] = explode(':', $a);
            [$activityB, $roleB] = explode(':', $b);

            return [(int) $activityA, $roleA] <=> [(int) $activityB, $roleB];
        });

        return $pairs;
    }

    /**
     * Empreinte de la version des affectations (chaîne vide : aucune affectation).
     *
     * @param iterable<array{activities_id: int, role: string}> $assignments
     */
    public static function fingerprint(iterable $assignments): string
    {
        $pairs = self::pairs($assignments);

        return $pairs === [] ? '' : hash('sha256', implode(',', $pairs));
    }

    /**
     * État d'une personne : la dernière empreinte confirmée (null : jamais) comparée à l'actuelle.
     */
    public static function status(string $current, ?string $lastAcknowledged): string
    {
        if ($lastAcknowledged === null || $lastAcknowledged === '') {
            return self::STATUS_PENDING;
        }

        return hash_equals($lastAcknowledged, $current) ? self::STATUS_ACKNOWLEDGED : self::STATUS_CHANGED;
    }

    /** Taux de prise de connaissance, en pourcentage entier (null : personne n'est concerné). */
    public static function rate(int $acknowledged, int $total): ?int
    {
        if ($total <= 0) {
            return null;
        }

        return (int) floor(100 * max(0, min($acknowledged, $total)) / $total);
    }

    /** Niveau du taux, pour la couleur : good, fair, low ou none. */
    public static function level(?int $rate): string
    {
        if ($rate === null) {
            return 'none';
        }
        if ($rate >= self::GOOD_RATE) {
            return 'good';
        }

        return $rate >= self::FAIR_RATE ? 'fair' : 'low';
    }

    /**
     * Activités ajoutées et retirées (couples « activité:rôle ») entre une version confirmée et
     * l'actuelle, pour expliquer pourquoi une nouvelle prise de connaissance est demandée.
     *
     * @param list<string> $before
     * @param list<string> $after
     * @return array{added: list<string>, removed: list<string>}
     */
    public static function diff(array $before, array $after): array
    {
        return [
            'added'   => array_values(array_diff($after, $before)),
            'removed' => array_values(array_diff($before, $after)),
        ];
    }
}
