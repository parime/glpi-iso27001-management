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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Audit;

use GlpiPlugin\Grcmanager\Services\Audit\WorksheetReviewRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1905 : règles de relecture des feuilles de travail d'un audit.
 */
final class WorksheetReviewRulesTest extends TestCase
{
    private const ALICE = 10;
    private const BOB = 11;
    private const CHLOE = 12;

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function line(array $extra = []): array
    {
        return $extra + [
            'id' => 7, 'result' => 'compliant', 'question' => 'Question', 'evidence' => 'Preuve', 'comment' => null,
            'users_id_auditee' => self::CHLOE, 'plugin_grcmanager_nonconformities_id' => 0, 'code' => 'P-1',
            'label' => 'Point', 'users_id_preparer' => self::ALICE, 'users_id_reviewer' => 0, 'date_review' => null,
        ];
    }

    public function testOnlyAnotherTeamAuditorReviews(): void
    {
        $line = $this->line();
        $by = [self::ALICE];
        self::assertNull(Rules::refusal($line, $by, self::BOB, true, false));
        self::assertSame(Rules::REFUSED_PREPARER, Rules::refusal($line, $by, self::ALICE, true, false));
        self::assertSame(Rules::REFUSED_TEAM, Rules::refusal($line, $by, self::BOB, false, false));
        self::assertSame(Rules::REFUSED_TEAM, Rules::refusal($line, $by, 0, true, false));
        self::assertSame(Rules::REFUSED_IMPERSONATION, Rules::refusal($line, $by, self::BOB, true, true));
        self::assertSame(Rules::REFUSED_AUDITEE, Rules::refusal($line, $by, self::CHLOE, true, false));
        self::assertSame(Rules::REFUSED_NO_PREPARER, Rules::refusal($line, [], self::BOB, true, false));
    }

    public function testEveryContributorIsRefusedNotOnlyTheFirst(): void
    {
        $by = [self::ALICE, self::BOB];
        self::assertSame(Rules::REFUSED_PREPARER, Rules::refusal($this->line(), $by, self::ALICE, true, false));
        self::assertSame(Rules::REFUSED_PREPARER, Rules::refusal($this->line(), $by, self::BOB, true, false));
    }

    public function testStatesAndWhatCanBeReviewed(): void
    {
        self::assertSame(Rules::STATE_TO_REVIEW, Rules::state($this->line()));
        $empty = $this->line(['result' => 'not_audited']);
        self::assertSame(Rules::STATE_TODO, Rules::state($empty));
        self::assertSame(Rules::REFUSED_EMPTY, Rules::refusal($empty, [self::ALICE], self::BOB, true, false));
        $explained = $this->line(['result' => 'not_audited', 'comment' => 'Site fermé']);
        self::assertNull(Rules::refusal($explained, [self::ALICE], self::BOB, true, false));

        // Un seul des deux champs suffit à figer la feuille.
        foreach ([['date_review' => '2027-03-15 10:00:00'], ['users_id_reviewer' => self::BOB]] as $extra) {
            $line = $this->line($extra);
            self::assertSame(Rules::STATE_REVIEWED, Rules::state($line));
            self::assertSame(Rules::REFUSED_ALREADY, Rules::refusal($line, [self::ALICE], self::BOB, true, false));
        }
    }

    public function testContribution(): void
    {
        $line = $this->line();
        self::assertFalse(Rules::isContribution($line, ['comment' => '', 'result' => 'compliant'], [2, 1], [1, 2]));
        self::assertTrue(Rules::isContribution($line, ['comment' => 'Ajout'], [], []));
        self::assertTrue(Rules::isContribution($line, ['result' => 'not_audited'], [], []));
        self::assertTrue(Rules::isContribution($line, [], [1], []));
        self::assertTrue(Rules::isContribution($line, ['question' => 'Autre'], [], []), 'feuille renseignée');

        $planned = $this->line(['result' => 'not_audited', 'evidence' => '']);
        self::assertFalse(Rules::isContribution($planned, ['question' => 'Autre'], [], []), 'préparation');
        self::assertTrue(Rules::isContribution($planned, ['evidence' => 'Extrait'], [], []));
        self::assertTrue(Rules::isContribution(['comment' => 'Vu'] + $planned, ['question' => 'Autre'], [], []));
    }

    public function testFingerprintFollowsTheContentOnly(): void
    {
        $print = Rules::fingerprint($this->line(), [2, 1]);
        self::assertSame($print, Rules::fingerprint($this->line(['date_mod' => 'x']), [1, 2]));
        self::assertNotSame($print, Rules::fingerprint($this->line(), [1]));
        self::assertNotSame($print, Rules::fingerprint($this->line(['result' => 'nc_major']), [1, 2]));
        self::assertNotSame($print, Rules::fingerprint($this->line(['id' => 8]), [1, 2]));
    }

    public function testClosure(): void
    {
        self::assertTrue(Rules::isClosure('in_progress', 'completed'));
        self::assertTrue(Rules::isClosure('cancelled', 'completed'));
        self::assertFalse(Rules::isClosure('completed', 'completed'));
        self::assertFalse(Rules::isClosure('in_progress', 'cancelled'));
    }
}
