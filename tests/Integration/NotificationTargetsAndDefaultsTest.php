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

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\CrisisMessageTemplate;
use GlpiPlugin\Grcmanager\IncidentAccessWatch;
use GlpiPlugin\Grcmanager\NotificationTargetAccessReview;
use GlpiPlugin\Grcmanager\NotificationTargetIncidentAccessWatch;
use GlpiPlugin\Grcmanager\Services\Continuity\ContinuityPlanDefaults;
use GlpiPlugin\Grcmanager\Services\Continuity\ContinuityPlanRules;
use GlpiPlugin\Grcmanager\Services\Crisis\CrisisCommunicationRules;
use GlpiPlugin\Grcmanager\Services\Crisis\CrisisMessageDefaults;
use GlpiPlugin\Grcmanager\Services\Training\TrainingRenewalService;
use GlpiPlugin\Grcmanager\Training;
use Group;
use Notification_NotificationTemplate;
use NotificationEventMailing;
use Profile_User;
use UserEmail;

/**
 * Issue #1513 : destinataires des notifications sensibles et contenus fournis par défaut.
 * - Revue des accès : seuls les réviseurs qui ont encore des comptes à revoir reçoivent la
 *   demande ou la relance (jamais ceux qui ont fini, ni une personne citée par l'appelant sans
 *   compte à revoir).
 * - Surveillance des accès au module des incidents : le seul groupe RSSI, et personne tant qu'il
 *   n'est pas désigné.
 * - Renouvellement des formations : une notification par formation dont un participant a dépassé
 *   l'échéance, aucune pour une participation récente.
 * - Modèles de messages de crise et textes proposés pour un plan de continuité.
 * Destinataires comparés par identifiant et adresse fictive, jamais par un libellé.
 */
final class NotificationTargetsAndDefaultsTest extends GrcmanagerIntegrationTestCase
{
    private function user(string $code, int $supervisor = 0): int
    {
        $id = $this->createTestUser('PHPU1513', $code, $supervisor > 0 ? ['users_id_supervisor' => $supervisor] : []);
        (new UserEmail())->add([
            'users_id' => $id, 'email' => strtolower($code) . '@phpu1513.example.test', 'is_default' => 1,
        ]);

        return $id;
    }

    /** Cible prête pour un envoi par courriel, comme lors d'un vrai envoi. */
    private static function mailing(\NotificationTarget $target): \NotificationTarget
    {
        $target->setMode(Notification_NotificationTemplate::MODE_MAIL)->setEvent(NotificationEventMailing::class);

        return $target;
    }

    private function profileIn(int $usersId, int $entityId): void
    {
        global $DB;

        $DB->insert(Profile_User::getTable(), [
            'users_id' => $usersId, 'profiles_id' => 2, 'entities_id' => $entityId, 'is_recursive' => 1,
        ]);
    }

    /** @return list<int> destinataires (users_id) retenus par la cible */
    private static function recipients(\NotificationTarget $target): array
    {
        $ids = array_map(static fn (array $row): int => (int) ($row['users_id'] ?? 0), $target->getTargets());
        sort($ids);

        return $ids;
    }

