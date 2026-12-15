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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Quality;

use GlpiPlugin\Grcmanager\Services\Quality\NonconformingOutputRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1507 (lot 5) : règles des éléments de sortie non conformes (ISO 9001, 8.7) : statuts,
 * passages de statut, décision complète, dates, notification de la personne habilitée.
 */
final class NonconformingOutputRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testStatusAndDecisionAreNormalised(): void
    {
        $this->assertSame(Rules::STATUS_OPEN, Rules::status(null));
        $this->assertSame(Rules::STATUS_OPEN, Rules::status('unknown'));
        $this->assertSame(Rules::STATUS_DECIDED, Rules::status('decided'));
        $this->assertSame(Rules::STATUS_CLOSED, Rules::status('closed'));
        $this->assertSame('', Rules::decision(null));
        $this->assertSame('', Rules::decision('burn'));
        $this->assertSame(Rules::DECISION_SCRAP, Rules::decision('scrap'));
        $this->assertSame('2026-03-01', Rules::date('2026-03-01 10:00:00'));
        $this->assertNull(Rules::date('2026-02-30'));
    }

    public function testTransitions(): void
    {
        $this->assertTrue(Rules::canTransition(Rules::STATUS_OPEN, Rules::STATUS_OPEN));
        $this->assertTrue(Rules::canTransition(Rules::STATUS_OPEN, Rules::STATUS_DECIDED));
        $this->assertFalse(Rules::canTransition(Rules::STATUS_OPEN, Rules::STATUS_CLOSED));
        $this->assertTrue(Rules::canTransition(Rules::STATUS_DECIDED, Rules::STATUS_CLOSED));
        $this->assertTrue(Rules::canTransition(Rules::STATUS_DECIDED, Rules::STATUS_OPEN));
        $this->assertTrue(Rules::canTransition(Rules::STATUS_CLOSED, Rules::STATUS_DECIDED));
        $this->assertFalse(Rules::canTransition(Rules::STATUS_CLOSED, Rules::STATUS_OPEN));
        $this->assertTrue(Rules::canTransition(Rules::STATUS_CLOSED, Rules::STATUS_CLOSED));
    }

    public function testADecisionMustBeCompleteBeforeDecidedOrClosed(): void
    {
        $this->assertSame([], Rules::missing(Rules::STATUS_OPEN, []));
        $this->assertSame(
            [Rules::MISSING_DECISION, Rules::MISSING_DECIDER, Rules::MISSING_DECISION_DATE],
            Rules::missing(Rules::STATUS_DECIDED, [])
        );
        $complete = ['decision' => Rules::DECISION_REWORK, 'users_id_decision' => 4, 'decision_date' => self::TODAY];
        $this->assertSame([], Rules::missing(Rules::STATUS_DECIDED, $complete));
        $this->assertSame([], Rules::missing(Rules::STATUS_CLOSED, $complete));

        // Dérogation : justification et client informé.
        $concession = ['decision' => Rules::DECISION_CONCESSION] + $complete;
        $this->assertSame(
            [Rules::MISSING_JUSTIFICATION, Rules::MISSING_CUSTOMER],
            Rules::missing(Rules::STATUS_DECIDED, $concession)
        );
        $this->assertSame([], Rules::missing(
            Rules::STATUS_CLOSED,
            ['justification' => 'Accord ecrit', 'customer_informed' => 1] + $concession
        ));
        // Rappel : client informé ; autre : justification.
        $this->assertSame(
            [Rules::MISSING_CUSTOMER],
            Rules::missing(Rules::STATUS_DECIDED, ['decision' => Rules::DECISION_RECALL] + $complete)
        );
        $this->assertSame(
            [Rules::MISSING_JUSTIFICATION],
            Rules::missing(
                Rules::STATUS_DECIDED,
                ['decision' => Rules::DECISION_OTHER, 'justification' => ' '] + $complete
            )
        );
        $this->assertTrue(Rules::needsJustification(Rules::DECISION_CONCESSION));
        $this->assertFalse(Rules::needsJustification(Rules::DECISION_SCRAP));
        $this->assertTrue(Rules::needsCustomer(Rules::DECISION_RECALL));
        $this->assertFalse(Rules::needsCustomer(Rules::DECISION_REWORK));
    }

    public function testDates(): void
    {
        $this->assertSame('', Rules::dateError(null, null, self::TODAY));
        $this->assertSame('', Rules::dateError('2026-03-01', '2026-03-10', self::TODAY));
        $this->assertSame('detection_future', Rules::dateError('2026-03-11', null, self::TODAY));
        $this->assertSame('decision_future', Rules::dateError('2026-03-01', '2026-04-01', self::TODAY));
        $this->assertSame('decision_before_detection', Rules::dateError('2026-03-05', '2026-03-01', self::TODAY));
    }

    public function testTheDeciderIsNotifiedWhenADecisionBecomesExpected(): void
    {
        $this->assertTrue(Rules::awaitsDecision(Rules::STATUS_OPEN, 3));
        $this->assertFalse(Rules::awaitsDecision(Rules::STATUS_OPEN, 0));
        $this->assertFalse(Rules::awaitsDecision(Rules::STATUS_DECIDED, 3));

        // Création avec une personne habilitée ; sans personne : rien.
        $this->assertTrue(Rules::shouldNotify(true, '', 0, Rules::STATUS_OPEN, 3));
        $this->assertFalse(Rules::shouldNotify(true, '', 0, Rules::STATUS_OPEN, 0));
        // Modification sans changement : rien ; personne changée : oui.
        $this->assertFalse(Rules::shouldNotify(false, Rules::STATUS_OPEN, 3, Rules::STATUS_OPEN, 3));
        $this->assertTrue(Rules::shouldNotify(false, Rules::STATUS_OPEN, 3, Rules::STATUS_OPEN, 5));
        // Décision revue (retour au statut ouvert) : oui ; décision prise : rien.
        $this->assertTrue(Rules::shouldNotify(false, Rules::STATUS_DECIDED, 3, Rules::STATUS_OPEN, 3));
        $this->assertFalse(Rules::shouldNotify(false, Rules::STATUS_OPEN, 3, Rules::STATUS_DECIDED, 3));
    }

    public function testOpenOutputsAndStyles(): void
    {
        $this->assertTrue(Rules::isOpen(Rules::STATUS_OPEN));
        $this->assertTrue(Rules::isOpen(Rules::STATUS_DECIDED));
        $this->assertFalse(Rules::isOpen(Rules::STATUS_CLOSED));
        foreach (Rules::STATUSES as $status) {
            $this->assertNotSame('', Rules::statusStyle($status)['icon']);
        }
        foreach (array_merge(Rules::DECISIONS, ['']) as $decision) {
            $style = Rules::decisionStyle($decision);
            $this->assertStringStartsWith('ti-', $style['icon']);
            $this->assertNotSame('', $style['color']);
        }
    }
}
