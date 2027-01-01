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

namespace GlpiPlugin\Grcmanager\Services\Dashboard;

use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskSearchCriteria;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;

/**
 * Data providers for the plugin's `Hooks::DASHBOARD_CARDS` entries (registered in
 * setup.php/hook.php). Each public static method matches the calling convention GLPI's
 * `Glpi\Dashboard\Grid` uses for a card's `provider` callable, one `array $params` argument,
 * returning the shape the chosen native widget (`bigNumber`/`multipleNumber`/`pie`) expects.
 *
 * NOTE: depends on GLPI's runtime global $DB, not unit-tested in isolation, same exclusion
 * rationale as the sibling plugin glpi-vulnerability-manager, see phpstan.neon.dist.
 */
final class DashboardCardService
{
    /**
     * Issue #166 : score de maturité cyber, sur 100.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function maturityScore(array $params = []): array
    {
        return [
            'number' => \GlpiPlugin\Grcmanager\Maturity::current()['score'],
            'label'  => $params['label'] ?? __('Maturity score (out of 100)', 'grcmanager'),
            'icon'   => 'ti ti-gauge',
            'url'    => \GlpiPlugin\Grcmanager\Maturity::getSearchURL(),
        ];
    }

    /**
     * Issue #614 : nombre d'écarts de cohérence du SMSI, calculé à la demande avec les droits et les
     * entités de la personne qui regarde le tableau de bord (ConsistencyCheck::run()).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function ismsConsistencyGaps(array $params = []): array
    {
        $summary = \GlpiPlugin\Grcmanager\ConsistencyCheck::summarize(\GlpiPlugin\Grcmanager\ConsistencyCheck::run());

        return [
            'number' => $summary['gaps'],
            'label'  => $params['label'] ?? \GlpiPlugin\Grcmanager\IsmsWording::consistencyGapsLabel(),
            'icon'   => 'ti ti-list-check',
            'url'    => \GlpiPlugin\Grcmanager\ConsistencyCheck::getSearchURL(),
        ];
    }

    /**
     * Issue #619 : score de préparation à la certification (sur 100), calculé à la demande avec les
     * droits et les entités de la personne qui regarde le tableau de bord.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function certificationReadinessScore(array $params = []): array
    {
        $summary = \GlpiPlugin\Grcmanager\CertificationReadiness::report()['summary'];

        return [
            'number' => $summary['score'] ?? 0,
            'label'  => $params['label'] ?? __('Progress towards certification (out of 100)', 'grcmanager'),
            'icon'   => 'ti ti-certificate',
            'url'    => \GlpiPlugin\Grcmanager\CertificationReadiness::getSearchURL(),
        ];
    }

    /**
     * Issue #536 : mesures de la SoA suivie par l'entité active, ou par l'entité donnée par le
     * rapport PDF de la SoA (clé grcmanager_soa_entity).
     *
     * @param array<string, mixed> $params
     * @return array<string, int>
     */
    private static function soaCriteria(array $params): array
    {
        $entityId = isset($params['grcmanager_soa_entity'])
            ? (int) $params['grcmanager_soa_entity']
            : null;

        $soaEntity = \GlpiPlugin\Grcmanager\EntityPerimeter::soaEntity($entityId);

        return ['glpi_plugin_grcmanager_controls.entities_id' => $soaEntity];
    }

    /**
     * Issue #1184 : adresse de la liste d'un registre filtrée sur les critères d'un chiffre du
     * tableau de bord. La liste applique ses droits et ses entités habituels.
     *
     * @param class-string $itemtype
     * @param list<array<string, mixed>> $criteria
     */
    private static function searchUrl(string $itemtype, array $criteria): string
    {
        return $itemtype::getSearchURL() . '?' . RiskSearchCriteria::query($criteria);
    }

