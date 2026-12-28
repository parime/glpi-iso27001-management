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

use GlpiPlugin\Grcmanager\Install\ContinuityPlanTables;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables;
use PluginGrcmanagerSecurityIncident;

/**
 * Provenance des fiches issues d'un registre sensible : issue #876, fiches dont le texte vient d'une alerte
 * interne, que le serveur MCP ne transmet pas (ids()) ; issue #1947, même provenance pour une seule fiche,
 * par des requêtes ciblées, pour les exclusions du canal d'équipe (ChannelNotification::isExcluded()).
 *
 * - Risques et incidents créés depuis une alerte (WhistleblowReport::createRisk() et
 *   createIncident()), d'après les alertes présentes et le journal d'audit du plugin, jamais purgé,
 *   qui garde la provenance quand l'alerte est supprimée à la fin de sa durée de conservation.
 * - Copies d'un tel incident (action « Dupliquer » de GLPI), d'après le même journal.
 * - Tests de reprise et de plan faits pendant la cellule de crise d'un tel incident ; un test dont
 *   l'exercice n'existe plus est écarté aussi, sa provenance n'étant plus vérifiable.
 * - Non-conformités rattachées à un tel incident, ou créées depuis un constat d'exercice ou un test
 *   écarté. Aucun lien n'existe entre une non-conformité et un risque.
 *
 * Toutes les entités sont lues : seuls des identifiants à écarter sortent d'ici. Un texte recopié à
 * la main ou réimporté n'a pas de provenance enregistrée : il n'est pas reconnu (dit à l'écran).
 */
final class RestrictedOrigin
{
    private const RISK = 'plugin_grcmanager_risks_id';
    private const INCIDENT = 'plugin_grcmanager_securityincidents_id';
    private const EXERCISE = BusinessProcessRecovery::EXERCISE_FIELD;
    /** Clé du journal d'audit : incident dont celui-ci est la copie. */
    public const CLONED_FROM = 'cloned_from';

    /**
     * @return array{
     *     risks: list<int>, incidents: list<int>, nonconformities: list<int>,
     *     recovery_tests: list<int>, plan_tests: list<int>
     * }
     */
    public static function ids(): array
    {
        global $DB;

        $risks = [];
        $incidents = [];
        foreach (
            $DB->request([
                'SELECT' => [self::RISK, self::INCIDENT],
                'FROM'   => WhistleblowingTables::REPORTS,
                'WHERE'  => ['OR' => [[self::RISK => ['>', 0]], [self::INCIDENT => ['>', 0]]]],
            ]) as $row
        ) {
            $risks[] = (int) $row[self::RISK];
            $incidents[] = (int) $row[self::INCIDENT];
        }
        // Clé (itemtype, action) du journal : seules les modifications d'alertes sont lues, et parmi
        // elles seules celles qui nomment un incident ou un risque.
        foreach (
            $DB->request([
                'SELECT' => [self::INCIDENT, 'details'],
                'FROM'   => AuditLog::getTable(),
                'WHERE'  => [
                    'itemtype' => WhistleblowReport::class,
                    'action'   => 'update',
                    'OR'       => [
                        [self::INCIDENT => ['>', 0]],
                        ['details' => ['LIKE', '%"risk":%']],
                    ],
                ],
            ]) as $row
        ) {
            $details = json_decode((string) $row['details'], true);
            $risks[] = is_array($details) ? (int) ($details['risk'] ?? 0) : 0;
            $incidents[] = (int) $row[self::INCIDENT];
        }
        $incidents = self::withCopies(self::clean($incidents));

        $exercises = $incidents === [] ? [] : self::column(CrisisExercise::getTable(), 'id', [
            self::INCIDENT => $incidents,
        ]);
        $recoveryTests = self::tests(BusinessProcessRecovery::getTable(), $exercises);
        $planTests = self::tests(ContinuityPlanTables::TESTS, $exercises);

        $nonconformities = $incidents === [] ? [] : self::column(Nonconformity::getTable(), 'id', [
            self::INCIDENT => $incidents,
        ]);
        if ($exercises !== []) {
            array_push($nonconformities, ...self::column(CrisisExerciseReview::FINDINGS_TABLE, 'items_id', [
                'itemtype' => Nonconformity::class, self::EXERCISE => $exercises,
            ]));
        }
        if ($planTests !== []) {
            array_push($nonconformities, ...self::column(ContinuityPlanTables::TESTS, 'items_id', [
                'itemtype' => Nonconformity::class, 'id' => $planTests,
            ]));
        }

        return [
            'risks'           => self::clean($risks),
            'incidents'       => $incidents,
            'nonconformities' => self::clean($nonconformities),
            'recovery_tests'  => $recoveryTests,
            'plan_tests'      => $planTests,
        ];
    }

