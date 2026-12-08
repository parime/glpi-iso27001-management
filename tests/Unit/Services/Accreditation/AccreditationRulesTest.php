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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Accreditation;

use GlpiPlugin\Grcmanager\Services\Accreditation\AccreditationRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #547 : dossier d'homologation (RGS, PSSIE) : valeurs acceptées, échéance, état calculé,
 * rappel de renouvellement, écarts avant la soumission et contrôle de la décision, sur des dossiers
 * fictifs.
 */
final class AccreditationRulesTest extends TestCase
{
    public function testSanitizeKeepsOnlyKnownValues(): void
    {
        $this->assertSame('pssie', Rules::sanitizeFramework('pssie'));
        $this->assertSame('rgs', Rules::sanitizeFramework('<script>'));
        $this->assertSame('draft', Rules::sanitizeStatus('bogus'));
        $this->assertSame(60, Rules::sanitizeMonths(999));
        $this->assertSame(12, Rules::sanitizeMonths(36, Rules::STATUS_PROVISIONAL));
        $this->assertSame(0, Rules::sanitizeMonths('abc'));
        $this->assertSame(36, Rules::sanitizeDefaultMonths(0));
        $this->assertSame(90, Rules::sanitizeReminderDays(null));
        $this->assertSame(365, Rules::sanitizeReminderDays(5000));
        $this->assertSame(0, Rules::sanitizeReminderDays(-4));
        $this->assertNull(Rules::sanitizeDate('2099-02-30'));
        $this->assertSame('2099-02-28', Rules::sanitizeDate('2099-02-28 10:00:00'));
    }

    public function testExpiryDateKeepsTheEndOfTheMonth(): void
    {
        $this->assertSame('2102-03-15', Rules::expiryDate('2099-03-15', 36));
        $this->assertSame('2099-02-28', Rules::expiryDate('2099-01-31', 1));
        $this->assertSame('2096-02-29', Rules::expiryDate('2096-01-31', 1));
        $this->assertNull(Rules::expiryDate('2099-01-31', 0));
        $this->assertNull(Rules::expiryDate('not a date', 12));
        $this->assertSame('2099-03-02', Rules::reminderDate('2099-05-31', 90));
    }

    public function testStateIsComputedFromTheExpiryDate(): void
    {
        $this->assertSame(Rules::STATE_DRAFT, Rules::state('draft', null, '2099-06-01', 90));
        $this->assertSame(Rules::STATE_SUBMITTED, Rules::state('submitted', null, '2099-06-01', 90));
        $this->assertSame(Rules::STATE_REFUSED, Rules::state('refused', '2099-01-01', '2099-06-01', 90));
        $this->assertSame(Rules::STATE_VALID, Rules::state('accredited', '2100-06-01', '2099-06-01', 90));
        $this->assertSame(Rules::STATE_EXPIRING, Rules::state('accredited', '2099-07-01', '2099-06-01', 90));
        $this->assertSame(Rules::STATE_EXPIRING, Rules::state('provisional', '2099-06-01', '2099-06-01', 0));
        $this->assertSame(Rules::STATE_EXPIRED, Rules::state('accredited', '2099-05-31', '2099-06-01', 90));
        $this->assertSame(Rules::STATE_VALID, Rules::state('accredited', null, '2099-06-01', 90));
    }

    public function testReminderOnlyOncePerDossier(): void
    {
        $this->assertTrue(Rules::reminderDue('accredited', '2099-07-01', false, '2099-06-01', 90));
        $this->assertFalse(Rules::reminderDue('accredited', '2099-07-01', true, '2099-06-01', 90));
        $this->assertFalse(Rules::reminderDue('accredited', '2100-07-01', false, '2099-06-01', 90));
        $this->assertTrue(Rules::reminderDue('provisional', '2099-01-01', false, '2099-06-01', 90));
        $this->assertFalse(Rules::reminderDue('refused', '2099-01-01', false, '2099-06-01', 90));
    }

    public function testGapsBlockTheSubmission(): void
    {
        $complete = [
            'appliances_id' => 3, 'users_id_authority' => 7, 'plugin_grcmanager_ebiosstudies_id' => 0,
            'scope' => 'Portail fictif',
        ];
        $this->assertSame([], Rules::gaps($complete, 2));
        $this->assertSame([Rules::GAP_NO_RISK_ANALYSIS], Rules::gaps($complete, 0));
        $this->assertSame([], Rules::gaps(['plugin_grcmanager_ebiosstudies_id' => 4] + $complete, 0));
        $this->assertSame(
            [Rules::GAP_NO_APPLIANCE, Rules::GAP_NO_AUTHORITY, Rules::GAP_NO_RISK_ANALYSIS, Rules::GAP_NO_SCOPE],
            Rules::gaps([], 0)
        );
        $this->assertTrue(Rules::canSubmit('draft'));
        $this->assertTrue(Rules::canSubmit('refused'));
        $this->assertFalse(Rules::canSubmit('submitted'));
        $this->assertFalse(Rules::canSubmit('accredited'));
    }

    public function testDecisionNeedsASubmittedDossierADateAndADuration(): void
    {
        $this->assertSame([], Rules::validateDecision('submitted', 'accredited', '2099-06-01', 36));
        $this->assertSame([], Rules::validateDecision('submitted', 'refused', '2099-06-01', 0));
        $this->assertSame(['not_submitted'], Rules::validateDecision('draft', 'accredited', '2099-06-01', 36));
        $this->assertSame(['decision_unknown'], Rules::validateDecision('submitted', 'draft', '2099-06-01', 0));
        $this->assertSame(['date_required'], Rules::validateDecision('submitted', 'refused', '', 0));
        $this->assertSame(['months_required'], Rules::validateDecision('submitted', 'provisional', '2099-06-01', 0));
    }

    public function testAcceptedRisksAndCounts(): void
    {
        $this->assertTrue(Rules::isAcceptedRisk(['treatment' => 'accept', 'status' => 'identified']));
        $this->assertTrue(Rules::isAcceptedRisk(['treatment' => 'mitigate', 'status' => 'accepted']));
        $this->assertFalse(Rules::isAcceptedRisk(['treatment' => 'mitigate', 'status' => 'in_treatment']));

        $counts = Rules::countByState([
            ['status' => 'accredited', 'expiry_date' => '2100-01-01'],
            ['status' => 'accredited', 'expiry_date' => '2099-01-01'],
            ['status' => 'provisional', 'expiry_date' => '2099-06-15'],
            ['status' => 'submitted', 'expiry_date' => null],
        ], '2099-06-01', 90);
        $this->assertSame(1, $counts[Rules::STATE_VALID]);
        $this->assertSame(1, $counts[Rules::STATE_EXPIRED]);
        $this->assertSame(1, $counts[Rules::STATE_EXPIRING]);
        $this->assertSame(1, $counts[Rules::STATE_SUBMITTED]);
        $this->assertSame(0, $counts[Rules::STATE_DRAFT]);
    }
}
