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

use GlpiPlugin\Grcmanager\NotificationSupport;
use GlpiPlugin\Grcmanager\NotificationTargetRisk;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\RiskEffectiveness;
use GlpiPlugin\Grcmanager\RiskProfiles;
use GlpiPlugin\Grcmanager\RiskTargetAlert;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use Notification;
use Profile;
use Profile_User;
use QueuedNotification;
use UserEmail;

/**
 * Issue #1196 : courriel quand un plan de traitement est terminé sans atteindre le risque cible.
 * Même règle que la fiche et le tableau de bord, un seul envoi par plan terminé, cibles du plugin à
 * 1000 ou plus, et seuls les comptes qui peuvent lire le risque reçoivent le courriel. Aucun texte
 * attendu dans une langue donnée : seuls les identifiants, adresses et nombres sont comparés.
 */
final class RiskTargetAlertTest extends GrcmanagerIntegrationTestCase
{
    private const MAIL_SETTINGS = [
        'use_notifications'     => 1,
        'notifications_mailing' => 1,
        'admin_email'           => 'glpi@example.org',
        'from_email'            => 'glpi@example.org',
    ];

    /** @var array<string, mixed> */
    private array $savedSettings = [];

    protected function setUp(): void
    {
        global $CFG_GLPI, $DB;

        parent::setUp();
        foreach (self::MAIL_SETTINGS as $key => $value) {
            $this->savedSettings[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        NotificationSupport::$forceCgaActive = false;
        $DB->delete(RiskAppetite::getTable(), ['id' => ['>', 0]]);
        RiskAppetite::clearCache();
        $_SESSION['glpi_currenttime'] ??= date('Y-m-d H:i:s');
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->savedSettings as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        NotificationSupport::$forceCgaActive = null;
        RiskAppetite::clearCache();
        parent::tearDown();
    }

    public function testNotificationTargetsAndTaskAreInstalled(): void
    {
        global $DB;

        $notification = $DB->request([
            'FROM'  => 'glpi_notifications',
            'WHERE' => ['itemtype' => Risk::class, 'event' => RiskTargetAlert::EVENT],
        ])->current();
        $this->assertNotNull($notification);
        $targets = array_map('intval', array_column(iterator_to_array($DB->request([
            'FROM'  => 'glpi_notificationtargets',
            'WHERE' => ['notifications_id' => $notification['id']],
        ]), false), 'items_id'));
        sort($targets);
        $this->assertSame([
            Notification::ITEM_USER,
            NotificationTargetRisk::TARGET_TREATMENT_OWNERS,
            NotificationTargetRisk::TARGET_RISK_MANAGERS,
        ], $targets);
        $this->assertGreaterThanOrEqual(1000, NotificationTargetRisk::TARGET_TREATMENT_OWNERS);
        $this->assertGreaterThanOrEqual(1000, NotificationTargetRisk::TARGET_RISK_MANAGERS);
        $this->assertSame(1, countElementsInTable('glpi_crontasks', [
            'itemtype' => RiskTargetAlert::class,
            'name'     => RiskTargetAlert::CRON_NAME,
        ]));
        $this->assertTrue($DB->fieldExists(Risk::getTable(), RiskTargetAlert::FIELD));
    }

    public function testCompletedPlanIsNotifiedOnceToReadersOnly(): void
    {
        $reader = $this->profile(READ);
        $owner = $this->user('phpunit-1196-owner', $reader);
        $actionOwner = $this->user('phpunit-1196-actor', $reader);
        $stranger = $this->user('phpunit-1196-noright', $this->profile(0));
        $manager = $this->user('phpunit-1196-manager', $this->riskManagerProfile());

        $risk = new Risk();
        $riskId = (int) $risk->add([
            'title' => 'PHPUNIT-NOTIF-1196-1', 'category' => 'technical', 'entities_id' => 0,
            'probability' => 'certain', 'impact' => 'critical', 'users_id' => $owner,
            'residual_probability' => 'probable', 'residual_impact' => 'high', 'target_level' => 'low',
            'treatment' => 'mitigate',
        ]);
        $this->assertGreaterThan(0, $riskId);
        $action = new RiskTreatmentAction();
        $doneId = (int) $action->add([
            'plugin_grcmanager_risks_id' => $riskId, 'description' => 'PHPUNIT-NOTIF-1196-A1',
            'status' => 'done', 'users_id' => $actionOwner,
        ]);
        $openId = (int) $action->add([
            'plugin_grcmanager_risks_id' => $riskId, 'description' => 'PHPUNIT-NOTIF-1196-A2',
            'status' => 'in_progress', 'users_id' => $stranger,
        ]);

        // Plan en cours : rien.
        RiskTargetAlert::run();
        $this->assertSame([], $this->recipients($riskId));
        $this->assertNull($this->sentDate($riskId));

        // Plan terminé, résiduel au-dessus de la cible : même règle que la fiche et la carte.
        $action->update(['id' => $openId, 'status' => 'done']);
        $this->assertContains($riskId, RiskEffectiveness::alertingRiskIdsWhere(['id' => $riskId]));
        $this->assertGreaterThanOrEqual(1, RiskTargetAlert::run());
        // Propriétaire, responsable d'action et gestionnaire des risques ; pas le compte sans droit.
        $recipients = $this->recipients($riskId);
        $this->assertContains('phpunit-1196-owner@example.org', $recipients);
        $this->assertContains('phpunit-1196-actor@example.org', $recipients);
        $this->assertContains('phpunit-1196-manager@example.org', $recipients);
        $this->assertNotContains('phpunit-1196-noright@example.org', $recipients);
        $sent = count($this->mails($riskId));
        $this->assertNotNull($this->sentDate($riskId));
        foreach ($this->mails($riskId) as $mail) {
            $this->assertStringNotContainsString('##', (string) $mail['body_text']);
            $this->assertStringNotContainsString('##', (string) $mail['body_html']);
        }

        // Deuxième passage : aucun nouvel envoi.
        RiskTargetAlert::run();
        $this->assertCount($sent, $this->mails($riskId));

        // Action rouverte : mémoire effacée ; plan de nouveau terminé : nouvel envoi.
        $action->update(['id' => $doneId, 'status' => 'in_progress']);
        RiskTargetAlert::run();
        $this->assertNull($this->sentDate($riskId));
        $action->update(['id' => $doneId, 'status' => 'done']);
        RiskTargetAlert::run();
        $this->assertCount(2 * $sent, $this->mails($riskId));
    }

    public function testRecipientWithoutTheReadRightIsRefused(): void
    {
        $reader = $this->user('phpunit-1196-reader', $this->profile(READ));
        $stranger = $this->user('phpunit-1196-other', $this->profile(0));
        $risk = new Risk();
        $riskId = (int) $risk->add([
            'title' => 'PHPUNIT-NOTIF-1196-2', 'category' => 'technical', 'entities_id' => 0,
            'probability' => 'certain', 'impact' => 'critical',
        ]);
        $this->assertTrue($risk->getFromDB($riskId));
        $target = new NotificationTargetRisk(0, RiskTargetAlert::EVENT, $risk);

        $this->assertTrue($target->validateSendTo(RiskTargetAlert::EVENT, ['users_id' => $reader]));
        $this->assertFalse($target->validateSendTo(RiskTargetAlert::EVENT, ['users_id' => $stranger]));
        $this->assertFalse(
            $target->validateSendTo(RiskTargetAlert::EVENT, ['users_id' => 0, 'email' => 'nobody@example.org']),
            'Une adresse sans compte GLPI ne reçoit rien.'
        );
    }

    /** @return list<string> */
    private function recipients(int $riskId): array
    {
        $list = array_values(array_unique(array_map(
            static fn (array $mail): string => (string) $mail['recipient'],
            $this->mails($riskId)
        )));
        sort($list);

        return $list;
    }

    /** @return list<array<string, mixed>> */
    private function mails(int $riskId): array
    {
        return array_values((new QueuedNotification())->find([
            'itemtype' => Risk::class,
            'items_id' => $riskId,
        ]));
    }

    private function sentDate(int $riskId): ?string
    {
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        $date = $risk->fields[RiskTargetAlert::FIELD] ?? null;

        return $date === null ? null : (string) $date;
    }

    private function profile(int $rights): int
    {
        global $DB;

        $profileId = (int) (new Profile())->add([
            'name'      => 'PHPUNIT-NOTIF-1196-' . bin2hex(random_bytes(3)),
            'interface' => 'central',
        ]);
        $DB->updateOrInsert('glpi_profilerights', ['rights' => $rights], [
            'profiles_id' => $profileId,
            'name'        => Risk::RIGHTNAME,
        ]);

        return $profileId;
    }

    /** Profil « GRC - Gestionnaire des risques » (même nom que celui créé depuis la configuration). */
    private function riskManagerProfile(): int
    {
        global $DB;

        $profileId = RiskProfiles::existingId('risk_manager');
        if ($profileId <= 0) {
            $profileId = (int) (new Profile())->add([
                'name'      => RiskProfiles::definitions()['risk_manager']['name'],
                'interface' => 'central',
            ]);
        }
        $DB->updateOrInsert('glpi_profilerights', ['rights' => READ], [
            'profiles_id' => $profileId,
            'name'        => Risk::RIGHTNAME,
        ]);

        return $profileId;
    }

    private function user(string $login, int $profileId): int
    {
        global $DB;

        $usersId = $this->createTestUser($login, $login);
        (new UserEmail())->add(['users_id' => $usersId, 'email' => $login . '@example.org', 'is_default' => 1]);
        $DB->delete(Profile_User::getTable(), ['users_id' => $usersId]);
        (new Profile_User())->add(['users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => 0]);

        return $usersId;
    }
}
