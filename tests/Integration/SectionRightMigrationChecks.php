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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\SectionRights;
use Profile;
use ProfileRight;

/**
 * Issue #1481 : vérification commune de la création d'un droit de rubrique. Des profils reçoivent
 * diverses valeurs du droit repris (SectionRights::source()) ; le droit est supprimé puis recréé par
 * la migration (deux passes) ; chaque profil doit avoir pour le nouveau droit la valeur du droit
 * repris, et exactement les mêmes accès qu'avant, mesurés par $access.
 *
 * À utiliser dans un GrcmanagerIntegrationTestCase qui restaure $_SESSION['glpiactiveprofile'].
 */
trait SectionRightMigrationChecks
{
    /**
     * @param callable(): array<array-key, mixed> $access accès mesurés avec la session courante
     * @param array<string, int> $native droits de GLPI donnés à chaque profil (lecture des
     *                                   ordinateurs, des applications...), que des écrans exigent aussi
     */
    private function assertMigrationKeepsAccess(string $right, callable $access, array $native = []): void
    {
        global $DB;

        $source = SectionRights::source($right);
        $profiles = [];
        // Bits propres au droit (notes des audits, décision de mise en production) : repris aussi.
        $values = [0, READ, READ | UPDATE, READ | CREATE | PURGE, ALLSTANDARDRIGHT, SectionRights::bits($right)];
        foreach ($values as $value) {
            $id = (int) (new Profile())->add([
                'name' => sprintf('1481 %s %d %d', $right, $value, mt_rand()), 'interface' => 'central',
            ]);
            $this->assertGreaterThan(0, $id);
            ProfileRight::updateProfileRights($id, [$source => $value] + $native);
            $profiles[$id] = $value;
        }
        $DB->delete('glpi_profilerights', ['name' => $right]);

        $before = [];
        foreach (array_keys($profiles) as $id) {
            $_SESSION['glpiactiveprofile'] = self::sessionRightsOf($id);
            $_SESSION['glpiactiveprofile'][$right] = (int) ($_SESSION['glpiactiveprofile'][$source] ?? 0);
            $before[$id] = $access();
        }

        SectionRightsTables::migrate(new \Migration('1.0.0'));
        SectionRightsTables::migrate(new \Migration('1.0.0'));

        foreach ($profiles as $id => $value) {
            $row = $DB->request([
                'SELECT' => ['rights'],
                'FROM'   => 'glpi_profilerights',
                'WHERE'  => ['profiles_id' => $id, 'name' => $right],
            ])->current();
            $copied = (int) ($row['rights'] ?? -1);
            $this->assertSame($value & SectionRights::bits($right), $copied, $right . ' ' . $value);
            $_SESSION['glpiactiveprofile'] = self::sessionRightsOf($id);
            $this->assertSame($before[$id], $access(), $right . ' ' . $value);
        }
    }

    /** @return array<string, mixed> */
    private static function sessionRightsOf(int $profileId): array
    {
        return ['id' => $profileId, 'interface' => 'central']
            + array_map('intval', ProfileRight::getProfileRights($profileId));
    }
}
