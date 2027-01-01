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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use CronTask;
use CronTaskLog;
use Document;
use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\TaskQuota;
use GlpiPlugin\Grcmanager\Waiver;
use PluginGrcmanagerSecurityIncident;
use Supplier;
use Ticket;

/**
 * Issue #2042 : plafond d'un passage des rappels (la suite au passage suivant, sans oubli ni doublon), et tâches
 * quotidiennes dont le nombre de requêtes ne dépend plus du nombre de fiches.
 */
final class TaskQuotaTest extends GrcmanagerIntegrationTestCase
{
    private const TODAY = '2026-06-15';

    /** @param array<string, mixed> $row */
    private static function insert(string $table, array $row): int
    {
        global $DB;

        $DB->insert($table, $row);

        return (int) $DB->insertId();
    }

    private static function clear(string $table): void
    {
        global $DB;

        $DB->delete($table, [new QueryExpression('1')]);
    }

    private static function queries(callable $run): int
    {
        global $DB;

        $counter = static fn (): int
            => (int) $DB->doQuery("SHOW SESSION STATUS LIKE 'Questions'")->fetch_assoc()['Value'];
        $before = $counter();
        $run();

        return $counter() - $before - 1;
    }

    /** @return array<int, mixed> valeur de la colonne, par fiche */
    private static function column(string $table, string $field, array $ids): array
    {
        global $DB;

        $values = [];
        foreach ($DB->request(['FROM' => $table, 'WHERE' => ['id' => $ids], 'ORDER' => 'id']) as $row) {
            $values[(int) $row['id']] = $row[$field];
        }

        return $values;
    }

    private function evidence(int $policyId, string $validUntil): int
    {
        $document = self::insert(Document::getTable(), ['name' => "PHPU preuve $validUntil", 'entities_id' => 0]);

        return self::insert(Evidence::getTable(), [
            'documents_id' => $document, 'itemtype' => Policy::class, 'items_id' => $policyId,
            'valid_until' => $validUntil, 'entities_id' => 0,
        ]);
    }

    // ------------------------------------------------------------------ Plafond.

    public function testTheTaskLogSaysWhatIsLeft(): void
    {
        $task = new CronTask();
        $this->assertTrue($task->getFromDBByCrit(['itemtype' => Evidence::class, 'name' => 'evidencereminder']));
        $this->assertTrue($task->start());
        $logs = static fn (): int => countElementsInTable(CronTaskLog::getTable(), [
            'crontasks_id' => $task->getID(), 'content' => ['LIKE', '%7%'], 'state' => CronTaskLog::STATE_RUN,
        ]);
        $before = $logs();

        $quota = new TaskQuota(1);
        $this->assertSame(0, $quota->finish($task, 0));
        $this->assertTrue($quota->take());
        $this->assertSame(1, $quota->finish($task, 1));
        $this->assertSame($before, $logs(), 'Rien à dire tant que tout est fait.');
        for ($i = 0; $i < 7; $i++) {
            $this->assertFalse($quota->take());
        }
        $this->assertTrue($quota->take(true), 'Dernier jour : jamais remis.');
        $this->assertSame(7, $quota->postponed());
        $this->assertSame(-1, $quota->finish($task, 1), 'Traitement partiel.');
        $this->assertSame($before + 1, $logs());
        $task->end(1);
    }