    /**
     * Documents joints à l'une de ces fiches, ou générés depuis elles (registre des documents à accès
     * restreint). $allIncidents : ceux générés depuis n'importe quel incident, dont ils portent le nom.
     *
     * @param array{risks: list<int>, incidents: list<int>, nonconformities: list<int>, ...} $ids
     * @return list<int>
     */
    public static function documents(array $ids, bool $allIncidents): array
    {
        $sources = [];
        foreach (
            [
                Risk::class                             => $ids['risks'],
                PluginGrcmanagerSecurityIncident::class => $ids['incidents'],
                Nonconformity::class                    => $ids['nonconformities'],
            ] as $itemtype => $itemIds
        ) {
            if ($itemIds !== []) {
                $sources[] = ['itemtype' => $itemtype, 'items_id' => $itemIds];
            }
        }
        $documents = $sources === [] ? [] : self::column('glpi_documents_items', 'documents_id', ['OR' => $sources]);
        if ($allIncidents) {
            $sources[] = ['itemtype' => PluginGrcmanagerSecurityIncident::class];
        }
        if ($sources !== []) {
            array_push($documents, ...self::column(RestrictedDocument::TABLE, 'documents_id', ['OR' => $sources]));
        }

        return self::clean($documents);
    }

    /**
     * Issue #1947 : cet incident, puis l'original dont il est la copie, l'original de celui-ci, etc. Un
     * original supprimé définitivement y figure encore : le journal d'audit garde son numéro.
     *
     * @return list<int>
     */
    public static function lineage(int $incidentId): array
    {
        global $DB;

        $lineage = [];
        while ($incidentId > 0 && !in_array($incidentId, $lineage, true)) {
            $lineage[] = $incidentId;
            $source = 0;
            foreach (
                $DB->request([
                    'SELECT' => ['details'],
                    'FROM'   => AuditLog::getTable(),
                    'WHERE'  => [
                        self::INCIDENT => $incidentId,
                        'itemtype'     => PluginGrcmanagerSecurityIncident::class,
                        'items_id'     => $incidentId,
                        'action'       => 'create',
                        'details'      => ['LIKE', '%"' . self::CLONED_FROM . '":%'],
                    ],
                    'LIMIT'  => 1,
                ]) as $row
            ) {
                $details = json_decode((string) $row['details'], true);
                $source = is_array($details) ? (int) ($details[self::CLONED_FROM] ?? 0) : 0;
            }
            $incidentId = $source;
        }

        return $lineage;
    }

    /**
     * Issue #1947 : un de ces incidents est ou a été lié à une alerte interne ou à une violation de données
     * du registre. Le journal d'audit répond encore quand l'alerte ou la violation n'existe plus.
     *
     * @param list<int> $incidents
     */
    public static function hasSensitiveIncident(array $incidents): bool
    {
        if ($incidents === []) {
            return false;
        }

        return countElementsInTable(DataBreach::getTable(), [self::INCIDENT => $incidents]) > 0
            || countElementsInTable(WhistleblowingTables::REPORTS, [self::INCIDENT => $incidents]) > 0
            || countElementsInTable(AuditLog::getTable(), [
                self::INCIDENT => $incidents,
                'itemtype'     => [WhistleblowReport::class, DataBreach::class],
                'action'       => ['create', 'update'],
            ]) > 0;
    }

