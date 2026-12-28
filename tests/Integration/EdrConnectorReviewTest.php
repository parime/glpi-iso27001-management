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
use CronTask;
use GLPIKey;
use GlpiPlugin\Grcmanager\CrowdStrikeFalconAlert;
use GlpiPlugin\Grcmanager\EsetProtectAlert;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SentinelOneAlert;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconConfig;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneClient;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConnections;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneConfig;
use GlpiPlugin\Grcmanager\SophosCentralAlert;
use GlpiPlugin\Grcmanager\TrendVisionOneAlert;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Issue #1513 (couverture) : écran de vérification des alertes EDR (ESET PROTECT, Sophos Central,
 * SentinelOne), lecture à la demande et tâche automatique. Les propositions ne sont montrées que
 * dans les entités de la session ; un lien de console qui n'est pas en HTTP(S) n'est jamais repris ;
 * sans connecteur configuré, rien n'est lu ni appelé ; le secret du connecteur n'apparaît jamais
 * dans les données de l'écran de réglage ; une adresse interne est refusée sans appel réseau.
 * Assertions sur des nombres et des codes, jamais sur des textes traduits.
 */
final class EdrConnectorReviewTest extends GrcmanagerIntegrationTestCase
{
    private const SECRET = 'PHPU-1513-secret-value-never-shown';

    /** @var array<string, mixed> */
    private array $session = [];

    /** @var array<string, string> */

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /**
     * Classe du connecteur, réglages « configuré » (secret chiffré), réglages « vide », tâche.
     *
     * @return array<string, array{0: class-string, 1: array<string, string>, 2: array<string, string>, 3: string}>
     */
    public static function connectors(): array
    {
        return [
            'ESET PROTECT' => [
                EsetProtectAlert::class,
                [EsetProtectConfig::USERNAME_KEY => 'phpu-1513@example.test', EsetProtectConfig::PASSWORD_KEY => '*'],
                [
                    EsetProtectConfig::USERNAME_KEY => '', EsetProtectConfig::PASSWORD_KEY => '',
                    EsetProtectConfig::ENABLED_KEY => '1',
                ],
                'cronEsetprotect',
            ],
            'CrowdStrike Falcon' => [
                CrowdStrikeFalconAlert::class,
                [
                    CrowdStrikeFalconConfig::CLIENT_ID_KEY => 'phpu-1513-client',
                    CrowdStrikeFalconConfig::SECRET_KEY    => '*',
                ],
                [
                    CrowdStrikeFalconConfig::CLIENT_ID_KEY => '', CrowdStrikeFalconConfig::SECRET_KEY => '',
                    CrowdStrikeFalconConfig::ENABLED_KEY => '1',
                ],
                'cronCrowdstrikefalcon',
            ],
            'Sophos Central' => [
                SophosCentralAlert::class,
                [SophosCentralConfig::CLIENT_ID_KEY => 'phpu-1513-client', SophosCentralConfig::SECRET_KEY => '*'],
                [
                    SophosCentralConfig::CLIENT_ID_KEY => '', SophosCentralConfig::SECRET_KEY => '',
                    SophosCentralConfig::ENABLED_KEY => '1',
                ],
                'cronSophoscentral',
            ],
            'Trend Vision One' => [
                TrendVisionOneAlert::class,
                [TrendVisionOneConfig::API_KEY => '*'],
                [TrendVisionOneConfig::API_KEY => '', TrendVisionOneConfig::ENABLED_KEY => '1'],
                'cronTrendvisionone',
            ],
            'SentinelOne' => [
                SentinelOneAlert::class,
                // Issue #1797 : réglages d'une connexion (clés « s1: », voir configure()).
                ['s1:url' => 'https://phpu-1513.sentinelone.net', 's1:token' => '*'],
                ['s1:url' => '', 's1:token' => '', 's1:active' => '1'],
                'cronSentinelone',
            ],
        ];
    }

    /**
     * @param array<string, string> $values '*' : secret de test chiffré comme le fait la page de réglage
     */
    private function configure(array $values): void
    {
        global $DB;

        // Issue #1797 : SentinelOne se règle par connexion ; une seule pendant le test.
        $s1 = [];
        foreach ($values as $key => $value) {
            if (str_starts_with($key, 's1:')) {
                $s1[substr($key, 3)] = $value;
                unset($values[$key]);
            }
        }
        if ($s1 !== []) {
            $DB->delete(SentinelOneConnections::TABLE, ['id' => ['>', 0]]);
            if (($s1['url'] ?? '') !== '' || ($s1['token'] ?? '') !== '') {
                SentinelOneConnections::save(
                    0,
                    'PHPU-1513',
                    (string) ($s1['url'] ?? ''),
                    ($s1['token'] ?? '') === '*' ? self::SECRET : (string) ($s1['token'] ?? ''),
                    false,
                    0,
                    ($s1['active'] ?? '1') === '1'
                );
            }
            if ($values === []) {
                return;
            }
        }
        foreach ($values as $key => $value) {
            if ($value === '*') {
                $values[$key] = (string) (new GLPIKey())->encrypt(self::SECRET);
            }
        }
        \Config::setConfigurationValues('plugin:grcmanager', $values);
    }

