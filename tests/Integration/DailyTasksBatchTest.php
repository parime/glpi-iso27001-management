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

use Appliance;
use CommonITILObject;
use Computer;
use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\ApprovedApplication;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditEvidenceRequest;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessReminder;
use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\ContinuityPlanReminder;
use GlpiPlugin\Grcmanager\Install\SupplierSecNumCloudTables;
use GlpiPlugin\Grcmanager\Install\TrainingProgrammeTables;
use GlpiPlugin\Grcmanager\IsmsCommunication;
use GlpiPlugin\Grcmanager\IsmsCommunicationOccurrence;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\OfficialContact;
use GlpiPlugin\Grcmanager\PhysicalSecurityAssessment;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\SecurityWatch;
use GlpiPlugin\Grcmanager\Services\Capa\OverdueCapaService;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyReviewReminderService;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SupplierCertification;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\SupplierSecNumCloud;
use GlpiPlugin\Grcmanager\TaskQuota;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingCycle;
use Location;
use PluginGrcmanagerSecurityIncident;
use Supplier;
use Ticket;

/**
 * Issue #2042, suite : les actions automatiques quotidiennes lisent leurs fiches par lots (le nombre de requêtes
 * d'un passage sans rien de nouveau ne dépend pas du nombre de fiches), et celles qui créent des tickets ou
 * envoient beaucoup de rappels s'arrêtent au plafond d'un passage, sans oubli ni doublon.
 */
