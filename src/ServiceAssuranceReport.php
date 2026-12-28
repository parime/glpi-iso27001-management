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

use Appliance;
use GlpiPlugin\Grcmanager\Install\ServiceAssuranceTables as Tables;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAssuranceConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAvailabilityRules as Availability;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceCapacityRules as Capacity;

/**
 * Issue #1900 : synthèse des services suivis que la personne peut lire (applications de ses entités) :
 * tableau des référentiels, indicateurs ISO/IEC 20000-1, preuves des mesures A.8.6 et A.8.14, cartes du
 * tableau de bord et revues à faire de « Mon espace GRC ».
 *
 * La disponibilité jugée est celle du dernier mois terminé.
 */
final class ServiceAssuranceReport
{
    /** Mesures de l'annexe A que ces données prouvent. */
    private const CONTROLS = ['A.8.14' => 'availability', 'A.8.6' => 'capacity'];

    /** @var list<array<string, mixed>>|null services lus une fois par page */
    private static ?array $services = null;

    /** Oublie les services lus (écriture, tests). */
    public static function reset(): void
    {
        self::$services = null;
    }

    /** Dernier mois terminé. */
    public static function lastMonth(): string
    {
        $now = (int) strtotime(ServiceAssurance::now());

        return Availability::lastMonths(2, $now, ServiceAssurance::zone())[1];
    }

