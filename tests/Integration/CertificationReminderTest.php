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

use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\CertificationReminder;
use GlpiPlugin\Grcmanager\CertificationResponse;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\CertificationReminderTables as Tables;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetAudit;
use GlpiPlugin\Grcmanager\Services\Audit\CertificationAuditRules as AuditRules;
use Notification_NotificationTemplate;
use NotificationEventMailing;

/**
 * Issue #2005 : délais de l'organisme de certification. Rappel natif désactivé par défaut, calendrier de
 * conformité, envoi du plan d'actions noté pour plusieurs constats. Données fictives.
 */
final class CertificationReminderTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private mixed $useNotifications = null;

    protected function setUp(): void
    {
        global $CFG_GLPI;

        parent::setUp();
        $this->session = $_SESSION;
        $this->useNotifications = $CFG_GLPI['use_notifications'] ?? 0;
        $CFG_GLPI['use_notifications'] = 1;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        $CFG_GLPI['use_notifications'] = $this->useNotifications;
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        EntityPerimeter::reset();
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields */
    private function audit(array $fields = []): Audit
    {
        $audit = new Audit();
        $id = (int) $audit->add($fields + [
            'title'                  => 'Surveillance fictive 2005',
            'audit_type'             => 'surveillance_1',
            'status'                 => 'completed',
            'actual_date'            => '2032-05-01',
            'body_response_due_date' => '2032-06-10',
            'body_evidence_due_date' => '2032-08-10',
            'users_id_responsible'   => 2,
            'entities_id'            => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $audit->getFromDB($id);

        return $audit;
    }

    /** @param array<string, mixed> $fields */
    private function finding(Audit $audit, string $category, string $reference, array $fields = []): int
    {
        $id = (int) (new Nonconformity())->add($fields + [
            'title'                       => 'Constat fictif ' . $reference,
            'plugin_grcmanager_audits_id' => $audit->getID(),
            '_certification_category'     => $category,
            'body_reference'              => $reference,
            'status'                      => 'open',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function enable(): void
    {
        global $DB;

        $DB->update('glpi_notifications', ['is_active' => 1], [
            'itemtype' => Audit::class, 'event' => CertificationReminder::EVENT,
        ]);
    }

    private function reminders(Audit $audit): int
    {
        return countElementsInTable(Tables::REMINDERS, ['plugin_grcmanager_audits_id' => $audit->getID()]);
    }

    public function testTheNotificationCanBeActivatedFromItsForm(): void
    {
        global $CFG_GLPI;

        // GLPI ne propose dans la fiche que les types déclarés, et refuse un enregistrement sans type.
        $this->assertContains(Audit::class, $CFG_GLPI['notificationtemplates_types']);
    }

    public function testNothingHappensUntilTheNotificationIsEnabled(): void
    {
        $audit = $this->audit();
        $this->finding($audit, AuditRules::CATEGORY_MAJOR_NC, 'F-1');
        $this->assertFalse(CertificationReminder::isEnabled(), 'désactivée à l\'installation');
        $this->assertSame(0, CertificationReminder::run('2032-06-05'));
        $this->assertSame(0, $this->reminders($audit), 'rien noté comme envoyé');
        $this->assertNotSame([], CertificationReminder::cronInfo(CertificationReminder::CRON_NAME));
        $this->assertSame([], CertificationReminder::cronInfo('autre'));
    }

    public function testOneReminderPerDeadlineWhileSomethingIsStillToSend(): void
    {
        $this->enable();
        $audit = $this->audit();
        $finding = $this->finding($audit, AuditRules::CATEGORY_MAJOR_NC, 'F-1', ['users_id' => 2]);
        $this->finding($audit, AuditRules::CATEGORY_IMPROVEMENT, 'F-2');

        $this->assertSame(0, CertificationReminder::run('2032-06-02'), 'trop tôt');
        CertificationReminder::run('2032-06-03');
        $this->assertSame(1, $this->reminders($audit), '7 jours avant');
        CertificationReminder::run('2032-06-04');
        $this->assertSame(1, $this->reminders($audit), 'une seule fois');

        // Date repoussée par l'organisme : nouveau rappel.
        $audit->update(['id' => $audit->getID(), 'body_response_due_date' => '2032-06-20']);
        CertificationReminder::run('2032-06-15');
        $this->assertSame(2, $this->reminders($audit));

        // Preuves envoyées : aucun rappel du second délai.
        (new Nonconformity())->update(['id' => $finding, 'body_evidence_date' => '2032-07-01']);
        CertificationReminder::run('2032-08-08');
        $this->assertSame(2, $this->reminders($audit));

        $audit->delete(['id' => $audit->getID()], true);
        $this->assertSame(0, $this->reminders($audit));
    }

    public function testRecipientsReadTheAuditAndTheFindings(): void
    {
        $audit = $this->audit();
        $plain = $this->createTestUser('Sansdroit', 'Fictif2005');
        (new \Profile_User())->add(['users_id' => $plain, 'profiles_id' => 1, 'entities_id' => 0]);
        $this->assertTrue(NotificationTargetAudit::canReceive(2, $audit->fields));
        $this->assertFalse(NotificationTargetAudit::canReceive($plain, $audit->fields));
        $this->assertFalse(NotificationTargetAudit::canReceive(0, $audit->fields));

        foreach ([2, $plain] as $usersId) {
            (new \UserEmail())->add([
                'users_id' => $usersId, 'email' => "phpunit$usersId@example.com", 'is_default' => 1,
            ]);
        }
        $options = [
            'kind' => CertificationReminder::KIND_RESPONSE, 'due_date' => '2032-06-10', 'days' => 5, 'count' => 3,
            'owners' => [2, $plain],
        ];
        foreach ([NotificationTargetAudit::TARGET_OWNER, NotificationTargetAudit::TARGET_FINDING_OWNERS] as $id) {
            $target = new NotificationTargetAudit(0, CertificationReminder::EVENT, $audit, $options);
            $target->setMode(Notification_NotificationTemplate::MODE_MAIL)->setEvent(NotificationEventMailing::class);
            $target->addSpecificTargets(['items_id' => $id], $options);
            $this->assertContains(2, array_map('intval', array_column($target->getTargets(), 'users_id')));
        }
        $target->addAdditionalTargets();
        $target->addDataForTemplate(CertificationReminder::EVENT, $options);
        $this->assertSame('Surveillance fictive 2005', $target->data['##auditdeadline.audit##']);
        $this->assertSame('3', $target->data['##auditdeadline.count##']);
        $this->assertStringContainsString('id=' . $audit->getID(), $target->data['##auditdeadline.url##']);
        $infos = ['users_id' => $plain, 'email' => 'x@example.com', 'usertype' => 1];
        $this->assertFalse($target->validateSendTo(CertificationReminder::EVENT, $infos));
    }

    public function testDeadlinesAppearInTheComplianceCalendar(): void
    {
        $audit = $this->audit();
        $this->finding($audit, AuditRules::CATEGORY_MINOR_NC, 'F-1', ['body_response_date' => '2032-06-01']);
        $events = static fn (?int $who = null): array => array_column(
            ComplianceEvent::collect('2032-06-01 00:00:00', '2032-09-01 00:00:00', $who),
            null,
            'uid'
        );
        $response = 'body_response-' . $audit->getID() . '@grcmanager';
        $evidence = 'body_evidence-' . $audit->getID() . '@grcmanager';
        $all = $events();
        $this->assertTrue($all[$response]['done'], 'plan envoyé');
        $this->assertFalse($all[$evidence]['done']);
        $this->assertStringStartsWith('2032-08-10', $all[$evidence]['begin']);
        $this->assertArrayHasKey($evidence, $events(2), 'planning du responsable de l\'audit');
        $this->assertArrayNotHasKey($evidence, $events(3));

        $_SESSION['glpiactiveprofile'][Nonconformity::RIGHTNAME] = 0;
        $this->assertArrayNotHasKey($evidence, $events(), 'sans le droit');
    }

    public function testSeveralFindingsAreMarkedAsSentAtOnce(): void
    {
        $audit = $this->audit();
        $first = $this->finding($audit, AuditRules::CATEGORY_MAJOR_NC, 'F-1');
        $second = $this->finding($audit, AuditRules::CATEGORY_MINOR_NC, 'F-2');
        $sent = $this->finding($audit, AuditRules::CATEGORY_MINOR_NC, 'F-3', [
            'body_response_date' => '2032-05-20', 'body_decision' => 'to_complete',
        ]);
        $left = $this->finding($audit, AuditRules::CATEGORY_MINOR_NC, 'F-4');
        $foreign = $this->finding($this->audit(), AuditRules::CATEGORY_MINOR_NC, 'X-1');
        $sentOn = static function (int $id): ?string {
            $finding = new Nonconformity();
            $finding->getFromDB($id);

            return $finding->fields['body_response_date'];
        };

        ob_start();
        CertificationResponse::displayTabContentForItem($audit);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('name="mark_sent"', $html);
        $this->assertSame(3, substr_count($html, 'name="findings[]"'));

        $ids = [$first, (string) $second, $sent, $foreign, ['x']];
        $this->assertSame(2, CertificationResponse::markSent($audit->getID(), $ids, '2032-06-02'));
        $this->assertSame('2032-06-02', $sentOn($first));
        $this->assertSame('2032-06-02', $sentOn($second));
        $this->assertSame('2032-05-20', $sentOn($sent), 'à compléter : inchangé');
        $this->assertNull($sentOn($left), 'non coché');
        $this->assertNull($sentOn($foreign), 'autre audit');
        $this->assertSame(0, CertificationResponse::markSent(987654321, [$left]));

        $_SESSION['glpiactiveprofile'][Nonconformity::RIGHTNAME] = READ;
        $this->assertFalse(CertificationResponse::canMark());
        $this->assertSame(0, CertificationResponse::markSent($audit->getID(), [$left], '2032-06-02'));
        $this->assertNull($sentOn($left));
    }
}
