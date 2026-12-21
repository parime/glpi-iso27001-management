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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Mapping;

use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship as R;
use GlpiPlugin\Grcmanager\Services\Mapping\ProjectionRules as P;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1448 (lot 2) : niveau déduit d'une exigence cible à partir des exigences sources reliées.
 * Codes et niveaux seulement, aucun libellé traduit.
 */
final class ProjectionRulesTest extends TestCase
{
    /**
     * @return array{applicable: bool, implementation_status: string, evidence: string|null, label: string}
     */
    private static function state(string $status, ?string $evidence = null, bool $applicable = true): array
    {
        return ['applicable' => $applicable, 'implementation_status' => $status, 'evidence' => $evidence,
            'label' => $status];
    }

    /**
     * @return array{target_code: string, source_code: string, relationship: string, mapping_id: int,
     *     mapping_name: string}
     */
    private static function pair(string $target, string $source, string $relationship): array
    {
        return ['target_code' => $target, 'source_code' => $source, 'relationship' => $relationship,
            'mapping_id' => 1, 'mapping_name' => 'Table fictive'];
    }

    public function testEachLevelIsDeducedFromTheLinkedSourceRequirements(): void
    {
        $targets = ['T-1' => 'Un', 'T-2' => 'Deux', 'T-3' => 'Trois', 'T-4' => 'Quatre', 'T-5' => 'Cinq',
            'T-6' => 'Six', 'T-7' => 'Sept'];
        $pairs = [
            self::pair('T-1', 'A.5.1', R::EQUIVALENT),
            self::pair('T-2', 'A.5.2', R::PARTIAL),
            self::pair('T-3', 'A.5.3', R::SOURCE_IN_TARGET),
            self::pair('T-4', 'A.5.4', R::SOURCE_IN_TARGET),
            self::pair('T-5', 'A.5.99', R::EQUIVALENT),
            self::pair('t-6', 'a.5.1', R::TARGET_IN_SOURCE),
        ];
        $states = [
            'A.5.1' => self::state('implemented', P::EVIDENCE_PROVEN),
            'A.5.2' => self::state('verified'),
            'A.5.3' => self::state('not_started'),
            'A.5.4' => self::state('not_started', null, false),
        ];

        $result = P::project($targets, $pairs, $states);
        $levels = array_column($result['rows'], 'level', 'code');

        $this->assertSame([
            'T-1' => P::LEVEL_MET,
            'T-2' => P::LEVEL_PARTIAL,
            'T-3' => P::LEVEL_NOT_MET,
            'T-4' => P::LEVEL_NOT_APPLICABLE,
            'T-5' => P::LEVEL_UNKNOWN,
            'T-6' => P::LEVEL_PARTIAL,
            'T-7' => P::LEVEL_NONE,
        ], $levels, 'Une exigence incluse dans la cible (T-6) ne la satisfait pas en entier ; casse ignorée.');
        $this->assertSame(P::EVIDENCE_PROVEN, $result['rows'][0]['evidence']);
        $this->assertSame('A.5.1', $result['rows'][5]['sources'][0]['code'], 'Code officiel de la source.');
        $this->assertSame(
            ['compliant', 'partial', 'non_compliant', 'not_applicable', '', 'partial', ''],
            array_column($result['rows'], 'custom_status')
        );
        $this->assertSame(1, $result['counts'][P::LEVEL_MET]);
        $this->assertSame(2, $result['counts'][P::LEVEL_PARTIAL]);
        $this->assertSame(P::LEVELS, array_keys($result['counts']));
    }

    public function testAFullCoverBeatsAPartialLinkAndTargetsOnlyKnownFromTheTableAreListed(): void
    {
        $result = P::project([], [
            self::pair('X-1', 'S-1', R::PARTIAL),
            self::pair('X-1', 'S-2', R::EQUIVALENT),
        ], [
            'S-1' => self::state('not_started'),
            'S-2' => self::state('implemented', P::EVIDENCE_EXPIRED),
        ]);

        $this->assertSame(['X-1'], array_column($result['rows'], 'code'));
        $this->assertSame(P::LEVEL_MET, $result['rows'][0]['level']);
        $this->assertSame(P::EVIDENCE_EXPIRED, $result['rows'][0]['evidence']);
        $this->assertCount(2, $result['rows'][0]['sources']);
    }

    public function testEvidenceAndNotApplicableEdgeCases(): void
    {
        $covers = static fn (array $state): array => ['covers' => true, 'state' => $state];
        $partial = static fn (array $state): array => ['covers' => false, 'state' => $state];

        $this->assertSame(['level' => P::LEVEL_MET, 'evidence' => null], P::deduce([
            $covers(self::state('implemented')),
            $covers(self::state('implemented', P::EVIDENCE_NONE)),
        ]), 'Preuve non suivie préférée à une preuve absente.');
        $withoutProof = P::deduce([$covers(self::state('verified', P::EVIDENCE_NONE))]);
        $this->assertSame(P::EVIDENCE_NONE, $withoutProof['evidence']);
        $this->assertSame(
            P::LEVEL_UNKNOWN,
            P::deduce([$partial(self::state('implemented', null, false))])['level'],
            'Une source partielle non applicable ne rend pas la cible non applicable.'
        );
        $this->assertSame(P::LEVEL_UNKNOWN, P::deduce([['covers' => true, 'state' => null]])['level']);
        $this->assertSame(P::LEVEL_PARTIAL, P::deduce([$covers(self::state('in_progress'))])['level']);
    }
}