    public static function openRisksCount(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'COUNT' => 'c',
            'FROM' => 'glpi_plugin_grcmanager_risks',
            'WHERE' => array_merge(
                ['status' => ['identified', 'in_treatment']],
                \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_risks')
            ),
        ])->current()['c'];

        return [
            'number' => $count,
            // Issue #1184 : le chiffre ouvre la liste des risques correspondants (droits de la liste).
            'url' => self::searchUrl(\GlpiPlugin\Grcmanager\Risk::class, [
                ['link' => 'AND', 'criteria' => [
                    ['field' => 8, 'searchtype' => 'equals', 'value' => 'identified'],
                    ['link' => 'OR', 'field' => 8, 'searchtype' => 'equals', 'value' => 'in_treatment'],
                ]],
            ]),
            'label' => $params['label'] ?? __('Open risks', 'grcmanager'),
            'icon' => 'ti ti-shield-exclamation',
        ];
    }

    public static function risksByLevel(array $params = []): array
    {
        global $DB;

        $countsByLevel = array_fill_keys(['low', 'medium', 'high', 'critical'], 0);

        $rows = $DB->request([
            'SELECT' => ['risk_level', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_risks',
            'WHERE' => \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_risks'),
            'GROUPBY' => 'risk_level',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByLevel[$row['risk_level']])) {
                $countsByLevel[$row['risk_level']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByLevel as $level => $count) {
            $data[] = ['label' => $level, 'number' => $count, 'url' => self::searchUrl(
                \GlpiPlugin\Grcmanager\Risk::class,
                [['field' => 5, 'searchtype' => 'equals', 'value' => $level]]
            )];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('Risks by level', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    public static function risksByCategory(array $params = []): array
    {
        global $DB;

        $countsByCategory = array_fill_keys(
            ['people', 'process', 'physical', 'third_party', 'technical'],
            0
        );

        $rows = $DB->request([
            'SELECT' => ['category', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_risks',
            'WHERE' => \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_risks'),
            'GROUPBY' => 'category',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByCategory[$row['category']])) {
                $countsByCategory[$row['category']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByCategory as $category => $count) {
            $data[] = ['label' => $category, 'number' => $count, 'url' => self::searchUrl(
                \GlpiPlugin\Grcmanager\Risk::class,
                [['field' => 2, 'searchtype' => 'equals', 'value' => $category]]
            )];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('Risks by category', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    public static function risksPendingReviewCount(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'COUNT' => 'c',
            'FROM' => 'glpi_plugin_grcmanager_risks',
            'WHERE' => array_merge([
                'status' => ['<>', 'closed'],
                new QueryExpression('(review_date IS NULL OR review_date <= CURDATE())'),
            ], \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_risks')),
        ])->current()['c'];

        return [
            'number' => $count,
            // Même définition que le compte : non clos, sans date de revue ou date atteinte.
            'url' => self::searchUrl(\GlpiPlugin\Grcmanager\Risk::class, [
                ['field' => 8, 'searchtype' => 'notequals', 'value' => 'closed'],
                ['link' => 'AND', 'criteria' => [
                    ['field' => 9, 'searchtype' => 'contains', 'value' => 'NULL'],
                    [
                        'link' => 'OR', 'field' => 9, 'searchtype' => 'lessthan',
                        'value' => date('Y-m-d', strtotime('+1 day')),
                    ],
                ]],
            ]),
            'label' => $params['label'] ?? __('Risks pending review', 'grcmanager'),
            'icon' => 'ti ti-calendar-due',
        ];
    }

    /**
     * Issue #145 : preuves expirées ou expirant dans EvidenceValidity::WARNING_DAYS jours, dans
     * les entités de l'utilisateur ; lien vers la liste triée par date de validité.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function evidencesToRenewCount(array $params = []): array
    {
        global $DB, $CFG_GLPI;

        $warningDays = \GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity::WARNING_DAYS;
        $limit = date('Y-m-d', strtotime('+' . $warningDays . ' days'));
        $count = (int) $DB->request([
            'COUNT' => 'c',
            'FROM'  => 'glpi_plugin_grcmanager_evidences',
            'WHERE' => [
                ['NOT' => ['valid_until' => null]],
                ['valid_until' => ['<=', $limit]],
            ] + \getEntitiesRestrictCriteria('glpi_plugin_grcmanager_evidences', '', '', true),
        ])->current()['c'];

        return [
            'number' => $count,
            'url'    => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/evidence.php',
            'label'  => $params['label'] ?? __('Expired evidence or evidence to renew', 'grcmanager'),
            'icon'   => 'ti ti-calendar-time',
        ];
    }

    /**
     * SoA completion progress (Sprint 3, clause 6.1.3): "X/93 contrôles revus", a control counts
     * as reviewed as soon as it has been explicitly saved once through the form (see
     * \GlpiPlugin\Grcmanager\Control::validateAndMarkReviewed()), regardless of the applicability chosen.
     */
    public static function soaReviewedCount(array $params = []): array
    {
        global $DB;

        $soa = self::soaCriteria($params);
        $total = (int) $DB->request([
            'COUNT' => 'c',
            'FROM'  => 'glpi_plugin_grcmanager_controls',
            'WHERE' => $soa,
        ])->current()['c'];

        $reviewed = (int) $DB->request([
            'COUNT' => 'c',
            'FROM'  => 'glpi_plugin_grcmanager_controls',
            'WHERE' => ['is_reviewed' => 1] + $soa,
        ])->current()['c'];

        return [
            'number' => $reviewed,
            'label' => $params['label'] ?? sprintf(
                __('SoA controls reviewed (%d total)', 'grcmanager'),
                $total
            ),
            'icon' => 'ti ti-checklist',
        ];
    }

    public static function soaByApplicability(array $params = []): array
    {
        global $DB;

        $countsByApplicability = array_fill_keys(['yes', 'no', 'partial'], 0);

        $rows = $DB->request([
            'SELECT' => ['applicability', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_controls',
            'WHERE' => self::soaCriteria($params),
            'GROUPBY' => 'applicability',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByApplicability[$row['applicability']])) {
                $countsByApplicability[$row['applicability']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByApplicability as $applicability => $count) {
            $data[] = ['label' => $applicability, 'number' => $count];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('SoA controls by applicability', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    public static function soaByImplementationStatus(array $params = []): array
    {
        global $DB;

        $countsByStatus = array_fill_keys(
            ['not_started', 'in_progress', 'implemented', 'verified'],
            0
        );

        $rows = $DB->request([
            'SELECT' => ['implementation_status', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_controls',
            'WHERE' => self::soaCriteria($params),
            'GROUPBY' => 'implementation_status',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByStatus[$row['implementation_status']])) {
                $countsByStatus[$row['implementation_status']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByStatus as $status => $count) {
            $data[] = ['label' => $status, 'number' => $count];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('SoA controls by implementation status', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    /**
     * Issue #1563 : carte propre à une norme (StandardCards) : seulement les objets rattachés à la
     * norme de $params['grcmanager_standard'] ; aucun critère pour une carte commune.
     * Issue #1505 (lot 2) : plus le filtre « Norme » choisi sur le tableau de bord
     * (StandardDashboardFilter), qui ne fait que restreindre.
     *
     * @param array<string, mixed> $params
     * @return list<array<int|string, mixed>>
     */
    private static function standardScope(string $itemtype, string $table, array $params): array
    {
        return array_merge(
            ItemStandard::linkedTo($itemtype, $table, (string) ($params['grcmanager_standard'] ?? '')),
            StandardDashboardFilter::cardCriteria($itemtype, $table, $params)
        );
    }

    /**
     * Sprint 4 (audits internes et CAPA, clause 10.2) : non-conformités encore ouvertes ou en
     * traitement, quel que soit l'audit d'origine.
     *
     * Filtree sur `finding_type = 'nonconformity'` depuis l'issue #27 : le libelle de cette carte
     * annonce explicitement des "non-conformités", elle ne doit donc pas mélanger de simples
     * observations/remarques dans son compte (le point même de l'issue #27 est que le RSSI et
     * l'auditeur ne confondent plus les deux natures de constat dans un même chiffre).
     */
    public static function openNonconformitiesCount(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'COUNT' => 'c',
            'FROM' => 'glpi_plugin_grcmanager_nonconformities',
            // Issue #536 : non-conformités des entités de la session.
            'WHERE' => array_merge([
                'status'       => ['open', 'in_progress'],
                'finding_type' => 'nonconformity',
            ], \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_nonconformities'), [
                // Issue #1529 : non-conformités des normes de la session.
                \GlpiPlugin\Grcmanager\ItemStandard::criteria(
                    \GlpiPlugin\Grcmanager\Nonconformity::class,
                    'glpi_plugin_grcmanager_nonconformities'
                ),
            ], self::standardScope(
                \GlpiPlugin\Grcmanager\Nonconformity::class,
                'glpi_plugin_grcmanager_nonconformities',
                $params
            )),
        ])->current()['c'];

        return [
            'number' => $count,
            'label' => $params['label'] ?? __('Open non-conformities', 'grcmanager'),
            'icon' => 'ti ti-alert-hexagon',
        ];
    }

    /**
     * Actions correctives/préventives en retard : même définition que
     * GlpiPlugin\Grcmanager\Services\Capa\OverdueCapaService (échéance dépassée, statut ni
     * clôturée ni vérifiée), pour que la carte de tableau de bord et la tâche Cron ne divergent
     * jamais sur ce qui compte comme "en retard".
     */
    public static function overdueCapaCount(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'COUNT' => 'c',
            'FROM' => 'glpi_plugin_grcmanager_nonconformities',
            'WHERE' => array_merge([
                'status' => ['NOT IN', ['closed', 'verified']],
                new QueryExpression('due_date IS NOT NULL'),
                new QueryExpression('due_date < CURDATE()'),
            ], \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_nonconformities'), [
                // Issue #1529 : non-conformités des normes de la session.
                \GlpiPlugin\Grcmanager\ItemStandard::criteria(
                    \GlpiPlugin\Grcmanager\Nonconformity::class,
                    'glpi_plugin_grcmanager_nonconformities'
                ),
            ], self::standardScope(
                \GlpiPlugin\Grcmanager\Nonconformity::class,
                'glpi_plugin_grcmanager_nonconformities',
                $params
            )),
        ])->current()['c'];

        return [
            'number' => $count,
            'label' => $params['label'] ?? __('Overdue corrective/preventive actions', 'grcmanager'),
            'icon' => 'ti ti-calendar-due',
        ];
    }

    public static function auditsByStatus(array $params = []): array
    {
        global $DB;

        $countsByStatus = array_fill_keys(
            ['planned', 'in_progress', 'completed', 'cancelled'],
            0
        );

        $rows = $DB->request([
            'SELECT' => ['status', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_audits',
            // Issue #536 : audits des entités de la session.
            // Issue #1529 : audits des normes de la session.
            'WHERE' => array_merge(\GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_audits'), [
                \GlpiPlugin\Grcmanager\ItemStandard::criteria(
                    \GlpiPlugin\Grcmanager\Audit::class,
                    'glpi_plugin_grcmanager_audits'
                ),
            ], self::standardScope(\GlpiPlugin\Grcmanager\Audit::class, 'glpi_plugin_grcmanager_audits', $params)),
            'GROUPBY' => 'status',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByStatus[$row['status']])) {
                $countsByStatus[$row['status']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByStatus as $status => $count) {
            $data[] = ['label' => $status, 'number' => $count];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('Internal audits by status', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    /**
     * Sprint 5 (risques fournisseurs/tiers), same low/medium/high/critical breakdown as
     * risksByLevel() above, for the dedicated supplier risk register table.
     */
    public static function supplierRisksByLevel(array $params = []): array
    {
        global $DB;

        $countsByLevel = array_fill_keys(['low', 'medium', 'high', 'critical'], 0);

        $rows = $DB->request([
            'SELECT' => ['risk_level', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_supplierrisks',
            // Issue #536, lot 3 : risques fournisseurs des entités de la session.
            'WHERE' => \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_supplierrisks'),
            'GROUPBY' => 'risk_level',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByLevel[$row['risk_level']])) {
                $countsByLevel[$row['risk_level']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByLevel as $level => $count) {
            $data[] = ['label' => $level, 'number' => $count, 'url' => self::searchUrl(
                \GlpiPlugin\Grcmanager\SupplierRisk::class,
                [['field' => 6, 'searchtype' => 'equals', 'value' => $level]]
            )];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('Supplier risks by level', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    /**
     * Number of distinct suppliers carrying at least one still-open (not accepted/closed)
     * high/critical supplier risk, the same "open" definition risksByLevel()/openRisksCount()
     * apply to the generic register: `identified`/`in_treatment` count, `accepted`/`closed` don't
     * (an accepted or closed high risk is a risk the organization has already made a documented
     * decision about, not one still needing attention on a dashboard).
     */
    public static function suppliersWithHighRiskCount(array $params = []): array
    {
        global $DB;

        $suppliers = [];
        foreach (
            $DB->request([
                'SELECT'   => ['suppliers_id'],
                'DISTINCT' => true,
                'FROM'     => 'glpi_plugin_grcmanager_supplierrisks',
                'WHERE'    => array_merge([
                    'risk_level' => ['high', 'critical'],
                    'status'     => ['identified', 'in_treatment'],
                    new QueryExpression('suppliers_id > 0'),
                ], \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_supplierrisks')),
            ]) as $row
        ) {
            $suppliers[] = (int) $row['suppliers_id'];
        }

        return [
            'number' => count($suppliers),
            // Issue #1198 : la liste de ces fournisseurs (option 2 : identifiant du fournisseur).
            'url' => self::searchUrl(\Supplier::class, RiskSearchCriteria::ids(2, $suppliers)),
            'label' => $params['label'] ?? __('Suppliers with at least one open high/critical risk', 'grcmanager'),
            'icon' => 'ti ti-building-warehouse',
        ];
    }

    /**
     * Sprint 6 (formations, clauses 7.2/7.3) : pourcentage de lignes de participation marquées
     * "Terminée" parmi l'ensemble des participations enregistrées, toutes formations confondues.
     * Un participant "Dispensé" (exempted) n'est ni un succès ni un échec de réalisation : exclu du
     * dénominateur, même logique qu'un statut "non applicable" ailleurs dans ce plugin.
     */
    public static function trainingCompletionRate(array $params = []): array
    {
        $eligible = self::countParticipations(['links.completion_status' => ['<>', 'exempted']]);
        $completed = self::countParticipations(['links.completion_status' => 'completed']);

        $rate = $eligible > 0 ? (int) round(($completed / $eligible) * 100) : 0;

        return [
            'number' => $rate,
            'label' => $params['label'] ?? __('Training completion rate', 'grcmanager'),
            'icon' => 'ti ti-school',
        ];
    }

    /**
     * Indicateur manquant identifié lors de l'audit complet du plugin (recherche des bonnes
     * pratiques KPI ISO 27001:2022) : distinct de trainingCompletionRate() ci-dessus, qui compte
     * la présence/participation, pas la réussite d'une évaluation. Calculé uniquement sur les
     * participants avec une évaluation renseignée (`assessment_result` != 'not_applicable') : une
     * formation sans évaluation ne doit ni compter comme réussie ni comme échouée, elle est hors
     * périmètre de cet indicateur (voir `\GlpiPlugin\Grcmanager\Training::getAssessmentResults()`).
     */
    public static function trainingPassRate(array $params = []): array
    {
        $assessed = self::countParticipations(['links.assessment_result' => ['<>', 'not_applicable']]);
        $passed = self::countParticipations(['links.assessment_result' => 'passed']);

        $rate = $assessed > 0 ? (int) round(($passed / $assessed) * 100) : 0;
        $label = $params['label'] ?? __('Pass rate of assessed training sessions', 'grcmanager');
        // Issue #1426 : sous le seuil minimal de répondants, le taux n'est pas affiché.
        $minRespondents = \GlpiPlugin\Grcmanager\TrainingResultsPrivacy::minRespondents();
        if (\GlpiPlugin\Grcmanager\Services\Training\ResultsPrivacy::isMasked($assessed, $minRespondents)) {
            $rate = 0;
            $label = sprintf(
                __('%1$s: %2$s', 'grcmanager'),
                $label,
                \GlpiPlugin\Grcmanager\TrainingResultsPrivacy::maskedMessage()
            );
        }

        return [
            'number' => $rate,
            'label' => $label,
            'icon' => 'ti ti-certificate',
        ];
    }

    /**
     * Issue #1513 : participations aux formations des entités de la session (la formation porte
     * l'entité), comme trainingOverdueRenewalCount() ; les taux ne comptent plus celles des autres
     * entités.
     *
     * @param array<string, mixed> $where
     */
    private static function countParticipations(array $where): int
    {
        global $DB;

        return (int) $DB->request([
            'COUNT'      => 'c',
            'FROM'       => 'glpi_plugin_grcmanager_trainings_users AS links',
            'INNER JOIN' => [
                'glpi_plugin_grcmanager_trainings AS t' => [
                    'FKEY' => ['links' => 'plugin_grcmanager_trainings_id', 't' => 'id'],
                ],
            ],
            'WHERE'      => array_merge($where, \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('t')),
        ])->current()['c'];
    }

    /**
     * Nombre de participants distincts en retard de renouvellement, même définition partagée par
     * \GlpiPlugin\Grcmanager\Training::getOverdueParticipants() et la tâche Cron
     * \GlpiPlugin\Grcmanager\Training::cronRenewaldue(), pour que la carte de tableau de bord et le rappel
     * automatique ne divergent jamais sur ce qui compte comme "en retard".
     */
    public static function trainingOverdueRenewalCount(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'SELECT'     => [new QueryExpression('COUNT(DISTINCT links.users_id) AS c')],
            'FROM'       => 'glpi_plugin_grcmanager_trainings_users AS links',
            'INNER JOIN' => [
                'glpi_plugin_grcmanager_trainings AS t' => [
                    'FKEY' => ['links' => 'plugin_grcmanager_trainings_id', 't' => 'id'],
                ],
            ],
            // Issue #536, lot 3 : formations des entités de la session.
            'WHERE'      => array_merge([
                'links.completion_status'  => 'completed',
                't.renewal_period_months'  => ['>', 0],
                new QueryExpression(
                    'DATE_ADD(links.completion_date, INTERVAL t.renewal_period_months MONTH) < CURDATE()'
                ),
            ], \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('t')),
        ])->current()['c'];

        return [
            'number' => $count,
            'label' => $params['label'] ?? __('Participants overdue for training renewal', 'grcmanager'),
            'icon' => 'ti ti-calendar-due',
        ];
    }

    /**
     * Sprint 6 (revues de direction, clause 9.3) : répartition par statut (planifiée/terminée),
     * même schéma que auditsByStatus() ci-dessus.
     */
    public static function managementReviewsByStatus(array $params = []): array
    {
        global $DB;

        $countsByStatus = array_fill_keys(['planned', 'completed'], 0);

        $rows = $DB->request([
            'SELECT' => ['status', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_managementreviews',
            // Issue #1592 : revues des entités et des normes de la session.
            'WHERE' => array_merge(
                ItemStandard::perimeter(ManagementReview::class, 'glpi_plugin_grcmanager_managementreviews'),
                self::standardScope(ManagementReview::class, 'glpi_plugin_grcmanager_managementreviews', $params)
            ),
            'GROUPBY' => 'status',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByStatus[$row['status']])) {
                $countsByStatus[$row['status']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByStatus as $status => $count) {
            $data[] = ['label' => $status, 'number' => $count];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('Management reviews by status', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    /**
     * Issue #28 (bibliothèque de politiques de sécurité versionnées, A.5.1) : politiques dont la
     * prochaine date de revue est dépassée ou approche, même définition "dû" que
     * GlpiPlugin\Grcmanager\Services\Policy\PolicyReviewReminderWindow (fenêtre de 30 jours,
     * `archived` exclu), pour que cette carte et la tâche Cron
     * \GlpiPlugin\Grcmanager\Policy::cronReviewreminder() ne divergent jamais sur ce qui compte comme "en
     * attente de revue".
     */
    public static function policiesPendingReviewCount(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'COUNT' => 'c',
            'FROM'  => 'glpi_plugin_grcmanager_policies',
            // Issues #1513 et #1592 : politiques des entités et des normes de la session.
            'WHERE' => array_merge([
                'status' => ['<>', 'archived'],
                new QueryExpression('next_review_date IS NOT NULL'),
                new QueryExpression('next_review_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)'),
            ], ItemStandard::perimeter(Policy::class, 'glpi_plugin_grcmanager_policies'), self::standardScope(
                Policy::class,
                'glpi_plugin_grcmanager_policies',
                $params
            )),
        ])->current()['c'];

        return [
            'number' => $count,
            'label' => $params['label'] ?? __('Policies pending review', 'grcmanager'),
            'icon' => 'ti ti-calendar-due',
        ];
    }

    public static function policiesByStatus(array $params = []): array
    {
        global $DB;

        $countsByStatus = array_fill_keys(['draft', 'approved', 'archived'], 0);

        $rows = $DB->request([
            'SELECT' => ['status', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_policies',
            // Issue #1592 : politiques des entités et des normes de la session.
            'WHERE' => array_merge(
                ItemStandard::perimeter(Policy::class, 'glpi_plugin_grcmanager_policies'),
                self::standardScope(Policy::class, 'glpi_plugin_grcmanager_policies', $params)
            ),
            'GROUPBY' => 'status',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByStatus[$row['status']])) {
                $countsByStatus[$row['status']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByStatus as $status => $count) {
            $data[] = ['label' => $status, 'number' => $count];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('Security policies by status', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    /**
     * Issue #1505 : obligations des entités et des normes de la session (ItemStandard::perimeter()),
     * et du filtre « Norme » du tableau de bord (lot 2).
     *
     * @param array<string, mixed> $params
     * @return list<array<int|string, mixed>>
     */
    private static function obligationScope(array $params): array
    {
        return array_merge(ItemStandard::perimeter(
            \GlpiPlugin\Grcmanager\ComplianceObligation::class,
            'glpi_plugin_grcmanager_complianceobligations'
        ), self::standardScope(
            \GlpiPlugin\Grcmanager\ComplianceObligation::class,
            'glpi_plugin_grcmanager_complianceobligations',
            $params
        ));
    }

    /**
     * Issue #30 (registre des obligations légales/réglementaires/contractuelles, clause 4.2) :
     * nombre d'obligations actuellement évaluées `non_compliant`, le chiffre qui appelle le plus
     * directement à l'action pour un RSSI/DPO.
     */
    public static function obligationsNonCompliantCount(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'COUNT' => 'c',
            'FROM' => 'glpi_plugin_grcmanager_complianceobligations',
            'WHERE' => array_merge(
                ['compliance_status' => 'non_compliant'],
                self::obligationScope($params)
            ),
        ])->current()['c'];

        return [
            'number' => $count,
            'label' => $params['label'] ?? __('Non-compliant obligations', 'grcmanager'),
            'icon' => 'ti ti-gavel',
        ];
    }

    /**
     * Obligations dont la date de revue est dépassée ou approche, même définition (fenêtre de 30
     * jours) que GlpiPlugin\Grcmanager\Services\Compliance\ComplianceObligationRules::isReviewDue()
     * et la tâche Cron \GlpiPlugin\Grcmanager\ComplianceObligation::cronReviewreminder(), pour que la
     * carte de tableau de bord et le rappel automatique ne divergent jamais sur ce qui compte comme
     * "en attente de revue". Contrairement à risksPendingReviewCount() ci-dessus, aucune exclusion
     * de statut : `compliance_status` ne dit rien sur si l'obligation est encore suivie, voir
     * ReviewReminderService.
     */
    public static function obligationsPendingReviewCount(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'COUNT' => 'c',
            'FROM' => 'glpi_plugin_grcmanager_complianceobligations',
            'WHERE' => array_merge([
                new QueryExpression('review_date IS NOT NULL'),
                new QueryExpression('review_date <= CURDATE()'),
            ], self::obligationScope($params)),
        ])->current()['c'];

        return [
            'number' => $count,
            'label' => $params['label'] ?? __('Obligations pending review', 'grcmanager'),
            'icon' => 'ti ti-calendar-due',
        ];
    }

    public static function obligationsByType(array $params = []): array
    {
        global $DB;

        $countsByType = array_fill_keys(['legal', 'regulatory', 'contractual'], 0);

        $rows = $DB->request([
            'SELECT' => ['type', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_complianceobligations',
            'WHERE' => self::obligationScope($params),
            'GROUPBY' => 'type',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByType[$row['type']])) {
                $countsByType[$row['type']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByType as $type => $count) {
            $data[] = ['label' => $type, 'number' => $count];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('Obligations by type', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    public static function obligationsByComplianceStatus(array $params = []): array
    {
        global $DB;

        $countsByStatus = array_fill_keys(
            ['compliant', 'partially_compliant', 'non_compliant', 'not_assessed'],
            0
        );

        $rows = $DB->request([
            'SELECT' => ['compliance_status', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_complianceobligations',
            'WHERE' => self::obligationScope($params),
            'GROUPBY' => 'compliance_status',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByStatus[$row['compliance_status']])) {
                $countsByStatus[$row['compliance_status']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByStatus as $status => $count) {
            $data[] = ['label' => $status, 'number' => $count];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? __('Obligations by compliance status', 'grcmanager'),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    /**
     * Issue #29 (registre des incidents de sécurité de l'information, A.5.24-27) : répartition par
     * statut. Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") : `status` est
     * désormais le statut ITIL entier hérité de CommonITILObject (INCOMING/ASSIGNED/PLANNED/
     * WAITING/SOLVED/CLOSED), plus l'ancien statut texte (open/investigating/contained/closed) du
     * registre CommonDBTM d'origine - les libellés viennent directement de
     * PluginGrcmanagerSecurityIncident::getAllStatusArray() pour ne jamais dupliquer un second
     * vocabulaire de statuts.
     */
    public static function securityIncidentsByStatus(array $params = []): array
    {
        // Issue #143 : incidents visibles seulement (cloisonnement), chaque part mène à la recherche.
        return SecurityIncidentCardProvider::byStatus($params);
    }

    /**
     * Issue #29 : répartition par sévérité (mineure/majeure/critique), même échelle que
     * \GlpiPlugin\Grcmanager\Nonconformity::getSeverities() et même schéma de carte que
     * risksByLevel()/supplierRisksByLevel() ci-dessus.
     */
    public static function securityIncidentsBySeverity(array $params = []): array
    {
        return SecurityIncidentCardProvider::bySeverity($params);
    }

    /**
     * Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") : délai moyen de réponse
     * (heures entre la création `date` et la résolution `solvedate`), calculé uniquement sur les
     * incidents effectivement résolus (`solvedate` renseigné) : un incident encore ouvert n'a pas
     * de délai à mesurer, l'inclure avec une valeur nulle/zéro fausserait la moyenne à la baisse.
     * Absent des indicateurs déjà existants (par statut/sévérité) : ceux-ci comptent, celui-ci
     * mesure un temps, un indicateur ISO 27001 A.5.24-27 classique ("temps de réponse") qui
     * n'a pas d'équivalent dans les cartes déjà portées depuis le plugin absorbé.
     */
    public static function securityIncidentResponseTimeHours(array $params = []): array
    {
        return [
            // Issue #143 : sur les seuls incidents visibles.
            'number' => SecurityIncidentCardProvider::averageHoursTo('solvedate'),
            'label'  => $params['label'] ?? __('Average incident response time (hours)', 'grcmanager'),
            'icon'   => 'ti ti-clock-hour-4',
        ];
    }

    /**
     * Issue #31 (plan d'action de traitement des risques, clause 8.3/6.1.3) : même définition "en
     * retard" que GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules::isOverdue() et la tâche
     * Cron \GlpiPlugin\Grcmanager\RiskTreatmentAction::cronOverduetreatmentaction() (échéance dépassée,
     * statut différent de "done"), pour que cette carte et le rappel automatique ne divergent
     * jamais sur ce qui compte comme "en retard", même schéma que overdueCapaCount() ci-dessus.
     */
    public static function overdueTreatmentActionsCount(array $params = []): array
    {
        global $DB;

        // Issue #1198 : la date du jour de PHP, celle du lien vers la liste (et de
        // TreatmentPlanRules::isOverdue()), plutôt que celle du serveur de base de données.
        $today = date('Y-m-d');
        $count = (int) $DB->request([
            'COUNT' => 'c',
            'FROM' => 'glpi_plugin_grcmanager_risktreatmentactions',
            // Issue #536 : actions des entités de la session (celles de leur risque).
            'WHERE' => array_merge([
                'status' => ['<>', 'done'],
                new QueryExpression('due_date IS NOT NULL'),
                ['due_date' => ['<', $today]],
            ], \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('glpi_plugin_grcmanager_risktreatmentactions')),
        ])->current()['c'];

        return [
            'number' => $count,
            // Issue #1198 : le chiffre ouvre la liste des actions en retard (même définition),
            // sous les droits et les entités de cette liste.
            'url' => self::searchUrl(
                \GlpiPlugin\Grcmanager\RiskTreatmentAction::class,
                RiskSearchCriteria::overdueActions(
                    \GlpiPlugin\Grcmanager\RiskTreatmentAction::SEARCH_STATUS,
                    \GlpiPlugin\Grcmanager\RiskTreatmentAction::SEARCH_DUE_DATE,
                    $today
                )
            ),
            'label' => $params['label'] ?? __('Overdue risk treatment actions', 'grcmanager'),
            'icon' => 'ti ti-calendar-due',
        ];
    }

    /**
     * Issue #31 : le "gap" que ce sprint cherche précisément à révéler - un risque encore ouvert
     * dont la décision de traitement est "mitiger"/"transférer" (donc censée être mise en œuvre,
     * voir TreatmentPlanRules::isTreatmentPlanRelevant()) mais qui n'a encore AUCUNE action de
     * traitement enregistrée : une décision prise, sans plan derrière. Un risque déjà `closed` est
     * exclu (voir \GlpiPlugin\Grcmanager\Risk::validateTreatmentPlanAndComputeRiskLevel(), qui empêche
     * désormais de clôturer un tel risque sans au moins une action, donc plus rien à signaler ici
     * une fois clôturé), même définition "ouvert" que openRisksCount() ci-dessus.
     */
    public static function risksMissingTreatmentPlanCount(array $params = []): array
    {
        global $DB;

        $count = (int) $DB->request([
            'SELECT' => [new QueryExpression('COUNT(DISTINCT r.id) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_risks AS r',
            'LEFT JOIN' => [
                'glpi_plugin_grcmanager_risktreatmentactions AS a' => [
                    'FKEY' => ['r' => 'id', 'a' => 'plugin_grcmanager_risks_id'],
                ],
            ],
            // Issue #536 : risques des entités de la session.
            'WHERE' => array_merge([
                'r.treatment' => TreatmentPlanRules::TREATMENTS_REQUIRING_A_PLAN,
                'r.status'    => TreatmentPlanRules::OPEN_RISK_STATUSES,
                new QueryExpression('a.id IS NULL'),
            ], \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('r')),
        ])->current()['c'];

        return [
            'number' => $count,
            // Issue #1198 : le chiffre ouvre la liste exacte (mêmes constantes, aucune action de
            // traitement), sous les droits et les entités de la liste des risques.
            'url' => self::searchUrl(\GlpiPlugin\Grcmanager\Risk::class, TreatmentPlanRules::missingPlanSearchCriteria(
                6,
                8,
                \GlpiPlugin\Grcmanager\Risk::TREATMENT_ACTIONS_SEARCH_OPTION
            )),
            'label' => $params['label'] ?? __('Risks to mitigate/transfer with no treatment plan', 'grcmanager'),
            'icon' => 'ti ti-list-details',
        ];
    }

    /**
     * Issue #32 (objectifs ISMS et suivi de KPI dans le temps, clause 6.2) : répartition par
     * statut (non démarré/sur la bonne voie/à risque/atteint/manqué), même schéma que
     * managementReviewsByStatus()/auditsByStatus() ci-dessus. Le status enum
     * (GlpiPlugin\Grcmanager\Services\Objective\ObjectiveStatuses) n'est pas réutilisé ici pour
     * garder ce fichier hors du périmètre GLPI-indépendant de phpstan.neon.dist (voir sa propre
     * note), les valeurs sont dupliquées littéralement comme le fait déjà auditsByStatus() pour
     * son propre enum de statuts.
     */
    public static function objectivesByStatus(array $params = []): array
    {
        global $DB;

        $countsByStatus = array_fill_keys(
            ['not_started', 'on_track', 'at_risk', 'achieved', 'missed'],
            0
        );

        $rows = $DB->request([
            'SELECT' => ['status', new QueryExpression('COUNT(*) AS c')],
            'FROM' => 'glpi_plugin_grcmanager_objectives',
            // Issue #1592 : objectifs des entités et des normes de la session.
            'WHERE' => array_merge(
                ItemStandard::perimeter(Objective::class, 'glpi_plugin_grcmanager_objectives'),
                self::standardScope(Objective::class, 'glpi_plugin_grcmanager_objectives', $params)
            ),
            'GROUPBY' => 'status',
        ]);

        foreach ($rows as $row) {
            if (isset($countsByStatus[$row['status']])) {
                $countsByStatus[$row['status']] = (int) $row['c'];
            }
        }

        $data = [];
        foreach ($countsByStatus as $status => $count) {
            $data[] = ['label' => $status, 'number' => $count];
        }

        return [
            'data' => $data,
            'label' => $params['label'] ?? \GlpiPlugin\Grcmanager\IsmsWording::objectivesByStatus(),
            'icon' => 'ti ti-chart-pie',
        ];
    }

    /**
     * Issue #378 : risques ouverts au-dessus de l'appétence de leur catégorie (registre global,
     * droit des registres sensibles vérifié par SecuredDashboardCards).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function risksAboveAppetiteCount(array $params = []): array
    {
        return [
            'number' => \GlpiPlugin\Grcmanager\RiskAppetite::countAbove(false),
            // Issue #1198 : la liste de la page d'appétence, celle que le chiffre compte.
            'url'    => \GlpiPlugin\Grcmanager\RiskAppetite::aboveListUrl(false),
            'label'  => $params['label'] ?? __('Open risks above appetite', 'grcmanager'),
            'icon'   => 'ti ti-gauge',
        ];
    }

    /**
     * Issue #378 : risques ouverts au-delà de la tolérance de leur catégorie.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function risksAboveToleranceCount(array $params = []): array
    {
        return [
            'number' => \GlpiPlugin\Grcmanager\RiskAppetite::countAbove(true),
            // Issue #1198 : la même liste, réduite aux risques au-delà de la tolérance.
            'url'    => \GlpiPlugin\Grcmanager\RiskAppetite::aboveListUrl(true),
            'label'  => $params['label'] ?? __('Open risks above tolerance', 'grcmanager'),
            'icon'   => 'ti ti-alert-octagon',
        ];
    }

    /**
     * Issue #378 : KRI actifs par statut, seulement ceux des entités de l'utilisateur.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function riskIndicatorsByStatus(array $params = []): array
    {
        $labels = \GlpiPlugin\Grcmanager\RiskIndicator::getStatuses();
        $data = [];
        foreach (\GlpiPlugin\Grcmanager\RiskIndicator::countByStatus() as $status => $count) {
            $data[] = ['label' => $labels[$status] ?? $status, 'number' => $count, 'url' => self::searchUrl(
                \GlpiPlugin\Grcmanager\RiskIndicator::class,
                [
                    ['field' => 2, 'searchtype' => 'equals', 'value' => $status],
                    ['link' => 'AND', 'field' => 12, 'searchtype' => 'equals', 'value' => 1],
                ]
            )];
        }

        return [
            'data'  => $data,
            'label' => $params['label'] ?? __('Risk indicators (KRI) by status', 'grcmanager'),
            'icon'  => 'ti ti-activity-heartbeat',
        ];
    }

    /**
     * Issue #378 : nombre de KRI au rouge et à l'orange à la fin de chaque mois, sur douze mois,
     * pour la direction. Seulement les KRI visibles de l'utilisateur (entités et règle des sources
     * automatiques, RiskIndicator::getSystemSQLCriteria()).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function riskIndicatorsTrend(array $params = []): array
    {
        $months = KriRules::lastMonths(date('Y-m-d'));
        $counts = KriRules::monthlyStatusCounts(\GlpiPlugin\Grcmanager\RiskIndicator::visibleValuesByKri(), $months);
        $labels = \GlpiPlugin\Grcmanager\RiskIndicator::getStatuses();

        return [
            'data'  => [
                'labels' => $months,
                'series' => [
                    ['name' => $labels[KriRules::RED], 'data' => array_column($counts, 'red')],
                    ['name' => $labels[KriRules::ORANGE], 'data' => array_column($counts, 'orange')],
                ],
            ],
            'label' => $params['label'] ?? __('Risk indicators (KRI) in the red and orange by month', 'grcmanager'),
            'icon'  => 'ti ti-chart-line',
        ];
    }

    /**
     * Issue #378 : KRI actifs au rouge, dans les entités de l'utilisateur.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function riskIndicatorsRedCount(array $params = []): array
    {
        return [
            'number' => \GlpiPlugin\Grcmanager\RiskIndicator::countByStatus()['red'],
            // Issue #1198 : KRI actifs seulement, comme le chiffre (countByStatus()).
            'url'    => self::searchUrl(\GlpiPlugin\Grcmanager\RiskIndicator::class, [
                ['field' => 2, 'searchtype' => 'equals', 'value' => 'red'],
                ['link' => 'AND', 'field' => 12, 'searchtype' => 'equals', 'value' => 1],
            ]),
            'label'  => $params['label'] ?? __('Risk indicators (KRI) in the red', 'grcmanager'),
            'icon'   => 'ti ti-alert-octagon',
        ];
    }

    /**
     * Issue #377 : processus métier sans BIA, ou dont la BIA est à revoir depuis son échéance, dans
     * les entités de l'utilisateur (droit de la continuité vérifié par SecuredDashboardCards).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function businessProcessesBiaDueCount(array $params = []): array
    {
        $counts = \GlpiPlugin\Grcmanager\BusinessProcessReminder::dashboardCounts(date('Y-m-d'));

        return [
            'number' => $counts['bia_due'],
            'url'    => \GlpiPlugin\Grcmanager\BusinessProcess::getSearchURL(),
            'label'  => $params['label']
                ?? __('Business processes without a BIA or with an overdue BIA', 'grcmanager'),
            'icon'   => 'ti ti-calendar-exclamation',
        ];
    }

    /**
     * Issue #377 : processus métier dont le dernier test de reprise a dépassé le RTO, dans les
     * entités de l'utilisateur.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function businessProcessesRecoveryAboveRtoCount(array $params = []): array
    {
        $counts = \GlpiPlugin\Grcmanager\BusinessProcessReminder::dashboardCounts(date('Y-m-d'));

        return [
            'number' => $counts['recovery_above_rto'],
            'url'    => \GlpiPlugin\Grcmanager\BusinessProcess::getSearchURL(),
            'label'  => $params['label']
                ?? __('Business processes whose last recovery test exceeded the RTO', 'grcmanager'),
            'icon'   => 'ti ti-clock-exclamation',
        ];
    }

    /**
     * Issue #834 : processus métier dont le dernier test de reprise a perdu plus de données que le RPO,
     * dans les entités de l'utilisateur.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function businessProcessesRecoveryAboveRpoCount(array $params = []): array
    {
        $counts = \GlpiPlugin\Grcmanager\BusinessProcessReminder::dashboardCounts(date('Y-m-d'));

        return [
            'number' => $counts['recovery_above_rpo'],
            'url'    => \GlpiPlugin\Grcmanager\BusinessProcessRecovery::getProgrammeURL(),
            'label'  => $params['label']
                ?? __('Business processes whose last recovery test exceeded the RPO', 'grcmanager'),
            'icon'   => 'ti ti-database-exclamation',
        ];
    }
}
