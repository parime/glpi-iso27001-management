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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Targeted;

use GlpiPlugin\Grcmanager\SecurityIncidentCve;
use GlpiPlugin\Grcmanager\SecurityIncidentIoc;
use GlpiPlugin\Grcmanager\SecurityIncidentTeam;
use GlpiPlugin\Grcmanager\SecurityIncidentTechnique;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1692 : objets rattachés à un incident de sécurité (CVE, indicateurs de compromission,
 * techniques MITRE ATT&CK, équipe de réponse). Ils n'ont pas de formulaire propre : ils
 * s'affichent dans les onglets de l'incident. Pour chacun : un élément valide, l'onglet qui
 * l'affiche, puis une règle métier (format, doublon, incident modifiable, tactique de la
 * technique, membre unique). Données fictives, aucun libellé comparé.
 */
final class IncidentObjectsTargetedTest extends GrcmanagerIntegrationTestCase
{
    use TargetedHelpers;

    private const FK = 'plugin_grcmanager_securityincidents_id';

    private function incident(string $name, int $entityId = 0): PluginGrcmanagerSecurityIncident
    {
        $incident = new PluginGrcmanagerSecurityIncident();
        $this->create($incident, ['name' => $name, 'content' => 'PHPUnit 1692', 'entities_id' => $entityId]);

        return $incident;
    }

    /** Incident créé dans une entité retirée ensuite des entités de la session. */
    private function hiddenIncident(string $name): PluginGrcmanagerSecurityIncident
    {
        $entityId = $this->createTestEntity(0, 'PHPUnit 1692 hors session ' . mt_rand());
        $incident = $this->incident($name, $entityId);
        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$entityId]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);

        return $incident;
    }

    /** @param class-string $class */
    private function tab(string $class, PluginGrcmanagerSecurityIncident $incident): string
    {
        ob_start();
        try {
            $this->assertTrue($class::displayTabContentForItem($incident), $class);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    public function testCveFormatAndDuplicateOnTheSameIncident(): void
    {
        $incident = $this->incident('PHPUnit 1692 incident CVE');
        $incidentId = (int) $incident->getID();

        $this->assertRefused(
            static fn () => (new SecurityIncidentCve())->add([self::FK => $incidentId, 'cve_id' => 'CVE-26-1']),
            'Malformed CVE identifier'
        );
        $cve = new SecurityIncidentCve();
        $id = $this->create($cve, [self::FK => $incidentId, 'cve_id' => ' cve-2026-169201 ']);
        $this->assertSame('CVE-2026-169201', $cve->fields['cve_id'], 'Identifier trimmed and upper-cased');
        $this->assertRefused(
            static fn () => (new SecurityIncidentCve())->add([self::FK => $incidentId, 'cve_id' => 'CVE-2026-169201']),
            'CVE referenced twice on the incident'
        );
        // L'incident d'une référence ne change jamais.
        $other = $this->incident('PHPUnit 1692 autre incident CVE');
        $this->assertTrue($cve->update(['id' => $id, self::FK => (int) $other->getID()]));
        $this->assertTrue($cve->getFromDB($id));
        $this->assertSame($incidentId, (int) $cve->fields[self::FK]);

        $this->assertStringContainsString('CVE-2026-169201', $this->tab(SecurityIncidentCve::class, $incident));
    }

    public function testIocDetectedFromTextOnAnEditableIncident(): void
    {
        $incident = $this->incident('PHPUnit 1692 incident IOC');
        $incidentId = (int) $incident->getID();

        $result = SecurityIncidentIoc::addFromText($incidentId, "198.51.100.23\nphpunit-1692[.]example", 'phpunit');
        $this->assertSame(2, $result['added']);
        $row = new SecurityIncidentIoc();
        $this->assertTrue($row->getFromDBByCrit([self::FK => $incidentId, 'value' => '198.51.100.23']));
        $this->assertSame('', (string) $row->fields['verdict'], 'Unknown verdict left to qualify');
        $again = SecurityIncidentIoc::addFromText($incidentId, '198.51.100.23', 'malicious');
        $this->assertSame(0, $again['added']);
        $this->assertSame(1, $again['updated'], 'A known indicator is updated, not duplicated');
        $this->assertFalse(
            (new SecurityIncidentIoc())->add([self::FK => $incidentId, 'value' => '   ']),
            'Value that is not an indicator'
        );

        // Incident hors des entités de la session : rien n'est ajouté.
        $hidden = $this->hiddenIncident('PHPUnit 1692 incident cache');
        $this->assertSame(0, SecurityIncidentIoc::addFromText((int) $hidden->getID(), '198.51.100.24')['added']);

        $this->assertStringContainsString('198.51.100.23', $this->tab(SecurityIncidentIoc::class, $incident));
    }

    public function testTechniqueMustCarryOneOfItsTactics(): void
    {
        $incident = $this->incident('PHPUnit 1692 incident ATT&CK');
        $incidentId = (int) $incident->getID();

        $this->assertFalse(
            (new SecurityIncidentTechnique())->add([
                self::FK => $incidentId, 'technique' => 'T1566.001', 'tactic' => 'TA0040',
            ]),
            'Tactic that is not one of the technique'
        );
        $before = $this->errorCount();
        $this->assertSame(0, SecurityIncidentTechnique::addFromInput($incidentId, 'T9999.999'));
        $this->assertGreaterThan($before, $this->errorCount(), 'Unknown technique reported');

        $this->assertSame(
            1,
            SecurityIncidentTechnique::addFromInput($incidentId, 'T1566.001|TA0001', 'PHPUnit 1692 piece jointe')
        );
        $row = new SecurityIncidentTechnique();
        $this->assertTrue($row->getFromDBByCrit([self::FK => $incidentId]));
        $this->assertSame('TA0001', $row->fields['tactic']);

        $this->assertStringContainsString(
            'PHPUnit 1692 piece jointe',
            $this->tab(SecurityIncidentTechnique::class, $incident)
        );
    }

    public function testTeamMemberIsUniqueWithANormalisedRole(): void
    {
        $incident = $this->incident('PHPUnit 1692 incident equipe');
        $incidentId = (int) $incident->getID();
        $userId = $this->createTestUser('Analyste', 'Phpunitequipe');
        $this->assertGreaterThan(0, $userId);

        $member = new SecurityIncidentTeam();
        $this->create($member, [self::FK => $incidentId, 'users_id' => $userId, 'role' => 'phpunit-chief']);
        $this->assertSame(SecurityIncidentTeam::RESPONDER, $member->fields['role'], 'Unknown role becomes responder');
        $this->assertSame((int) \Session::getLoginUserID(), (int) $member->fields['users_id_added']);
        $this->assertSame(SecurityIncidentTeam::RESPONDER, SecurityIncidentTeam::roleOf($incidentId, $userId));
        $this->assertFalse(
            (new SecurityIncidentTeam())->add([self::FK => $incidentId, 'users_id' => $userId]),
            'Member added twice'
        );
        $this->assertFalse(
            (new SecurityIncidentTeam())->add([self::FK => $incidentId, 'users_id' => 0]),
            'Member without a user'
        );

        // Incident hors des entités de la session : composition refusée avec un message.
        $hidden = $this->hiddenIncident('PHPUnit 1692 incident equipe cache');
        $this->assertRefused(
            static fn () => (new SecurityIncidentTeam())->add([
                self::FK => (int) $hidden->getID(), 'users_id' => $userId,
            ]),
            'Team of an incident outside the session entities'
        );

        $this->assertStringContainsString('Phpunitequipe', $this->tab(SecurityIncidentTeam::class, $incident));
    }
}
