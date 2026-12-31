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

use Computer;
use Config;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\ContinuityPlanDependency;
use GlpiPlugin\Grcmanager\ContinuityPlanReminder;
use GlpiPlugin\Grcmanager\ContinuityPlanVersion;
use GlpiPlugin\Grcmanager\Delegation;
use GlpiPlugin\Grcmanager\Install\ContinuityPlanTables;
use GlpiPlugin\Grcmanager\Services\Continuity\ContinuityPlanRules as Rules;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationConfig;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;

/**
 * Issue #2026 : plans de continuité : réponse d'un approbateur sans droit et de son remplaçant, courriels
 * (désactivés à l'installation, jamais à qui ne peut pas lire), rappel de revue, dépendances choisies
 * dans la cartographie. Données fictives.
 */
final class ContinuityPlanApprovalTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;
    use MailQueueTrait;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $tables = [
            ContinuityPlanTables::TESTS, ContinuityPlanTables::APPROVERS, ContinuityPlanTables::VERSIONS,
            ContinuityPlanTables::ITEMS, ContinuityPlanTables::DEPENDENCIES, ContinuityPlanTables::PLANS,
        ];
        foreach ($tables as $table) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [PolicyApprovalConfig::APPROVERS_KEY => '[]']);
        DelegationConfig::save([]);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function plan(string $name, array $input = []): ContinuityPlan
    {
        $plan = new ContinuityPlan();
        $id = (int) $plan->add($input + [
            'name' => $name, 'plan_type' => Rules::TYPE_PRI, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $this->assertGreaterThan(0, $id);
        $plan->getFromDB($id);

        return $plan;
    }

    /** @return list<string> sources de « Mon espace » de la personne pour les plans à approuver */
    private static function approvals(int $usersId): array
    {
        $items = MySpaceProvider::items($usersId, date('Y-m-d'));

        return array_values(array_map(
            static fn (array $item): string => $item['name'] . '|' . $item['detail'],
            array_filter($items, static fn (array $item): bool => $item['source'] === 'continuity_approval')
        ));
    }

    public function testTheSubstituteOfAnAbsentApproverAnswersAndBothNamesAreKept(): void
    {
        $holder = $this->createTestUser('Alice', 'Alphadir');
        $substitute = $this->createTestUser('Bob', 'Suppleant');
        $this->absent($holder, $substitute);
        $plan = $this->plan('Recovery of the payroll', ['users_id_approver' => $holder]);
        $versionId = ContinuityPlanVersion::submit($plan, '');
        $this->assertGreaterThan(0, $versionId);

        // Type de décision non délégable : rien pour le remplaçant.
        $this->assertTrue(ContinuityPlanVersion::awaitsAnswerFrom($versionId, $holder));
        $this->assertFalse(ContinuityPlanVersion::awaitsAnswerFrom($versionId, $substitute));
        $this->assertFalse(ContinuityPlanVersion::answer($versionId, $holder, true, '', $substitute));
        $this->assertSame([], self::approvals($substitute));

        DelegationConfig::save([DelegationRules::TYPE_CONTINUITY_APPROVAL]);
        $this->assertTrue(ContinuityPlanVersion::awaitsAnswerFrom($versionId, $substitute));
        $this->assertCount(1, self::approvals($holder));
        $this->assertStringContainsString('Alphadir', self::approvals($substitute)[0]);
        $this->assertFalse(
            ContinuityPlanVersion::answer($versionId, $holder, false, '', $substitute),
            'Refus sans motif.'
        );
        $this->assertTrue(ContinuityPlanVersion::answer($versionId, $holder, true, '', $substitute));
        $this->assertFalse(ContinuityPlanVersion::answer($versionId, $holder, true, ''), 'Une seule réponse.');

        $plan->getFromDB($plan->getID());
        $this->assertSame(Rules::STATUS_APPROVED, $plan->fields['status']);
        $approver = ContinuityPlanVersion::present((int) $plan->getID())[0]['approvers'][0];
        $this->assertSame(Delegation::onBehalfLabel($substitute, $holder), $approver['name']);
        $this->assertSame(1, countElementsInTable(Delegation::TABLE, [
            'decision_type'   => DelegationRules::TYPE_CONTINUITY_APPROVAL, 'items_id' => $plan->getID(),
            'users_id_holder' => $holder, 'users_id_substitute' => $substitute,
        ]));
        // La décision prise, la version n'est plus ouverte à personne sur cette page.
        $this->assertFalse(ContinuityPlanVersion::awaitsAnswerFrom($versionId, $holder));
    }

    public function testAPlanInTheTrashNoLongerAwaitsAnAnswer(): void
    {
        $approver = $this->createTestUser('Alice', 'Alphadir');
        $plan = $this->plan('Abandoned plan', ['users_id_approver' => $approver]);
        $versionId = ContinuityPlanVersion::submit($plan, '');
        $this->assertCount(1, ContinuityPlanVersion::pendingForUser($approver));
        $plan->delete(['id' => $plan->getID()]);
        $this->assertSame([], ContinuityPlanVersion::pendingForUser($approver));
        $this->assertFalse(ContinuityPlanVersion::answer($versionId, $approver, true, ''));
    }

    public function testTheApproverReadsTheFrozenContentOnly(): void
    {
        $approver = $this->createTestUser('Alice', 'Alphadir');
        $plan = $this->plan('Frozen plan', ['users_id_approver' => $approver, 'scope' => 'Server room (fictitious)']);
        $versionId = ContinuityPlanVersion::submit($plan, '');
        $full = $plan->pdfHtml($versionId);
        $html = $plan->pdfHtml($versionId, true);
        $this->assertStringContainsString('Server room (fictitious)', $html);
        $this->assertStringContainsString(__('History of versions', 'grcmanager'), $full);
        $this->assertStringNotContainsString(__('History of versions', 'grcmanager'), $html);
        $this->assertStringNotContainsString(_n('Plan test', 'Plan tests', 2, 'grcmanager'), $html);
    }

    public function testEmailsOnlyReachPeopleWhoCanReadOrAnswer(): void
    {
        $approver = $this->mailUser('Alice', 1); // Libre-service : aucun droit sur la continuité.
        $owner = $this->mailUser('Bob', 0);
        $this->enableNotification(ContinuityPlan::class, ContinuityPlanVersion::REQUEST_EVENT);
        $this->enableNotification(ContinuityPlan::class, ContinuityPlanVersion::DECISION_EVENT);
        $this->withMail(function () use ($approver, $owner): void {
            global $DB;

            $plan = $this->plan('Recovery of the data centre', [
                'users_id_approver' => $approver, 'users_id' => $owner,
            ]);
            $versionId = ContinuityPlanVersion::submit($plan, 'Please approve');
            // Sans droit sur la continuité, l'approbateur est prévenu : il peut lire la version et répondre.
            $this->assertSame(['alice@example.test'], $this->recipients(ContinuityPlan::class));
            $body = $this->lastBody(ContinuityPlan::class);
            $this->assertStringContainsString('Recovery of the data centre', $body);
            $this->assertStringContainsString('front/continuityplanapproval.php', $body);
            $this->assertStringNotContainsString('##', $body);

            // Le responsable ne lit pas la continuité : la décision ne lui est pas envoyée.
            $DB->delete('glpi_queuednotifications', ['id' => ['>', 0]]);
            $this->assertTrue(ContinuityPlanVersion::answer($versionId, $approver, false, 'Too short'));
            $this->assertSame([], $this->recipients(ContinuityPlan::class));

            $DB->insert('glpi_profiles_users', [
                'users_id' => $owner, 'profiles_id' => 4, 'entities_id' => 0, 'is_recursive' => 1,
            ]);
            $plan->getFromDB($plan->getID());
            $again = ContinuityPlanVersion::submit($plan, '');
            $DB->delete('glpi_queuednotifications', ['id' => ['>', 0]]);
            $this->assertTrue(ContinuityPlanVersion::answer($again, $approver, true, 'Clear'));
            $this->assertSame(['bob@example.test'], $this->recipients(ContinuityPlan::class));
            $this->assertStringContainsString('Clear', $this->lastBody(ContinuityPlan::class));
        });
    }

    public function testReviewIsRemindedOncePerStateAndNothingIsRecordedWhileDisabled(): void
    {
        $owner = $this->mailUser('Chloe', 4);
        $plan = $this->plan('Plan to review', ['users_id' => $owner]);
        $plan->workflowUpdate(['next_review_date' => '2026-06-15']);
        $this->withMail(function () use ($plan): void {
            $key = static function () use ($plan): string {
                $plan->getFromDB($plan->getID());

                return (string) $plan->fields['review_reminder_key'];
            };
            $this->assertSame(0, ContinuityPlanReminder::run('2026-06-10'));
            $this->assertSame('', $key(), 'Notification désactivée : aucun rappel noté.');

            $this->enableNotification(ContinuityPlan::class, ContinuityPlanReminder::EVENT);
            $this->assertSame(0, ContinuityPlanReminder::run('2026-01-10'), 'Trop tôt.');
            $this->assertSame(1, ContinuityPlanReminder::run('2026-06-10'));
            $this->assertSame(0, ContinuityPlanReminder::run('2026-06-11'), 'Déjà rappelé.');
            $this->assertSame(1, ContinuityPlanReminder::run('2026-06-16'), 'Dépassé : un second rappel.');
            $this->assertSame(['chloe@example.test', 'chloe@example.test'], $this->recipients(ContinuityPlan::class));
            $plan->workflowUpdate(['next_review_date' => '2027-06-15']);
            $this->assertSame(0, ContinuityPlanReminder::run('2026-06-17'));
            $this->assertSame('', $key(), 'Nouvelle date : le rappel est réarmé.');
        });
        $this->assertNotSame([], ContinuityPlanReminder::cronInfo(ContinuityPlanReminder::CRON_NAME));
    }

    public function testDependenciesAreChosenFromTheMapOrderedFrozenAndPurged(): void
    {
        $processId = (int) (new BusinessProcess())->add([
            'name' => 'Order taking (fictitious)', 'entities_id' => 0, 'is_recursive' => 1, 'rto_hours' => 4,
        ]);
        $servers = [];
        foreach (['SRV-ORDER-1', 'SRV-ORDER-2'] as $name) {
            $servers[$name] = (int) (new Computer())->add(['name' => $name, 'entities_id' => 0]);
            (new BusinessProcessItem())->add([
                'plugin_grcmanager_businessprocesses_id' => $processId,
                'itemtype' => 'Computer', 'items_id' => $servers[$name],
            ]);
        }
        $stranger = (int) (new Computer())->add(['name' => 'SRV-OTHER', 'entities_id' => 0]);
        $plan = $this->plan('Recovery of order taking', ['_links_sent' => 1, '_processes' => [$processId]]);

        $keys = array_map(static fn (int $id): string => 'Computer:' . $id, $servers);
        $suggestions = ContinuityPlanDependency::suggestions($plan);
        $this->assertSame(array_values($keys), array_values(array_intersect(array_keys($suggestions), $keys)));
        $this->assertArrayNotHasKey('Computer:' . $stranger, $suggestions, 'Élément sans lien avec le processus.');
        $this->assertSame(['Order taking (fictitious)'], $suggestions[$keys['SRV-ORDER-1']]['processes']);

        $this->assertSame(0, ContinuityPlanDependency::add($plan, ['Computer:' . $stranger, 'User:2', 'x']));
        $this->assertSame(2, ContinuityPlanDependency::add($plan, array_values($keys)));
        $this->assertSame(0, ContinuityPlanDependency::add($plan, array_values($keys)), 'Déjà retenus.');
        $rows = ContinuityPlanDependency::forPlan($plan);
        $this->assertSame([1, 2], array_column($rows, 'order'));
        $this->assertSame(1, ContinuityPlanDependency::reorder($plan, [$rows[0]['id'] => '5', 999999 => 1]));
        $this->assertSame(
            ['SRV-ORDER-2', 'SRV-ORDER-1'],
            array_column($plan->snapshot()['dependency_items'], 'name')
        );
        $this->assertStringContainsString('SRV-ORDER-2', $plan->pdfHtml());

        // Un élément illisible est compté, jamais nommé, et ne se retire pas.
        $rights = $_SESSION['glpiactiveprofile']['computer'];
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        try {
            $hidden = ContinuityPlanDependency::snapshot($plan);
            $this->assertSame([[], 2], [$hidden['dependency_items'], $hidden['dependency_hidden']]);
            $this->assertFalse(ContinuityPlanDependency::remove($plan, $rows[0]['id']));
            $this->assertStringNotContainsString('SRV-ORDER', $this->tab($plan));
        } finally {
            $_SESSION['glpiactiveprofile']['computer'] = $rights;
        }

        // Contenu figé pendant l'approbation.
        $plan->workflowUpdate(['status' => Rules::STATUS_PENDING]);
        $plan->getFromDB($plan->getID());
        $this->assertFalse(ContinuityPlanDependency::remove($plan, $rows[0]['id']));
        $this->assertSame(0, ContinuityPlanDependency::reorder($plan, [$rows[0]['id'] => 1]));
        $this->assertStringNotContainsString('name="remove_dependency"', $this->tab($plan));
        $plan->workflowUpdate(['status' => Rules::STATUS_DRAFT]);
        $plan->getFromDB($plan->getID());

        // Un élément supprimé de GLPI est signalé et peut être retiré.
        (new Computer())->delete(['id' => $servers['SRV-ORDER-1']], true);
        $this->assertStringContainsString(__('This item no longer exists in GLPI.', 'grcmanager'), $this->tab($plan));
        $this->assertTrue(ContinuityPlanDependency::remove($plan, $rows[0]['id']));
        $this->assertCount(1, ContinuityPlanDependency::forPlan($plan));

        $plan->delete(['id' => $plan->getID()], true);
        $this->assertSame(0, countElementsInTable(ContinuityPlanTables::DEPENDENCIES));
    }

    public function testWithoutTheRightToReadTheMapNothingIsProposed(): void
    {
        $plan = $this->plan('Plan without map');
        $this->assertStringContainsString('Link the covered processes', $this->tab($plan));
        $right = \GlpiPlugin\Grcmanager\Cartography::RIGHTNAME;
        $saved = $_SESSION['glpiactiveprofile'][$right];
        $_SESSION['glpiactiveprofile'][$right] = 0;
        try {
            $this->assertSame([], ContinuityPlanDependency::suggestions($plan));
        } finally {
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }
    }

    private function tab(ContinuityPlan $plan): string
    {
        ob_start();
        $shown = ContinuityPlanDependency::displayTabContentForItem($plan);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);

        return $html;
    }
}
