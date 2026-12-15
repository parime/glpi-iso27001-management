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

namespace GlpiPlugin\Grcmanager\Services\Audit;

use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;
use GlpiPlugin\Grcmanager\StandardReportFilter;
use Html;

/**
 * Rapport PDF « Programme d'audit interne et CAPA » (front/audit.report.php) : données du rapport,
 * selon les droits de la personne connectée.
 *
 * Issue #1553 : les audits suivent le droit de la rubrique des audits (vérifié par la page) ; les
 * non-conformités, les actions correctives et leurs compteurs relèvent de la rubrique
 * « Non-conformités et amélioration » et ne sont repris qu'avec son droit de lecture. Sans ce droit,
 * la section est absente du rapport. Entités de la session dans tous les cas.
 *
 * Issue #1505 (lot 3) : rapport d'une norme choisie (StandardReportFilter) : audits et constats de
 * cette norme et sans rattachement ; sans choix, rapport inchangé.
 */
final class ProgrammeReport
{
    /**
     * Variables du gabarit @grcmanager/pdf/audit_report.html.twig.
     *
     * @return array<string, mixed>
     */
    public static function data(string $standard = ''): array
    {
        return StandardReportFilter::within($standard, static fn (): array => [
            'standard_label' => StandardReportFilter::label($standard),
        ] + self::build());
    }

    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $auditStatuses = Audit::getStatuses();
        $audits = self::audits($auditStatuses);
        $byStatus = DashboardCardService::auditsByStatus();
        foreach ($byStatus['data'] as &$entry) {
            $entry['label'] = $auditStatuses[$entry['label']] ?? $entry['label'];
        }
        unset($entry);

        $data = [
            'audits'       => $audits,
            'by_status'    => $byStatus,
            'total_audits' => count($audits),
            'show_capa'    => false,
            'findings'     => [],
        ];
        if (!(bool) Nonconformity::canView()) {
            return $data;
        }

        return [
            'show_capa'            => true,
            'findings'             => self::findings(),
            'open_nonconformities' => DashboardCardService::openNonconformitiesCount(),
            'overdue_capa'         => DashboardCardService::overdueCapaCount(),
        ] + $data;
    }

    /**
     * Audits des entités de la session (issue #536).
     *
     * @param array<string, string> $statuses
     * @return list<array<string, string>>
     */
    private static function audits(array $statuses): array
    {
        global $DB;

        $audits = [];
        foreach (
            $DB->request([
                'FROM'  => Audit::getTable(),
                // Issue #1592 : audits des entités et des normes de la session.
                'WHERE' => ItemStandard::perimeter(Audit::class, Audit::getTable()),
                'ORDER' => 'planned_date ASC',
            ]) as $row
        ) {
            $audits[] = [
                'title'        => (string) $row['title'],
                'auditor'      => $row['users_id'] ? (string) getUserName((int) $row['users_id']) : '',
                'status'       => (string) ($statuses[$row['status']] ?? $row['status']),
                'planned_date' => $row['planned_date'] ? (string) Html::convDate($row['planned_date']) : '',
                'actual_date'  => $row['actual_date'] ? (string) Html::convDate($row['actual_date']) : '',
            ];
        }

        return $audits;
    }

    /**
     * Non-conformités, observations et actions correctives des entités de la session (issue #536).
     *
     * @return list<array<string, string>>
     */
    private static function findings(): array
    {
        global $DB;

        $types = Nonconformity::getFindingTypes();
        $severities = Nonconformity::getSeverities();
        $statuses = Nonconformity::getStatuses();
        $findings = [];
        foreach (
            $DB->request([
                'FROM'  => Nonconformity::getTable(),
                // Issue #1592 : constats des entités et des normes de la session.
                'WHERE' => ItemStandard::perimeter(Nonconformity::class, Nonconformity::getTable()),
                'ORDER' => 'due_date ASC',
            ]) as $row
        ) {
            $findings[] = [
                'title'        => (string) $row['title'],
                'finding_type' => (string) ($types[$row['finding_type']] ?? $row['finding_type']),
                'severity'     => (string) ($severities[$row['severity']] ?? $row['severity']),
                'status'       => (string) ($statuses[$row['status']] ?? $row['status']),
                'responsible'  => $row['users_id'] ? (string) getUserName((int) $row['users_id']) : '',
                'due_date'     => $row['due_date'] ? (string) Html::convDate($row['due_date']) : '',
            ];
        }

        return $findings;
    }
}
