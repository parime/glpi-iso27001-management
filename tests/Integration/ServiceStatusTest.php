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
use GlpiPlugin\Grcmanager\CrisisContinuity;
use GlpiPlugin\Grcmanager\Install\ServiceStatusTables as Tables;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\ServiceStatus;
use GlpiPlugin\Grcmanager\Services\Continuity\ServiceStatusRules as Rules;
use Problem;

/**
 * Issue #862 : état des services : désactivé par défaut, services affichés choisis dans les réglages,
 * changement d'état et historique, Problème résolu qui propose le retour à l'état opérationnel,
 * bandeau limité aux entités de la session, page en lecture qui n'écrit rien. Données fictives.
 */
final class ServiceStatusTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        Sections::reset();
        $DB->delete(Tables::HISTORY, ['id' => ['>', 0]]);
        $DB->delete(Tables::STATUSES, ['id' => ['>', 0]]);
        Config::deleteConfigurationValues(ServiceStatus::CONFIG_CONTEXT, Tables::CONFIG_KEYS);
    }

    protected function tearDown(): void
    {
        Sections::reset();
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
    private function enable(array $processes): void
    {
        Config::setConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [
            ServiceStatus::ENABLED_KEY   => '1',
            ServiceStatus::PROCESSES_KEY => Rules::encodeIds($processes),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function service(int $id): array
    {
        foreach (ServiceStatus::pageData()['services'] as $service) {
            if ($service['id'] === $id) {
                return $service;
            }
        }
        self::fail('Service absent de la page.');
    }

    public function testDisabledByDefaultWithoutTabNorBanner(): void
    {
        $mail = $this->process('Mail service test');
        $this->assertFalse(ServiceStatus::isEnabled());
        $this->assertFalse(ServiceStatus::getMenuContent());
        $this->assertNull(ServiceStatus::hubCard());
        $this->assertFalse(Sections::allowed(Sections::pages(CrisisContinuity::class)[ServiceStatus::class]));
        $this->assertFalse(ServiceStatus::changeStatus($mail, ['status' => Rules::OUTAGE]));
        $this->assertSame([], ServiceStatus::bannerData());
    }

    public function testEnabledTabStaysWithinTheTabLimit(): void
    {
        $this->enable([$this->process('Intranet test')]);
        Sections::reset();
        $this->assertTrue(Sections::allowed(Sections::pages(CrisisContinuity::class)[ServiceStatus::class]));
        $this->assertNotFalse(ServiceStatus::getMenuContent());
        $this->assertNotNull(ServiceStatus::hubCard());
        // Barre réelle : l'onglet « Vue d'ensemble » de la page parente compte aussi (parcours des pages).
        $this->assertLessThanOrEqual(Sections::MAX_PAGES, Sections::tabCount(CrisisContinuity::class) + 1);
    }

    public function testReadingThePageWritesNothingAndAServiceWithoutRowIsOperational(): void
    {
        $mail = $this->process('Mail service test');
        $this->enable([$mail]);
        $service = self::service($mail);
        $this->assertSame(Rules::OPERATIONAL, $service['status']);
        $this->assertSame([], $service['history']);
        $this->assertSame(0, countElementsInTable(Tables::STATUSES));
        $this->assertSame([], ServiceStatus::bannerData());
    }

    public function testChangingTheStateKeepsAHistoryAndShowsTheBanner(): void
    {
        $mail = $this->process('Mail service test');
        $other = $this->process('Not shown test');
        $this->enable([$mail]);

        $this->assertFalse(ServiceStatus::changeStatus($other, ['status' => Rules::OUTAGE]), 'Service non affiché.');
        $this->assertTrue(ServiceStatus::changeStatus($mail, [
            'status'  => Rules::OUTAGE,
            'message' => "Mail is down.\nWe are on it.",
        ]));
        $this->assertTrue(ServiceStatus::changeStatus($mail, ['status' => Rules::DEGRADED, 'message' => 'Slow']));
        // Même état, même message : rien de plus dans l'historique.
        $this->assertTrue(ServiceStatus::changeStatus($mail, ['status' => Rules::DEGRADED, 'message' => 'Slow']));

        $service = self::service($mail);
        $this->assertSame(Rules::DEGRADED, $service['status']);
        $this->assertSame('Slow', $service['message']);
        $this->assertCount(2, $service['history']);
        $this->assertSame('Mail is down. We are on it.', $service['history'][1]['message']);
        $this->assertNull($service['history'][1]['before_info'], 'Premier changement : pas d\'état avant.');
        $this->assertNotNull($service['history'][0]['before_info']);

        $banner = ServiceStatus::bannerData();
        $this->assertCount(1, $banner);
        $this->assertSame('Mail service test', $banner[0]['name']);
        $this->assertSame(Rules::DEGRADED, $banner[0]['status']);
        $this->assertSame(1, ServiceStatus::pageData()['disrupted']);
    }

    public function testBannerOnlyShowsTheServicesOfTheUserEntities(): void
    {
        $other = $this->createTestEntity(0, 'Service status other entity test');
        $mine = $this->process('Mine test');
        $theirs = $this->process('Theirs test', $other);
        $this->enable([$mine, $theirs]);
        $this->assertTrue(ServiceStatus::changeStatus($mine, ['status' => Rules::OUTAGE]));
        $this->assertTrue(ServiceStatus::changeStatus($theirs, ['status' => Rules::MAINTENANCE]));
        $this->assertCount(2, ServiceStatus::bannerData());
        // Pannes d'abord.
        $this->assertSame(Rules::OUTAGE, ServiceStatus::bannerData()[0]['status']);

        $saved = [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']];
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        try {
            $names = array_column(ServiceStatus::bannerData(), 'name');
            $this->assertSame(['Mine test'], $names);
            $this->assertFalse(ServiceStatus::changeStatus($theirs, ['status' => Rules::OPERATIONAL]));
            $this->assertSame([$mine], array_column(ServiceStatus::pageData()['services'], 'id'));
        } finally {
            [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']] = $saved;
        }
    }

    public function testSolvedProblemProposesBackToOperational(): void
    {
        global $DB;

        $mail = $this->process('Mail service test');
        $this->enable([$mail]);
        $problem = (int) (new Problem())->add([
            'name' => 'Mail outage test', 'content' => 'Fictitious outage', 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $problem);
        $this->assertTrue(ServiceStatus::changeStatus($mail, [
            'status' => Rules::OUTAGE, 'message' => 'Down', 'problems_id' => $problem,
        ]));
        $service = self::service($mail);
        $this->assertSame($problem, $service['problem']['id']);
        $this->assertFalse($service['propose_back'], 'Problème en cours : rien à proposer.');

        $DB->update('glpi_problems', ['status' => Problem::SOLVED], ['id' => $problem]);
        $service = self::service($mail);
        $this->assertTrue($service['propose_back']);
        // Rien n'est changé seul : le service reste en panne tant que personne ne confirme.
        $this->assertSame(Rules::OUTAGE, $service['status']);

        $this->assertTrue(ServiceStatus::backToOperational($mail));
        $service = self::service($mail);
        $this->assertSame(Rules::OPERATIONAL, $service['status']);
        $this->assertFalse($service['propose_back']);
        $this->assertSame($problem, $service['problem']['id'], 'Le Problème reste lié pour l\'historique.');
        $this->assertCount(2, $service['history']);
        $this->assertSame([], ServiceStatus::bannerData());
    }

    public function testSettingsKeepTheServicesOfOtherEntities(): void
    {
        $other = $this->createTestEntity(0, 'Service status hidden entity test');
        $mine = $this->process('Mine test');
        $theirs = $this->process('Theirs test', $other);
        $this->enable([$theirs]);

        $saved = [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']];
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        try {
            ServiceStatus::saveSettings(['enabled' => '1', 'processes' => [$mine, 999999]]);
        } finally {
            [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string']] = $saved;
        }
        $settings = ServiceStatus::settings();
        $this->assertTrue($settings['enabled']);
        $expected = [$mine, $theirs];
        sort($expected);
        // Service inexistant écarté, service d'une autre entité gardé.
        $this->assertSame($expected, $settings['processes']);

        ServiceStatus::saveSettings([]);
        $this->assertFalse(ServiceStatus::isEnabled());
    }
}
