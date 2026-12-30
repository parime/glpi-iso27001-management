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

use CommonDBTM;
use Document;
use GlpiPlugin\Grcmanager\Config\RecoveryNeedsSettings;
use GlpiPlugin\Grcmanager\Install\RecoveryNeedsTables as Tables;
use GlpiPlugin\Grcmanager\Install\SupplierQuestionnaireTables;
use GlpiPlugin\Grcmanager\Services\Continuity\CrisisScenarioRules;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryNeedsRules as Rules;
use GlpiPlugin\Grcmanager\Services\Impact\ImpactGraph;
use Group;
use Location;
use Log;
use Session;
use Supplier;
use User;

/**
 * Issue #1896 : besoins de reprise d'un processus métier (ISO 22301 8.2.2 et 8.3, ISO 27001 A.5.30) :
 * niveau minimal d'activité (MBCO), effectif et postes par palier, ressources (RecoveryResource),
 * contrôles, et leur reprise dans le plan en PDF, la cellule de crise et la preuve de A.5.30.
 *
 * Les contrôles entre processus (personne clé unique, site de repli trop petit) ne portent que sur
 * les processus que la personne peut lire ; les autres sont comptés, jamais nommés ni chiffrés.
 * Rien n'est corrigé automatiquement.
 *
 * @phpstan-type Level array{hours: int, percent: ?int, description: string, staff: ?int, workstations: ?int}
 */
final class RecoveryNeeds
{
    private const FK = RecoveryResource::PROCESS_FIELD;

    public const CONTROL_CODE = 'A.5.30';

    /**
     * Rubriques de l'onglet : type d'élément propre à la rubrique (vide : dépendances).
     *
     * @return array<string, array{itemtype: string, field: string, title: string, icon: string, hint: string}>
     */
    public static function sections(): array
    {
        $sections = [
            'people'    => [User::class, __('Key people', 'grcmanager'), 'ti ti-user-star', __(
                'People whose skills are needed to restart. Give the skill or the role in the comment.',
                'grcmanager'
            )],
            'teams'     => [Group::class, __('Key teams', 'grcmanager'), 'ti ti-users', __(
                'Teams that can take over: with a team, the process no longer relies on a single person.',
                'grcmanager'
            )],
            'sites'     => [Location::class, __('Fallback sites', 'grcmanager'), 'ti ti-building-community', __(
                'The capacity is shared by all the processes that fall back to the same site. The whole minimum '
                    . 'staff of each process is counted on each of its sites.',
                'grcmanager'
            )],
            'items'     => ['', __('Essential items and suppliers', 'grcmanager'), 'ti ti-server', __(
                'Chosen among the dependencies already linked to the process.',
                'grcmanager'
            )],
            'documents' => [Document::class, __('Vital documents', 'grcmanager'), 'ti ti-file-certificate', __(
                'Procedures, contracts or records without which the process cannot restart.',
                'grcmanager'
            )],
        ];

        return array_map(static fn (array $section): array => [
            'itemtype' => $section[0],
            'field'    => RecoveryResource::FREE_ITEMTYPES[$section[0]] ?? '',
            'title'    => $section[1],
            'icon'     => $section[2],
            'hint'     => $section[3],
        ], $sections);
    }

