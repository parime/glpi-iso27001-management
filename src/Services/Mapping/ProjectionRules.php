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

namespace GlpiPlugin\Grcmanager\Services\Mapping;

/**
 * Issue #1448 (lot 2) : projection de l'évaluation d'un référentiel A sur un référentiel B à travers
 * les tables de correspondance importées. Pour chaque exigence de B, le niveau est déduit de l'état
 * des exigences de A qui lui sont reliées, et chaque déduction garde sa source (exigence de A,
 * relation, table). Règles, volontairement prudentes :
 *
 * - « satisfaite » seulement si une exigence de A qui couvre entièrement celle de B (relation
 *   équivalente, ou B incluse dans A) est mise en œuvre ou vérifiée et applicable ;
 * - « partielle » si une exigence reliée applicable est faite ou en cours sans couvrir B en entier ;
 * - « non satisfaite » si les exigences reliées applicables ne sont pas commencées ;
 * - « non applicable » si toutes les exigences reliées évaluées sont non applicables et que l'une
 *   d'elles couvre B entièrement ;
 * - « inconnue » si les exigences reliées n'ont pas d'état dans A (non évaluées) ;
 * - « sans correspondance » si aucune table ne relie l'exigence de B à A.
 *
 * Aucune base de données ici : l'état des exigences de A et les couples sont fournis par
 * FrameworkProjection.
 */
final class ProjectionRules
{
    public const LEVEL_MET            = 'met';
    public const LEVEL_PARTIAL        = 'partial';
    public const LEVEL_NOT_MET        = 'not_met';
    public const LEVEL_NOT_APPLICABLE = 'not_applicable';
    public const LEVEL_UNKNOWN        = 'unknown';
    public const LEVEL_NONE           = 'none';

    public const LEVELS = [
        self::LEVEL_MET,
        self::LEVEL_PARTIAL,
        self::LEVEL_NOT_MET,
        self::LEVEL_NOT_APPLICABLE,
        self::LEVEL_UNKNOWN,
        self::LEVEL_NONE,
    ];

    public const EVIDENCE_PROVEN  = 'proven';
    public const EVIDENCE_EXPIRED = 'expired';
    public const EVIDENCE_NONE    = 'none';

    private const DONE = ['implemented', 'verified'];

    /** Statut d'auto-évaluation proposé pour une exigence de référentiel personnalisé. */
    private const CUSTOM_STATUS = [
        self::LEVEL_MET            => 'compliant',
        self::LEVEL_PARTIAL        => 'partial',
        self::LEVEL_NOT_MET        => 'non_compliant',
        self::LEVEL_NOT_APPLICABLE => 'not_applicable',
    ];

    /**
     * @param array<string, string> $targets exigences de B, code => intitulé, dans l'ordre d'affichage
     * @param list<array{target_code: string, source_code: string, relationship: string,
     *     mapping_id: int, mapping_name: string}> $pairs couples A-B, relation vue depuis l'exigence de B
     * @param array<string, array{applicable: bool, implementation_status: string, evidence: string|null,
     *     label: string}> $states état des exigences évaluées de A, par code
     * @return array{rows: list<array<string, mixed>>, counts: array<string, int>}
     */
    public static function project(array $targets, array $pairs, array $states): array
    {
        $stateIndex = [];
        foreach ($states as $code => $state) {
            $stateIndex[mb_strtolower((string) $code)] = ['code' => (string) $code] + $state;
        }
        $byTarget = [];
        foreach ($pairs as $pair) {
            $byTarget[mb_strtolower($pair['target_code'])][] = $pair;
        }
        // Exigences de B absentes de la liste connue mais citées par une table (référentiel sans liste).
        $knownTargets = array_flip(array_map(
            static fn (int|string $code): string => mb_strtolower((string) $code),
            array_keys($targets)
        ));
        foreach ($pairs as $pair) {
            if (!isset($knownTargets[mb_strtolower($pair['target_code'])])) {
                $targets[$pair['target_code']] = '';
                $knownTargets[mb_strtolower($pair['target_code'])] = true;
            }
        }

        $rows = [];
        $counts = array_fill_keys(self::LEVELS, 0);
        foreach ($targets as $code => $title) {
            $code = (string) $code;
            $sources = [];
            foreach ($byTarget[mb_strtolower($code)] ?? [] as $pair) {
                $state = $stateIndex[mb_strtolower($pair['source_code'])] ?? null;
                $sources[] = [
                    'code'         => $state['code'] ?? $pair['source_code'],
                    'relationship' => $pair['relationship'],
                    'covers'       => MappingRelationship::coversFully($pair['relationship']),
                    'state'        => $state,
                    'mapping_id'   => $pair['mapping_id'],
                    'mapping_name' => $pair['mapping_name'],
                ];
            }
            $deduced = self::deduce($sources);
            $counts[$deduced['level']]++;
            $rows[] = [
                'code'          => $code,
                'title'         => (string) $title,
                'level'         => $deduced['level'],
                'evidence'      => $deduced['evidence'],
                'custom_status' => self::CUSTOM_STATUS[$deduced['level']] ?? '',
                'sources'       => $sources,
            ];
        }

        return ['rows' => $rows, 'counts' => $counts];
    }

    /**
     * Niveau d'une exigence de B et état de preuve de la déduction (null : preuve non suivie dans A).
     *
     * @param list<array{covers: bool, state: array<string, mixed>|null}> $sources
     * @return array{level: string, evidence: string|null}
     */
    public static function deduce(array $sources): array
    {
        if ($sources === []) {
            return ['level' => self::LEVEL_NONE, 'evidence' => null];
        }
        $known = array_values(array_filter($sources, static fn (array $s): bool => $s['state'] !== null));
        if ($known === []) {
            return ['level' => self::LEVEL_UNKNOWN, 'evidence' => null];
        }
        $applicable = array_values(array_filter(
            $known,
            static fn (array $s): bool => (bool) $s['state']['applicable']
        ));
        if ($applicable === []) {
            $covered = array_filter($known, static fn (array $s): bool => $s['covers']);

            $level = $covered !== [] ? self::LEVEL_NOT_APPLICABLE : self::LEVEL_UNKNOWN;

            return ['level' => $level, 'evidence' => null];
        }
        $met = array_values(array_filter(
            $applicable,
            static fn (array $s): bool => $s['covers'] && self::isDone($s['state'])
        ));
        if ($met !== []) {
            return ['level' => self::LEVEL_MET, 'evidence' => self::bestEvidence($met)];
        }
        foreach ($applicable as $source) {
            if (self::isDone($source['state']) || $source['state']['implementation_status'] === 'in_progress') {
                return ['level' => self::LEVEL_PARTIAL, 'evidence' => null];
            }
        }

        return ['level' => self::LEVEL_NOT_MET, 'evidence' => null];
    }

    /** @param array<string, mixed> $state */
    private static function isDone(array $state): bool
    {
        return in_array((string) $state['implementation_status'], self::DONE, true);
    }

    /**
     * Meilleure preuve des exigences qui satisfont B : prouvée, sinon non suivie (null), sinon
     * expirée, sinon absente.
     *
     * @param list<array{state: array<string, mixed>}> $sources
     */
    private static function bestEvidence(array $sources): ?string
    {
        $evidences = array_map(static fn (array $s): mixed => $s['state']['evidence'] ?? null, $sources);
        foreach ([self::EVIDENCE_PROVEN, null, self::EVIDENCE_EXPIRED] as $wanted) {
            if (in_array($wanted, $evidences, true)) {
                return $wanted;
            }
        }

        return self::EVIDENCE_NONE;
    }
}
