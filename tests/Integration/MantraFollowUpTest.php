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
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\MantraTables;
use GlpiPlugin\Grcmanager\MantraAwareness;
use GlpiPlugin\Grcmanager\Services\Training\MantraConfig;
use GlpiPlugin\Grcmanager\Training;

/**
 * Issue #1513 (couverture) : suivi de la sensibilisation lue dans Mantra (issue #1203), une fois
 * les données synchronisées (MantraConnectorTest couvre la lecture de l'API). Synthèse et détail
 * limités aux entités de la session, détail par personne réservé au droit des données sensibles,
 * onglet de la fiche utilisateur seulement s'il y a des données visibles, tâche automatique qui
 * suit l'interrupteur du connecteur et ne lit rien tant qu'il n'est pas configuré.
 */
final class MantraFollowUpTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $north = 0;

    private int $south = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->session = $_SESSION;
        $this->north = $this->createTestEntity(0, 'PHPU-1513-NORTH-MT');
        $this->south = $this->createTestEntity(0, 'PHPU-1513-SOUTH-MT');
        // Données déjà synchronisées sur l'instance : écartées le temps du test (transaction annulée).
        $DB->delete(MantraTables::USERS, ['id' => ['>', 0]]);
        $_SESSION['glpiactive_entity'] = $this->north;
        $_SESSION['glpiactiveentities'] = [$this->north];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->north]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function follow(
        int $entity,
        int $usersId,
        string $status,
        int $subscribed,
        int $done,
        string $id = ''
    ): void {
        global $DB;

        $DB->insert(MantraTables::USERS, [
            'entities_id' => $entity, 'is_recursive' => 0, 'users_id' => $usersId,
            'identifier' => $id !== '' ? $id : 'phpu1513-' . $usersId . '@example.test',
            'status' => $status, 'subscribed_count' => $subscribed, 'completed_subscribed_count' => $done,
            'completed_count' => $done, 'last_activity_date' => '2026-01-10',
        ]);
    }

    public function testSummaryAndDetailOnlyCoverTheSession(): void
    {
        $late = $this->createTestUser('Phpu1513', 'Late');
        $fine = $this->createTestUser('Phpu1513', 'Fine');
        $away = $this->createTestUser('Phpu1513', 'Away');
        $this->follow($this->north, $late, 'drop_off', 4, 1);
        $this->follow($this->north, $fine, 'on_track', 4, 3);
        $this->follow($this->north, 0, 'not_set_up', 0, 0, 'phpu1513-unknown@example.test');
        $this->follow($this->south, $away, 'not_started', 10, 0);

        $summary = MantraAwareness::summary();
        $this->assertSame(2, $summary['matched']);
        $this->assertSame(1, $summary['unmatched']);
        $this->assertSame(50.0, $summary['rate'], '(1 + 3) / (4 + 4), le Sud ne compte pas');
        $counts = array_column($summary['statuses'], 'count', 'key');
        $this->assertSame(['on_track' => 1, 'not_started' => 0, 'drop_off' => 1, 'not_set_up' => 0], $counts);

        $_SESSION['glpiactiveprofile'][Installer::SENSITIVE_RIGHT] = READ;
        $detail = MantraAwareness::detailRows();
        $this->assertCount(1, $detail['follow'], 'seule la personne en décrochage est à accompagner');
        $infos = MantraAwareness::statusInfos();
        $this->assertSame('drop_off', array_search($detail['follow'][0]['status'], $infos, true));
        $this->assertSame(25.0, $detail['follow'][0]['rate']);
        $this->assertSame(['phpu1513-unknown@example.test'], $detail['unmatched']);

        // Sans le droit des données sensibles : ni personnes, ni adresses non rapprochées.
        $_SESSION['glpiactiveprofile'][Installer::SENSITIVE_RIGHT] = 0;
        $this->assertSame(['follow' => [], 'unmatched' => []], MantraAwareness::detailRows());
        $data = MantraAwareness::pageData();
        $this->assertFalse($data['can_detail']);
        $this->assertSame([], $data['detail']['follow']);
        $this->assertSame(2, $data['summary']['matched']);
    }

    public function testTheUserTabOnlyShowsVisibleData(): void
    {
        global $DB;

        $followed = $this->createTestUser('Phpu1513', 'Followed');
        $other = $this->createTestUser('Phpu1513', 'Other');
        $this->follow($this->north, $followed, 'on_track', 2, 2);
        $this->follow($this->south, $other, 'on_track', 2, 2);

        $DB->insert(Training::getTable(), [
            'title' => 'PHPU-1513-LESSON-01', 'entities_id' => $this->north, 'is_recursive' => 0,
        ]);
        $trainingId = (int) $DB->insertId();
        $DB->insert(MantraTables::LINKS, [
            'kind' => MantraAwareness::KIND_LESSON, 'external_key' => 'phpu1513-' . $trainingId,
            'items_id' => $trainingId,
        ]);
        $DB->insert(Training::PARTICIPANTS_TABLE, [
            'plugin_grcmanager_trainings_id' => $trainingId, 'users_id' => $followed,
            'completion_status' => 'completed', 'assessment_result' => 'passed', 'score' => 90,
            'completion_date' => '2026-01-05',
        ]);

        $data = MantraAwareness::userData($followed);
        $this->assertIsArray($data);
        $this->assertSame(100.0, $data['rate']);
        $this->assertSame(['PHPU-1513-LESSON-01'], array_column($data['lessons'], 'title'));
        $this->assertSame('completed', $data['lessons'][0]['status']);
        $this->assertSame(90.0, $data['lessons'][0]['score']);
        $this->assertNotSame('', (new MantraAwareness())->getTabNameForItem(\User::getById($followed)));

        // Personne d'une autre entité ou sans suivi : pas d'onglet.
        $this->assertNull(MantraAwareness::userData($other));
        $this->assertSame('', (new MantraAwareness())->getTabNameForItem(\User::getById($other)));
        $this->assertNull(MantraAwareness::userData(0));

        $rows = MantraAwareness::trainingRows();
        $this->assertSame(['PHPU-1513-LESSON-01'], array_column($rows, 'title'));
        $this->assertSame(1, $rows[0]['done']);
        $this->assertSame(100.0, $rows[0]['rate']);

        // Sans le droit du suivi des personnes : rien.
        $_SESSION['glpiactiveprofile'][MantraAwareness::RIGHTNAME] = 0;
        $this->assertNull(MantraAwareness::userData($followed));
        $this->assertSame('', (new MantraAwareness())->getTabNameForItem(\User::getById($followed)));
    }

    public function testTheAutomaticActionFollowsTheConnectorSwitch(): void
    {
        MantraAwareness::syncCron(false);
        $this->assertFalse(MantraAwareness::cronState()['active']);

        MantraAwareness::syncCron(true, 3600);
        $state = MantraAwareness::cronState();
        $this->assertTrue($state['active']);
        $this->assertSame(3600, $state['frequency']);
        $this->assertStringContainsString('crontask.form.php', $state['url']);

        // Fréquence hors liste : valeur par défaut.
        MantraAwareness::syncCron(true, 12345);
        $this->assertSame(86400, MantraAwareness::cronState()['frequency']);

        $this->assertArrayHasKey('description', MantraAwareness::cronInfo(MantraAwareness::CRON_NAME));
        $this->assertSame([], MantraAwareness::cronInfo('PHPU-1513-other'));

        // Connecteur désactivé : la tâche ne lit rien et ne compte aucun volume.
        \Config::setConfigurationValues(MantraConfig::CONTEXT, [MantraConfig::ENABLED_KEY => 0]);
        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName(MantraAwareness::class, MantraAwareness::CRON_NAME));
        $this->assertSame(0, MantraAwareness::cronMantrasync($task));
    }

    public function testEveryErrorCodeHasItsOwnExplanation(): void
    {
        $reflection = new \ReflectionClass(\GlpiPlugin\Grcmanager\Services\Training\MantraClient::class);
        $codes = array_values(array_filter(
            $reflection->getConstants(),
            static fn ($value, string $name): bool => str_starts_with($name, 'ERROR_') && is_string($value),
            ARRAY_FILTER_USE_BOTH
        ));
        // Code HTTP inattendu : message générique, comme un code inconnu.
        $generic = \GlpiPlugin\Grcmanager\Services\Training\MantraClient::ERROR_STATUS;
        $this->assertSame(MantraAwareness::errorLabel('PHPU-1513-unknown'), MantraAwareness::errorLabel($generic));
        $codes = array_values(array_diff($codes, [$generic]));
        $this->assertNotEmpty($codes);
        $messages = array_map([MantraAwareness::class, 'errorLabel'], $codes);
        $this->assertCount(count(array_unique($codes)), array_unique($messages));
        $this->assertNotContains(MantraAwareness::errorLabel('PHPU-1513-unknown'), $messages);
        $this->assertSame(['lessons', 'users', 'progress', 'simulations'], array_keys(MantraAwareness::stepLabels()));
    }
}
