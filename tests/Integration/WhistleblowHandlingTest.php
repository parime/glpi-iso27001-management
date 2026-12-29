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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables as Tables;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules as Rules;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1513 (couverture) : canal de signalement anonyme (#1441), côté gestionnaire et suivi de
 * l'auteur. Liste et synthèse limitées aux entités de la session, échéances en retard comptées,
 * fiche qui ne nomme jamais l'auteur, page de suivi qui ne nomme jamais le gestionnaire ni
 * l'entité, incident créé seulement sur clic et une seule fois, réglages limités aux entités de la
 * session, nombre de messages borné, consultation tracée. Aucune assertion sur un libellé traduit.
 */
final class WhistleblowHandlingTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var array<string, mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->savedServer = $_SERVER;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.' . random_int(1, 254);
        $_SESSION['glpiactiveprofile'][Tables::RIGHT] = READ | UPDATE | PURGE;
        \Config::setConfigurationValues(WhistleblowChannel::CONFIG_CONTEXT, [
            WhistleblowChannel::ENABLED_KEY => 1, WhistleblowChannel::ENTITY_KEY => 0,
        ]);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /** @return array{id: int, code: string} */
    private function submit(string $name = 'PHPU-1513-report-item'): array
    {
        $result = WhistleblowChannel::submit([
            'category' => Rules::CATEGORY_FRAUD, 'name' => $name, 'content' => 'PHPU-1513-facts-of-the-report-item',
        ]);
        $this->assertNull($result['error']);

        return ['id' => (int) WhistleblowChannel::findByCode($result['code'])['id'], 'code' => $result['code']];
    }

    public function testReportsAboveTheCommonLimitAreKeptAndMarkedToModerate(): void
    {
        global $DB;

        $input = ['category' => Rules::CATEGORY_FRAUD, 'name' => 'PHPUnit flood', 'content' => 'PHPUnit'];
        $DB->delete(Tables::THROTTLES, ['id' => ['>', 0]]);
        // Chaque envoi vient d'une autre adresse.
        $send = static function (int $n) use ($input): array {
            $_SERVER['REMOTE_ADDR'] = '198.18.7.' . $n;

            return WhistleblowChannel::receive($input);
        };
        $first = $send(1);
        $this->assertSame(200, $first['status']);
        $below = WhistleblowChannel::findByCode($first['code']);
        $this->assertSame(0, (int) $below['is_to_moderate']);

        $DB->update(Tables::THROTTLES, ['hits' => Rules::LIMIT_GLOBAL_SUBMIT], [
            'bucket' => Rules::bucketHash('global-submit'),
        ]);
        $above = $send(2);
        $this->assertSame(200, $above['status'], 'Le canal reste ouvert.');
        $row = WhistleblowChannel::findByCode($above['code']);
        $this->assertSame(1, (int) $row['is_to_moderate']);

        $_SESSION['glpiactiveentities'] = [0];
        $data = WhistleblowReport::listData('moderate');
        $ids = array_column($data['rows'], 'id');
        $this->assertContains((int) $row['id'], $ids);
        $this->assertNotContains((int) $below['id'], $ids);
        $this->assertSame(count($ids), $data['summary']['moderate']);
        ob_start();
        WhistleblowReport::showList('moderate');
        WhistleblowReport::loadFor((int) $row['id'], READ)->showDetail();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-wb-moderate-count', $html);
        $this->assertStringContainsString('name="moderated"', $html);

        $report = WhistleblowReport::loadFor((int) $row['id'], UPDATE);
        $this->assertNull($report->markModerated());
        $this->assertSame('denied', $report->markModerated(), 'Une seule fois.');
        $this->assertNotContains((int) $row['id'], array_column(
            WhistleblowReport::listData('moderate')['rows'],
            'id'
        ));

        // Plafond de protection du disque : refus, sans écriture.
        $count = countElementsInTable(Tables::REPORTS);
        $DB->update(Tables::THROTTLES, ['hits' => Rules::LIMIT_GLOBAL_CEILING], [
            'bucket' => Rules::bucketHash('global-ceiling'),
        ]);
        $this->assertSame(429, $send(3)['status']);
        $this->assertSame($count, countElementsInTable(Tables::REPORTS));
    }

    public function testOneAddressIsStillLimited(): void
    {
        $input = ['category' => Rules::CATEGORY_FRAUD, 'name' => 'PHPUnit address', 'content' => 'PHPUnit'];
        $_SERVER['REMOTE_ADDR'] = '198.18.8.1';
        for ($i = 0; $i < Rules::LIMIT_IP_SUBMIT; $i++) {
            $this->assertSame(200, WhistleblowChannel::receive($input)['status']);
        }
        // Un en-tête envoyé par le visiteur ne change pas son adresse.
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.18.8.2';
        $this->assertSame(429, WhistleblowChannel::receive($input)['status']);
        $this->assertSame(422, WhistleblowChannel::receive(['name' => ''] + $input)['status']);
    }

    public function testInvalidReportsAreRefusedWithoutWriting(): void
    {
        $before = countElementsInTable(Tables::REPORTS);
        $cases = [
            ['category' => 'unknown', 'name' => 'PHPU-1513', 'content' => 'x'],
            ['category' => Rules::CATEGORY_FRAUD, 'name' => '', 'content' => 'x'],
            ['category' => Rules::CATEGORY_FRAUD, 'name' => str_repeat('a', Rules::MAX_SUBJECT + 1), 'content' => 'x'],
            ['category' => Rules::CATEGORY_FRAUD, 'name' => 'PHPU-1513', 'content' => ''],
            [
                'category' => Rules::CATEGORY_FRAUD, 'name' => 'PHPU-1513',
                'content' => str_repeat('a', Rules::MAX_TEXT + 1),
            ],
        ];
        $errors = [];
        foreach ($cases as $input) {
            $result = WhistleblowChannel::submit($input);
            $this->assertSame('', $result['code']);
            $this->assertNotNull($result['error']);
            $errors[] = $result['error'];
            $this->assertNotSame('', WhistleblowChannel::errorMessage((string) $result['error']));
        }
        $this->assertSame([
            Rules::ERROR_CATEGORY, Rules::ERROR_SUBJECT_REQUIRED, Rules::ERROR_SUBJECT_TOO_LONG,
            Rules::ERROR_TEXT_REQUIRED, Rules::ERROR_TEXT_TOO_LONG,
        ], $errors);
        $this->assertSame($before, countElementsInTable(Tables::REPORTS));
    }

    public function testTheListCountsOpenClosedAndOverdueReportsOfTheSessionOnly(): void
    {
        global $DB;

        $open = $this->submit('PHPU-1513-open-item');
        $late = $this->submit('PHPU-1513 late');
        $closed = $this->submit('PHPU-1513 closed');
        // Reçu il y a 30 jours sans accusé de réception : échéance de 7 jours dépassée.
        $DB->update(Tables::REPORTS, ['date_creation' => date('Y-m-d', strtotime('-30 days'))], ['id' => $late['id']]);
        $report = WhistleblowReport::loadFor($closed['id'], UPDATE);
        $this->assertNull($report->close(Rules::OUTCOME_OUT_OF_SCOPE, 'PHPU-1513 closing message'));
        $other = $this->createTestEntity(0, 'PHPU-1513 whistleblow other');
        $hidden = $this->submit('PHPU-1513 hidden');
        $DB->update(Tables::REPORTS, ['entities_id' => $other], ['id' => $hidden['id']]);
        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);

        $all = WhistleblowReport::listData('all');
        $ids = array_column($all['rows'], 'id');
        $this->assertContains($open['id'], $ids);
        $this->assertNotContains($hidden['id'], $ids, 'signalement d\'une autre entité');
        $this->assertTrue($all['enabled']);
        $this->assertStringEndsWith('/front/whistleblowing.php', $all['public_url']);
        $lines = array_column($all['rows'], null, 'id');
        $this->assertTrue($lines[$late['id']]['overdue']);
        $this->assertSame(Rules::DEADLINE_OVERDUE, $lines[$late['id']]['ack_state']);
        $this->assertFalse($lines[$open['id']]['overdue']);
        $this->assertTrue($lines[$closed['id']]['closed']);
        $this->assertFalse($lines[$closed['id']]['overdue'], 'un signalement clos n\'est jamais en retard');
        $this->assertGreaterThanOrEqual(1, $all['summary']['overdue']);
        $this->assertSame(count($all['rows']), $all['summary']['open'] + $all['summary']['closed']);

        $onlyClosed = array_column(WhistleblowReport::listData('closed')['rows'], 'id');
        $this->assertContains($closed['id'], $onlyClosed);
        $this->assertNotContains($open['id'], $onlyClosed);
        $onlyOpen = array_column(WhistleblowReport::listData('open')['rows'], 'id');
        $this->assertContains($open['id'], $onlyOpen);
        $this->assertNotContains($closed['id'], $onlyOpen);

        // Chaque statut et chaque échéance a son style.
        foreach (Rules::STATUSES as $status) {
            $this->assertArrayHasKey($status, WhistleblowReport::statusStyles());
        }
        foreach (Rules::OUTCOMES as $outcome) {
            $this->assertArrayHasKey($outcome, WhistleblowReport::outcomeLabels());
        }
        ob_start();
        WhistleblowReport::showList('all');
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-open-item', $html);
        $this->assertStringNotContainsString('PHPU-1513 hidden', $html);
    }

    public function testTheRecordNeverNamesTheReporterAndTheFollowUpNeverNamesTheHandler(): void
    {
        $sent = $this->submit();
        $row = WhistleblowChannel::findByCode($sent['code']);
        $this->assertNull(WhistleblowChannel::addReporterMessage($row, 'PHPU-1513 reporter addition'));
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertNull($report->acknowledge('PHPU-1513 handler acknowledgement'));
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertNull($report->reply('PHPU-1513 handler question', false));

        $views = countElementsInTable(AuditLog::getTable(), [
            'itemtype' => WhistleblowReport::class, 'items_id' => $sent['id'], 'action' => 'view',
        ]);
        $report->recordView();
        $this->assertSame($views + 1, countElementsInTable(AuditLog::getTable(), [
            'itemtype' => WhistleblowReport::class, 'items_id' => $sent['id'], 'action' => 'view',
        ]), 'consultation tracée au nom du gestionnaire');

        $form = $report->formData();
        $this->assertTrue($form['can_handle']);
        $this->assertFalse($form['can_purge'], 'un signalement ouvert ne se supprime pas');
        $this->assertCount(3, $form['messages']);
        $handlerName = (string) getUserName((int) $_SESSION['glpiID']);
        $authors = array_column($form['messages'], 'author', 'content');
        $this->assertNotSame($handlerName, $authors['PHPU-1513 reporter addition'], 'auteur jamais nommé');
        $this->assertSame($handlerName, $authors['PHPU-1513 handler question']);
        $this->assertSame($handlerName, $form['report']['handler']);
        $this->assertNull($form['incident']);
        $this->assertNull($form['risk']);
        $this->assertNotSame('', $form['report']['acknowledged']);

        $follow = WhistleblowChannel::followUpData(WhistleblowChannel::findByCode($sent['code']), $sent['code']);
        $this->assertSame('follow', $follow['state']);
        $this->assertCount(3, $follow['messages']);
        $encoded = (string) json_encode($follow);
        $this->assertStringNotContainsString($handlerName, $encoded, 'gestionnaire jamais nommé à l\'auteur');
        $this->assertArrayNotHasKey('entity', $follow);
        $this->assertFalse($follow['closed']);
        $this->assertNotSame('', $follow['acknowledged']);

        ob_start();
        $report->showDetail();
        $this->assertStringContainsString('PHPU-1513-facts-of-the-report-item', (string) ob_get_clean());
    }

    public function testAnIncidentIsCreatedOnlyOnClickOnlyOnceAndOnlyIfTheModuleIsOn(): void
    {
        $sent = $this->submit();
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);

        // Texte refusé : rien n'est créé.
        $this->assertSame(0, $report->createIncident('', 'PHPU-1513 content'));
        $this->assertSame(0, $report->createIncident(str_repeat('a', Rules::MAX_SUBJECT + 1), 'x'));
        $this->assertSame(0, $report->createIncident('PHPU-1513 title', ''));

        // Module des incidents désactivé : aucun incident.
        $flags = SecurityIncidentModuleConfig::load();
        SecurityIncidentModuleConfig::save(['securityincident_enabled' => false] + $flags);
        $this->assertSame(0, $report->createIncident('PHPU-1513 title', 'PHPU-1513 reviewed text'));
        $this->assertFalse($report->formData()['can_incident']);
        SecurityIncidentModuleConfig::save(['securityincident_enabled' => true] + $flags);
        $this->assertTrue($report->formData()['can_incident']);

        $incidentId = $report->createIncident('PHPU-1513 title', 'PHPU-1513 reviewed text');
        $this->assertGreaterThan(0, $incidentId);
        $incident = new PluginGrcmanagerSecurityIncident();
        $this->assertTrue($incident->getFromDB($incidentId));
        $this->assertSame(0, (int) $incident->fields['entities_id'], 'entité du signalement');
        $this->assertStringNotContainsString($sent['code'], (string) $incident->fields['content']);
        $this->assertStringNotContainsString((string) $_SERVER['REMOTE_ADDR'], (string) $incident->fields['content']);

        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertSame($incidentId, (int) $report->fields['plugin_grcmanager_securityincidents_id']);
        $this->assertSame(0, $report->createIncident('PHPU-1513 second', 'PHPU-1513 text'), 'un seul incident');
        $form = $report->formData();
        $this->assertSame($incidentId, $form['incident']['id']);
        $this->assertNotSame('', $form['incident']['url']);
        $this->assertFalse($form['can_incident']);

        // Sans droit de lecture sur les incidents : le numéro reste, pas le lien.
        $_SESSION['glpiactiveprofile'][PluginGrcmanagerSecurityIncident::$rightname] = 0;
        $form = $report->formData();
        $this->assertSame(['url' => '', 'id' => $incidentId], $form['incident']);
    }

    public function testClosedReportsRefuseEveryActionAndArePurgedWithTheirMessages(): void
    {
        $sent = $this->submit();
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertFalse($report->purgeClosed(), 'un signalement ouvert n\'est pas supprimé');
        $this->assertSame(Rules::ERROR_TEXT_REQUIRED, $report->close(Rules::OUTCOME_SUBSTANTIATED, ''));
        $this->assertNull($report->close(Rules::OUTCOME_SUBSTANTIATED, 'PHPU-1513 final feedback'));
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertNotNull($report->fields['date_acknowledged'], 'clôture : accusé de réception daté');
        $this->assertNotNull($report->fields['date_feedback'], 'clôture : retour d\'information daté');

        $this->assertSame('denied', $report->reply('PHPU-1513 too late', false));
        $this->assertSame('denied', $report->close(Rules::OUTCOME_SUBSTANTIATED, 'PHPU-1513 again'));
        $this->assertSame('denied', $report->acknowledge(''));
        $form = $report->formData();
        $this->assertFalse($form['can_handle']);
        $this->assertTrue($form['can_purge']);
        $this->assertTrue(WhistleblowChannel::followUpData(
            WhistleblowChannel::findByCode($sent['code']),
            $sent['code']
        )['closed']);

        // Lecture seule : ni suppression ni action.
        $_SESSION['glpiactiveprofile'][Tables::RIGHT] = READ;
        $this->assertFalse(WhistleblowReport::loadFor($sent['id'], READ)->formData()['can_purge']);
        $this->assertNull(WhistleblowReport::loadFor($sent['id'], PURGE));
    }

    public function testTheNumberOfReporterMessagesIsBounded(): void
    {
        global $DB;

        $sent = $this->submit();
        for ($i = 0; $i < Rules::MAX_MESSAGES; $i++) {
            $DB->insert(Tables::MESSAGES, [
                Tables::REPORT_FK => $sent['id'], 'direction' => Rules::DIRECTION_REPORTER,
                'content' => 'PHPU-1513 ' . $i, 'is_feedback' => 0, 'users_id' => 0,
                'date_creation' => date('Y-m-d'),
            ]);
        }
        $row = WhistleblowChannel::findByCode($sent['code']);
        $this->assertSame('denied', WhistleblowChannel::addReporterMessage($row, 'PHPU-1513 one more'));
        $this->assertSame(Rules::ERROR_TEXT_REQUIRED, WhistleblowChannel::addReporterMessage($row, '   '));
        $this->assertSame(
            Rules::MAX_MESSAGES,
            countElementsInTable(Tables::MESSAGES, [Tables::REPORT_FK => $sent['id']])
        );
    }

    public function testSettingsAcceptOnlyAnEntityOfTheSession(): void
    {
        $other = $this->createTestEntity(0, 'PHPU-1513 whistleblow settings');
        $this->assertArrayHasKey($other, WhistleblowChannel::entityChoices());
        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        $this->assertArrayNotHasKey($other, WhistleblowChannel::entityChoices());

        $audits = countElementsInTable(AuditLog::getTable(), [
            'itemtype' => WhistleblowChannel::class, 'action' => 'config_change',
        ]);
        $this->assertNotNull(WhistleblowChannel::saveSettings([
            WhistleblowChannel::ENABLED_KEY => 1, WhistleblowChannel::ENTITY_KEY => $other,
        ]));
        $this->assertNotNull(WhistleblowChannel::saveSettings([
            WhistleblowChannel::ENABLED_KEY => 1, WhistleblowChannel::ENTITY_KEY => 0,
            WhistleblowChannel::INTRO_KEY => str_repeat('a', WhistleblowChannel::MAX_INTRO + 1),
        ]));
        $this->assertSame(0, WhistleblowChannel::settings()['entities_id']);

        $this->assertNull(WhistleblowChannel::saveSettings([
            WhistleblowChannel::ENTITY_KEY => 0, WhistleblowChannel::INTRO_KEY => "  PHPU-1513\x00 intro\r\nline  ",
        ]));
        $settings = WhistleblowChannel::settings();
        $this->assertFalse($settings['enabled'], 'case décochée : canal fermé');
        $this->assertSame("PHPU-1513 intro\nline", $settings['intro'], 'caractères de contrôle retirés');
        $this->assertSame($audits + 1, countElementsInTable(AuditLog::getTable(), [
            'itemtype' => WhistleblowChannel::class, 'action' => 'config_change',
        ]));
    }
}
