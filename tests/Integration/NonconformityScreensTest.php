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

use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\PhysicalSecurityAssessment;
use GlpiPlugin\Grcmanager\PhysicalSecurityCheck;
use GlpiPlugin\Grcmanager\Services\Physical\PhysicalSecurityRules as PhysicalRules;
use Location;

/**
 * Issue #1513 (couverture) : écrans des constats et actions correctives (CAPA) : onglet « Constats »
 * d'un audit limité aux entités de la session, fiche préremplie depuis un audit ou une ligne non
 * conforme de la sécurité physique (rien n'est créé avant l'enregistrement), badges de la liste
 * échappés, création refusée hors des entités de la session, tâche des actions en retard.
 */
final class NonconformityScreensTest extends GrcmanagerIntegrationTestCase
{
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
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function audit(string $title, int $entityId = 0): Audit
    {
        $audit = new Audit();
        $id = (int) $audit->add([
            'title' => $title, 'users_id' => 2, 'status' => 'in_progress', 'planned_date' => date('Y-m-d'),
            'entities_id' => $entityId,
        ]);
        $this->assertGreaterThan(0, $id);
        $audit->getFromDB($id);

        return $audit;
    }

    /** @param array<string, mixed> $input */
    private function finding(string $title, array $input = []): int
    {
        $id = (int) (new Nonconformity())->add($input + [
            'title' => $title, 'finding_type' => 'nonconformity', 'severity' => 'minor', 'status' => 'open',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testTheFindingsTabOfAnAuditListsItsFindingsInTheSessionEntities(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-NC-N');
        $south = $this->createTestEntity(0, 'PHPU-1513-NC-S');
        EntityPerimeter::reset();
        $audit = $this->audit('PHPU-1513-AUDIT-N', $north);
        $mine = $this->finding('PHPU-1513-NC-MINE', ['plugin_grcmanager_audits_id' => $audit->getID()]);
        $this->finding('PHPU-1513-NC-OTHER', ['plugin_grcmanager_audits_id' => $audit->getID()]);
        global $DB;
        $DB->update(Nonconformity::getTable(), ['entities_id' => $south], ['title' => 'PHPU-1513-NC-OTHER']);

        $_SESSION['glpiactive_entity'] = $north;
        $_SESSION['glpiactiveentities'] = [$north];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$north]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();

        $this->assertNotSame('', (new Nonconformity())->getTabNameForItem($audit));
        $this->assertSame('', (new Nonconformity())->getTabNameForItem(new Audit()));
        ob_start();
        $this->assertTrue(Nonconformity::displayTabContentForItem($audit));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-NC-MINE', $html);
        $this->assertStringNotContainsString('PHPU-1513-NC-OTHER', $html, 'constat d\'une autre entité');
        $this->assertStringContainsString(htmlescape(Nonconformity::getFormURLWithID($mine)), $html);
        $this->assertStringContainsString('audit=' . $audit->getID(), $html, 'ajout depuis l\'audit');
        $this->assertFalse(Nonconformity::displayTabContentForItem(new \Computer()));

        // Création dans une entité hors de la session : refusée.
        $this->assertFalse((new Nonconformity())->add([
            'title' => 'PHPU-1513-NC-REFUSED', 'entities_id' => $south, 'finding_type' => 'nonconformity',
        ]));
        $this->assertSame(0, countElementsInTable(Nonconformity::getTable(), ['title' => 'PHPU-1513-NC-REFUSED']));
    }

    public function testTheFormIsPrefilledFromAnAuditOrAPhysicalSecurityLineWithoutCreatingAnything(): void
    {
        $audit = $this->audit('PHPU-1513-AUDIT-FORM');
        $count = countElementsInTable(Nonconformity::getTable());

        $fromAudit = new Nonconformity();
        ob_start();
        $fromAudit->showForm(0, ['audit' => $audit->getID()]);
        $html = (string) ob_get_clean();
        $this->assertSame($audit->getID(), (int) $fromAudit->fields['plugin_grcmanager_audits_id']);
        $this->assertStringContainsString('PHPU-1513-AUDIT-FORM', $html, 'audit proposé dans la liste');

        $siteId = (int) (new Location())->add(['name' => 'PHPU-1513-NC-SITE', 'entities_id' => 0, 'is_recursive' => 1]);
        $assessment = new PhysicalSecurityAssessment();
        $assessment->getFromDB((int) $assessment->add([
            'locations_id' => $siteId, 'entities_id' => 0, 'assessment_date' => '2026-03-02',
        ]));
        $line = null;
        foreach (PhysicalSecurityCheck::getLines($assessment->getID()) as $row) {
            if ($row['code'] === 'A.7.3') {
                $line = $row;
            }
        }
        $this->assertIsArray($line);
        PhysicalSecurityCheck::updateLine($assessment, (int) $line['id'], [
            'state' => PhysicalRules::STATE_NONCOMPLIANT, 'finding' => 'PHPU-1513-FINDING-TEXT',
        ]);
        $fromLine = new Nonconformity();
        ob_start();
        $fromLine->showForm(0, ['physicalsecuritycheck' => (int) $line['id']]);
        ob_end_clean();
        $this->assertSame('A.7.3', $fromLine->fields['requirement_reference']);
        $this->assertSame($siteId, (int) $fromLine->fields['locations_id']);
        $this->assertStringContainsString('PHPU-1513-FINDING-TEXT', (string) $fromLine->fields['description']);

        // Ligne inconnue : rien de prérempli ; et rien n'a été enregistré.
        $unknown = new Nonconformity();
        ob_start();
        $unknown->showForm(0, ['physicalsecuritycheck' => 99999999]);
        ob_end_clean();
        $this->assertSame('', (string) ($unknown->fields['requirement_reference'] ?? ''));
        $this->assertSame($count, countElementsInTable(Nonconformity::getTable()));
    }

    public function testListValuesAreBadgesBuiltFromTheCodeAndEscaped(): void
    {
        foreach (
            [
                'finding_type' => array_keys(Nonconformity::getFindingTypes()),
                'severity'     => array_keys(Nonconformity::getSeverities()),
                'status'       => array_keys(Nonconformity::getStatuses()),
            ] as $field => $codes
        ) {
            $html = [];
            foreach ($codes as $code) {
                $badge = Nonconformity::getSpecificValueToDisplay($field, [$field => $code]);
                $this->assertStringContainsString('badge', $badge, $field . ' ' . $code);
                $html[] = $badge;
            }
            $this->assertCount(count($codes), array_unique($html), $field . ' : un badge par valeur');
            $unknown = Nonconformity::getSpecificValueToDisplay($field, '<img src=x onerror=alert(1)>');
            $this->assertStringNotContainsString('<img', $unknown, 'valeur inconnue échappée');

            $select = Nonconformity::getSpecificValueToSelect($field, 'PHPU1513' . $field, $codes[0]);
            foreach ($codes as $code) {
                $this->assertStringContainsString("value='" . $code . "'", $select);
            }
        }

        $audit = $this->audit('PHPU-1513-AUDIT-<b>LINK</b>');
        $this->assertSame('PHPU-1513-AUDIT-<b>LINK</b>', Nonconformity::getAuditTitle($audit->getID()));
        $link = Nonconformity::getSpecificValueToDisplay('plugin_grcmanager_audits_id', $audit->getID());
        $this->assertStringContainsString(htmlescape(Audit::getFormURLWithID($audit->getID())), $link);
        $this->assertStringNotContainsString('<b>LINK', $link, 'titre échappé');
        $this->assertSame('', Nonconformity::getSpecificValueToDisplay('plugin_grcmanager_audits_id', 0));
        $this->assertSame('', Nonconformity::getSpecificValueToDisplay('plugin_grcmanager_audits_id', 99999999));
        $this->assertSame('', Nonconformity::getAuditTitle(99999999));
    }

    public function testTheOverdueTaskCountsOpenActionsPastTheirDueDate(): void
    {
        $this->finding('PHPU-1513-NC-LATE', [
            'due_date' => date('Y-m-d', strtotime('-10 days')), 'users_id' => 2, 'status' => 'in_progress',
        ]);
        $this->assertSame(1, Nonconformity::cronOverduecapa(new \CronTask()));
    }
}