    public function testEvidenceRemindersGoOnAtTheNextRunWithoutLossOrDuplicate(): void
    {
        self::clear(Evidence::getTable());
        $policy = self::insert(Policy::getTable(), ['title' => 'PHPU politique']);
        $expired = [
            $this->evidence($policy, '2026-06-10'), $this->evidence($policy, '2026-05-01'),
            $this->evidence($policy, '2026-06-01'),
        ];
        $soon = [$this->evidence($policy, '2026-06-30'), $this->evidence($policy, '2026-06-20')];
        $lastDay = $this->evidence($policy, self::TODAY);
        $later = $this->evidence($policy, '2027-06-15');
        // L'élément n'existe plus : ni rappel, ni place prise.
        $orphan = $this->evidence(99999999, '2026-05-01');
        $table = Evidence::getTable();

        $first = Evidence::runReminders(self::TODAY, $quota = new TaskQuota(2));
        $this->assertSame(['notified' => 2, 'tickets' => 0], $first, 'Les responsables avant les tickets.');
        $this->assertSame(4, $quota->postponed());
        $notified = array_keys(array_filter(self::column($table, 'date_notified', [...$soon, $lastDay])));
        $this->assertSame([$soon[1], $lastDay], $notified, 'La plus proche d\'abord.');

        $second = Evidence::runReminders(self::TODAY, new TaskQuota(2));
        $this->assertSame(['notified' => 1, 'tickets' => 1], $second);
        $tickets = self::column($table, 'tickets_id', $expired);
        $this->assertSame([$expired[1]], array_keys(array_filter($tickets)), 'La plus ancienne d\'abord.');

        $third = Evidence::runReminders(self::TODAY, $quota = new TaskQuota(2));
        $this->assertSame(['notified' => 0, 'tickets' => 2], $third);
        $this->assertSame(0, $quota->postponed());
        $this->assertSame(['notified' => 0, 'tickets' => 0], Evidence::runReminders(self::TODAY, new TaskQuota(2)));
        $this->assertCount(3, array_unique(array_filter(self::column($table, 'tickets_id', $expired))));
        $this->assertSame([0, 0], array_map('intval', array_values(
            self::column($table, 'tickets_id', [$later, $orphan])
        )));

        // Plafond atteint : le dernier jour est quand même rappelé.
        $today = $this->evidence($policy, self::TODAY);
        $this->assertSame(1, Evidence::runReminders(self::TODAY, new TaskQuota(0))['notified']);
        $this->assertNotNull(self::column($table, 'date_notified', [$today])[$today]);
    }

    public function testWaiverRemindersGoOnAtTheNextRun(): void
    {
        self::clear(Waiver::getTable());
        $waiver = static fn (string $end): int => self::insert(Waiver::getTable(), [
            'name' => "PHPU dérogation $end", 'status' => 'approved', 'date_end' => $end, 'entities_id' => 0,
        ]);
        $ids = [$waiver('2026-06-01'), $waiver('2026-05-01'), $waiver('2026-06-17')];
        $done = static fn (TaskQuota $quota): array => array_values(Waiver::runReminders(self::TODAY, $quota));

        $this->assertSame([1, 0], $done($quota = new TaskQuota(1)));
        $this->assertSame(2, $quota->postponed());
        $this->assertSame([0, 1], $done(new TaskQuota(1)));
        $this->assertSame([0, 1], $done(new TaskQuota(1)));
        $this->assertSame([0, 0], $done(new TaskQuota(1)));
        $this->assertCount(2, array_unique(array_filter(self::column(Waiver::getTable(), 'tickets_id', $ids))));
    }

    public function testSupplierReviewTicketsGoOnAtTheNextRun(): void
    {
        global $DB;

        self::clear(SupplierRisk::getTable());
        $supplier = self::insert(Supplier::getTable(), ['name' => 'PHPU fournisseur', 'entities_id' => 0]);
        $ids = [];
        foreach (['-3 days', '-9 days', '-6 days'] as $when) {
            $ids[] = self::insert(SupplierRisk::getTable(), [
                'title' => "PHPU revue $when", 'suppliers_id' => $supplier, 'status' => 'identified',
                'review_date' => date('Y-m-d', (int) strtotime($when)), 'entities_id' => 0,
            ]);
        }
        $tickets = static fn (): array => array_map(
            'intval',
            self::column(SupplierRisk::getTable(), 'review_tickets_id', $ids)
        );

        $this->assertSame(2, SupplierRisk::openReviewTickets($quota = new TaskQuota(2)));
        $this->assertSame(1, $quota->postponed());
        $this->assertSame([$ids[1], $ids[2]], array_keys(array_filter($tickets())), 'La plus en retard d\'abord.');
        $this->assertSame(1, SupplierRisk::openReviewTickets(new TaskQuota(2)));
        $this->assertSame(0, SupplierRisk::openReviewTickets(new TaskQuota(2)));
        $this->assertCount(3, array_unique(array_filter($tickets())));

        // Ticket fermé : la revue toujours due en ouvre un autre.
        $DB->update(Ticket::getTable(), ['status' => Ticket::CLOSED], ['id' => $tickets()[$ids[0]]]);
        $this->assertSame(1, SupplierRisk::openReviewTickets(new TaskQuota(2)));
    }

