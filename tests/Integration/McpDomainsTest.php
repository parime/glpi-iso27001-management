<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\Install\ContinuityPlanTables;
use GlpiPlugin\Grcmanager\McpTools;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolResources;
use GlpiPlugin\Grcmanager\SupplierRisk;
use Opis\JsonSchema\Validator;
use Supplier;

/**
 * Issue #1433 : outils MCP des audits, des fournisseurs et de la continuité. Ce qu'un utilisateur
 * de l'entité A ne voit pas dans l'interface (fiches de l'entité B) ne sort pas par MCP, ni par un
 * outil ni par une ressource ; un outil n'est donné qu'avec le droit de l'écran ; chaque résultat
 * respecte le schéma de sortie déclaré (outputSchema), vérifié par un validateur JSON Schema.
 */
final class McpDomainsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    private string $marker = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->marker = 'MCP1433-' . random_int(100000, 999999);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    private static function tools(): McpTools
    {
        return new McpTools(McpRules::SCOPES, date('Y-m-d'));
    }

    /**
     * @return list<string>
     */
    private static function toolNames(McpTools $tools): array
    {
        return array_column($tools->tools(), 'name');
    }

    /**
     * @param list<int> $entities
     */
    private function limitToEntities(array $entities): void
    {
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
        $_SESSION['glpiactive_entity'] = $entities[0];
        // Entités de test filles de la racine : la racine est leur seul ancêtre (fiches récursives).
        $_SESSION['glpiparententities'] = [0];
        $_SESSION['glpiparententities_string'] = "'0'";
    }

    /**
     * Appelle un outil et vérifie que le résultat respecte son schéma de sortie.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function call(McpTools $tools, string $name, array $arguments = []): array
    {
        $definition = null;
        foreach ($tools->tools() as $tool) {
            if ($tool['name'] === $name) {
                $definition = $tool;
            }
        }
        $this->assertIsArray($definition, 'Tool listed: ' . $name);
        $this->assertArrayHasKey('outputSchema', $definition, 'Output schema declared: ' . $name);
        $data = $tools->call($name, $arguments)->data;
        $result = (new Validator())->validate(
            json_decode((string) json_encode($data)),
            (string) json_encode($definition['outputSchema'])
        );
        $this->assertTrue(
            $result->isValid(),
            $name . ' does not follow its output schema: ' . json_encode($result->error()?->info()->path())
            . ' ' . ($result->error()?->message() ?? '')
        );

        return $data;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function assertRefused(McpTools $tools, string $name, array $arguments): void
    {
        try {
            $tools->call($name, $arguments);
            $this->fail($name . ' must refuse ' . json_encode($arguments));
        } catch (McpToolError $e) {
            $this->assertStringContainsString('not', $e->getMessage());
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function entities(): array
    {
        return [
            $this->createTestEntity(0, 'MCP entity A ' . $this->marker),
            $this->createTestEntity(0, 'MCP entity B ' . $this->marker),
        ];
    }

    public function testAuditsAndFindingsOfAnotherEntityDoNotLeak(): void
    {
        [$entityA, $entityB] = $this->entities();
        $audits = [];
        $findings = [];
        foreach (['A' => $entityA, 'B' => $entityB] as $suffix => $entity) {
            $audits[$suffix] = (int) (new Audit())->add([
                'title' => $this->marker . ' audit ' . $suffix, 'entities_id' => $entity,
                'planned_date' => date('Y-m-d'), 'status' => 'planned',
            ]);
            $findings[$suffix] = (int) (new Nonconformity())->add([
                'title' => $this->marker . ' finding ' . $suffix, 'entities_id' => $entity,
                'plugin_grcmanager_audits_id' => $audits[$suffix], 'finding_type' => 'nonconformity',
                'severity' => 'major', 'status' => 'open', 'due_date' => date('Y-m-d', strtotime('-10 days')),
                'corrective_action' => 'Fix ' . $suffix,
            ]);
            $this->assertGreaterThan(0, $audits[$suffix]);
            $this->assertGreaterThan(0, $findings[$suffix]);
        }

        $all = $this->call(self::tools(), 'grc_list_audits', ['search' => $this->marker]);
        $this->assertEqualsCanonicalizing(array_values($audits), array_column($all['items'], 'id'));

        $this->limitToEntities([$entityA]);
        $tools = self::tools();
        $visible = $this->call($tools, 'grc_list_audits', ['search' => $this->marker]);
        $this->assertSame([$audits['A']], array_column($visible['items'], 'id'));
        $this->assertSame(1, $visible['items'][0]['open_findings']);

        $audit = $this->call($tools, 'grc_get_audit', ['id' => $audits['A']])['audit'];
        $this->assertSame([$findings['A']], array_column($audit['findings'], 'id'));
        $this->assertSame('Fix A', $audit['findings'][0]['corrective_action']);
        $this->assertTrue($audit['findings'][0]['is_overdue']);
        $this->assertRefused($tools, 'grc_get_audit', ['id' => $audits['B']]);

        $open = $this->call($tools, 'grc_list_findings', ['open' => true, 'overdue' => true]);
        $this->assertContains($findings['A'], array_column($open['items'], 'id'));
        $this->assertNotContains($findings['B'], array_column($open['items'], 'id'));
        $byAudit = $this->call($tools, 'grc_list_findings', ['audit_id' => $audits['B']]);
        $this->assertSame([], $byAudit['items'], 'The findings of B stay hidden, even by audit id.');
        $closed = $this->call($tools, 'grc_list_findings', ['open' => false, 'audit_id' => $audits['A']]);
        $this->assertSame([], $closed['items']);

        $programme = $this->call($tools, 'grc_audit_programme');
        $this->assertSame(3, count($programme['years']));
        $this->assertStringNotContainsString($this->marker . ' audit B', (string) json_encode($programme));
    }

    public function testSuppliersOfAnotherEntityDoNotLeak(): void
    {
        [$entityA, $entityB] = $this->entities();
        $suppliers = [];
        foreach (['A' => $entityA, 'B' => $entityB] as $suffix => $entity) {
            $suppliers[$suffix] = (int) (new Supplier())->add([
                'name' => $this->marker . ' supplier ' . $suffix, 'entities_id' => $entity,
            ]);
            $this->assertGreaterThan(0, (int) (new SupplierRisk())->add([
                'title' => $this->marker . ' supplier risk ' . $suffix, 'suppliers_id' => $suppliers[$suffix],
                'entities_id' => $entity, 'probability' => 'probable', 'impact' => 'high',
                'review_date' => date('Y-m-d', strtotime('-1 day')),
            ]));
        }
        // Fournisseur commun (entité racine, récursif) suivi dans A et dans B.
        $shared = (int) (new Supplier())->add([
            'name' => $this->marker . ' shared supplier', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $this->assertGreaterThan(0, $shared);
        foreach (['A' => $entityA, 'B' => $entityB] as $suffix => $entity) {
            $this->assertGreaterThan(0, (int) (new SupplierRisk())->add([
                'title'        => $this->marker . ' shared risk ' . $suffix,
                'suppliers_id' => $shared,
                'entities_id'  => $entity,
            ]));
        }

        $all = $this->call(self::tools(), 'grc_list_suppliers', ['search' => $this->marker]);
        $this->assertEqualsCanonicalizing(
            [$suppliers['A'], $suppliers['B'], $shared],
            array_column($all['items'], 'id')
        );

        $this->limitToEntities([$entityA]);
        $tools = self::tools();
        $visible = $this->call($tools, 'grc_list_suppliers', ['search' => $this->marker]);
        $this->assertEqualsCanonicalizing([$suppliers['A'], $shared], array_column($visible['items'], 'id'));
        $overdue = $this->call($tools, 'grc_list_suppliers', ['search' => $this->marker, 'review_overdue' => true]);
        $this->assertSame([$suppliers['A']], array_column($overdue['items'], 'id'));

        $supplier = $this->call($tools, 'grc_get_supplier', ['id' => $suppliers['A']])['supplier'];
        $this->assertSame('high', $supplier['criticality']['code']);
        $this->assertTrue($supplier['review_overdue']);
        $sharedRecord = (string) json_encode($this->call($tools, 'grc_get_supplier', ['id' => $shared]));
        $this->assertStringContainsString($this->marker . ' shared risk A', $sharedRecord);
        $this->assertStringNotContainsString($this->marker . ' shared risk B', $sharedRecord);
        $this->assertRefused($tools, 'grc_get_supplier', ['id' => $suppliers['B']]);
    }

    public function testContinuityOfAnotherEntityDoesNotLeak(): void
    {
        global $DB;

        [$entityA, $entityB] = $this->entities();
        $processes = [];
        $plans = [];
        foreach (['A' => $entityA, 'B' => $entityB] as $suffix => $entity) {
            $processes[$suffix] = (int) (new BusinessProcess())->add([
                'name' => $this->marker . ' process ' . $suffix, 'entities_id' => $entity,
                'mtpd_hours' => 24, 'rto_hours' => 4, 'rpo_hours' => 1,
            ]);
            $this->assertGreaterThan(0, $processes[$suffix]);
            (new BusinessProcessRecovery())->add([
                'plugin_grcmanager_businessprocesses_id' => $processes[$suffix],
                'test_date' => date('Y-m-d'), 'measured_minutes' => 300, 'comment' => 'Test ' . $suffix,
            ]);
            $plans[$suffix] = (int) (new ContinuityPlan())->add([
                'name' => $this->marker . ' plan ' . $suffix, 'plan_type' => 'pri', 'entities_id' => $entity,
                'scope' => 'Scope ' . $suffix,
            ]);
            $this->assertGreaterThan(0, $plans[$suffix]);
            $DB->insert(ContinuityPlanTables::TESTS, [
                ContinuityPlan::FK => $plans[$suffix], 'test_date' => date('Y-m-d'), 'result' => 'failed',
                'summary' => 'Summary ' . $suffix, 'gaps' => 'Gap ' . $suffix,
            ]);
        }

        $this->limitToEntities([$entityA]);
        $tools = self::tools();
        $list = $this->call($tools, 'grc_list_business_processes', ['search' => $this->marker]);
        $this->assertSame([$processes['A']], array_column($list['items'], 'id'));
        $process = $list['items'][0];
        $this->assertSame(4, $process['rto_hours']);
        $this->assertSame(300, $process['last_recovery_test']['measured_minutes']);
        $this->assertTrue($process['last_recovery_test']['rto_exceeded'], '5 h measured for a 4 h RTO.');
        $this->assertContains('recovery_above_rto', array_column($process['issues'], 'code'));
        $detail = $this->call($tools, 'grc_get_business_process', ['id' => $processes['A']])['process'];
        $this->assertCount(1, $detail['tests']);
        $this->assertRefused($tools, 'grc_get_business_process', ['id' => $processes['B']]);

        $plansList = $this->call($tools, 'grc_list_continuity_plans', ['search' => $this->marker]);
        $this->assertSame([$plans['A']], array_column($plansList['items'], 'id'));
        $this->assertSame('failed', $plansList['items'][0]['last_test_result']['code']);
        $plan = $this->call($tools, 'grc_get_continuity_plan', ['id' => $plans['A']])['plan'];
        $this->assertSame('Scope A', $plan['scope']);
        $this->assertSame(['Gap A'], array_column($plan['tests'], 'gaps'));
        $this->assertRefused($tools, 'grc_get_continuity_plan', ['id' => $plans['B']]);
    }

    public function testEachDomainNeedsItsRight(): void
    {
        $domains = [
            Audit::RIGHTNAME          => ['grc_audit_programme', 'grc_list_audits', 'grc_list_findings'],
            SupplierRisk::RIGHTNAME   => ['grc_list_suppliers', 'grc_get_supplier'],
            ContinuityPlan::RIGHTNAME => ['grc_list_continuity_plans', 'grc_list_business_processes'],
        ];
        foreach ($domains as $right => $names) {
            $saved = $_SESSION['glpiactiveprofile'][$right] ?? null;
            $_SESSION['glpiactiveprofile'][$right] = 0;
            $tools = self::tools();
            foreach ($names as $name) {
                $this->assertNotContains($name, self::toolNames($tools), $name . ' without ' . $right);
                try {
                    $tools->call($name, []);
                    $this->fail($name . ' must not run without ' . $right);
                } catch (McpToolError) {
                    $this->addToAssertionCount(1);
                }
            }
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }

        $names = self::toolNames(new McpTools([McpRules::SCOPE_RISKS], date('Y-m-d')));
        $this->assertNotContains('grc_list_audits', $names, 'A domain that is not exposed gives no tool.');
        $this->assertNotContains('grc_list_suppliers', $names);
        $this->assertNotContains('grc_list_continuity_plans', $names);
    }

    public function testResourcesFollowTheToolsRightsAndEntities(): void
    {
        [$entityA, $entityB] = $this->entities();
        $auditB = (int) (new Audit())->add(['title' => $this->marker . ' audit B', 'entities_id' => $entityB]);
        $auditA = (int) (new Audit())->add(['title' => $this->marker . ' audit A', 'entities_id' => $entityA]);

        $this->limitToEntities([$entityA]);
        $resources = new McpToolResources(self::tools());
        $this->assertContains('grcmanager://audits/programme', array_column($resources->resources(), 'uri'));
        $read = $resources->read('grcmanager://audits/' . $auditA);
        $this->assertIsArray($read);
        $this->assertStringContainsString($this->marker . ' audit A', $read['contents'][0]['text']);
        $this->assertNull($resources->read('grcmanager://audits/' . $auditB), 'Same answer as a missing audit.');

        $_SESSION['glpiactiveprofile'][Audit::RIGHTNAME] = 0;
        $denied = new McpToolResources(self::tools());
        $this->assertNotContains('grcmanager://audits/programme', array_column($denied->resources(), 'uri'));
        $this->assertNull($denied->read('grcmanager://audits/' . $auditA));
    }
}
