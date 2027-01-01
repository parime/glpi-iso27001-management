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

use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\ConnectorAlertBlock;
use GlpiPlugin\Grcmanager\ConnectorAlert;
use GlpiPlugin\Grcmanager\ConnectorHealth;
use GlpiPlugin\Grcmanager\Install\ConnectorAlertTables as Tables;
use GlpiPlugin\Grcmanager\MantraAwareness;
use GlpiPlugin\Grcmanager\NotificationTargetConnectorAlert;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;

/**
 * Notification au premier échec d'un connecteur, puis à son retour à la normale. Bilans écrits directement, aucun
 * appel réseau ; assertions sur des nombres et des codes, jamais sur des textes traduits.
 */
final class ConnectorAlertTest extends GrcmanagerIntegrationTestCase
{
    private const DATE = '2026-05-04 10:00:00';

    private const MAIL = 'connecteur@example.test';

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var array<string, mixed> */
    private array $savedConfig = [];

    private int $profile = 0;

    private int $user = 0;

    protected function setUp(): void
    {
        global $CFG_GLPI, $DB;

        parent::setUp();
        $this->savedSession = $_SESSION;
        foreach (
            [
                'use_notifications' => 1, 'notifications_mailing' => 1,
                'admin_email' => 'glpi@example.test', 'from_email' => 'glpi@example.test',
            ] as $key => $value
        ) {
            $this->savedConfig[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        $DB->delete(Tables::TABLE, ['id' => ['>', 0]]);
        $DB->delete('glpi_queuednotifications', ['itemtype' => ConnectorAlert::class]);

        // Destinataire : un profil propre au test, ajouté aux deux notifications.
        $this->profile = (int) (new \Profile())->add(['name' => 'PhpUnitDemo connecteur', 'interface' => 'central']);
        $this->user = (int) (new \User())->add(['name' => 'phpunitdemo-connecteur']);
        $this->assertGreaterThan(0, $this->user);
        (new \UserEmail())->add(['users_id' => $this->user, 'email' => self::MAIL, 'is_default' => 1]);
        $this->rights([SectionRights::ASSET => READ, 'computer' => READ]);
        foreach ([ConnectorAlert::EVENT_FAILURE, ConnectorAlert::EVENT_RECOVERED] as $event) {
            $notification = new \Notification();
            $this->assertTrue($notification->getFromDBByCrit([
                'itemtype' => ConnectorAlert::class, 'event' => $event,
            ]), 'Notification créée à l\'installation.');
            (new \NotificationTarget())->add([
                'notifications_id' => $notification->getID(),
                'type' => \Notification::PROFILE_TYPE, 'items_id' => $this->profile,
            ]);
        }
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->savedConfig as $key => $value) {
            $CFG_GLPI[$key] = $value;
        }
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /** @param array<string, int> $rights */
    private function rights(array $rights, int $entity = 0): void
    {
        global $DB;

        $DB->delete('glpi_profilerights', ['profiles_id' => $this->profile]);
        foreach ($rights as $name => $value) {
            $DB->insert('glpi_profilerights', [
                'profiles_id' => $this->profile, 'name' => $name, 'rights' => $value,
            ]);
        }
        $DB->delete('glpi_profiles_users', ['users_id' => $this->user]);
        (new \Profile_User())->add([
            'users_id' => $this->user, 'profiles_id' => $this->profile, 'entities_id' => $entity, 'is_recursive' => 0,
        ]);
    }

    private function kuma(string $error, bool $enabled = true, int $entity = 0, string $date = self::DATE): void
    {
        $this->assertTrue(UptimeKumaConfig::save(
            'https://status.example.test/',
            'cle-' . 'fictive',
            false,
            '',
            $entity,
            $enabled
        )['saved']);
        UptimeKumaConfig::saveLastRead($date === '' ? [] : ['date' => $date, 'error' => $error]);
    }

    private function sent(string $event = ''): int
    {
        return countElementsInTable('glpi_queuednotifications', [
            'itemtype' => ConnectorAlert::class, 'recipient' => self::MAIL,
        ] + ($event === '' ? [] : ['event' => $event]));
    }

    private function alert(): ConnectorAlert
    {
        $alert = new ConnectorAlert();
        $this->assertTrue($alert->getFromDBByCrit(['source_key' => 'kuma']));

        return $alert;
    }

    public function testOneMessagePerFailureAndOneWhenItWorksAgain(): void
    {
        $this->kuma('');
        ConnectorAlert::checkReadings();
        $this->assertSame(0, $this->sent());

        $this->kuma('auth');
        $this->assertCount(1, ConnectorAlert::checkReadings()['failed']);
        $this->assertSame(1, $this->sent(ConnectorAlert::EVENT_FAILURE));
        $this->assertArrayHasKey('kuma', ConnectorAlert::ongoing());

        // Même panne, puis autre raison : rien de plus.
        ConnectorAlert::checkReadings();
        $this->kuma('network');
        ConnectorAlert::checkReadings();
        // Réglage enregistré, pas encore relu : la panne n'est pas finie.
        $this->kuma('', true, 0, '');
        ConnectorAlert::checkReadings();
        $this->assertSame(1, $this->sent());

        $this->kuma('');
        $this->assertCount(1, ConnectorAlert::checkReadings()['recovered']);
        ConnectorAlert::checkReadings();
        $this->assertSame(1, $this->sent(ConnectorAlert::EVENT_RECOVERED));
        $this->assertSame(2, $this->sent());
        $this->assertArrayNotHasKey('kuma', ConnectorAlert::ongoing());

        $this->kuma('auth');
        ConnectorAlert::checkReadings();
        $this->assertSame(2, $this->sent(ConnectorAlert::EVENT_FAILURE), 'Nouvelle panne : signalée.');
        $this->assertNull($this->alert()->fields['date_recovery']);
    }

    /** L'action automatique n'a ni profil, ni entité active : elle lit tout, une personne non. */
    public function testReadingsAreFoundWithoutSessionAndStayHiddenFromAPerson(): void
    {
        $hidden = $this->createTestEntity(0, 'PhpUnitDemo ' . uniqid());
        $this->rights([SectionRights::ASSET => READ, 'computer' => READ], $hidden);
        $this->kuma('auth', true, $hidden);
        unset($_SESSION['glpiactiveprofile']);
        $_SESSION['glpiactiveentities'] = [];
        $_SESSION['glpiactiveentities_string'] = '';

        $this->assertCount(1, ConnectorAlert::checkReadings()['failed']);
        $this->assertSame(1, $this->sent());
        $this->assertSame($hidden, (int) $this->alert()->fields['entities_id']);

        $_SESSION['glpiactiveprofile'] = $this->savedSession['glpiactiveprofile'];
        $_SESSION['glpiactiveentities'] = [0 => 0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $this->assertNotContains('kuma', array_column(ConnectorHealth::rows(), 'key'));
        $this->assertArrayHasKey('kuma', ConnectorHealth::automaticReadings());
    }

    public function testARecipientNeedsTheRightsOfThePageInTheEntity(): void
    {
        $this->rights([SectionRights::ASSET => READ]);
        $this->kuma('auth');
        ConnectorAlert::checkReadings();
        $this->assertSame(0, $this->sent(), 'Sans la lecture des ordinateurs.');

        $target = \NotificationTarget::getInstance($this->alert(), ConnectorAlert::EVENT_FAILURE);
        $this->assertInstanceOf(NotificationTargetConnectorAlert::class, $target);
        $infos = ['users_id' => $this->user, 'email' => self::MAIL];
        $this->assertFalse($target->validateSendTo(ConnectorAlert::EVENT_FAILURE, $infos));
        $this->assertFalse($target->validateSendTo(ConnectorAlert::EVENT_FAILURE, ['email' => self::MAIL]));
        $this->rights([SectionRights::ASSET => READ, 'computer' => READ]);
        $this->assertTrue($target->validateSendTo(ConnectorAlert::EVENT_FAILURE, $infos));
        $other = $this->createTestEntity(0, 'PhpUnitDemo ' . uniqid());
        $this->rights([SectionRights::ASSET => READ, 'computer' => READ], $other);
        $this->assertFalse($target->validateSendTo(ConnectorAlert::EVENT_FAILURE, $infos), 'Autre entité.');
    }

    /** Les droits exigés d'un destinataire sont ceux de la page : tous nécessaires, et suffisants. */
    public function testPageRightsMatchThePages(): void
    {
        $groups = (new \ReflectionMethod(ConnectorHealth::class, 'groups'))->invoke(null);
        $canView = new \ReflectionMethod(ConnectorHealth::class, 'canView');
        foreach ($groups as $group => $page) {
            $rights = ConnectorHealth::pageRights($group);
            $this->assertNotSame([], $rights, $group);
            $_SESSION['glpiactiveprofile'] = ['interface' => 'central'] + $rights;
            $this->assertTrue($canView->invoke(null, $page), $group);
            foreach (array_keys($rights) as $name) {
                $_SESSION['glpiactiveprofile'] = [$name => 0, 'interface' => 'central'] + $rights;
                $this->assertFalse($canView->invoke(null, $page), $group . ' sans ' . $name);
            }
            $this->assertStringStartsWith('/plugins/grcmanager/front/', ConnectorHealth::pagePath($group));
        }
        $this->assertSame([], ConnectorHealth::pageRights('inconnu'));
        $this->assertSame('', ConnectorHealth::pagePath('inconnu'));
        $this->assertSame([MantraAwareness::RIGHTNAME => READ], ConnectorHealth::pageRights('mantra'));
        $this->assertSame([SecurityIncidentEdrImport::RIGHTNAME => READ], ConnectorHealth::pageRights('edr'));
    }

    public function testStoppedOrRemovedConnectorsAreForgottenWithoutAMessage(): void
    {
        $this->kuma('auth', false);
        ConnectorAlert::checkReadings();
        $this->assertSame(0, $this->sent(), 'Lecture automatique arrêtée.');

        $this->kuma('auth');
        ConnectorAlert::checkReadings();
        $this->assertTrue(UptimeKumaConfig::save('', '', true, '', 0, false)['saved']);
        ConnectorAlert::checkReadings();
        $this->assertSame(1, $this->sent());
        $this->assertSame(0, countElementsInTable(Tables::TABLE, ['source_key' => 'kuma']));
    }

    public function testAFailureWaitsForTheNotificationsOfGlpi(): void
    {
        global $CFG_GLPI;

        $CFG_GLPI['use_notifications'] = 0;
        $this->kuma('auth');
        $this->assertSame([], ConnectorAlert::checkReadings()['failed']);
        $CFG_GLPI['use_notifications'] = 1;
        ConnectorAlert::checkReadings();
        $this->assertSame(1, $this->sent());
    }

    public function testTheMessageHasTheReasonButNoAddressNorSecret(): void
    {
        $this->kuma('auth');
        ConnectorAlert::checkReadings();
        foreach ([ConnectorAlert::EVENT_FAILURE, ConnectorAlert::EVENT_RECOVERED] as $event) {
            $target = \NotificationTarget::getInstance($this->alert(), $event);
            $this->assertInstanceOf(NotificationTargetConnectorAlert::class, $target);
            $target->addDataForTemplate($event);
            $this->assertStringEndsWith('/front/uptimekuma.php', $target->data['##connector.url##']);
            $this->assertNotSame('', $target->data['##connector.reasons##']);
            $this->assertNotSame('', $target->data['##connector.advice##']);
            $all = implode(' ', array_filter($target->data, 'is_string'));
            $this->assertStringNotContainsString('status.example.test', $all);
            $this->assertStringNotContainsString('cle-fictive', $all);
        }
        global $DB;
        $mail = $DB->request(['FROM' => 'glpi_queuednotifications', 'WHERE' => [
            'itemtype' => ConnectorAlert::class, 'recipient' => self::MAIL,
        ]])->current();
        $this->assertStringContainsString('Uptime Kuma', $mail['name']);
        $this->assertStringNotContainsString('##', $mail['name'] . $mail['body_text'], 'Aucune balise restante.');
    }

    public function testTheSwitchDrivesTheAutomaticAction(): void
    {
        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName(ConnectorAlert::class, ConnectorAlert::CRON_NAME));
        ConnectorAlert::setEnabled(false);
        $this->kuma('auth');
        $this->assertSame(0, ConnectorAlert::cronConnectoralert($task));
        $this->assertSame(0, $this->sent());

        $this->assertTrue(ConnectorAlert::setEnabled(true));
        $task->getFromDB($task->getID());
        $this->assertSame(CronTask::STATE_WAITING, (int) $task->fields['state']);
        $this->assertSame(1, ConnectorAlert::cronConnectoralert($task));
        $this->assertSame(0, ConnectorAlert::cronConnectoralert($task));
        $html = TemplateRenderer::getInstance()->render(
            ConnectorAlertBlock::template(),
            ConnectorAlertBlock::data() + ['csrf_token' => 'x', 'can_edit_config' => true]
        );
        $this->assertStringContainsString('data-grc-connector-alert="on"', $html);
        $this->assertStringContainsString('name="save_connector_alert"', $html);

        ConnectorAlert::setEnabled(false);
        $task->getFromDB($task->getID());
        $this->assertSame(CronTask::STATE_DISABLE, (int) $task->fields['state']);
        $this->assertSame([], ConnectorAlert::ongoing(), 'Pannes oubliées à l\'arrêt.');
        $html = TemplateRenderer::getInstance()->render(
            ConnectorAlertBlock::template(),
            ConnectorAlertBlock::data() + ['csrf_token' => 'x', 'can_edit_config' => false]
        );
        $this->assertStringContainsString('data-grc-connector-alert="off"', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertNotSame([], ConnectorAlert::cronInfo(ConnectorAlert::CRON_NAME));
        $this->assertSame([], ConnectorAlert::cronInfo('autre'));
    }
}
