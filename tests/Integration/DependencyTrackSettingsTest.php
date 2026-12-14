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
use GlpiPlugin\Grcmanager\DependencyTrack;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackClient as Client;
use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackConfig as Config;
use Ticket;

/**
 * Issue #1513 : connecteur Dependency-Track : droits de gestion et de création de ticket, tâche
 * automatique qui suit l'interrupteur, données du bloc de réglage sans la clé, un message par erreur.
 */
final class DependencyTrackSettingsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $profile = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profile = $_SESSION['glpiactiveprofile'] ?? [];
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profile;
        parent::tearDown();
    }

    public function testManagingNeedsTheUpdateRightAndTicketsTheTicketRight(): void
    {
        $this->assertTrue(DependencyTrack::canView());
        $this->assertTrue(DependencyTrack::canManage());
        $this->assertTrue(DependencyTrack::canTicket());

        $_SESSION['glpiactiveprofile'][Ticket::$rightname] = READ;
        $this->assertTrue(DependencyTrack::canManage());
        $this->assertFalse(DependencyTrack::canTicket(), 'pas de ticket sans le droit de créer');

        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        $this->assertTrue(DependencyTrack::canView());
        $this->assertFalse(DependencyTrack::canManage(), 'lecture seule : ni rattachement ni lecture manuelle');

        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = 0;
        $this->assertFalse(DependencyTrack::canView());
    }

    public function testTheAutomaticTaskFollowsTheSwitch(): void
    {
        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName(DependencyTrack::class, DependencyTrack::CRON_NAME));
        $id = $task->getID();

        DependencyTrack::syncCronState(false);
        $task->getFromDB($id);
        $this->assertSame(CronTask::STATE_DISABLE, (int) $task->fields['state']);
        $this->assertFalse(DependencyTrack::configData()['cron_active']);

        DependencyTrack::syncCronState(true);
        $task->getFromDB($id);
        $this->assertSame(CronTask::STATE_WAITING, (int) $task->fields['state']);
        $this->assertTrue(DependencyTrack::configData()['cron_active']);

        // Une lecture en cours n'est pas interrompue par la remise en service.
        $task->update(['id' => $id, 'state' => CronTask::STATE_RUNNING]);
        DependencyTrack::syncCronState(true);
        $task->getFromDB($id);
        $this->assertSame(CronTask::STATE_RUNNING, (int) $task->fields['state']);

        $this->assertSame([], DependencyTrack::cronInfo('phpu-1513-other'));
        $this->assertArrayHasKey('description', DependencyTrack::cronInfo(DependencyTrack::CRON_NAME));
    }

    public function testTheSettingsBlockNeverExposesTheKey(): void
    {
        $data = DependencyTrack::configData();
        $this->assertSame(Config::hasApiKey(), $data['has_key']);
        $this->assertArrayNotHasKey('api_key', $data);
        if (Config::hasApiKey()) {
            $this->assertStringNotContainsString(Config::apiKey(), (string) json_encode($data), 'jamais la clé');
        }
        $this->assertSame(Client::MIN_TIMEOUT, $data['timeout_min']);
        $this->assertSame(Client::MAX_TIMEOUT, $data['timeout_max']);
        $this->assertGreaterThanOrEqual($data['timeout_min'], $data['timeout']);
        $this->assertLessThanOrEqual($data['timeout_max'], $data['timeout']);
        $this->assertLessThanOrEqual($data['projects'], $data['unlinked']);
        $this->assertSame(DependencyTrack::errorLabels(), $data['error_labels']);
    }

    public function testEachClientErrorHasItsOwnMessage(): void
    {
        $codes = [
            Client::ERROR_CONFIG,
            Client::ERROR_UNAUTHORIZED,
            Client::ERROR_FORBIDDEN,
            Client::ERROR_NOT_FOUND,
            Client::ERROR_RATE_LIMITED,
            Client::ERROR_UNREACHABLE,
            Client::ERROR_INTERNAL,
            Client::ERROR_INVALID,
            Client::ERROR_STATUS,
            Client::ERROR_UNAVAILABLE,
        ];
        $labels = DependencyTrack::errorLabels();
        $this->assertSame($codes, array_keys($labels), 'toutes les erreurs du client ont un message');
        $this->assertSame(count($labels), count(array_unique($labels)));
        foreach ($codes as $code) {
            $this->assertSame($labels[$code], DependencyTrack::errorLabel($code));
        }
        $this->assertSame(
            $labels[Client::ERROR_STATUS],
            DependencyTrack::errorLabel('phpu-1513-unknown'),
            'erreur inconnue : réponse inattendue, jamais le code brut'
        );
    }
}
