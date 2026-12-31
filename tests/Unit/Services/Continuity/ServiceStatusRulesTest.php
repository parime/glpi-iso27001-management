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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Continuity;

use GlpiPlugin\Grcmanager\Services\Continuity\ServiceStatusRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #862 : états des services, message, services affichés, Problème résolu, suggestion des sondes.
 */
final class ServiceStatusRulesTest extends TestCase
{
    public function testUnknownStatusFallsBackToOperationalAndOutagesComeFirst(): void
    {
        $this->assertSame(Rules::OUTAGE, Rules::normalizeStatus('outage'));
        $this->assertSame(Rules::OPERATIONAL, Rules::normalizeStatus('broken'));
        $this->assertSame(Rules::OPERATIONAL, Rules::normalizeStatus(['outage']));
        $this->assertSame(0, Rules::rank(Rules::OUTAGE));
        $this->assertSame(3, Rules::rank(Rules::OPERATIONAL));
        $this->assertLessThan(Rules::rank(Rules::MAINTENANCE), Rules::rank(Rules::DEGRADED));
        $this->assertTrue(Rules::isDisrupted(Rules::MAINTENANCE));
        $this->assertFalse(Rules::isDisrupted(Rules::OPERATIONAL));
    }

    public function testMessageIsOneShortLine(): void
    {
        $this->assertSame('Mail is slow. We are on it.', Rules::normalizeMessage("  Mail is slow.\n\tWe are on it.  "));
        $this->assertSame('', Rules::normalizeMessage(['x']));
        $this->assertSame(Rules::MESSAGE_MAX, mb_strlen(Rules::normalizeMessage(str_repeat('é', 400))));
    }

    public function testShownServicesAreUniquePositiveIds(): void
    {
        $this->assertSame([3, 7], Rules::parseIds('[7, "3", 7, -1, 0, "x"]'));
        $this->assertSame([2, 5], Rules::parseIds(['5', 2, '5']));
        $this->assertSame([], Rules::parseIds('not json'));
        $this->assertSame([], Rules::parseIds(null));
        $this->assertSame('[1,4]', Rules::encodeIds([4, 1, 4]));
    }

    public function testBackToOperationalIsProposedOnlyWhenTheLinkedProblemIsSolved(): void
    {
        $this->assertTrue(Rules::proposeBackToOperational(Rules::OUTAGE, 12, Rules::PROBLEM_SOLVED));
        $this->assertTrue(Rules::proposeBackToOperational(Rules::DEGRADED, 12, Rules::PROBLEM_CLOSED));
        $this->assertFalse(Rules::proposeBackToOperational(Rules::OUTAGE, 12, 2), 'Problème en cours.');
        $this->assertFalse(Rules::proposeBackToOperational(Rules::OUTAGE, 0, null), 'Aucun Problème lié.');
        $this->assertFalse(Rules::proposeBackToOperational(Rules::OUTAGE, 12, null), 'Problème illisible.');
        $this->assertFalse(Rules::proposeBackToOperational(Rules::OPERATIONAL, 12, Rules::PROBLEM_SOLVED));
    }

    public function testAutomaticReturnOnlyWhenEnabledAndTheProblemJustGotSolved(): void
    {
        $this->assertTrue(Rules::autoBackToOperational(true, Rules::OUTAGE, 2, Rules::PROBLEM_SOLVED));
        $this->assertTrue(Rules::autoBackToOperational(true, Rules::MAINTENANCE, 4, Rules::PROBLEM_CLOSED));
        $solved = Rules::PROBLEM_SOLVED;
        $this->assertFalse(Rules::autoBackToOperational(false, Rules::OUTAGE, 2, $solved), 'Réglage désactivé.');
        $this->assertFalse(Rules::autoBackToOperational(true, Rules::OPERATIONAL, 2, $solved), 'Déjà vert.');
        $this->assertFalse(Rules::autoBackToOperational(true, Rules::OUTAGE, 2, 3), 'Problème encore en cours.');
        $this->assertFalse(
            Rules::autoBackToOperational(true, Rules::OUTAGE, Rules::PROBLEM_SOLVED, Rules::PROBLEM_CLOSED),
            'Déjà résolu avant : la clôture ne compte pas.'
        );
    }

    public function testLinkingASolvedProblemReturnsOnlyAServiceAlreadyDisrupted(): void
    {
        $solved = Rules::PROBLEM_SOLVED;
        $outage = Rules::OUTAGE;
        $this->assertTrue(Rules::autoBackOnLink(true, $outage, $outage, 0, 7, $solved));
        $this->assertTrue(Rules::autoBackOnLink(true, $outage, $outage, 6, 7, Rules::PROBLEM_CLOSED), 'Remplacé.');
        $this->assertFalse(Rules::autoBackOnLink(false, $outage, $outage, 0, 7, $solved), 'Réglage désactivé.');
        $this->assertFalse(Rules::autoBackOnLink(true, $outage, $outage, 7, 7, $solved), 'Déjà lié.');
        $this->assertFalse(Rules::autoBackOnLink(true, $outage, $outage, 7, 0, $solved), 'Lien retiré.');
        $this->assertFalse(Rules::autoBackOnLink(true, $outage, $outage, 0, 7, 2), 'Problème en cours.');
        $this->assertFalse(Rules::autoBackOnLink(true, '', $outage, 0, 7, $solved), 'Panne déclarée à l\'instant.');
        $this->assertFalse(Rules::autoBackOnLink(true, $outage, Rules::DEGRADED, 0, 7, $solved), 'État choisi.');
        $this->assertFalse(Rules::autoBackOnLink(true, Rules::OPERATIONAL, Rules::OPERATIONAL, 0, 7, $solved));
    }

    public function testMonitorsOnlySuggestAState(): void
    {
        $this->assertNull(Rules::suggestFromMonitors([]));
        $this->assertSame(Rules::OUTAGE, Rules::suggestFromMonitors([Rules::MONITOR_UP, Rules::MONITOR_DOWN]));
        $this->assertSame(Rules::DEGRADED, Rules::suggestFromMonitors([Rules::MONITOR_UP, Rules::MONITOR_PENDING]));
        $this->assertSame(Rules::MAINTENANCE, Rules::suggestFromMonitors([Rules::MONITOR_MAINTENANCE]));
        $this->assertSame(Rules::OPERATIONAL, Rules::suggestFromMonitors([Rules::MONITOR_UP, Rules::MONITOR_UP]));
        $this->assertNull(Rules::suggestFromMonitors([Rules::MONITOR_UP, -1]), 'État inconnu : pas de suggestion.');

        $this->assertTrue(Rules::suggestionDiffers(Rules::OUTAGE, Rules::OPERATIONAL));
        $this->assertFalse(Rules::suggestionDiffers(Rules::OUTAGE, Rules::OUTAGE));
        $this->assertFalse(Rules::suggestionDiffers(null, Rules::OUTAGE));
    }
}