    /**
     * @param class-string $class
     */
    private function proposal(string $class, string $id, int $entityId, array $extra = []): int
    {
        global $DB;

        $DB->insert($class::getTable(), $extra + [
            'external_id'   => $id,
            'kind'          => 'alert',
            'name'          => $id,
            'detected_at'   => '2026-01-15 10:00:00',
            'severity'      => 'major',
            'hostname'      => 'PHPU-1513-HOST',
            'username'      => 'PHPU-1513-user',
            'agent_id'      => 'phpu-1513-agent',
            'entities_id'   => $entityId,
            'data'          => '{}',
            'status'        => 'pending',
            'date_creation' => '2026-01-15 10:00:00',
            'date_mod'      => '2026-01-15 10:00:00',
        ]);

        return (int) $DB->insertId();
    }

    /**
     * Tâche automatique sans ligne en base : son journal n'écrit rien, son volume reste lisible.
     */
    private function task(): CronTask
    {
        return new CronTask();
    }

    private function volume(CronTask $task): int
    {
        return (int) (new \ReflectionProperty(CronTask::class, 'volume'))->getValue($task);
    }

    /** @return list<mixed> */
    private function messages(int $level): array
    {
        return (array) ($_SESSION['MESSAGE_AFTER_REDIRECT'][$level] ?? []);
    }

    /**
     * @param class-string $class
     * @param array<string, string> $configured
     * @param array<string, string> $empty
     */
    #[DataProvider('connectors')]
    public function testNothingToReviewWithoutConnectorNorProposal(
        string $class,
        array $configured,
        array $empty,
        string $cron
    ): void {
        global $DB;

        $this->configure($empty);
        $DB->delete($class::getTable(), ['id' => ['>', 0]]);
        $this->assertNull($class::reviewData());

        // Connecteur configuré : la carte s'affiche même sans proposition.
        $this->configure($configured);
        $data = $class::reviewData();
        $this->assertIsArray($data);
        $this->assertSame(0, $data['total']);
        $this->assertSame([], $data['rows']);
        $this->assertTrue($data['can_fetch'], 'lecture à la demande offerte au gestionnaire de la configuration');
    }

    /**
     * @param class-string $class
     * @param array<string, string> $configured
     * @param array<string, string> $empty
     */
    #[DataProvider('connectors')]
    public function testOnlyPendingProposalsOfTheSessionEntitiesAreShown(
        string $class,
        array $configured,
        array $empty,
        string $cron
    ): void {
        global $DB;

        $this->configure($empty);
        $DB->delete($class::getTable(), ['id' => ['>', 0]]);
        $foreign = $this->createTestEntity(0, 'PHPU-1513 EDR foreign');
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $computerId = (int) (new Computer())->add(['name' => 'PHPU-1513-HOST', 'entities_id' => 0]);

        $mine = $this->proposal($class, 'phpu-1513-mine', 0, [
            'computers_id' => $computerId,
            'data'         => (string) json_encode(['console_url' => 'javascript:alert(1)']),
        ]);
        $linked = $this->proposal($class, 'phpu-1513-console', 0, [
            'detected_at' => '2026-01-14 10:00:00',
            'data'        => (string) json_encode(['console_url' => 'https://console.example.test/alert/1']),
        ]);
        $this->proposal($class, 'phpu-1513-foreign', $foreign);
        $this->proposal($class, 'phpu-1513-done', 0, ['status' => 'imported']);

        $data = $class::reviewData();
        $this->assertIsArray($data);
        $this->assertSame(2, $data['total'], 'ni l\'autre entité ni la proposition déjà importée');
        $this->assertSame([$mine, $linked], array_column($data['rows'], 'id'), 'plus récentes d\'abord');
        $this->assertSame('', $data['rows'][0]['console_url'], 'lien non HTTP(S) jamais repris');
        $this->assertSame('https://console.example.test/alert/1', $data['rows'][1]['console_url']);
        $this->assertStringContainsString('id=' . $computerId, $data['rows'][0]['computer_url']);
        $this->assertSame('', $data['rows'][1]['computer_url']);
        $this->assertNotSame('', $data['config_url']);
        $this->assertFalse($data['can_fetch'], 'connecteur non configuré : pas de lecture');

        // Sans le droit de modifier la configuration : ni lien vers les réglages, ni lecture.
        $this->configure($configured);
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = READ;
        $data = $class::reviewData();
        $this->assertSame('', $data['config_url']);
        $this->assertFalse($data['can_fetch']);
    }

