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

namespace GlpiPlugin\Grcmanager\Services\Itsm;

use GlpiPlugin\Grcmanager\CrisisExercise;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\OfficialContact;
use GlpiPlugin\Grcmanager\Playbook;
use GlpiPlugin\Grcmanager\SecurityIncidentAction;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecurityIncidentCardProvider;
use GlpiPlugin\Grcmanager\Services\Incident\IncidentProcessMetrics;
use GlpiPlugin\Grcmanager\Services\Incident\Iso27035Catalog;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use Html;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * Issue #1877 : preuves du processus ISO/IEC 27035 calculées sur ce que le plugin enregistre déjà :
 * registre des incidents, journal des actions, non-conformités, exercices de crise, procédures et
 * contacts officiels, dans les entités de la session.
 *
 * Lecture seule : aucun état du registre ISO/IEC 27035 n'est modifié. Un indicateur que le profil ne
 * peut pas lire n'est pas calculé. Les mesures sur les incidents exigent « Voir tout » : une moyenne
 * sur ses seuls incidents tromperait le lecteur. Exercices de crise et corbeille exclus des incidents
 * (SecurityIncidentCardProvider::scope()).
 */
final class Iso27035IncidentEvidence
{
    /** Indicateurs, dans l'ordre d'affichage (cités par resources/iso27035.json). */
    public const INDICATORS = [
        'reporting', 'qualification', 'response', 'notifications', 'action_log', 'lessons', 'improvements',
        'exercises', 'playbooks', 'contacts',
    ];

    /** Option de recherche « Date d'ouverture » des objets ITIL. */
    private const OPT_DATE = 15;

    private const FOREIGN_KEY = 'plugin_grcmanager_securityincidents_id';

    /** Module des incidents actif et droit de lire tous les incidents. */
    public static function canReadIncidents(): bool
    {
        return SecurityIncidentModuleConfig::load()['securityincident_enabled']
            && (bool) PluginGrcmanagerSecurityIncident::canView()
            && (bool) Session::haveRight(
                PluginGrcmanagerSecurityIncident::RIGHTNAME,
                PluginGrcmanagerSecurityIncident::READALL
            );
    }

    /**
     * Indicateurs de la période (en mois, voir Iso20000EvidenceRules::PERIODS).
     *
     * @return list<array{key: string, title: string, references: list<string>, allowed: bool, periodic: bool,
     *     lines: list<array{label: string, value: string, level: string}>, url: string, note: string}>
     */
    public static function compute(int $months): array
    {
        $since = Iso20000EvidenceRules::periodStart($months, time());
        $rows = self::canReadIncidents() ? self::incidentRows($since, $months) : [];
        $rows += self::exercises($since) + self::playbooks() + self::contacts();
        $titles = self::titles();
        $indicators = [];
        foreach (self::INDICATORS as $key) {
            $indicators[] = ($rows[$key] ?? []) + [
                'key'        => $key,
                'title'      => $titles[$key],
                'references' => array_map(
                    Iso27035Catalog::reference(...),
                    Iso27035Catalog::codesCiting('evidence', $key)
                ),
                'allowed'    => isset($rows[$key]),
                'periodic'   => !in_array($key, ['playbooks', 'contacts'], true),
                'lines'      => [],
                'url'        => '',
                'note'       => '',
            ];
        }

        return $indicators;
    }

    /** @return array<string, string> */
    private static function titles(): array
    {
        return [
            'reporting'     => __('Reporting', 'grcmanager'),
            'qualification' => __('Taking charge', 'grcmanager'),
            'response'      => __('Containment', 'grcmanager'),
            'notifications' => __('Mandatory notifications', 'grcmanager'),
            'action_log'    => __('Action log', 'grcmanager'),
            'lessons'       => __('Lessons learned', 'grcmanager'),
            'improvements'  => __('Corrective actions', 'grcmanager'),
            'exercises'     => __('Crisis exercises', 'grcmanager'),
            'playbooks'     => Playbook::getTypeName(Session::getPluralNumber()),
            'contacts'      => OfficialContact::getTypeName(Session::getPluralNumber()),
        ];
    }

