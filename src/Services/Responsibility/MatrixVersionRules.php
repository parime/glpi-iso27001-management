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

use DateTimeImmutable;
use GlpiPlugin\Grcmanager\Services\Approval\FrozenContentRules;

/**
 * Issue #1415 : règles pures (sans GLPI) des versions approuvées de la matrice des responsabilités.
 *
 * Une version fige la matrice d'une entité : ses activités et, pour chacune, qui réalise, approuve,
 * est consulté ou informé. Son empreinte ne dépend que des activités et des affectations (rôle,
 * utilisateur ou groupe) : renommer une activité ou une personne n'appelle pas de nouvelle
 * approbation, ajouter ou retirer une activité ou une affectation, si.
 *
 * Copie figée (« snapshot ») : ['activities' => [['id', 'label', 'sensitive', 'assignments' =>
 * [['itemtype', 'items_id', 'name', 'role']]]]]. Les noms sont gardés pour que l'historique se lise
 * encore quand une personne ou une activité a disparu.
 */
final class MatrixVersionRules implements FrozenContentRules
{
    /** Revue de la matrice : au moins une fois par an par défaut. */
    public const DEFAULT_REVIEW_MONTHS = 12;

    /** Revue proche : signalée ce nombre de jours avant l'échéance. */
    public const REVIEW_SOON_DAYS = 30;

    public const REVIEW_NONE = 'none';
    public const REVIEW_OK = 'ok';
    public const REVIEW_SOON = 'soon';
    public const REVIEW_OVERDUE = 'overdue';

    /**
     * Alertes d'organisation qui justifient de proposer une revue : personne désactivée, groupe sans
     * membre actif, activité sans approbateur.
     */
    public const ORGANISATION_ALERTS = [
        ResponsibilityRules::ALERT_INACTIVE_USER,
        ResponsibilityRules::ALERT_EMPTY_GROUP,
        ResponsibilityRules::ALERT_NO_ACCOUNTABLE,
    ];

    /**
     * Clés triées de la matrice : « A<activité> » pour chaque activité, « <activité>:<type>:<id>:<rôle> »
     * pour chaque affectation.
     *
     * @param array<string, mixed> $snapshot
     * @return list<string>
     */
    public static function keys(array $snapshot): array
    {
        $keys = [];
        foreach (self::activities($snapshot) as $activity) {
            $activityId = (int) ($activity['id'] ?? 0);
            if ($activityId <= 0) {
                continue;
            }
            $keys['A' . $activityId] = true;
            foreach ((array) ($activity['assignments'] ?? []) as $row) {
                $key = self::assignmentKey($activityId, (array) $row);
                if ($key !== null) {
                    $keys[$key] = true;
                }
            }
        }
        $keys = array_keys($keys);
        sort($keys, SORT_STRING);

        return $keys;
    }

    /**
     * Empreinte de la matrice ; chaîne vide quand elle n'a aucune activité.
     *
     * @param array<string, mixed> $snapshot
     */
    public static function fingerprint(array $snapshot): string
    {
        $keys = self::keys($snapshot);

        return $keys === [] ? '' : hash('sha256', implode("\n", $keys));
    }

    /**
     * Changements entre deux versions de la matrice (null : aucune version de référence, tout est
     * nouveau) : activités ajoutées ou retirées, affectations ajoutées ou retirées, avec les noms
     * figés de chaque version.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed> $after
     * @return array{activities_added: list<string>, activities_removed: list<string>,
     *     added: list<array{activity: string, name: string, itemtype: string, role: string}>,
     *     removed: list<array{activity: string, name: string, itemtype: string, role: string}>}
     */
    public static function changes(?array $before, array $after): array
    {
        $old = self::index($before ?? []);
        $new = self::index($after);

        return [
            'activities_added'   => array_values(array_diff_key($new['activities'], $old['activities'])),
            'activities_removed' => array_values(array_diff_key($old['activities'], $new['activities'])),
            'added'              => array_values(array_diff_key($new['assignments'], $old['assignments'])),
            'removed'            => array_values(array_diff_key($old['assignments'], $new['assignments'])),
        ];
    }

    /**
     * Nombre de changements (activités et affectations, ajoutées ou retirées).
     *
     * @param array<string, mixed> $changes
     */
    public static function changeCount(array $changes): int
    {
        $count = 0;
        foreach (['activities_added', 'activities_removed', 'added', 'removed'] as $key) {
            $count += count((array) ($changes[$key] ?? []));
        }

        return $count;
    }