    public function testRegulatoryAlertsGoOnAtTheNextRun(): void
    {
        global $DB;

        $table = PluginGrcmanagerSecurityIncident::getTable();
        $DB->update($table, ['is_deleted' => 1], [new QueryExpression('1')]);
        $incident = static fn (string $when): int => self::insert($table, [
            'name' => "PHPU délai $when", 'nis2_applicable' => 1, 'entities_id' => 0,
            'status' => PluginGrcmanagerSecurityIncident::INCOMING,
            'date' => date('Y-m-d H:i:s', (int) strtotime($when)),
        ]);
        // Alerte précoce (24 h) dépassée ; proche ; échue dans moins d'une heure.
        $late = $incident('-30 hours');
        $near = $incident('-20 hours');
        $now = $incident('-1410 minutes');
        $alerts = static fn (): array => array_map(
            static fn (mixed $value): array => (array) json_decode((string) $value, true),
            self::column($table, 'regulatory_alerts', [$late, $near, $now])
        );

        $this->assertSame(1, PluginGrcmanagerSecurityIncident::runRegulatoryAlerts($quota = new TaskQuota(0)));
        $this->assertSame(2, $quota->postponed());
        $this->assertSame([$now], array_keys(array_filter($alerts())), 'Jamais remise au-delà de son échéance.');
        $this->assertSame(1, PluginGrcmanagerSecurityIncident::runRegulatoryAlerts(new TaskQuota(1)));
        $this->assertSame([$near, $now], array_keys(array_filter($alerts())), 'Encore tenable avant dépassée.');
        $this->assertSame(1, PluginGrcmanagerSecurityIncident::runRegulatoryAlerts(new TaskQuota(1)));
        $this->assertSame(0, PluginGrcmanagerSecurityIncident::runRegulatoryAlerts(new TaskQuota(1)));
        $this->assertSame(['nis2_early_warning:overdue'], $alerts()[$late]);
        $this->assertSame(3, countElementsInTable('glpi_itilfollowups', [
            'itemtype' => PluginGrcmanagerSecurityIncident::class, 'items_id' => [$late, $near, $now],
        ]));
    }

    // ------------------------------------------------------------------ Tâches lues par lots.

    /** @return list<int> */
    private function committeeData(int $entities): array
    {
        $risks = [['identified', 'high'], ['closed', 'low'], ['in_treatment', 'medium'], ['accepted', 'high']];
        $created = [];
        for ($i = 0; $i < $entities; $i++) {
            // Une entité sur deux est sous la précédente : les périmètres se recouvrent.
            $parent = $i % 2 === 1 ? $created[$i - 1] : 0;
            $entity = $created[] = $this->createTestEntity($parent, "PHPU comité $i " . uniqid());
            $values = ['entities_id' => $entity, 'date_creation' => self::TODAY . ' 10:00:00'];
            foreach ($risks as $risk) {
                foreach ([Risk::getTable(), SupplierRisk::getTable()] as $table) {
                    self::insert($table, [
                        'title' => 'PHPU', 'status' => $risk[0], 'risk_level' => $risk[1], 'probability' => 'likely',
                        'impact' => $i % 2 === 0 ? 'high' : 'low',
                    ] + $values);
                }
            }
            self::insert(RiskTreatmentAction::getTable(), [
                'plugin_grcmanager_risks_id' => 1, 'description' => 'PHPU', 'status' => 'open',
                'due_date' => '2026-06-01', 'entities_id' => $entity,
            ]);
            self::insert(RiskIndicator::getTable(), [
                'name' => "PHPU KRI $i", 'is_active' => 1, 'entities_id' => $entity, 'last_value' => $i,
            ]);
        }

        return $created;
    }

