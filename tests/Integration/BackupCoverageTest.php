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

use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\Install\BackupCoverageTables;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules as Rules;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamClient;

/**
 * Issue #838 : couverture des sauvegardes, sur des actifs, des exports et un faux serveur Veeam
 * fictifs d'une entité de test (seule entité active) et d'une entité cachée.
 */
final class BackupCoverageTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    private string $suffix;

    /** @var array<string, int> */
    private array $pc = [];

    private int $process;

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        BackupCoverage::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Sauvegardes ' . $this->suffix);
        $hidden = $this->createTestEntity(0, 'PhpUnitDemo Filiale ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = (string) $this->entity;
        $_SESSION['glpiactive_entity'] = $this->entity;

        $serverType = (int) (new \ComputerType())->import(['name' => 'Server']);
        $desktopType = (int) (new \ComputerType())->import(['name' => 'PhpUnitDemo Desktop ' . $this->suffix]);
        $computer = fn (string $name, int $type, int $entity = 0): int => (int) (new \Computer())->add([
            'name'             => $this->host($name),
            'entities_id'      => $entity > 0 ? $entity : $this->entity,
            'computertypes_id' => $type,
        ]);
        $this->pc = [
            'server_ok'     => $computer('srv-ok', $serverType),
            'server_old'    => $computer('srv-ancien', $serverType),
            'server_failed' => $computer('srv-echec', $serverType),
            'critical'      => $computer('poste-paie', $desktopType),
            'plain'         => $computer('poste', $desktopType),
            'hidden'        => $computer('srv-cache', $serverType, $hidden),
        ];
        foreach ($this->pc as $id) {
            $this->assertGreaterThan(0, $id);
        }
        global $DB;
        // Poste critique (intégrité élevée) dont le RPO propre est de 4 heures.
        $DB->insert('glpi_plugin_grcmanager_assetclassifications', [
            'itemtype' => \Computer::class, 'items_id' => $this->pc['critical'], 'integrity' => 'high',
            'rpo_hours' => 4,
        ]);
        // Processus métier (RPO 12 h) qui utilise le serveur « ancien », testé il y a deux mois.
        $DB->insert(BusinessProcess::getTable(), [
            'entities_id' => $this->entity, 'name' => 'PhpUnitDemo Paie ' . $this->suffix,
            'rpo_hours' => 12, 'rto_hours' => 8,
        ]);
        $this->process = (int) $DB->insertId();
        $DB->insert(BusinessProcessItem::getTable(), [
            'plugin_grcmanager_businessprocesses_id' => $this->process,
            'itemtype' => \Computer::class, 'items_id' => $this->pc['server_old'],
        ]);
        $DB->insert(BusinessProcessRecovery::getTable(), [
            'plugin_grcmanager_businessprocesses_id' => $this->process,
            'test_date' => date('Y-m-d', strtotime('-2 months')), 'measured_minutes' => 120,
            'itemtype' => \Computer::class, 'items_id' => $this->pc['server_old'],
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        BackupCoverage::reset();
        parent::tearDown();
    }

    private function host(string $name): string
    {
        return 'phpunitdemo-' . $name . '-' . $this->suffix;
    }

    private static function at(int $hoursAgo): string
    {
        return date('Y-m-d H:i:s', time() - $hoursAgo * 3600);
    }

    private function csv(): string
    {
        return "host;last success;status;job\n"
            . $this->host('srv-ok') . '.exemple.test;' . self::at(4) . ";Success;LotSrv\n"
            . $this->host('srv-ancien') . ';' . self::at(30) . ";Success;LotSrv\n"
            . $this->host('srv-echec') . ';' . self::at(10) . ";Failed;LotSrv\n"
            . $this->host('poste-paie') . ';' . self::at(6) . ";Success;Postes\n"
            . 'inconnu-' . $this->suffix . ';' . self::at(1) . ";Success;LotSrv\n"
            . $this->host('srv-cache') . ';' . self::at(1) . ";Success;LotSrv\n";
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        foreach (BackupCoverage::pageData()['rows'] as $row) {
            if ($row['id'] === $id && $row['itemtype'] === \Computer::class) {
                return $row;
            }
        }
        $this->fail('Actif absent de la page.');
    }

    public function testImportMatchesAssetsAndComparesWithTheRpo(): void
    {
        $result = BackupCoverage::import('acronis', $this->csv());
        $this->assertSame([], $result['errors']);
        $this->assertSame(6, $result['imported']);
        $this->assertSame(4, $result['matched']);
        $this->assertSame(2, $result['unmatched'], 'Machine inconnue et ordinateur hors entités.');

        $ok = $this->row($this->pc['server_ok']);
        $this->assertSame(Rules::STATUS_OK, $ok['status'], 'Nom court rapproché, 4 h pour 48 h admises.');
        $this->assertSame(Rules::LIMIT_DEFAULT, $ok['limit_origin']);
        $this->assertSame('LotSrv', $ok['job']);

        $old = $this->row($this->pc['server_old']);
        $this->assertSame(Rules::STATUS_TOO_OLD, $old['status'], '30 h pour le RPO de 12 h du processus.');
        $this->assertSame(12, $old['allowed_hours']);
        $this->assertSame(Rules::LIMIT_PROCESS, $old['limit_origin']);
        $this->assertSame(Rules::RESTORE_RECENT, $old['restore'], 'Test de restauration il y a deux mois.');

        $this->assertSame(Rules::STATUS_FAILED, $this->row($this->pc['server_failed'])['status']);

        $critical = $this->row($this->pc['critical']);
        $this->assertTrue($critical['critical']);
        $this->assertSame(Rules::STATUS_TOO_OLD, $critical['status'], '6 h pour le RPO de 4 h de l\'actif.');
        $this->assertSame(Rules::LIMIT_ASSET, $critical['limit_origin']);
        $this->assertSame(Rules::RESTORE_NEVER, $critical['restore']);

        $data = BackupCoverage::pageData();
        $ids = array_column($data['rows'], 'id');
        $this->assertNotContains($this->pc['plain'], $ids, 'Poste ordinaire hors du périmètre par défaut.');
        $this->assertNotContains($this->pc['hidden'], $ids, 'Entité hors de la session.');
        $this->assertSame(Rules::STATUS_TOO_OLD, $data['rows'][0]['status'], 'Écarts d\'abord.');
        $this->assertSame(4, $data['summary']['concerned']['total']);
        $this->assertSame(50, $data['summary']['concerned']['rate']);
        $this->assertSame(1, $data['summary']['critical']['uncovered']);
        $this->assertSame(1, $data['summary']['critical_untested']);
        // Issue #958 : carte du tableau de bord, seul actif critique sans sauvegarde récente : 0 %.
        $card = BackupCoverage::criticalRecentBackupCard();
        $this->assertSame(0, $card['number']);
        $this->assertSame(BackupCoverage::getSearchURL(), $card['url']);
        $this->assertArrayHasKey(
            'grcmanager_backup_critical_recent',
            \GlpiPlugin\Grcmanager\Feature\BackupCoverageFeature::dashboardCards()
        );
        $this->assertContains('inconnu-' . $this->suffix, array_column($data['unmatched'], 'host'));
        $this->assertSame(['acronis'], array_column($data['sources'], 'source'));

        // Nouvel import du même outil : remplace le précédent.
        BackupCoverage::import('acronis', "host,last backup\n" . $this->host('poste-paie') . ',' . self::at(1) . "\n");
        $this->assertSame(
            1,
            countElementsInTable(BackupCoverageTables::HOSTS, ['entities_id' => $this->entity, 'source' => 'acronis'])
        );
        $this->assertSame(Rules::STATUS_OK, $this->row($this->pc['critical'])['status']);
        $this->assertSame(Rules::STATUS_NONE, $this->row($this->pc['server_ok'])['status']);
        $this->assertSame(100, BackupCoverage::criticalRecentBackupCard()['number'], 'Actif critique sauvegardé.');

        // Sans droit de lecture des ordinateurs : carte vide.
        $computerRight = $_SESSION['glpiactiveprofile']['computer'];
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        BackupCoverage::reset();
        try {
            $this->assertSame(0, BackupCoverage::criticalRecentBackupCard()['number']);
            $this->assertSame('', BackupCoverage::criticalRecentBackupCard()['url']);
        } finally {
            $_SESSION['glpiactiveprofile']['computer'] = $computerRight;
            BackupCoverage::reset();
        }

        $this->assertTrue(BackupCoverage::clear('acronis'));
        $this->assertSame(0, countElementsInTable(BackupCoverageTables::HOSTS, ['entities_id' => $this->entity]));
        $this->assertSame(['missing_host'], BackupCoverage::import('other', "count\n3\n")['errors']);
        $this->assertSame(['missing_date'], BackupCoverage::import('other', "host\nsrv\n")['errors']);
    }

    public function testVeeamReadingReplacesOnlyWhenComplete(): void
    {
        $points = [
            'data'       => [
                ['name' => $this->host('srv-ok'), 'creationTime' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600)],
                ['name' => 'vm-inconnue-' . $this->suffix, 'creationTime' => gmdate('Y-m-d\TH:i:s\Z')],
            ],
            'pagination' => ['total' => 2],
        ];
        $jobs = [
            'data' => [
                ['name' => 'PhpUnitDemo Serveurs', 'type' => 'Backup', 'lastResult' => 'Failed', 'objectsCount' => 2],
                ['name' => 'PhpUnitDemo Postes', 'type' => 'Backup', 'lastResult' => 'Success', 'objectsCount' => 5],
            ],
        ];
        $fake = static fn (bool $fail): VeeamClient => new VeeamClient(
            'https://veeam.exemple.test:9419',
            'EXEMPLE\\lecteur',
            'mot-de-passe-fictif',
            VeeamClient::DEFAULT_API_VERSION,
            static function (string $method, string $url) use ($fail, $points, $jobs): array {
                if ($method === 'POST') {
                    return ['status' => 200, 'body' => '{"access_token":"jeton-fictif"}', 'retry_after' => 0];
                }
                if ($fail) {
                    return ['status' => 403, 'body' => '', 'retry_after' => 0];
                }
                $body = str_contains($url, VeeamClient::JOB_STATES_PATH) ? $jobs : $points;

                return ['status' => 200, 'body' => (string) json_encode($body), 'retry_after' => 0];
            }
        );

        $result = BackupCoverage::importFromVeeam($fake(false));
        $this->assertSame('', $result['error']);
        $this->assertSame(2, $result['imported']);
        $this->assertSame(1, $result['matched']);
        $this->assertSame(2, $result['jobs']);
        $this->assertSame(Rules::STATUS_OK, $this->row($this->pc['server_ok'])['status']);
        $this->assertSame(['Veeam Backup & Replication'], $this->row($this->pc['server_ok'])['sources']);
        $jobRows = BackupCoverage::jobs();
        $this->assertSame(Rules::RESULT_FAILED, $jobRows[0]['last_result'], 'Travaux en échec d\'abord.');
        $this->assertSame(1, BackupCoverage::summary()['failed_jobs']);

        // Lecture refusée : rien n'est remplacé.
        $this->assertSame(VeeamClient::ERROR_FORBIDDEN, BackupCoverage::importFromVeeam($fake(true))['error']);
        $this->assertSame(2, countElementsInTable(BackupCoverageTables::HOSTS, ['entities_id' => $this->entity]));
        $this->assertSame(2, countElementsInTable(BackupCoverageTables::JOBS, ['entities_id' => $this->entity]));

        $this->assertTrue(BackupCoverage::clear('veeam'));
        $this->assertSame(0, countElementsInTable(BackupCoverageTables::JOBS, ['entities_id' => $this->entity]));
    }

    /**
     * Issue #958 : une session de tâche en échec, plus récente que le dernier point de restauration,
     * met la machine en échec ; sa dernière réussite reste celle du point. Faux serveur bâti sur la
     * documentation (https://helpcenter.veeam.com/references/vbr/13/rest/1.3-rev2/tag/Sessions).
     */
    public function testVeeamTaskSessionFailureMarksTheMachineAsFailed(): void
    {
        $name = $this->host('srv-ok');
        $at = static fn (int $ago): string => gmdate('Y-m-d\TH:i:s', time() - $ago);
        $bodies = [
            VeeamClient::RESTORE_POINTS_PATH => [['name' => $name, 'creationTime' => $at(7200) . 'Z']],
            VeeamClient::TASK_SESSIONS_PATH  => [
                [
                    'name' => $name, 'type' => 'Backup', 'sessionType' => 'BackupJob', 'state' => 'Stopped',
                    'creationTime' => $at(1800), 'endTime' => $at(1700),
                    'result' => ['result' => 'Failed', 'message' => 'Erreur de test', 'isCanceled' => false],
                    'progress' => ['duration' => '00:01:40', 'transferredSize' => 0],
                ],
            ],
        ];
        $client = new VeeamClient(
            'https://veeam.exemple.test:9419',
            'EXEMPLE\\lecteur',
            'mot-de-passe-fictif-958',
            VeeamClient::DEFAULT_API_VERSION,
            static function (string $method, string $url) use ($bodies): array {
                if ($method === 'POST') {
                    return ['status' => 200, 'body' => '{"access_token":"jeton-fictif"}', 'retry_after' => 0];
                }
                $data = $bodies[(string) parse_url($url, PHP_URL_PATH)] ?? [];

                return ['status' => 200, 'retry_after' => 0, 'body' => (string) json_encode([
                    'data' => $data, 'pagination' => ['total' => count($data), 'count' => count($data), 'skip' => 0],
                ])];
            }
        );

        $result = BackupCoverage::importFromVeeam($client);
        $this->assertSame('', $result['error']);
        $this->assertSame(1, $result['matched']);
        $row = $this->row($this->pc['server_ok']);
        $this->assertSame(Rules::STATUS_FAILED, $row['status']);
        $this->assertNotNull($row['last_success'], 'La réussite du point de restauration reste connue.');
    }

    /**
     * Issue #1718 : le message d'erreur donne la révision demandée et celles que le serveur accepte,
     * puis le code HTTP et l'extrait de la réponse (assertions sur les valeurs, pas sur le libellé).
     */
    public function testVeeamRevisionErrorNamesRequestedAndAcceptedRevisions(): void
    {
        $refusing = new VeeamClient(
            'https://veeam.exemple.test:9419',
            'EXEMPLE\\lecteur',
            'mot-de-passe-fictif',
            '1.3-rev3',
            static fn (): array => [
                'status'      => 400,
                'body'        => '{"error":"reponse-de-test"}',
                'retry_after' => 0,
                'headers'     => ['api-supported-versions' => '9.0-rev0', 'api-deprecated-versions' => '1.2-rev1'],
            ]
        );
        $result = BackupCoverage::importFromVeeam($refusing);
        $this->assertSame(VeeamClient::ERROR_API_VERSION, $result['error']);

        $message = BackupCoverage::veeamErrorMessage($result['error'], $result['diagnostic'] ?? []);
        foreach (['1.3-rev3', '9.0-rev0', '1.2-rev1', '400', 'reponse-de-test'] as $expected) {
            $this->assertStringContainsString($expected, $message);
        }
        $this->assertStringNotContainsString('mot-de-passe-fictif', $message);
        $this->assertNotSame(
            BackupCoverage::veeamErrorMessage(VeeamClient::ERROR_API_VERSION),
            $message,
            'Sans diagnostic, le message reste celui de base.'
        );
    }

    public function testScopeSettings(): void
    {
        BackupCoverage::import('synology', $this->csv());
        $saved = BackupCoverage::setSettings(['scope' => 'critical', 'max_age_hours' => '8', 'restore_months' => '1']);
        $this->assertSame(
            [
                'scope' => 'critical', 'max_age_hours' => 8, 'restore_months' => 1, 'history_days' => 365,
                'offline_days' => 30,
            ],
            $saved
        );
        $this->assertSame($saved, BackupCoverage::getSettings());
        $this->assertSame([$this->pc['critical']], array_column(BackupCoverage::pageData()['rows'], 'id'));

        BackupCoverage::setSettings(['scope' => 'all', 'max_age_hours' => '1', 'restore_months' => '1']);
        $this->assertSame(Rules::STATUS_TOO_OLD, $this->row($this->pc['server_ok'])['status'], 'Une heure admise.');
        $this->assertSame(Rules::RESTORE_OLD, $this->row($this->pc['server_old'])['restore'], 'Un test par mois.');
        $this->assertSame(Rules::STATUS_NONE, $this->row($this->pc['plain'])['status']);
    }

    /**
     * Issue #1618 : une copie hors ligne ne change jamais l'état ni la date de la sauvegarde
     * principale (ni le KRI, ni l'état de la vue 360°, ni l'historique des exécutions) ; elle est
     * suivie à part et un import ne remplace que les lignes de sa nature.
     */
    public function testOfflineCopiesNeverChangeTheMainBackup(): void
    {
        BackupCoverage::import('acronis', $this->csv());
        $server = new \Computer();
        $this->assertTrue($server->getFromDB($this->pc['server_old']));
        $before = [
            'old'      => $this->row($this->pc['server_old']),
            'critical' => $this->row($this->pc['critical']),
            'source'   => BackupCoverage::pageData()['sources'][0]['last_success'],
            'kri'      => BackupCoverage::criticalWithoutRecentBackup([$this->entity]),
            'view'     => \GlpiPlugin\Grcmanager\Feature\Security360MoreSourcesFeature::backups($server),
            'runs'     => countElementsInTable(BackupCoverageTables::RUNS, ['entities_id' => $this->entity]),
        ];
        $this->assertFalse(BackupCoverage::offlineEnabled(), 'Aucune copie hors ligne importée.');
        $this->assertSame('', $before['old']['offline']);

        // Export des copies sur bande du même outil, plus récentes que les sauvegardes principales.
        $tape = BackupCoverage::import(
            'acronis',
            "host;last success;status;kind\n"
                . $this->host('srv-ancien') . ';' . self::at(1) . ";Success;Tape\n"
                . $this->host('poste-paie') . ';' . self::at(1) . ";Success;bande\n"
                . $this->host('srv-ok') . ';' . self::at(24 * 40) . ";Success;hors ligne\n"
        );
        $this->assertSame([], $tape['errors']);
        $this->assertSame(3, $tape['imported']);
        $this->assertSame(0, $tape['runs'], 'Les copies hors ligne n\'entrent pas dans l\'historique.');
        $this->assertSame(
            $before['runs'],
            countElementsInTable(BackupCoverageTables::RUNS, ['entities_id' => $this->entity])
        );
        $this->assertSame(
            6,
            countElementsInTable(BackupCoverageTables::HOSTS, [
                'entities_id' => $this->entity, 'source' => 'acronis', 'kind' => Rules::KIND_BACKUP,
            ]),
            'Les sauvegardes principales du même outil restent.'
        );
        $this->assertSame(
            3,
            countElementsInTable(BackupCoverageTables::HOSTS, [
                'entities_id' => $this->entity, 'source' => 'acronis', 'kind' => Rules::KIND_OFFLINE,
            ])
        );

        $old = $this->row($this->pc['server_old']);
        $critical = $this->row($this->pc['critical']);
        foreach (['status', 'last_success', 'last_attempt', 'last_result', 'job', 'age_hours'] as $field) {
            $this->assertSame($before['old'][$field], $old[$field], $field);
            $this->assertSame($before['critical'][$field], $critical[$field], $field);
        }
        $this->assertSame(Rules::STATUS_TOO_OLD, $old['status'], 'Copie d\'une heure : la sauvegarde reste ancienne.');
        $this->assertSame($before['source'], BackupCoverage::pageData()['sources'][0]['last_success']);
        $this->assertSame($before['kri'], BackupCoverage::criticalWithoutRecentBackup([$this->entity]));
        $view = \GlpiPlugin\Grcmanager\Feature\Security360MoreSourcesFeature::backups($server);
        $this->assertNotNull($view);
        $this->assertNotNull($before['view']);
        $this->assertSame($before['view']['status'], $view['status']);
        $this->assertSame($before['view']['summary'], $view['summary']);
        $this->assertCount(count($before['view']['facts']) + 1, $view['facts'], 'Un fait de plus seulement.');

        // Suivi à part : récente, trop ancienne (40 jours pour 30), aucune.
        $this->assertTrue(BackupCoverage::offlineEnabled());
        $this->assertSame(Rules::OFFLINE_RECENT, $old['offline']);
        $this->assertSame(Rules::OFFLINE_RECENT, $critical['offline']);
        $this->assertSame(Rules::OFFLINE_OLD, $this->row($this->pc['server_ok'])['offline']);
        $this->assertSame(Rules::OFFLINE_NONE, $this->row($this->pc['server_failed'])['offline']);
        $summary = BackupCoverage::summary();
        $this->assertSame(1, $summary['offline']['critical_recent']);
        $this->assertSame(1, $summary['offline']['critical_total']);
        $this->assertSame(2, $summary['offline']['missing']);
        $evidence = BackupCoverage::evidence('A.8.13');
        $this->assertNotNull($evidence);
        $this->assertContains('ti ti-lock', array_column($evidence['sources'][0]['badges'], 'icon'));

        // Filtre de la liste : actifs sans copie hors ligne récente ; les profils restent calculés sur tous.
        $all = BackupCoverage::pageData();
        $filtered = BackupCoverage::pageData(BackupCoverage::FILTER_OFFLINE);
        $this->assertTrue($filtered['offline_filter']);
        $this->assertSame($all['profiles'], $filtered['profiles']);
        $ids = array_column($filtered['rows'], 'id');
        sort($ids);
        $expected = [$this->pc['server_ok'], $this->pc['server_failed']];
        sort($expected);
        $this->assertSame($expected, $ids);
        $twig = \Glpi\Application\View\TemplateRenderer::getInstance();
        $page = $twig->render('@grcmanager/backup_coverage.html.twig', $filtered);
        $this->assertStringContainsString('href="' . $filtered['list_url'] . '"', $page, 'Retrait du filtre.');
        $this->assertStringContainsString('ti ti-lock-open', $page, 'Colonne des copies hors ligne.');
        $block = $twig->render(
            '@grcmanager/config/blocks/_backup_settings.html.twig',
            \GlpiPlugin\Grcmanager\Config\Block\BackupSettingsBlock::data()
                + ['csrf_token' => '', 'can_edit_config' => true]
        );
        $this->assertStringContainsString('name="backup_offline_days"', $block);
        $this->assertStringContainsString('value="30"', $block);

        // Nouvel export des sauvegardes principales : les copies hors ligne restent.
        BackupCoverage::import('acronis', $this->csv());
        $this->assertSame(
            3,
            countElementsInTable(BackupCoverageTables::HOSTS, [
                'entities_id' => $this->entity, 'kind' => Rules::KIND_OFFLINE,
            ])
        );

        // Ancienneté à 0 : indicateur désactivé, sans effet sur le reste.
        BackupCoverage::setSettings(['offline_days' => 0]);
        $this->assertSame(0, BackupCoverage::getSettings()['offline_days']);
        $this->assertFalse(BackupCoverage::offlineEnabled());
        $this->assertSame('', $this->row($this->pc['server_old'])['offline']);
        $this->assertFalse(BackupCoverage::pageData(BackupCoverage::FILTER_OFFLINE)['offline_filter']);
        $evidence = BackupCoverage::evidence('A.8.13');
        $this->assertNotNull($evidence);
        $this->assertNotContains('ti ti-lock', array_column($evidence['sources'][0]['badges'], 'icon'));
    }

    public function testEvidenceKriAndRights(): void
    {
        BackupCoverage::import('commvault', $this->csv());
        $evidence = BackupCoverage::evidence('A.8.13');
        $this->assertNotNull($evidence);
        $this->assertSame(['backups', 'restore_tests'], array_column($evidence['sources'], 'key'));
        $this->assertNotNull(BackupCoverage::evidence('A.5.30'));
        $this->assertNull(BackupCoverage::evidence('A.5.1'));
        $this->assertArrayHasKey('critical_assets_without_backup', RiskIndicator::getSources());
        $this->assertSame(100.0, BackupCoverage::criticalWithoutRecentBackup([$this->entity]), 'RPO de 4 h dépassé.');
        $this->assertNull(BackupCoverage::criticalWithoutRecentBackup([]));

        $right = $_SESSION['glpiactiveprofile'][SectionRights::ASSET];
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        try {
            $this->assertTrue(BackupCoverage::canView());
            $refused = BackupCoverage::import('commvault', $this->csv());
            $this->assertSame(['rights'], $refused['errors'], 'Lecture seule.');
            $this->assertSame('rights', BackupCoverage::importFromVeeam()['error']);
            $this->assertFalse(BackupCoverage::clear('commvault'));
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = $right;
        }

        $right = $_SESSION['glpiactiveprofile']['computer'];
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        BackupCoverage::reset();
        try {
            $this->assertFalse(BackupCoverage::canView());
            $this->assertNull(BackupCoverage::evidence('A.8.13'));
            $this->assertSame([], BackupCoverage::pageData()['rows']);
        } finally {
            $_SESSION['glpiactiveprofile']['computer'] = $right;
        }
    }

    public function testRenderedPageNeverShowsThePassword(): void
    {
        BackupCoverage::import('proxmox', $this->csv());
        \GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig::save(
            'https://veeam.exemple.test',
            'EXEMPLE\\lecteur',
            'mot-de-passe-fictif-838',
            '1.2-rev0',
            false
        );
        try {
            $data = BackupCoverage::pageData();
            $this->assertTrue($data['veeam']['configured']);
            // Issue #1042 : la connexion se règle dans l'onglet Connecteurs de la configuration.
            $config = \GlpiPlugin\Grcmanager\Config\Block\VeeamConnectorBlock::data();
            $this->assertTrue($config['veeam']['has_password']);
            $this->assertSame('https://veeam.exemple.test:9419', $config['veeam']['url']);
            $this->assertArrayNotHasKey('password', $config['veeam']);
            $block = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
                '@grcmanager/config/blocks/_veeam_connector.html.twig',
                $config + ['csrf_token' => '', 'can_edit_config' => true]
            );
            $this->assertStringContainsString('name="save_veeam"', $block);
            $this->assertStringContainsString('name="test_veeam"', $block);
            $this->assertStringNotContainsString('mot-de-passe-fictif-838', $block);
            $html = \Glpi\Application\View\TemplateRenderer::getInstance()->render(
                '@grcmanager/backup_coverage.html.twig',
                $data
            );
            $this->assertStringContainsString('id="grc-backup-list"', $html);
            $this->assertStringContainsString($this->host('srv-ancien'), $html);
            $this->assertStringContainsString('inconnu-' . $this->suffix, $html, 'Machines non rapprochées listées.');
            $this->assertStringContainsString('name="import_backup_hosts"', $html);
            $this->assertStringContainsString('name="fetch_veeam"', $html);
            $this->assertStringNotContainsString('name="save_veeam"', $html);
            $this->assertStringNotContainsString('mot-de-passe-fictif-838', $html);
            $this->assertArrayNotHasKey('password', $data['veeam']);
        } finally {
            \GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig::save('', '', '', '', true);
        }
        $this->assertFalse(\GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig::hasPassword());
    }
}
