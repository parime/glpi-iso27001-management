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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\PhysicalSecurityAssessment;
use GlpiPlugin\Grcmanager\Services\Physical\PhysicalSecurityRules as Rules;
use Location;

/**
 * Issue #1513 (couverture) : écrans de l'évaluation de la sécurité physique d'un site (issue #778) :
 * onglets grille et zones, onglet « Sécurité physique » du lieu GLPI limité aux entités de la
 * session, valeurs de la liste échappées, formulaire prérempli depuis le site, tâche de rappel.
 */
final class PhysicalSecurityScreensTest extends GrcmanagerIntegrationTestCase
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
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function site(string $name, int $entityId = 0, int $recursive = 1): int
    {
        $id = (int) (new Location())->add([
            'name' => $name, 'entities_id' => $entityId, 'is_recursive' => $recursive,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @param array<string, mixed> $input */
    private function assessment(int $siteId, array $input = []): PhysicalSecurityAssessment
    {
        $item = new PhysicalSecurityAssessment();
        $id = (int) $item->add($input + [
            'locations_id' => $siteId, 'entities_id' => 0, 'assessment_date' => '2026-03-02',
        ]);
        $this->assertGreaterThan(0, $id);
        $item->getFromDB($id);

        return $item;
    }

    private function onlyEntity(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    public function testTheAssessmentHasAChecklistTabAndAZonesTab(): void
    {
        $assessment = $this->assessment($this->site('PHPU-1513-SITE-A'));

        $tabs = (new PhysicalSecurityAssessment())->getTabNameForItem($assessment);
        $this->assertIsArray($tabs);
        $this->assertSame([1, 2], array_keys($tabs));

        ob_start();
        $this->assertTrue(PhysicalSecurityAssessment::displayTabContentForItem($assessment, 1));
        $checklist = (string) ob_get_clean();
        foreach (Rules::CONTROL_CODES as $code) {
            $this->assertStringContainsString($code, $checklist, 'une ligne par mesure A.7');
        }
        ob_start();
        $this->assertTrue(PhysicalSecurityAssessment::displayTabContentForItem($assessment, 2));
        $this->assertNotSame('', (string) ob_get_clean());

        // Évaluation pas encore créée, autre objet : rien.
        ob_start();
        $this->assertFalse(PhysicalSecurityAssessment::displayTabContentForItem(new PhysicalSecurityAssessment(), 1));
        $this->assertFalse(PhysicalSecurityAssessment::displayTabContentForItem(new \Computer(), 1));
        $this->assertSame('', (string) ob_get_clean());
        $this->assertSame('', (new PhysicalSecurityAssessment())->getTabNameForItem(new \Computer()));
    }

    public function testTheSiteTabOnlyListsAssessmentsOfTheSessionEntities(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-PHYS-N');
        $south = $this->createTestEntity(0, 'PHPU-1513-PHYS-S');
        EntityPerimeter::reset();
        $siteId = $this->site('PHPU-1513-SITE-SHARED');
        $mine = $this->assessment($siteId, ['entities_id' => $north, 'name' => 'PHPU-1513-ASSESS-N']);
        $other = $this->assessment($siteId, ['entities_id' => $south, 'name' => 'PHPU-1513-ASSESS-S']);
        $location = new Location();
        $location->getFromDB($siteId);

        $this->onlyEntity($north);
        $this->assertSame([$mine->getID()], array_map('intval', array_column(
            PhysicalSecurityAssessment::forSite($siteId),
            'id'
        )));
        $this->assertNotSame('', (new PhysicalSecurityAssessment())->getTabNameForItem($location));
        ob_start();
        $this->assertTrue(PhysicalSecurityAssessment::displayTabContentForItem($location));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-ASSESS-N', $html);
        $this->assertStringNotContainsString('PHPU-1513-ASSESS-S', $html, 'évaluation d\'une autre entité');
        $this->assertStringContainsString('locations_id=' . $siteId, $html, 'ajout depuis le site');

        // L'évaluation de l'autre entité ne s'ouvre pas non plus par ses onglets.
        ob_start();
        $this->assertFalse(PhysicalSecurityAssessment::displayTabContentForItem($other, 1));
        $this->assertSame('', (string) ob_get_clean());
    }

    public function testListValuesAreTranslatedFromTheirCodeAndEscaped(): void
    {
        $statuses = PhysicalSecurityAssessment::getStatuses();
        $this->assertSame([Rules::STATUS_IN_PROGRESS, Rules::STATUS_COMPLETED], array_keys($statuses));
        $this->assertSame(
            htmlescape($statuses[Rules::STATUS_COMPLETED]),
            PhysicalSecurityAssessment::getSpecificValueToDisplay('status', Rules::STATUS_COMPLETED)
        );
        $this->assertSame(
            '&lt;script&gt;',
            PhysicalSecurityAssessment::getSpecificValueToDisplay('status', ['status' => '<script>'])
        );
        $select = PhysicalSecurityAssessment::getSpecificValueToSelect(
            'status',
            'PHPU1513sel',
            Rules::STATUS_COMPLETED
        );
        $this->assertStringContainsString('PHPU1513sel', $select);
        $this->assertStringContainsString(Rules::STATUS_IN_PROGRESS, $select);

        $ids = array_column((new PhysicalSecurityAssessment())->rawSearchOptions(), 'id');
        $this->assertSame(count($ids), count(array_unique($ids)), 'options de recherche sans doublon');
    }

    public function testANewAssessmentFormIsPrefilledFromTheSite(): void
    {
        $siteId = $this->site('PHPU-1513-SITE-FORM');
        $item = new PhysicalSecurityAssessment();
        ob_start();
        $this->assertTrue($item->showForm(0, ['locations_id' => $siteId]));
        ob_end_clean();
        $this->assertSame($siteId, (int) $item->fields['locations_id']);
        $this->assertSame(Rules::STATUS_IN_PROGRESS, $item->fields['status']);
        $this->assertSame((int) \Session::getLoginUserID(), (int) $item->fields['users_id']);
        $this->assertSame(date('Y-m-d'), $item->fields['assessment_date']);

        // Fiche existante : le formulaire s'affiche avec son lien de rapport PDF.
        $assessment = $this->assessment($siteId);
        ob_start();
        $assessment->showForm($assessment->getID());
        $html = (string) ob_get_clean();
        $this->assertStringContainsString(
            htmlescape(PhysicalSecurityAssessment::pdfURL($assessment->getID())),
            $html
        );
        $this->assertSame('PHPU-1513-SITE-FORM', $assessment->getName(), 'sans nom : celui du site');
    }

    public function testTheReminderTaskReportsTheSitesToReassess(): void
    {
        $this->assessment($this->site('PHPU-1513-SITE-LATE'), [
            'assessment_date' => '2024-01-15', 'status' => Rules::STATUS_COMPLETED,
        ]);
        $task = new \CronTask();
        $this->assertSame(1, PhysicalSecurityAssessment::cronReassessmentreminder($task));
        $this->assertArrayHasKey('description', PhysicalSecurityAssessment::cronInfo('reassessmentreminder'));
    }
}
