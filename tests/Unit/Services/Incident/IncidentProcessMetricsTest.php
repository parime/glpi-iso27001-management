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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Incident\IncidentProcessMetrics;
use PHPUnit\Framework\TestCase;

/** Issue #1877 : mesures du processus de gestion des incidents. Données fictives. */
final class IncidentProcessMetricsTest extends TestCase
{
    private const CLOSED = 6;

    public function testCountsAndAverages(): void
    {
        $metrics = IncidentProcessMetrics::compute([
            [
                'status' => self::CLOSED, 'date' => '2026-10-01 08:00:00', 'source' => 'user',
                'acknowledged_at' => '2026-10-01 09:00:00', 'contained_at' => '2026-10-01 12:00:00',
                'lessons_learned' => '<p>Former les équipes</p>', 'root_cause' => 'Mot de passe faible',
            ],
            [
                // Texte riche vide et origine blanche : non renseignés. Prise en compte avant la
                // détection : comptée, mais écartée de la moyenne.
                'status' => self::CLOSED, 'date' => '2026-10-02 08:00:00', 'source' => ' ',
                'acknowledged_at' => '2026-10-02 07:00:00', 'lessons_learned' => '<p>&nbsp;</p>',
            ],
            [
                'status' => 2, 'date' => '2026-10-03 08:00:00', 'acknowledged_at' => '2026-10-03 11:00:00',
                'lessons_learned' => 'Pas encore clos',
            ],
        ], [self::CLOSED]);

        self::assertSame([
            'total' => 3, 'sourced' => 1, 'acknowledged' => 3, 'acknowledge_hours' => 2.0,
            'contained' => 1, 'contain_hours' => 4.0, 'closed' => 2, 'lessons' => 1, 'causes' => 1,
        ], $metrics);
    }

    public function testNoIncidentGivesNoAverage(): void
    {
        $metrics = IncidentProcessMetrics::compute([], [self::CLOSED]);
        self::assertSame(0, $metrics['total']);
        self::assertNull($metrics['acknowledge_hours']);
        self::assertNull($metrics['contain_hours']);
        self::assertSame(['due' => 0, 'met' => 0], IncidentProcessMetrics::notifications([]));
    }

    public function testNotificationsOnTimeLateAndMissing(): void
    {
        $now = (int) strtotime('2026-10-02 12:00:00');
        $base = ['date' => '2026-10-01 08:00:00', 'personal_data_breach' => 1];
        // Notification RGPD : 72 heures. Encore dans les temps et pas faite : pas comptée.
        self::assertSame(['due' => 0, 'met' => 0], IncidentProcessMetrics::notifications([$base], $now));
        $onTime = $base + ['gdpr_notification_at' => '2026-10-02 08:00:00'];
        self::assertSame(['due' => 1, 'met' => 1], IncidentProcessMetrics::notifications([$onTime], $now));

        $later = (int) strtotime('2026-10-20 12:00:00');
        $late = $base + ['gdpr_notification_at' => '2026-10-10 08:00:00'];
        self::assertSame(
            ['due' => 3, 'met' => 1],
            IncidentProcessMetrics::notifications([$onTime, $late, $base], $later)
        );
    }
}
