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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Install\ProjectSecurityTables as Tables;
use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskSearchCriteria;
use Project;
use Session;

/**
 * Issue #1868 : preuve de la mesure A.5.8, cartes du tableau de bord, source de KRI et jalons qui
 * attendent le RSSI (« Mon espace »), calculés sur les projets soumis ouverts depuis douze mois.
 */
final class ProjectSecurityEvidence
{
    public const CONTROL_CODE = 'A.5.8';

    /** Projets listés au plus dans le cadre de preuve. */
    public const MAX_ROWS = 20;

    /** Numéro de l'option de recherche « ID » de Project (cœur, GLPI 11 et 12). */
    private const PROJECT_ID_OPTION = 2;

    /** @var array<int, array<string, mixed>>|null projets visibles de la session, lus une fois par page */
    private static ?array $visible = null;

    /** Oublie les projets lus (tests). */
    public static function reset(): void
    {
        self::$visible = null;
    }

    /**
     * Projets soumis ouverts depuis douze mois, avec leur état. Un projet sans date d'ouverture compte
     * depuis sa création ; modèles et projets à la corbeille sont exclus.
     *
     * @param array<mixed> $entities critère d'entité
     * @return array<int, array<string, mixed>>
     */
    private static function projects(array $entities, string $today): array
    {
        global $DB;

        $since = date('Y-m-d 00:00:00', (int) strtotime($today . ' -12 months'));
        $types = Settings::types();
        $where = [
            'glpi_projects.is_deleted'  => 0,
            'glpi_projects.is_template' => 0,
            [
                'OR' => [
                    ['glpi_projects.date' => ['>=', $since]],
                    ['glpi_projects.date' => null, 'glpi_projects.date_creation' => ['>=', $since]],
                ],
            ],
        ];
        if ($types !== null) {
            if ($types === []) {
                return [];
            }
            $where['glpi_projects.projecttypes_id'] = $types;
        }
        $projects = [];
        foreach (
            $DB->request([
                'SELECT'    => [
                    'glpi_projects.id', 'glpi_projects.name', 'glpi_projects.percent_done',
                    'glpi_projects.real_end_date', 'state.is_finished', 'security.level',
                ],
                'FROM'      => 'glpi_projects',
                'LEFT JOIN' => [
                    'glpi_projectstates AS state' => [
                        'ON' => ['glpi_projects' => 'projectstates_id', 'state' => 'id'],
                    ],
                    Tables::QUALIFICATIONS . ' AS security' => [
                        'ON' => ['security' => 'projects_id', 'glpi_projects' => 'id'],
                    ],
                ],
                'WHERE'     => array_merge($where, $entities),
                'ORDER'     => 'glpi_projects.name',
            ]) as $row
        ) {
            $projects[(int) $row['id']] = $row;
        }
        $decisions = ProjectSecurity::decisionRows(array_keys($projects));
        foreach ($projects as $id => $row) {
            $goLive = ProjectSecurity::latest($decisions[$id] ?? [])[Rules::GATE_GO_LIVE] ?? null;
            $end = (string) ($row['real_end_date'] ?? '');
            $projects[$id]['state'] = Rules::projectState(
                $row['level'] === null ? null : Rules::level($row['level']),
                $goLive !== null && Rules::isSigned((string) $goLive['decision'])
                    ? (string) $goLive['date_creation'] : '',
                self::isFinished($row, $today),
                $end
            );
        }

        return $projects;
    }

    /** @param array<string, mixed> $row */
    private static function isFinished(array $row, string $today): bool
    {
        $end = substr((string) ($row['real_end_date'] ?? ''), 0, 10);

        return (int) $row['is_finished'] === 1 || (int) $row['percent_done'] >= 100 || ($end !== '' && $end <= $today);
    }

