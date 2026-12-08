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

use GlpiPlugin\Grcmanager\Services\Continuity\BusinessDataRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1329 : usages, rôles et cohérence des RPO des données métier.
 */
final class BusinessDataRulesTest extends TestCase
{
    public function testUnknownUsageAndRoleFallBackToTheSafestValue(): void
    {
        $this->assertSame(Rules::USAGE_CREATE, Rules::normalizeUsage('create'));
        $this->assertSame(Rules::USAGE_READ, Rules::normalizeUsage('delete'));
        $this->assertSame(Rules::USAGE_READ, Rules::normalizeUsage(['create']));
        $this->assertSame(Rules::ROLE_PROCESSING, Rules::normalizeRole('processing'));
        $this->assertSame(Rules::ROLE_STORAGE, Rules::normalizeRole(null));
        $this->assertTrue(Rules::writes(Rules::USAGE_UPDATE));
        $this->assertFalse(Rules::writes(Rules::USAGE_READ));
    }

    public function testRequiredRpoComesFromTheProcessesThatWriteTheData(): void
    {
        $required = Rules::requiredRpo([
            10 => ['usage' => Rules::USAGE_READ, 'rpo' => 1],
            11 => ['usage' => Rules::USAGE_UPDATE, 'rpo' => 24],
            12 => ['usage' => Rules::USAGE_CREATE, 'rpo' => 4],
            13 => ['usage' => Rules::USAGE_CREATE, 'rpo' => 0],
        ]);
        // La lecture (1 h) n'impose rien ; le plus court des processus qui écrivent l'emporte.
        $this->assertSame(['rpo' => 4, 'from' => 12], $required);
        $this->assertSame(['rpo' => 0, 'from' => null], Rules::requiredRpo([]));
    }

    public function testEffectiveRpoAndLooseDataRpo(): void
    {
        $this->assertSame(4, Rules::effectiveRpo(0, 4));
        $this->assertSame(24, Rules::effectiveRpo(24, 0));
        $this->assertSame(4, Rules::effectiveRpo(24, 4));
        $this->assertSame(1, Rules::effectiveRpo(1, 4));
        $this->assertTrue(Rules::dataRpoTooLoose(24, 4));
        $this->assertFalse(Rules::dataRpoTooLoose(1, 4));
        $this->assertFalse(Rules::dataRpoTooLoose(0, 4), 'RPO non défini : rien à comparer.');
    }

    public function testStorageMustRestoreRecentlyEnough(): void
    {
        $this->assertTrue(Rules::storageLate(Rules::ROLE_STORAGE, 24, 4));
        $this->assertTrue(Rules::storageLate(Rules::ROLE_STORAGE, 0, 4), 'Sans RPO, rien ne garantit la sauvegarde.');
        $this->assertFalse(Rules::storageLate(Rules::ROLE_STORAGE, 1, 4));
        $this->assertFalse(Rules::storageLate(Rules::ROLE_PROCESSING, 24, 4), 'Un traitement ne stocke pas.');
        $this->assertFalse(Rules::storageLate(Rules::ROLE_STORAGE, 24, 0), 'Aucun RPO exigé.');
    }
}
