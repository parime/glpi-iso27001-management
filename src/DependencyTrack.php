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

use Appliance;
use CommonGLPI;
use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\DependencyTrackTables as Tables;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackClient as Client;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackConfig as Config;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackParser as Parser;
use Html;
use Item_Ticket;
use Session;
use Ticket;

/**
 * Issue #1442 : connecteur OWASP Dependency-Track en LECTURE SEULE.
 *
 * - Lecture (tâche automatique quotidienne, désactivée par défaut, ou bouton « Lire maintenant ») :
 *   projets actifs et leurs métriques, constats (composant, vulnérabilité, état d'analyse, EPSS) et
 *   violations des règles de chaque projet. Uniquement des GET (DependencyTrackClient) : rien n'est
 *   jamais écrit dans Dependency-Track.
 * - Un projet est rattaché à une application GLPI sur clic, dans l'onglet « SBOM et VEX » de
 *   l'application (#869), qui montre ensuite ses constats et ses règles enfreintes.
 * - Les constats ouverts des projets rattachés figurent dans « Vulnérabilités du parc », avec les
 *   signaux KEV et EPSS de la veille (#172) pour leur CVE.
 * - Un ticket n'est créé que sur clic, un seul par constat.
 * - Preuves des mesures A.8.28 et A.8.30 (DependencyTrackFeature).
 *
 * Droits : voir = lecture du plugin et des applications (ProductSbom::canView()), données limitées
 * aux applications visibles (entités de la session) ; rattacher, lire maintenant = modification du
 * plugin ; ticket = modification du plugin et création de tickets.
 */
class DependencyTrack extends CommonGLPI
{
    public const CRON_NAME = 'dependencytrack';

    /** Projets dont les constats sont lus au plus par passage. */
    public const MAX_PROJECTS = 200;

    /** Constats gardés au plus par projet (les plus graves d'abord). */
    public const MAX_FINDINGS = 5000;

    /** Lignes affichées au plus dans l'onglet et dans « Vulnérabilités du parc ». */
    public const MAX_ROWS = 200;

    public const CONTROL_CODES = ['A.8.28', 'A.8.30'];

    /** États qui ferment un constat (rien à corriger). */
    public const CLOSED_STATES = ['FALSE_POSITIVE', 'NOT_AFFECTED', 'RESOLVED'];

    public const SEVERITY_RANK = [
        'CRITICAL' => 0, 'HIGH' => 1, 'MEDIUM' => 2, 'LOW' => 3, 'INFO' => 4, 'UNASSIGNED' => 5,
    ];

    /** Erreurs qui arrêtent un passage (les lectures suivantes ne répondraient pas mieux). */
    private const BLOCKING_ERRORS = [
        Client::ERROR_CONFIG, Client::ERROR_UNAUTHORIZED, Client::ERROR_UNREACHABLE, Client::ERROR_INTERNAL,
        Client::ERROR_RATE_LIMITED, Client::ERROR_UNAVAILABLE,
    ];

    private const TICKET_TEMPLATE = '@grcmanager/dependency_track_ticket.html.twig';

    public static function getTypeName($nb = 0)
    {
        return 'Dependency-Track';
    }

    public static function getIcon()
    {
        return 'ti ti-radar-2';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/dependencytrack.form.php';
    }

    public static function canView(): bool
    {
        return ProductSbom::canView();
    }

    /** Rattacher un projet, lire maintenant. */
    public static function canManage(): bool
    {
        return self::canView() && SectionRights::can(SectionRights::ASSET, UPDATE);
    }

    public static function canTicket(): bool
    {
        return self::canManage() && (bool) Session::haveRight(Ticket::$rightname, CREATE);
    }

    // ------------------------------------------------------------------ Lecture de Dependency-Track.

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'Dependency-Track: reads the projects, findings and policy violations (read only)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronDependencytrack(CronTask $task): int
    {
        if (!Config::isEnabled() || !Config::isConfigured()) {
            return 0;
        }
        $steps = self::synchronize(Config::client());
        if ($steps['error'] !== '') {
            // Code et libellé seulement : jamais la clé.
            $task->log('Dependency-Track: ' . self::errorLabel((string) $steps['error']));
        }
        $task->addVolume((int) $steps['findings']);

        return (int) $steps['projects'] > 0 ? 1 : 0;
    }

