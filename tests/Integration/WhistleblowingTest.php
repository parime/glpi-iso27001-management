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

use GlpiPlugin\Grcmanager\Install\WhistleblowingTables as Tables;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowRules as Rules;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;

/**
 * Issue #1441 : canal de signalement anonyme. Anonymat (aucune adresse IP, aucun navigateur, aucun
 * identifiant d'utilisateur gardé ; code de suivi jamais en clair), droit dédié accordé à aucun
 * profil, profil sans droit qui ne voit rien et ne crée rien, entités, actions du gestionnaire.
 * Données fictives ; aucun libellé traduit comparé.
 */
final class WhistleblowingTest extends GrcmanagerIntegrationTestCase
{
    private const IP = '203.0.113.77';
    private const AGENT = 'Navigateur-fictif-1441';

    /** @var array<string, mixed> */
    private array $savedServer = [];

    private int $savedRight = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedServer = $_SERVER;
        $_SERVER['REMOTE_ADDR'] = self::IP;
        $_SERVER['HTTP_USER_AGENT'] = self::AGENT;
        $this->savedRight = (int) ($_SESSION['glpiactiveprofile'][Tables::RIGHT] ?? 0);
        $_SESSION['glpiactiveprofile'][Tables::RIGHT] = READ | UPDATE | PURGE;
        \Config::setConfigurationValues('plugin:grcmanager', [
            WhistleblowChannel::ENABLED_KEY => 1, WhistleblowChannel::ENTITY_KEY => 0,
        ]);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        $_SESSION['glpiactiveprofile'][Tables::RIGHT] = $this->savedRight;
        parent::tearDown();
    }

    /** @return array{id: int, code: string} */
    private function submit(string $name = 'Signalement fictif 1441'): array
    {
        $result = WhistleblowChannel::submit([
            'category' => Rules::CATEGORY_SECURITY, 'name' => $name, 'content' => 'Texte fictif du signalement',
        ]);
        $this->assertNull($result['error']);
        $report = WhistleblowChannel::findByCode($result['code']);
        $this->assertIsArray($report);

        return ['id' => (int) $report['id'], 'code' => $result['code']];
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(string $table, array $where = []): array
    {
        global $DB;

        return array_values(iterator_to_array($DB->request(['FROM' => $table, 'WHERE' => $where]), false));
    }

    public function testNoIpNoBrowserNoUserAndNoClearCodeIsStored(): void
    {
        global $DB;

        $logsBefore = countElementsInTable('glpi_logs', ['itemtype' => WhistleblowReport::class]);
        $this->assertTrue(WhistleblowChannel::hitIp('submit', Rules::LIMIT_IP_SUBMIT));
        $this->assertTrue(WhistleblowChannel::hit('global-submit', Rules::LIMIT_GLOBAL_SUBMIT));
        $sent = $this->submit();
        $report = $this->rowsOf(Tables::REPORTS, ['id' => $sent['id']])[0];
        $this->assertNull(WhistleblowChannel::addReporterMessage($report, 'Complement fictif'));

        $userName = (string) ($_SESSION['glpiname'] ?? 'glpi');
        $forbidden = [
            self::IP, self::AGENT, $sent['code'], Rules::formatCode($sent['code']), session_id() ?: 'aucune-session',
        ];
        foreach ([Tables::REPORTS, Tables::MESSAGES, Tables::THROTTLES, Tables::SALTS] as $table) {
            foreach ($this->rowsOf($table) as $row) {
                foreach ($row as $column => $value) {
                    foreach ($forbidden as $needle) {
                        $this->assertStringNotContainsString($needle, (string) $value, "$table.$column");
                    }
                }
            }
        }
        // Aucune colonne ne peut désigner l'auteur.
        foreach ([Tables::REPORTS, Tables::MESSAGES] as $table) {
            foreach (array_keys($DB->listFields($table)) as $column) {
                $this->assertDoesNotMatchRegularExpression('/(^|_)ip($|_)|agent|session|cookie|login|mail/i', $column);
            }
        }
        $this->assertSame(0, (int) $report['users_id_handler']);
        // Issue #1441 : jour seul, sans aucune composante horaire (colonne DATE), ni date de modification ;
        // les compteurs ne gardent que l'heure ronde, jamais la minute d'une visite.
        $dayOnly = '/^\d{4}-\d{2}-\d{2}$/';
        $this->assertMatchesRegularExpression($dayOnly, (string) $report['date_creation']);
        $this->assertNull($report['date_mod']);
        foreach ([Tables::REPORTS, Tables::MESSAGES] as $table) {
            $this->assertSame('date', strtolower((string) $DB->listFields($table)['date_creation']['Type']), $table);
        }
        foreach ([Tables::THROTTLES, Tables::SALTS] as $table) {
            foreach ($this->rowsOf($table) as $row) {
                $this->assertStringEndsWith(':00:00', (string) $row['window_start'], $table);
            }
        }
        $this->assertSame(Rules::hashCode($sent['code']), (string) $report['code_hash']);
        $this->assertNotSame($sent['code'], (string) $report['code_hash']);
        foreach ($this->rowsOf(Tables::MESSAGES, [Tables::REPORT_FK => $sent['id']]) as $message) {
            $this->assertSame(0, (int) $message['users_id'], 'message de l\'auteur sans identifiant');
            $this->assertMatchesRegularExpression($dayOnly, (string) $message['date_creation'], 'jour seul');
            $this->assertStringNotContainsString($userName, (string) $message['content']);
        }
        // Ni historique de GLPI, ni journal d'audit du plugin (qui garde l'adresse IP).
        $this->assertSame($logsBefore, countElementsInTable('glpi_logs', ['itemtype' => WhistleblowReport::class]));
        $this->assertSame(0, countElementsInTable('glpi_plugin_grcmanager_auditlogs', [
            'itemtype' => [WhistleblowReport::class, WhistleblowChannel::class], 'ip' => self::IP,
        ]));
    }

    public function testFollowUpCodeIsFoundOnlyByItsHash(): void
    {
        $sent = $this->submit();
        $formatted = Rules::formatCode($sent['code']);
        $this->assertSame($sent['id'], (int) WhistleblowChannel::findByCode(strtolower($formatted))['id']);
        $this->assertNull(WhistleblowChannel::findByCode(Rules::generateCode()));
        $this->assertNull(WhistleblowChannel::findByCode('1'));
        $this->assertNull(WhistleblowChannel::findByCode(['x']));
        $this->assertNull(WhistleblowChannel::findByCode(Rules::hashCode($sent['code'])), 'l\'empreinte n\'ouvre rien');
    }

    public function testSaltIsRenewedAndCountersErasedAfterTheWindow(): void
    {
        global $DB;

        $this->assertTrue(WhistleblowChannel::hitIp('request', 3));
        $salt = WhistleblowChannel::currentSalt();
        $this->assertSame(64, strlen($salt));
        $this->assertSame($salt, WhistleblowChannel::currentSalt());
        $DB->update(Tables::SALTS, ['window_start' => date('Y-m-d H:i:s', strtotime('-2 hours'))], ['id' => ['>', 0]]);
        $this->assertNotSame($salt, WhistleblowChannel::currentSalt());
        $this->assertSame(0, countElementsInTable(Tables::THROTTLES));
        $this->assertSame(1, countElementsInTable(Tables::SALTS));
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue(WhistleblowChannel::hitIp('request', 3));
        }
        $this->assertFalse(WhistleblowChannel::hitIp('request', 3, false), 'lecture sans compter');
        $this->assertFalse(WhistleblowChannel::hitIp('request', 3));
    }

    public function testDisabledByDefaultAndTheRightIsGivenToNoProfile(): void
    {
        global $DB;

        \Config::deleteConfigurationValues('plugin:grcmanager', [WhistleblowChannel::ENABLED_KEY]);
        $this->assertFalse(WhistleblowChannel::isEnabled());
        $DB->delete('glpi_profilerights', ['name' => Tables::RIGHT]);
        Tables::migrate(new \Migration('1.0.0'));
        $rows = $this->rowsOf('glpi_profilerights', ['name' => Tables::RIGHT]);
        $this->assertNotSame([], $rows);
        foreach ($rows as $row) {
            $this->assertSame(0, (int) $row['rights'], 'profil ' . $row['profiles_id']);
        }
        // Rejouable : un droit donné par l'administrateur n'est pas retiré.
        $DB->update('glpi_profilerights', ['rights' => READ], ['name' => Tables::RIGHT, 'profiles_id' => 4]);
        Tables::migrate(new \Migration('1.0.0'));
        $this->assertSame(READ, (int) $this->rowsOf('glpi_profilerights', [
            'name' => Tables::RIGHT, 'profiles_id' => 4,
        ])[0]['rights']);
    }

    public function testProfileWithoutTheRightSeesNothingAndCreatesNothing(): void
    {
        $sent = $this->submit();
        $_SESSION['glpiactiveprofile'][Tables::RIGHT] = 0;
        $before = countElementsInTable(Tables::MESSAGES) + countElementsInTable(Tables::REPORTS);

        $this->assertFalse(WhistleblowReport::canView());
        $this->assertFalse(WhistleblowReport::getMenuContent());
        $this->assertSame([], WhistleblowReport::rows());
        $this->assertSame([], WhistleblowReport::listData('all')['rows']);
        $this->assertNull(WhistleblowReport::loadFor($sent['id'], READ));
        $this->assertNull(WhistleblowReport::loadFor($sent['id'], UPDATE));
        $this->assertNull(WhistleblowReport::loadFor($sent['id'], PURGE));
        $this->assertSame($before, countElementsInTable(Tables::MESSAGES) + countElementsInTable(Tables::REPORTS));
    }

    public function testReadOnlyHandlerCannotAct(): void
    {
        $sent = $this->submit();
        $_SESSION['glpiactiveprofile'][Tables::RIGHT] = READ;
        $this->assertNotNull(WhistleblowReport::loadFor($sent['id'], READ));
        $this->assertNull(WhistleblowReport::loadFor($sent['id'], UPDATE));
        $this->assertFalse(WhistleblowReport::canHandle());
    }

    public function testReportOfAnotherEntityIsNeverShown(): void
    {
        global $DB;

        $other = $this->createTestEntity(0, 'Entite fictive 1441');
        $sent = $this->submit();
        $DB->update(Tables::REPORTS, ['entities_id' => $other], ['id' => $sent['id']]);
        $this->assertContains($sent['id'], array_map('intval', array_column(WhistleblowReport::rows(), 'id')));

        $_SESSION['glpiactiveentities'] = array_values(array_diff($_SESSION['glpiactiveentities'], [$other]));
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($_SESSION['glpiactiveentities']);
        $this->assertNotContains($sent['id'], array_map('intval', array_column(WhistleblowReport::rows(), 'id')));
        $this->assertNull(WhistleblowReport::loadFor($sent['id'], READ));
    }

    public function testHandlerAcknowledgesAnswersClosesAndCreatesARiskOnClick(): void
    {
        $sent = $this->submit();
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertNotNull($report);

        $this->assertNull($report->acknowledge('Message fictif de reception'));
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertSame(Rules::STATUS_ACKNOWLEDGED, $report->fields['status']);
        $this->assertNotNull($report->fields['date_acknowledged']);
        $this->assertSame('denied', $report->acknowledge(''), 'une seule fois');

        $this->assertSame(Rules::ERROR_TEXT_REQUIRED, $report->reply('', true));
        $this->assertNull($report->reply('Retour fictif', true));
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertNotNull($report->fields['date_feedback']);

        // Le risque n'est créé que sur demande, avec le texte relu ; aucun lien vers l'auteur.
        $riskId = $report->createRisk('Risque fictif 1441', 'Description expurgee', 'process');
        $this->assertGreaterThan(0, $riskId);
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        $this->assertStringNotContainsString(self::IP, (string) $risk->fields['description']);
        $this->assertStringNotContainsString($sent['code'], (string) $risk->fields['description']);
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertSame($riskId, (int) $report->fields['plugin_grcmanager_risks_id']);
        $this->assertSame(0, $report->createRisk('Deuxieme', 'Texte', 'process'), 'un seul risque');

        $this->assertSame('denied', $report->close('inconnue', 'Fin'));
        $this->assertNull($report->close(Rules::OUTCOME_SUBSTANTIATED, 'Cloture fictive'));
        $report = WhistleblowReport::loadFor($sent['id'], UPDATE);
        $this->assertSame(Rules::STATUS_CLOSED, $report->fields['status']);
        $closedRow = $this->rowsOf(Tables::REPORTS, ['id' => $sent['id']])[0];
        $this->assertSame('closed', WhistleblowChannel::addReporterMessage($closedRow, 'Trop tard'));

        // Les messages du gestionnaire gardent son identifiant, jamais ceux de l'auteur.
        foreach ($this->rowsOf(Tables::MESSAGES, [Tables::REPORT_FK => $sent['id']]) as $message) {
            $this->assertSame(Rules::DIRECTION_HANDLER, $message['direction']);
            $this->assertGreaterThan(0, (int) $message['users_id']);
        }
        $this->assertTrue($report->purgeClosed());
        $this->assertSame(0, countElementsInTable(Tables::MESSAGES, [Tables::REPORT_FK => $sent['id']]));
        $this->assertNull(WhistleblowChannel::findByCode($sent['code']));
    }

    public function testInternalEmailCarriesNoContent(): void
    {
        foreach (['whistleblow_received', 'whistleblow_message'] as $key) {
            $this->assertArrayHasKey($key, NotificationTemplateDefaults::definitions());
            $template = NotificationTemplateDefaults::build($key, static fn (string $msgid): string => $msgid);
            $text = $template['subject'] . $template['content_text'] . $template['content_html'];
            $this->assertStringContainsString('##whistleblow.url##', $text);
            foreach (['##whistleblow.name##', '##whistleblow.content##', '##whistleblow.category##'] as $tag) {
                $this->assertStringNotContainsString($tag, $text);
            }
        }
    }
}
