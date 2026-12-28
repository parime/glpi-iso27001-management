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

namespace GlpiPlugin\Grcmanager;

use CommonDBTM;
use Dropdown;
use GlpiPlugin\Grcmanager\Services\Continuity\BusinessImpactRules;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryExerciseRules;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryStrategyRules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules as Rules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolResult;

/**
 * Issue #1433 : outils MCP en lecture seule sur la continuité d'activité (ISO 27001, A.5.29 et
 * A.5.30) : analyses d'impact (BIA : DMIA, RTO, RPO), plans de continuité et de reprise, tests de
 * reprise et tests des plans avec leur résultat.
 *
 * Mêmes données et mêmes droits que les écrans : processus métier (BusinessProcess, droit
 * « continuité », entités de la session, CommonDBTM::can(READ)), registre des plans
 * (ContinuityPlan::register(), plans hors corbeille des entités de la session) et leurs tests
 * (ContinuityPlanTesting::forPlan()), tests de reprise d'un processus
 * (BusinessProcessRecovery::getForProcess()) ; un exercice de crise n'est nommé que si l'incident
 * qui le porte est lisible ET si le domaine des incidents est exposé. Rien n'est écrit ; les auteurs
 * des tests ne sont pas renvoyés.
 */
final class McpContinuityTools extends McpToolkit
{
    private const MAX_TESTS = 50;
    private const MAX_PLAN_TEXT = 2000;

    protected const TOOLS = [
        'grc_list_business_processes' => [
            'List business impact analyses',
            'List the business processes visible to the user (newest first) with their business impact analysis: '
            . 'maximum tolerable period of disruption (MTPD), recovery time objective (RTO) and recovery point '
            . 'objective (RPO) in hours, date of the analysis, consistency issues and the last recovery test.',
        ],
        'grc_get_business_process' => [
            'Get a business impact analysis',
            'Get the business impact analysis of one business process by its id, with all its recovery tests '
            . '(measured recovery time and data loss against the RTO and RPO, result) and the continuity plans '
            . 'that cover it.',
        ],
        'grc_list_continuity_plans' => [
            'List continuity plans',
            'List the business continuity and disaster recovery plans visible to the user (newest first): type, '
            . 'version, approval status, next review date, last test and its result, gaps.',
        ],
        'grc_get_continuity_plan' => [
            'Get a continuity plan',
            'Get one continuity or recovery plan by its id: scope, activation criteria, objectives, covered '
            . 'processes and all its tests and exercises with their result and the gaps found.',
        ],
    ];

    /** @var array<int, array<string, mixed>>|null registre des plans lisibles, par identifiant */
    private ?array $register = null;

    protected function definitions(): array
    {
        if (!$this->exposed(Rules::SCOPE_CONTINUITY)) {
            return [];
        }
        $tools = [];
        if ((bool) BusinessProcess::canView()) {
            $tools[] = self::tool('grc_list_business_processes', [
                'search'      => self::stringProp('Text searched in the process name', 100),
                'issues_only' => self::boolProp('true: only processes with a consistency issue or a failed test'),
            ] + self::pageProps(), [], self::pageSchema(self::processSchema()));
            $tools[] = self::tool('grc_get_business_process', [
                'id' => self::idProp('Business process id'),
            ], ['id'], self::objectSchema(['process' => self::processDetailSchema()]));
        }
        if ((bool) ContinuityPlan::canView()) {
            $tools[] = self::tool('grc_list_continuity_plans', [
                'plan_type' => self::enumProp(array_keys(ContinuityPlan::typeLabels()), 'Plan type'),
                'status'    => self::enumProp(array_keys(ContinuityPlan::statusLabels()), 'Approval status'),
                'gaps_only' => self::boolProp('true: only plans with at least one gap'),
                'search'    => self::stringProp('Text searched in the plan name', 100),
            ] + self::pageProps(), [], self::pageSchema(self::planSchema()));
            $tools[] = self::tool('grc_get_continuity_plan', [
                'id' => self::idProp('Continuity plan id'),
            ], ['id'], self::objectSchema(['plan' => self::planDetailSchema()]));
        }

        return $tools;
    }

    protected function run(string $name, array $args): McpToolResult
    {
        return match ($name) {
            'grc_list_business_processes' => $this->listProcesses($args),
            'grc_get_business_process'    => $this->getProcess((int) $args['id']),
            'grc_list_continuity_plans'   => $this->listPlans($args),
            'grc_get_continuity_plan'     => $this->getPlan((int) $args['id']),
            default                       => throw new McpToolError('Unknown tool: ' . $name),
        };
    }

