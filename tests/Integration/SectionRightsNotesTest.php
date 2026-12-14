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

use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SectionRightsTables;
use GlpiPlugin\Grcmanager\Profile as RightsTab;
use GlpiPlugin\Grcmanager\SectionRights;
use Profile;
use ProfileRight;

/**
 * Issue #1481 : le droit de la rubrique « Audits » garde les notes de travail des audits (issue
 * #140) que le droit commun portait, à sa création comme pour les instances où il a été créé sans.
 */
final class SectionRightsNotesTest extends GrcmanagerIntegrationTestCase
{
    private function profileWithCommon(int $common): int
    {
        $id = (int) (new Profile())->add([
            'name' => 'Notes 1481 ' . $common . ' ' . mt_rand(), 'interface' => 'central',
        ]);
        $this->assertGreaterThan(0, $id);
        ProfileRight::updateProfileRights($id, [Installer::RIGHT_NAME => $common]);

        return $id;
    }

    private static function auditRight(int $profileId): int
    {
        return (int) (ProfileRight::getProfileRights($profileId, [SectionRights::AUDIT])[SectionRights::AUDIT] ?? -1);
    }

    public function testTheAuditRightKeepsTheNotesOfTheCommonRight(): void
    {
        global $DB;

        $this->assertSame(ALLSTANDARDRIGHT | READNOTE | UPDATENOTE, SectionRights::bits(SectionRights::AUDIT));
        $this->assertSame(ALLSTANDARDRIGHT, SectionRights::bits(SectionRights::PEOPLE));
        $reader = $this->profileWithCommon(READ | READNOTE);
        $writer = $this->profileWithCommon(ALLSTANDARDRIGHT | READNOTE | UPDATENOTE | 8192);

        $DB->delete('glpi_profilerights', ['name' => SectionRights::AUDIT]);
        SectionRightsTables::migrate(new \Migration('1.0.0'));
        $this->assertSame(READ | READNOTE, self::auditRight($reader));
        $this->assertSame(ALLSTANDARDRIGHT | READNOTE | UPDATENOTE, self::auditRight($writer));

        // Droit créé sans les notes : elles sont reprises une fois, puis plus jamais touchées.
        $DB->update('glpi_profilerights', ['rights' => ALLSTANDARDRIGHT], ['name' => SectionRights::AUDIT]);
        $DB->update('glpi_profilerights', ['rights' => READ], ['name' => SectionRights::AUDIT, 'profiles_id' => $reader]);
        SectionRightsTables::restoreNotes(SectionRights::AUDIT);
        $this->assertSame(READ | READNOTE, self::auditRight($reader));
        $this->assertSame(ALLSTANDARDRIGHT | READNOTE | UPDATENOTE, self::auditRight($writer));
        $DB->update('glpi_profilerights', ['rights' => READ], ['name' => SectionRights::AUDIT, 'profiles_id' => $reader]);
        SectionRightsTables::restoreNotes(SectionRights::AUDIT);
        $this->assertSame(READ, self::auditRight($reader), 'Réglage de l\'administrateur gardé.');
        SectionRightsTables::restoreNotes(SectionRights::PEOPLE);

        // Onglet des profils : colonnes des notes sur la ligne des audits seulement.
        $rows = array_column(RightsTab::getRightsMatrix(), 'rights', 'field');
        $this->assertArrayHasKey(READNOTE, $rows[SectionRights::AUDIT]);
        $this->assertArrayHasKey(UPDATENOTE, $rows[SectionRights::AUDIT]);
        $this->assertArrayNotHasKey(READNOTE, $rows[SectionRights::PEOPLE]);
    }
}
