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
use GlpiPlugin\Grcmanager\AuditManagement;
use GlpiPlugin\Grcmanager\AuditProgramme;
use GlpiPlugin\Grcmanager\CertificationSampling;
use GlpiPlugin\Grcmanager\Config\Block\AuditManagementBlock;
use GlpiPlugin\Grcmanager\ControlBlocker;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\FindingProcess;
use GlpiPlugin\Grcmanager\Install\FindingProcessTables;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetAudit;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use Group;
use Group_User;
use Migration;
use Profile_User;

/**
 * Issue #2013 : direction qui reçoit les rapports d'audit, processus d'un constat par identifiant, plan
 * d'échantillonnage et mesures bloquées en PDF. Données fictives (« société Exemple »).
 */
final class AuditFollowUpTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
    }

    private function person(string $name, int $profileId, int $entityId = 0): int
    {
        $id = $this->createTestUser($name, 'Exemple');
        // Profil donné d'office par GLPI à la création.
        (new Profile_User())->deleteByCriteria(['users_id' => $id], true);
        (new Profile_User())->add([
            'users_id' => $id, 'profiles_id' => $profileId, 'entities_id' => $entityId, 'is_recursive' => 1,
        ]);

        return $id;
    }

    private function activity(string $name, int $entityId = 0, string $defaultKey = ''): int
    {
        $id = (int) (new ResponsibilityActivity())->add([
            'name' => $name, 'entities_id' => $entityId, 'is_recursive' => 1, 'default_key' => $defaultKey,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @param array<string, mixed> $extra */
    private function audit(string $type = 'internal', array $extra = []): Audit
    {
        $audit = new Audit();
        $id = (int) $audit->add($extra + [
            'title' => 'Audit Exemple 2013', 'audit_type' => $type, 'status' => 'planned',
            'planned_date' => '2026-03-10',
        ]);
        $this->assertTrue($audit->getFromDB($id));

        return $audit;
    }

    /** @param array<string, mixed> $fields */
    private function finding(array $fields): Nonconformity
    {
        $finding = new Nonconformity();
        $id = (int) $finding->add($fields + ['title' => 'Constat Exemple 2013', 'status' => 'open']);
        $this->assertTrue($finding->getFromDB($id));

        return $finding;
    }

    public function testManagementIsLimitedToPeopleOfTheAuditEntity(): void
    {
        $entity = $this->createTestEntity(0, 'Filiale Exemple 2013');
        EntityPerimeter::reset();
        $audit = $this->audit();
        $this->assertSame([], AuditManagement::recipientChoices($audit), 'livré vide');

        $direct = $this->person('Direction2013', 4);
        $member = $this->person('Membre2013', 4);
        $elsewhere = $this->person('Filiale2013', 4, $entity);
        $other = $this->person('Autre2013', 4);
        $group = (int) (new Group())->add(['name' => 'Direction Exemple', 'entities_id' => 0, 'is_recursive' => 1]);
        (new Group_User())->add(['groups_id' => $group, 'users_id' => $member]);
        AuditManagement::save([$group, 0], [$direct, $elsewhere]);
        $this->assertSame([$group], AuditManagement::ids('Group'));
        $choices = AuditManagement::recipientChoices($audit);
        $this->assertEqualsCanonicalizing([$direct, $member], array_keys($choices), 'filiale : hors de l\'audit');

        $this->assertFalse(AuditProgramme::saveDelivery($audit, '2026-03-20', $other, ''), 'hors direction');
        $this->assertTrue(AuditProgramme::saveDelivery($audit, '2026-03-20', $member, ''));
        $this->assertSame($member, (int) AuditProgramme::delivery($audit->getID())['users_id_recipient']);

        // Destinataire déjà enregistré : reste proposé après son retrait.
        AuditManagement::save([], [$direct]);
        $this->assertArrayHasKey($member, AuditManagement::recipientChoices($audit));

        // Une personne que la session ne voit pas n'est ni ajoutée ni retirée.
        AuditManagement::save([], [$direct, $elsewhere]);
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        AuditManagement::save([], [$direct]);
        $this->assertContains($elsewhere, AuditManagement::ids('User'));
    }

    public function testReportNotificationTargets(): void
    {
        $reader = $this->person('Lit2013', 4);
        $without = $this->person('Sans2013', 1);
        foreach ([$reader, $without] as $id) {
            (new \UserEmail())->add(['users_id' => $id, 'email' => "suivi$id@example.com", 'is_default' => 1]);
        }
        $audit = $this->audit();
        AuditManagement::save([], [$reader, $without]);
        $target = new NotificationTargetAudit(0, AuditManagement::EVENT, $audit);
        $target->setMode(\Notification_NotificationTemplate::MODE_MAIL)->setEvent(\NotificationEventMailing::class);
        $this->assertArrayHasKey(AuditManagement::EVENT, $target->getEvents());
        $target->addSpecificTargets(
            ['type' => \Notification::USER_TYPE, 'items_id' => NotificationTargetAudit::TARGET_MANAGEMENT],
            []
        );
        $accepted = array_filter(
            $target->getTargets(),
            static fn (array $to): bool => $target->validateSendTo(AuditManagement::EVENT, $to)
        );
        $this->assertSame([$reader], array_map('intval', array_values(array_column($accepted, 'users_id'))));
        $this->assertTrue(NotificationTargetAudit::canReceive($reader, $audit->fields, AuditManagement::EVENT));
        $this->assertFalse(NotificationTargetAudit::canReceive($without, $audit->fields, AuditManagement::EVENT));
        $target->addDataForTemplate(AuditManagement::EVENT, ['delivery_date' => '2026-03-20', 'recipient' => $reader]);
        $this->assertSame(getUserName($reader), $target->data['##auditreport.recipient##']);
        $this->assertSame(1, countElementsInTable('glpi_notifications', [
            'itemtype' => Audit::class, 'event' => AuditManagement::EVENT, 'is_active' => 0,
        ]), 'inactive à l\'installation');
        $html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
            AuditManagementBlock::template(),
            AuditManagementBlock::data()
        );
        $this->assertStringContainsString(AuditManagementBlock::ANCHOR, $html);
        $this->assertFalse(AuditManagementBlock::handle());
    }

    public function testFindingFollowsItsProcessByIdentifier(): void
    {
        $entity = $this->createTestEntity(0, 'Filiale processus Exemple 2013');
        EntityPerimeter::reset();
        $process = $this->activity('Achats Exemple 2013');
        $twin = $this->activity('Achats Exemple 2013');
        $hidden = $this->activity('Processus filiale Exemple 2013', $entity);
        $audit = $this->audit('initial', ['planned_date' => '2026-03-10']);
        $finding = $this->finding([
            'plugin_grcmanager_audits_id' => $audit->getID(), FindingProcess::COLUMN => $process,
        ]);
        $this->assertSame('Achats Exemple 2013', $finding->fields['audited_process'], 'nom repris');
        $this->assertStringContainsString((string) $twin, FindingProcess::choices(0)[$twin], 'homonymes distingués');

        $counts = static function () use ($process, $twin): array {
            $rows = array_column(CertificationSampling::plan(2026, '2026-11-20')['rows'], 'open_findings', 'id');

            return [$rows[$process], $rows[$twin]];
        };
        $this->assertSame([1, 0], $counts(), 'pas l\'homonyme');
        $activity = new ResponsibilityActivity();
        $activity->update(['id' => $process, 'name' => 'Approvisionnements Exemple 2013']);
        $this->assertSame([1, 0], $counts(), 'suit le changement de nom');

        // Processus hors des entités de la session : refusé ; déjà en place : conservé, jamais nommé.
        $elsewhere = $this->finding([FindingProcess::COLUMN => $hidden]);
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        $finding->update(['id' => $finding->getID(), FindingProcess::COLUMN => $hidden]);
        $finding->getFromDB($finding->getID());
        $this->assertSame($process, (int) $finding->fields[FindingProcess::COLUMN]);
        $this->assertArrayNotHasKey($hidden, FindingProcess::choices(0));
        $this->assertStringNotContainsString('filiale', FindingProcess::choices($hidden)[$hidden]);
        $elsewhere->update(['id' => $elsewhere->getID(), FindingProcess::COLUMN => $hidden, 'title' => 'Exemple']);
        $elsewhere->getFromDB($elsewhere->getID());
        $this->assertSame($hidden, (int) $elsewhere->fields[FindingProcess::COLUMN]);

        // Processus supprimé : le constat garde le nom saisi.
        $activity->delete(['id' => $process], true);
        $finding->getFromDB($finding->getID());
        $this->assertSame(0, (int) $finding->fields[FindingProcess::COLUMN]);
        $this->assertSame('Achats Exemple 2013', $finding->fields['audited_process']);
    }

    public function testExistingFindingsAreLinkedOnceWhenTheNameIsCertain(): void
    {
        $entity = $this->createTestEntity(0, 'Filiale reprise Exemple 2013');
        EntityPerimeter::reset();
        $unique = $this->activity('Paie Exemple 2013');
        $this->activity('Double Exemple 2013');
        $this->activity('Double Exemple 2013');
        $this->activity('Atelier Exemple 2013', $entity);
        $linked = $this->finding(['audited_process' => '  paie EXEMPLE 2013 ']);
        $double = $this->finding(['audited_process' => 'Double Exemple 2013']);
        $foreign = $this->finding(['audited_process' => 'Atelier Exemple 2013', 'entities_id' => 0]);
        $free = $this->finding(['audited_process' => 'Texte libre Exemple 2013']);
        $text = $linked->fields['audited_process'];

        \Config::setConfigurationValues(FindingProcessTables::CONFIG_CONTEXT, [FindingProcessTables::LINKED_AT => '']);
        FindingProcessTables::migrate(new Migration('0'));
        foreach ([[$linked, $unique], [$double, 0], [$foreign, 0], [$free, 0]] as [$finding, $expected]) {
            $before = $finding->fields['audited_process'];
            $finding->getFromDB($finding->getID());
            $this->assertSame($expected, (int) $finding->fields[FindingProcess::COLUMN], $before);
            $this->assertSame($before, $finding->fields['audited_process'], 'texte intact');
        }
        $this->assertSame($text, $linked->fields['audited_process']);

        // Lien retiré à la main ensuite : une nouvelle mise à jour ne le remet pas.
        $linked->update(['id' => $linked->getID(), FindingProcess::COLUMN => 0]);
        FindingProcessTables::migrate(new Migration('0'));
        $linked->getFromDB($linked->getID());
        $this->assertSame(0, (int) $linked->fields[FindingProcess::COLUMN]);
    }

    public function testDefaultProcessIsRecognisedInTheLanguageOfTheText(): void
    {
        global $DB;

        $DB->delete(ResponsibilityActivity::getTable(), ['default_key' => 'incident_management']);
        $process = $this->activity('', 0, 'incident_management');
        $label = ResponsibilityActivity::label(['name' => '', 'default_key' => 'incident_management']);
        $finding = $this->finding(['audited_process' => $label]);
        $language = $_SESSION['glpilanguage'] ?? '';
        $this->assertGreaterThanOrEqual(1, FindingProcess::linkByName());
        $finding->getFromDB($finding->getID());
        $this->assertSame($process, (int) $finding->fields[FindingProcess::COLUMN]);
        $this->assertSame($language, $_SESSION['glpilanguage'] ?? '');
        $this->assertSame(
            $label,
            ResponsibilityActivity::label(['name' => '', 'default_key' => 'incident_management']),
            'langue de la session rétablie'
        );
    }

    public function testFindingsNeedTheirOwnRight(): void
    {
        $process = $this->activity('Réseau Exemple 2013');
        $previous = $this->audit('initial', ['planned_date' => '2026-03-10', 'title' => 'Initial Exemple']);
        $this->finding([
            'title' => 'Titre réservé Exemple', 'plugin_grcmanager_audits_id' => $previous->getID(),
            FindingProcess::COLUMN => $process,
        ]);
        $next = $this->audit('surveillance_1', ['planned_date' => '2027-03-10']);
        AuditProgramme::setProcesses($next, [$process]);
        $this->assertCount(1, CertificationSampling::sampledProcesses($next)[0]['findings']);
        $plan = CertificationSampling::plan(2026, '2026-11-20');
        $this->assertTrue($plan['show_findings']);
        $title = __('Findings not lifted', 'grcmanager');
        $this->assertStringContainsString(htmlescape($title), CertificationSampling::renderPdf($plan));

        $_SESSION['glpiactiveprofile'][Nonconformity::RIGHTNAME] = 0;
        $rows = CertificationSampling::sampledProcesses($next);
        $this->assertSame([], $rows[0]['findings']);
        $this->assertFalse($rows[0]['show_findings']);
        $plan = CertificationSampling::plan(2026, '2026-11-20');
        $this->assertSame(0, array_sum(array_column($plan['rows'], 'open_findings')));
        $html = CertificationSampling::renderPdf($plan);
        $this->assertStringContainsString('Réseau Exemple 2013', $html);
        $this->assertStringNotContainsString(htmlescape($title), $html);
    }

    public function testBlockedControlsPdfHoldsTheLinesOfTheCsv(): void
    {
        $lines = [['Mesure', 'Blocage'], ['A.5.1', '<b>Politique</b> Exemple']];
        $html = ControlBlocker::renderPdf($lines, 1, 93, '');
        $this->assertStringContainsString('&lt;b&gt;Politique&lt;/b&gt; Exemple', $html);
        $this->assertStringContainsString(__('All categories', 'grcmanager'), $html);
        $this->assertStringContainsString('<th>Mesure</th>', $html);
        $this->assertStringNotContainsString('A.5.1', ControlBlocker::renderPdf([$lines[0]], 0, 93, ''));
    }
}
