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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use CronTask;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\Services\Clause\IsmsClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Dashboard\PilotageCards;
use GlpiPlugin\Grcmanager\Services\Maturity\MaturityScore;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * Issue #166 : score de maturité cyber (page, carte du tableau de bord et historique mensuel
 * pour la revue de direction). Le détail du calcul est toujours affiché : aucune boîte noire.
 */
class Maturity extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::PILOTAGE;

    public const SNAPSHOTS_TABLE = 'glpi_plugin_grcmanager_maturitysnapshots';

    public static function getTypeName($nb = 0)
    {
        return __('Maturity score', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-gauge';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/maturity.php';
    }

    public static function canView(): bool
    {
        return Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function getMenuContent()
    {
        // Pas d'entrée de menu vers une page qui refuserait l'accès.
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getComponentLabels(): array
    {
        return [
            'soa'      => \GlpiPlugin\Grcmanager\IsmsWording::maturityControls(),
            'isms'     => \GlpiPlugin\Grcmanager\IsmsWording::maturityRequirements(),
            'evidence' => __('Evidence still valid', 'grcmanager'),
            'audit'    => __('Internal audit completed in the last 12 months', 'grcmanager'),
            'training' => __('Training completed', 'grcmanager'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function getLevelLabels(): array
    {
        return [
            1 => __('Initial', 'grcmanager'),
            2 => __('Repeatable', 'grcmanager'),
            3 => __('Defined', 'grcmanager'),
            4 => __('Managed', 'grcmanager'),
            5 => __('Optimised', 'grcmanager'),
        ];
    }

    /**
     * Mesures applicables de la SoA, par thème puis par état de mise en œuvre.
     *
     * @return array<string, array<string, int>>
     */
    private static function soaByTheme(): array
    {
        global $DB;

        $byTheme = [];
        foreach (
            $DB->request([
                'SELECT'  => ['theme', 'implementation_status', 'COUNT' => '* AS c'],
                'FROM'    => Control::getTable(),
                // Issue #536 : mesures de la SoA suivie par l'entité active.
                'WHERE'   => ['applicability' => ['yes', 'partial']] + EntityPerimeter::controlCriteria(),
                'GROUPBY' => ['theme', 'implementation_status'],
            ]) as $row
        ) {
            $byTheme[(string) $row['theme']][(string) $row['implementation_status']] = (int) $row['c'];
        }

        return $byTheme;
    }

    /**
     * Composantes et pénalités calculées à partir des données du plugin.
     *
     * @return array{components: array<string, ?float>, penalties: array{capa_overdue: int, incidents_open: int},
     *     themes: array<string, ?float>, facts: array<string, int>}
     */
    public static function collect(): array
    {
        global $DB;

        $today = date('Y-m-d');
        // Issue #1559 : chaque composante suit le droit de sa rubrique et les entités de la session ;
        // une composante que la personne ne lit pas est écartée (son poids est réparti sur les autres)
        // et une pénalité qu'elle ne lit pas compte pour zéro. Hors session (tâche planifiée), tout.
        $soaReadable = self::readable((bool) Control::canView());
        $byTheme = $soaReadable ? self::soaByTheme() : [];
        $soa = [];
        $themes = [];
        foreach ($byTheme as $theme => $statuses) {
            $themes[$theme] = MaturityScore::implementationRate($statuses);
            foreach ($statuses as $status => $count) {
                $soa[$status] = ($soa[$status] ?? 0) + $count;
            }
        }

        $isms = [];
        foreach (
            $DB->request([
                'SELECT'  => ['status', 'COUNT' => '* AS c'],
                'FROM'    => IsmsRequirement::getTable(),
                'GROUPBY' => 'status',
            ]) as $row
        ) {
            $key = match ((string) $row['status']) {
                IsmsClauseCatalog::STATUS_COMPLIANT   => 'implemented',
                IsmsClauseCatalog::STATUS_IN_PROGRESS => 'in_progress',
                default                               => 'not_started',
            };
            $isms[$key] = ($isms[$key] ?? 0) + (int) $row['c'];
        }

        $evidenceReadable = self::readable((bool) Evidence::canView());
        $evidenceTable = Evidence::getTable();
        $evidenceTotal = $evidenceReadable
            ? countElementsInTable($evidenceTable, EntityPerimeter::criteria($evidenceTable)) : 0;
        $evidenceValid = $evidenceReadable ? countElementsInTable($evidenceTable, array_merge([
            'OR' => [
                ['valid_until' => null],
                ['valid_until' => ['>=', $today]],
            ],
        ], EntityPerimeter::criteria($evidenceTable))) : 0;
        // Issues #536 et #1598 : audits et non-conformités des entités et des normes de la session.
        $auditReadable = self::readable((bool) Audit::canView());
        $recentAudits = $auditReadable ? countElementsInTable(Audit::getTable(), array_merge([
            'status'      => 'completed',
            'actual_date' => ['>=', date('Y-m-d', strtotime('-12 months'))],
        ], ItemStandard::perimeter(Audit::class, Audit::getTable()))) : 0;
        $trainingReadable = self::readable((bool) Training::canView());
        // Participations aux formations des entités de la session.
        $trainings = ['plugin_grcmanager_trainings_id' => new QuerySubQuery([
            'SELECT' => 'id',
            'FROM'   => Training::getTable(),
            'WHERE'  => EntityPerimeter::criteria(Training::getTable()),
        ])];
        $trainingEligible = $trainingReadable ? countElementsInTable('glpi_plugin_grcmanager_trainings_users', [
            'completion_status' => ['<>', 'exempted'],
        ] + $trainings) : 0;
        $trainingDone = $trainingReadable ? countElementsInTable('glpi_plugin_grcmanager_trainings_users', [
            'completion_status' => 'completed',
        ] + $trainings) : 0;
        $capaOverdue = self::readable((bool) Nonconformity::canView())
            ? countElementsInTable(Nonconformity::getTable(), array_merge([
                'NOT'      => ['status' => Nonconformity::CLOSED_STATUSES],
                'due_date' => ['<', $today],
            ], ItemStandard::perimeter(Nonconformity::class, Nonconformity::getTable())))
            : 0;
        // Incidents : lecture de tous les incidents (pas seulement les siens) et entités de la session.
        $incidentTable = PluginGrcmanagerSecurityIncident::getTable();
        $allIncidents = (bool) Session::haveRight(
            PluginGrcmanagerSecurityIncident::$rightname,
            PluginGrcmanagerSecurityIncident::READALL
        );
        $incidentsOpen = self::readable($allIncidents) ? countElementsInTable($incidentTable, array_merge([
            'is_deleted'  => 0,
            'is_exercise' => 0,
            'NOT'         => ['status' => array_merge(
                PluginGrcmanagerSecurityIncident::getSolvedStatusArray(),
                PluginGrcmanagerSecurityIncident::getClosedStatusArray()
            )],
        ], EntityPerimeter::criteria($incidentTable))) : 0;

        return [
            'components' => [
                'soa'      => $soaReadable ? MaturityScore::implementationRate($soa) : null,
                // Issue #403 : sans ISO 27001, composante écartée (son poids est réparti sur les autres).
                'isms'     => FrameworkConfig::isEnabled(FrameworkSelection::ISO27001)
                    ? MaturityScore::implementationRate($isms)
                    : null,
                'evidence' => $evidenceReadable ? MaturityScore::rate($evidenceValid, $evidenceTotal) : null,
                // L'audit interne est une exigence (9.2) : son absence compte pour zéro.
                'audit'    => $auditReadable ? ($recentAudits > 0 ? 100.0 : 0.0) : null,
                'training' => $trainingReadable ? MaturityScore::rate($trainingDone, $trainingEligible) : null,
            ],
            'penalties'  => ['capa_overdue' => $capaOverdue, 'incidents_open' => $incidentsOpen],
            'themes'     => $themes,
            'facts'      => [
                'soa_applicable'  => array_sum($soa),
                'isms_total'      => array_sum($isms),
                'evidence_total'  => $evidenceTotal,
                'evidence_valid'  => $evidenceValid,
                'audits_recent'   => $recentAudits,
                'training_total'  => $trainingEligible,
                'training_done'   => $trainingDone,
            ],
        ];
    }

    /**
     * Issue #1559 : une donnée d'une rubrique n'entre dans le calcul que si la personne connectée la
     * lit ; hors session (tâche planifiée), tout est compté.
     */
    private static function readable(bool $right): bool
    {
        return !EntityPerimeter::hasSession() || $right;
    }

    /**
     * @return array{score: int, level: int, base: float, penalty: int,
     *     components: array<string, array{value: ?float, weight: int, effective_weight: float}>,
     *     penalties: array{capa_overdue: int, incidents_open: int}, themes: array<string, ?float>,
     *     facts: array<string, int>}
     */
    public static function current(): array
    {
        $data = self::collect();

        return MaturityScore::compute($data['components'], $data['penalties']) + $data;
    }

    /**
     * Enregistre (ou remplace) le score du mois en cours.
     */
    public static function snapshot(): int
    {
        global $DB;

        $current = self::current();
        $month = date('Y-m');
        $fields = [
            'score'      => $current['score'],
            'level'      => $current['level'],
            'details'    => json_encode($current['components']),
            // Issue #143 : tendance mensuelle des risques et non-conformités ouverts.
            'indicators' => json_encode(PilotageCards::currentIndicators()),
            'date_mod'   => date('Y-m-d H:i:s'),
        ];
        if ($DB->request(['FROM' => self::SNAPSHOTS_TABLE, 'WHERE' => ['month' => $month]])->count() > 0) {
            $DB->update(self::SNAPSHOTS_TABLE, $fields, ['month' => $month]);
        } else {
            $DB->insert(self::SNAPSHOTS_TABLE, ['month' => $month] + $fields);
        }

        return $current['score'];
    }

    /**
     * Les 12 derniers mois enregistrés, du plus ancien au plus récent.
     *
     * @return list<array{month: string, score: int}>
     */
    public static function history(): array
    {
        global $DB;

        $rows = [];
        foreach ($DB->request(['FROM' => self::SNAPSHOTS_TABLE, 'ORDER' => 'month DESC', 'LIMIT' => 12]) as $row) {
            $rows[] = ['month' => (string) $row['month'], 'score' => (int) $row['score']];
        }

        return array_reverse($rows);
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === 'maturitysnapshot'
            ? ['description' => __('Maturity score: records the score of the month', 'grcmanager')]
            : [];
    }

    public static function cronMaturitysnapshot(CronTask $task): int
    {
        $task->addVolume(1);
        $task->log(sprintf(__('Maturity score: %d', 'grcmanager'), self::snapshot()));

        return 1;
    }
}
