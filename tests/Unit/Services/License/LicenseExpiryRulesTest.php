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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\License;

use GlpiPlugin\Grcmanager\Services\License\LicenseExpiryRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #2007 : alerte des licences arrivant à échéance, une fois par date et par entité. */
final class LicenseExpiryRulesTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function finding(int $id, int $entity, string $expire, string $name = 'Licence'): array
    {
        return [
            'licence_id' => $id, 'licence_name' => $name, 'software_name' => 'Logiciel ' . $id,
            'manufacturer' => 'Éditeur', 'entity_id' => $entity, 'expire' => $expire,
        ];
    }

    public function testPlanGroupsByEntityAndSkipsReportedDates(): void
    {
        $plan = Rules::plan([
            self::finding(1, 7, '2026-03-10'),
            self::finding(2, 7, '2026-02-10'),
            self::finding(3, 4, '2026-02-01'),
            self::finding(4, 4, '2027-02-01'),
        ], [Rules::key(3, '2026-02-01') => true, Rules::key(4, '2026-02-01') => true]);

        self::assertSame([4, 7], array_keys($plan));
        self::assertSame([4], array_column($plan[4], 'id'), 'Licence renouvelée : nouvelle date, nouvelle alerte.');
        self::assertSame([2, 1], array_column($plan[7], 'id'), 'La plus proche d\'abord.');
        self::assertSame([], Rules::plan([], []));
    }

    public function testParentLicenceNameIsNotKept(): void
    {
        self::assertSame('Fille', Rules::ownName('Mère > Fille'));
        self::assertSame('Seule', Rules::ownName('Seule'));
        $plan = Rules::plan([self::finding(1, 0, '2026-03-10', 'Mère secrète > Fille')], []);
        self::assertSame('Fille', $plan[0][0]['name']);
    }

    public function testDecodeIgnoresBrokenRows(): void
    {
        self::assertSame([], Rules::decode(''));
        self::assertSame([], Rules::decode('"texte"'));
        self::assertSame([], Rules::decode('[1,{"id":3}]'));
        self::assertSame(
            [['id' => 3, 'name' => 'L', 'software' => '', 'publisher' => '', 'expire' => '2026-03-10']],
            Rules::decode('[{"id":"3","name":"L","expire":"2026-03-10"}]')
        );
    }
}
