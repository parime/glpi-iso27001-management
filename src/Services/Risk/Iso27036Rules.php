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

namespace GlpiPlugin\Grcmanager\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;

/**
 * Issue #1876 : règles du registre ISO/IEC 27036 tenu par entité (NationalRegisterTrait) et des étapes
 * suivies pour chaque fournisseur. PHP pur.
 */
final class Iso27036Rules implements NationalRegisterRules
{
    public const FOLLOWED = 'followed';

    /** Cadre du réglage dans l'onglet Référentiels de la configuration. */
    public const CONFIG_ANCHOR = 'grcmanager-iso27036';

    /** États d'une étape pour un fournisseur : à évaluer, en partie, en place, sans objet. */
    public const STATE_UNKNOWN = '';
    public const STATE_PARTIAL = 'partial';
    public const STATE_MET = 'met';
    public const STATE_NA = 'na';
    public const STATES = [self::STATE_UNKNOWN, self::STATE_PARTIAL, self::STATE_MET, self::STATE_NA];

    /** Fin de contrat annoncée comme proche. */
    public const CONTRACT_END_DAYS = 90;

    /** Contract::renewal de GLPI : tacite reconduction, le contrat continue après son terme. */
    private const TACIT_RENEWAL = 1;

    public static function normalizeCategory(mixed $value): string
    {
        return $value === self::FOLLOWED ? self::FOLLOWED : '';
    }

    public static function inCatalog(array $rows, string $category): array
    {
        $byCode = array_column($rows, null, 'code');
        $kept = [];
        foreach ($category === self::FOLLOWED ? Iso27036Catalog::codes() : [] as $code) {
            if (isset($byCode[$code])) {
                $kept[] = $byCode[$code];
            }
        }

        return $kept;
    }

    public static function registerEntity(array $chain, array $categories): ?int
    {
        foreach ($chain as $entityId) {
            if (($categories[$entityId] ?? '') === self::FOLLOWED) {
                return $entityId;
            }
        }

        return null;
    }

    /**
     * Synthèse, comme les autres registres : total, applicables, taux, retards, sans responsable.
     *
     * @param list<array<string, mixed>> $rows
     * @return array{total: int, applicable: int, not_applicable: int, by_status: array<string, int>,
     *     rate: float|null, done: int, overdue: int, unassigned: int}
     */
    public static function summary(array $rows, string $today): array
    {
        return RecyfRules::summary($rows, $today);
    }

    // ------------------------------------------------------------------
    // Étapes suivies pour un fournisseur
    // ------------------------------------------------------------------

    public static function normalizeState(mixed $value): string
    {
        return is_string($value) && in_array($value, self::STATES, true) ? $value : self::STATE_UNKNOWN;
    }

    /**
     * État et note reçus pour chaque étape présente dans l'envoi ; codes inconnus écartés.
     *
     * @param array<mixed> $states
     * @param array<mixed> $notes
     * @return array<string, array{state: string, comment: string}>
     */
    public static function submitted(array $states, array $notes): array
    {
        $steps = [];
        foreach (Iso27036Catalog::steps() as $code) {
            if (array_key_exists($code, $states)) {
                $steps[$code] = [
                    'state'   => self::normalizeState($states[$code]),
                    'comment' => WeightedQuestionnaire::cleanText($notes[$code] ?? ''),
                ];
            }
        }

        return $steps;
    }

    /**
     * Étapes déclarées sans objet sans dire pourquoi.
     *
     * @param array<string, array{state: string, comment: string}> $steps
     * @return list<string>
     */
    public static function unjustified(array $steps): array
    {
        return array_keys(array_filter(
            $steps,
            static fn (array $step): bool => $step['state'] === self::STATE_NA && $step['comment'] === ''
        ));
    }

    /**
     * Étapes en place sur les étapes qui ont un objet.
     *
     * @param array<string, string> $states étape => état
     * @return array{met: int, applicable: int}
     */
    public static function progress(array $states): array
    {
        $met = 0;
        $applicable = 0;
        foreach (Iso27036Catalog::steps() as $code) {
            $state = self::normalizeState($states[$code] ?? '');
            $met += $state === self::STATE_MET ? 1 : 0;
            $applicable += $state === self::STATE_NA ? 0 : 1;
        }

        return ['met' => $met, 'applicable' => $applicable];
    }

