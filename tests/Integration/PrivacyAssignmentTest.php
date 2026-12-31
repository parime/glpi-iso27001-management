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

use Config;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\BreachExposure;
use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Delegation;
use GlpiPlugin\Grcmanager\Dpia;
use GlpiPlugin\Grcmanager\DpoNotifications;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\LegitimateInterest;
use GlpiPlugin\Grcmanager\PrivacyDeadlineReminder;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationConfig;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationRules;
use GlpiPlugin\Grcmanager\Services\Privacy\DpiaRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Group;
use Group_User;

/**
 * Issue #2026 : dossiers de vie privée confiés au groupe DPO : Mon espace, avis signé (et remplaçant),
 * notifications sans identité, rappels d'échéance, proposition sur les notifications existantes.
 * Données fictives.
 */
final class PrivacyAssignmentTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;
    use MailQueueTrait;

    private int $group = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        ActiveStandards::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::GDPR]));
        DelegationConfig::save([]);
        foreach ([DataSubjectRequest::getTable(), DataBreach::getTable(), Dpia::getTable()] as $table) {
            $DB->delete($table, ['id' => ['>', 0]]);
        }
        $this->group = (int) (new Group())->add([
            'name' => 'DPO fictif ' . bin2hex(random_bytes(3)), 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        Config::setConfigurationValues(IsmsRoles::CONFIG_CONTEXT, [IsmsRoles::DPO_GROUP_KEY => $this->group]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
    }

    private function join(int $usersId): void
    {
        $this->assertGreaterThan(0, (int) (new Group_User())->add([
            'groups_id' => $this->group, 'users_id' => $usersId,
        ]));
    }

    /** @return list<int> éléments de « Mon espace » pour cette source */
    private static function space(int $usersId, string $source): array
    {
        $items = MySpaceProvider::items($usersId, date('Y-m-d'));

        return array_values(array_column(
            array_filter($items, static fn (array $item): bool => $item['source'] === $source),
            'id'
        ));
    }

    /**
     * @template T of DataSubjectRequest|DataBreach
     * @param T $item
     * @param array<string, mixed> $input
     * @return T
     */
    private function record(DataSubjectRequest|DataBreach $item, array $input): DataSubjectRequest|DataBreach
    {
        $id = (int) $item->add($input + ['entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $item->getFromDB($id);

        return $item;
    }

    public function testARecordWithoutANamedPersonAppearsForTheMembersOfItsGroup(): void
    {
        $member = $this->createTestUser('Dora', 'Dpo');
        $other = $this->createTestUser('Omar', 'Autre');
        $this->join($member);
        $awareness = date('Y-m-d H:i:s', strtotime('-10 hours'));
        $request = $this->record(new DataSubjectRequest(), ['groups_id' => $this->group]);
        $breach = $this->record(new DataBreach(), ['groups_id' => $this->group, 'date_awareness' => $awareness]);
        $named = $this->record(new DataSubjectRequest(), ['groups_id' => $this->group, 'users_id' => $other]);

        $this->assertSame([(int) $request->getID()], self::space($member, 'data_subject_request'));
        $this->assertSame([(int) $breach->getID()], self::space($member, 'data_breach'));
        $this->assertSame(
            [(int) $named->getID()],
            self::space($other, 'data_subject_request'),
            'La personne nommée seule.'
        );
        $this->assertSame([], self::space($other, 'data_breach'));

        // Décision prise : plus rien à faire.
        $breach->update([
            'id' => $breach->getID(), 'authority_decision' => 'not_notified', 'authority_reason' => 'Aucun risque',
        ]);
        $this->assertSame([], self::space($member, 'data_breach'));
    }

    public function testTheDpoGroupIsProposedOnANewRecordAndTheTicketIsAssignedToTheGroup(): void
    {
        foreach ([new DataSubjectRequest(), new DataBreach()] as $item) {
            ob_start();
            $item->showForm(0);
            ob_end_clean();
            $this->assertSame($this->group, (int) $item->fields['groups_id']);
        }
        $request = $this->record(new DataSubjectRequest(), ['groups_id' => $this->group, 'reminder_key' => 'forged']);
        $this->assertSame('', $request->fields['reminder_key']);
        $ticketId = $request->createTicket();
        $this->assertGreaterThan(0, $ticketId);
        $this->assertSame(1, countElementsInTable('glpi_groups_tickets', [
            'tickets_id' => $ticketId, 'groups_id' => $this->group, 'type' => \CommonITILActor::ASSIGN,
        ]));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function dpiaForm(array $input = []): array
    {
        $rating = ['severity' => 2, 'likelihood' => 2, 'residual_severity' => 1, 'residual_likelihood' => 1];

        return $input + [
            'criteria'  => ['large_scale'], 'risks' => array_fill_keys(DpiaRules::RISKS, $rating),
            'necessity' => 'Fictif', 'measures' => 'Fictif', 'dpo_opinion' => '',
        ];
    }

    private function activity(): ProcessingActivity
    {
        $activity = new ProcessingActivity();
        $id = (int) $activity->add(['name' => 'Traitement fictif 2026', 'entities_id' => 0]);
        $activity->getFromDB($id);

        return $activity;
    }

    public function testAMemberOfTheDpoGroupSignsTheOpinionAndAnyChangeRemovesTheSignature(): void
    {
        $me = (int) $_SESSION['glpiID'];
        $activity = $this->activity();
        $id = (int) $activity->getID();
        Dpia::saveForm($id, self::dpiaForm());
        $this->assertSame([], self::space($me, 'dpo_opinion'), 'Pas membre du groupe DPO.');
        $this->join($me);
        $this->assertSame([$id], self::space($me, 'dpo_opinion'));
        $this->assertFalse(Dpia::forActivity($id)->signOpinion($activity, $me), 'Aucun avis à signer.');

        $form = self::dpiaForm(['dpo_opinion' => "Avis favorable\nsous réserve"]);
        Dpia::saveForm($id, $form);
        $this->assertSame([], self::space($me, 'dpo_opinion'));
        $this->assertTrue(Dpia::viewData($activity)['can_sign']);
        $this->assertFalse(Dpia::forActivity($id)->signOpinion($activity, $this->createTestUser('Omar', 'Autre')));
        $this->assertTrue(Dpia::forActivity($id)->signOpinion($activity, $me));
        $this->assertFalse(Dpia::forActivity($id)->signOpinion($activity, $me), 'Déjà signé.');
        $view = Dpia::viewData($activity);
        $this->assertFalse($view['can_sign']);
        $this->assertStringContainsString(getUserName($me), $view['signature']);

        // Le même contenu envoyé par un navigateur (fins de ligne CRLF) garde la signature.
        Dpia::saveForm($id, ['dpo_opinion' => "Avis favorable\r\nsous réserve"] + $form);
        $this->assertSame($me, (int) Dpia::forActivity($id)->fields['users_id_dpo_signer']);
        Dpia::saveForm($id, ['measures' => 'Autre mesure'] + $form);
        $dpia = Dpia::forActivity($id);
        $this->assertSame(0, (int) $dpia->fields['users_id_dpo_signer']);
        $this->assertNull($dpia->fields['date_dpo_signature']);
    }

    public function testTheSubstituteOfAnAbsentDpoSignsAndTheDecisionIsLogged(): void
    {
        $me = (int) $_SESSION['glpiID'];
        $holder = $this->mailUser('Dora', 4);
        $this->join($holder);
        $this->absent($holder, $me);
        $activity = $this->activity();
        $id = (int) $activity->getID();
        Dpia::saveForm($id, self::dpiaForm(['dpo_opinion' => 'Avis favorable']));

        $this->assertNull(Dpia::opinionSignerFor($activity, 0, $me), 'Type de décision non délégable.');
        DelegationConfig::save([DelegationRules::TYPE_DPO_OPINION]);
        $this->assertSame($holder, Dpia::opinionSignerFor($activity, 0, $me));
        $this->assertTrue(Dpia::forActivity($id)->signOpinion($activity, $me));
        $fields = Dpia::forActivity($id)->fields;
        $this->assertSame([$me, $holder], [(int) $fields['users_id_dpo_signer'], (int) $fields['users_id_dpo_holder']]);
        $this->assertStringContainsString(
            Delegation::onBehalfLabel($me, $holder),
            Dpia::viewData($activity)['signature']
        );
        $decisions = array_column(Delegation::journal(), 'decision');
        $this->assertContains(array_values(Dpia::delegatedDecisionLabels())[0], $decisions);
    }

    public function testALegitimateInterestAssessmentAwaitsTheGroupOnlyWithoutANamedDpo(): void
    {
        $member = $this->createTestUser('Dora', 'Dpo');
        $this->join($member);
        $draft = ['status' => 'draft', 'dpo_opinion' => '', 'users_id_dpo' => 0, 'answers' => '{}', 'conclusion' => ''];
        $this->assertFalse(LegitimateInterest::awaitsOpinionOf($draft, $member), 'Analyse pas encore remplie.');
        $this->assertFalse(LegitimateInterest::awaitsOpinionOf(['users_id_dpo' => 2] + $draft, $member));
        $this->assertTrue(LegitimateInterest::awaitsOpinionOf(['users_id_dpo' => $member] + $draft, $member));
    }

    public function testEmailsCarryNoIdentityAndOnlyReachPeopleWhoCanReadTheRegister(): void
    {
        $reader = $this->mailUser('Dora', 4);
        $stranger = $this->mailUser('Omar', 0);
        $this->join($reader);
        $this->join($stranger);
        foreach ([DataSubjectRequest::class, DataBreach::class] as $itemtype) {
            $this->enableNotification($itemtype, $itemtype::NEW_EVENT);
        }
        $this->withMail(function (): void {
            $this->record(new DataSubjectRequest(), [
                'name' => 'Titre confidentiel', 'requester' => 'Zoe Secrete', 'groups_id' => $this->group,
            ]);
            $this->assertSame(['dora@example.test'], $this->recipients(DataSubjectRequest::class));
            $body = $this->lastBody(DataSubjectRequest::class);
            $this->assertStringContainsString(rawurlencode(DataSubjectRequest::class . '_'), $body);
            $this->assertStringNotContainsString('Secrete', $body);
            $this->assertStringNotContainsString('confidentiel', $body);
            $this->assertStringNotContainsString('##', $body);

            $this->record(new DataBreach(), ['name' => 'Titre confidentiel', 'description' => 'Paie de Zoe']);
            $this->assertSame(['dora@example.test'], $this->recipients(DataBreach::class));
            $body = $this->lastBody(DataBreach::class);
            $this->assertStringNotContainsString('confidentiel', $body);
            $this->assertStringNotContainsString('Zoe', $body);
            $this->assertStringNotContainsString('##', $body);
        });
    }

    public function testDeadlinesAreRemindedOncePerState(): void
    {
        $this->join($this->mailUser('Dora', 4));
        $request = $this->record(new DataSubjectRequest(), ['date_received' => '2026-03-01']);
        $this->record(new DataSubjectRequest(), [
            'date_received' => '2026-03-01', 'status' => 'answered', 'date_answered' => '2026-03-05',
        ]);
        $this->record(new DataBreach(), ['date_awareness' => '2026-03-28 10:00:00']);
        $this->assertSame('2026-04-01', $request->fields['date_due']);
        $this->withMail(function (): void {
            $this->assertSame(0, PrivacyDeadlineReminder::run('2026-03-30 12:00:00'), 'Désactivées : rien.');
            foreach ([DataSubjectRequest::class, DataBreach::class] as $itemtype) {
                $this->enableNotification($itemtype, $itemtype::DEADLINE_EVENT);
            }
            $this->assertSame(0, PrivacyDeadlineReminder::run('2026-03-20 08:00:00'));
            $this->assertSame(2, PrivacyDeadlineReminder::run('2026-03-30 12:00:00'), 'Une demande et une violation.');
            $this->assertSame(0, PrivacyDeadlineReminder::run('2026-03-30 13:00:00'), 'Déjà rappelées.');
            $this->assertSame(1, PrivacyDeadlineReminder::run('2026-03-31 11:00:00'), 'Délai de 72 h dépassé.');
            $this->assertSame(1, PrivacyDeadlineReminder::run('2026-04-02 08:00:00'), 'Réponse en retard.');
            $this->assertCount(2, $this->recipients(DataSubjectRequest::class));
            $this->assertCount(2, $this->recipients(DataBreach::class));

            ActiveStandards::save([StandardRules::ISO27001]);
            ActiveStandards::reset();
            $this->assertSame(0, PrivacyDeadlineReminder::run('2026-05-01 08:00:00'), 'RGPD inactif.');
        });
        $this->assertNotSame([], PrivacyDeadlineReminder::cronInfo(PrivacyDeadlineReminder::CRON_NAME));
    }

    public function testTheDpoGroupIsAddedOnlyToTheChosenNotifications(): void
    {
        global $DB;

        $find = static fn (string $itemtype, string $event): int => (int) $DB->request([
            'FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => $itemtype, 'event' => $event],
        ])->current()['id'];
        $exposure = $find(BreachExposure::class, BreachExposure::NEW_EXPOSURES_EVENT);
        $breach = $find(DataBreach::class, DataBreach::NEW_EVENT);
        $this->assertArrayNotHasKey($breach, DpoNotifications::missing(), 'Installée avec le groupe DPO.');
        foreach ([$exposure, $breach] as $id) {
            $DB->delete('glpi_notificationtargets', [
                'notifications_id' => $id, 'items_id' => IsmsRoles::TARGET_DPO_GROUP,
            ]);
        }
        $this->assertSame([], array_diff([$exposure, $breach], array_keys(DpoNotifications::missing())));
        $before = countElementsInTable('glpi_notificationtargets', ['notifications_id' => $exposure]);
        $this->assertSame(0, DpoNotifications::add([]));
        $this->assertSame(1, DpoNotifications::add([$exposure, 999999]));
        $this->assertSame(
            $before + 1,
            countElementsInTable('glpi_notificationtargets', ['notifications_id' => $exposure])
        );
        $this->assertArrayNotHasKey($exposure, DpoNotifications::missing());
        $this->assertArrayHasKey($breach, DpoNotifications::missing());

        // Sans groupe DPO, ou sans le droit de modifier les notifications : rien n'est proposé.
        $saved = $_SESSION['glpiactiveprofile']['notification'];
        $_SESSION['glpiactiveprofile']['notification'] = READ;
        try {
            $this->assertSame([], DpoNotifications::missing());
            $this->assertSame(0, DpoNotifications::add([$breach]));
        } finally {
            $_SESSION['glpiactiveprofile']['notification'] = $saved;
        }
        Config::setConfigurationValues(IsmsRoles::CONFIG_CONTEXT, [IsmsRoles::DPO_GROUP_KEY => 0]);
        $this->assertSame([], DpoNotifications::missing());
    }
}