final class DailyTasksBatchTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $settings = [];

    protected function setUp(): void
    {
        global $CFG_GLPI, $DB;

        parent::setUp();
        // Livrée inactive.
        $DB->update('glpi_notifications', ['is_active' => 1], [
            'itemtype' => ContinuityPlan::class, 'event' => ContinuityPlanReminder::EVENT,
        ]);
        // Rappels activés : les courriels restent dans la file, annulée avec le test.
        foreach (['use_notifications' => 1, 'notifications_mailing' => 1] as $key => $value) {
            $this->settings[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]);
        FrameworkConfig::setEnabled(FrameworkSelection::AI_ACT, true);
        FrameworkConfig::setEnabled(FrameworkSelection::SECNUMCLOUD, true);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->settings as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        parent::tearDown();
        ActiveStandards::reset();
        FrameworkConfig::reset();
    }

    /** @param array<string, mixed> $row */
    private static function insert(string $table, array $row): int
    {
        global $DB;

        $DB->insert($table, $row);

        return (int) $DB->insertId();
    }

    private static function clear(string ...$tables): void
    {
        global $DB;

        foreach ($tables as $table) {
            $DB->delete($table, [new QueryExpression('1')]);
        }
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

    /**
     * @param list<int> $ids
     * @return array<int, mixed> valeur de la colonne, par fiche
     */
    private static function column(string $table, string $field, array $ids): array
    {
        global $DB;

        $values = [];
        foreach ($DB->request(['FROM' => $table, 'WHERE' => ['id' => $ids], 'ORDER' => 'id']) as $row) {
            $values[(int) $row['id']] = $row[$field];
        }

        return $values;
    }

    // ------------------------------------------------------------------ Nombre de requêtes.

    /** $count fiches de chaque registre, toutes à rappeler. */
    private function grow(int $count, int $user, int $entity): void
    {
        $past = $this->today('-40 days');
        $old = $this->today('-3 years');
        for ($i = 0; $i < $count; $i++) {
            $own = ['entities_id' => $i % 2 === 0 ? 0 : $entity];
            $title = ['title' => "PHPU tâche $i", 'users_id' => $user] + $own;
            $name = ['name' => "PHPU tâche $i", 'users_id' => $user] + $own;
            $supplier = self::insert(Supplier::getTable(), ['name' => "Tachefournisseur$i"] + $own);
            $computer = self::insert(Computer::getTable(), ['name' => "PHPU poste $i"] + $own);
            $location = self::insert(Location::getTable(), ['name' => "PHPU lieu $count-$i"] + $own);
            self::insert(Policy::getTable(), $title + ['status' => 'approved', 'next_review_date' => $past]);
            $audit = self::insert(Audit::getTable(), $title + ['status' => 'planned', 'planned_date' => $past]);
            self::insert(Nonconformity::getTable(), $title + [
                'status' => 'open', 'due_date' => $past, 'plugin_grcmanager_audits_id' => $audit,
            ]);
            self::insert(AuditEvidenceRequest::getTable(), [
                'plugin_grcmanager_audits_id' => $audit, 'users_id' => $user, 'due_date' => $past,
                'status' => 'requested',
            ]);
            self::insert(BusinessProcess::getTable(), $name + ['bia_date' => $old]);
            self::insert(ContinuityPlan::getTable(), $name + ['status' => 'approved', 'next_review_date' => $past]);
            self::insert(ComplianceEvent::getTable(), [
                'name' => "PHPU échéance $i", 'users_id' => $user, 'date_begin' => $this->today('+1 day'),
            ]);
            self::insert(PhysicalSecurityAssessment::getTable(), $name + [
                'locations_id' => $location, 'status' => 'completed', 'assessment_date' => $old,
                'next_assessment_date' => $past,
            ]);
            self::insert(ContextItem::getTable(), $name + ['kind' => 'party', 'is_official_contact' => 1]);
            self::insert(CalibrationPlan::getTable(), [
                'itemtype' => Computer::class, 'items_id' => $computer, 'next_due_date' => $past, 'users_id' => $user,
            ] + $own);
            $review = self::insert(AccessReview::getTable(), $name + ['status' => 'open', 'due_date' => $past]);
            self::insert(AccessReview::LINES_TABLE, [
                'plugin_grcmanager_accessreviews_id' => $review, 'users_id' => $user, 'reviewers_id' => $user,
                'decision' => 'pending',
            ]);
            self::insert(IsmsCommunication::getTable(), $name + [
                'is_active' => 1, 'period_unit' => 'year', 'period_count' => 1, 'date_first' => $past,
                'generate_from' => $past,
            ]);
            $programme = self::insert(Training::getTable(), ['title' => "PHPU programme $i"] + $own);
            $session = self::insert(Training::getTable(), [
                'title' => "PHPU session $i", 'plugin_grcmanager_trainings_id' => $programme,
            ] + $own);
            self::insert(Training::PARTICIPANTS_TABLE, [
                'plugin_grcmanager_trainings_id' => $session, 'users_id' => $user, 'completion_status' => 'pending',
            ]);
            self::insert(TrainingProgrammeTables::PROGRAMMES, [
                'plugin_grcmanager_trainings_id' => $programme, 'cycle_months' => 12, 'reminder_count' => 1,
                'reminder_delay_days' => 7,
            ]);
            self::insert(TrainingCycle::TABLE, [
                'plugin_grcmanager_trainings_id' => $programme, 'sessions_id' => $session, 'cycle_number' => 1,
                'date_start' => $past,
            ]);
            self::insert(SupplierRisk::getTable(), $title + ['suppliers_id' => $supplier, 'status' => 'identified']);
            self::insert(SupplierCertification::getTable(), [
                'suppliers_id' => $supplier, 'type' => 'iso27001', 'valid_until' => $past,
            ] + $own);
            self::insert(SupplierCertification::getTable(), [
                'suppliers_id' => $supplier, 'type' => 'iso27001', 'valid_until' => $this->today('+2 years'),
            ] + $own);
            self::insert(SupplierSecNumCloudTables::QUALIFICATIONS, [
                'suppliers_id' => $supplier, 'is_qualified' => 1, 'qualification_end' => $past,
                'alert_tickets_id' => $this->ticket(),
            ] + $own);
            self::insert(PluginGrcmanagerSecurityIncident::getTable(), ['name' => "PHPU incident $i"] + $own + [
                'status' => CommonITILObject::INCOMING, 'personal_data_breach' => 1, 'date' => $past,
            ]);
            self::insert(AiSystem::getTable(), ['name' => "PHPU IA $i", 'last_review_date' => $old] + $own + [
                'status' => 'approved', 'review_months' => 12, 'review_tickets_id' => $this->ticket(),
            ]);
            self::insert(ApprovedApplication::getTable(), [
                'appliances_id' => self::insert(Appliance::getTable(), ['name' => "PHPU application $i"] + $own),
                'status' => 'approved', 'review_months' => 12, 'last_review_date' => $old,
                'review_tickets_id' => $this->ticket(),
            ]);
        }
    }

    private function ticket(int $status = CommonITILObject::INCOMING): int
    {
        return self::insert(Ticket::getTable(), ['name' => 'PHPU rappel', 'status' => $status, 'entities_id' => 0]);
    }

    public function testADayWithNothingNewDoesNotReadEachRecord(): void
    {
        $today = date('Y-m-d');
        self::clear(ParkVulnerabilitySync::CERTFR_TABLE);
        self::insert(ParkVulnerabilitySync::CERTFR_TABLE, [
            'ref' => 'CERTFR-2099-AVI-0001', 'title' => 'Vulnérabilité dans Tachefournisseur1', 'summary' => '',
            'link' => 'https://www.cert.ssi.gouv.fr/avis/CERTFR-2099-AVI-0001/', 'published' => date('Y-m-d H:i:s'),
        ]);
        $tasks = [
            'politiques'         => static fn () => (new PolicyReviewReminderService())->notify(),
            'écarts'             => static fn () => (new OverdueCapaService())->notify(),
            'processus'          => static fn () => BusinessProcessReminder::run($today),
            'plans'              => static fn () => ContinuityPlanReminder::run($today),
            'échéances'          => static fn () => ComplianceEvent::runReminders($today),
            'demandes de preuve' => static fn () => AuditEvidenceRequest::sendReminders($today),
            'sites'              => static fn () => PhysicalSecurityAssessment::sendReminders($today),
            'contacts'           => static fn () => OfficialContact::sendReminders($today),
            'étalonnages'        => static fn () => CalibrationPlan::runAlerts(),
            'revues d\'accès'    => static fn () => AccessReview::sendReminders($today),
            'communications'     => static fn () => IsmsCommunication::createAllOccurrences($today),
            'cycles'             => static fn () => TrainingCycle::runDaily($today),
            'avis du CERT-FR'    => static fn () => SecurityWatch::notifyOwners(),
            'certifications'     => static fn () => SupplierCertification::runReminders($today),
            'SecNumCloud'        => static fn () => SupplierSecNumCloud::openAlertTickets($today),
            'systèmes d\'IA'     => static fn () => AiSystem::openReviewTickets($today),
            'applications'       => static fn () => ApprovedApplication::openReviewTickets($today),
            'incidents'          => static fn () => PluginGrcmanagerSecurityIncident::runRegulatoryAlerts(
                new TaskQuota()
            ),
        ];
        $user = $this->createTestUser('Tâche', 'Quotidienne');
        $entity = $this->createTestEntity(0, 'PHPU tâches');
        $measure = static function () use ($tasks): array {
            global $CFG_GLPI;

            $queries = [];
            foreach ($tasks as $name => $task) {
                // Ces deux rappels partent chaque jour : seules les lectures comptent ici, pas les courriels.
                $CFG_GLPI['notifications_mailing'] = in_array($name, ['politiques', 'écarts'], true) ? 0 : 1;
                // Premier passage : rappels envoyés ; le second est celui de tous les jours.
                $task();
                $queries[$name] = self::queries($task);
            }

            return $queries;
        };
        $this->grow(4, $user, $entity);
        $before = $measure();
        $this->grow(8, $user, $entity);
        foreach ($measure() as $name => $queries) {
            $this->assertLessThanOrEqual($before[$name] + 3, $queries, $name);
            $this->assertGreaterThan(0, $queries, $name);
        }
    }

    // ------------------------------------------------------------------ Mêmes effets qu'une lecture une à une.

    public function testRemindersAreMarkedOnceOnTheRightRecords(): void
    {
        $today = date('Y-m-d');
        $user = $this->createTestUser('Rappel', 'Unique');
        self::clear(
            ContinuityPlan::getTable(),
            ComplianceEvent::getTable(),
            AccessReview::getTable(),
            AccessReview::LINES_TABLE,
            CalibrationPlan::getTable(),
            TrainingCycle::TABLE,
            TrainingProgrammeTables::PROGRAMMES,
            IsmsCommunication::getTable(),
            IsmsCommunicationOccurrence::getTable(),
            SupplierRisk::getTable()
        );
        $this->grow(3, $user, $this->createTestEntity(0, 'PHPU rappels'));
        $past = $this->today('-40 days');
        // Ce qui ne doit rien recevoir : supprimé, équipement disparu, décision déjà prise, session terminée.
        $deleted = self::insert(ContinuityPlan::getTable(), [
            'name' => 'PHPU plan supprimé', 'is_deleted' => 1, 'next_review_date' => $past,
        ]);
        $gone = self::insert(CalibrationPlan::getTable(), [
            'itemtype' => Computer::class, 'items_id' => 99999999, 'next_due_date' => $past,
        ]);
        $decided = self::insert(AccessReview::getTable(), [
            'name' => 'PHPU revue décidée', 'status' => 'open', 'due_date' => $past,
        ]);
        $line = self::insert(AccessReview::LINES_TABLE, [
            'plugin_grcmanager_accessreviews_id' => $decided, 'users_id' => $user, 'reviewers_id' => $user,
            'decision' => 'keep',
        ]);
        $done = self::insert(Training::getTable(), ['title' => 'PHPU session terminée']);
        self::insert(Training::PARTICIPANTS_TABLE, [
            'plugin_grcmanager_trainings_id' => $done, 'users_id' => $user, 'completion_status' => 'completed',
        ]);
        $cycle = self::insert(TrainingCycle::TABLE, [
            'plugin_grcmanager_trainings_id' => $done, 'sessions_id' => $done, 'cycle_number' => 1,
            'date_start' => $past,
        ]);

        $this->assertSame(3, ContinuityPlanReminder::run($today));
        $this->assertSame(3, ComplianceEvent::runReminders($today));
        $this->assertSame(3, AccessReview::sendReminders($today));
        $this->assertSame(3, CalibrationPlan::runAlerts());
        $this->assertSame(3, TrainingCycle::runDaily($today)['reminded']);
        $this->assertGreaterThanOrEqual(3, IsmsCommunication::createAllOccurrences($today));
        $this->assertSame(
            [''],
            array_values(self::column(ContinuityPlan::getTable(), 'review_reminder_key', [$deleted]))
        );
        $this->assertSame([null], array_values(self::column(CalibrationPlan::getTable(), 'date_last_alert', [$gone])));
        $this->assertSame([null], array_values(self::column(AccessReview::LINES_TABLE, 'date_reminder', [$line])));
        $this->assertSame([0], array_map(
            'intval',
            array_values(self::column(TrainingCycle::TABLE, 'reminders_sent', [$cycle]))
        ));

        $this->assertSame(0, ContinuityPlanReminder::run($today));
        $this->assertSame(0, ComplianceEvent::runReminders($today));
        $this->assertSame(0, AccessReview::sendReminders($today));
        $this->assertSame(0, CalibrationPlan::runAlerts());
        $this->assertSame(['opened' => 0, 'reminded' => 0], TrainingCycle::runDaily($today));
        $this->assertSame(0, IsmsCommunication::createAllOccurrences($today));
    }

    public function testACertFrNoticeIsToldOnceToTheOwnersOfTheSupplier(): void
    {
        global $DB;

        self::clear(ParkVulnerabilitySync::CERTFR_TABLE, SupplierRisk::getTable());
        $named = self::insert(Supplier::getTable(), ['name' => 'Citefournisseur', 'entities_id' => 0]);
        $other = self::insert(Supplier::getTable(), ['name' => 'Absentfournisseur', 'entities_id' => 0]);
        $risks = [];
        foreach ([[$named, 2], [$named, 2], [$named, 0], [$other, 2], [99999999, 2]] as [$supplier, $owner]) {
            $risks[] = self::insert(SupplierRisk::getTable(), [
                'title' => 'PHPU avis', 'suppliers_id' => $supplier, 'users_id' => $owner, 'entities_id' => 0,
            ]);
        }
        $this->assertSame(0, SecurityWatch::notifyOwners(), 'Aucun avis récent.');
        self::insert(ParkVulnerabilitySync::CERTFR_TABLE, [
            'ref' => 'CERTFR-2099-AVI-0002', 'title' => 'Vulnérabilité dans Citefournisseur', 'summary' => '',
            'link' => 'https://www.cert.ssi.gouv.fr/avis/CERTFR-2099-AVI-0002/', 'published' => date('Y-m-d H:i:s'),
        ]);
        for ($run = 0; $run < 2; $run++) {
            SecurityWatch::notifyOwners();
            $this->assertSame(
                array_slice($risks, 0, 2),
                array_map('intval', array_column(iterator_to_array($DB->request([
                    'FROM'  => SecurityWatch::NOTIFIED_TABLE,
                    'WHERE' => ['plugin_grcmanager_supplierrisks_id' => $risks],
                    'ORDER' => 'plugin_grcmanager_supplierrisks_id',
                ]), false), 'plugin_grcmanager_supplierrisks_id')),
                'Une fois pour chaque risque du fournisseur cité qui a un responsable.'
            );
        }
    }

    public function testAReplacedCertificationOpensNoTicket(): void
    {
        $today = date('Y-m-d');
        self::clear(SupplierCertification::getTable());
        $supplier = self::insert(Supplier::getTable(), ['name' => 'PHPU certifié', 'entities_id' => 0]);
        $trashed = self::insert(Supplier::getTable(), ['name' => 'PHPU supprimé', 'is_deleted' => 1]);
        $piece = fn (string $type, ?string $when, string $name = '', int $owner = 0): int
            => self::insert(SupplierCertification::getTable(), [
                'suppliers_id' => $owner ?: $supplier, 'type' => $type, 'name' => $name, 'entities_id' => 0,
                'valid_until' => $when === null ? null : $this->today($when),
            ]);
        $replaced = [
            $piece('iso27001', '-20 days'), $piece('hds', '-20 days'), $piece('other', '-20 days', 'Assurance'),
        ];
        $piece('iso27001', '+1 year');
        $piece('hds', null);
        $piece('other', '+1 year', 'Assurance');
        $kept = [
            $piece('pci_dss', '-20 days'), $piece('other', '-20 days', 'Audit'),
            // Même type, même date : aucune ne remplace l'autre.
            $piece('iso27701', '-10 days'), $piece('iso27701', '-10 days'),
        ];
        $orphans = [$piece('pci_dss', '-20 days', '', $trashed), $piece('pci_dss', '-20 days', '', 99999999)];
        $tickets = static fn (array $ids): array => array_filter(
            array_map('intval', self::column(SupplierCertification::getTable(), 'tickets_id', $ids))
        );

        $this->assertSame(4, SupplierCertification::runReminders($today));
        $this->assertSame([], $tickets([...$replaced, ...$orphans]));
        $this->assertSame($kept, array_keys($tickets($kept)));
        $this->assertSame(0, SupplierCertification::runReminders($today));
    }

    // ------------------------------------------------------------------ Plafond d'un passage.

    public function testProcessRemindersGoOnAtTheNextRunWithoutLossOrDuplicate(): void
    {
        $today = date('Y-m-d');
        $table = BusinessProcess::getTable();
        self::clear($table);
        $process = fn (string $bia): int => self::insert($table, [
            'name' => "PHPU processus $bia", 'bia_date' => $this->today($bia), 'entities_id' => 0,
            'date_creation' => date('Y-m-d H:i:s'),
        ]);
        $late = [$process('-14 months'), $process('-15 months')];
        $soon = [$process('-1 year +20 days'), $process('-1 year +10 days')];
        $last = $process('-1 year');
        $fresh = $process('-1 month');
        $sent = fn (): array => array_keys(array_filter(
            self::column($table, 'bia_reminder_key', [...$late, ...$soon, $last, $fresh])
        ));
        $run = static fn (TaskQuota $quota, string $day): int
            => BusinessProcessReminder::run($day, true, $quota)[BusinessProcessReminder::EVENT_BIA];

        $this->assertSame(1, $run($quota = new TaskQuota(0), $today));
        $this->assertSame(4, $quota->postponed());
        $this->assertSame([$last], $sent(), 'Dernier jour : jamais remis.');
        $this->assertSame(2, $run(new TaskQuota(2), $today));
        $this->assertSame([...$soon, $last], $sent(), 'Encore tenables avant les dépassées.');
        $this->assertSame(1, $run($quota = new TaskQuota(1), $today));
        $this->assertSame(1, $quota->postponed());
        $this->assertContains($late[1], $sent(), 'La plus ancienne d\'abord.');
        $this->assertSame(1, $run(new TaskQuota(1), $today));
        $this->assertSame(0, $run($quota = new TaskQuota(0), $today), 'Aucun doublon.');
        $this->assertSame(0, $quota->postponed());

        // Nouvelle BIA : les rappels sont réarmés sans prendre de place.
        global $DB;
        $DB->update($table, ['bia_date' => $today], ['id' => $late]);
        $this->assertSame(0, $run($quota = new TaskQuota(0), $today));
        $this->assertSame([...$soon, $last], $sent());
        // Mise à jour du plugin : état enregistré sans envoi ni plafond.
        $DB->update($table, ['bia_date' => $this->today('-2 years')], ['id' => $late]);
        $this->assertSame(0, array_sum(BusinessProcessReminder::run($today, false, $quota = new TaskQuota(0))));
        $this->assertSame(0, $quota->postponed());
        $this->assertSame([...$late, ...$soon, $last], $sent());
    }

    /**
     * Actions qui ouvrent un ticket par fiche : table, colonne du ticket, lancement et création d'une fiche due
     * depuis tant de jours.
     *
     * @return array<string, array{string, string, \Closure(TaskQuota): int, \Closure(int, int): int}>
     */
    private function ticketTasks(): array
    {
        $today = date('Y-m-d');
        $day = fn (int $days): string => $this->today("-$days days");

        return [
            'systèmes d\'IA' => [
                AiSystem::getTable(), 'review_tickets_id',
                static fn (TaskQuota $quota): int => AiSystem::openReviewTickets($today, $quota)['opened'],
                static fn (int $days, int $entity): int => self::insert(AiSystem::getTable(), [
                    'name' => "PHPU IA $days", 'status' => 'approved', 'review_months' => 1, 'entities_id' => $entity,
                    'last_review_date' => $day($days + 60),
                ]),
            ],
            'applications' => [
                ApprovedApplication::getTable(), 'review_tickets_id',
                static fn (TaskQuota $quota): int => ApprovedApplication::openReviewTickets($today, $quota)['opened'],
                static fn (int $days, int $entity): int => self::insert(ApprovedApplication::getTable(), [
                    'appliances_id' => self::insert(Appliance::getTable(), [
                        'name' => "PHPU application $days", 'entities_id' => $entity,
                    ]),
                    'status' => 'approved', 'review_months' => 1, 'last_review_date' => $day($days + 60),
                ]),
            ],
            'homologations' => [
                Accreditation::getTable(), 'reminder_tickets_id',
                static fn (TaskQuota $quota): int => Accreditation::openReminderTickets($today, $quota)['opened'],
                static fn (int $days, int $entity): int => self::insert(Accreditation::getTable(), [
                    'name' => "PHPU homologation $days", 'status' => 'accredited', 'entities_id' => $entity,
                    'expiry_date' => $day($days),
                ]),
            ],
            'SecNumCloud' => [
                SupplierSecNumCloudTables::QUALIFICATIONS, 'alert_tickets_id',
                static fn (TaskQuota $quota): int => SupplierSecNumCloud::openAlertTickets($today, $quota),
                static fn (int $days, int $entity): int => self::insert(SupplierSecNumCloudTables::QUALIFICATIONS, [
                    'suppliers_id' => self::insert(Supplier::getTable(), [
                        'name' => "PHPU nuage $days", 'entities_id' => $entity,
                    ]),
                    'is_qualified' => 1, 'qualification_end' => $day($days), 'entities_id' => $entity,
                ]),
            ],
        ];
    }

    public function testTicketsGoOnAtTheNextRunWithoutLossOrDuplicate(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPU plafond');
        foreach ($this->ticketTasks() as $name => [$table, $field, $run, $create]) {
            self::clear($table);
            $ids = [$create(3, $entity), $create(9, 0), $create(6, $entity)];
            $tickets = static fn (): array => array_map('intval', self::column($table, $field, $ids));

            $this->assertSame(2, $run($quota = new TaskQuota(2)), $name);
            $this->assertSame(1, $quota->postponed(), $name);
            $this->assertSame([$ids[1], $ids[2]], array_keys(array_filter($tickets())), "$name : la plus en retard.");
            $this->assertSame(1, $run(new TaskQuota(2)), $name);
            $this->assertSame(0, $run($quota = new TaskQuota(0)), $name);
            $this->assertSame(0, $quota->postponed(), "$name : rien de plus à faire.");
            $this->assertCount(3, array_unique(array_filter($tickets())), $name);
            $entities = self::column(Ticket::getTable(), 'entities_id', array_values($tickets()));
            $this->assertSame(
                [$entity, 0, $entity],
                array_map(static fn (int $id): int => (int) $entities[$id], array_values($tickets())),
                "$name : ticket dans l'entité de la fiche."
            );

            // Ticket clos : rouvert par un autre, sauf pour une homologation (un seul rappel par dossier).
            $DB->update(Ticket::getTable(), ['status' => CommonITILObject::CLOSED], ['id' => $tickets()[$ids[0]]]);
            $this->assertSame($name === 'homologations' ? 0 : 1, $run(new TaskQuota(2)), $name);
        }
    }

    public function testOnlyOpenTicketsCount(): void
    {
        $open = [$this->ticket(), $this->ticket(CommonITILObject::WAITING)];
        $closed = [$this->ticket(CommonITILObject::SOLVED), $this->ticket(CommonITILObject::CLOSED)];

        $this->assertSame([], TaskQuota::openTicketIds([0, null]));
        $this->assertEquals(
            array_combine($open, $open),
            TaskQuota::openTicketIds([...$open, ...$closed, (string) $open[0], 0, 99999999])
        );
    }
}
