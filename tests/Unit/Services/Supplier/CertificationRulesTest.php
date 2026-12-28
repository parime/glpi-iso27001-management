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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Supplier;

use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Supplier\CertificationRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1867 : registre des certifications et pièces de sécurité d'un fournisseur.
 */
final class CertificationRulesTest extends TestCase
{
    private const TODAY = '2026-06-15';

    public function testEntryErrors(): void
    {
        $this->assertSame([], Rules::errors(['type' => 'iso27001']));
        $this->assertSame(['type'], Rules::errors(['type' => 'forged']));
        $this->assertSame(['type'], Rules::errors(['type' => Rules::TYPE_SECNUMCLOUD]), 'cadre dédié (#1813)');
        $this->assertSame(['name'], Rules::errors(['type' => 'other', 'name' => ' ']));
        $this->assertSame(
            ['date'],
            Rules::errors(['type' => 'hds', 'issue_date' => 'x', 'valid_until' => '2026-02-30'])
        );
        $this->assertSame(
            ['period'],
            Rules::errors(['type' => 'hds', 'issue_date' => '2026-02-02', 'valid_until' => '2026-02-01'])
        );
    }

    public function testTheStateCombinesValidityAndScope(): void
    {
        $this->assertSame(Rules::PIECE_OK, Rules::rowState(['valid_until' => null], self::TODAY));
        $this->assertSame(Rules::PIECE_OK, Rules::rowState(['valid_until' => '2027-01-01'], self::TODAY));
        $this->assertSame(Rules::PIECE_EXPIRING, Rules::rowState(['valid_until' => self::TODAY], self::TODAY));
        $this->assertSame(Rules::PIECE_EXPIRED, Rules::rowState(['valid_until' => '2026-06-14'], self::TODAY));
        foreach ([Rules::COVERAGE_PARTIAL, Rules::COVERAGE_NONE] as $coverage) {
            $this->assertSame(
                Rules::PIECE_SCOPE_GAP,
                Rules::rowState(['valid_until' => '2027-01-01', 'scope_coverage' => $coverage], self::TODAY)
            );
        }
        $this->assertSame(
            Rules::PIECE_EXPIRED,
            Rules::rowState(['valid_until' => '2026-01-01', 'scope_coverage' => 'none'], self::TODAY)
        );
    }

    public function testTheBestDocumentOfTheRegisterAnswersEachRequirement(): void
    {
        $required = [Rules::DOCUMENT_INSURANCE, Rules::DOCUMENT_CERTIFICATE, Rules::DOCUMENT_SOC2, 'forged'];
        $pieces = Rules::pieces($required, [
            ['type' => 'iso27001', 'valid_until' => '2026-01-01'],
            ['type' => 'hds', 'valid_until' => '2027-01-01'],
            ['type' => 'soc2_report', 'valid_until' => '2027-01-01', 'scope_coverage' => 'none'],
            ['type' => 'security_plan'],
        ], self::TODAY);
        $this->assertSame([
            Rules::DOCUMENT_CERTIFICATE => Rules::PIECE_OK,
            Rules::DOCUMENT_SOC2        => Rules::PIECE_SCOPE_GAP,
            Rules::DOCUMENT_INSURANCE   => Rules::PIECE_MISSING,
        ], $pieces);
        $this->assertSame([Rules::DOCUMENT_SOC2, Rules::DOCUMENT_INSURANCE], Rules::toRequest($pieces));
        $this->assertSame([], Rules::pieces([], [['type' => 'iso27001']], self::TODAY));
    }

    public function testTheReminderUsesTheEvidenceDelayOncePerDate(): void
    {
        $limit = date('Y-m-d', (int) strtotime(self::TODAY . ' +' . EvidenceValidity::WARNING_DAYS . ' days'));
        $after = date('Y-m-d', (int) strtotime($limit . ' +1 day'));
        $this->assertTrue(Rules::reminderDue($limit, 0, self::TODAY));
        $this->assertTrue(Rules::reminderDue('2026-01-01', 0, self::TODAY));
        $this->assertFalse(Rules::reminderDue($after, 0, self::TODAY));
        $this->assertFalse(Rules::reminderDue($limit, 12, self::TODAY));
        $this->assertFalse(Rules::reminderDue(null, 0, self::TODAY));
    }

    public function testASecNumCloudQualificationCountsAsACertificate(): void
    {
        $this->assertNull(Rules::fromSecNumCloud(['is_qualified' => 0, 'suppliers_id' => 4]));
        $row = Rules::fromSecNumCloud([
            'is_qualified' => '1', 'suppliers_id' => '4', 'service' => 'IaaS', 'qualification_end' => '2027-01-01',
        ]);
        $this->assertNotNull($row);
        $this->assertSame(4, $row['suppliers_id']);
        $this->assertSame(
            [Rules::DOCUMENT_CERTIFICATE => Rules::PIECE_OK],
            Rules::pieces([Rules::DOCUMENT_CERTIFICATE], [$row], self::TODAY)
        );
    }
}