    /**
     * Services suivis et lisibles, par nom.
     *
     * @return list<array<string, mixed>>
     */
    public static function services(): array
    {
        if (self::$services !== null) {
            return self::$services;
        }
        if (!ServiceAssurance::canView()) {
            return self::$services = [];
        }
        $services = [];
        foreach (ServiceAssurance::rows(Tables::SERVICES, []) as $row) {
            $appliance = ServiceAssurance::readable(Appliance::class, (int) $row['appliances_id']);
            if ($appliance !== null && empty($appliance->fields['is_deleted'])) {
                $services[(int) $row['appliances_id']] = $row + ['name' => (string) $appliance->fields['name']];
            }
        }
        if ($services === []) {
            return self::$services = [];
        }
        $ids = array_keys($services);
        $months = array_column(
            ServiceAssurance::rows(Tables::MONTHS, ['appliances_id' => $ids, 'month' => self::lastMonth()]),
            null,
            'appliances_id'
        );
        $capacities = self::capacities($ids);
        $today = substr(ServiceAssurance::now(), 0, 10);
        $list = [];
        foreach ($services as $id => $row) {
            $measure = ServiceAssurance::measure($months[$id] ?? null);
            $state = Availability::state($measure, true);
            $target = Availability::parseRate($row['target']);
            $next = Capacity::nextReview((string) ($row['date_review'] ?? ''), (int) $row['review_months']);
            $list[] = [
                'id'          => $id,
                'name'        => $row['name'] !== '' ? $row['name'] : '(' . $id . ')',
                'url'         => ServiceAssurance::tabURL($id),
                'users_id'    => (int) $row['users_id'],
                'target'      => $target === null ? '' : ServiceAssurance::rateLabel($target),
                'state'       => $state,
                'rate'        => $measure === null || $measure['stale'] || $measure['rate'] === null
                    ? '' : ServiceAssurance::rateLabel($measure['rate']),
                'resources'   => $capacities[$id]['total'] ?? 0,
                'to_plan'     => $capacities[$id]['to_plan'] ?? 0,
                'unmeasured'  => $capacities[$id]['unmeasured'] ?? 0,
                'review_last' => (string) ($row['date_review'] ?? ''),
                'review_next' => (string) $next,
                'review_due'  => ($capacities[$id]['total'] ?? 0) > 0 && ($next === null || $next <= $today),
            ];
        }
        usort($list, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return self::$services = $list;
    }

    /**
     * Ressources par application : total, à traiter, sans mesure récente.
     *
     * @param list<int> $ids
     * @return array<int, array{total: int, to_plan: int, unmeasured: int}>
     */
    private static function capacities(array $ids): array
    {
        $rows = ServiceAssurance::rows(Tables::CAPACITIES, ['appliances_id' => $ids]);
        $measures = ServiceAssurance::measuresOf(array_map('intval', array_column($rows, 'id')));
        $settings = Settings::load();
        $counts = [];
        foreach ($rows as $row) {
            $id = (int) $row['appliances_id'];
            $evaluation = ServiceAssurance::evaluate($row, $measures[(int) $row['id']] ?? [], $settings);
            $counts[$id] ??= ['total' => 0, 'to_plan' => 0, 'unmeasured' => 0];
            $counts[$id]['total']++;
            $counts[$id]['to_plan'] += (int) $evaluation['needs_action'];
            $counts[$id]['unmeasured'] += (int) in_array(
                $evaluation['state'],
                [Capacity::STATE_UNKNOWN, Capacity::STATE_OUTDATED],
                true
            );
        }

        return $counts;
    }

    /** @return array<string, mixed> tableau de la page des référentiels et cadre de preuve */
    public static function overview(): array
    {
        return [
            'services' => self::services(),
            'infos'    => ServiceAssurance::monthInfos(),
            'month'    => substr(self::lastMonth(), 5) . '/' . substr(self::lastMonth(), 0, 4),
        ];
    }

    /**
     * Cadre de preuve de la mesure A.8.6 ou A.8.14, null pour une autre mesure, sans droit ou sans service.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if (!isset(self::CONTROLS[$code]) || self::services() === []) {
            return null;
        }

        return self::overview() + ['topic' => self::CONTROLS[$code]];
    }

    private static function count(string $state): int
    {
        return count(array_filter(
            self::services(),
            static fn (array $service): bool => $service['state'] === $state
        ));
    }

    /**
     * Chiffres des indicateurs ISO/IEC 20000-1 (Iso20000GlpiEvidence).
     *
     * @return array{total: int, on_target: int, off_target: int, unknown: int, resources: int, to_plan: int,
     *     unmeasured: int, reviews_due: int}
     */
    public static function totals(): array
    {
        $services = self::services();

        return [
            'total'       => count($services),
            'on_target'   => self::count(Availability::STATE_ON_TARGET),
            'off_target'  => self::count(Availability::STATE_OFF_TARGET),
            'unknown'     => self::count(Availability::STATE_UNKNOWN) + self::count(Availability::STATE_RECONFIRM),
            'resources'   => array_sum(array_column($services, 'resources')),
            'to_plan'     => array_sum(array_column($services, 'to_plan')),
            'unmeasured'  => array_sum(array_column($services, 'unmeasured')),
            'reviews_due' => count(array_filter(array_column($services, 'review_due'))),
        ];
    }

    /**
     * Revues du plan de capacité à faire par la personne, responsable du service.
     *
     * @return list<array{id: int, name: string, due: string|null, url: string}>
     */
    public static function reviewsOf(int $usersId): array
    {
        $reviews = [];
        foreach (self::services() as $service) {
            if ($service['users_id'] === $usersId && $service['resources'] > 0) {
                $reviews[] = [
                    'id'   => $service['id'],
                    'name' => $service['name'],
                    // Jamais revu : à faire, sans date de retard inventée.
                    'due'  => $service['review_next'] === '' ? null : $service['review_next'],
                    'url'  => $service['url'],
                ];
            }
        }

        return $reviews;
    }

    // ------------------------------------------------------------------ Tableau de bord.

    /**
     * Carte « Services hors objectif » du dernier mois terminé.
     *
     * @param array<string, mixed> $params
     * @return array{number: int, url: string, label: string, icon: string}
     */
    public static function offTargetCard(array $params = []): array
    {
        return self::card($params, 'off_target', __('Services below their availability target', 'grcmanager'));
    }

    /**
     * Carte « Ressources à renforcer ».
     *
     * @param array<string, mixed> $params
     * @return array{number: int, url: string, label: string, icon: string}
     */
    public static function capacityCard(array $params = []): array
    {
        return self::card($params, 'to_plan', __('Service resources close to saturation', 'grcmanager'));
    }

    /**
     * @param array<string, mixed> $params
     * @return array{number: int, url: string, label: string, icon: string}
     */
    private static function card(array $params, string $key, string $label): array
    {
        global $CFG_GLPI;

        return [
            'number' => (int) self::totals()[$key],
            'url'    => ServiceAssurance::canView()
                ? $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/referentiels.php#grc-service-assurance' : '',
            'label'  => (string) ($params['label'] ?? $label),
            'icon'   => ServiceAssurance::getIcon(),
        ];
    }
}