    /** Date de la prochaine revue proposée : un an (par défaut) après la date donnée. */
    public static function nextReviewDate(string $from, int $months = self::DEFAULT_REVIEW_MONTHS): string
    {
        $date = self::validDate(substr($from, 0, 10)) ?? date('Y-m-d');

        return (new DateTimeImmutable($date))->modify('+' . max(1, $months) . ' months')->format('Y-m-d');
    }

    /**
     * Date de prochaine revue saisie : une date valide postérieure à aujourd'hui, sinon la date par
     * défaut (un an).
     */
    public static function chosenReviewDate(
        mixed $input,
        string $today,
        int $months = self::DEFAULT_REVIEW_MONTHS
    ): string {
        $date = is_string($input) ? self::validDate(trim($input)) : null;

        return $date !== null && $date > $today ? $date : self::nextReviewDate($today, $months);
    }

    /** Échéance de revue : aucune, à jour, proche (30 jours) ou dépassée. */
    public static function reviewState(?string $nextReview, string $today): string
    {
        $date = $nextReview !== null ? self::validDate(substr($nextReview, 0, 10)) : null;
        if ($date === null) {
            return self::REVIEW_NONE;
        }
        if ($date < $today) {
            return self::REVIEW_OVERDUE;
        }
        $soon = (new DateTimeImmutable($today))->modify('+' . self::REVIEW_SOON_DAYS . ' days')->format('Y-m-d');

        return $date <= $soon ? self::REVIEW_SOON : self::REVIEW_OK;
    }

    /**
     * Alertes d'organisation de la matrice (personne désactivée, groupe vide, activité sans
     * approbateur), qui justifient de proposer une revue.
     *
     * @param iterable<array<string, mixed>> $alerts
     */
    public static function organisationAlertCount(iterable $alerts): int
    {
        $count = 0;
        foreach ($alerts as $alert) {
            if (in_array((string) ($alert['type'] ?? ''), self::ORGANISATION_ALERTS, true)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Revue proposée : la matrice a changé depuis la version approuvée, l'échéance est dépassée ou
     * proche, ou des alertes d'organisation sont apparues.
     */
    public static function reviewProposed(string $state, string $reviewState, int $organisationAlerts): bool
    {
        return $state !== 'up_to_date'
            || in_array($reviewState, [self::REVIEW_OVERDUE, self::REVIEW_SOON], true)
            || $organisationAlerts > 0;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<array<string, mixed>>
     */
    private static function activities(array $snapshot): array
    {
        return array_values(array_filter((array) ($snapshot['activities'] ?? []), 'is_array'));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function assignmentKey(int $activityId, array $row): ?string
    {
        $itemtype = (string) ($row['itemtype'] ?? '');
        $itemsId = (int) ($row['items_id'] ?? 0);
        $role = (string) ($row['role'] ?? '');
        if (
            !in_array($itemtype, ResponsibilityRules::PRINCIPALS, true)
            || $itemsId <= 0
            || !in_array($role, ResponsibilityRules::ROLES, true)
        ) {
            return null;
        }

        return $activityId . ':' . $itemtype . ':' . $itemsId . ':' . $role;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return array{activities: array<string, string>,
     *     assignments: array<string, array{activity: string, name: string, itemtype: string, role: string}>}
     */
    private static function index(array $snapshot): array
    {
        $activities = $assignments = [];
        foreach (self::activities($snapshot) as $activity) {
            $activityId = (int) ($activity['id'] ?? 0);
            if ($activityId <= 0) {
                continue;
            }
            $label = (string) ($activity['label'] ?? '');
            $activities['A' . $activityId] = $label;
            foreach ((array) ($activity['assignments'] ?? []) as $row) {
                $row = (array) $row;
                $key = self::assignmentKey($activityId, $row);
                if ($key !== null) {
                    $assignments[$key] = [
                        'activity' => $label,
                        'name'     => (string) ($row['name'] ?? ''),
                        'itemtype' => (string) $row['itemtype'],
                        'role'     => (string) $row['role'],
                    ];
                }
            }
        }

        return ['activities' => $activities, 'assignments' => $assignments];
    }

    private static function validDate(string $date): ?string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date ? $date : null;
    }
}
