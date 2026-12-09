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
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\Install\ServiceStatusSubscriptionTables as SubscriptionTables;
use GlpiPlugin\Grcmanager\Install\ServiceStatusTables as Tables;
use GlpiPlugin\Grcmanager\NotificationTargetServiceStatus;
use GlpiPlugin\Grcmanager\ServiceStatus;
use GlpiPlugin\Grcmanager\ServiceStatusSubscription;
use GlpiPlugin\Grcmanager\Services\Continuity\ServiceStatusRules as Rules;
use Preference;

/**
 * Issue #1398 : abonnements à l'état des services et notification GLPI des changements d'état :
 * désactivés par défaut, limités aux services affichés des entités de la session, courriel mis en
 * file d'attente pour les abonnés qui voient encore le service, à chaque changement d'état
 * seulement. Données fictives ; aucun libellé traduit n'est comparé.
 */
final class ServiceStatusSubscriptionTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        global $CFG_GLPI, $DB;

        parent::setUp();
        $this->savedConfig = [
            'use_notifications'     => $CFG_GLPI['use_notifications'] ?? 0,
            'notifications_mailing' => $CFG_GLPI['notifications_mailing'] ?? 0,
        ];
        $DB->delete(SubscriptionTables::SUBSCRIPTIONS, ['id' => ['>', 0]]);
        $DB->delete(Tables::HISTORY, ['id' => ['>', 0]]);
        $DB->delete(Tables::STATUSES, ['id' => ['>', 0]]);
        $DB->delete('glpi_queuednotifications', ['itemtype' => ServiceStatus::class]);
        Config::deleteConfigurationValues(
            ServiceStatus::CONFIG_CONTEXT,
            array_merge(Tables::CONFIG_KEYS, SubscriptionTables::CONFIG_KEYS)
        );
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->savedConfig as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        Config::deleteConfigurationValues(ServiceStatus::CONFIG_CONTEXT, SubscriptionTables::CONFIG_KEYS);
        parent::tearDown();
    }

    private function process(string $name, int $entity = 0): int
    {
        $id = (int) (new BusinessProcess())->add(['name' => $name, 'entities_id' => $entity, 'is_recursive' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param list<int> $processes
     */
    private function enable(array $processes, bool $subscriptions = true): void
    {
        Config::setConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [
            ServiceStatus::ENABLED_KEY             => '1',
            ServiceStatus::PROCESSES_KEY           => Rules::encodeIds($processes),
            ServiceStatusSubscription::ENABLED_KEY => $subscriptions ? '1' : '0',
        ]);
    }

    /** Compte fictif, actif, avec un profil sans droit sur le plugin dans l'entité $entity. */
    private function person(string $firstname, int $entity, string $email): int
    {
        global $DB;

        $usersId = $this->createTestUser($firstname, 'Abonne1398');
        $DB->delete('glpi_profiles_users', ['users_id' => $usersId]);
        $profilesId = (int) (new \Profile())->add(['name' => 'Profil 1398 ' . $firstname, 'interface' => 'helpdesk']);
        $DB->insert('glpi_profiles_users', [
            'users_id' => $usersId, 'profiles_id' => $profilesId, 'entities_id' => $entity, 'is_recursive' => 0,
        ]);
        $DB->insert('glpi_useremails', ['users_id' => $usersId, 'email' => $email, 'is_default' => 1]);

        return $usersId;
    }

    private function queued(string $email): int
    {
        return countElementsInTable('glpi_queuednotifications', [
            'itemtype' => ServiceStatus::class, 'recipient' => $email,
        ]);
    }

    public function testDisabledByDefault(): void
    {
        $mail = $this->process('Mail service 1398');
        $this->enable([$mail], false);
        $this->assertTrue(ServiceStatus::isEnabled());
        $this->assertFalse(ServiceStatusSubscription::isEnabled());
        $this->assertSame([], ServiceStatusSubscription::availableServices());
        $this->assertFalse(ServiceStatusSubscription::subscribe((int) \Session::getLoginUserID(), $mail));
        $this->assertSame('', (new ServiceStatusSubscription())->getTabNameForItem(new Preference()));
        $this->assertFalse(ServiceStatusSubscription::mineData((int) \Session::getLoginUserID())['enabled']);
        $this->assertFalse(ServiceStatus::pageData()['subscriptions']);

        // Abonnements activés mais état des services désactivé : rien non plus.
        Config::setConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [ServiceStatus::ENABLED_KEY => '0']);
        Config::setConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [ServiceStatusSubscription::ENABLED_KEY => '1']);
        $this->assertFalse(ServiceStatusSubscription::isEnabled());
    }

    public function testSettingIsSavedWithTheServiceStatusBlock(): void
    {
        $mail = $this->process('Mail service 1398');
        ServiceStatus::saveSettings(['enabled' => '1', 'processes' => [$mail], 'subscriptions' => '1']);
        $this->assertTrue(ServiceStatusSubscription::isEnabled());
        $this->assertTrue(ServiceStatus::settingsData()['subscriptions']);
        ServiceStatus::saveSettings(['enabled' => '1', 'processes' => [$mail]]);
        $this->assertFalse(ServiceStatusSubscription::isSettingEnabled());
    }

    public function testSubscribeOnlyToTheShownServicesOfTheSessionEntities(): void
    {
        $other = $this->createTestEntity(0, 'Service subscription other entity 1398');
        $mine = $this->process('Mine 1398');
        $theirs = $this->process('Theirs 1398', $other);
        $hidden = $this->process('Not shown 1398');
        $this->enable([$mine, $theirs]);
        $usersId = (int) \Session::getLoginUserID();

        $this->assertFalse(ServiceStatusSubscription::subscribe($usersId, $hidden), 'Service non affiché.');
        $this->assertFalse(ServiceStatusSubscription::subscribe(0, $mine));

        $saved = [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']];
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        try {
            $this->assertSame([$mine], array_column(ServiceStatusSubscription::availableServices(), 'id'));
            $this->assertFalse(ServiceStatusSubscription::subscribe($usersId, $theirs), 'Entité non visible.');
            $this->assertTrue(ServiceStatusSubscription::subscribe($usersId, $mine));
            $this->assertTrue(ServiceStatusSubscription::subscribe($usersId, $mine), 'Rejouable.');
            $data = ServiceStatusSubscription::mineData($usersId);
            $this->assertSame(1, $data['count']);
            $this->assertSame([$mine], array_column($data['services'], 'id'));
            $this->assertTrue($data['services'][0]['subscribed']);
        } finally {
            [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']] = $saved;
        }
        $this->assertSame(1, countElementsInTable(SubscriptionTables::SUBSCRIPTIONS, ['users_id' => $usersId]));
        $this->assertSame([$mine], ServiceStatusSubscription::subscribedAmong($usersId, [$mine, $theirs]));

        $page = ServiceStatus::pageData();
        $this->assertTrue($page['subscriptions']);
        foreach ($page['services'] as $service) {
            $this->assertSame($service['id'] === $mine ? 1 : 0, $service['subscriber_count']);
            $this->assertSame($service['id'] === $mine, $service['subscribed']);
        }

        $this->assertTrue(ServiceStatusSubscription::unsubscribe($usersId, $mine));
        $this->assertFalse(ServiceStatusSubscription::isSubscribed($usersId, $mine));
        // Lire les pages n'écrit rien.
        ServiceStatusSubscription::mineData($usersId);
        ServiceStatus::pageData();
        $this->assertSame(0, countElementsInTable(SubscriptionTables::SUBSCRIPTIONS));
    }

    public function testEachChangeOfStateIsQueuedForTheSubscribersWhoStillSeeTheService(): void
    {
        global $CFG_GLPI, $DB;

        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        $child = $this->createTestEntity(0, 'Service subscription child entity 1398');
        $mail = $this->process('Mail service 1398', $child);
        $this->enable([$mail]);
        $reader = $this->person('Lecteur', $child, 'lecteur.1398@example.org');
        $moved = $this->person('Parti', $child, 'parti.1398@example.org');
        $this->person('Aucun', $child, 'aucun.1398@example.org');
        foreach ([$reader, $moved] as $usersId) {
            $DB->insert(SubscriptionTables::SUBSCRIPTIONS, [
                'users_id' => $usersId, Tables::PROCESS_FK => $mail, 'entities_id' => $child,
                'date_creation' => $_SESSION['glpi_currenttime'],
            ]);
        }
        // Profil déplacé dans l'entité racine, non récursif : ne voit plus le service.
        $DB->update('glpi_profiles_users', ['entities_id' => 0], ['users_id' => $moved]);
        $this->assertSame([$reader], ServiceStatusSubscription::recipients($mail));

        $this->assertTrue(ServiceStatus::changeStatus($mail, ['status' => Rules::OUTAGE, 'message' => 'Down 1398']));
        $this->assertSame(1, $this->queued('lecteur.1398@example.org'));
        $this->assertSame(0, $this->queued('parti.1398@example.org'));
        $this->assertSame(0, $this->queued('aucun.1398@example.org'), 'Pas abonné.');

        // Message seul modifié : personne n'est prévenu.
        $this->assertTrue(ServiceStatus::changeStatus($mail, ['status' => Rules::OUTAGE, 'message' => 'Still down']));
        $this->assertSame(1, $this->queued('lecteur.1398@example.org'));

        // Retour à l'état opérationnel : nouveau message.
        $this->assertTrue(ServiceStatus::changeStatus($mail, ['status' => Rules::OPERATIONAL]));
        $this->assertSame(2, $this->queued('lecteur.1398@example.org'));

        // Abonnements désactivés : plus aucun message.
        Config::setConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [ServiceStatusSubscription::ENABLED_KEY => '0']);
        $this->assertTrue(ServiceStatus::changeStatus($mail, ['status' => Rules::MAINTENANCE]));
        $this->assertSame(2, $this->queued('lecteur.1398@example.org'));
        $this->assertSame(0, $this->queued('aucun.1398@example.org'));
    }

    public function testTheNotificationAndItsTemplateAreInstalled(): void
    {
        $notification = new \Notification();
        $this->assertTrue($notification->getFromDBByCrit([
            'itemtype' => ServiceStatus::class, 'event' => ServiceStatusSubscription::EVENT,
        ]));
        $this->assertSame(1, countElementsInTable('glpi_notificationtargets', [
            'notifications_id' => $notification->getID(),
            'items_id'         => NotificationTargetServiceStatus::TARGET_SUBSCRIBERS,
        ]));
        $this->assertGreaterThan(0, countElementsInTable('glpi_notificationtemplates', [
            'itemtype' => ServiceStatus::class,
        ]));
        $this->assertArrayHasKey(
            ServiceStatusSubscription::EVENT,
            (new NotificationTargetServiceStatus(0, ServiceStatusSubscription::EVENT, new ServiceStatus()))->getEvents()
        );
    }
}
