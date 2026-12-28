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
use GlpiPlugin\Grcmanager\Services\Audit\CertificationAuditRules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules as Rules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolResult;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1433 : outils MCP en lecture seule sur les audits (ISO 27001, 9.2 et 10.2) : programme
 * pluriannuel, audits planifiés et réalisés, constats et non-conformités avec leurs actions
 * correctives.
 *
 * Mêmes règles que les outils de l'issue #876 (McpToolkit) : outil listé seulement si le domaine
 * « audits » est exposé ET si l'utilisateur voit l'écran (Audit::canView(), Nonconformity::canView()) ;
 * entités de la session, fiche relue et vérifiée par CommonDBTM::can(READ) ; une fiche invisible et
 * une fiche introuvable donnent la même réponse ; rien n'est écrit. Chaque outil déclare son
 * schéma de sortie (outputSchema).
 */
final class McpAuditTools extends McpToolkit
{
    /** Constats d'un audit renvoyés au plus par grc_get_audit. */
    private const MAX_FINDINGS = 100;
    /** Processus du programme renvoyés au plus par grc_audit_programme. */
    private const MAX_PROCESSES = 200;
    /** Textes libres d'un constat. */
    private const FINDING_TEXTS = [
        'title', 'description', 'root_cause', 'correction', 'corrective_action', 'preventive_action',
    ];

    protected const TOOLS = [
        'grc_audit_programme' => [
            'Audit programme',
            'Multi-year internal audit programme of the current certification cycle: for each process of the '
            . 'management system, whether it was audited, is planned or is late each year, the audits without a '
            . 'process and the clauses never audited during the cycle.',
        ],
        'grc_list_audits' => [
            'List audits',
            'List the internal and certification audits visible to the user (newest first), planned or carried '
            . 'out, with their number of open findings.',
        ],
        'grc_get_audit' => [
            'Get an audit',
            'Get the full record of one audit by its id: scope, objectives, criteria, conclusion and its findings '
            . 'with their corrective actions.',
        ],
        'grc_list_findings' => [
            'List audit findings',
            'List the findings (nonconformities, observations, areas of concern, opportunities for improvement) '
            . 'visible to the user, newest first, with their root cause, correction, corrective and preventive '
            . 'actions and due date. Use `open: true` for the findings whose action is not carried out yet.',
        ],
    ];

    protected function definitions(): array
    {
        if (!$this->exposed(Rules::SCOPE_AUDITS) || !(bool) Audit::canView()) {
            return [];
        }
        $tools = [
            self::tool('grc_audit_programme', [
                'cycle_start' => [
                    'type' => 'integer', 'minimum' => 2000, 'maximum' => 2100,
                    'description' => 'First year of the certification cycle (default: the configured cycle)',
                ],
            ], [], $this->programmeSchema()),
            self::tool('grc_list_audits', [
                'status'     => self::enumProp(array_keys(Audit::getStatuses()), 'Audit status'),
                'audit_type' => self::enumProp(CertificationAuditRules::AUDIT_TYPES, 'Audit type'),
                'year'       => [
                    'type' => 'integer', 'minimum' => 2000, 'maximum' => 2100,
                    'description' => 'Year of the audit (date carried out, otherwise planned date)',
                ],
                'search'     => self::stringProp('Text searched in the audit title', 100),
            ] + self::pageProps(), [], self::pageSchema(self::auditSchema())),
            self::tool('grc_get_audit', [
                'id' => self::idProp('Audit id'),
            ], ['id'], self::objectSchema(['audit' => self::auditDetailSchema()])),
        ];
        if ((bool) Nonconformity::canView()) {
            $tools[] = self::tool('grc_list_findings', [
                'open'         => self::boolProp(
                    'true: only findings whose action is not carried out (open or in treatment); '
                    . 'false: only closed or verified ones'
                ),
                'status'       => self::enumProp(array_keys(Nonconformity::getStatuses()), 'Finding status'),
                'finding_type' => self::enumProp(array_keys(Nonconformity::getFindingTypes()), 'Finding type'),
                'severity'     => self::enumProp(array_keys(Nonconformity::getSeverities()), 'Severity'),
                'audit_id'     => self::idProp('Only the findings of this audit'),
                'overdue'      => self::boolProp('true: only open findings whose due date has passed'),
            ] + self::pageProps(), [], self::pageSchema(self::findingSchema()));
        }

        return $tools;
    }