    /**
     * Contrats en cours et prochaine fin. Un contrat sans durée ou à tacite reconduction n'a pas de fin.
     *
     * @param list<array<string, mixed>> $contracts lignes de glpi_contracts
     * @return array{ids: list<int>, end: string|null}
     */
    public static function currentContracts(array $contracts, string $today): array
    {
        $ids = [];
        $next = null;
        foreach ($contracts as $contract) {
            $end = self::contractEnd($contract);
            if ($end !== null && $end < $today) {
                continue;
            }
            $ids[] = (int) ($contract['id'] ?? 0);
            if ($end !== null && ($next === null || $end < $next)) {
                $next = $end;
            }
        }

        return ['ids' => $ids, 'end' => $next];
    }

    /** @param array<string, mixed> $contract */
    private static function contractEnd(array $contract): ?string
    {
        $begin = strtotime((string) ($contract['begin_date'] ?? ''));
        $months = (int) ($contract['duration'] ?? 0);
        if ($begin === false || $months <= 0 || (int) ($contract['renewal'] ?? 0) === self::TACIT_RENEWAL) {
            return null;
        }

        return date('Y-m-d', (int) strtotime("+$months months", $begin));
    }

    /**
     * Ce que les registres disent de chaque étape : signaux (clé, couleur, valeur). Un fait absent de
     * $facts ou null n'est pas lisible (droit, module) : rien n'en est dit. Aucun état n'en découle.
     *
     * @param array{risks?: int, tier?: string|null, evaluation?: string|null, certifications?: int|null,
     *     contracts?: int|null, contract_end?: string|null, review?: string|null,
     *     exit_plan?: bool|null} $facts
     * @return array<string, list<array{key: string, color: string, value: string}>> étape => signaux
     */
    public static function signals(array $facts, string $today): array
    {
        $signal = static fn (string $key, string $color, int|string $value = ''): array => [
            'key' => $key, 'color' => $color, 'value' => (string) $value,
        ];
        $risks = $facts['risks'] ?? 0;
        $signals = array_fill_keys(Iso27036Catalog::steps(), []);
        $signals['2-7.1'][] = $risks > 0 ? $signal('risks', 'green', $risks) : $signal('no_risk', 'yellow');
        $tier = $facts['tier'] ?? null;
        if ($tier !== null) {
            $signals['2-7.1'][] = $tier === '' ? $signal('no_tier', 'yellow') : $signal('tier', 'blue', $tier);
        }

        $evaluation = $facts['evaluation'] ?? null;
        $signals['2-7.2'][] = $evaluation === null
            ? $signal('no_evaluation', 'yellow') : $signal('evaluation', 'green', $evaluation);
        $certifications = $facts['certifications'] ?? null;
        if ($certifications !== null) {
            $color = $certifications > 0 ? 'green' : 'secondary';
            $signals['2-7.2'][] = $signal('certifications', $color, $certifications);
        }

        $contracts = $facts['contracts'] ?? null;
        if ($contracts !== null) {
            $signals['2-7.3'][] = $contracts > 0
                ? $signal('contracts', 'green', $contracts) : $signal('no_contract', 'yellow');
        }

        $review = $facts['review'] ?? null;
        $signals['2-7.4'][] = match (true) {
            $review === null  => $signal('no_review', 'yellow'),
            $review < $today  => $signal('review_overdue', 'red', $review),
            default           => $signal('review', 'green', $review),
        };

        $exitPlan = $facts['exit_plan'] ?? null;
        if ($exitPlan !== null) {
            $signals['2-7.5'][] = $exitPlan ? $signal('exit_plan', 'green') : $signal('no_exit_plan', 'yellow');
        }
        $end = $facts['contract_end'] ?? null;
        if ($end !== null) {
            $limit = date('Y-m-d', (int) strtotime($today . ' +' . self::CONTRACT_END_DAYS . ' days'));
            $signals['2-7.5'][] = $signal('contract_end', $end <= $limit ? 'yellow' : 'blue', $end);
        }

        return $signals;
    }
}
