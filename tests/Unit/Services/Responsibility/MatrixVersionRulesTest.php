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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Responsibility;

use GlpiPlugin\Grcmanager\Services\Responsibility\MatrixVersionRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1415 : versions approuvées de la matrice des responsabilités.
 */
final class MatrixVersionRulesTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function matrix(string $label = 'Sauvegardes'): array
    {
        return ['activities' => [
            ['id' => 3, 'label' => $label, 'assignments' => [
                ['itemtype' => 'User', 'items_id' => 7, 'name' => 'Alice Exemple', 'role' => 'accountable'],
                ['itemtype' => 'Group', 'items_id' => 2, 'name' => 'Exploitation', 'role' => 'responsible'],
            ]],
            ['id' => 5, 'label' => 'Journaux', 'assignments' => []],
        ]];
    }

    public function testFingerprintIgnoresNamesAndOrder(): void
    {
        $matrix = self::matrix();
        $renamed = self::matrix('Sauvegardes et restaurations');
        $renamed['activities'][0]['assignments'][0]['name'] = 'Alice Martin';
        $reordered = ['activities' => array_reverse($matrix['activities'])];

        self::assertSame(64, strlen(Rules::fingerprint($matrix)));
        self::assertSame(Rules::fingerprint($matrix), Rules::fingerprint($renamed));
        self::assertSame(Rules::fingerprint($matrix), Rules::fingerprint($reordered));
        self::assertSame('', Rules::fingerprint(['activities' => []]));
        self::assertSame('', Rules::fingerprint([]));
    }

    public function testFingerprintChangesWithActivitiesRolesAndPeople(): void
    {
        $matrix = self::matrix();
        $role = $matrix;
        $role['activities'][0]['assignments'][0]['role'] = 'informed';
        $person = $matrix;
        $person['activities'][0]['assignments'][0]['items_id'] = 8;
        $activity = $matrix;
        unset($activity['activities'][1]);

        foreach ([$role, $person, $activity] as $changed) {
            self::assertNotSame(Rules::fingerprint($matrix), Rules::fingerprint($changed));
        }
        // Rôle ou type inconnu : ignoré.
        $unknown = $matrix;
        $unknown['activities'][0]['assignments'][] = ['itemtype' => 'Computer', 'items_id' => 1, 'role' => 'informed'];
        $unknown['activities'][0]['assignments'][] = ['itemtype' => 'User', 'items_id' => 9, 'role' => 'owner'];
        self::assertSame(Rules::fingerprint($matrix), Rules::fingerprint($unknown));
    }

    public function testChangesListAddedAndRemovedAssignments(): void
    {
        $before = self::matrix();
        $after = self::matrix();
        unset($after['activities'][1]);
        $after['activities'][0]['assignments'][0]['items_id'] = 8;
        $after['activities'][0]['assignments'][0]['name'] = 'Bruno Exemple';
        $after['activities'][] = ['id' => 9, 'label' => 'Revue des accès', 'assignments' => [
            ['itemtype' => 'User', 'items_id' => 7, 'name' => 'Alice Exemple', 'role' => 'responsible'],
        ]];

        $changes = Rules::changes($before, $after);
        self::assertSame(['Revue des accès'], $changes['activities_added']);
        self::assertSame(['Journaux'], $changes['activities_removed']);
        self::assertSame(['Bruno Exemple', 'Alice Exemple'], array_column($changes['added'], 'name'));
        self::assertSame(['Alice Exemple'], array_column($changes['removed'], 'name'));
        self::assertSame('Sauvegardes', $changes['removed'][0]['activity']);
        self::assertSame(5, Rules::changeCount($changes));

        // Sans version de référence, tout est nouveau ; deux versions identiques, rien.
        self::assertSame(4, Rules::changeCount(Rules::changes(null, $before)));
        self::assertSame(0, Rules::changeCount(Rules::changes($before, self::matrix('Autre nom'))));
    }

    public function testReviewDates(): void
    {
        self::assertSame('2027-03-15', Rules::nextReviewDate('2026-03-15 10:00:00'));
        self::assertSame('2026-09-15', Rules::nextReviewDate('2026-03-15', 6));
        self::assertSame('2027-06-30', Rules::chosenReviewDate('2027-06-30', '2026-03-15'));
        // Date passée, invalide ou absente : un an.
        foreach (['2026-03-15', '2026-02-30', 'demain', null, ['x']] as $input) {
            self::assertSame('2027-03-15', Rules::chosenReviewDate($input, '2026-03-15'));
        }

        self::assertSame(Rules::REVIEW_NONE, Rules::reviewState(null, '2026-03-15'));
        self::assertSame(Rules::REVIEW_NONE, Rules::reviewState('', '2026-03-15'));
        self::assertSame(Rules::REVIEW_OVERDUE, Rules::reviewState('2026-03-14', '2026-03-15'));
        self::assertSame(Rules::REVIEW_SOON, Rules::reviewState('2026-03-15', '2026-03-15'));
        self::assertSame(Rules::REVIEW_SOON, Rules::reviewState('2026-04-14', '2026-03-15'));
        self::assertSame(Rules::REVIEW_OK, Rules::reviewState('2026-04-15', '2026-03-15'));
    }

    public function testReviewIsProposedOnOrganisationAlerts(): void
    {
        $alerts = [
            ['type' => 'inactive_user'], ['type' => 'empty_group'], ['type' => 'no_accountable'],
            ['type' => 'segregation'], ['type' => 'no_responsible'],
        ];
        self::assertSame(3, Rules::organisationAlertCount($alerts));
        self::assertSame(0, Rules::organisationAlertCount([]));

        self::assertFalse(Rules::reviewProposed('up_to_date', Rules::REVIEW_OK, 0));
        self::assertTrue(Rules::reviewProposed('up_to_date', Rules::REVIEW_OK, 1));
        self::assertTrue(Rules::reviewProposed('up_to_date', Rules::REVIEW_SOON, 0));
        self::assertTrue(Rules::reviewProposed('up_to_date', Rules::REVIEW_OVERDUE, 0));
        self::assertTrue(Rules::reviewProposed('changed', Rules::REVIEW_OK, 0));
        self::assertTrue(Rules::reviewProposed('never_approved', Rules::REVIEW_NONE, 0));
    }
}