    /**
     * Indicateurs tirés des incidents ouverts depuis $since.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function incidentRows(string $since, int $months): array
    {
        global $DB;

        $table = PluginGrcmanagerSecurityIncident::getTable();
        $incidents = iterator_to_array(
            $DB->request(SecurityIncidentCardProvider::scope([], [["$table.date" => ['>=', $since]]])),
            false
        );
        $closedStatuses = array_map('intval', PluginGrcmanagerSecurityIncident::getClosedStatusArray());
        $metrics = IncidentProcessMetrics::compute($incidents, $closedStatuses);
        $notified = IncidentProcessMetrics::notifications(
            PluginGrcmanagerSecurityIncident::regulatoryFieldsList($incidents)
        );
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $incidents);
        $closed = array_map(
            static fn (array $row): int => (int) $row['id'],
            array_filter(
                $incidents,
                static fn (array $row): bool => in_array((int) $row['status'], $closedStatuses, true)
            )
        );
        $url = SecurityIncidentCardProvider::searchUrl([[
            'field' => self::OPT_DATE, 'searchtype' => 'morethan',
            'value' => Iso20000EvidenceRules::relativeDate($months),
        ]]);

        $rows = [
            'reporting'     => ['lines' => [
                self::line(__('Incidents opened over the period', 'grcmanager'), (string) $metrics['total']),
                self::rate(__('With the origin of the report', 'grcmanager'), $metrics['sourced'], $metrics['total']),
            ]],
            'qualification' => ['lines' => [
                self::rate(
                    __('With an acknowledgement date', 'grcmanager'),
                    $metrics['acknowledged'],
                    $metrics['total']
                ),
                self::hours(__('Average time before acknowledgement', 'grcmanager'), $metrics['acknowledge_hours']),
            ]],
            'response'      => ['lines' => [
                self::rate(__('With a containment date', 'grcmanager'), $metrics['contained'], $metrics['total']),
                self::hours(__('Average time before containment', 'grcmanager'), $metrics['contain_hours']),
            ]],
            'notifications' => [
                'lines' => [self::rate(
                    __('Made on time (NIS2, GDPR, DORA, CRA)', 'grcmanager'),
                    $notified['met'],
                    $notified['due']
                )],
                'note'  => $notified['due'] === 0
                    ? __('No notification was due over the period.', 'grcmanager') : '',
            ],
            'action_log'    => ['lines' => [self::rate(
                __('Incidents with at least one recorded action', 'grcmanager'),
                self::linkedIncidents(SecurityIncidentAction::getTable(), $ids),
                $metrics['total']
            )]],
            'lessons'       => ['lines' => [
                self::rate(
                    __('Closed incidents with lessons learned', 'grcmanager'),
                    $metrics['lessons'],
                    $metrics['closed']
                ),
                self::rate(
                    __('Closed incidents with a root cause', 'grcmanager'),
                    $metrics['causes'],
                    $metrics['closed']
                ),
            ]],
        ];
        if ((bool) Nonconformity::canView()) {
            // Sans niveau de couleur : un incident clos n'appelle pas toujours une action corrective.
            $rows['improvements'] = ['lines' => [self::line(
                __('Closed incidents that led to a nonconformity', 'grcmanager'),
                self::linkedIncidents(Nonconformity::getTable(), $closed) . ' / ' . $metrics['closed']
            )]];
        }

        return array_map(static fn (array $row): array => $row + ['url' => $url], $rows);
    }

    /**
     * Nombre d'incidents de $ids cités par la table $table.
     *
     * @param array<int> $ids
     */
    private static function linkedIncidents(string $table, array $ids): int
    {
        global $DB;

        if ($ids === []) {
            return 0;
        }
        $row = $DB->request([
            'SELECT' => ['COUNT DISTINCT' => self::FOREIGN_KEY . ' AS cpt'],
            'FROM'   => $table,
            'WHERE'  => [self::FOREIGN_KEY => array_values($ids)],
        ])->current();

        return (int) ($row['cpt'] ?? 0);
    }