    /**
     * @return array<string, string>
     */
    public static function issueLabels(): array
    {
        return [
            'mbco_missing'          => __('No minimum activity level set yet.', 'grcmanager'),
            'mbco_after_mtpd'       => __(
                'The first minimum activity level is expected after the maximum tolerable period of disruption.',
                'grcmanager'
            ),
            'mbco_decreasing'       => __(
                'The minimum activity level decreases while the disruption lasts: check the steps.',
                'grcmanager'
            ),
            'resources_missing'     => __(
                'A minimum activity level is expected, but no staff, workstation or resource is set to reach it.',
                'grcmanager'
            ),
            'resource_after_mtpd'   => __('Needed after the maximum tolerable period of disruption', 'grcmanager'),
            'resource_slower'       => __('Recovers after the process needs it (RTO)', 'grcmanager'),
            'person_left'           => __('Account disabled or deleted', 'grcmanager'),
            'sole_person'           => __('Only key person of several critical processes', 'grcmanager'),
            'site_capacity_missing' => __('Capacity not set', 'grcmanager'),
            'site_overloaded'       => __('Too small for the processes that fall back to it', 'grcmanager'),
            'supplier_not_assessed' => __('No completed assessment you can see', 'grcmanager'),
            'supplier_no_plan'      => __('Not covered by a continuity plan you can see', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------
    // Paliers et capacité
    // ------------------------------------------------------------------

    /**
     * Paliers enregistrés, par processus.
     *
     * @param list<int> $processIds
     * @return array<int, array<int, Level>> processus => heures => palier
     */
    private static function storedLevels(array $processIds): array
    {
        global $DB;

        $levels = [];
        if ($processIds === []) {
            return $levels;
        }
        foreach (
            $DB->request([
                'FROM'  => Tables::LEVELS,
                'WHERE' => [self::FK => $processIds],
                'ORDER' => 'horizon_hours',
            ]) as $row
        ) {
            $number = static fn (string $field): ?int => $row[$field] === null ? null : (int) $row[$field];
            $levels[(int) $row[self::FK]][(int) $row['horizon_hours']] = [
                'hours'        => (int) $row['horizon_hours'],
                'percent'      => $number('activity_percent'),
                'description'  => (string) $row['description'],
                'staff'        => $number('min_staff'),
                'workstations' => $number('min_workstations'),
            ];
        }

        return $levels;
    }

    /**
     * Paliers réglés, plus ceux déjà renseignés qui ne sont plus proposés (jamais perdus en silence).
     *
     * @param array<int, Level> $stored
     * @return list<Level>
     */
    private static function withSteps(array $stored): array
    {
        foreach (RecoveryNeedsSettings::steps() as $hours) {
            $stored[$hours] ??= [
                'hours' => $hours, 'percent' => null, 'description' => '', 'staff' => null, 'workstations' => null,
            ];
        }
        ksort($stored);

        return array_values($stored);
    }

    /**
     * Enregistre les paliers reçus ; un palier vidé est supprimé, un palier absent n'est pas touché.
     * L'appelant a vérifié le droit de modifier le processus.
     *
     * @param array<mixed> $input heures => percent, description, staff, workstations
     * @return bool faux si une valeur hors bornes a été laissée de côté (palier inchangé)
     */
    public static function saveLevels(BusinessProcess $process, array $input): bool
    {
        global $DB;

        $processId = (int) $process->getID();
        $stored = self::storedLevels([$processId])[$processId] ?? [];
        $now = Session::getCurrentTime();
        $valid = true;
        $changed = false;
        foreach (self::withSteps($stored) as $level) {
            $hours = $level['hours'];
            $posted = $input[$hours] ?? null;
            if (!is_array($posted)) {
                continue;
            }
            $new = [
                'hours'        => $hours,
                'percent'      => Rules::sanitizeNumber($posted['percent'] ?? '', 100),
                'description'  => is_string($posted['description'] ?? null) ? trim($posted['description']) : '',
                'staff'        => Rules::sanitizeNumber($posted['staff'] ?? '', Rules::MAX_COUNT),
                'workstations' => Rules::sanitizeNumber($posted['workstations'] ?? '', Rules::MAX_COUNT),
            ];
            foreach (['percent', 'staff', 'workstations'] as $field) {
                if ($new[$field] === null && !in_array($posted[$field] ?? '', ['', null], true)) {
                    $valid = false;
                    continue 2;
                }
            }
            if ($new === $level) {
                continue;
            }
            $changed = true;
            $where = [self::FK => $processId, 'horizon_hours' => $hours];
            $row = [
                'activity_percent' => $new['percent'],
                'description'      => $new['description'],
                'min_staff'        => $new['staff'],
                'min_workstations' => $new['workstations'],
                'date_mod'         => $now,
            ];
            $filled = array_filter(
                array_slice($new, 1),
                static fn (int|string|null $value): bool => $value !== null && $value !== ''
            );
            if ($filled === []) {
                $DB->delete(Tables::LEVELS, $where);
            } elseif (isset($stored[$hours])) {
                $DB->update(Tables::LEVELS, $row, $where);
            } else {
                $DB->insert(Tables::LEVELS, $where + $row + ['date_creation' => $now]);
            }
        }
        if ($changed) {
            self::history($processId, __('Minimum activity levels updated', 'grcmanager'));
        }

        return $valid;
    }

    private static function history(int $processId, string $message): void
    {
        Log::history($processId, BusinessProcess::class, [0, '', $message], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    /**
     * La capacité est commune aux processus du site : il faut avoir accès à l'entité même du lieu, pas
     * seulement le voir depuis une entité fille.
     */
    public static function canSetCapacity(int $locationsId): bool
    {
        $location = new Location();

        return BusinessProcess::canUpdate() && $location->getFromDB($locationsId)
            && Session::haveAccessToEntity((int) $location->fields['entities_id']);
    }

    /**
     * Capacité d'accueil d'un site de repli du processus (null : non définie). L'appelant a vérifié le
     * droit de modifier le processus et canSetCapacity().
     */
    public static function saveCapacity(BusinessProcess $process, int $locationsId, ?int $capacity): void
    {
        global $DB;

        $before = self::capacities([$locationsId])[$locationsId] ?? null;
        if ($before === $capacity) {
            return;
        }
        $where = ['locations_id' => $locationsId];
        $now = Session::getCurrentTime();
        if ($capacity === null) {
            $DB->delete(Tables::SITES, $where);
        } elseif ($before === null) {
            $DB->insert(Tables::SITES, $where + [
                'capacity' => $capacity, 'date_creation' => $now, 'date_mod' => $now,
            ]);
        } else {
            $DB->update(Tables::SITES, ['capacity' => $capacity, 'date_mod' => $now], $where);
        }
        self::history((int) $process->getID(), sprintf(
            __('Capacity of fallback site #%1$d: %2$s', 'grcmanager'),
            $locationsId,
            $capacity ?? '-'
        ));
    }

    /**
     * @param list<int> $locationIds
     * @return array<int, int> lieu => capacité
     */
    private static function capacities(array $locationIds): array
    {
        global $DB;

        $capacities = [];
        if ($locationIds !== []) {
            foreach ($DB->request(['FROM' => Tables::SITES, 'WHERE' => ['locations_id' => $locationIds]]) as $row) {
                $capacities[(int) $row['locations_id']] = (int) $row['capacity'];
            }
        }

        return $capacities;
    }

    // ------------------------------------------------------------------
    // Analyse
    // ------------------------------------------------------------------

    /**
     * Ce que partagent les processus lisibles : paliers, ressources, personnes clés uniques et charge
     * des sites. À calculer une fois quand plusieurs processus sont analysés.
     *
     * @return array<string, mixed>
     */
    public static function context(): array
    {
        global $DB;

        $processes = [];
        if (BusinessProcess::canView()) {
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'name', 'rto_hours'],
                    'FROM'   => BusinessProcess::getTable(),
                    'WHERE'  => getEntitiesRestrictCriteria(BusinessProcess::getTable(), '', '', true),
                    'ORDER'  => 'name',
                ]) as $row
            ) {
                $processes[(int) $row['id']] = [
                    'name'     => (string) $row['name'],
                    'critical' => CrisisScenarioRules::isCritical($row),
                ];
            }
        }
        $levels = self::storedLevels(array_keys($processes));
        $resources = [];
        $people = [];
        $hasTeam = [];
        $sites = [];
        $hiddenOnSite = [];
        foreach ($DB->request(['FROM' => Tables::RESOURCES, 'ORDER' => ['itemtype', 'id']]) as $row) {
            $processId = (int) $row[self::FK];
            $itemsId = (int) $row['items_id'];
            if (!isset($processes[$processId])) {
                if ($row['itemtype'] === Location::class) {
                    $hiddenOnSite[$itemsId] = ($hiddenOnSite[$itemsId] ?? 0) + 1;
                }
                continue;
            }
            $resources[$processId][] = $row;
            if ($row['itemtype'] === User::class && $processes[$processId]['critical']) {
                $people[$processId][] = $itemsId;
            } elseif ($row['itemtype'] === Group::class) {
                $hasTeam[$processId] = true;
            } elseif ($row['itemtype'] === Location::class) {
                $staff = array_filter(
                    array_column($levels[$processId] ?? [], 'staff', 'hours'),
                    static fn (?int $count): bool => $count !== null
                );
                $sites[$itemsId][$processId] = ['from' => (int) $row['from_hours'], 'staff' => $staff];
            }
        }

        return [
            'processes'      => $processes,
            'levels'         => $levels,
            'resources'      => $resources,
            'sole'           => Rules::soleKeyPeople($people, $hasTeam),
            'sites'          => $sites,
            'hidden_on_site' => $hiddenOnSite,
            'capacities'     => self::capacities(array_keys($sites)),
        ];
    }

    /**
     * Paliers, ressources par rubrique et incohérences d'un processus lisible.
     *
     * @param array<string, mixed>|null $context voir context()
     * @return array<string, mixed>
     */
    public static function analyze(BusinessProcess $process, ?array $context = null): array
    {
        $context ??= self::context();
        $processId = (int) $process->getID();
        $mtpd = (int) ($process->fields['mtpd_hours'] ?? 0);
        $durations = BusinessProcess::getDurationOptions();
        $stored = array_values($context['levels'][$processId] ?? []);
        $resources = array_fill_keys(array_keys(self::sections()), []);
        $kinds = [
            User::class => 'people', Group::class => 'teams', Location::class => 'sites',
            Document::class => 'documents',
        ];
        $hidden = 0;
        $alerts = 0;
        foreach ($context['resources'][$processId] ?? [] as $row) {
            $itemtype = (string) $row['itemtype'];
            $itemsId = (int) $row['items_id'];
            $item = self::visibleItem($itemtype, $itemsId);
            if ($item === null) {
                $hidden++;
                continue;
            }
            $from = (int) $row['from_hours'];
            $extra = self::check($item, $processId, $context);
            $isDependency = !isset($kinds[$itemtype]);
            $rto = $isDependency ? (int) (AssetClassification::getByItem($itemtype, $itemsId)['rto_hours'] ?? 0) : 0;
            $issues = array_merge(Rules::timingIssues($from, $mtpd, $rto), $extra['issues']);
            $alerts += count($issues);
            $resources[$kinds[$itemtype] ?? 'items'][] = [
                'link_id'  => (int) $row['id'],
                'itemtype' => $itemtype,
                'items_id' => $itemsId,
                'type'     => $item::getTypeName(1),
                'name'     => $item instanceof User ? (string) getUserName($itemsId) : (string) $item->getName(),
                'url'      => $item->can($itemsId, READ) ? $item->getLinkURL() : '',
                'from'     => $durations[$from] ?? '',
                'comment'  => (string) $row['comment'],
                'issues'   => $issues,
            ] + $extra;
        }
        $issues = Rules::levelIssues($mtpd, $stored, ($context['resources'][$processId] ?? []) !== []);
        $first = Rules::firstExpected($stored);

        return [
            'levels'         => array_map(static fn (array $level): array => $level + [
                'label' => $durations[$level['hours']] ?? $level['hours'] . ' h',
                'late'  => $mtpd > 0 && $level['hours'] > $mtpd,
            ], self::withSteps($context['levels'][$processId] ?? [])),
            'mtpd'           => $durations[$mtpd] ?? '',
            'has_level'      => $first > 0,
            'has_resources'  => ($context['resources'][$processId] ?? []) !== [],
            'filled'         => $stored !== [] || ($context['resources'][$processId] ?? []) !== [],
            'resources'      => $resources,
            'issues'         => $issues,
            'alerts'         => $alerts + count(array_diff($issues, ['mbco_missing'])),
            'hidden'         => $hidden,
        ];
    }

    /**
     * Élément nommable : une personne désignée l'est toujours (comme le responsable du processus), une
     * équipe ou un lieu s'il est visible depuis les entités de la session, le reste s'il est lisible.
     */
    private static function visibleItem(string $itemtype, int $itemsId): ?CommonDBTM
    {
        $item = getItemForItemtype($itemtype);
        if (!$item instanceof CommonDBTM) {
            return null;
        }
        if ($item instanceof User) {
            return $item->getFromDB($itemsId) ? $item : null;
        }
        if ($item instanceof Group || $item instanceof Location) {
            return RecoveryResource::inSessionEntities($item, $itemsId) ? $item : null;
        }

        // can() et non canViewItem() : il applique aussi le registre des documents restreints.
        return $item->can($itemsId, READ) ? $item : null;
    }

    /**
     * Contrôles propres au type de ressource.
     *
     * @param array<string, mixed> $context
     * @return array{issues: list<string>, shared: list<string>, site?: array<string, mixed>}
     */
    private static function check(CommonDBTM $item, int $processId, array $context): array
    {
        $itemsId = (int) $item->getID();
        $names = static fn (array $ids): array => array_values(array_map(
            static fn (int $id): string => $context['processes'][$id]['name'],
            array_diff($ids, [$processId])
        ));
        if ($item instanceof User) {
            $issues = [];
            if (empty($item->fields['is_active']) || !empty($item->fields['is_deleted'])) {
                $issues[] = 'person_left';
            }
            $sole = $context['sole'][$itemsId] ?? [];
            if (!in_array($processId, $sole, true)) {
                return ['issues' => $issues, 'shared' => []];
            }

            return ['issues' => [...$issues, 'sole_person'], 'shared' => $names($sole)];
        }
        if ($item instanceof Location) {
            $uses = $context['sites'][$itemsId] ?? [];
            $load = Rules::siteLoad(array_values($uses));
            $capacity = $context['capacities'][$itemsId] ?? null;
            $issues = [];
            if ($capacity === null) {
                $issues[] = 'site_capacity_missing';
            } elseif ($load['staff'] > $capacity) {
                $issues[] = 'site_overloaded';
            }

            return [
                'issues' => $issues,
                'shared' => $names(array_keys($uses)),
                'site'   => [
                    'capacity' => $capacity,
                    'staff'    => $load['staff'],
                    'at'       => BusinessProcess::getDurationOptions()[$load['hours']] ?? '',
                    'hidden'   => $context['hidden_on_site'][$itemsId] ?? 0,
                    'can_edit' => self::canSetCapacity($itemsId),
                ],
            ];
        }

        return ['issues' => $item instanceof Supplier ? self::supplierIssues($item) : [], 'shared' => []];
    }

    /**
     * Fournisseur indispensable sans évaluation terminée (pour qui peut lire les évaluations) ou sans
     * plan de continuité qui le couvre.
     *
     * @return list<string>
     */
    private static function supplierIssues(Supplier $supplier): array
    {
        $issues = [];
        $table = SupplierQuestionnaireTables::EVALUATIONS;
        if (
            SupplierEvaluation::canView() && countElementsInTable($table, [
                'suppliers_id' => (int) $supplier->getID(), 'status' => 'completed',
            ] + getEntitiesRestrictCriteria($table, '', '', true)) === 0
        ) {
            $issues[] = 'supplier_not_assessed';
        }
        if (ContinuityPlan::plansForProcess($supplier) === []) {
            $issues[] = 'supplier_no_plan';
        }

        return $issues;
    }

    // ------------------------------------------------------------------
    // Plan en PDF, cellule de crise, preuve
    // ------------------------------------------------------------------

    /**
     * Besoins à imprimer : libellés seulement. Le contenu figé d'une version de plan
     * (ContinuityPlan::snapshot()) sera lu par d'autres que son auteur : il ne garde ni les noms des
     * documents, ni les contrôles, qui dépendent des droits de qui les lit.
     *
     * @param array<string, mixed>|null $context voir context()
     * @return array<string, mixed>
     */
    public static function report(BusinessProcess $process, ?array $context = null, bool $frozen = false): array
    {
        $needs = self::analyze($process, $context);
        $labels = self::issueLabels();
        $toLabels = static fn (array $codes): array => array_values(array_intersect_key(
            $labels,
            array_flip($codes)
        ));
        $sections = [];
        foreach (self::sections() as $key => $section) {
            if ($needs['resources'][$key] === [] || ($frozen && $key === 'documents')) {
                continue;
            }
            $rows = [];
            foreach ($needs['resources'][$key] as $row) {
                $rows[] = [
                    'name'     => $key === 'items' ? $row['type'] . ' - ' . $row['name'] : $row['name'],
                    'from'     => $row['from'],
                    'comment'  => $row['comment'],
                    'capacity' => $row['site']['capacity'] ?? null,
                    'issues'   => $frozen ? [] : $toLabels($row['issues']),
                ];
            }
            $sections[] = ['title' => $section['title'], 'rows' => $rows];
        }

        return [
            'filled'     => $needs['filled'],
            'levels'     => $needs['filled'] ? $needs['levels'] : [],
            'sections'   => $sections,
            'workaround' => (string) ($process->fields['degraded_mode'] ?? ''),
            'issues'     => $frozen ? [] : $toLabels($needs['issues']),
            'hidden'     => $frozen ? 0 : $needs['hidden'],
        ];
    }

    /**
     * Ressources à mobiliser pendant une crise : processus lisibles qui dépendent des éléments touchés
     * (ou de ce qui en dépend), et ceux déjà testés pendant l'exercice.
     *
     * @param list<array<string, mixed>> $recovery éléments suivis (CrisisExercise::collect())
     * @return array{rows: list<array<string, mixed>>, hidden: int}
     */
    public static function forCrisis(CrisisExercise $exercise, array $recovery): array
    {
        global $DB;

        if (!BusinessProcess::canView()) {
            return ['rows' => [], 'hidden' => 0];
        }
        $byType = [];
        foreach ($recovery as $row) {
            [$itemtype, $itemsId] = ImpactGraph::split((string) $row['key']);
            $byType[$itemtype][] = $itemsId;
        }
        $requests = [[
            BusinessProcessRecovery::getTable(),
            [BusinessProcessRecovery::EXERCISE_FIELD => (int) $exercise->getID()],
        ]];
        foreach ($byType as $itemtype => $ids) {
            $requests[] = [BusinessProcessItem::getTable(), ['itemtype' => $itemtype, 'items_id' => $ids]];
        }
        $processIds = [];
        foreach ($requests as [$table, $where]) {
            foreach ($DB->request(['SELECT' => [self::FK], 'FROM' => $table, 'WHERE' => $where]) as $row) {
                $processIds[(int) $row[self::FK]] = true;
            }
        }
        $context = self::context();
        $durations = BusinessProcess::getDurationOptions();
        $process = new BusinessProcess();
        $rows = [];
        // Ordre du contexte : par nom.
        foreach (array_keys(array_intersect_key($context['processes'], $processIds)) as $processId) {
            if (!$process->getFromDB($processId) || !$process->can($process->getID(), READ)) {
                continue;
            }
            $rows[] = [
                'name'  => (string) $process->fields['name'],
                'url'   => self::tabUrl($processId),
                'rto'   => $durations[(int) $process->fields['rto_hours']] ?? '',
                'needs' => self::report($process, $context),
            ];
        }

        return ['rows' => $rows, 'hidden' => count($processIds) - count($rows)];
    }

    private static function tabUrl(int $processId): string
    {
        return TabLink::forItem(BusinessProcess::class, $processId, RecoveryResource::class);
    }

    /**
     * Preuve de la mesure A.5.30 : processus critiques lisibles dont le niveau minimal d'activité et les
     * ressources sont définis, et ceux qui ont une incohérence.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CONTROL_CODE || !BusinessProcess::canView()) {
            return null;
        }
        $context = self::context();
        $evidence = ['critical' => 0, 'levels' => 0, 'resources' => 0, 'alerts' => [], 'url' => ''];
        $process = new BusinessProcess();
        foreach ($context['processes'] as $processId => $info) {
            $hasData = isset($context['levels'][$processId]) || isset($context['resources'][$processId]);
            if (!$info['critical'] && !$hasData) {
                continue;
            }
            if (!$process->getFromDB($processId)) {
                continue;
            }
            $needs = self::analyze($process, $context);
            if ($info['critical']) {
                $evidence['critical']++;
                $evidence['levels'] += $needs['has_level'] ? 1 : 0;
                $evidence['resources'] += $needs['has_resources'] ? 1 : 0;
            }
            if ($needs['alerts'] > 0) {
                $evidence['alerts'][] = [
                    'name' => $info['name'], 'url' => self::tabUrl($processId), 'count' => $needs['alerts'],
                ];
            }
        }
        $evidence['url'] = BusinessProcess::getSearchURL();

        return $evidence;
    }
}
