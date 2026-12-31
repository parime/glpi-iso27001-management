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

use Group;
use Group_User;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditBusinessProcess;
use GlpiPlugin\Grcmanager\AuditChecklist;
use GlpiPlugin\Grcmanager\AuditDuplication;
use GlpiPlugin\Grcmanager\AuditProgramme;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\AuditBusinessProcessTables as Tables;
use GlpiPlugin\Grcmanager\Services\Audit\DuplicationRules;
use GlpiPlugin\Grcmanager\Services\Audit\IndependenceRules;

/**
 * Issue #2005 : indépendance des auditeurs vis-à-vis des processus métier, et auditeur interrogé sur sa
 * propre grille. Données fictives, indépendant de la langue.
 */
final class AuditBusinessProcessTest extends GrcmanagerIntegrationTestCase
{
    private const AUDITOR = 2;

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function audit(string $type = 'internal'): Audit
    {
        $audit = new Audit();
        $id = (int) $audit->add([
            'title' => 'Audit fictif 2005', 'status' => 'planned', 'planned_date' => '2032-05-10',
            'users_id' => self::AUDITOR, 'audit_type' => $type, 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $audit->getFromDB($id);

        return $audit;
    }

    /** @param array<string, mixed> $fields */
    private function process(string $name, array $fields = []): int
    {
        $id = (int) (new BusinessProcess())->add($fields + ['name' => $name, 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function tab(Audit $audit): string
    {
        ob_start();
        AuditProgramme::showForAudit($audit);

        return (string) ob_get_clean();
    }

    public function testTheOwnerBlocksTheStartUntilTheConflictIsJustified(): void
    {
        $audit = $this->audit();
        $owned = $this->process('Paie fictive 2005', ['users_id' => self::AUDITOR]);
        $free = $this->process('Achats fictifs 2005');
        AuditBusinessProcess::set($audit, [$owned, $free, 987654321]);
        $this->assertSame([$owned, $free], AuditBusinessProcess::ids($audit->getID()), 'processus inconnu ignoré');

        $conflicts = AuditProgramme::conflicts($audit);
        $this->assertCount(1, $conflicts);
        $this->assertSame(IndependenceRules::KIND_BUSINESS, $conflicts[0]['kind']);
        $this->assertStringContainsString('Paie fictive 2005', $conflicts[0]['process']);
        $this->assertFalse($audit->update(['id' => $audit->getID(), 'status' => 'in_progress']));

        $html = $this->tab($audit);
        $this->assertStringContainsString('grc-conflict-open', $html);
        $this->assertStringContainsString('name="kind" value="business"', $html);

        // Justifié seulement avec le bon registre, et un texte assez long.
        $text = 'Partie auditée par une autre personne';
        $this->assertFalse(AuditProgramme::justify($audit, self::AUDITOR, $owned, $text));
        $business = IndependenceRules::KIND_BUSINESS;
        $this->assertFalse(AuditProgramme::justify($audit, self::AUDITOR, $owned, 'court', $business));
        $this->assertFalse(AuditProgramme::justify($audit, self::AUDITOR, $free, $text, $business));
        $this->assertTrue(AuditProgramme::justify($audit, self::AUDITOR, $owned, $text, $business));
        $this->assertSame($text, AuditProgramme::conflicts($audit)[0]['waiver']['justification']);
        $this->assertTrue($audit->update(['id' => $audit->getID(), 'status' => 'in_progress']));

        $report = AuditProgramme::reportData($audit);
        $this->assertContains('Paie fictive 2005', $report['processes']);
    }

    public function testTheDepartmentInChargeCountsToo(): void
    {
        $group = (int) (new Group())->add(['name' => 'Service fictif 2005', 'entities_id' => 0]);
        (new Group_User())->add(['groups_id' => $group, 'users_id' => self::AUDITOR]);
        $audit = $this->audit();
        AuditBusinessProcess::set($audit, [$this->process('Logistique fictive 2005', ['groups_id' => $group])]);
        $conflicts = AuditProgramme::conflicts($audit);
        $this->assertCount(1, $conflicts);
        $this->assertSame(IndependenceRules::ROLE_DEPARTMENT, $conflicts[0]['role']);
        $this->assertSame('Service fictif 2005', $conflicts[0]['group']);
    }

    public function testAProcessThatCannotBeReadIsNeverNamedNorLost(): void
    {
        $audit = $this->audit();
        $owned = $this->process('Processus réservé 2005', ['users_id' => self::AUDITOR]);
        AuditBusinessProcess::set($audit, [$owned]);

        $_SESSION['glpiactiveprofile'][BusinessProcess::RIGHTNAME] = 0;
        $this->assertSame([], AuditBusinessProcess::choices($audit));
        AuditBusinessProcess::set($audit, []);
        $this->assertSame([$owned], AuditBusinessProcess::ids($audit->getID()), 'gardé');
        $conflicts = AuditProgramme::conflicts($audit);
        $this->assertCount(1, $conflicts, 'le conflit compte toujours');
        $this->assertStringNotContainsString('Processus réservé 2005', $conflicts[0]['process']);
        $this->assertStringNotContainsString('Processus réservé 2005', $this->tab($audit));
        $_SESSION['glpiactiveprofile'][Audit::RIGHTNAME] = READ;
        $this->assertStringNotContainsString('Processus réservé 2005', $this->tab($audit));
    }

    public function testLinksFollowTheAuditAndTheProcess(): void
    {
        $audit = $this->audit();
        $first = $this->process('Premier fictif 2005', ['users_id' => self::AUDITOR]);
        $second = $this->process('Second fictif 2005', ['users_id' => self::AUDITOR]);
        AuditBusinessProcess::set($audit, [$first, $second]);
        AuditBusinessProcess::addWaiver($audit->getID(), self::AUDITOR, $first, 'Justification fictive');

        $copy = AuditDuplication::duplicate($audit, [
            'title' => 'Copie fictive 2005', 'planned_date' => '2033-05-10', 'parts' => [DuplicationRules::PART_SCOPE],
        ]);
        $this->assertSame([$first, $second], AuditBusinessProcess::ids($copy['id']));

        (new BusinessProcess())->delete(['id' => $first], true);
        $this->assertSame([$second], AuditBusinessProcess::ids($audit->getID()));
        $where = [AuditBusinessProcess::AUDIT_FK => $audit->getID()];
        $this->assertSame(0, countElementsInTable(Tables::WAIVERS, $where));
        $audit->delete(['id' => $audit->getID()], true);
        $this->assertSame(0, countElementsInTable(Tables::LINKS, $where));
    }

    public function testAuditorInterviewedOnTheirOwnChecklistIsFlaggedWithoutBlocking(): void
    {
        $audit = $this->audit();
        $this->assertTrue(AuditChecklist::addFreeLine($audit, 'F-1', 'Ligne fictive 2005', 'Question fictive'));
        $this->assertTrue(AuditChecklist::addFreeLine($audit, 'F-2', 'Autre ligne 2005', 'Question fictive'));
        [$line] = AuditChecklist::getLines($audit->getID());
        AuditChecklist::updateLine($audit, (int) $line['id'], [
            'code' => 'F-1', 'label' => 'Ligne fictive 2005', 'question' => 'Q',
            'users_id_auditee' => self::AUDITOR, 'result' => 'compliant',
        ]);

        $flagged = AuditProgramme::selfInterviews($audit);
        $this->assertSame([(int) $line['id']], array_column($flagged, 'line'));
        $rows = array_column(AuditChecklist::present($audit->getID()), 'is_auditor', 'id');
        $this->assertSame([true, false], array_values($rows));
        $this->assertStringContainsString('grc-self-interviews', $this->tab($audit));
        ob_start();
        AuditChecklist::showForAudit($audit);
        $this->assertSame(1, substr_count((string) ob_get_clean(), 'grc-checklist-self'));
        $this->assertTrue($audit->update(['id' => $audit->getID(), 'status' => 'in_progress']), 'signalé, pas bloqué');

        // Grille réservée à l'équipe : rien pour une autre personne.
        $_SESSION['glpiID'] = $this->createTestUser('Lecteur', 'Fictif2005');
        $this->assertSame([], AuditProgramme::selfInterviews($audit));
    }
}
