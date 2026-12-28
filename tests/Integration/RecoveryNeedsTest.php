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

use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\Config\RecoveryNeedsSettings;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\CrisisExercise;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\RecoveryNeedsTables as Tables;
use GlpiPlugin\Grcmanager\RecoveryNeeds;
use GlpiPlugin\Grcmanager\RecoveryResource;
use GlpiPlugin\Grcmanager\Services\Continuity\ContinuityPlanRules;

/**
 * Issue #1896 : niveau minimal d'activité et ressources de reprise des processus métier : saisie par
 * palier, contrôles entre processus, cloisonnement, plan en PDF et preuve de A.5.30. Données fictives.
 */
final class RecoveryNeedsTest extends GrcmanagerIntegrationTestCase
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

    private function process(string $name, int $entity = 0): BusinessProcess
    {
        $process = new BusinessProcess();
        $id = (int) $process->add([
            'name' => $name, 'entities_id' => $entity, 'rto_hours' => 4, 'mtpd_hours' => 24,
            'degraded_mode' => 'Saisie papier DEMO',
        ]);
        $this->assertGreaterThan(0, $id);
        $process->getFromDB($id);

        return $process;
    }

    private function link(BusinessProcess $process, string $itemtype, int $itemsId, int $from = 0): int
    {
        return (int) (new RecoveryResource())->add([
            RecoveryResource::PROCESS_FIELD => $process->getID(),
            'itemtype' => $itemtype, 'items_id' => $itemsId, 'from_hours' => $from,
        ]);
    }

    /** @return list<string> */
    private function issues(BusinessProcess $process, string $section): array
    {
        return RecoveryNeeds::analyze($process)['resources'][$section][0]['issues'];
    }

    public function testLevelsAreSavedPerStepAndNeverTouchTheBia(): void
    {
        $process = $this->process('Paie DEMO 1896');
        $before = $process->fields;
        $this->assertSame(['mbco_missing'], RecoveryNeeds::analyze($process)['issues']);

        $this->assertTrue(RecoveryNeeds::saveLevels($process, [
            4  => ['percent' => '0', 'description' => '', 'staff' => '', 'workstations' => ''],
            72 => ['percent' => '40', 'description' => 'Virements', 'staff' => '3', 'workstations' => '2'],
            5  => ['percent' => '10'],
        ]));
        $needs = RecoveryNeeds::analyze($process);
        $levels = array_column($needs['levels'], null, 'hours');
        $this->assertArrayNotHasKey(5, $levels, 'Palier non réglé ignoré.');
        $this->assertSame(0, $levels[4]['percent']);
        $this->assertNull($levels[24]['percent']);
        $this->assertSame([40, 3, 2], [$levels[72]['percent'], $levels[72]['staff'], $levels[72]['workstations']]);
        $this->assertSame(['mbco_after_mtpd'], $needs['issues'], 'Signalé, enregistré tel quel.');

        // Hors bornes : palier laissé tel quel. Vidé : supprimé. Absent : intact.
        $this->assertFalse(RecoveryNeeds::saveLevels($process, [72 => ['percent' => '140', 'staff' => '9']]));
        $this->assertTrue(RecoveryNeeds::saveLevels($process, [4 => ['percent' => '']]));
        $where = [RecoveryResource::PROCESS_FIELD => (int) $process->getID()];
        $this->assertSame(1, countElementsInTable(Tables::LEVELS, $where));
        $this->assertSame(1, countElementsInTable(Tables::LEVELS, $where + ['activity_percent' => 40]));

        // Palier retiré des réglages : la saisie reste visible.
        RecoveryNeedsSettings::saveSteps(['4', '24']);
        $this->assertSame([4, 24, 72], array_column(RecoveryNeeds::analyze($process)['levels'], 'hours'));

        $process->getFromDB($process->getID());
        $this->assertSame($before, $process->fields, 'BIA inchangée.');
    }

    public function testSoleKeyPersonOfSeveralCriticalProcesses(): void
    {
        global $DB;

        $user = $this->createTestUser('Alice', 'Demo1896');
        $DB->insert('glpi_profiles_users', ['users_id' => $user, 'profiles_id' => 4, 'entities_id' => 0]);
        $payroll = $this->process('Paie DEMO 1896');
        $orders = $this->process('Commandes DEMO 1896');
        $this->assertGreaterThan(0, $this->link($payroll, 'User', $user));
        $this->assertSame([], $this->issues($payroll, 'people'));
        $this->assertGreaterThan(0, $this->link($orders, 'User', $user));
        $this->assertSame(0, $this->link($orders, 'User', $user), 'Doublon refusé.');
        $this->assertSame(['sole_person'], $this->issues($payroll, 'people'));
        $this->assertSame(
            ['Commandes DEMO 1896'],
            RecoveryNeeds::analyze($payroll)['resources']['people'][0]['shared']
        );

        $group = (int) (new \Group())->add(['name' => 'Relève DEMO 1896', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $this->link($orders, 'Group', $group));
        $this->assertSame([], $this->issues($payroll, 'people'), 'Une équipe prend la relève.');
    }

    public function testSharedSiteIsUndersized(): void
    {
        $site = (int) (new \Location())->add(['name' => 'Repli DEMO 1896', 'entities_id' => 0]);
        $payroll = $this->process('Paie DEMO 1896');
        $orders = $this->process('Commandes DEMO 1896');
        foreach ([[$payroll, '4'], [$orders, '3']] as [$process, $staff]) {
            $this->assertGreaterThan(0, $this->link($process, 'Location', $site, 4));
            RecoveryNeeds::saveLevels($process, [4 => ['percent' => '20', 'staff' => $staff]]);
        }
        $this->assertSame(['site_capacity_missing'], $this->issues($payroll, 'sites'));
        RecoveryNeeds::saveCapacity($payroll, $site, 6);
        $this->assertSame(['site_overloaded'], $this->issues($orders, 'sites'), '7 personnes pour 6 places.');
        RecoveryNeeds::saveCapacity($payroll, $site, 7);
        $this->assertSame([], $this->issues($orders, 'sites'));

        // Lieu supprimé définitivement : ni ressource, ni capacité.
        $location = new \Location();
        $location->getFromDB($site);
        RecoveryResource::forgetItem($location);
        $this->assertSame([], RecoveryNeeds::analyze($payroll)['resources']['sites']);
        $this->assertSame(0, countElementsInTable(Tables::SITES, ['locations_id' => $site]));
    }

    public function testItemsAndSuppliersComeFromTheDependencies(): void
    {
        $process = $this->process('Paie DEMO 1896');
        $supplier = (int) (new \Supplier())->add(['name' => 'Infogérant DEMO 1896', 'entities_id' => 0]);
        $this->assertSame(0, $this->link($process, 'Supplier', $supplier), 'Pas une dépendance du processus.');
        $this->assertSame(0, $this->link($process, 'Profile', 4), 'Type non prévu.');
        $dependency = new BusinessProcessItem();
        $this->assertGreaterThan(0, (int) $dependency->add([
            RecoveryResource::PROCESS_FIELD => $process->getID(), 'itemtype' => 'Supplier', 'items_id' => $supplier,
        ]));
        $this->assertGreaterThan(0, $this->link($process, 'Supplier', $supplier, 72));
        $this->assertSame(
            ['resource_after_mtpd', 'supplier_not_assessed', 'supplier_no_plan'],
            $this->issues($process, 'items')
        );

        $dependency->delete(['id' => $dependency->getID()], true);
        $this->assertSame([], RecoveryNeeds::analyze($process)['resources']['items']);
    }

    public function testOtherEntitiesAreCountedNeverNamed(): void
    {
        $other = $this->createTestEntity(0, 'Continuite DEMO B ' . random_int(1000, 9999));
        $site = (int) (new \Location())->add(['name' => 'Repli DEMO 1896', 'entities_id' => 0, 'is_recursive' => 1]);
        $siteB = (int) (new \Location())->add(['name' => 'Repli DEMO B', 'entities_id' => $other]);
        $processA = $this->process('Paie DEMO 1896');
        $processB = $this->process('Processus DEMO B', $other);
        $this->assertGreaterThan(0, $this->link($processA, 'Location', $site));
        $this->assertGreaterThan(0, $this->link($processA, 'Location', $siteB));
        $resourceB = $this->link($processB, 'Location', $site);
        $this->assertGreaterThan(0, $resourceB);

        $_SESSION['glpiactiveentities'] = [0 => 0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        EntityPerimeter::reset();
        $needs = RecoveryNeeds::analyze($processA);
        $this->assertSame(['Repli DEMO 1896'], array_column($needs['resources']['sites'], 'name'));
        $this->assertSame(1, $needs['hidden'], 'Site de B compté.');
        $this->assertSame([], $needs['resources']['sites'][0]['shared']);
        $this->assertSame(1, $needs['resources']['sites'][0]['site']['hidden']);

        $resource = new RecoveryResource();
        $resource->getFromDB($resourceB);
        $this->assertFalse($resource->canViewItem());
        $this->assertFalse($resource->canPurgeItem());
        $this->assertSame(0, $this->link($processB, 'Location', $site));
    }

    public function testTabReportAndEvidenceFollowTheContinuityRight(): void
    {
        $process = $this->process('Paie DEMO 1896');
        RecoveryNeeds::saveLevels($process, [
            4 => ['percent' => '35', 'description' => '<b>Virements</b>', 'staff' => '3'],
        ]);

        ob_start();
        $this->assertTrue(RecoveryResource::displayTabContentForItem($process));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="levels[4][percent]"', $html);
        $this->assertStringContainsString('Saisie papier DEMO', $html, 'Mode dégradé déjà saisi, rappelé.');
        $this->assertStringNotContainsString('<b>Virements</b>', $html);

        $pdf = BusinessProcess::renderContinuityReport($process);
        $this->assertStringContainsString('35 %', $pdf);

        $plan = new ContinuityPlan();
        $planId = (int) $plan->add([
            'name' => 'PCA DEMO 1896', 'plan_type' => ContinuityPlanRules::TYPE_PRA, 'entities_id' => 0,
            '_links_sent' => 1, ContinuityPlan::LINKED_TYPES[BusinessProcess::class] => [$process->getID()],
        ]);
        $this->assertGreaterThan(0, $planId);
        $plan->getFromDB($planId);
        $frozen = $plan->snapshot()['processes'][0]['needs'];
        $this->assertTrue($frozen['filled']);
        $this->assertSame([], $frozen['issues'], 'Les contrôles dépendent du lecteur : jamais figés.');
        $this->assertStringContainsString('35 %', $plan->pdfHtml());

        $evidence = RecoveryNeeds::evidence('A.5.30');
        $this->assertNotNull($evidence);
        $this->assertGreaterThanOrEqual(1, $evidence['levels']);
        $this->assertNull(RecoveryNeeds::evidence('A.5.29'));

        $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = READ;
        ob_start();
        RecoveryResource::displayTabContentForItem($process);
        $this->assertStringNotContainsString('save_levels', (string) ob_get_clean(), 'Lecture seule.');
        $this->assertSame(0, $this->link($process, 'User', 2));

        $_SESSION['glpiactiveprofile'][Installer::CONTINUITY_RIGHT] = 0;
        $this->assertFalse(RecoveryResource::displayTabContentForItem($process));
        $this->assertSame('', (new RecoveryResource())->getTabNameForItem($process));
        $this->assertNull(RecoveryNeeds::evidence('A.5.30'));
    }

    public function testCrisisRoomListsTheResourcesOfTheAffectedProcesses(): void
    {
        $process = $this->process('Paie DEMO 1896');
        $other = $this->process('Commandes DEMO 1896');
        $server = (int) (new \Computer())->add(['name' => 'SRV-DEMO-1896', 'entities_id' => 0]);
        $this->assertGreaterThan(0, (int) (new BusinessProcessItem())->add([
            RecoveryResource::PROCESS_FIELD => $process->getID(), 'itemtype' => 'Computer', 'items_id' => $server,
        ]));
        $this->assertGreaterThan(0, $this->link($process, 'Computer', $server));
        $exercise = new CrisisExercise();
        $this->assertTrue($exercise->getFromDB(CrisisExercise::launch('outage', [], 'tabletop')));

        $needs = RecoveryNeeds::forCrisis($exercise, [['key' => 'Computer:' . $server]]);
        $this->assertSame(['Paie DEMO 1896'], array_column($needs['rows'], 'name'));
        $this->assertNotContains($other->fields['name'], array_column($needs['rows'], 'name'));
        $resource = $needs['rows'][0]['needs']['sections'][0]['rows'][0];
        $this->assertStringContainsString('SRV-DEMO-1896', $resource['name']);
        $this->assertSame(['rows' => [], 'hidden' => 0], RecoveryNeeds::forCrisis($exercise, []));
    }

    public function testPurgedProcessLeavesNothing(): void
    {
        $process = $this->process('Paie DEMO 1896');
        RecoveryNeeds::saveLevels($process, [4 => ['percent' => '35']]);
        $this->assertGreaterThan(0, $this->link($process, 'User', 2));
        $where = [RecoveryResource::PROCESS_FIELD => (int) $process->getID()];
        $this->assertTrue($process->delete(['id' => $process->getID()], true));
        $this->assertSame(0, countElementsInTable(Tables::LEVELS, $where));
        $this->assertSame(0, countElementsInTable(Tables::RESOURCES, $where));
    }
}