    /** Issue #1947 : risque créé depuis une alerte interne, même supprimée depuis. */
    public static function isRiskFromAlert(int $riskId): bool
    {
        global $DB;

        if ($riskId <= 0) {
            return false;
        }
        if (countElementsInTable(WhistleblowingTables::REPORTS, [self::RISK => $riskId]) > 0) {
            return true;
        }
        foreach (
            $DB->request([
                'SELECT' => ['details'],
                'FROM'   => AuditLog::getTable(),
                'WHERE'  => [
                    'itemtype' => WhistleblowReport::class,
                    'action'   => 'update',
                    'details'  => ['LIKE', '%"risk":' . $riskId . '%'],
                ],
            ]) as $row
        ) {
            $details = json_decode((string) $row['details'], true);
            if (is_array($details) && (int) ($details['risk'] ?? 0) === $riskId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Issue #1947 : exercices ou cellules de crise dont vient cette non-conformité, par un constat ou par un
     * test de plan.
     *
     * @return list<int>
     */
    public static function exercisesOfNonconformity(int $nonconformityId): array
    {
        if ($nonconformityId <= 0) {
            return [];
        }
        $where = [
            'itemtype' => Nonconformity::class, 'items_id' => $nonconformityId, self::EXERCISE => ['>', 0],
        ];

        return self::clean(array_merge(
            self::column(CrisisExerciseReview::FINDINGS_TABLE, self::EXERCISE, $where),
            self::column(ContinuityPlanTables::TESTS, self::EXERCISE, $where)
        ));
    }

    /**
     * Ajoute les copies de ces incidents, et les copies de ces copies.
     *
     * @param list<int> $incidents
     * @return list<int>
     */
    private static function withCopies(array $incidents): array
    {
        global $DB;

        if ($incidents === []) {
            return [];
        }
        $known = array_fill_keys($incidents, true);
        // Une copie est toujours enregistrée après son original : un seul passage, dans l'ordre.
        foreach (
            $DB->request([
                'SELECT' => ['items_id', 'details'],
                'FROM'   => AuditLog::getTable(),
                'WHERE'  => [
                    'itemtype' => PluginGrcmanagerSecurityIncident::class,
                    'action'   => 'create',
                    'details'  => ['LIKE', '%"' . self::CLONED_FROM . '":%'],
                ],
                'ORDER'  => 'id ASC',
            ]) as $row
        ) {
            $details = json_decode((string) $row['details'], true);
            if (is_array($details) && isset($known[(int) ($details[self::CLONED_FROM] ?? 0)])) {
                $known[(int) $row['items_id']] = true;
            }
        }

        return self::clean(array_keys($known));
    }

    /**
     * Tests faits pendant ces exercices, ou pendant un exercice qui n'existe plus.
     *
     * @param list<int> $exercises
     * @return list<int>
     */
    private static function tests(string $table, array $exercises): array
    {
        global $DB;

        $exerciseTable = CrisisExercise::getTable();
        $origin = [[$exerciseTable . '.id' => null]];
        if ($exercises !== []) {
            $origin[] = [$table . '.' . self::EXERCISE => $exercises];
        }
        $ids = [];
        foreach (
            $DB->request([
                'SELECT'    => [$table . '.id'],
                'FROM'      => $table,
                'LEFT JOIN' => [
                    $exerciseTable => ['ON' => [$table => self::EXERCISE, $exerciseTable => 'id']],
                ],
                'WHERE'     => [$table . '.' . self::EXERCISE => ['>', 0], 'OR' => $origin],
            ]) as $row
        ) {
            $ids[] = (int) $row['id'];
        }

        return self::clean($ids);
    }

    /**
     * @param array<int|string, mixed> $where
     * @return list<int>
     */
    private static function column(string $table, string $field, array $where): array
    {
        global $DB;

        $values = [];
        foreach ($DB->request(['SELECT' => [$field], 'FROM' => $table, 'WHERE' => $where]) as $row) {
            $values[] = (int) $row[$field];
        }

        return $values;
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private static function clean(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
