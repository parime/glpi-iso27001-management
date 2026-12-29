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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\ServiceAgreementTables;
use GlpiPlugin\Grcmanager\ServiceAgreement;
use GlpiPlugin\Grcmanager\ServiceReport;
use GlpiPlugin\Grcmanager\ServiceReview;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use Session;

/**
 * Issue #1901 : preuves ISO/IEC 20000-1 tirées des accords de service, dans les entités de la session :
 * accords en vigueur (8.3.3), revues closes (8.3.2) et rapports émis (9.4). Lecture seule, avec le droit
 * de la rubrique ; sans ce droit, « accès non autorisé » (Iso20000GlpiEvidence).
 */
final class ServiceAgreementEvidence
{
    /** @return array<string, mixed> accords en vigueur, et ceux qui citent au moins un SLA */
    public static function agreements(): array
    {
        $active = ['status' => Rules::STATUS_ACTIVE];
        $withSla = $active + ['id' => new \Glpi\DBAL\QuerySubQuery([
            'SELECT' => ServiceAgreement::FK,
            'FROM'   => ServiceAgreementTables::ITEMS,
            'WHERE'  => ['itemtype' => \SLA::class],
        ])];

        return self::indicator(
            __('Service agreements with customers', 'grcmanager'),
            ServiceAgreement::class,
            [
                __('Service agreements in force', 'grcmanager')                   => $active,
                __('Agreements in force with at least one SLA', 'grcmanager') => $withSla,
            ]
        );
    }

    /** @return array<string, mixed> revues closes tenues sur la période, et prochaines revues en retard */
    public static function reviews(string $since): array
    {
        $indicator = self::indicator(__('Service reviews with customers', 'grcmanager'), ServiceReview::class, [
            __('Service reviews closed over the period', 'grcmanager') => [
                'status' => Rules::REVIEW_CLOSED, 'review_date' => ['>=', substr($since, 0, 10)],
            ],
        ]);

        return self::withLate($indicator, __('Agreements whose review is overdue', 'grcmanager'), 'next_review_date');
    }

    /** @return array<string, mixed> rapports émis sur la période, et rapports en retard */
    public static function reports(string $since): array
    {
        $indicator = self::indicator(__('Service reporting', 'grcmanager'), ServiceReport::class, [
            __('Service reports issued over the period', 'grcmanager') => [
                'status' => Rules::REPORT_ISSUED, 'date_issued' => ['>=', $since],
            ],
        ]);

        return self::withLate($indicator, __('Agreements whose report is overdue', 'grcmanager'), 'next_report_date');
    }

    /**
     * @param class-string<ServiceAgreement|ServiceReport|ServiceReview> $class
     * @param array<string, array<string, mixed>> $counts libellé => critères
     * @return array<string, mixed>
     */
    private static function indicator(string $title, string $class, array $counts): array
    {
        if (!$class::canView()) {
            return ['title' => $title, 'allowed' => false];
        }
        $lines = [];
        foreach ($counts as $label => $where) {
            $lines[] = self::line($label, EntityPerimeter::count($class::getTable(), $where));
        }

        return [
            'title' => $title,
            'lines' => $lines,
            'links' => [[
                'label' => $class::getTypeName(Session::getPluralNumber()),
                'url'   => $class::getSearchURL() . '?reset=reset',
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $indicator
     * @return array<string, mixed>
     */
    private static function withLate(array $indicator, string $label, string $dateField): array
    {
        if (isset($indicator['lines'])) {
            $late = EntityPerimeter::count(ServiceAgreement::getTable(), [
                'status' => Rules::STATUS_ACTIVE, $dateField => ['<', date('Y-m-d')],
            ]);
            $indicator['lines'][] = self::line($label, $late, $late > 0 ? 'warning' : '');
        }

        return $indicator;
    }

    /** @return array{label: string, value: string, level: string} */
    private static function line(string $label, int $value, string $level = ''): array
    {
        return ['label' => $label, 'value' => (string) $value, 'level' => $level];
    }
}
