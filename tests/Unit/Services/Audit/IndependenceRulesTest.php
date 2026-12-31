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

namespace GlpiPlugin\Grcmanager\Tests\Services\Audit;

use GlpiPlugin\Grcmanager\Services\Audit\BodyResponseRules;
use GlpiPlugin\Grcmanager\Services\Audit\IndependenceRules as Rules;
use GlpiPlugin\Grcmanager\Services\Audit\ProgrammeRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #2005 : responsables des processus métier, auditeur interrogé sur sa propre grille, envoi du
 * plan d'actions noté en une fois.
 */
final class IndependenceRulesTest extends TestCase
{
    public function testOwnerAndDepartmentOfABusinessProcessAreInConflict(): void
    {
        $owners = [
            7 => ['users_id' => 10, 'groups_id' => 3],
            8 => ['users_id' => 99, 'groups_id' => 3],
            9 => ['users_id' => 0, 'groups_id' => 0],
        ];
        $conflicts = Rules::ownerConflicts([10, 10, 0, 11], [10 => [3], 11 => []], $owners);

        $this->assertSame([
            ['kind' => Rules::KIND_BUSINESS, 'users_id' => 10, 'process_id' => 7,
                'role' => Rules::ROLE_OWNER, 'groups_id' => 0],
            ['kind' => Rules::KIND_BUSINESS, 'users_id' => 10, 'process_id' => 8,
                'role' => Rules::ROLE_DEPARTMENT, 'groups_id' => 3],
        ], $conflicts);
        $this->assertSame([], Rules::ownerConflicts([], [], $owners));
    }

    public function testKeysOfTheTwoRegistersNeverCollide(): void
    {
        $this->assertNotSame(ProgrammeRules::conflictKey(10, 7), Rules::businessKey(10, 7));
    }

    public function testAuditorInterviewedOnTheirOwnChecklistIsFlagged(): void
    {
        $this->assertSame([2 => 10], Rules::selfInterviews([10, 11], [1 => 0, 2 => 10, 3 => 50]));
        $this->assertSame([], Rules::selfInterviews([], [2 => 10]));
    }

    public function testOnlyAPlanNeverSentCanBeMarkedAsSent(): void
    {
        $markable = array_values(array_filter(
            BodyResponseRules::RESPONSE_STATES,
            BodyResponseRules::canMarkSent(...)
        ));
        $this->assertSame([
            BodyResponseRules::RESPONSE_OVERDUE,
            BodyResponseRules::RESPONSE_DUE_SOON,
            BodyResponseRules::RESPONSE_TO_SEND,
        ], $markable);
    }
}