    /**
     * @param array<string, mixed> $args
     */
    private function listProcesses(array $args): McpToolResult
    {
        $where = [];
        if (isset($args['search']) && $args['search'] !== '') {
            $where['name'] = ['LIKE', '%' . $args['search'] . '%'];
        }
        $issuesOnly = ($args['issues_only'] ?? false) === true;
        $format = function (CommonDBTM $process) use ($issuesOnly): ?array {
            if (!$process instanceof BusinessProcess) {
                return null;
            }
            $summary = $this->processSummary($process, BusinessProcessRecovery::getForProcess($process));

            return $issuesOnly && $summary['issues'] === [] ? null : $summary;
        };

        return $this->page(BusinessProcess::class, BusinessProcess::getTable(), $where, $args, $format);
    }

    private function getProcess(int $id): McpToolResult
    {
        $process = new BusinessProcess();
        if (!$process->can($id, READ)) {
            throw new McpToolError(sprintf('Business process %d not found or not visible with your rights.', $id));
        }
        $tests = BusinessProcessRecovery::getForProcess($process);
        $plans = [];
        if ((bool) ContinuityPlan::canView()) {
            foreach (ContinuityPlan::plansForProcess($process) as $plan) {
                $plans[] = [
                    'name'    => (string) $plan['name'],
                    'type'    => (string) $plan['type'],
                    'version' => (string) $plan['version'],
                    'status'  => (string) $plan['status_label'],
                ];
            }
        }

        return new McpToolResult(['process' => $this->processSummary($process, $tests) + [
            'description' => self::text($process->fields['description'] ?? '', 1500),
            'tests'       => array_map(
                fn (array $test): array => $this->recoveryTest($test),
                array_slice($tests, 0, self::MAX_TESTS)
            ),
            'plans'       => $plans,
        ]], 1);
    }

    /**
     * @param list<array<string, mixed>> $tests tests évalués (getForProcess()), le plus récent d'abord
     * @return array<string, mixed>
     */
    private function processSummary(BusinessProcess $process, array $tests): array
    {
        $f = $process->fields;
        $id = (int) $f['id'];
        $mtpd = (int) ($f['mtpd_hours'] ?? 0);
        $rto = (int) ($f['rto_hours'] ?? 0);
        $rpo = (int) ($f['rpo_hours'] ?? 0);
        $grid = BusinessImpactRules::grid(BusinessImpact::getRows($id));
        $issues = BusinessImpactRules::objectiveIssues($mtpd, $rto, $rpo, $grid);
        $last = $tests[0] ?? null;
        if ($last === null) {
            $issues[] = 'recovery_untested';
        } else {
            // Mêmes contrôles que l'analyse du processus (BusinessProcess::analyze()).
            if (RecoveryStrategyRules::exceedsRto($rto, (int) $last['minutes'])) {
                $issues[] = 'recovery_above_rto';
            }
            $lostMinutes = $last['rpo_minutes'] === null ? null : (int) $last['rpo_minutes'];
            if (RecoveryExerciseRules::exceedsRpo($rpo, $lostMinutes)) {
                $issues[] = 'recovery_above_rpo';
            }
        }
        $labels = BusinessProcess::getIssueLabels();
        $programme = BusinessProcessRecovery::processProgramme($process, $tests, $this->today);

        return [
            'id'                 => $id,
            'name'               => (string) $f['name'],
            'criticality'        => (int) ($f['businesscriticities_id'] ?? 0) > 0
                ? (string) Dropdown::getDropdownName('glpi_businesscriticities', (int) $f['businesscriticities_id'])
                : '',
            'mtpd_hours'         => $mtpd > 0 ? $mtpd : null,
            'rto_hours'          => $rto > 0 ? $rto : null,
            'rpo_hours'          => $rpo > 0 ? $rpo : null,
            'bia_date'           => (string) ($f['bia_date'] ?? ''),
            'issues'             => array_map(
                static fn (string $code): array => self::coded($code, $labels),
                array_values(array_unique($issues))
            ),
            'recovery_tests'     => count($tests),
            'last_recovery_test' => $last === null ? null : $this->recoveryTest($last),
            'next_test_due'      => (string) ($programme['due_date'] ?? ''),
            'next_test_status'   => (string) ($programme['due_status'] ?? ''),
            'entity'             => self::entityName((int) ($f['entities_id'] ?? 0)),
            'url'                => self::url(BusinessProcess::class, $id),
        ];
    }

