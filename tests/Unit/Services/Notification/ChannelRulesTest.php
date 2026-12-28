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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Notification;

use GlpiPlugin\Grcmanager\Services\Notification\ChannelRules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;
use PHPUnit\Framework\TestCase;

/** Issue #1906 : règles pures des messages vers un canal d'équipe. */
final class ChannelRulesTest extends TestCase
{
    public function testAnIncidentIsQualifiedWhenItLeavesTheNewStatusToBeHandled(): void
    {
        foreach ([2, 3, 4] as $inProgress) {
            self::assertTrue(ChannelRules::isQualified(1, $inProgress));
        }
        self::assertFalse(ChannelRules::isQualified(1, 1), 'toujours nouveau');
        self::assertFalse(ChannelRules::isQualified(1, 5), 'résolu directement');
        self::assertFalse(ChannelRules::isQualified(1, 6), 'clos directement');
        self::assertFalse(ChannelRules::isQualified(2, 4), 'déjà pris en charge');
        self::assertFalse(ChannelRules::isQualified(6, 2), 'rouvert');
    }

    public function testARiskIsReportedOnlyWhenItCrossesTheAppetite(): void
    {
        $above = RiskAppetiteRules::ABOVE_APPETITE;
        $tolerance = RiskAppetiteRules::ABOVE_TOLERANCE;
        self::assertTrue(ChannelRules::crossesAppetite('', $above, 'identified'));
        self::assertTrue(ChannelRules::crossesAppetite(RiskAppetiteRules::UNDEFINED, $tolerance, 'identified'));
        self::assertFalse(ChannelRules::crossesAppetite($above, $tolerance, 'identified'), 'déjà au-dessus');
        self::assertFalse(ChannelRules::crossesAppetite($above, $above, 'identified'));
        self::assertFalse(ChannelRules::crossesAppetite($above, RiskAppetiteRules::UNDEFINED, 'identified'));
        self::assertFalse(ChannelRules::crossesAppetite('', $above, 'closed'), 'risque clos');
    }

    public function testOnlyANonconformityToTreatIsOpen(): void
    {
        self::assertTrue(ChannelRules::isOpenNonconformity('nonconformity', 'open'));
        self::assertTrue(ChannelRules::isOpenNonconformity('nonconformity', 'in_progress'));
        self::assertFalse(ChannelRules::isOpenNonconformity('nonconformity', 'closed'));
        self::assertFalse(ChannelRules::isOpenNonconformity('nonconformity', 'verified'));
        self::assertFalse(ChannelRules::isOpenNonconformity('observation', 'open'));
    }

    public function testTheEntityOfTheChannelIsRespected(): void
    {
        self::assertTrue(ChannelRules::coversEntity(5, 5, false, []));
        self::assertFalse(ChannelRules::coversEntity(6, 5, false, [5, 6]), 'sous-entités non demandées');
        self::assertTrue(ChannelRules::coversEntity(6, 5, true, [5, 6]));
        self::assertFalse(ChannelRules::coversEntity(0, 5, true, [5, 6]), 'entité parente');
    }

    public function testEveryOtherTagIsEmptied(): void
    {
        $data = ChannelRules::reduce(
            [
                '##risk.title##' => 'Titre confidentiel',
                '##lang.risk.title##' => 'Title',
                'followups' => [['##followup.description##' => 'Texte libre']],
                '##channel.title##' => 'ancienne valeur',
            ],
            ['event' => 'Evenement', 'id' => '12', 'inconnu' => 'x']
        );
        self::assertSame('', $data['##risk.title##']);
        self::assertSame('Title', $data['##lang.risk.title##']);
        self::assertSame([], $data['followups']);
        self::assertSame('', $data['##channel.title##']);
        self::assertSame('Evenement', $data['##channel.event##']);
        self::assertSame('12', $data['##channel.id##']);
        self::assertArrayNotHasKey('##channel.inconnu##', $data);
    }
}