    /** La tâche automatique suit l'interrupteur du réglage. */
    public static function syncCronState(bool $enabled): void
    {
        $task = new CronTask();
        if ($task->getFromDBbyName(self::class, self::CRON_NAME)) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    /**
     * Un passage : projets, puis constats et violations de chaque projet. Une lecture en échec ne
     * remplace pas la précédente ; un projet absent d'une liste complète est retiré.
     *
     * @return array{projects: int, findings: int, violations: int, failed: int, error: string}
     */
    public static function synchronize(Client $client): array
    {
        global $DB;

        $now = self::now();
        $steps = ['projects' => 0, 'findings' => 0, 'violations' => 0, 'failed' => 0, 'error' => ''];
        $list = $client->projects();
        if ($list['error'] !== '' && $list['items'] === []) {
            $steps['error'] = $list['error'];
            Config::setLastRun($steps);

            return $steps;
        }
        $seen = [];
        foreach ($list['items'] as $item) {
            $project = Parser::project($item);
            if ($project === null) {
                continue;
            }
            $DB->updateOrInsert(Tables::PROJECTS, $project + ['date_mod' => $now], ['uuid' => $project['uuid']]);
            $seen[] = $project['uuid'];
        }
        $steps['projects'] = count($seen);
        if ($list['complete']) {
            $gone = [];
            foreach ($DB->request(['SELECT' => ['id', 'uuid'], 'FROM' => Tables::PROJECTS]) as $row) {
                if (!in_array((string) $row['uuid'], $seen, true)) {
                    $gone[] = (int) $row['id'];
                }
            }
            if ($gone !== []) {
                self::deleteProjects($gone);
            }
        }

        // Projets rattachés d'abord : ce sont ceux qu'on montre.
        $projects = $DB->request([
            'SELECT' => ['id', 'uuid'],
            'FROM'   => Tables::PROJECTS,
            'WHERE'  => ['uuid' => $seen === [] ? [''] : $seen],
            'ORDER'  => ['appliances_id DESC', 'id'],
            'LIMIT'  => self::MAX_PROJECTS,
        ]);
        foreach ($projects as $row) {
            $id = (int) $row['id'];
            $findings = $client->findings((string) $row['uuid']);
            $violations = $findings['error'] === '' ? $client->violations((string) $row['uuid']) : null;
            $error = $findings['error'] !== '' ? $findings['error'] : (string) ($violations['error'] ?? '');
            if ($findings['error'] === '') {
                $steps['findings'] += self::storeFindings($id, $findings['items'], $now);
            }
            if ($violations !== null && $violations['error'] === '') {
                $steps['violations'] += self::storeViolations($id, $violations['items'], $violations['complete'], $now);
            }
            $DB->update(Tables::PROJECTS, array_filter([
                'findings_error' => $error,
                'date_read'      => $error === '' ? $now : null,
            ], static fn ($value): bool => $value !== null), ['id' => $id]);
            if ($error !== '') {
                $steps['failed']++;
                $steps['error'] = $error;
                if (in_array($error, self::BLOCKING_ERRORS, true)) {
                    break;
                }
            }
        }
        if ($list['error'] !== '') {
            $steps['error'] = $list['error'];
        }
        Config::setLastRun($steps);

        return $steps;
    }

    /**
     * Lecture sur clic (bouton « Lire maintenant »), avec le message de bilan.
     */
    public static function readNow(): void
    {
        if (!Config::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Enter the address of the Dependency-Track API server and an API key first.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $steps = self::synchronize(Config::client());
        $message = sprintf(
            __('Dependency-Track read: %1$d project(s), %2$d finding(s), %3$d policy violation(s).', 'grcmanager'),
            $steps['projects'],
            $steps['findings'],
            $steps['violations']
        );
        if ($steps['error'] !== '') {
            $message .= ' ' . self::errorLabel($steps['error']);
        }
        Session::addMessageAfterRedirect(htmlescape($message), false, $steps['error'] === '' ? INFO : WARNING);
    }

    /**
     * Remplace les constats d'un projet par ceux lus (lecture complète) ; le ticket déjà créé pour
     * un constat est gardé.
     *
     * @param list<array<string, mixed>> $items
     */
    public static function storeFindings(int $projectId, array $items, string $now): int
    {
        global $DB;

        $parsed = [];
        foreach ($items as $item) {
            $finding = Parser::finding($item);
            if ($finding !== null) {
                $parsed[$finding['component_uuid'] . ':' . $finding['vulnerability_uuid']] = $finding;
            }
        }
        uasort($parsed, static fn (array $a, array $b): int
            => (self::SEVERITY_RANK[$a['severity']] ?? 9) <=> (self::SEVERITY_RANK[$b['severity']] ?? 9));
        $parsed = array_slice($parsed, 0, self::MAX_FINDINGS, true);
        $existing = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'component_uuid', 'vulnerability_uuid'],
                'FROM'   => Tables::FINDINGS,
                'WHERE'  => ['plugin_grcmanager_dependencytrackprojects_id' => $projectId],
            ]) as $row
        ) {
            $existing[$row['component_uuid'] . ':' . $row['vulnerability_uuid']] = (int) $row['id'];
        }
        foreach ($parsed as $key => $finding) {
            $values = $finding + ['date_mod' => $now];
            if (isset($existing[$key])) {
                $DB->update(Tables::FINDINGS, $values, ['id' => $existing[$key]]);
                unset($existing[$key]);
            } else {
                $DB->insert(Tables::FINDINGS, $values + ['plugin_grcmanager_dependencytrackprojects_id' => $projectId]);
            }
        }
        if ($existing !== []) {
            $DB->delete(Tables::FINDINGS, ['id' => array_values($existing)]);
        }

        return count($parsed);
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    public static function storeViolations(int $projectId, array $items, bool $complete, string $now): int
    {
        global $DB;

        $seen = [];
        foreach ($items as $item) {
            $violation = Parser::violation($item);
            if ($violation === null) {
                continue;
            }
            $DB->updateOrInsert(
                Tables::VIOLATIONS,
                $violation + ['plugin_grcmanager_dependencytrackprojects_id' => $projectId, 'date_mod' => $now],
                ['uuid' => $violation['uuid']]
            );
            $seen[] = $violation['uuid'];
        }
        if ($complete) {
            $DB->delete(Tables::VIOLATIONS, [
                'plugin_grcmanager_dependencytrackprojects_id' => $projectId,
            ] + ($seen === [] ? [] : ['NOT' => ['uuid' => $seen]]));
        }

        return count($seen);
    }

    /**
     * @param list<int> $ids
     */
    private static function deleteProjects(array $ids): void
    {
        global $DB;

        $DB->delete(Tables::FINDINGS, ['plugin_grcmanager_dependencytrackprojects_id' => $ids]);
        $DB->delete(Tables::VIOLATIONS, ['plugin_grcmanager_dependencytrackprojects_id' => $ids]);
        $DB->delete(Tables::PROJECTS, ['id' => $ids]);
    }

    // ------------------------------------------------------------------ Rattachement.

    /** Application du projet (0 si aucun). */
    public static function applianceOfProject(int $projectId): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['appliances_id'], 'FROM' => Tables::PROJECTS, 'WHERE' => ['id' => $projectId],
        ])->current();

        return $row === null ? 0 : (int) $row['appliances_id'];
    }

    public static function projectExists(int $projectId): bool
    {
        return $projectId > 0 && countElementsInTable(Tables::PROJECTS, ['id' => $projectId]) > 0;
    }

    /** Rattache un projet à une application (0 : détache). */
    public static function link(int $projectId, int $appliancesId): void
    {
        global $DB;

        $DB->update(Tables::PROJECTS, [
            'appliances_id' => max(0, $appliancesId),
            'users_id_link' => $appliancesId > 0 ? (int) Session::getLoginUserID() : 0,
            'date_link'     => $appliancesId > 0 ? self::now() : null,
        ], ['id' => $projectId]);
        AuditLog::record('update', self::class, $projectId, 0, 'success', ['appliances_id' => $appliancesId]);
    }

    // ------------------------------------------------------------------ Onglet de l'application.

    /**
     * Partie « Dependency-Track » de l'onglet « SBOM et VEX » d'une application (null si le
     * connecteur n'est pas réglé et qu'aucun projet n'a été lu).
     *
     * @return array<string, mixed>|null
     */
    public static function applicationData(Appliance $appliance): ?array
    {
        global $DB;

        $hasProjects = countElementsInTable(Tables::PROJECTS) > 0;
        if (!self::canView() || (!Config::isConfigured() && !$hasProjects)) {
            return null;
        }
        $appliancesId = (int) $appliance->getID();
        $projects = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::PROJECTS,
                'WHERE' => ['appliances_id' => $appliancesId],
                'ORDER' => ['name', 'version'],
            ]) as $row
        ) {
            $projects[] = self::decorateProject($row);
        }
        $ids = array_column($projects, 'id');
        $choices = [];
        $suggested = 0;
        if (self::canManage()) {
            $name = mb_strtolower(trim((string) $appliance->fields['name']));
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'name', 'version'],
                    'FROM'   => Tables::PROJECTS,
                    'WHERE'  => ['appliances_id' => 0],
                    'ORDER'  => ['name', 'version'],
                    'LIMIT'  => 1000,
                ]) as $row
            ) {
                $choices[(int) $row['id']] = trim($row['name'] . ' ' . $row['version']);
                if ($suggested === 0 && mb_strtolower((string) $row['name']) === $name) {
                    $suggested = (int) $row['id'];
                }
            }
        }

        return [
            'projects'     => $projects,
            'findings'     => self::findingRows(['plugin_grcmanager_dependencytrackprojects_id' => $ids ?: [0]], true),
            'rules'        => self::brokenRules($ids),
            'choices'      => $choices,
            'suggested'    => $suggested,
            'can_manage'   => self::canManage(),
            'can_ticket'   => self::canTicket(),
            'configured'   => Config::isConfigured(),
            'last_run'     => self::lastRunLabel(),
            'action'       => self::getFormURL(),
            'labels'       => self::labels(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function decorateProject(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['date_read_label'] = $row['date_read'] !== null
            ? (string) Html::convDateTime((string) $row['date_read']) : '';
        $row['last_bom_label'] = $row['last_bom_import'] !== null
            ? (string) Html::convDateTime((string) $row['last_bom_import']) : '';
        $row['unaudited'] = max(0, (int) $row['findings_total'] - (int) $row['findings_audited']);
        $row['url'] = self::projectUrl((string) $row['uuid']);

        return $row;
    }

    /** Page du projet dans l'interface de Dependency-Track ('' si l'adresse n'est pas connue). */
    public static function projectUrl(string $uuid): string
    {
        $base = Config::normalizeUrl(Config::url(), Config::allowHttp());

        return $base === null || !Parser::isUuid($uuid) ? '' : $base . '/projects/' . $uuid;
    }

    /**
     * Constats ouverts, avec les signaux KEV et EPSS de la veille pour leur CVE ; les supprimés et
     * les fermés (faux positif, non affecté, résolu) ne sont gardés que si $withClosed. Ordre :
     * KEV, exploitables, gravité, EPSS.
     *
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    public static function findingRows(array $where, bool $withClosed = false, ?int $limit = self::MAX_ROWS): array
    {
        global $DB;

        $criteria = [
            'SELECT'     => [
                Tables::FINDINGS . '.*',
                Tables::PROJECTS . '.name AS project_name',
                Tables::PROJECTS . '.version AS project_version',
                Tables::PROJECTS . '.appliances_id',
            ],
            'FROM'       => Tables::FINDINGS,
            'INNER JOIN' => [
                Tables::PROJECTS => ['FKEY' => [
                    Tables::PROJECTS => 'id',
                    Tables::FINDINGS => 'plugin_grcmanager_dependencytrackprojects_id',
                ]],
            ],
            'WHERE'      => $where,
        ];
        if (!$withClosed) {
            $criteria['WHERE'][Tables::FINDINGS . '.is_suppressed'] = 0;
            $criteria['WHERE']['NOT'] = [Tables::FINDINGS . '.analysis_state' => self::CLOSED_STATES];
        }
        $rows = iterator_to_array($DB->request($criteria), false);
        $signals = ParkVulnerabilitySync::signalsFor(array_values(array_unique(array_filter(
            array_map(static fn (array $row): string => (string) $row['cve_id'], $rows)
        ))));
        foreach ($rows as &$row) {
            $signal = $signals[(string) $row['cve_id']] ?? null;
            $row['id'] = (int) $row['id'];
            $row['is_kev'] = $signal !== null && $signal['is_kev'];
            // EPSS de Dependency-Track, sinon celui de la veille (FIRST) pour la même CVE.
            $row['epss_value'] = $row['epss'] !== null ? (float) $row['epss'] : ($signal['epss'] ?? null);
            $row['is_open'] = (int) $row['is_suppressed'] === 0
                && !in_array($row['analysis_state'], self::CLOSED_STATES, true);
            $row['ticket_url'] = (int) $row['tickets_id'] > 0 ? Ticket::getFormURLWithID((int) $row['tickets_id']) : '';
            $row['appliance_url'] = (int) $row['appliances_id'] > 0
                ? Appliance::getFormURLWithID((int) $row['appliances_id']) : '';
        }
        unset($row);
        $order = static fn (array $f): array => [
            $f['is_open'] ? 0 : 1,
            $f['is_kev'] ? 0 : 1,
            $f['analysis_state'] === 'EXPLOITABLE' ? 0 : 1,
            self::SEVERITY_RANK[$f['severity']] ?? 9,
            -($f['epss_value'] ?? 0.0),
            $f['vuln_id'],
        ];
        usort($rows, static fn (array $a, array $b): int => $order($a) <=> $order($b));

        return $limit === null ? $rows : array_slice($rows, 0, $limit);
    }

    /**
     * Règles enfreintes par les projets donnés : une ligne par règle, avec le nombre de
     * violations non supprimées et leurs composants.
     *
     * @param list<int> $projectIds
     * @return list<array{policy: string, state: string, type: string, count: int, components: list<string>}>
     */
    public static function brokenRules(array $projectIds): array
    {
        global $DB;

        if ($projectIds === []) {
            return [];
        }
        $rules = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::VIOLATIONS,
                'WHERE' => ['plugin_grcmanager_dependencytrackprojects_id' => $projectIds, 'is_suppressed' => 0],
            ]) as $row
        ) {
            $key = $row['policy_name'] . "\0" . $row['violation_state'];
            $rules[$key] ??= [
                'policy' => (string) $row['policy_name'], 'state' => (string) $row['violation_state'],
                'type' => (string) $row['type'], 'count' => 0, 'components' => [],
            ];
            $rules[$key]['count']++;
            $component = trim($row['component_name'] . ' ' . $row['component_version']);
            if ($component !== '' && !in_array($component, $rules[$key]['components'], true)) {
                $rules[$key]['components'][] = $component;
            }
        }
        $rank = ['FAIL' => 0, 'WARN' => 1, 'INFO' => 2];
        usort($rules, static fn (array $a, array $b): int
            => [$rank[$a['state']] ?? 3, $a['policy']] <=> [$rank[$b['state']] ?? 3, $b['policy']]);

        return $rules;
    }

    // ------------------------------------------------------------------ Vulnérabilités du parc.

    /**
     * Cadre « Applications (Dependency-Track) » de la page « Vulnérabilités du parc » : constats
     * ouverts des projets rattachés à une application visible. null si le connecteur n'a rien lu.
     *
     * @return array<string, mixed>|null
     */
    public static function parkData(bool $priorityOnly = false): ?array
    {
        global $DB;

        if (!self::canView() || countElementsInTable(Tables::PROJECTS) === 0) {
            return null;
        }
        $appliances = self::visibleApplianceIds();
        $rows = $appliances === []
            ? [] : self::findingRows([Tables::PROJECTS . '.appliances_id' => $appliances], false, null);
        if ($priorityOnly) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool
                => $row['is_kev'] || $row['analysis_state'] === 'EXPLOITABLE' || $row['severity'] === 'CRITICAL'));
        }
        $names = [];
        $appliancesRows = $appliances === [] ? [] : $DB->request([
            'SELECT' => ['id', 'name'], 'FROM' => 'glpi_appliances', 'WHERE' => ['id' => $appliances],
        ]);
        foreach ($appliancesRows as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }
        foreach ($rows as &$row) {
            $row['appliance_name'] = $names[(int) $row['appliances_id']] ?? '';
        }
        unset($row);

        return [
            'rows'       => array_slice($rows, 0, self::MAX_ROWS),
            'total'      => count($rows),
            'unanalysed' => count(array_filter(
                $rows,
                static fn (array $row): bool => $row['analysis_state'] === 'NOT_SET'
            )),
            'unlinked'   => countElementsInTable(Tables::PROJECTS, ['appliances_id' => 0]),
            'last_run'   => self::lastRunLabel(),
            'can_manage' => self::canManage() && Config::isConfigured(),
            'can_ticket' => self::canTicket(),
            'action'     => self::getFormURL(),
            'labels'     => self::labels(),
        ];
    }

    /**
     * Constats critiques ou élevés encore ouverts des applications rattachées, null si aucun de leurs
     * projets n'a été lu : une absence de lecture n'est pas un zéro.
     *
     * @param list<int> $appliances
     */
    private static function countSevere(array $appliances): ?int
    {
        $projects = [Tables::PROJECTS . '.appliances_id' => $appliances];
        if (
            $appliances === []
            || countElementsInTable(Tables::PROJECTS, $projects + ['NOT' => ['date_read' => null]]) === 0
        ) {
            return null;
        }

        return count(self::findingRows($projects + [
            Tables::FINDINGS . '.severity' => ['CRITICAL', 'HIGH'],
        ], false, null));
    }

    /**
     * KRI : constats critiques ou élevés ouverts dans le périmètre (aussi relevé par la tâche planifiée,
     * sans session).
     *
     * @param list<int> $perimeter
     */
    public static function severeFindings(array $perimeter): ?float
    {
        global $DB;

        if ($perimeter === []) {
            return null;
        }
        $appliances = array_column(iterator_to_array($DB->request([
            'SELECT' => ['id'],
            'FROM'   => Appliance::getTable(),
            'WHERE'  => ['is_deleted' => 0, 'entities_id' => $perimeter],
        ]), false), 'id');
        $count = self::countSevere(array_map('intval', $appliances));

        return $count === null ? null : (float) $count;
    }

    /** La carte n'est proposée que si des projets ont été lus. */
    public static function hasProjects(): bool
    {
        global $DB;

        return $DB->tableExists(Tables::PROJECTS) && countElementsInTable(Tables::PROJECTS) > 0;
    }

    /**
     * Carte du tableau de bord, limitée aux applications visibles. Un tableau de bord est partagé : sans
     * les droits, la carte garde sa forme et n'affiche rien.
     *
     * @param array<string, mixed> $params
     * @return array{number: int, url: string, label: string, icon: string}
     */
    public static function severeFindingsCard(array $params = []): array
    {
        $allowed = self::canView();

        return [
            'number' => $allowed ? (self::countSevere(self::visibleApplianceIds()) ?? 0) : 0,
            'url'    => $allowed && ParkVulnerability::canView()
                ? ParkVulnerability::getSearchURL() . '#grc-dependency-track' : '',
            'label'  => (string) ($params['label'] ?? self::severeFindingsLabel()),
            'icon'   => self::getIcon(),
        ];
    }

    public static function severeFindingsLabel(): string
    {
        return __('Open critical or high findings of the applications (Dependency-Track)', 'grcmanager');
    }

    /**
     * Applications non supprimées des entités de la session qui ont un projet rattaché.
     *
     * @return list<int>
     */
    public static function visibleApplianceIds(): array
    {
        global $DB;

        if (!Appliance::canView()) {
            return [];
        }
        $ids = [];
        foreach (
            $DB->request([
                'SELECT'     => ['glpi_appliances.id'],
                'DISTINCT'   => true,
                'FROM'       => 'glpi_appliances',
                'INNER JOIN' => [
                    Tables::PROJECTS => ['FKEY' => [Tables::PROJECTS => 'appliances_id', 'glpi_appliances' => 'id']],
                ],
                'WHERE'      => ['glpi_appliances.is_deleted' => 0]
                    + getEntitiesRestrictCriteria('glpi_appliances', '', '', true),
            ]) as $row
        ) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    // ------------------------------------------------------------------ Ticket sur clic.

    /** Projet d'un constat → application (0 si inconnue). */
    public static function applianceOfFinding(int $findingId): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT'     => [Tables::PROJECTS . '.appliances_id'],
            'FROM'       => Tables::FINDINGS,
            'INNER JOIN' => [
                Tables::PROJECTS => ['FKEY' => [
                    Tables::PROJECTS => 'id',
                    Tables::FINDINGS => 'plugin_grcmanager_dependencytrackprojects_id',
                ]],
            ],
            'WHERE'      => [Tables::FINDINGS . '.id' => $findingId],
        ])->current();

        return $row === null ? 0 : (int) $row['appliances_id'];
    }

    /**
     * Ticket d'un constat, créé à la demande (un seul par constat ; le ticket existant est rendu).
     * L'application rattachée doit être visible ; 0 sinon.
     */
    public static function createTicket(int $findingId): int
    {
        return SourceLock::run(
            Tables::FINDINGS,
            $findingId,
            static fn (): int => self::createTicketLocked($findingId)
        ) ?? 0;
    }

    /** Corps de createTicket(), exécuté sous le verrou de l'élément source. */
    private static function createTicketLocked(int $findingId): int
    {
        global $DB;

        $appliancesId = self::applianceOfFinding($findingId);
        $appliance = new Appliance();
        if (!self::canTicket() || $appliancesId <= 0 || !$appliance->can($appliancesId, READ)) {
            return 0;
        }
        $rows = self::findingRows([Tables::FINDINGS . '.id' => $findingId], true, 1);
        $row = $rows[0] ?? null;
        if ($row === null) {
            return 0;
        }
        $existing = new Ticket();
        if (
            (int) $row['tickets_id'] > 0
            && $existing->getFromDB((int) $row['tickets_id'])
            && (int) $existing->fields['is_deleted'] === 0
        ) {
            return $existing->can((int) $row['tickets_id'], READ) ? (int) $row['tickets_id'] : 0;
        }
        $ticketId = (int) (new Ticket())->add([
            'name'        => mb_substr(sprintf(
                __('Vulnerability %1$s in %2$s (%3$s)', 'grcmanager'),
                (string) $row['vuln_id'],
                trim($row['component_name'] . ' ' . $row['component_version']),
                (string) $appliance->fields['name']
            ), 0, 255),
            'content'     => TemplateRenderer::getInstance()->render(self::TICKET_TEMPLATE, [
                'row'          => $row,
                'appliance'    => (string) $appliance->fields['name'],
                'labels'       => self::labels(),
                'project_url'  => self::projectUrl(
                    self::projectUuid((int) $row['plugin_grcmanager_dependencytrackprojects_id'])
                ),
            ]),
            'type'        => Ticket::INCIDENT_TYPE,
            'entities_id' => (int) $appliance->fields['entities_id'],
        ]);
        if ($ticketId <= 0) {
            return 0;
        }
        (new Item_Ticket())->add([
            'itemtype'      => Appliance::class,
            'items_id'      => $appliancesId,
            'tickets_id'    => $ticketId,
            '_disablenotif' => true,
        ]);
        $DB->update(Tables::FINDINGS, ['tickets_id' => $ticketId], ['id' => $findingId]);
        AuditLog::record('add', Ticket::class, $ticketId, 0, 'success', [
            'source'        => 'dependency_track',
            'vulnerability' => (string) $row['vuln_id'],
        ]);

        return $ticketId;
    }

    private static function projectUuid(int $projectId): string
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['uuid'], 'FROM' => Tables::PROJECTS, 'WHERE' => ['id' => $projectId],
        ])->current();

        return $row === null ? '' : (string) $row['uuid'];
    }

    // ------------------------------------------------------------------ Preuves A.8.28, A.8.30.

    /**
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        global $DB;

        if (!in_array($code, self::CONTROL_CODES, true) || !self::canView()) {
            return null;
        }
        $projects = countElementsInTable(Tables::PROJECTS);
        if ($projects === 0 && !Config::isConfigured()) {
            return null;
        }
        $appliances = self::visibleApplianceIds();
        $rows = $appliances === []
            ? [] : self::findingRows([Tables::PROJECTS . '.appliances_id' => $appliances], false, null);
        $projectIds = [];
        foreach (
            $appliances === [] ? [] : $DB->request([
                'SELECT' => ['id'], 'FROM' => Tables::PROJECTS, 'WHERE' => ['appliances_id' => $appliances],
            ]) as $row
        ) {
            $projectIds[] = (int) $row['id'];
        }
        $rules = self::brokenRules($projectIds);
        $fail = array_sum(array_map(
            static fn (array $rule): int => $rule['state'] === 'FAIL' ? $rule['count'] : 0,
            $rules
        ));

        return [
            'code'         => $code,
            'projects'     => $projects,
            'linked'       => count($projectIds),
            'applications' => count($appliances),
            'open'         => count($rows),
            'critical'     => count(array_filter(
                $rows,
                static fn (array $r): bool => in_array($r['severity'], ['CRITICAL', 'HIGH'], true)
            )),
            'unanalysed'   => count(array_filter(
                $rows,
                static fn (array $r): bool => $r['analysis_state'] === 'NOT_SET'
            )),
            'kev'          => count(array_filter($rows, static fn (array $r): bool => $r['is_kev'])),
            'fail'         => $fail,
            'last_run'     => self::lastRunLabel(),
            'url'          => ParkVulnerability::getSearchURL() . '#grc-dependency-track',
        ];
    }

    // ------------------------------------------------------------------ Réglages et libellés.

    /**
     * Données du bloc de réglage (onglet Connecteurs).
     *
     * @return array<string, mixed>
     */
    public static function configData(): array
    {
        $task = new CronTask();
        $hasTask = $task->getFromDBbyName(self::class, self::CRON_NAME);

        return [
            'enabled'         => Config::isEnabled(),
            'configured'      => Config::isConfigured(),
            'url'             => Config::url(),
            'allow_http'      => Config::allowHttp(),
            'allow_private'   => \GlpiPlugin\Grcmanager\Compat\Http::allowsPrivateNetworks(),
            'has_key'         => Config::hasApiKey(),
            'timeout'         => Config::timeout(),
            'timeout_min'     => Client::MIN_TIMEOUT,
            'timeout_max'     => Client::MAX_TIMEOUT,
            'timeout_default' => Client::TIMEOUT,
            'checks'          => Config::checks(),
            'server'          => Config::server(),
            'last_run'        => Config::lastRun(),
            'projects'        => countElementsInTable(Tables::PROJECTS),
            'unlinked'        => countElementsInTable(Tables::PROJECTS, ['appliances_id' => 0]),
            'cron_url'        => $hasTask ? CronTask::getFormURLWithID($task->getID()) : '',
            'cron_active'     => $hasTask && (int) $task->fields['state'] !== CronTask::STATE_DISABLE,
            'error_labels'    => self::errorLabels(),
        ];
    }

    private static function lastRunLabel(): string
    {
        $run = Config::lastRun();

        return $run === null ? '' : (string) Html::convDateTime((string) $run['date']);
    }

    public static function errorLabel(string $error): string
    {
        return self::errorLabels()[$error] ?? __('Dependency-Track answered with an unexpected error.', 'grcmanager');
    }

    /** @return array<string, string> */
    public static function errorLabels(): array
    {
        return [
            Client::ERROR_CONFIG       => __(
                'Enter the address of the Dependency-Track API server and an API key first.',
                'grcmanager'
            ),
            Client::ERROR_UNAUTHORIZED => __(
                'Dependency-Track refused the API key: check it, or create a new one for the team.',
                'grcmanager'
            ),
            Client::ERROR_FORBIDDEN    => __(
                'The team of the API key lacks a permission: see the table of prerequisites.',
                'grcmanager'
            ),
            Client::ERROR_NOT_FOUND    => __(
                'Address not found: enter the address of the API server (the one that serves /api/version).',
                'grcmanager'
            ),
            Client::ERROR_RATE_LIMITED => __(
                'Dependency-Track asked to slow down: the reading will resume later.',
                'grcmanager'
            ),
            Client::ERROR_UNREACHABLE  => __(
                'Dependency-Track could not be reached: check the address, the proxy of GLPI and the '
                    . 'certificate.',
                'grcmanager'
            ),
            Client::ERROR_INTERNAL     => __(
                'The address is on an internal network: allow internal addresses in the General tab of the '
                    . 'plugin settings.',
                'grcmanager'
            ),
            Client::ERROR_INVALID      => __('The answer of Dependency-Track could not be read.', 'grcmanager'),
            Client::ERROR_STATUS       => __('Dependency-Track answered with an unexpected error.', 'grcmanager'),
            Client::ERROR_UNAVAILABLE  => __(
                'Dependency-Track is temporarily unavailable: try again later.',
                'grcmanager'
            ),
        ];
    }

    /**
     * Libellés et couleurs communs aux gabarits.
     *
     * @return array<string, array<string, string>>
     */
    public static function labels(): array
    {
        return [
            'analysis'        => [
                'NOT_SET'        => __('Not analysed', 'grcmanager'),
                'IN_TRIAGE'      => __('In triage', 'grcmanager'),
                'EXPLOITABLE'    => __('Exploitable', 'grcmanager'),
                'FALSE_POSITIVE' => __('False positive', 'grcmanager'),
                'NOT_AFFECTED'   => __('Not affected', 'grcmanager'),
                'RESOLVED'       => __('Resolved', 'grcmanager'),
            ],
            'analysis_colors' => [
                'NOT_SET' => 'secondary', 'IN_TRIAGE' => 'warning', 'EXPLOITABLE' => 'danger',
                'FALSE_POSITIVE' => 'success', 'NOT_AFFECTED' => 'success', 'RESOLVED' => 'success',
            ],
            'analysis_icons'  => [
                'NOT_SET' => 'ti-help-hexagon', 'IN_TRIAGE' => 'ti-search', 'EXPLOITABLE' => 'ti-alert-octagon',
                'FALSE_POSITIVE' => 'ti-circle-x', 'NOT_AFFECTED' => 'ti-shield-check', 'RESOLVED' => 'ti-circle-check',
            ],
            'severity'        => [
                'CRITICAL' => __('Critical', 'grcmanager'), 'HIGH' => __('High', 'grcmanager'),
                'MEDIUM' => __('Medium', 'grcmanager'), 'LOW' => __('Low', 'grcmanager'),
                'INFO' => __('Information', 'grcmanager'), 'UNASSIGNED' => __('Not rated', 'grcmanager'),
            ],
            'severity_colors' => [
                'CRITICAL' => 'red', 'HIGH' => 'orange', 'MEDIUM' => 'yellow', 'LOW' => 'azure',
                'INFO' => 'secondary', 'UNASSIGNED' => 'secondary',
            ],
            'rule_state'      => [
                'FAIL' => __('Blocking', 'grcmanager'), 'WARN' => __('Warning', 'grcmanager'),
                'INFO' => __('Information', 'grcmanager'),
            ],
            'rule_colors'     => ['FAIL' => 'danger', 'WARN' => 'warning', 'INFO' => 'azure'],
            'rule_type'       => [
                'SECURITY' => __('Security', 'grcmanager'), 'LICENSE' => __('License', 'grcmanager'),
                'OPERATIONAL' => __('Operational', 'grcmanager'),
            ],
        ];
    }

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }
}
