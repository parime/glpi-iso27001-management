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

namespace GlpiPlugin\Grcmanager\Services\Incident\Edr;

/**
 * Issue #850 : couverture EDR du parc, quel que soit l'éditeur (PHP pur, sans base).
 *
 * Un ordinateur est couvert si au moins un agent EDR actif, toutes sources confondues, lui est
 * rapproché. Les autres sont « sans agent » (aucun agent rapproché) ou « agent inactif » (des agents
 * rapprochés, aucun actif) : ce sont les écarts à traiter (A.8.7, A.8.16).
 *
 * @phpstan-type Agent array{source: string, computers_id: int, active: bool, last_seen: string|null}
 * @phpstan-type Gap array{state: string, sources: list<string>, last_seen: string|null}
 */
final class EdrFleetRules
{
    public const STATE_NONE = 'none';
    public const STATE_INACTIVE = 'inactive';

    /**
     * @param array<int, true> $computers ordinateurs du parc (identifiant => true)
     * @param list<Agent> $agents agents lus par les sources, rapprochés ou non
     * @return array{computers: int, covered: int, rate: float|null, gaps: array<int, Gap>,
     *     without: int, inactive: int, sources: array<string, array{agents: int, active: int, covered: int}>}
     */
    public static function evaluate(array $computers, array $agents): array
    {
        $active = [];
        $seen = [];
        $sources = [];
        foreach ($agents as $agent) {
            $source = $agent['source'];
            $sources[$source] ??= ['agents' => 0, 'active' => 0, 'computers' => []];
            $sources[$source]['agents']++;
            $sources[$source]['active'] += $agent['active'] ? 1 : 0;
            $id = $agent['computers_id'];
            if (!isset($computers[$id])) {
                continue;
            }
            if ($agent['active']) {
                $active[$id] = true;
                $sources[$source]['computers'][$id] = true;
                continue;
            }
            $seen[$id]['sources'][$source] = true;
            $seen[$id]['last_seen'] = self::latest($seen[$id]['last_seen'] ?? null, $agent['last_seen']);
        }

        $gaps = [];
        foreach (array_keys($computers) as $id) {
            if (isset($active[$id])) {
                continue;
            }
            $gaps[$id] = isset($seen[$id])
                ? [
                    'state'     => self::STATE_INACTIVE,
                    'sources'   => array_keys($seen[$id]['sources']),
                    'last_seen' => $seen[$id]['last_seen'],
                ]
                : ['state' => self::STATE_NONE, 'sources' => [], 'last_seen' => null];
        }
        $inactive = count(array_filter($gaps, static fn (array $gap): bool => $gap['state'] === self::STATE_INACTIVE));

        return [
            'computers' => count($computers),
            'covered'   => count($active),
            'rate'      => self::rate(count($active), count($computers)),
            'gaps'      => $gaps,
            'without'   => count($gaps) - $inactive,
            'inactive'  => $inactive,
            'sources'   => array_map(
                static fn (array $row): array => [
                    'agents'  => $row['agents'],
                    'active'  => $row['active'],
                    'covered' => count($row['computers']),
                ],
                $sources
            ),
        ];
    }

    /** Taux de couverture en %, à une décimale ; null sans ordinateur. */
    public static function rate(int $covered, int $computers): ?float
    {
        return $computers > 0 ? round($covered * 100 / $computers, 1) : null;
    }

    /**
     * Écarts à afficher : agents inactifs d'abord (le poste était protégé), puis sans agent, chacun
     * par identifiant croissant ; $limit au plus.
     *
     * @param array<int, Gap> $gaps
     * @return array<int, Gap>
     */
    public static function ordered(array $gaps, int $limit): array
    {
        uksort($gaps, static function (int $a, int $b) use ($gaps): int {
            $rank = static fn (int $id): int => $gaps[$id]['state'] === self::STATE_INACTIVE ? 0 : 1;

            return [$rank($a), $a] <=> [$rank($b), $b];
        });

        return array_slice($gaps, 0, max(0, $limit), true);
    }

    private static function latest(?string $current, ?string $candidate): ?string
    {
        if ($candidate === null || $candidate === '') {
            return $current;
        }

        return $current === null || strcmp($candidate, $current) > 0 ? $candidate : $current;
    }
}