    public function testOnlyReviewersWithAccountsLeftToReviewAreNotified(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPU1513-ENT-AR');
        $chief = $this->user('CHIEF');
        $boss = $this->user('BOSS');
        $alice = $this->user('ALICE', $chief);
        $bob = $this->user('BOB', $boss);
        foreach ([$alice, $bob] as $usersId) {
            $DB->insert(Profile_User::getTable(), [
                'users_id' => $usersId, 'profiles_id' => 2, 'entities_id' => $entity, 'is_recursive' => 0,
            ]);
        }
        // Les réviseurs ont un profil dans l'entité de la campagne (sinon GLPI ne leur écrit pas).
        $this->profileIn($chief, $entity);
        $this->profileIn($boss, $entity);
        $campaign = new AccessReview();
        $id = (int) $campaign->add([
            'name' => 'PHPU1513-AR', 'entities_id' => $entity, 'is_recursive' => 0, 'frequency' => 'quarterly',
            'due_date' => date('Y-m-d', strtotime('+15 days')), 'comment' => 'PHPU1513-NOTE',
        ]);
        $campaign->getFromDB($id);
        $this->assertGreaterThanOrEqual(2, $campaign->launch());

        $target = self::mailing(new NotificationTargetAccessReview($entity, AccessReview::REQUEST_EVENT, $campaign));
        $target->addSpecificTargets(['items_id' => NotificationTargetAccessReview::REVIEWERS_TARGET], []);
        $this->assertSame([$chief, $boss], self::recipients($target));

        // Le chef a fini sa revue : il ne reçoit plus la relance.
        $aliceLine = 0;
        foreach (AccessReview::getLines($id) as $line) {
            if ((int) $line['users_id'] === $alice) {
                $aliceLine = (int) $line['id'];
            }
        }
        $this->assertSame('', AccessReview::decide($aliceLine, 'keep', '', $chief));
        $reminder = self::mailing(new NotificationTargetAccessReview($entity, AccessReview::REMINDER_EVENT, $campaign));
        $reminder->addSpecificTargets(['items_id' => NotificationTargetAccessReview::REVIEWERS_TARGET], []);
        $this->assertSame([$boss], self::recipients($reminder));

        // Relance ciblée : seulement l'intersection avec les réviseurs en attente.
        $narrowed = self::mailing(new NotificationTargetAccessReview($entity, AccessReview::REMINDER_EVENT, $campaign));
        $narrowed->addSpecificTargets(
            ['items_id' => NotificationTargetAccessReview::REVIEWERS_TARGET],
            ['reviewers' => [$chief, $alice, (string) $boss]]
        );
        $this->assertSame([$boss], self::recipients($narrowed));

        // Autre cible : rien.
        $other = self::mailing(new NotificationTargetAccessReview($entity, AccessReview::REQUEST_EVENT, $campaign));
        $other->addSpecificTargets(['items_id' => 999999], []);
        $this->assertSame([], self::recipients($other));

        // Contenu du message : la campagne, son commentaire, le lien vers « Mes revues ».
        $other->addDataForTemplate(AccessReview::REQUEST_EVENT);
        $this->assertSame('PHPU1513-AR', $other->data['##accessreview.name##']);
        $this->assertSame('PHPU1513-NOTE', $other->data['##accessreview.comment##']);
        $this->assertStringEndsWith('/front/accessreview.mine.php', $other->data['##accessreview.url##']);
        $this->assertArrayHasKey(AccessReview::REMINDER_EVENT, $other->getEvents());
    }

    public function testAccessWatchAlertsGoToTheCisoGroupOnly(): void
    {
        global $DB;

        AuditTeam::setCisoGroupId(0);
        $watch = new IncidentAccessWatch();
        $changed = IncidentAccessWatch::ACCESS_CHANGED_EVENT;
        $none = self::mailing(new NotificationTargetIncidentAccessWatch(0, $changed, $watch));
        $none->addSpecificTargets(['items_id' => NotificationTargetIncidentAccessWatch::TARGET_CISO_GROUP], []);
        $this->assertSame([], self::recipients($none), 'aucun groupe RSSI : personne');

        $ciso = $this->user('CISO');
        $outsider = $this->user('OUTSIDER');
        $groupId = (int) (new Group())->add(['name' => 'PHPU1513-GRP-CISO', 'entities_id' => 0, 'is_recursive' => 1]);
        $DB->insert('glpi_groups_users', ['groups_id' => $groupId, 'users_id' => $ciso]);
        $this->profileIn($ciso, 0);
        $this->profileIn($outsider, 0);
        AuditTeam::setCisoGroupId($groupId);

        $target = self::mailing(new NotificationTargetIncidentAccessWatch(0, $changed, $watch));
        $target->addSpecificTargets(['items_id' => NotificationTargetIncidentAccessWatch::TARGET_CISO_GROUP], []);
        $this->assertSame([$ciso], self::recipients($target));
        $this->assertNotContains($outsider, self::recipients($target));
        $disabled = IncidentAccessWatch::MODULE_DISABLED_EVENT;
        $other = self::mailing(new NotificationTargetIncidentAccessWatch(0, $disabled, $watch));
        $other->addSpecificTargets(['items_id' => 999999], []);
        $this->assertSame([], self::recipients($other));

        // Une ligne par changement, compteur et lien vers le journal d'audit.
        $target->addDataForTemplate(IncidentAccessWatch::ACCESS_CHANGED_EVENT, ['changes' => [
            ['type' => 'right_removed', 'profiles_id' => 4, 'users_id' => 0, 'entities_id' => 0],
            ['type' => 'profile_assigned', 'profiles_id' => 4, 'users_id' => $outsider, 'entities_id' => 0],
        ]]);
        $this->assertSame('2', $target->data['##accesswatch.count##']);
        $this->assertCount(2, explode("\n", $target->data['##accesswatch.changes##']));
        $this->assertStringEndsWith('/front/auditlog.php', $target->data['##accesswatch.url##']);
        $this->assertCount(2, $target->getEvents());
    }

