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

use GlpiPlugin\Grcmanager\Services\Quality\EntrustedPropertyRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1691 : règles du registre des biens confiés (ISO 9001, 8.5.3) : statuts, propriétaire, dates,
 * restitution, bien perdu, propriétaire prévenu, contrôle des événements, retard de restitution.
 */
final class EntrustedPropertyRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testValuesAreNormalised(): void
    {
        $this->assertSame(Rules::STATUS_HELD, Rules::status(null));
        $this->assertSame(Rules::STATUS_HELD, Rules::status('archived'));
        $this->assertSame(Rules::STATUS_LOST, Rules::status('lost'));
        $this->assertSame(Rules::OWNER_CUSTOMER, Rules::owner('bank'));
        $this->assertSame(Rules::OWNER_PROVIDER, Rules::owner('provider'));
        $this->assertSame('', Rules::event('theft'));
        $this->assertSame(Rules::EVENT_DAMAGE, Rules::event('damage'));
        $this->assertNull(Rules::date('pas une date'));
        foreach (Rules::STATUSES as $status) {
            $this->assertStringStartsWith('ti-', Rules::statusStyle($status)['icon']);
        }
        foreach (Rules::EVENTS as $event) {
            $this->assertStringStartsWith('ti-', Rules::eventStyle($event)['icon']);
        }
    }

    public function testTheOwnerAndTheDatesAreChecked(): void
    {
        $this->assertSame([Rules::ERROR_OWNER], Rules::errors(['owner_name' => '  '], []));
        $this->assertSame([], Rules::errors(['suppliers_id' => 4], []));
        $held = ['owner_name' => 'Client fictif 1691', 'received_date' => '2026-03-01'];
        $this->assertSame([], Rules::errors($held, []));
        $this->assertSame(
            [Rules::ERROR_RETURN_BEFORE_RECEPTION],
            Rules::errors($held + ['return_date' => '2026-02-01'], [])
        );
        $this->assertSame(
            [Rules::ERROR_RETURNED_DATE],
            Rules::errors($held + ['status' => Rules::STATUS_RETURNED], [])
        );
        $this->assertSame(
            [Rules::ERROR_RETURNED_BEFORE_RECEPTION],
            Rules::errors($held + ['status' => Rules::STATUS_RETURNED, 'returned_date' => '2026-02-28'], [])
        );
        $this->assertSame(
            [],
            Rules::errors($held + ['status' => Rules::STATUS_RETURNED, 'returned_date' => '2026-03-05'], [])
        );
    }

    public function testALostPropertyNeedsAnEventAndTheOwnerInformed(): void
    {
        $lost = ['owner_name' => 'Client fictif 1691', 'status' => Rules::STATUS_LOST];
        $this->assertSame([Rules::ERROR_LOST_WITHOUT_EVENT], Rules::errors($lost, []));
        $damage = ['kind' => Rules::EVENT_DAMAGE, 'event_date' => '2026-03-02'];
        $this->assertSame(
            [Rules::ERROR_LOST_WITHOUT_EVENT, Rules::ERROR_OWNER_NOT_INFORMED],
            Rules::errors($lost, [$damage])
        );
        $loss = ['kind' => Rules::EVENT_LOSS, 'event_date' => '2026-03-03', 'owner_informed_date' => '2026-03-03'];
        $this->assertSame([Rules::ERROR_OWNER_NOT_INFORMED], Rules::errors($lost, [$damage, $loss]));
        $damage['owner_informed_date'] = '2026-03-04';
        $this->assertSame([], Rules::errors($lost, [$damage, $loss]));
        $this->assertSame(0, Rules::uninformed([$damage, $loss]));
        $this->assertSame(1, Rules::uninformed([['kind' => Rules::EVENT_DAMAGE]]));

        // Un bien encore détenu peut attendre l'information du propriétaire.
        $this->assertSame([], Rules::errors(['owner_name' => 'X'], [['kind' => Rules::EVENT_DAMAGE]]));
    }

    public function testEventsAreChecked(): void
    {
        $this->assertSame(
            [Rules::EVENT_MISSING_KIND, Rules::EVENT_MISSING_DATE, Rules::EVENT_MISSING_DESCRIPTION],
            Rules::eventErrors([], self::TODAY)
        );
        $event = ['kind' => Rules::EVENT_DAMAGE, 'event_date' => '2026-03-05', 'description' => 'Ecran fissure'];
        $this->assertSame([], Rules::eventErrors($event, self::TODAY));
        $this->assertSame(
            [Rules::EVENT_DATE_FUTURE],
            Rules::eventErrors(['event_date' => '2026-03-11'] + $event, self::TODAY)
        );
        $this->assertSame(
            [Rules::EVENT_INFORMED_FUTURE],
            Rules::eventErrors($event + ['owner_informed_date' => '2026-03-12'], self::TODAY)
        );
        $this->assertSame(
            [Rules::EVENT_INFORMED_BEFORE],
            Rules::eventErrors($event + ['owner_informed_date' => '2026-03-04'], self::TODAY)
        );
        $this->assertSame([], Rules::eventErrors($event + ['owner_informed_date' => '2026-03-06'], self::TODAY));
    }

    public function testAReturnIsOverdueOnlyWhileThePropertyIsHeld(): void
    {
        $this->assertFalse(Rules::isOverdue(['return_date' => null], self::TODAY));
        $this->assertFalse(Rules::isOverdue(['return_date' => '2026-03-10'], self::TODAY));
        $this->assertTrue(Rules::isOverdue(['return_date' => '2026-03-09'], self::TODAY));
        $this->assertFalse(
            Rules::isOverdue(['return_date' => '2026-03-09', 'status' => Rules::STATUS_RETURNED], self::TODAY)
        );
    }
}