    /**
     * Test de reprise évalué (BusinessProcessRecovery::getForProcess()).
     *
     * @param array<string, mixed> $test
     * @return array<string, mixed>
     */
    private function recoveryTest(array $test): array
    {
        $labels = array_map(
            static fn (array $entry): string => (string) $entry[2],
            BusinessProcessRecovery::resultLabels()
        );

        return [
            'date'              => (string) $test['test_date'],
            'type'              => (string) $test['type'],
            'exercise'          => $this->exercise($test),
            'measured_minutes'  => (int) $test['minutes'],
            'data_loss_minutes' => $test['rpo_minutes'] === null ? null : (int) $test['rpo_minutes'],
            'rto_exceeded'      => (bool) $test['exceeds'],
            'rpo_exceeded'      => (bool) $test['rpo_exceeds'],
            'result'            => self::coded((string) $test['result'], $labels),
            // Texte saisi pendant la crise d'un incident issu d'une alerte interne : jamais transmis.
            'comment'           => in_array((int) $test['id'], $this->fromAlerts()['recovery_tests'], true)
                ? '' : self::text((string) $test['comment'], 300),
        ];
    }

    /**
     * Exercice ou crise à l'origine d'un test. Le libellé d'une crise réelle est le nom de
     * l'incident : il n'est donné que si les incidents sont exposés, et jamais pour un incident créé
     * depuis une alerte interne.
     *
     * @param array<string, mixed> $test
     */
    private function exercise(array $test): string
    {
        $exercise = new CrisisExercise();
        if (
            (string) $test['exercise'] === ''
            || !$this->exposed(Rules::SCOPE_INCIDENTS)
            || !$exercise->getFromDB((int) $test['exercise_id'])
        ) {
            return '';
        }
        $incidentId = (int) $exercise->fields['plugin_grcmanager_securityincidents_id'];

        return in_array($incidentId, $this->fromAlerts()['incidents'], true) ? '' : (string) $test['exercise'];
    }

    /**
     * @param array<string, mixed> $args
     */
    private function listPlans(array $args): McpToolResult
    {
        $where = ['is_deleted' => 0];
        foreach (['plan_type', 'status'] as $field) {
            if (isset($args[$field])) {
                $where[$field] = $args[$field];
            }
        }
        if (isset($args['search']) && $args['search'] !== '') {
            $where['name'] = ['LIKE', '%' . $args['search'] . '%'];
        }
        $gapsOnly = ($args['gaps_only'] ?? false) === true;
        $format = function (CommonDBTM $plan) use ($gapsOnly): ?array {
            $summary = $this->planSummary((int) $plan->getID());
            if ($summary === null || ($gapsOnly && $summary['gaps'] === [])) {
                return null;
            }

            return $summary;
        };

        return $this->page(ContinuityPlan::class, ContinuityPlan::getTable(), $where, $args, $format);
    }

    private function getPlan(int $id): McpToolResult
    {
        $plan = new ContinuityPlan();
        $summary = $plan->can($id, READ) && empty($plan->fields['is_deleted']) ? $this->planSummary($id) : null;
        if ($summary === null) {
            throw new McpToolError(sprintf('Continuity plan %d not found or not visible with your rights.', $id));
        }
        $f = $plan->fields;
        $texts = [];
        foreach (['scope', 'activation_criteria', 'activation_authority', 'objectives', 'fallback'] as $field) {
            $texts[$field] = self::text($f[$field] ?? '', self::MAX_PLAN_TEXT);
        }
        $texts['activation_authority'] = $this->person($texts['activation_authority']);
        $processes = [];
        foreach ($plan->coveredProcesses() as $process) {
            $processes[] = ['name' => (string) ($process['name'] ?? ''), 'rto' => (string) ($process['rto'] ?? '')];
        }
        $tests = [];
        foreach (array_slice(ContinuityPlanTesting::forPlan($plan), 0, self::MAX_TESTS) as $test) {
            // Textes saisis pendant la crise d'un incident issu d'une alerte interne : jamais transmis.
            $hidden = in_array((int) $test['id'], $this->fromAlerts()['plan_tests'], true);
            $tests[] = [
                'date'     => (string) $test['test_date'],
                'type'     => (string) $test['type'],
                'exercise' => $this->exercise($test),
                'result'   => ['code' => (string) $test['result'], 'label' => (string) $test['result_label']],
                'summary'  => $hidden ? '' : self::text((string) $test['summary'], 1000),
                'gaps'     => $hidden ? '' : self::text((string) $test['gaps'], 1000),
            ];
        }

        return new McpToolResult(['plan' => $summary + $texts + [
            'covered_processes' => $processes,
            'tests'             => $tests,
        ]], 1);
    }

