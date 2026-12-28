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

use CommonITILActor;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\ChannelNotification;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\ContinuityPlanTesting;
use GlpiPlugin\Grcmanager\CrisisExercise;
use GlpiPlugin\Grcmanager\CrisisExerciseReview;
use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\RestrictedOrigin;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\WhistleblowReport;
use PluginGrcmanagerSecurityIncident as Incident;
use PluginGrcmanagerSecurityIncident_User;
use QueuedNotification;

/**
 * Issue #1947 : exclusions du canal d'équipe selon la provenance des fiches (originaux, copies, fiches
 * dérivées), avant et après la suppression de l'alerte ou de la violation. Données fictives.
 */
final class ChannelExclusionTest extends GrcmanagerIntegrationTestCase
{
    private const CHANNEL = 'canal-securite@example.org';

    private const MAIL_SETTINGS = [
        'use_notifications'               => 1,
        'notifications_mailing'           => 1,
        'admin_email'                     => 'glpi@example.org',
        'from_email'                      => 'glpi@example.org',
        'attach_ticket_documents_to_mail' => 0,
    ];

    /** @var array<string, mixed> */
    private array $savedSettings = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;

        parent::setUp();
        foreach (self::MAIL_SETTINGS as $key => $value) {
            $this->savedSettings[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        $this->assertSame(
            '',
            ChannelNotification::save(self::CHANNEL, 0, false, false, ['incident', 'nonconformity'])
        );
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->savedSettings as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        parent::tearDown();
    }

    public function testAnIncidentFromAnAlertAndItsCopiesStayExcludedOnceTheAlertIsDeleted(): void
    {
        $original = $this->incident();
        $report = $this->alert(0, $original);
        $copy = $this->copy($original);
        $second = $this->copy($copy);
        $this->assertSame([$second, $copy, $original], RestrictedOrigin::lineage($second));
        $all = [$original, $copy, $second];
        foreach ($all as $id) {
            $this->assertTrue($this->excluded($id), 'alerte présente');
        }

        $this->deleteAlert($report);
        foreach ($all as $id) {
            $this->assertTrue($this->excluded($id), 'alerte supprimée');
            $this->takeOver($id);
        }
        $this->assertSame(0, $this->mails());

        // Original supprimé définitivement : la copie reste exclue.
        $this->assertTrue((new Incident())->delete(['id' => $original], true));
        $this->assertTrue($this->excluded($copy));
        $this->assertTrue($this->excluded($second));
    }

    public function testAnOrdinaryIncidentAndItsCopyAreSent(): void
    {
        $original = $this->incident();
        $copy = $this->copy($original);
        $this->assertFalse($this->excluded($original));
        $this->assertFalse($this->excluded($copy));
        $this->takeOver($original);
        $this->takeOver($copy);
        $this->assertSame(2, $this->mails());

        $this->assertTrue((new Incident())->delete(['id' => $original], true));
        $this->assertFalse($this->excluded($copy), 'original ordinaire supprimé');
    }

    /** GLPI copie le technicien, donc passe la copie « En cours », avant post_clone(). */
    public function testTheCopyOfAClosedIncidentWithATechnicianIsExcludedAsSoonAsItIsCreated(): void
    {
        $fromAlert = $this->closedIncidentWithTechnician();
        $report = $this->alert(0, $fromAlert);
        $this->assertSame(Incident::ASSIGNED, $this->statusOf($this->copy($fromAlert)));
        $this->assertSame(0, $this->mails(), 'alerte présente');
        $this->deleteAlert($report);
        $this->assertSame(Incident::ASSIGNED, $this->statusOf($this->copy($fromAlert)));
        $this->assertSame(0, $this->mails(), 'alerte supprimée');

        $ordinary = $this->closedIncidentWithTechnician();
        $this->assertSame(Incident::ASSIGNED, $this->statusOf($this->copy($ordinary)));
        $this->assertSame(1, $this->mails(), 'incident ordinaire');
    }

    /** Violation reliée seulement par le registre : ni case cochée, ni type « fuite de données ». */
    public function testACopyFollowsADataBreachKnownOnlyByTheRegister(): void
    {
        $original = $this->closedIncidentWithTechnician();
        $before = $this->copy($original);
        $this->assertFalse($this->excluded($before));
        $sent = $this->mails();

        $breach = new DataBreach();
        $breachId = (int) $breach->add([
            'name' => 'PHPUnit 1947 violation', 'entities_id' => 0, 'date_awareness' => '2026-03-10 09:30',
            'nature' => ['confidentiality'], DataBreach::INCIDENT_FK => $original,
        ]);
        $this->assertGreaterThan(0, $breachId);
        $after = $this->copy($original);
        foreach ([$original, $before, $after] as $id) {
            $this->assertTrue($this->excluded($id), 'violation au registre');
        }
        $this->assertTrue($breach->delete(['id' => $breachId], true));
        foreach ([$original, $before, $after] as $id) {
            $this->assertTrue($this->excluded($id), 'violation supprimée du registre');
        }
        $this->assertSame($sent, $this->mails());
    }

    public function testACopyFollowsWhatItsOriginalBecomes(): void
    {
        global $DB;

        foreach ([['personal_data_breach' => 1], ['category' => 'data_breach'], ['is_exercise' => 1]] as $fields) {
            $original = $this->incident();
            $copy = $this->copy($original);
            $DB->update(Incident::getTable(), $fields, ['id' => $original]);
            $this->assertTrue($this->excluded($copy), (string) key($fields));
        }
    }

    public function testARiskFromAnAlertStaysExcludedOnceTheAlertIsDeleted(): void
    {
        $risk = $this->risk();
        $ordinary = $this->risk();
        $report = $this->alert($risk, 0);
        $this->assertTrue(ChannelNotification::isExcluded($this->loaded(new Risk(), $risk)));
        $this->deleteAlert($report);
        $this->assertTrue(ChannelNotification::isExcluded($this->loaded(new Risk(), $risk)));
        $this->assertFalse(ChannelNotification::isExcluded($this->loaded(new Risk(), $ordinary)));

        // Numéro qui commence pareil : pas confondu.
        $this->assertFalse(RestrictedOrigin::isRiskFromAlert($risk * 10));
        $this->assertTrue(AuditLog::record('update', WhistleblowReport::class, $report, 0, 'success', [
            'action' => 'create_risk', 'risk' => $ordinary * 10,
        ]));
        $this->assertFalse(RestrictedOrigin::isRiskFromAlert($ordinary));
    }

    public function testNonconformitiesOfSuchAnIncidentOrOfItsCopyAreNeverSent(): void
    {
        $original = $this->incident();
        $report = $this->alert(0, $original);
        $copy = $this->copy($original);
        $this->nonconformity($original);
        $this->nonconformity($copy);
        $this->deleteAlert($report);
        $ofOriginal = $this->nonconformity($original);
        $ofCopy = $this->nonconformity($copy);
        $this->assertSame(0, $this->mails());

        $this->assertTrue((new Incident())->delete(['id' => $original], true));
        foreach ([$ofOriginal, $ofCopy] as $id) {
            $this->assertTrue(ChannelNotification::isExcluded($this->loaded(new Nonconformity(), $id)));
        }

        $this->nonconformity($this->incident());
        $this->nonconformity(0);
        $this->assertSame(2, $this->mails(), 'non-conformités ordinaires');
    }

    public function testNonconformitiesFromSuchACrisisCellAreNeverSent(): void
    {
        global $DB;

        $exerciseId = CrisisExercise::launch('outage');
        $exercise = new CrisisExercise();
        $this->assertTrue($exercise->getFromDB($exerciseId));
        // Constat noté pendant l'exercice : la cellule de crise d'un vrai incident n'en accepte pas.
        $findingId = CrisisExerciseReview::addFinding($exercise, 'PHPUnit 1947 constat', 'Fictif.', 'minor');
        $type = CrisisExerciseReview::ACTION_NONCONFORMITY;
        $fromFinding = CrisisExerciseReview::createAction($exercise, $findingId, $type, 0, '');
        $this->assertGreaterThan(0, $fromFinding);
        // Cellule de crise d'un vrai incident, issu d'une alerte supprimée depuis.
        $incidentId = $this->incident();
        $this->deleteAlert($this->alert(0, $incidentId));
        $DB->update(
            CrisisExercise::getTable(),
            [DataBreach::INCIDENT_FK => $incidentId],
            ['id' => $exerciseId]
        );
        $this->assertTrue($exercise->getFromDB($exerciseId));
        // Lien vers l'incident retiré : la provenance reste connue par le constat.
        $DB->update(Nonconformity::getTable(), [DataBreach::INCIDENT_FK => 0], ['id' => $fromFinding]);
        $this->assertTrue(ChannelNotification::isExcluded($this->loaded(new Nonconformity(), $fromFinding)));

        // Test de plan : le lien n'est écrit qu'après la création de la non-conformité.
        $fromTest = $this->nonconformityFromPlanTest($exerciseId);
        $this->assertTrue(ChannelNotification::isExcluded($this->loaded(new Nonconformity(), $fromTest)));
        $this->assertSame(0, $this->mails());

        $DB->delete(CrisisExercise::getTable(), ['id' => $exerciseId]);
        $this->assertTrue(
            ChannelNotification::isExcluded($this->loaded(new Nonconformity(), $fromTest)),
            'exercice disparu : dans le doute, rien n\'est envoyé'
        );

        $this->nonconformityFromPlanTest(0);
        $this->assertSame(1, $this->mails(), 'test sans exercice');
    }

    // ------------------------------------------------------------------ Outils.

    private function mails(): int
    {
        return count((new QueuedNotification())->find(['recipient' => self::CHANNEL]));
    }

    /**
     * @template T of \CommonDBTM
     * @param T $item
     * @return T
     */
    private function loaded(\CommonDBTM $item, int $id): \CommonDBTM
    {
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function excluded(int $incidentId): bool
    {
        return ChannelNotification::isExcluded($this->loaded(new Incident(), $incidentId));
    }

    private function statusOf(int $incidentId): int
    {
        return (int) $this->loaded(new Incident(), $incidentId)->fields['status'];
    }

    private function incident(): int
    {
        $id = (int) (new Incident())->add(['name' => 'PHPUnit 1947', 'content' => 'Fictif.', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** Clos directement en base : ni prise en charge, ni message avant la copie. */
    private function closedIncidentWithTechnician(): int
    {
        global $DB;

        $id = $this->incident();
        $DB->update(Incident::getTable(), ['status' => Incident::CLOSED], ['id' => $id]);
        $this->assertGreaterThan(0, (int) (new PluginGrcmanagerSecurityIncident_User())->add([
            'plugin_grcmanager_securityincidents_id' => $id, 'users_id' => 2, 'type' => CommonITILActor::ASSIGN,
        ]));
        $this->assertSame(Incident::CLOSED, $this->statusOf($id));

        return $id;
    }

    private function copy(int $incidentId): int
    {
        $id = (int) $this->loaded(new Incident(), $incidentId)->clone();
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function takeOver(int $incidentId): void
    {
        $this->assertTrue((new Incident())->update(['id' => $incidentId, 'status' => Incident::ASSIGNED]));
    }

    private function risk(): int
    {
        $id = (int) (new Risk())->add([
            'title' => 'PHPUnit 1947', 'category' => 'technical', 'status' => 'identified', 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function nonconformity(int $incidentId): int
    {
        $id = (int) (new Nonconformity())->add([
            'title' => 'PHPUnit 1947', 'description' => 'Fictif.', 'severity' => 'minor', 'status' => 'open',
            'finding_type' => 'nonconformity', 'entities_id' => 0, DataBreach::INCIDENT_FK => $incidentId,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function nonconformityFromPlanTest(int $exerciseId): int
    {
        $plan = new ContinuityPlan();
        $planId = (int) $plan->add(['name' => 'PHPUnit 1947 plan', 'plan_type' => 'pri', 'entities_id' => 0]);
        $this->assertTrue($plan->getFromDB($planId));
        $testId = ContinuityPlanTesting::add($plan, [
            'test_date' => date('Y-m-d'), 'summary' => 'Fictif.', 'gaps' => 'Écart fictif.',
            BusinessProcessRecovery::EXERCISE_FIELD => $exerciseId,
        ]);
        $this->assertGreaterThan(0, $testId);
        $id = ContinuityPlanTesting::createNonconformity($plan, $testId);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** Alerte interne d'où viennent ces fiches, avec la trace que l'écran laisse au journal d'audit. */
    private function alert(int $riskId, int $incidentId): int
    {
        global $DB;

        $DB->insert(WhistleblowingTables::REPORTS, [
            'name' => 'PHPUnit 1947', 'entities_id' => 0, 'content' => 'Fictif.',
            'code_hash' => hash('sha256', 'phpunit-1947-' . $riskId . '-' . $incidentId),
            'plugin_grcmanager_risks_id' => $riskId, DataBreach::INCIDENT_FK => $incidentId,
        ]);
        $id = (int) $DB->insertId();
        $this->assertTrue(AuditLog::record(
            'update',
            WhistleblowReport::class,
            $id,
            $incidentId,
            'success',
            $riskId > 0 ? ['action' => 'create_risk', 'risk' => $riskId] : ['action' => 'create_incident']
        ));

        return $id;
    }

    private function deleteAlert(int $reportId): void
    {
        global $DB;

        $DB->delete(WhistleblowingTables::REPORTS, ['id' => $reportId]);
    }
}