    public function testTheCommitteeSnapshotCountsEachPerimeter(): void
    {
        [$parent, $child] = $this->committeeData(2);
        $whole = RiskCommitteeReport::collect($parent, self::TODAY);
        $part = RiskCommitteeReport::collect($child, self::TODAY);

        foreach (['risks', 'supplier_risks'] as $register) {
            $table = $register === 'risks' ? Risk::getTable() : SupplierRisk::getTable();
            foreach ([[$whole, [$parent, $child]], [$part, [$child]]] as [$data, $perimeter]) {
                $open = ['entities_id' => $perimeter, 'status' => RiskCommitteeReport::OPEN_STATUSES];
                $this->assertSame(2 * count($perimeter), $data[$register]['open']);
                $this->assertSame(countElementsInTable($table, $open), $data[$register]['open']);
                $this->assertSame($data[$register]['open'], array_sum($data[$register]['by_level']));
                $this->assertSame(
                    $data[$register]['open'],
                    array_sum(array_map('array_sum', $data[$register]['heatmap']))
                );
                $this->assertSame(4 * count($perimeter), $data[$register]['identified']);
            }
            $this->assertSame(2 * $part[$register]['open'], $whole[$register]['open']);
        }
        $this->assertSame([2, 1], [$whole['overdue_actions'], $part['overdue_actions']]);
        $this->assertSame(['PHPU KRI 0', 'PHPU KRI 1'], array_column($whole['kris'], 'name'));
        $this->assertSame(['PHPU KRI 1'], array_column($part['kris'], 'name'));
        $this->assertSame(
            ['id', 'name', 'unit', 'direction', 'value', 'status'],
            array_keys($part['kris'][0]),
            'Format des instantanés déjà enregistrés.'
        );
        RiskCommitteeReport::snapshotAll(self::TODAY);
        $this->assertSame($whole['risks'], RiskCommitteeReport::storedSnapshot($parent, '2026-Q2')['data']['risks']);
    }

    public function testDailyTasksDoNotReadEachRecord(): void
    {
        $campaigns = function (int $count): void {
            for ($i = 0; $i < $count; $i++) {
                $policy = self::insert(Policy::getTable(), [
                    'title' => "PHPU politique $i", 'status' => 'approved', 'version' => '1.0',
                ]);
                self::insert(PolicyAcknowledgement::AUDIENCE_TABLE, [
                    'plugin_grcmanager_policies_id' => $policy, 'itemtype' => 'Entity', 'items_id' => 0,
                ]);
                $campaign = self::insert(PolicyAcknowledgement::CAMPAIGNS_TABLE, [
                    'plugin_grcmanager_policies_id' => $policy, 'version' => '1.0', 'status' => 'open',
                    'date_launch' => self::TODAY . ' 08:00:00', 'due_date' => '2099-01-01',
                ]);
                foreach (array_keys(PolicyAcknowledgement::resolveMembers($policy)) as $user) {
                    self::insert(PolicyAcknowledgement::LINES_TABLE, [
                        'plugin_grcmanager_policycampaigns_id' => $campaign, 'users_id' => $user, 'entities_id' => 0,
                    ]);
                }
            }
        };
        $tasks = [
            'accusés de lecture'  => static fn () => PolicyAcknowledgement::sendReminders(self::TODAY),
            'comité des risques'  => static fn () => RiskCommitteeReport::snapshotAll(self::TODAY),
            'rappels de preuves'  => static fn () => Evidence::runReminders(self::TODAY),
        ];
        $campaigns(2);
        $this->committeeData(2);
        $before = [];
        foreach ($tasks as $name => $task) {
            $task();
            $before[$name] = self::queries($task);
        }
        $campaigns(8);
        $this->committeeData(8);
        for ($i = 0; $i < 20; $i++) {
            $this->evidence(99999999, '2026-05-01');
        }
        foreach ($tasks as $name => $task) {
            $task();
            // Une écriture par entité dans l'instantané du comité, et rien d'autre.
            $writes = $name === 'comité des risques' ? 8 : 0;
            $this->assertLessThanOrEqual($before[$name] + $writes + 5, self::queries($task), $name);
        }
    }
}