    /**
     * Plan présenté par le registre (mêmes calculs que l'écran), ou null s'il n'y figure pas.
     *
     * @return array<string, mixed>|null
     */
    private function planSummary(int $id): ?array
    {
        if ($this->register === null) {
            $this->register = [];
            foreach (ContinuityPlan::register($this->today) as $row) {
                $this->register[(int) $row['id']] = $row;
            }
        }
        $row = $this->register[$id] ?? null;
        if ($row === null) {
            return null;
        }
        $gapLabels = ContinuityPlan::gapLabels();

        return [
            'id'                    => $id,
            'name'                  => (string) $row['name'],
            'plan_type'             => ['code' => (string) $row['type'], 'label' => (string) $row['type_label']],
            'version'               => (string) $row['version'],
            'status'                => ['code' => (string) $row['status'], 'label' => (string) $row['status_label']],
            'owner'                 => $this->person((string) $row['owner']),
            'date_approved'         => (string) $row['date_approved'],
            'next_review_date'      => (string) $row['next_review'],
            'review_status'         => (string) $row['review_status'],
            'last_test_date'        => (string) $row['last_test'],
            'last_test_result'      => self::coded((string) $row['last_result'], array_map(
                static fn (array $entry): string => (string) $entry[2],
                ContinuityPlanTesting::resultLabels()
            )),
            'test_status'           => (string) $row['test_status'],
            'covered_process_count' => (int) $row['process_count'],
            'gaps'                  => array_map(
                static fn (string $gap): array => self::coded($gap, $gapLabels),
                array_values($row['gaps'])
            ),
            'entity'                => (string) $row['entity'],
            'url'                   => self::url(ContinuityPlan::class, $id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function recoveryTestSchema(): array
    {
        $string = self::type('string');

        return self::objectSchema([
            'date'              => $string,
            'type'              => $string,
            'exercise'          => $string,
            'measured_minutes'  => self::type('integer'),
            'data_loss_minutes' => self::type('integer', true),
            'rto_exceeded'      => self::type('boolean'),
            'rpo_exceeded'      => self::type('boolean'),
            'result'            => self::codedSchema(),
            'comment'           => $string,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function processSchema(): array
    {
        $string = self::type('string');
        $hours = self::type('integer', true);
        $last = self::recoveryTestSchema();
        $last['type'] = ['object', 'null'];

        return self::objectSchema([
            'id'                 => self::type('integer'),
            'name'               => $string,
            'criticality'        => $string,
            'mtpd_hours'         => $hours,
            'rto_hours'          => $hours,
            'rpo_hours'          => $hours,
            'bia_date'           => $string,
            'issues'             => self::arraySchema(self::codedSchema()),
            'recovery_tests'     => self::type('integer'),
            'last_recovery_test' => $last,
            'next_test_due'      => $string,
            'next_test_status'   => $string,
            'entity'             => $string,
            'url'                => $string,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function processDetailSchema(): array
    {
        $string = self::type('string');
        $schema = self::processSchema();
        $schema['properties']['description'] = $string;
        $schema['properties']['tests'] = self::arraySchema(self::recoveryTestSchema());
        $schema['properties']['plans'] = self::arraySchema(self::objectSchema([
            'name' => $string, 'type' => $string, 'version' => $string, 'status' => $string,
        ]));
        $schema['required'] = array_keys($schema['properties']);

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function planSchema(): array
    {
        $string = self::type('string');

        return self::objectSchema([
            'id'                    => self::type('integer'),
            'name'                  => $string,
            'plan_type'             => self::codedSchema(),
            'version'               => $string,
            'status'                => self::codedSchema(),
            'owner'                 => $string,
            'date_approved'         => $string,
            'next_review_date'      => $string,
            'review_status'         => $string,
            'last_test_date'        => $string,
            'last_test_result'      => self::codedSchema(),
            'test_status'           => $string,
            'covered_process_count' => self::type('integer'),
            'gaps'                  => self::arraySchema(self::codedSchema()),
            'entity'                => $string,
            'url'                   => $string,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function planDetailSchema(): array
    {
        $string = self::type('string');
        $schema = self::planSchema();
        foreach (['scope', 'activation_criteria', 'activation_authority', 'objectives', 'fallback'] as $field) {
            $schema['properties'][$field] = $string;
        }
        $schema['properties']['covered_processes'] = self::arraySchema(self::objectSchema([
            'name' => $string, 'rto' => $string,
        ]));
        $schema['properties']['tests'] = self::arraySchema(self::objectSchema([
            'date'     => $string,
            'type'     => $string,
            'exercise' => $string,
            'result'   => self::codedSchema(),
            'summary'  => $string,
            'gaps'     => $string,
        ]));
        $schema['required'] = array_keys($schema['properties']);

        return $schema;
    }
}
