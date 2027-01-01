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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Fake;

use Config;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\ManagerGroups;
use GlpiPlugin\Grcmanager\StandardManagers;
use Group;

/**
 * Issue #2058 : départ commun des essais de groupes, même sur une instance déjà réglée : trois normes
 * actives, aucun rôle n'a de groupe et aucun groupe ne porte un nom proposé. Annulé avec la transaction.
 */
trait NoManagerGroups
{
    /** @param list<string> $standards */
    private function startWithoutManagerGroups(array $standards): void
    {
        global $DB;

        ActiveStandards::reset();
        ActiveStandards::save($standards);
        AuditTeam::setCisoGroupId(0);
        $empty = [IsmsRoles::DPO_GROUP_KEY => 0, IsmsRoles::MANAGER_GROUP_KEY => 0];
        foreach ($standards as $standard) {
            $empty[StandardManagers::groupKey($standard)] = 0;
        }
        Config::setConfigurationValues(IsmsRoles::CONFIG_CONTEXT, $empty);
        StandardManagers::reset();
        $names = array_column(ManagerGroups::roles(0), 'name');
        if ($names !== []) {
            $DB->delete(Group::getTable(), ['name' => $names]);
        }
    }
}
