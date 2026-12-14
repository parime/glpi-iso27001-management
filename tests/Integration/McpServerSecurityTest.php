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
use Document;
use Document_Item;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\RedirectException;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\Block\McpServerBlock;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\McpTables;
use GlpiPlugin\Grcmanager\McpEndpoint;
use GlpiPlugin\Grcmanager\McpSettings;
use GlpiPlugin\Grcmanager\McpToken;
use GlpiPlugin\Grcmanager\McpTools;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Mcp\McpProtocol;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1513 (couverture) : serveur MCP (#876), seconde partie. Limitation des échecs par adresse
 * (même un jeton valide est refusé), limitation de débit par jeton, refus tracés au journal de GLPI,
 * outils de lecture seule (fiche d'un risque, état de la SoA, mesures, preuves sans le contenu des
 * fichiers, incident tracé à la consultation, incident supprimé introuvable), bloc de réglages
 * réservé au droit de configuration de GLPI, jeton montré une seule fois, jeton d'autrui non
 * révocable sans ce droit. Aucune assertion sur un libellé traduit.
 */
final class McpServerSecurityTest extends GrcmanagerIntegrationTestCase
{
    use ValidLoginSession;

    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<int> */
    private array $documents = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->openValidLoginSession();
    }

    protected function tearDown(): void
    {
        $_POST = [];
        foreach ($this->documents as $documentsId) {
            (new Document())->delete(['id' => $documentsId], true);
        }
        $this->restoreLoginSession();
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    private static function ip(): string
    {
        return '198.51.100.' . random_int(1, 254) . '-' . bin2hex(random_bytes(4));
    }

    private function enable(): void
    {
        Config::setConfigurationValues(McpSettings::CONTEXT, [McpTables::ENABLED_KEY => 1]);
    }

    private function throttle(string $key, int $hits): void
    {
        global $DB;

        $DB->insert(McpTables::THROTTLES, [
            'bucket' => hash('sha256', $key), 'hits' => $hits, 'window_start' => date('Y-m-d H:i:s'),
        ]);
    }

    private function securityEvents(): int
    {
        return countElementsInTable('glpi_events', ['type' => McpToken::class, 'service' => 'security']);
    }

    private function tools(): McpTools
    {
        return new McpTools(McpRules::SCOPES, date('Y-m-d'));
    }

    public function testTooManyFailuresFromAnAddressBlockEvenAValidToken(): void
    {
        global $DB;

        $this->enable();
        $ip = self::ip();
        $token = McpToken::generate((int) $_SESSION['glpiID'], 'PHPU-1513 assistant', 30);
        $body = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';
        $events = $this->securityEvents();

        // Un jeton faux compte un échec pour l'adresse, et seulement l'empreinte de l'adresse est gardée.
        $forged = ['authorization' => 'Bearer glpigrc_1_' . str_repeat('a', 64)];
        $this->assertSame(401, McpEndpoint::process('POST', $forged, $body, $ip)->status);
        $row = $DB->request([
            'FROM' => McpTables::THROTTLES, 'WHERE' => ['bucket' => hash('sha256', 'ip|' . $ip)],
        ])->current();
        $this->assertSame(1, (int) $row['hits']);
        $this->assertSame(0, countElementsInTable(McpTables::THROTTLES, ['bucket' => 'ip|' . $ip]));
        $this->assertSame($events + 1, $this->securityEvents(), 'refus tracé au journal de GLPI');

        // Limite atteinte : 429, même avec un jeton valide, sans ouvrir de session.
        $DB->update(McpTables::THROTTLES, ['hits' => McpRules::AUTH_FAILURES_LIMIT], ['id' => (int) $row['id']]);
        $response = McpEndpoint::process('POST', ['authorization' => 'Bearer ' . $token], $body, $ip);
        $this->assertSame(429, $response->status);
        $this->assertSame((string) McpRules::AUTH_FAILURES_WINDOW, $response->headers['Retry-After'] ?? null);
        $this->assertSame($events + 2, $this->securityEvents());

        // Fenêtre passée : l'adresse est de nouveau acceptée (le jeton faux reste refusé).
        $DB->update(McpTables::THROTTLES, [
            'window_start' => date('Y-m-d H:i:s', time() - McpRules::AUTH_FAILURES_WINDOW - 5),
        ], ['id' => (int) $row['id']]);
        $this->assertSame(401, McpEndpoint::process('POST', $forged, $body, $ip)->status);
    }

    public function testATokenOverItsRateLimitIsRefusedWithRetryAfter(): void
    {
        $this->enable();
        $token = McpToken::generate((int) $_SESSION['glpiID'], 'PHPU-1513 busy assistant', 30);
        $found = McpToken::find($token);
        $this->assertIsArray($found);
        $this->throttle('token|' . $found['id'], McpSettings::all()['rate_limit']);
        $events = $this->securityEvents();

        $response = McpEndpoint::process(
            'POST',
            ['authorization' => 'Bearer ' . $token],
            '{"jsonrpc":"2.0","id":1,"method":"tools/list"}',
            self::ip()
        );

        $this->assertSame(429, $response->status);
        $this->assertGreaterThan(0, (int) ($response->headers['Retry-After'] ?? 0));
        $this->assertLessThanOrEqual(McpRules::RATE_WINDOW, (int) $response->headers['Retry-After']);
        $this->assertSame($events + 1, $this->securityEvents());
        $this->assertSame(0, McpToken::find($token)['call_count'], 'appel refusé non compté');
    }

    public function testTheSelfTestSpeaksTheRealProtocolWithTheRightsOfTheUser(): void
    {
        $result = McpEndpoint::selfTest();
        $this->assertTrue($result['ok']);
        $this->assertContains(McpProtocol::MODERN_VERSIONS[0], $result['versions']);
        $this->assertContains('grc_list_risks', $result['tools']);

        // Sans droit sur les risques : l'outil n'est plus proposé.
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = 0;
        $this->assertNotContains('grc_list_risks', McpEndpoint::selfTest()['tools']);

        // Appel d'outil par le serveur, en-têtes et corps concordants, et en lecture seule.
        $server = McpEndpoint::server([McpRules::SCOPE_SOA]);
        $version = McpProtocol::MODERN_VERSIONS[0];
        $response = $server->handle('POST', [
            McpProtocol::HEADER_PROTOCOL_VERSION => $version,
            McpProtocol::HEADER_METHOD           => 'tools/call',
            McpProtocol::HEADER_NAME             => 'grc_soa_status',
        ], (string) json_encode([
            'jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call',
            'params'  => [
                'name' => 'grc_soa_status', 'arguments' => new \stdClass(),
                '_meta' => [
                    McpProtocol::META_PROTOCOL_VERSION    => $version,
                    McpProtocol::META_CLIENT_CAPABILITIES => new \stdClass(),
                    McpProtocol::META_CLIENT_INFO         => ['name' => 'phpunit', 'version' => '1'],
                ],
            ],
        ]));
        $this->assertSame(200, $response->status);
        $this->assertSame('tools/call', $response->method);
        $this->assertFalse($response->toolError);
        $decoded = $response->decoded();
        $this->assertSame(7, $decoded['id']);
    }

    public function testRiskAndControlToolsReturnTheRecordedValues(): void
    {
        $riskId = (int) (new Risk())->add([
            'title' => 'PHPU-1513 mcp risk', 'description' => '<b>PHPU-1513</b> described', 'category' => 'technical',
            'probability' => 'probable', 'impact' => 'high', 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $riskId);
        $tools = $this->tools();

        $risk = $tools->call('grc_get_risk', ['id' => $riskId])->data['risk'];
        $this->assertSame($riskId, $risk['id']);
        $this->assertSame('probable', $risk['probability']['code']);
        $this->assertSame('high', $risk['impact']['code']);
        $this->assertSame('technical', $risk['category']['code']);
        $this->assertStringNotContainsString('<b>', $risk['description'], 'texte brut, sans HTML');
        $this->assertStringContainsString('PHPU-1513', $risk['description']);
        $this->assertSame((string) Risk::getById($riskId)->fields['risk_level'], $risk['risk_level']['code']);

        $soa = $tools->call('grc_soa_status', [])->data;
        $this->assertSame(date('Y-m-d'), $soa['as_of']);
        $this->assertNotSame([], $soa['frameworks']);
        $first = $soa['frameworks'][0];
        $detail = $tools->call('grc_soa_status', ['framework' => $first['key']])->data['detail'];
        $this->assertSame($first['key'], $detail['key']);
        $this->assertLessThanOrEqual(100, count($detail['gaps']));
        $this->assertSame($first['gap_count'] > 0, $detail['gaps'] !== []);
        foreach ($detail['gaps'] as $gap) {
            $this->assertIsString($gap['code']);
        }

        global $DB;
        $control = $DB->request([
            'FROM' => Control::getTable(), 'WHERE' => ['entities_id' => 0], 'ORDER' => 'id', 'LIMIT' => 1,
        ])->current();
        $items = $tools->call('grc_list_controls', ['code' => (string) $control['code']])->data['items'];
        $this->assertNotSame([], $items);
        foreach ($items as $item) {
            $this->assertStringStartsWith((string) $control['code'], $item['code']);
        }
        $this->assertContains((int) $control['id'], array_column($items, 'id'));
    }

    public function testEvidenceGivesMetadataOnlyAndFollowsTheRightsOnTheDocument(): void
    {
        global $DB;

        $control = $DB->request([
            'FROM' => Control::getTable(), 'WHERE' => ['entities_id' => 0], 'ORDER' => 'id DESC', 'LIMIT' => 1,
        ])->current();
        $file = 'phpu-1513-' . uniqid() . '.txt';
        file_put_contents(GLPI_TMP_DIR . '/' . $file, 'PHPU-1513 secret content of the evidence');
        $documentsId = (int) (new Document())->add([
            'name' => 'PHPU-1513 evidence', 'entities_id' => 0, '_filename' => [$file], '_tag_filename' => [$file],
        ]);
        $this->assertGreaterThan(0, $documentsId);
        $this->documents[] = $documentsId;
        (new Document_Item())->add([
            'documents_id' => $documentsId, 'itemtype' => Control::class, 'items_id' => (int) $control['id'],
        ]);

        $result = $this->tools()->call('grc_list_evidence', ['control_code' => (string) $control['code']]);
        $ids = array_column($result->data['items'], 'document_id');
        $this->assertContains($documentsId, $ids);
        $entry = $result->data['items'][array_search($documentsId, $ids, true)];
        $this->assertSame('PHPU-1513 evidence', $entry['document_name']);
        $this->assertSame((int) $control['id'], $entry['carrier']['id']);
        $this->assertStringNotContainsString('secret content', (string) json_encode($result->data));

        // Filtre de validité : une preuve sans date de validité n'est pas « expirée ».
        $expired = $this->tools()->call('grc_list_evidence', [
            'control_code' => (string) $control['code'], 'validity' => 'expired',
        ])->data['items'];
        $this->assertNotContains($documentsId, array_column($expired, 'document_id'));

        // Sans droit de lecture sur les documents : l'outil n'est même plus proposé.
        $_SESSION['glpiactiveprofile']['document'] = 0;
        $this->assertNotContains('grc_list_evidence', array_column($this->tools()->tools(), 'name'));
        $this->expectException(McpToolError::class);
        $this->tools()->call('grc_list_evidence', ['control_code' => (string) $control['code']]);
    }

    public function testReadingAnIncidentIsTracedAndADeletedOneIsHidden(): void
    {
        global $DB;

        $incidentId = (int) (new PluginGrcmanagerSecurityIncident())->add([
            'name' => 'PHPU-1513 mcp incident', 'entities_id' => 0, 'content' => 'PHPU-1513 content',
        ]);
        $this->assertGreaterThan(0, $incidentId);
        $where = ['itemtype' => PluginGrcmanagerSecurityIncident::class, 'items_id' => $incidentId, 'action' => 'view'];
        $before = countElementsInTable(AuditLog::getTable(), $where);

        $incident = $this->tools()->call('grc_get_security_incident', ['id' => $incidentId])->data['incident'];
        $this->assertSame($incidentId, $incident['id']);
        $this->assertArrayHasKey('nis2_notification_at', $incident['milestones']);
        $this->assertSame($before + 1, countElementsInTable(AuditLog::getTable(), $where), 'consultation tracée');

        $DB->update(PluginGrcmanagerSecurityIncident::getTable(), ['is_deleted' => 1], ['id' => $incidentId]);
        $this->assertSame(
            [],
            $this->tools()->call('grc_list_security_incidents', ['search' => 'PHPU-1513 mcp'])->data['items']
        );
        $this->expectException(McpToolError::class);
        $this->tools()->call('grc_get_security_incident', ['id' => $incidentId]);
    }

    /**
     * @param array<string, mixed> $post
     * @return array{result: string, errors: int, infos: int, warnings: int}
     */
    private function submit(array $post): array
    {
        $_POST = $post;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        try {
            $result = McpServerBlock::handle() ? 'handled' : 'ignored';
        } catch (RedirectException) {
            $result = 'redirect';
        } catch (AccessDeniedHttpException) {
            $result = 'denied';
        } finally {
            $_POST = [];
        }
        $messages = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];

        return [
            'result'   => $result,
            'errors'   => count($messages[ERROR] ?? []),
            'infos'    => count($messages[INFO] ?? []),
            'warnings' => count($messages[WARNING] ?? []),
        ];
    }

    public function testOnlyAnAdministratorOfGlpiOpensTheServer(): void
    {
        Config::deleteConfigurationValues(McpSettings::CONTEXT, McpTables::CONFIG_KEYS);
        $settings = [
            'update_mcp_settings' => 1, McpTables::ENABLED_KEY => 1, 'mcp_scope' => [McpRules::SCOPE_RISKS],
            McpTables::RATE_KEY => 999999, McpTables::DAYS_KEY => 'abc',
        ];

        // Droit du plugin sans la configuration de GLPI : refusé, rien ne change.
        $_SESSION['glpiactiveprofile']['config'] = READ;
        $this->assertSame('denied', $this->submit($settings)['result']);
        $this->assertFalse(McpSettings::isEnabled());
        $this->assertFalse(McpServerBlock::data()['mcp']['can_configure']);

        $_SESSION['glpiactiveprofile']['config'] = READ | UPDATE;
        $audits = countElementsInTable(AuditLog::getTable(), ['action' => 'config_change', 'itemtype' => 'Config']);
        $this->assertSame('redirect', $this->submit($settings)['result']);
        $saved = McpSettings::all();
        $this->assertTrue($saved['enabled']);
        $this->assertSame([McpRules::SCOPE_RISKS], $saved['scopes']);
        $this->assertSame(McpRules::MAX_RATE_LIMIT, $saved['rate_limit'], 'débit borné');
        $this->assertSame(McpRules::DEFAULT_TOKEN_DAYS, $saved['token_days'], 'durée illisible : inchangée');
        $this->assertSame(
            $audits + 1,
            countElementsInTable(AuditLog::getTable(), ['action' => 'config_change', 'itemtype' => 'Config'])
        );
        // Même envoi : aucun changement, rien de plus au journal d'audit.
        $this->submit($settings);
        $this->assertSame(
            $audits + 1,
            countElementsInTable(AuditLog::getTable(), ['action' => 'config_change', 'itemtype' => 'Config'])
        );
        $this->assertTrue(McpServerBlock::data()['mcp']['can_configure']);
    }

    public function testATokenIsCreatedOnlyWhenEnabledAndShownOnce(): void
    {
        global $DB;

        Config::setConfigurationValues(McpSettings::CONTEXT, [McpTables::ENABLED_KEY => 0]);
        $userId = (int) $_SESSION['glpiID'];
        $count = static fn (): int => countElementsInTable(McpTables::TOKENS, ['users_id' => $userId]);
        $before = $count();

        $refused = $this->submit(['create_mcp_token' => 1, 'mcp_token_name' => 'PHPU-1513', 'mcp_token_days' => 7]);
        $this->assertSame('redirect', $refused['result']);
        $this->assertSame(1, $refused['errors']);
        $this->assertSame($before, $count(), 'serveur désactivé : aucun jeton');
        $warned = $this->submit(['test_mcp_server' => 1]);
        $this->assertSame(1, $warned['warnings'], 'test d\'un serveur désactivé');

        $this->enable();
        $created = $this->submit(['create_mcp_token' => 1, 'mcp_token_name' => 'PHPU-1513', 'mcp_token_days' => 7]);
        $this->assertSame(1, $created['infos']);
        $this->assertSame($before + 1, $count());

        $data = McpServerBlock::data()['mcp'];
        $this->assertIsString($data['created_token']);
        $this->assertNotNull(McpToken::find($data['created_token']));
        $this->assertStringContainsString($data['created_token'], $data['client_example']);
        $this->assertContains('PHPU-1513', array_column($data['my_tokens'], 'name'));
        $again = McpServerBlock::data()['mcp'];
        $this->assertNull($again['created_token'], 'jeton montré une seule fois');
        $this->assertStringNotContainsString($data['created_token'], $again['client_example']);
        $row = $DB->request(['FROM' => McpTables::TOKENS, 'WHERE' => ['users_id' => $userId], 'ORDER' => 'id DESC'])
            ->current();
        $this->assertStringNotContainsString(
            substr($data['created_token'], -64),
            (string) json_encode($row),
            'seule l\'empreinte est gardée'
        );

        $tested = $this->submit(['test_mcp_server' => 1]);
        $this->assertSame(0, $tested['errors']);
        $this->assertSame(1, $tested['infos'] + $tested['warnings']);
    }

    public function testATokenOfSomeoneElseIsRevokedOnlyByAnAdministrator(): void
    {
        $this->enable();
        $other = $this->createTestUser('PHPU-1513', 'Other owner');
        $token = McpToken::generate($other, 'PHPU-1513 other assistant', 30);
        $tokenId = (int) McpToken::find($token)['id'];

        $_SESSION['glpiactiveprofile']['config'] = READ;
        $this->assertSame([], McpServerBlock::data()['mcp']['all_tokens'], 'liste de tous les jetons réservée');
        $refused = $this->submit(['revoke_mcp_token' => 1, 'mcp_token_id' => $tokenId]);
        $this->assertSame(1, $refused['errors']);
        $this->assertNotNull(McpToken::find($token));

        $_SESSION['glpiactiveprofile']['config'] = READ | UPDATE;
        $this->assertContains($tokenId, array_column(McpServerBlock::data()['mcp']['all_tokens'], 'id'));
        $revoked = $this->submit(['revoke_mcp_token' => 1, 'mcp_token_id' => $tokenId]);
        $this->assertSame(1, $revoked['infos']);
        $this->assertNull(McpToken::find($token));

        // Sans aucun droit sur le plugin : aucune action du bloc.
        $_SESSION['glpiactiveprofile'][Installer::RIGHT_NAME] = 0;
        $this->assertSame('denied', $this->submit(['test_mcp_server' => 1])['result']);
        $this->assertSame('ignored', $this->submit(['unrelated' => 1])['result']);
    }
}