    protected function run(string $name, array $args): McpToolResult
    {
        return match ($name) {
            'grc_audit_programme' => $this->programme($args),
            'grc_list_audits'     => $this->listAudits($args),
            'grc_get_audit'       => $this->getAudit((int) $args['id']),
            'grc_list_findings'   => $this->listFindings($args),
            default               => throw new McpToolError('Unknown tool: ' . $name),
        };
    }

    /**
     * @param array<string, mixed> $args
     */
    private function programme(array $args): McpToolResult
    {
        $start = AuditProgramme::cycleStart($args['cycle_start'] ?? null);
        $matrix = AuditProgramme::programme($start, $this->today);
        $years = array_map('intval', $matrix['years'] ?? []);
        $processes = [];
        foreach (array_slice($matrix['rows'] ?? [], 0, self::MAX_PROCESSES) as $row) {
            $cells = [];
            foreach ($years as $year) {
                $cell = $row['cells'][$year] ?? ['state' => '', 'audits' => []];
                $cells[] = [
                    'year'      => $year,
                    'state'     => (string) $cell['state'],
                    'audit_ids' => array_values(array_map(
                        static fn (array $audit): int => (int) $audit['id'],
                        $cell['audits'] ?? []
                    )),
                ];
            }
            $processes[] = [
                'id'    => (int) $row['id'],
                'name'  => self::text((string) $row['label'], 300),
                'state' => (string) $row['state'],
                'years' => $cells,
            ];
        }
        $unassigned = array_map(static fn (array $audit): array => [
            'id'     => (int) $audit['id'],
            'title'  => (string) $audit['title'],
            'status' => (string) $audit['status'],
            'date'   => (string) $audit['date'],
        ], $matrix['unassigned'] ?? []);
        $clauses = array_map(static fn (array $row): array => [
            'code'  => (string) ($row['code'] ?? ''),
            'label' => self::text((string) ($row['label'] ?? ''), 300),
        ], $matrix['clauses_never'] ?? []);

        return new McpToolResult([
            'as_of'                  => $this->today,
            'cycle_start'            => $start,
            'years'                  => $years,
            'summary'                => [
                'processes' => (int) ($matrix['total'] ?? 0),
                'audited'   => (int) ($matrix['covered'] ?? 0),
                'planned'   => (int) ($matrix['planned'] ?? 0),
                'late'      => (int) ($matrix['late'] ?? 0),
                'never'     => (int) ($matrix['uncovered'] ?? 0),
                'percent'   => (int) ($matrix['percent'] ?? 0),
            ],
            'processes'              => $processes,
            'audits_without_process' => $unassigned,
            'audits_with_gaps'       => (int) ($matrix['gap_audits'] ?? 0),
            'clauses_never_audited'  => $clauses,
            'controls_never_audited' => (int) ($matrix['controls_never'] ?? 0),
        ], count($processes));
    }

    /**
     * @param array<string, mixed> $args
     */
    private function listAudits(array $args): McpToolResult
    {
        $where = [];
        foreach (['status', 'audit_type'] as $field) {
            if (isset($args[$field])) {
                $where[$field] = $args[$field];
            }
        }
        if (isset($args['year'])) {
            $from = sprintf('%04d-01-01', (int) $args['year']);
            $to = sprintf('%04d-12-31', (int) $args['year']);
            $where[] = ['OR' => [
                ['actual_date' => ['>=', $from], 'AND' => ['actual_date' => ['<=', $to]]],
                ['actual_date' => null, 'planned_date' => ['>=', $from], 'AND' => ['planned_date' => ['<=', $to]]],
            ]];
        }
        if (isset($args['search']) && $args['search'] !== '') {
            $where['title'] = ['LIKE', '%' . $args['search'] . '%'];
        }

        return $this->page(
            Audit::class,
            Audit::getTable(),
            $where,
            $args,
            fn (CommonDBTM $audit): array => $this->auditSummary($audit)
        );
    }