    public function testATrainingIsNotifiedOnceWhenAParticipantIsOverdue(): void
    {
        global $DB;

        $service = new TrainingRenewalService();
        $before = $service->notify()->getDue();

        $alice = $this->user('TRAIN-A');
        $bob = $this->user('TRAIN-B');
        $overdue = (int) (new Training())->add(['title' => 'PHPU1513-TRN-OLD', 'renewal_period_months' => 12]);
        $recent = (int) (new Training())->add(['title' => 'PHPU1513-TRN-NEW', 'renewal_period_months' => 12]);
        $never = (int) (new Training())->add(['title' => 'PHPU1513-TRN-ONCE', 'renewal_period_months' => 0]);
        $rows = [
            [$overdue, $alice, 'completed', date('Y-m-d', strtotime('-25 months'))],
            [$overdue, $bob, 'completed', date('Y-m-d', strtotime('-26 months'))],
            [$recent, $alice, 'completed', date('Y-m-d', strtotime('-2 months'))],
            [$recent, $bob, 'planned', date('Y-m-d', strtotime('-30 months'))],
            [$never, $alice, 'completed', date('Y-m-d', strtotime('-40 months'))],
        ];
        foreach ($rows as [$trainingId, $usersId, $status, $date]) {
            $DB->insert('glpi_plugin_grcmanager_trainings_users', [
                'plugin_grcmanager_trainings_id' => $trainingId, 'users_id' => $usersId,
                'completion_status' => $status, 'completion_date' => $date,
            ]);
        }

        $result = $service->notify();
        $this->assertSame($before + 1, $result->getDue(), 'une seule formation échue, deux participants');
        $this->assertLessThanOrEqual($result->getDue(), $result->getNotified());
        $participants = array_keys(Training::getOverdueParticipants($overdue));
        sort($participants);
        $this->assertSame([$alice, $bob], $participants);
        $this->assertSame([], Training::getOverdueParticipants($recent));
    }

    public function testCrisisTemplatesAreSeededOnceWithKnownVariablesOnly(): void
    {
        global $DB;

        $DB->delete(CrisisMessageTemplate::getTable(), [new \Glpi\DBAL\QueryExpression('1=1')]);
        $definitions = CrisisMessageDefaults::definitions();
        $this->assertSame(count($definitions), CrisisMessageTemplate::seedDefaults());
        $this->assertSame(0, CrisisMessageTemplate::seedDefaults(), 'jamais une seconde fois');
        $this->assertCount(count($definitions), CrisisMessageTemplate::activeTemplates());

        $known = CrisisCommunicationRules::VARIABLES;
        foreach ($definitions as $definition) {
            $this->assertContains($definition['situation'], CrisisCommunicationRules::SITUATIONS);
            $this->assertContains($definition['stage'], CrisisCommunicationRules::STAGES);
            $this->assertContains($definition['audience'], CrisisCommunicationRules::AUDIENCES);
            $this->assertLessThanOrEqual(CrisisCommunicationRules::SUBJECT_MAX, mb_strlen($definition['subject']));
            $subject = CrisisCommunicationRules::variablesIn($definition['subject']);
            $body = CrisisCommunicationRules::variablesIn($definition['body']);
            $this->assertNotEmpty($body['known'], $definition['situation'] . ' ' . $definition['stage']);
            $this->assertSame([], array_merge($subject['unknown'], $body['unknown']), 'variable inconnue');
            $this->assertSame([], array_diff($body['known'], $known));
        }
        $situations = [
            CrisisCommunicationRules::SITUATION_MAJOR_INCIDENT,
            CrisisCommunicationRules::SITUATION_RANSOMWARE,
        ];
        foreach ($situations as $situation) {
            $this->assertContains($situation, array_column($definitions, 'situation'));
        }
    }

    public function testContinuityPlanTextsDependOnThePlanType(): void
    {
        $types = [
            ContinuityPlanRules::TYPE_PCA, ContinuityPlanRules::TYPE_PRA,
            ContinuityPlanRules::TYPE_PCI, ContinuityPlanRules::TYPE_PRI,
        ];
        $texts = [];
        foreach ($types as $type) {
            $texts[$type] = ContinuityPlanDefaults::texts($type);
            $this->assertNotEmpty($texts[$type]);
            foreach ($texts[$type] as $field => $text) {
                $this->assertNotSame('', trim($text), $type . ' ' . $field);
            }
            $this->assertSame(array_keys($texts[ContinuityPlanRules::TYPE_PCA]), array_keys($texts[$type]));
        }
        // Plans informatiques : périmètre et procédures propres ; plans de reprise : critères propres.
        $this->assertNotSame($texts['pca']['scope'], $texts['pci']['scope']);
        $this->assertSame($texts['pci']['scope'], $texts['pri']['scope']);
        $this->assertNotSame($texts['pca']['procedures'], $texts['pci']['procedures']);
        $this->assertNotSame($texts['pca']['activation_criteria'], $texts['pra']['activation_criteria']);
        $this->assertSame($texts['pra']['activation_criteria'], $texts['pri']['activation_criteria']);
    }
}
