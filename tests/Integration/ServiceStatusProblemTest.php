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
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\Install\ServiceStatusSubscriptionTables as SubscriptionTables;
use GlpiPlugin\Grcmanager\Install\ServiceStatusTables as Tables;
use GlpiPlugin\Grcmanager\ServiceStatus;
use GlpiPlugin\Grcmanager\ServiceStatusSubscription;
use GlpiPlugin\Grcmanager\Services\Continuity\ServiceStatusRules as Rules;
use Problem;

/**
 * Issue #862 (lot 3) : quand le Problème GLPI lié est résolu, le service repasse seul en Opérationnel
 * si le réglage le demande (désactivé par défaut), l'historique le marque automatique et les abonnés
 * (#1398) reçoivent la notification GLPI. Passe par le vrai hook item_update de Problem.
 * Données fictives ; aucun libellé traduit n'est comparé.
 */
final class ServiceStatusProblemTest extends GrcmanagerIntegrationTestCase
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
        Config::deleteConfigurationValues(
            ServiceStatus::CONFIG_CONTEXT,
            array_merge(Tables::CONFIG_KEYS, SubscriptionTables::CONFIG_KEYS)
        );
        parent::tearDown();
    }

    private function process(string $name): int
    {
        $id = (int) (new BusinessProcess())->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function problem(string $name): int
    {
        $id = (int) (new Problem())->add(['name' => $name, 'content' => 'Fictitious outage', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param list<int> $processes
     */
    private function enable(array $processes, bool $auto, bool $subscriptions = false): void
    {
        Config::setConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [
            ServiceStatus::ENABLED_KEY             => '1',
            ServiceStatus::PROCESSES_KEY           => Rules::encodeIds($processes),
            ServiceStatus::AUTO_KEY                => $auto ? '1' : '0',
            ServiceStatusSubscription::ENABLED_KEY => $subscriptions ? '1' : '0',
        ]);
    }

    private function solve(int $problemId, int $status = Problem::SOLVED): void
    {
        $problem = new Problem();
        $this->assertTrue($problem->getFromDB($problemId));
        $this->assertTrue($problem->update(['id' => $problemId, 'status' => $status]));
    }

    private static function stateOf(int $processId): string
    {
        return ServiceStatus::currentStates([$processId])[$processId]['status'] ?? Rules::OPERATIONAL;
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

    public function testDisabledByDefaultTheSolvedProblemOnlyProposesTheReturn(): void
    {
        $mail = $this->process('Mail service 862 auto');
        $problem = $this->problem('Mail outage 862 auto');
        $this->enable([$mail], false);
        $this->assertFalse(ServiceStatus::settings()['auto']);
        $this->assertTrue(ServiceStatus::changeStatus($mail, [
            'status' => Rules::OUTAGE, 'message' => 'Down', 'problems_id' => $problem,
        ]));

        $this->solve($problem);
        $this->assertSame(Rules::OUTAGE, self::stateOf($mail), 'Rien n\'est changé seul par défaut.');
        $this->assertTrue(self::service($mail)['propose_back']);
        $this->assertSame(1, countElementsInTable(Tables::HISTORY));
    }

    public function testSolvingTheProblemSetsTheServiceBackAndWarnsTheSubscribers(): void
    {
        global $CFG_GLPI, $DB;

        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        $mail = $this->process('Mail service 862 auto');
        $intranet = $this->process('Intranet 862 auto');
        $problem = $this->problem('Mail outage 862 auto');
        $other = $this->problem('Other outage 862 auto');
        $this->enable([$mail, $intranet], true, true);

        $usersId = $this->createTestUser('Abonne', 'Auto862');
        $DB->insert('glpi_useremails', [
            'users_id' => $usersId, 'email' => 'abonne.862@example.org', 'is_default' => 1,
        ]);
        $DB->insert(SubscriptionTables::SUBSCRIPTIONS, [
            'users_id' => $usersId, Tables::PROCESS_FK => $mail, 'entities_id' => 0,
            'date_creation' => $_SESSION['glpi_currenttime'],
        ]);
        $this->assertSame([$usersId], ServiceStatusSubscription::recipients($mail));

        $this->assertTrue(ServiceStatus::changeStatus($mail, [
            'status' => Rules::OUTAGE, 'message' => 'Down', 'problems_id' => $problem,
        ]));
        $this->assertTrue(ServiceStatus::changeStatus($intranet, [
            'status' => Rules::DEGRADED, 'message' => 'Slow', 'problems_id' => $other,
        ]));
        $queued = static fn (): int => countElementsInTable('glpi_queuednotifications', [
            'itemtype' => ServiceStatus::class, 'recipient' => 'abonne.862@example.org',
        ]);
        $this->assertSame(1, $queued());

        // Mise à jour du Problème sans changer son statut : rien.
        $this->assertTrue((new Problem())->update(['id' => $problem, 'name' => 'Mail outage 862 auto, renamed']));
        $this->assertSame(Rules::OUTAGE, self::stateOf($mail));

        $this->solve($problem);
        $this->assertSame(Rules::OPERATIONAL, self::stateOf($mail));
        $this->assertSame(Rules::DEGRADED, self::stateOf($intranet), 'Un autre Problème : service intact.');
        $this->assertSame(2, $queued(), 'Les abonnés sont prévenus du retour au vert.');

        $service = self::service($mail);
        $this->assertSame(ServiceStatus::settings()['back_message'], $service['message']);
        $this->assertSame($problem, $service['problem']['id'], 'Le Problème reste lié.');
        $this->assertFalse($service['propose_back']);
        $this->assertTrue($service['automatic']);
        $this->assertCount(2, $service['history']);
        $this->assertTrue($service['history'][0]['automatic']);
        $this->assertFalse($service['history'][1]['automatic']);
        $this->assertFalse(self::service($intranet)['automatic']);

        // Clôture d'un Problème déjà résolu : ni nouvelle ligne ni nouveau courriel.
        $this->solve($problem, Problem::CLOSED);
        $this->assertSame(3, countElementsInTable(Tables::HISTORY));
        $this->assertSame(2, $queued());
    }

    public function testNothingHappensWhenTheFeatureIsOffOrTheServiceIsNoLongerShown(): void
    {
        $mail = $this->process('Mail service 862 auto');
        $problem = $this->problem('Mail outage 862 auto');
        $this->enable([$mail], true);
        $this->assertTrue(ServiceStatus::changeStatus($mail, [
            'status' => Rules::OUTAGE, 'message' => 'Down', 'problems_id' => $problem,
        ]));

        // Service retiré de la liste affichée : pas touché.
        Config::setConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [ServiceStatus::PROCESSES_KEY => '[]']);
        $this->solve($problem);
        $this->assertSame(Rules::OUTAGE, self::stateOf($mail));

        // Fonction désactivée : pas touché non plus, aucune ligne écrite.
        $this->solve($problem, Problem::INCOMING);
        $this->enable([$mail], true);
        Config::setConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [ServiceStatus::ENABLED_KEY => '0']);
        $this->solve($problem);
        $this->assertSame(Rules::OUTAGE, self::stateOf($mail));
        $this->assertSame(1, countElementsInTable(Tables::HISTORY));
    }

    /** @return list<array<string, mixed>> détails des changements d'état du journal d'audit, du plus ancien au plus récent */
    private static function auditDetails(int $afterId): array
    {
        global $DB;

        return array_map(
            static fn (array $row): array => json_decode((string) $row['details'], true)
                + ['items_id' => (int) $row['items_id'], 'entities_id' => $row['entities_id']],
            iterator_to_array($DB->request([
                'FROM'  => AuditLog::getTable(),
                'WHERE' => ['action' => ServiceStatus::AUDIT_ACTION, 'id' => ['>', $afterId]],
                'ORDER' => 'id',
            ]), false)
        );
    }

    private static function lastAuditId(): int
    {
        global $DB;

        $row = $DB->request(['SELECT' => 'id', 'FROM' => AuditLog::getTable(), 'ORDER' => 'id DESC', 'LIMIT' => 1])
            ->current();

        return (int) ($row['id'] ?? 0);
    }

    public function testLinkingASolvedProblemSetsTheServiceBackAndIsAudited(): void
    {
        global $DB;

        $mail = $this->process('Mail service 862 link');
        $solved = $this->problem('Mail outage 862 link');
        $this->solve($solved);
        $this->enable([$mail], true);
        Config::setConfigurationValues(ServiceStatus::CONFIG_CONTEXT, [ServiceStatus::BACK_MESSAGE_KEY => 'All good']);
        $last = self::lastAuditId();

        // Panne déclarée avec un Problème déjà résolu : le choix de la personne est respecté.
        $input = ['status' => Rules::OUTAGE, 'message' => 'Down'];
        $this->assertTrue(ServiceStatus::changeStatus($mail, $input + ['problems_id' => $solved]));
        $this->assertSame(Rules::OUTAGE, self::stateOf($mail));
        // Même Problème toujours lié : rien de nouveau.
        $this->assertTrue(ServiceStatus::changeStatus($mail, $input + ['problems_id' => $solved]));
        $this->assertSame(Rules::OUTAGE, self::stateOf($mail));
        $this->assertTrue(ServiceStatus::changeStatus($mail, $input));

        // Lié pendant la panne : retour automatique, message réglé, historique et journal d'audit.
        $this->assertTrue(ServiceStatus::changeStatus($mail, $input + ['problems_id' => $solved]));
        $service = self::service($mail);
        $this->assertSame(Rules::OPERATIONAL, $service['status']);
        $this->assertSame('All good', $service['message']);
        $this->assertSame($solved, $service['problem']['id']);
        $this->assertTrue($service['automatic']);
        $audit = self::auditDetails($last);
        $this->assertCount(2, $audit);
        $this->assertSame(
            [[Rules::OPERATIONAL, Rules::OUTAGE, false], [Rules::OUTAGE, Rules::OPERATIONAL, true]],
            array_map(static fn (array $d): array => [$d['before'], $d['after'], $d['automatic']], $audit)
        );
        $rows = AuditLog::present(iterator_to_array($DB->request([
            'FROM'  => AuditLog::getTable(),
            'WHERE' => ['action' => ServiceStatus::AUDIT_ACTION, 'id' => ['>', $last]],
            'ORDER' => 'id DESC',
        ]), false));
        $infos = ServiceStatus::statusInfos();
        $this->assertStringContainsString(
            'Mail service 862 link : ' . $infos[Rules::OUTAGE]['label'] . ' > ' . $infos[Rules::OPERATIONAL]['label'],
            $rows[0]['object']
        );
        $this->assertStringEndsWith(')', $rows[0]['object'], 'Retour automatique indiqué.');
        $this->assertSame([$mail, $solved, 0], [
            $audit[1]['service_id'], $audit[1]['problems_id'], (int) $audit[1]['entities_id'],
        ]);
    }

    public function testLinkingASolvedProblemOnlyProposesTheReturnWithoutTheSetting(): void
    {
        $mail = $this->process('Mail service 862 link');
        $solved = $this->problem('Mail outage 862 link');
        $this->solve($solved);
        $this->enable([$mail], false);
        $input = ['status' => Rules::OUTAGE, 'message' => 'Down'];
        $this->assertTrue(ServiceStatus::changeStatus($mail, $input));
        $this->assertTrue(ServiceStatus::changeStatus($mail, $input + ['problems_id' => $solved]));
        $this->assertSame(Rules::OUTAGE, self::stateOf($mail));
        $this->assertTrue(self::service($mail)['propose_back']);
    }

    public function testAnOpenProblemDoesNotSetTheServiceBack(): void
    {
        $mail = $this->process('Mail service 862 link');
        $this->enable([$mail], true);
        $input = ['status' => Rules::OUTAGE, 'message' => 'Down'];
        $this->assertTrue(ServiceStatus::changeStatus($mail, $input));
        $open = $this->problem('Mail outage 862 open');
        $this->assertTrue(ServiceStatus::changeStatus($mail, $input + ['problems_id' => $open]));
        $this->assertSame(Rules::OUTAGE, self::stateOf($mail));
    }

    public function testBackMessageReplacesTheOutageMessageAndDoesNotStayForTheNextOutage(): void
    {
        $mail = $this->process('Mail service 862 message');
        $this->enable([$mail], false);
        $default = ServiceStatus::settings()['back_message'];
        $this->assertNotSame('', $default, 'Message livré tant que rien n\'est enregistré.');
        $change = fn (string $status, string $message): string => ServiceStatus::changeStatus(
            $mail,
            ['status' => $status, 'message' => $message]
        ) ? self::service($mail)['message'] : 'refused';

        $this->assertSame('Down', $change(Rules::OUTAGE, 'Down'));
        $last = self::lastAuditId();
        $this->assertSame('Still down', $change(Rules::OUTAGE, 'Still down'));
        $this->assertSame([], self::auditDetails($last), 'Message seul : pas un changement d\'état.');
        // Champ laissé tel quel, retour au vert puis nouvelle panne.
        $this->assertSame($default, $change(Rules::OPERATIONAL, 'Still down'));
        $this->assertSame('', $change(Rules::OUTAGE, $default));
        // Message écrit par la personne : gardé.
        $this->assertSame('Fixed by Paul', $change(Rules::OPERATIONAL, 'Fixed by Paul'));
        $this->assertSame('Down again', $change(Rules::OUTAGE, 'Down again'));
        $this->assertTrue(ServiceStatus::backToOperational($mail));
        $this->assertSame($default, self::service($mail)['message']);
        $this->assertSame('Works tonight', $change(Rules::OPERATIONAL, 'Works tonight'));
        $this->assertSame('Works tonight', $change(Rules::MAINTENANCE, 'Works tonight'));

        // Réglage vidé : aucun message ; réglage absent du formulaire : inchangé.
        ServiceStatus::saveSettings(['enabled' => '1', 'processes' => [$mail], 'back_message' => '  ']);
        $this->assertSame('', ServiceStatus::settings()['back_message']);
        $this->assertTrue(ServiceStatus::backToOperational($mail));
        $this->assertSame('', self::service($mail)['message']);
        ServiceStatus::saveSettings(['enabled' => '1', 'processes' => [$mail]]);
        $this->assertSame('', ServiceStatus::settingsData()['back_message']);
        ServiceStatus::saveSettings(['enabled' => '1', 'processes' => [$mail], 'back_message' => " Back \n online "]);
        $this->assertSame('Back online', ServiceStatus::pageData()['back_message']);
    }

    public function testSettingIsSavedWithTheServiceStatusBlock(): void
    {
        $mail = $this->process('Mail service 862 auto');
        ServiceStatus::saveSettings(['enabled' => '1', 'processes' => [$mail], 'auto_operational' => '1']);
        $this->assertTrue(ServiceStatus::settings()['auto']);
        $this->assertTrue(ServiceStatus::settingsData()['auto']);
        // Services déjà choisis repris dans le formulaire : enregistrer le bloc ne les retire pas.
        $this->assertMatchesRegularExpression(
            '/<option[^>]*value="' . $mail . '"[^>]*selected|"values":\["?' . $mail . '"?\]/',
            ServiceStatus::settingsData()['processes_dropdown']
        );
        $this->assertTrue(ServiceStatus::pageData()['auto']);
        ServiceStatus::saveSettings(['enabled' => '1', 'processes' => [$mail]]);
        $this->assertFalse(ServiceStatus::settings()['auto']);
    }
}