    /**
     * Projets que la personne connectée peut lire. Sans le droit de voir tous les projets, seuls ceux où
     * elle est acteur sont comptés.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function visibleProjects(): array
    {
        if (self::$visible !== null) {
            return self::$visible;
        }
        if (!ProjectSecurity::canView()) {
            return self::$visible = [];
        }
        $projects = self::projects(EntityPerimeter::criteria('glpi_projects'), date('Y-m-d'));
        if (!(bool) Session::haveRight(Project::$rightname, Project::READALL)) {
            $projects = array_filter(
                $projects,
                static fn (int $id): bool => (new Project())->can($id, READ),
                ARRAY_FILTER_USE_KEY
            );
        }

        return self::$visible = $projects;
    }

    /**
     * @param array<int, array<string, mixed>> $projects
     * @return array{total: int, qualified: int, rate: int|null, counts: array<string, int>}
     */
    private static function indicators(array $projects): array
    {
        return Rules::indicators(array_values(array_map(
            static fn (array $row): string => (string) $row['state'],
            $projects
        )));
    }

    /** @return array<string, array{label: string, class: string, icon: string}> */
    public static function stateInfos(): array
    {
        return [
            Rules::STATE_MISSING       => [
                'label' => __('Finished without the sign-off before go-live', 'grcmanager'),
                'class' => 'bg-danger-subtle text-danger-emphasis',
                'icon'  => 'ti-alert-octagon',
            ],
            Rules::STATE_NOT_QUALIFIED => [
                'label' => __('Not qualified', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-help-circle',
            ],
            Rules::STATE_APPROVED_LATE => [
                'label' => __('Signed off after go-live', 'grcmanager'),
                'class' => 'bg-warning-subtle text-warning-emphasis',
                'icon'  => 'ti-clock-exclamation',
            ],
            Rules::STATE_IN_PROGRESS   => [
                'label' => __('Qualified, sign-offs in progress', 'grcmanager'),
                'class' => 'bg-blue-subtle text-blue-emphasis',
                'icon'  => 'ti-loader',
            ],
            Rules::STATE_APPROVED      => [
                'label' => __('Signed off before go-live', 'grcmanager'),
                'class' => 'bg-success-subtle text-success-emphasis',
                'icon'  => 'ti-circle-check',
            ],
            Rules::STATE_NOT_NEEDED    => [
                'label' => __('Qualified, no specific security', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
                'icon'  => 'ti-circle-dashed',
            ],
        ];
    }

    /**
     * Cadre de preuve de la mesure A.5.8, null pour une autre mesure ou sans droit.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CONTROL_CODE || !ProjectSecurity::canView()) {
            return null;
        }
        $projects = self::visibleProjects();
        $infos = self::stateInfos();
        $toFollow = [Rules::STATE_MISSING, Rules::STATE_NOT_QUALIFIED, Rules::STATE_APPROVED_LATE];
        $rows = [];
        foreach ($toFollow as $state) {
            foreach ($projects as $id => $row) {
                if ($row['state'] === $state) {
                    $rows[] = [
                        'name' => (string) $row['name'] !== '' ? (string) $row['name'] : '(' . $id . ')',
                        'url'  => ProjectSecurity::tabURL($id),
                        'info' => $infos[$state],
                    ];
                }
            }
        }

        return [
            'indicators' => self::indicators($projects),
            'infos'      => $infos,
            'rows'       => array_slice($rows, 0, self::MAX_ROWS),
            'more'       => max(0, count($rows) - self::MAX_ROWS),
            'date'       => date('Y-m-d'),
        ];
    }

    // ------------------------------------------------------------------ Tableau de bord et KRI.

    /**
     * Carte « Projets qualifiés pour la sécurité (%) » : liste des projets qui restent à qualifier.
     *
     * @param array<string, mixed> $params
     * @return array{number: int, url: string, label: string, icon: string}
     */
    public static function rateCard(array $params = []): array
    {
        $projects = self::visibleProjects();

        return [
            'number' => self::indicators($projects)['rate'] ?? 0,
            'url'    => self::listURL($projects, Rules::STATE_NOT_QUALIFIED),
            'label'  => (string) ($params['label'] ?? __('Projects qualified for security (%)', 'grcmanager')),
            'icon'   => ProjectSecurity::getIcon(),
        ];
    }

    /**
     * Carte « Projets terminés sans visa de sécurité ».
     *
     * @param array<string, mixed> $params
     * @return array{number: int, url: string, label: string, icon: string}
     */
    public static function missingCard(array $params = []): array
    {
        $projects = self::visibleProjects();

        return [
            'number' => self::indicators($projects)['counts'][Rules::STATE_MISSING],
            'url'    => self::listURL($projects, Rules::STATE_MISSING),
            'label'  => (string) ($params['label'] ?? __('Projects finished without security sign-off', 'grcmanager')),
            'icon'   => 'ti ti-alert-octagon',
        ];
    }

    /** @param array<int, array<string, mixed>> $projects */
    private static function listURL(array $projects, string $state): string
    {
        if (!ProjectSecurity::canView()) {
            return '';
        }
        $ids = array_keys(array_filter($projects, static fn (array $row): bool => $row['state'] === $state));

        return Project::getSearchURL() . '?'
            . RiskSearchCriteria::query(RiskSearchCriteria::ids(self::PROJECT_ID_OPTION, $ids));
    }

    /**
     * KRI « projets terminés sans visa de sécurité » sur un périmètre d'entités, sans session.
     *
     * @param list<int> $perimeter
     */
    public static function missingCount(array $perimeter): ?float
    {
        if ($perimeter === []) {
            return null;
        }
        $projects = self::projects([['glpi_projects.entities_id' => $perimeter]], date('Y-m-d'));

        return (float) self::indicators($projects)['counts'][Rules::STATE_MISSING];
    }

    // ------------------------------------------------------------------ Mon espace.

    /**
     * Jalons prêts à être visés par la personne connectée (RSSI, ou suppléant d'un RSSI absent) : le
     * prochain jalon d'un projet qu'elle peut lire, dont les exigences sont satisfaites et qui n'a pas
     * été refusé.
     *
     * @return list<array{id: int, name: string, gate: string, url: string, holder: int}>
     */
    public static function awaiting(int $usersId): array
    {
        global $DB;

        if (
            !ProjectSecurity::canView()
            || (!AuditTeam::isCiso($usersId) && !ProjectSecurity::mayStandInForCiso($usersId))
        ) {
            return [];
        }
        $qualifications = [];
        foreach (
            $DB->request([
                'SELECT'     => ['security.*'],
                'FROM'       => Tables::QUALIFICATIONS . ' AS security',
                'INNER JOIN' => [
                    'glpi_projects' => ['ON' => ['security' => 'projects_id', 'glpi_projects' => 'id']],
                ],
                'WHERE'      => array_merge([
                    'security.level'            => [Rules::LEVEL_LIGHT, Rules::LEVEL_FULL],
                    'glpi_projects.is_deleted'  => 0,
                    'glpi_projects.is_template' => 0,
                ], EntityPerimeter::criteria('glpi_projects')),
            ]) as $row
        ) {
            $qualifications[(int) $row['projects_id']] = $row;
        }
        $decisions = ProjectSecurity::decisionRows(array_keys($qualifications));
        $tasks = ProjectSecurity::tasks(array_keys($qualifications));
        $list = [];
        foreach ($qualifications as $id => $row) {
            $current = ProjectSecurity::currentDecisions($decisions[$id] ?? []);
            $gate = Rules::nextGate(Rules::level($row['level']), $current);
            if (
                $gate === '' || ($current[$gate] ?? '') === Rules::DECISION_REJECTED
                || ProjectSecurity::openCount(ProjectSecurity::requirementsOf($row), $tasks[$id] ?? [], $gate) > 0
            ) {
                continue;
            }
            $project = new Project();
            if (!$project->can($id, READ)) {
                continue;
            }
            $holder = ProjectSecurity::signerFor($project, $usersId);
            if ($holder !== null) {
                $list[] = [
                    'id'     => $id,
                    'name'   => (string) $project->fields['name'],
                    'gate'   => ProjectSecurity::gateLabels()[$gate],
                    'url'    => ProjectSecurity::tabURL($id),
                    'holder' => $holder,
                ];
            }
        }

        return $list;
    }
}