    /**
     * Exercices de crise lancés depuis $since, et date du dernier.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function exercises(string $since): array
    {
        global $DB;

        if (!self::canReadIncidents()) {
            return [];
        }
        $table = CrisisExercise::getTable();
        $incidents = PluginGrcmanagerSecurityIncident::getTable();
        $count = 0;
        $last = '';
        foreach (
            $DB->request([
                'SELECT'     => ["$table.started_at"],
                'FROM'       => $table,
                'INNER JOIN' => [$incidents => ['ON' => [$table => self::FOREIGN_KEY, $incidents => 'id']]],
                'WHERE'      => [
                    "$incidents.is_exercise" => 1, "$incidents.is_deleted" => 0,
                    'NOT' => ["$table.started_at" => null],
                ] + getEntitiesRestrictCriteria($table),
            ]) as $row
        ) {
            $started = (string) $row['started_at'];
            $count += $started >= $since ? 1 : 0;
            $last = max($last, $started);
        }

        return ['exercises' => [
            'lines' => [
                self::line(__('Exercises started over the period', 'grcmanager'), (string) $count),
                self::line(__('Last exercise', 'grcmanager'), $last === '' ? '-' : (string) Html::convDate($last)),
            ],
            'url'   => CrisisExercise::getSearchURL(),
        ]];
    }

    /**
     * Procédures actives et types d'incidents qui en ont une (« Autre » mis à part).
     *
     * @return array<string, array<string, mixed>>
     */
    private static function playbooks(): array
    {
        if (!(bool) Playbook::canView()) {
            return [];
        }
        $active = (new Playbook())->find(['is_active' => 1]);
        $categories = array_diff_key(PluginGrcmanagerSecurityIncident::getCategories(), ['other' => true]);
        $covered = array_intersect_key($categories, array_flip(array_column($active, 'category')));

        return ['playbooks' => [
            'lines' => [
                self::line(__('Active playbooks', 'grcmanager'), (string) count($active)),
                self::rate(
                    __('Incident types with a playbook', 'grcmanager'),
                    count($covered),
                    count($categories)
                ),
            ],
            'url'   => Playbook::getSearchURL(),
        ]];
    }

    /** @return array<string, array<string, mixed>> */
    private static function contacts(): array
    {
        if (!OfficialContact::canView()) {
            return [];
        }

        return ['contacts' => [
            'lines' => [self::line(
                __('Contacts recorded', 'grcmanager'),
                (string) count(OfficialContact::visibleContacts())
            )],
            'url'   => OfficialContact::getRegisterURL(),
        ]];
    }

    /** @return array{label: string, value: string, level: string} */
    private static function line(string $label, string $value, string $level = ''): array
    {
        return ['label' => $label, 'value' => $value, 'level' => $level];
    }

    /** @return array{label: string, value: string, level: string} */
    private static function hours(string $label, ?float $hours): array
    {
        return self::line(
            $label,
            $hours === null
                ? __('Not measurable', 'grcmanager')
                : sprintf(__('%s h', 'grcmanager'), Html::formatNumber($hours, false, 1))
        );
    }

    /** @return array{label: string, value: string, level: string} */
    private static function rate(string $label, int $part, int $total): array
    {
        $rate = Iso20000EvidenceRules::rate($part, $total);

        return self::line(
            $label,
            $rate === null
                ? __('Not measurable', 'grcmanager')
                : sprintf('%d %% (%d / %d)', $rate, $part, $total),
            Iso20000EvidenceRules::level($rate)
        );
    }
}
