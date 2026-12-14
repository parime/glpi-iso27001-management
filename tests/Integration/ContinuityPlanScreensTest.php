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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Services\Continuity\ContinuityPlanDefaults;
use GlpiPlugin\Grcmanager\Services\Continuity\ContinuityPlanRules as Rules;
use Group;
use Group_User;

/**
 * Issue #1513 (couverture) : écrans et réglages des plans de continuité (PCA, PRA, PCI, PRI) :
 * réglages bornés et tracés, préremplissage d'un nouveau plan selon le réglage, onglet du processus
 * métier limité aux plans lisibles, membres actifs de l'astreinte figés dans le plan, valeurs de
 * la liste échappées.
 */
final class ContinuityPlanScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    /** @var array<string, mixed> */
    private array $get = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->get = $_GET;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        $_GET = $this->get;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function process(string $name, int $entityId = 0): BusinessProcess
    {
        $process = new BusinessProcess();
        $id = (int) $process->add([
            'name' => $name, 'rto_hours' => 4, 'rpo_hours' => 4, 'entities_id' => $entityId, 'is_recursive' => 1,
        ]);
        $this->assertGreaterThan(0, $id);
        $process->getFromDB($id);

        return $process;
    }

    /** @param array<string, mixed> $input */
    private function plan(string $name, array $input = []): ContinuityPlan
    {
        $plan = new ContinuityPlan();
        $id = (int) $plan->add($input + [
            'name' => $name, 'plan_type' => Rules::TYPE_PRI, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $this->assertGreaterThan(0, $id);
        $plan->getFromDB($id);

        return $plan;
    }

    public function testSettingsAreBoundedAndTraced(): void
    {
        $before = countElementsInTable(AuditLog::getTable(), ['action' => 'config_change']);
        ContinuityPlan::saveSettings(['review_months' => 999, 'reminder_days' => -4, 'prefill' => '']);

        $this->assertSame(
            ['review_months' => Rules::MAX_REVIEW_MONTHS, 'reminder_days' => 0, 'prefill' => false],
            ContinuityPlan::settings()
        );
        $this->assertSame($before + 1, countElementsInTable(AuditLog::getTable(), ['action' => 'config_change']));

        ContinuityPlan::saveSettings(['review_months' => 'x', 'reminder_days' => 'x', 'prefill' => '1']);
        $this->assertSame([
            'review_months' => Rules::DEFAULT_REVIEW_MONTHS,
            'reminder_days' => Rules::DEFAULT_REMINDER_DAYS,
            'prefill'       => true,
        ], ContinuityPlan::settings());
    }

    public function testANewPlanIsPrefilledOnlyWhenTheSettingAsksForIt(): void
    {
        $_GET['plan_type'] = Rules::TYPE_PRA;
        ContinuityPlan::saveSettings(['review_months' => 12, 'reminder_days' => 30, 'prefill' => '1']);
        $plan = new ContinuityPlan();
        ob_start();
        $this->assertTrue($plan->showForm(0));
        ob_end_clean();
        $this->assertSame(Rules::TYPE_PRA, $plan->fields['plan_type']);
        $this->assertSame(Rules::STATUS_DRAFT, $plan->fields['status']);
        foreach (ContinuityPlanDefaults::texts(Rules::TYPE_PRA) as $field => $text) {
            $this->assertSame($text, $plan->fields[$field], $field);
        }

        ContinuityPlan::saveSettings(['review_months' => 12, 'reminder_days' => 30, 'prefill' => '']);
        $_GET['plan_type'] = 'PHPU1513bogus';
        $empty = new ContinuityPlan();
        ob_start();
        $empty->showForm(0);
        ob_end_clean();
        $this->assertSame(Rules::TYPE_PCA, $empty->fields['plan_type'], 'type inconnu : PCA');
        $this->assertSame('', trim((string) ($empty->fields['scope'] ?? '')), 'aucun texte prérempli');

        // Plan existant : formulaire avec son lien d'export.
        $existing = $this->plan('PHPU-1513-PLAN-FORM');
        ob_start();
        $existing->showForm($existing->getID());
        $this->assertStringContainsString(
            htmlescape(ContinuityPlan::getExportURL($existing->getID())),
            (string) ob_get_clean()
        );
    }

    public function testTheProcessTabOnlyShowsReadablePlansInTheTrashExcluded(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-BCP-N');
        $south = $this->createTestEntity(0, 'PHPU-1513-BCP-S');
        EntityPerimeter::reset();
        $process = $this->process('PHPU-1513-PROC-01');
        $this->plan('PHPU-1513-PLAN-B', [
            'entities_id' => $north, 'is_recursive' => 0, '_links_sent' => 1, '_processes' => [$process->getID()],
        ]);
        $this->plan('PHPU-1513-PLAN-A', [
            'entities_id' => $north, 'is_recursive' => 0, '_links_sent' => 1, '_processes' => [$process->getID()],
        ]);
        $this->plan('PHPU-1513-PLAN-SOUTH', [
            'entities_id' => $south, 'is_recursive' => 0, '_links_sent' => 1, '_processes' => [$process->getID()],
        ]);
        $trashed = $this->plan('PHPU-1513-PLAN-TRASH', [
            'entities_id' => $north, 'is_recursive' => 0, '_links_sent' => 1, '_processes' => [$process->getID()],
        ]);
        $trashed->delete(['id' => $trashed->getID()]);

        $_SESSION['glpiactive_entity'] = $north;
        $_SESSION['glpiactiveentities'] = [$north];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$north]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();

        $plans = ContinuityPlan::plansForProcess($process);
        $this->assertSame(['PHPU-1513-PLAN-A', 'PHPU-1513-PLAN-B'], array_column($plans, 'name'), 'triés par nom');
        $this->assertSame(Rules::TYPE_PRI, array_search($plans[0]['type'], ContinuityPlan::typeShortLabels(), true));
        $this->assertNotSame('', (new ContinuityPlan())->getTabNameForItem($process));
        ob_start();
        $this->assertTrue(ContinuityPlan::displayTabContentForItem($process));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-PLAN-A', $html);
        $this->assertStringNotContainsString('PHPU-1513-PLAN-SOUTH', $html);
        $this->assertStringNotContainsString('PHPU-1513-PLAN-TRASH', $html);

        // Un processus purgé quitte les plans.
        ContinuityPlan::forgetItem(BusinessProcess::class, $process->getID());
        $this->assertSame([], ContinuityPlan::plansForProcess($process));
        $this->assertSame('', (new ContinuityPlan())->getTabNameForItem(new BusinessProcess()));
    }

    public function testTheSnapshotNamesOnlyActiveOnCallMembers(): void
    {
        $groupId = (int) (new Group())->add(['name' => 'PHPU-1513-ONCALL', 'entities_id' => 0]);
        $active = $this->createTestUser('Zoe', 'PHPU1513Active');
        $inactive = $this->createTestUser('Yann', 'PHPU1513Inactive');
        global $DB;
        $DB->update('glpi_users', ['is_active' => 0], ['id' => $inactive]);
        foreach ([$active, $inactive] as $userId) {
            (new Group_User())->add(['groups_id' => $groupId, 'users_id' => $userId]);
        }
        $plan = $this->plan('PHPU-1513-PLAN-SNAP', ['groups_id_oncall' => $groupId, 'scope' => 'PHPU-1513-SCOPE']);

        $snapshot = $plan->snapshot();
        $this->assertSame([getUserName($active)], $snapshot['oncall_members']);
        $this->assertSame('PHPU-1513-ONCALL', $snapshot['oncall']);
        $this->assertSame('PHPU-1513-SCOPE', $snapshot['scope']);
        $this->assertSame(Rules::TYPE_PRI, $snapshot['plan_type']);
    }

    public function testListValuesMenuAndRegisterPage(): void
    {
        foreach (ContinuityPlan::typeLabels() as $type => $label) {
            $this->assertSame(htmlescape($label), ContinuityPlan::getSpecificValueToDisplay('plan_type', $type));
        }
        $this->assertSame('&lt;b&gt;', ContinuityPlan::getSpecificValueToDisplay('plan_type', '<b>'));
        $this->assertSame(
            htmlescape(ContinuityPlan::statusLabels()[Rules::STATUS_DRAFT][0]),
            ContinuityPlan::getSpecificValueToDisplay('status', ['status' => Rules::STATUS_DRAFT])
        );

        $menu = ContinuityPlan::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertSame(ContinuityPlan::getSearchURL(false), $menu['page']);

        $this->plan('PHPU-1513-PLAN-LIST');
        ob_start();
        ContinuityPlan::showRegister();
        $this->assertStringContainsString('PHPU-1513-PLAN-LIST', (string) ob_get_clean());

        $right = $_SESSION['glpiactiveprofile'][ContinuityPlan::RIGHTNAME] ?? 0;
        $_SESSION['glpiactiveprofile'][ContinuityPlan::RIGHTNAME] = 0;
        $this->assertFalse(ContinuityPlan::getMenuContent(), 'aucun menu sans droit');
        $_SESSION['glpiactiveprofile'][ContinuityPlan::RIGHTNAME] = $right;
        $this->assertSame([], (new ContinuityPlan())->linkChoices(\Computer::class), 'type non liable');
    }
}
