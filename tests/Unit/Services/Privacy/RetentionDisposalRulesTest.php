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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Privacy;

use GlpiPlugin\Grcmanager\Services\Privacy\RetentionDisposalRules as Rules;
use GlpiPlugin\Grcmanager\Services\Privacy\RetentionPeriod;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1907, lot 2 : règles de l'effacement des données à échéance.
 */
final class RetentionDisposalRulesTest extends TestCase
{
    public function testOnlyTwoOperationsExist(): void
    {
        $allowed = [];
        foreach (['', ...array_keys(RetentionPeriod::SOURCES)] as $source) {
            foreach (RetentionPeriod::ACTIONS as $action) {
                if (Rules::actionFor($source, $action) !== '') {
                    $allowed["$source/$action"] = Rules::actionFor($source, $action);
                }
            }
        }
        self::assertEqualsCanonicalizing(
            ['document/delete' => Rules::TRASH, 'user/anonymize' => Rules::ANONYMIZE],
            $allowed
        );
        self::assertSame([Rules::TRASH, Rules::ANONYMIZE], array_keys(Rules::LIMITS));
    }

    public function testAnyChangeOfTheRuleChangesItsHashButNotTheTypeOfTheValues(): void
    {
        $rule = [
            'entities_id' => 0, 'is_recursive' => 1, 'duration_value' => 5, 'duration_unit' => 'year',
            'final_action' => 'delete', 'source' => 'document', 'documentcategories_id' => 3, 'name' => 'a',
        ];
        $hash = Rules::ruleHash($rule);
        self::assertSame($hash, Rules::ruleHash(array_map('strval', $rule)));
        self::assertSame($hash, Rules::ruleHash(['name' => 'b'] + $rule));
        $changes = [
            'entities_id' => 1, 'is_recursive' => 0, 'duration_value' => 6, 'duration_unit' => 'month',
            'final_action' => 'review', 'source' => 'user', 'documentcategories_id' => 4,
        ];
        foreach ($changes as $field => $value) {
            self::assertNotSame($hash, Rules::ruleHash([$field => $value] + $rule), $field);
        }
        self::assertNotSame($hash, Rules::ruleHash(['duration_value' => null] + $rule));
        self::assertNotSame(Rules::stateHash(['a' => ''], ['a']), Rules::stateHash(['a' => null], ['a']));
    }

    public function testAPreviewExpiresAfterAnHour(): void
    {
        self::assertTrue(Rules::isPreviewValid('2026-12-28 10:00:00', '2026-12-28 10:00:00'));
        self::assertTrue(Rules::isPreviewValid('2026-12-28 10:00:00', '2026-12-28 11:00:00'));
        self::assertFalse(Rules::isPreviewValid('2026-12-28 10:00:00', '2026-12-28 11:00:01'));
        self::assertFalse(Rules::isPreviewValid('2026-12-28 10:00:00', '2026-12-28 09:59:59'));
        self::assertFalse(Rules::isPreviewValid('', '2026-12-28 10:00:00'));
    }

    public function testEveryCitationOfADocumentProtectsIt(): void
    {
        self::assertSame(
            ['documents_id', 'record_documents_id'],
            Rules::citationColumns('Document', 'policyversions', ['id', 'documents_id', 'record_documents_id'])
        );
        self::assertSame(
            ['items_id'],
            Rules::citationColumns('Document', 'entrustedproperties', ['id', 'itemtype', 'items_id', 'users_id'])
        );
        self::assertSame(['tickets_id'], Rules::citationColumns('Ticket', 'lossevents', ['tickets_id', 'users_id']));
        self::assertSame([], Rules::citationColumns('Document', 'documentdownloads', ['documents_id', 'users_id']));
        self::assertSame([], Rules::citationColumns('Document', 'retentionexceptions', ['itemtype', 'items_id']));
        self::assertSame([], Rules::citationColumns('Problem', 'risks', ['users_id', 'documents_id']));
    }

    public function testReferenceColumnsOfAnyPlugin(): void
    {
        $columns = [
            'id', 'users_id', 'users_id_holder', 'documents_id', 'signed_documents_id', 'items_id', 'itemtype',
            'items_id_target', 'itemtype_target', 'sourceitems_id', 'documents_ids',
        ];
        self::assertSame(
            ['documents_id', 'signed_documents_id', 'items_id', 'items_id_target'],
            Rules::referenceColumns('Document', $columns)
        );
        self::assertSame(
            ['users_id', 'users_id_holder', 'items_id', 'items_id_target'],
            Rules::referenceColumns('User', $columns)
        );
        self::assertSame(['changes_id'], Rules::referenceColumns('Change', ['changes_id', 'problems_id']));
    }

    public function testAccountsAreProtectedByApprovalsIncidentsAndBreachesOnly(): void
    {
        foreach (
            [
                'policyversions_users', 'soaversions_users', 'continuityplanversions', 'securityincidents_users',
                'databreaches', 'projectsecuritydecisions', 'dpias', 'whistleblowreports',
            ] as $table
        ) {
            self::assertSame(['users_id'], Rules::citationColumns('User', $table, ['id', 'users_id']), $table);
        }
        self::assertSame(
            ['users_id_approver'],
            Rules::citationColumns('User', 'continuityplans', ['users_id', 'users_id_approver'])
        );
        // Acceptation d'un risque, revues, essais, dérogations : la personne a jugé ou décidé.
        $columns = ['users_id', 'users_id_acceptance', 'users_id_lastreviewer', 'users_id_qualification'];
        self::assertSame(array_slice($columns, 1), Rules::citationColumns('User', 'risks', $columns));
        foreach (['riskreviews', 'accessreviews', 'controltests', 'parkcveexclusions', 'vexstatements'] as $table) {
            self::assertSame(['users_id'], Rules::citationColumns('User', $table, ['users_id']), $table);
        }
        // Comptes revus, prises de connaissance, formations, présences : jamais un blocage.
        foreach (['accessreviews_users', ...Rules::ACKNOWLEDGEMENT_TABLES] as $table) {
            self::assertSame([], Rules::citationColumns('User', $table, ['id', 'users_id']), $table);
        }
        self::assertSame([], Rules::citationColumns('User', 'auditlogs', ['users_id', 'users_id_real']));
        self::assertSame([], Rules::citationColumns('User', 'risks_items', ['itemtype', 'items_id']));
    }
}
