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

use Change;
use GlpiPlugin\Grcmanager\Config\Block\IsmsChangeBlock;
use GlpiPlugin\Grcmanager\Feature\IsmsChangeFeature;
use GlpiPlugin\Grcmanager\Install\IsmsChangeTables;
use GlpiPlugin\Grcmanager\IsmsChange;
use GlpiPlugin\Grcmanager\IsmsChangeTask;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\ManagementReview;
use GlpiPlugin\Grcmanager\ManagementReviewDossier;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetIsmsChange;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Clause\IsmsClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeConfig;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeRules as Rules;
use GlpiPlugin\Grcmanager\Services\Review\ManagementReviewDossierRules;
use Log;
use Notification;
use NotificationTarget;
use Profile;
use Profile_User;
use ProfileRight;

/**
 * Issue #1864 : planification des modifications du SMSI (exigence 6.3). Cycle et approbation (jamais
 * par le demandeur, seulement par les approbateurs réglés), tâches de mise à jour de l'analyse
 * d'impact, clôture refusée tant qu'une tâche est ouverte, revue après la mise en œuvre, preuve de
 * 6.3, section du dossier de revue, droits, notification et destinataires, installation. Données
 * fictives ; aucun libellé comparé.
 */
final class IsmsChangeTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT] = ALLSTANDARDRIGHT;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /** Nouvel utilisateur avec un profil de $rights dans l'entité $entityId. */
    private function person(array $rights, int $entityId = 0): int
    {
        global $DB;

        $profileId = (int) (new Profile())->add(['name' => 'PHPUnit 1864 ' . mt_rand(), 'interface' => 'central']);
        ProfileRight::updateProfileRights($profileId, $rights);
        $usersId = $this->createTestUser('Smsi', 'Approbateur1864 ' . mt_rand());
        $DB->delete(Profile_User::getTable(), ['users_id' => $usersId]);
        (new Profile_User())->add([
            'users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => $entityId, 'is_recursive' => 0,
        ]);

        return $usersId;
    }

    /** @param array<string, mixed> $input */
    private function newChange(array $input = []): IsmsChange
    {
        $item = new IsmsChange();
        $id = (int) $item->add($input + [
            'name'        => 'Changement d hebergeur fictif 1864',
            'reason'      => Rules::REASON_SUPPLIER,
            'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function as(int $usersId): void
    {
        $_SESSION['glpiID'] = $usersId;
    }

    public function testFullLifecycleWithApprovalTasksAndReview(): void
    {
        $requester = (int) $_SESSION['glpiID'];
        // Statut et approbation imposés à la création : toujours proposée, au nom de la session.
        $change = $this->newChange(['status' => Rules::STATUS_DONE, 'users_id_approval' => 99]);
        $id = (int) $change->getID();
        $this->assertSame(Rules::STATUS_PROPOSED, $change->fields['status']);
        $this->assertSame($requester, (int) $change->fields['users_id_requester']);
        $this->assertSame(0, (int) $change->fields['users_id_approval']);

        // Ni la liste des statuts, ni le demandeur n'approuvent.
        $this->assertFalse($change->update(['id' => $id, 'status' => Rules::STATUS_APPROVED]));
        // Un envoi forgé ne se fait pas passer pour une approbation.
        $this->assertFalse($change->update([
            'id' => $id, 'status' => Rules::STATUS_APPROVED, '_approval' => true, 'approving' => true,
            'users_id_approval' => 99,
        ]));
        $this->assertFalse($change->update(['id' => $id, 'status' => Rules::STATUS_IN_PROGRESS]));
        $this->assertFalse($change->approve(true, ''));
        $this->assertTrue($change->getFromDB($id));
        $this->assertSame(Rules::STATUS_PROPOSED, $change->fields['status']);

        // Une autre personne qui peut modifier le registre approuve.
        $approver = $this->createTestUser('Smsi', 'Direction1864');
        $this->as($approver);
        $this->assertSame('', $change->approvalErrorForSession());
        $this->assertTrue($change->approve(true, 'Accord de la direction'));
        $this->assertTrue($change->getFromDB($id));
        $this->assertSame(Rules::STATUS_APPROVED, $change->fields['status']);
        $this->assertSame($approver, (int) $change->fields['users_id_approval']);
        $this->assertNotEmpty($change->fields['date_approval']);
        // Une approbation ne se rejoue pas, et la fiche ne réécrit pas l'approbateur.
        $this->assertFalse($change->approve(true, ''));
        $this->assertTrue($change->update([
            'id' => $id, 'users_id_approval' => $requester, 'status' => Rules::STATUS_IN_PROGRESS,
        ]));
        $this->assertTrue($change->getFromDB($id));
        $this->assertSame($approver, (int) $change->fields['users_id_approval']);
        $this->as($requester);

        // Revue après la mise en œuvre : pas avant la réalisation.
        $this->assertFalse($change->update(['id' => $id, 'date_review' => '2026-01-10']));

        // Analyse d'impact : une tâche par domaine ; la tâche prend l'entité de la modification.
        $task = new IsmsChangeTask();
        $riskTask = (int) $task->add([IsmsChangeTask::FK => $id, 'area' => Rules::AREA_RISKS]);
        $soaTask = (int) $task->add([IsmsChangeTask::FK => $id, 'area' => Rules::AREA_SOA, 'entities_id' => 999]);
        $this->assertGreaterThan(0, $riskTask);
        $this->assertTrue($task->getFromDB($soaTask));
        $this->assertSame(0, (int) $task->fields['entities_id']);
        $this->assertNotSame('', $task->fields['name']);
        $this->assertSame(0, (int) (new IsmsChangeTask())->add([IsmsChangeTask::FK => 0, 'area' => Rules::AREA_RISKS]));
        $this->assertCount(2, IsmsChangeTask::forChange($id));

        // Réalisée refusée tant qu'une tâche est ouverte ; une tâche écartée doit être justifiée.
        $this->assertFalse($change->update(['id' => $id, 'status' => Rules::STATUS_DONE]));
        $this->assertTrue($task->update(['id' => $riskTask, 'status' => Rules::TASK_DONE]));
        $this->assertTrue($task->getFromDB($riskTask));
        $this->assertNotEmpty($task->fields['date_done']);
        $this->assertFalse($task->update(['id' => $soaTask, 'status' => Rules::TASK_JUSTIFIED, 'justification' => '']));
        $this->assertTrue($task->update([
            'id' => $soaTask, 'status' => Rules::TASK_JUSTIFIED, 'justification' => 'Aucune mesure touchee',
        ]));
        $this->assertTrue($change->update(['id' => $id, 'status' => Rules::STATUS_DONE]));
        $this->assertTrue($change->getFromDB($id));
        $this->assertSame(date('Y-m-d'), $change->fields['date_done']);
        $this->assertTrue($change->update([
            'id' => $id, 'date_review' => date('Y-m-d'), 'review_comment' => 'Objectif atteint',
        ]));

        // Historique de la modification : les tâches y sont tracées.
        $this->assertGreaterThan(0, countElementsInTable(Log::getTable(), [
            'itemtype' => IsmsChange::class, 'items_id' => $id, 'itemtype_link' => IsmsChangeTask::class,
        ]));

        // Preuve de 6.3 et section du dossier de revue.
        $evidence = IsmsChange::evidence(IsmsChange::CLAUSE);
        $this->assertNotNull($evidence);
        $this->assertGreaterThanOrEqual(1, $evidence['done_complete']);
        $this->assertGreaterThanOrEqual(1, $evidence['reviewed']);
        $this->assertNull(IsmsChange::evidence('6.2'));
        $section = IsmsChange::managementReviewSummary(date('Y-m-d', strtotime('-1 month')), date('Y-m-d'));
        $this->assertNotNull($section);
        $this->assertGreaterThanOrEqual(1, $section['summary']['done']);
        $this->assertNotEmpty($section['changes']);

        // La purge emporte les tâches.
        $this->assertTrue($change->delete(['id' => $id], true));
        $this->assertSame([], IsmsChangeTask::forChange($id));
    }

    public function testRejectionNeedsAReasonAndAbandonsTheChange(): void
    {
        $change = $this->newChange();
        $id = (int) $change->getID();
        $requester = (int) $_SESSION['glpiID'];
        $this->as($this->createTestUser('Smsi', 'Refus1864'));
        $this->assertFalse($change->approve(false, '  '));
        $this->assertTrue($change->approve(false, 'Budget non disponible'));
        $this->assertTrue($change->getFromDB($id));
        $this->assertSame(Rules::STATUS_ABANDONED, $change->fields['status']);
        $this->as($requester);
        // Proposée de nouveau : nouvelle approbation attendue.
        $this->assertTrue($change->update(['id' => $id, 'status' => Rules::STATUS_PROPOSED]));
    }

    public function testOnlyTheConfiguredApproversApprove(): void
    {
        $chosen = $this->createTestUser('Smsi', 'Choisi1864');
        $other = $this->createTestUser('Smsi', 'Autre1864');
        IsmsChangeConfig::save([$chosen, 'x', $chosen]);
        $this->assertSame([$chosen], IsmsChangeConfig::approvers());
        $change = $this->newChange();
        $this->as($other);
        $this->assertSame(Rules::ERROR_NOT_APPROVER, $change->approvalErrorForSession());
        $this->assertFalse($change->approve(true, ''));
        $this->as($chosen);
        $this->assertTrue($change->approve(true, ''));
        IsmsChangeConfig::save([]);
        $this->assertSame([], IsmsChangeConfig::approvers());
    }

    /** La liste des réglages reprend les approbateurs enregistrés : un enregistrement ne les efface pas. */
    public function testTheSettingsListKeepsTheSavedApprovers(): void
    {
        $chosen = $this->createTestUser('Smsi', 'Regle1864');
        IsmsChangeConfig::save([$chosen]);
        $option = '/<option\b(?=[^>]*\bvalue=["\']' . $chosen . '["\'])(?=[^>]*\bselected\b)/';
        $dropdown = static fn (): string => (string) IsmsChangeBlock::data()['isms_change']['user_dropdown'];
        $this->assertMatchesRegularExpression($option, $dropdown());
        IsmsChangeConfig::save([]);
        $this->assertDoesNotMatchRegularExpression($option, $dropdown());
    }

    public function testLinksAreCheckedAndTheFormsRender(): void
    {
        $glpiChange = new Change();
        $changeId = (int) $glpiChange->add(['name' => 'Migration fictive 1864', 'content' => 'x', 'entities_id' => 0]);
        $review = new ManagementReview();
        $reviewId = (int) $review->add(['title' => 'Revue fictive 1864', 'entities_id' => 0]);
        $change = $this->newChange([
            'itemtype' => Change::class, 'items_id' => $changeId,
            'plugin_grcmanager_managementreviews_id' => $reviewId,
            // Demandeur distinct de la session : sinon l'auto-approbation masque les boutons.
            'users_id_requester' => $this->createTestUser('Smsi', 'Demandeur1864'),
        ]);
        $this->assertSame(Change::class, $change->fields['itemtype']);
        $this->assertSame($reviewId, (int) $change->fields['plugin_grcmanager_managementreviews_id']);
        $this->assertNotNull(IsmsChange::linkedItem(Change::class, $changeId));
        // Type non permis : aucun lien.
        $other = $this->newChange(['itemtype' => Nonconformity::class, 'items_id' => 1]);
        $this->assertSame('', $other->fields['itemtype']);
        $this->assertSame(0, (int) $other->fields['items_id']);
        // Revue introuvable : refusée.
        $this->assertFalse((new IsmsChange())->add([
            'name' => 'Revue absente 1864', 'plugin_grcmanager_managementreviews_id' => 999999999,
        ]));

        ob_start();
        $change->showForm((int) $change->getID());
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-isms-change-approval', $html);
        $this->assertStringContainsString('name="approve_change"', $html);

        (new IsmsChangeTask())->add([IsmsChangeTask::FK => (int) $change->getID(), 'area' => Rules::AREA_POLICIES]);
        $this->assertNotSame('', (new IsmsChangeTask())->getTabNameForItem($change));
        ob_start();
        $this->assertTrue(IsmsChangeTask::displayTabContentForItem($change));
        $tab = (string) ob_get_clean();
        $this->assertStringContainsString('grc-isms-change-tasks', $tab);
        $this->assertStringContainsString('name="create_tasks"', $tab);

        ob_start();
        IsmsChange::showOverview();
        $this->assertStringContainsString('grc-isms-changes', (string) ob_get_clean());
    }

    public function testRightsAreRequired(): void
    {
        $this->newChange();
        $this->assertTrue(IsmsChange::canView());
        $this->assertArrayHasKey('grcmanager_isms_changes_open', IsmsChangeFeature::dashboardCards());
        $this->assertGreaterThanOrEqual(1, IsmsChange::openCard()['number']);

        $_SESSION['glpiactiveprofile'][SectionRights::IMPROVEMENT] = 0;
        $this->assertFalse(IsmsChange::canView());
        $this->assertSame([], IsmsChangeFeature::dashboardCards());
        $this->assertSame(0, IsmsChange::openCard()['number']);
        $this->assertSame('', IsmsChange::openCard()['url']);
        $this->assertNull(IsmsChange::evidence(IsmsChange::CLAUSE));
        $this->assertNull(IsmsChange::managementReviewSummary('2026-01-01', '2026-12-31'));
        $this->assertFalse(ManagementReviewDossier::canReadPart('isms_changes'));
        $this->assertNull(IsmsRequirement::getLinkedModule(IsmsChange::CLAUSE));
    }

    public function testRequirementMenuAndDossierAreWired(): void
    {
        $this->assertSame(IsmsChange::class, IsmsClauseCatalog::SUBCLAUSES[IsmsChange::CLAUSE]['module']);
        $this->assertNotNull(IsmsRequirement::getLinkedModule(IsmsChange::CLAUSE));
        $this->assertArrayHasKey(IsmsChange::class, Sections::pages(Nonconformity::class));
        $this->assertArrayHasKey('isms_changes', ManagementReviewDossierRules::SECTIONS);
        $this->assertArrayHasKey('isms_changes', ManagementReviewDossier::getSectionLabels());
        $this->assertTrue(ManagementReviewDossier::canReadPart('isms_changes'));
        $this->assertNotNull(IsmsChangeFeature::controlEvidence(IsmsChange::CLAUSE));
        $this->assertNull(IsmsChangeFeature::controlEvidence('A.8.32'));
        // Domaine « périmètre » : relié à l'écran du périmètre (#1863) seulement s'il existe.
        $this->assertSame(
            class_exists(IsmsChange::SCOPE_CLASS) ? IsmsChange::SCOPE_CLASS : null,
            IsmsChange::areas()[Rules::AREA_SCOPE]['module']
        );
        foreach (Rules::AREAS as $area) {
            $this->assertArrayHasKey($area, IsmsChange::areas());
        }
    }

    public function testOnlyEditorsInTheEntityExceptTheRequesterAreNotified(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1864 notif A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1864 notif B ' . bin2hex(random_bytes(3)));
        $editor = $this->person([SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT], $entityA);
        $reader = $this->person([SectionRights::IMPROVEMENT => READ], $entityA);
        $otherEntity = $this->person([SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT], $entityB);
        $requester = $this->person([SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT], $entityA);
        IsmsChangeConfig::save([$editor, $reader, $otherEntity, $requester]);
        $change = $this->newChange([
            'entities_id' => $entityA, 'users_id_requester' => $requester, 'date_planned' => '2026-09-01',
        ]);

        $target = NotificationTarget::getInstance($change, IsmsChange::EVENT_APPROVAL);
        $this->assertInstanceOf(NotificationTargetIsmsChange::class, $target);
        $event = IsmsChange::EVENT_APPROVAL;
        $this->assertTrue((bool) $target->validateSendTo($event, ['users_id' => $editor]));
        $this->assertFalse((bool) $target->validateSendTo($event, ['users_id' => $reader]));
        $this->assertFalse((bool) $target->validateSendTo($event, ['users_id' => $otherEntity]));
        $this->assertFalse((bool) $target->validateSendTo($event, ['users_id' => $requester]));
        $this->assertFalse((bool) $target->validateSendTo($event, ['users_id' => 0]));

        $target->addDataForTemplate($event);
        $this->assertSame('Changement d hebergeur fictif 1864', $target->data['##ismschange.name##']);
        $this->assertStringContainsString('ismschange.php', $target->data['##ismschange.listurl##']);
        $this->assertArrayHasKey($event, $target->getEvents());
        $target->addAdditionalTargets($event);
        $this->assertArrayHasKey(
            Notification::USER_TYPE . '_' . NotificationTargetIsmsChange::TARGET_APPROVERS,
            $target->notification_targets
        );
    }

    public function testTheNotificationIsInstalledOnce(): void
    {
        global $DB;

        IsmsChangeTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        IsmsChangeTables::migrate(new \Migration('1.0.0'));
        $this->assertTrue($DB->tableExists(IsmsChangeTables::CHANGES));
        $this->assertTrue($DB->tableExists(IsmsChangeTables::TASKS));
        $this->assertContains(IsmsChange::class, IsmsChangeTables::pluginClasses());
        $notification = new Notification();
        foreach ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => IsmsChange::class]]) as $row) {
            $notification->delete(['id' => (int) $row['id']], true);
        }
        IsmsChangeTables::seedNotification();
        IsmsChangeTables::seedNotification();
        $where = ['itemtype' => IsmsChange::class, 'event' => IsmsChange::EVENT_APPROVAL];
        $this->assertSame(1, $DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count());
        $template = IsmsChangeTables::template(static fn (string $msgid): string => $msgid);
        foreach (['##ismschange.name##', '##ismschange.url##'] as $tag) {
            $this->assertStringContainsString($tag, $template['content_text']);
        }
        $this->assertStringContainsString('##ismschange.name##', $template['subject']);
    }
}