    private function getAudit(int $id): McpToolResult
    {
        $audit = new Audit();
        if (!$audit->can($id, READ)) {
            throw new McpToolError(sprintf('Audit %d not found or not visible with your rights.', $id));
        }
        $f = $audit->fields;
        $findings = [];
        if ((bool) Nonconformity::canView()) {
            foreach ($this->auditFindings($id) as $finding) {
                $findings[] = $this->findingSummary($finding);
            }
        }

        return new McpToolResult(['audit' => $this->auditSummary($audit) + [
            'scope'                  => self::text($f['scope'] ?? ''),
            'objectives'             => self::text($f['objectives'] ?? ''),
            'criteria'               => self::text($f['criteria'] ?? ''),
            'conclusion'             => self::text($f['conclusion'] ?? ''),
            'certification_standard' => (string) ($f['certification_standard'] ?? ''),
            'findings'               => $findings,
        ]], 1);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function listFindings(array $args): McpToolResult
    {
        $where = self::without($this->fromAlerts()['nonconformities']);
        foreach (['status', 'finding_type', 'severity'] as $field) {
            if (isset($args[$field])) {
                $where[$field] = $args[$field];
            }
        }
        $openStatuses = array_values(array_filter(
            array_keys(Nonconformity::getStatuses()),
            [CertificationAuditRules::class, 'isOpen']
        ));
        if (isset($args['open'])) {
            $where[] = $args['open'] === true
                ? ['status' => $openStatuses]
                : ['NOT' => ['status' => $openStatuses]];
        }
        if (($args['overdue'] ?? false) === true) {
            $where[] = ['status' => $openStatuses];
            $where[] = ['due_date' => ['<', $this->today]];
        }
        if (isset($args['audit_id'])) {
            $where['plugin_grcmanager_audits_id'] = (int) $args['audit_id'];
        }

        return $this->page(
            Nonconformity::class,
            Nonconformity::getTable(),
            $where,
            $args,
            fn (CommonDBTM $finding): array => $this->findingSummary($finding)
        );
    }

    /**
     * Constats lisibles d'un audit, les plus récents d'abord.
     *
     * @return list<Nonconformity>
     */
    private function auditFindings(int $auditId): array
    {
        global $DB;

        $table = Nonconformity::getTable();
        $where = ['plugin_grcmanager_audits_id' => $auditId]
            + self::without($this->fromAlerts()['nonconformities']);
        if ($DB->fieldExists($table, 'entities_id')) {
            $where[] = getEntitiesRestrictCriteria($table, '', '', $DB->fieldExists($table, 'is_recursive'));
        }
        $out = [];
        foreach ($DB->request(['FROM' => $table, 'WHERE' => $where, 'ORDER' => 'id DESC']) as $row) {
            $finding = new Nonconformity();
            if ($finding->can((int) $row['id'], READ)) {
                $out[] = $finding;
            }
            if (count($out) >= self::MAX_FINDINGS) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSummary(CommonDBTM $audit): array
    {
        $f = $audit->fields;
        $id = (int) $f['id'];

        return [
            'id'            => $id,
            'title'         => (string) $f['title'],
            'audit_type'    => self::coded(
                ($f['audit_type'] ?? '') === '' ? CertificationAuditRules::TYPE_INTERNAL : $f['audit_type'],
                CertificationFinding::getAuditTypes()
            ),
            'status'        => self::coded($f['status'] ?? '', Audit::getStatuses()),
            'planned_date'  => (string) ($f['planned_date'] ?? ''),
            'actual_date'   => (string) ($f['actual_date'] ?? ''),
            'auditor'       => $this->userName((int) ($f['users_id'] ?? 0)),
            'responsible'   => $this->userName((int) ($f['users_id_responsible'] ?? 0)),
            'lead_auditor'  => $this->person((string) ($f['lead_auditor'] ?? '')),
            'open_findings' => $this->openFindings($id),
            'entity'        => self::entityName((int) ($f['entities_id'] ?? 0)),
            'url'           => self::url(Audit::class, $id),
        ];
    }

    /**
     * Constats non levés de l'audit, dans les entités de la session (0 sans le droit de les voir), comptés
     * comme les constats transmis.
     */
    private function openFindings(int $auditId): int
    {
        global $DB;

        if (!(bool) Nonconformity::canView()) {
            return 0;
        }
        $table = Nonconformity::getTable();
        $open = array_values(array_filter(
            array_keys(Nonconformity::getStatuses()),
            [CertificationAuditRules::class, 'isOpen']
        ));
        $where = ['plugin_grcmanager_audits_id' => $auditId, 'status' => $open]
            + self::without($this->fromAlerts()['nonconformities']);
        if ($DB->fieldExists($table, 'entities_id')) {
            $where[] = getEntitiesRestrictCriteria($table, '', '', $DB->fieldExists($table, 'is_recursive'));
        }
        // Issue #1592 : constats des normes de la session, comme get_audit.
        $where[] = ItemStandard::criteria(Nonconformity::class, $table);

        return countElementsInTable($table, $where);
    }

    /**
     * @return array<string, mixed>
     */
    private function findingSummary(CommonDBTM $finding): array
    {
        $f = $finding->fields;
        $status = (string) ($f['status'] ?? '');
        $open = CertificationAuditRules::isOpen($status);
        $due = (string) ($f['due_date'] ?? '');
        $auditId = (int) ($f['plugin_grcmanager_audits_id'] ?? 0);
        $audit = null;
        if ($auditId > 0) {
            $item = new Audit();
            // L'audit n'est nommé que s'il est lisible (constat d'un audit d'une autre entité).
            $audit = $item->can($auditId, READ)
                ? ['id' => $auditId, 'title' => (string) $item->fields['title']]
                : null;
        }

        $texts = $this->findingTexts($f);

        return [
            'id'                        => (int) $f['id'],
            'title'                     => $texts['title'],
            'finding_type'              => self::coded($f['finding_type'] ?? '', Nonconformity::getFindingTypes()),
            'severity'                  => self::coded($f['severity'] ?? '', Nonconformity::getSeverities()),
            'status'                    => self::coded($status, Nonconformity::getStatuses()),
            'is_open'                   => $open,
            'audit'                     => $audit,
            'requirement_reference'     => (string) ($f['requirement_reference'] ?? ''),
            'description'               => $texts['description'],
            'root_cause'                => $texts['root_cause'],
            'correction'                => $texts['correction'],
            'corrective_action'         => $texts['corrective_action'],
            'preventive_action'         => $texts['preventive_action'],
            'owner'                     => $this->userName((int) ($f['users_id'] ?? 0)),
            'due_date'                  => $due,
            'is_overdue'                => $open && $due !== '' && $due < $this->today,
            'closure_verification_date' => (string) ($f['closure_verification_date'] ?? ''),
            'entity'                    => self::entityName((int) ($f['entities_id'] ?? 0)),
            'url'                       => self::url(Nonconformity::class, (int) $f['id']),
        ];
    }

    /**
     * Textes d'un constat, sans le nom de l'incident auquel il est rattaché quand les incidents ne
     * sont pas exposés ou que celui-ci n'est pas lisible (Nonconformity::presetFromCve() l'écrit dans
     * le titre et la description).
     *
     * @param array<string, mixed> $f
     * @return array<string, string>
     */
    private function findingTexts(array $f): array
    {
        $raw = [];
        foreach (self::FINDING_TEXTS as $field) {
            $raw[$field] = (string) ($f[$field] ?? '');
        }
        $incidentId = (int) ($f['plugin_grcmanager_securityincidents_id'] ?? 0);
        if ($incidentId > 0) {
            $incident = new PluginGrcmanagerSecurityIncident();
            $found = $incident->getFromDB($incidentId);
            if (!$found || !$this->exposed(Rules::SCOPE_INCIDENTS) || !$incident->can($incidentId, READ)) {
                $raw = Rules::maskIncidentName(
                    $raw,
                    $found ? (string) $incident->fields['name'] : '',
                    (string) ($f['cve_id'] ?? '')
                );
            }
        }
        $texts = array_map(static fn (string $text): string => self::text($text, 1500), $raw);
        $texts['title'] = $raw['title'];

        return $texts;
    }

    /**
     * @return array<string, mixed>
     */
    private static function auditSchema(): array
    {
        $string = self::type('string');

        return self::objectSchema([
            'id'            => self::type('integer'),
            'title'         => $string,
            'audit_type'    => self::codedSchema(),
            'status'        => self::codedSchema(),
            'planned_date'  => $string,
            'actual_date'   => $string,
            'auditor'       => $string,
            'responsible'   => $string,
            'lead_auditor'  => $string,
            'open_findings' => self::type('integer'),
            'entity'        => $string,
            'url'           => $string,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function auditDetailSchema(): array
    {
        $schema = self::auditSchema();
        $string = self::type('string');
        foreach (['scope', 'objectives', 'criteria', 'conclusion', 'certification_standard'] as $field) {
            $schema['properties'][$field] = $string;
        }
        $schema['properties']['findings'] = self::arraySchema(self::findingSchema());
        $schema['required'] = array_keys($schema['properties']);

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function findingSchema(): array
    {
        $string = self::type('string');
        $audit = self::objectSchema(['id' => self::type('integer'), 'title' => $string]);
        $audit['type'] = ['object', 'null'];

        return self::objectSchema([
            'id'                        => self::type('integer'),
            'title'                     => $string,
            'finding_type'              => self::codedSchema(),
            'severity'                  => self::codedSchema(),
            'status'                    => self::codedSchema(),
            'is_open'                   => self::type('boolean'),
            'audit'                     => $audit,
            'requirement_reference'     => $string,
            'description'               => $string,
            'root_cause'                => $string,
            'correction'                => $string,
            'corrective_action'         => $string,
            'preventive_action'         => $string,
            'owner'                     => $string,
            'due_date'                  => $string,
            'is_overdue'                => self::type('boolean'),
            'closure_verification_date' => $string,
            'entity'                    => $string,
            'url'                       => $string,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function programmeSchema(): array
    {
        $int = self::type('integer');
        $string = self::type('string');

        return self::objectSchema([
            'as_of'                  => $string,
            'cycle_start'            => $int,
            'years'                  => self::arraySchema($int),
            'summary'                => self::objectSchema([
                'processes' => $int, 'audited' => $int, 'planned' => $int, 'late' => $int, 'never' => $int,
                'percent'   => $int,
            ]),
            'processes'              => self::arraySchema(self::objectSchema([
                'id'    => $int,
                'name'  => $string,
                'state' => $string,
                'years' => self::arraySchema(self::objectSchema([
                    'year' => $int, 'state' => $string, 'audit_ids' => self::arraySchema($int),
                ])),
            ])),
            'audits_without_process' => self::arraySchema(self::objectSchema([
                'id' => $int, 'title' => $string, 'status' => $string, 'date' => $string,
            ])),
            'audits_with_gaps'       => $int,
            'clauses_never_audited'  => self::arraySchema(self::objectSchema(['code' => $string, 'label' => $string])),
            'controls_never_audited' => $int,
        ]);
    }
}
