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
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules as Rules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolResult;
use GlpiPlugin\Grcmanager\Services\Risk\SupplierQuestionnaire;
use Supplier;

/**
 * Issue #1433 : outils MCP en lecture seule sur le suivi des fournisseurs (mesures A.5.19 à A.5.22) :
 * fournisseurs suivis, criticité, évaluations (questionnaires), échéances de revue et posture externe.
 *
 * Mêmes données que l'onglet « Sécurité » de la fiche Fournisseur (SupplierSecurityTab::tabData()) et
 * que le bloc « Posture externe » (SupplierPosture::view()), avec les mêmes droits : outil listé
 * seulement si le domaine « suppliers » est exposé ET si l'utilisateur lit les risques fournisseurs
 * (registre sensible) et les fournisseurs de GLPI ; fournisseur relu et vérifié par
 * CommonDBTM::can(READ), risques fournisseurs des entités de la session. Rien n'est écrit ; aucun
 * contact ni aucune personne du fournisseur n'est renvoyé.
 *
 * Criticité d'un fournisseur : le niveau le plus élevé de ses risques fournisseurs non clos (pas de
 * champ dédié dans GLPI ni dans le plugin).
 */
final class McpSupplierTools extends McpToolkit
{
    /** Niveaux de risque, du plus faible au plus fort. */
    private const LEVEL_ORDER = ['low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];
    private const MAX_RISKS = 50;
    private const MAX_EVALUATIONS = 20;

    protected const TOOLS = [
        'grc_list_suppliers' => [
            'List suppliers',
            'List the suppliers followed in the supplier risk register and visible to the user (newest first), '
            . 'with their criticality (highest level of their open supplier risks), their last assessment, their '
            . 'next review date and their external posture (passive e-mail and web checks).',
        ],
        'grc_get_supplier' => [
            'Get a supplier',
            'Get the security follow-up of one supplier by its GLPI id: its supplier risks with their assessments '
            . '(questionnaires) and review dates, the risks of the risk register linked to it and its external '
            . 'posture with the gaps found.',
        ],
    ];

    protected function definitions(): array
    {
        if (
            !$this->exposed(Rules::SCOPE_SUPPLIERS)
            || !(bool) SupplierRisk::canView()
            || !(bool) Supplier::canView()
        ) {
            return [];
        }

        return [
            self::tool('grc_list_suppliers', [
                'criticality'    => self::enumProp(
                    array_keys(self::LEVEL_ORDER),
                    'Criticality: highest level of the open supplier risks'
                ),
                'review_overdue' => self::boolProp('true: only suppliers whose next review date has passed'),
                'search'         => self::stringProp('Text searched in the supplier name', 100),
            ] + self::pageProps(), [], self::pageSchema(self::supplierSchema())),
            self::tool('grc_get_supplier', [
                'id' => self::idProp('GLPI supplier id'),
            ], ['id'], self::objectSchema(['supplier' => self::supplierDetailSchema()])),
        ];
    }

    protected function run(string $name, array $args): McpToolResult
    {
        return match ($name) {
            'grc_list_suppliers' => $this->listSuppliers($args),
            'grc_get_supplier'   => $this->getSupplier((int) $args['id']),
            default              => throw new McpToolError('Unknown tool: ' . $name),
        };
    }

    /**
     * @param array<string, mixed> $args
     */
    private function listSuppliers(array $args): McpToolResult
    {
        global $DB;

        $risks = SupplierRisk::getTable();
        $followed = [];
        foreach (
            $DB->request([
                'SELECT'   => ['suppliers_id'],
                'DISTINCT' => true,
                'FROM'     => $risks,
                'WHERE'    => [['suppliers_id' => ['>', 0]], getEntitiesRestrictCriteria($risks, '', '', true)],
            ]) as $row
        ) {
            $followed[] = (int) $row['suppliers_id'];
        }
        $where = ['id' => $followed === [] ? [0] : $followed, 'is_deleted' => 0];
        if (isset($args['search']) && $args['search'] !== '') {
            $where['name'] = ['LIKE', '%' . $args['search'] . '%'];
        }
        $criticality = $args['criticality'] ?? null;
        $overdueOnly = ($args['review_overdue'] ?? false) === true;

        $format = function (CommonDBTM $supplier) use ($criticality, $overdueOnly): ?array {
            $data = SupplierSecurityTab::tabData((int) $supplier->getID(), $this->today);
            $summary = $this->supplierSummary($supplier, $data);
            if ($criticality !== null && $summary['criticality']['code'] !== $criticality) {
                return null;
            }
            if ($overdueOnly && !$summary['review_overdue']) {
                return null;
            }

            return $summary;
        };

        return $this->page(Supplier::class, Supplier::getTable(), $where, $args, $format);
    }

    private function getSupplier(int $id): McpToolResult
    {
        $supplier = new Supplier();
        $data = $supplier->can($id, READ) && (int) ($supplier->fields['is_deleted'] ?? 0) === 0
            ? SupplierSecurityTab::tabData($id, $this->today) : null;
        if ($data === null || $data['risks'] === []) {
            // Fournisseur absent, invisible ou non suivi : même réponse.
            throw new McpToolError(sprintf(
                'Supplier %d not found, not visible with your rights or without supplier risk.',
                $id
            ));
        }
        $statuses = SupplierRisk::getStatuses();
        $levels = SupplierRisk::getRiskLevels();
        $risks = [];
        foreach (array_slice($data['risks'], 0, self::MAX_RISKS) as $row) {
            $risk = new SupplierRisk();
            if (!$risk->can((int) $row['id'], READ)) {
                continue;
            }
            $evaluations = [];
            foreach (array_slice(SupplierEvaluation::forRisk((int) $row['id']), 0, self::MAX_EVALUATIONS) as $eval) {
                $evaluations[] = self::evaluation($eval);
            }
            $risks[] = [
                'id'             => (int) $row['id'],
                'title'          => (string) $row['title'],
                'risk_level'     => self::coded($row['risk_level'], $levels),
                'status'         => self::coded($row['status'], $statuses),
                'treatment'      => self::coded($risk->fields['treatment'] ?? '', SupplierRisk::getTreatments()),
                'review_date'    => (string) $row['review_date'],
                'review_overdue' => (bool) $row['review_overdue'],
                'evaluations'    => $evaluations,
                'url'            => self::url(SupplierRisk::class, (int) $row['id']),
            ];
        }
        $linked = [];
        // Risques du registre général : seulement si leur domaine est exposé, relus un à un.
        $general = $this->exposed(Rules::SCOPE_RISKS) ? Risk::getRisksLinkedToSupplier($id) : [];
        foreach ($general as $row) {
            $risk = new Risk();
            if (in_array($row['id'], $this->fromAlerts()['risks'], true) || !$risk->can($row['id'], READ)) {
                continue;
            }
            $linked[] = ['title' => (string) $row['title'], 'risk_level' => self::coded(
                $row['risk_level'],
                Risk::getRiskLevels()
            )];
        }

        return new McpToolResult(['supplier' => $this->supplierSummary($supplier, $data) + [
            'risks'        => $risks,
            'linked_risks' => $linked,
            'posture_gaps' => self::postureGaps($supplier->getID()),
        ]], 1);
    }

    /**
     * @param array<string, mixed> $data données de l'onglet (SupplierSecurityTab::tabData())
     * @return array<string, mixed>
     */
    private function supplierSummary(CommonDBTM $supplier, array $data): array
    {
        $worst = '';
        $open = 0;
        $last = null;
        foreach ($data['risks'] ?? [] as $risk) {
            if ((string) $risk['status'] !== 'closed') {
                $open++;
                $level = (string) $risk['risk_level'];
                if ((self::LEVEL_ORDER[$level] ?? 0) > (self::LEVEL_ORDER[$worst] ?? 0)) {
                    $worst = $level;
                }
            }
            $candidate = $risk['last_evaluation'] ?? null;
            if (is_array($candidate) && ($last === null || (string) $candidate['date'] > (string) $last['date'])) {
                $last = $candidate;
            }
        }
        $id = (int) $supplier->getID();

        return [
            'id'               => $id,
            'name'             => (string) $supplier->fields['name'],
            'criticality'      => self::coded($worst, SupplierRisk::getRiskLevels()),
            'supplier_risks'   => count($data['risks'] ?? []),
            'open_risks'       => $open,
            'next_review_date' => (string) ($data['next_review'] ?? ''),
            'review_overdue'   => (bool) ($data['review_overdue'] ?? false),
            'last_assessment'  => $last === null ? null : [
                'date'   => (string) $last['date'],
                'status' => self::coded($last['status'], self::labels(SupplierEvaluation::getStatuses())),
                'score'  => $last['score'] === null ? null : (int) $last['score'],
                'level'  => self::coded((string) ($last['level'] ?? ''), self::labels(SupplierEvaluation::getLevels())),
            ],
            'posture'          => self::posture($id),
            'entity'           => self::entityName((int) ($supplier->fields['entities_id'] ?? 0)),
            'url'              => self::url(Supplier::class, $id),
        ];
    }

    /**
     * Évaluation (questionnaire) d'un risque fournisseur : date, statut, score et niveau.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function evaluation(array $row): array
    {
        $score = $row['score'] === null ? null : (int) $row['score'];

        return [
            'id'     => (int) $row['id'],
            'name'   => (string) ($row['name'] !== '' ? $row['name'] : ($row['template_name'] ?? '')),
            'date'   => (string) ($row['evaluation_date'] ?? ''),
            'status' => self::coded($row['status'] ?? '', self::labels(SupplierEvaluation::getStatuses())),
            'score'  => $score,
            'level'  => self::coded(
                (string) SupplierQuestionnaire::level($score),
                self::labels(SupplierEvaluation::getLevels())
            ),
            'url'    => self::url(SupplierEvaluation::class, (int) $row['id']),
        ];
    }

    /**
     * Posture externe du fournisseur, ou null (module désactivé, droit absent).
     *
     * @return array<string, mixed>|null
     */
    private static function posture(int $suppliersId): ?array
    {
        $view = SupplierPosture::view($suppliersId);
        if ($view === null) {
            return null;
        }

        return [
            'domain'     => (string) $view['domain'],
            'checked'    => (bool) $view['checked'],
            'last_check' => SupplierPosture::lastCheck($suppliersId),
            'worst'      => (string) $view['worst'],
            'gaps'       => count($view['findings']),
        ];
    }

    /**
     * Écarts de la posture externe (code, gravité, libellé).
     *
     * @return list<array{code: string, severity: string, label: string}>
     */
    private static function postureGaps(int $suppliersId): array
    {
        $view = SupplierPosture::view($suppliersId);
        $gaps = [];
        foreach ($view['findings'] ?? [] as $finding) {
            $gaps[] = [
                'code'     => (string) $finding['code'],
                'severity' => (string) $finding['severity'],
                'label'    => self::text((string) $finding['label'], 300),
            ];
        }

        return $gaps;
    }

    /**
     * Libellés seuls d'une liste [libellé, classes, icône...].
     *
     * @param array<string, array<int, string>> $entries
     * @return array<string, string>
     */
    private static function labels(array $entries): array
    {
        return array_map(static fn (array $entry): string => (string) $entry[0], $entries);
    }

    /**
     * @return array<string, mixed>
     */
    private static function supplierSchema(): array
    {
        $string = self::type('string');
        $int = self::type('integer');
        $assessment = self::objectSchema([
            'date'   => $string,
            'status' => self::codedSchema(),
            'score'  => self::type('integer', true),
            'level'  => self::codedSchema(),
        ]);
        $assessment['type'] = ['object', 'null'];
        $posture = self::objectSchema([
            'domain'     => $string,
            'checked'    => self::type('boolean'),
            'last_check' => $string,
            'worst'      => $string,
            'gaps'       => $int,
        ]);
        $posture['type'] = ['object', 'null'];

        return self::objectSchema([
            'id'               => $int,
            'name'             => $string,
            'criticality'      => self::codedSchema(),
            'supplier_risks'   => $int,
            'open_risks'       => $int,
            'next_review_date' => $string,
            'review_overdue'   => self::type('boolean'),
            'last_assessment'  => $assessment,
            'posture'          => $posture,
            'entity'           => $string,
            'url'              => $string,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function supplierDetailSchema(): array
    {
        $string = self::type('string');
        $schema = self::supplierSchema();
        $schema['properties']['risks'] = self::arraySchema(self::objectSchema([
            'id'             => self::type('integer'),
            'title'          => $string,
            'risk_level'     => self::codedSchema(),
            'status'         => self::codedSchema(),
            'treatment'      => self::codedSchema(),
            'review_date'    => $string,
            'review_overdue' => self::type('boolean'),
            'evaluations'    => self::arraySchema(self::objectSchema([
                'id'     => self::type('integer'),
                'name'   => $string,
                'date'   => $string,
                'status' => self::codedSchema(),
                'score'  => self::type('integer', true),
                'level'  => self::codedSchema(),
                'url'    => $string,
            ])),
            'url'            => $string,
        ]));
        $schema['properties']['linked_risks'] = self::arraySchema(self::objectSchema([
            'title'      => $string,
            'risk_level' => self::codedSchema(),
        ]));
        $schema['properties']['posture_gaps'] = self::arraySchema(self::objectSchema([
            'code' => $string, 'severity' => $string, 'label' => $string,
        ]));
        $schema['required'] = array_keys($schema['properties']);

        return $schema;
    }
}
