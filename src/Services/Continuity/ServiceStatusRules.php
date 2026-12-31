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

namespace GlpiPlugin\Grcmanager\Services\Continuity;

/**
 * Issue #862 : règles de l'état des services, sans GLPI (testées seules) : états connus, message
 * court, liste des services affichés, Problème résolu, état suggéré par la disponibilité mesurée.
 * Une suggestion n'est jamais appliquée seule : la personne la confirme.
 */
final class ServiceStatusRules
{
    public const OPERATIONAL = 'operational';
    public const DEGRADED = 'degraded';
    public const OUTAGE = 'outage';
    public const MAINTENANCE = 'maintenance';

    /** Longueur maximale du message montré aux utilisateurs. */
    public const MESSAGE_MAX = 255;

    /** Statuts GLPI d'un Problème résolu ou clos (CommonITILObject::SOLVED et ::CLOSED). */
    public const PROBLEM_SOLVED = 5;
    public const PROBLEM_CLOSED = 6;

    /** États d'une sonde Uptime Kuma (0 en panne, 1 en service, 2 en attente, 3 maintenance). */
    public const MONITOR_DOWN = 0;
    public const MONITOR_UP = 1;
    public const MONITOR_PENDING = 2;
    public const MONITOR_MAINTENANCE = 3;

    /**
     * États dans l'ordre de gravité décroissante (le bandeau montre d'abord les pannes).
     *
     * @return list<string>
     */
    public static function statuses(): array
    {
        return [self::OUTAGE, self::DEGRADED, self::MAINTENANCE, self::OPERATIONAL];
    }

    public static function normalizeStatus(mixed $status): string
    {
        return is_string($status) && in_array($status, self::statuses(), true) ? $status : self::OPERATIONAL;
    }

    /** Rang de gravité : 0 pour une panne, 3 pour un service opérationnel. */
    public static function rank(string $status): int
    {
        $rank = array_search(self::normalizeStatus($status), self::statuses(), true);

        return is_int($rank) ? $rank : 3;
    }

    public static function isDisrupted(string $status): bool
    {
        return self::normalizeStatus($status) !== self::OPERATIONAL;
    }

    /** Message d'une seule ligne, sans espaces superflus, coupé à MESSAGE_MAX caractères. */
    public static function normalizeMessage(mixed $message): string
    {
        if (!is_scalar($message)) {
            return '';
        }
        $clean = trim((string) preg_replace('/\s+/u', ' ', (string) $message));

        return mb_substr($clean, 0, self::MESSAGE_MAX);
    }

    /**
     * Identifiants des services affichés : liste ou JSON, entiers positifs, sans doublon, triés.
     *
     * @return list<int>
     */
    public static function parseIds(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($value)) {
            return [];
        }
        $ids = [];
        foreach ($value as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        sort($ids);

        return $ids;
    }

    /**
     * @param list<int> $ids
     */
    public static function encodeIds(array $ids): string
    {
        return (string) json_encode(self::parseIds($ids));
    }

    public static function isProblemResolved(int $problemStatus): bool
    {
        return in_array($problemStatus, [self::PROBLEM_SOLVED, self::PROBLEM_CLOSED], true);
    }

    /**
     * Le Problème lié est résolu alors que le service est encore signalé perturbé : on propose de
     * repasser le service en Opérationnel (automatique seulement si le réglage le demande, voir
     * autoBackToOperational()).
     */
    public static function proposeBackToOperational(string $status, int $problemsId, ?int $problemStatus): bool
    {
        return self::isDisrupted($status)
            && $problemsId > 0
            && $problemStatus !== null
            && self::isProblemResolved($problemStatus);
    }

    /**
     * Issue #862 (lot 3) : un Problème vient de passer à Résolu ou Clos. Le service qui lui est lié
     * repasse seul en Opérationnel quand le réglage « retour automatique » est activé et que le
     * service est encore perturbé (un service déjà opérationnel n'est pas touché, personne n'est
     * prévenu deux fois). Un Problème qui était déjà résolu avant la mise à jour ne compte pas.
     */
    public static function autoBackToOperational(
        bool $autoEnabled,
        string $status,
        int $problemStatusBefore,
        int $problemStatusAfter
    ): bool {
        return $autoEnabled
            && self::isDisrupted($status)
            && !self::isProblemResolved($problemStatusBefore)
            && self::isProblemResolved($problemStatusAfter);
    }

    /**
     * Un Problème déjà résolu ou clos vient d'être lié à un service déjà en panne. Si la même saisie
     * change aussi l'état, ce choix est respecté : la page propose alors le retour, sans l'appliquer.
     */
    public static function autoBackOnLink(
        bool $autoEnabled,
        string $statusBefore,
        string $status,
        int $problemsIdBefore,
        int $problemsId,
        int $problemStatus
    ): bool {
        return $autoEnabled
            && self::isDisrupted($status)
            && self::normalizeStatus($statusBefore) === $status
            && $problemsId > 0
            && $problemsId !== $problemsIdBefore
            && self::isProblemResolved($problemStatus);
    }

    /**
     * État suggéré par les sondes Uptime Kuma liées au service : une sonde en panne suggère une
     * panne, une sonde en attente une perturbation, une maintenance une maintenance ; toutes en
     * service suggèrent Opérationnel. Aucune sonde connue : pas de suggestion.
     *
     * @param list<int> $monitorStatuses
     */
    public static function suggestFromMonitors(array $monitorStatuses): ?string
    {
        if ($monitorStatuses === []) {
            return null;
        }
        if (in_array(self::MONITOR_DOWN, $monitorStatuses, true)) {
            return self::OUTAGE;
        }
        if (in_array(self::MONITOR_PENDING, $monitorStatuses, true)) {
            return self::DEGRADED;
        }
        if (in_array(self::MONITOR_MAINTENANCE, $monitorStatuses, true)) {
            return self::MAINTENANCE;
        }
        foreach ($monitorStatuses as $status) {
            if ($status !== self::MONITOR_UP) {
                return null;
            }
        }

        return self::OPERATIONAL;
    }

    /** Une suggestion ne s'affiche que si elle diffère de l'état publié. */
    public static function suggestionDiffers(?string $suggested, string $current): bool
    {
        return $suggested !== null && $suggested !== self::normalizeStatus($current);
    }
}