    /**
     * @param class-string $class
     * @param array<string, string> $configured
     * @param array<string, string> $empty
     */
    #[DataProvider('connectors')]
    public function testNothingIsReadWhileTheConnectorIsNotConfigured(
        string $class,
        array $configured,
        array $empty,
        string $cron
    ): void {
        $this->configure($empty);
        $task = $this->task();
        $this->assertSame(0, $class::$cron($task));
        $this->assertSame(0, $this->volume($task));

        // Connecteur désactivé mais configuré : la tâche ne lit rien non plus.
        $this->configure($configured + [array_key_last($empty) => '0']);
        $this->assertSame(0, $class::$cron($task));
        $this->assertSame(0, $this->volume($task));

        // Lecture à la demande sans réglage : une erreur, aucun appel.
        $this->configure($empty);
        $before = count($this->messages(ERROR));
        $class::fetchNow();
        $this->assertCount($before + 1, $this->messages(ERROR));
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);

        $this->assertNotSame('', $class::cronInfo($class::cronName())['description'] ?? '');
        $this->assertSame([], $class::cronInfo('phpu-1513-unknown'));
    }

    /**
     * @param class-string $class
     * @param array<string, string> $configured
     * @param array<string, string> $empty
     */
    #[DataProvider('connectors')]
    public function testTheSecretIsNeverInTheSettingsData(
        string $class,
        array $configured,
        array $empty,
        string $cron
    ): void {
        $this->configure($configured);
        $encrypted = str_starts_with((string) array_key_last($configured), 's1:')
            ? (string) (SentinelOneConnections::all()[0]['api_token'] ?? '')
            : (string) \Config::getConfigurationValues('plugin:grcmanager', [array_key_last($configured)])[
                array_key_last($configured)
            ];
        $this->assertNotSame('', $encrypted);

        $data = $class::configData();
        $this->assertTrue($data['configured']);
        $encoded = (string) json_encode($data);
        $this->assertStringNotContainsString(self::SECRET, $encoded);
        $this->assertStringNotContainsString($encrypted, $encoded);
        $task = new CronTask();
        if ($task->getFromDBbyName($class, $class::cronName())) {
            $this->assertStringContainsString('id=' . $task->getID(), $data['cron_url']);
        }

        // Chaque code d'erreur a son message ; seule l'erreur HTTP générique reprend le message par défaut.
        $labels = array_map([$class, 'errorLabel'], $class::ERROR_CODES);
        $this->assertNotContains('', $labels);
        $this->assertGreaterThanOrEqual(count($labels) - 1, count(array_unique($labels)));
        $this->assertSame('', $class::errorLabel(''));
        $this->assertNotSame('', $class::errorLabel('phpu-1513-unknown'));
        $this->assertArrayHasKey(array_key_first($data['step_labels']), $data['step_labels']);
        $this->assertSame(array_values($class::ERROR_CODES), array_keys($data['error_labels']));
    }

    public function testAnInternalConsoleAddressIsRefusedWithoutAnyCall(): void
    {
        global $DB;

        $DB->delete(SentinelOneAlert::getTable(), ['id' => ['>', 0]]);
        \GlpiPlugin\Grcmanager\Compat\Http::setAllowPrivateNetworks(false);
        $this->configure(['s1:active' => '1', 's1:url' => 'https://127.0.0.1:9', 's1:token' => '*']);

        // Tâche automatique : refus gardé par son code dans le bilan, rien de lu.
        $task = $this->task();
        $this->assertSame(0, SentinelOneAlert::cronSentinelone($task));
        $this->assertSame(0, $this->volume($task));
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode(SentinelOneConfig::lastRun()));
        $run = SentinelOneConfig::lastRun();
        $this->assertIsArray($run);
        $errors = array_filter(array_column((array) $run['steps'], 'error'));
        $this->assertContains(SentinelOneClient::ERROR_INTERNAL, $errors);

        // Même refus pour la lecture à la demande, signalé en avertissement.
        $before = count($this->messages(WARNING));
        SentinelOneAlert::fetchNow();
        $this->assertGreaterThan($before, count($this->messages(WARNING)));
        unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        $this->assertSame(0, countElementsInTable(SentinelOneAlert::getTable()));
    }
}
