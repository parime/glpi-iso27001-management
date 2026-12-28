<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\CrisisExercise;
use GlpiPlugin\Grcmanager\Install\McpTables;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables;
use GlpiPlugin\Grcmanager\McpAlertOrigin;
use GlpiPlugin\Grcmanager\McpEndpoint;
use GlpiPlugin\Grcmanager\McpSettings;
use GlpiPlugin\Grcmanager\McpToken;
use GlpiPlugin\Grcmanager\McpToolkit;
use GlpiPlugin\Grcmanager\McpTools;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\WhistleblowReport;
use PluginGrcmanagerSecurityIncident;
use Supplier;

/**
 * Issue #876 : ce que le serveur MCP ne transmet pas, même à une personne qui le lit à l'écran :
 * risques et incidents créés depuis une alerte interne (aussi après la purge de l'alerte), noms de
 * personnes sans le réglage dédié, éléments d'un domaine qui n'est pas exposé. Un accès est tracé
 * quel que soit le niveau de journalisation de GLPI. Aucune assertion sur un libellé traduit.
 */
final class McpPrivacyTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    private mixed $savedLogLevel = null;

    private string $marker = '';

    /** @var list<int> */
    private array $documents = [];

    protected function setUp(): void
    {
        global $CFG_GLPI;

        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->savedLogLevel = $CFG_GLPI['event_loglevel'] ?? null;
        $this->marker = 'MCP876P-' . random_int(100000, 999999);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI;

        foreach ($this->documents as $documentsId) {
            (new Document())->delete(['id' => $documentsId], true);
        }
        $CFG_GLPI['event_loglevel'] = $this->savedLogLevel;
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    /**
     * @param list<string> $scopes
     */
    private static function tools(array $scopes = McpRules::SCOPES, bool $names = false): McpTools
    {
        return new McpTools($scopes, date('Y-m-d'), $names);
    }

    private function risk(string $suffix, array $extra = []): int
    {
        $id = (int) (new Risk())->add([
            'title' => $this->marker . ' ' . $suffix, 'category' => 'technical', 'status' => 'identified',
            'entities_id' => 0,
        ] + $extra);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function incident(string $suffix): int
    {
        $id = (int) (new PluginGrcmanagerSecurityIncident())->add([
            'name' => $this->marker . ' ' . $suffix, 'entities_id' => 0, 'content' => 'Fictitious.',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * Alerte interne d'où viennent ces fiches.
     */
    private function alert(int $riskId, int $incidentId): int
    {
        global $DB;

        $DB->insert(WhistleblowingTables::REPORTS, [
            'name' => $this->marker, 'entities_id' => 0, 'content' => 'Fictitious.',
            'code_hash' => hash('sha256', $this->marker . $riskId . '-' . $incidentId),
            'plugin_grcmanager_risks_id' => $riskId, 'plugin_grcmanager_securityincidents_id' => $incidentId,
        ]);

        return (int) $DB->insertId();
    }

    private function assertRefused(McpTools $tools, string $name, int $id): void
    {
        try {
            $tools->call($name, ['id' => $id]);
            $this->fail($name . ' must refuse ' . $id);
        } catch (McpToolError $e) {
            $this->assertStringContainsString('not found or not visible', $e->getMessage());
        }
    }

    public function testRecordsCreatedFromAnInternalAlertAreNeverReturned(): void
    {
        global $DB;

        $risk = $this->risk('ordinary');
        $alertRisk = $this->risk('from alert');
        $incident = $this->incident('ordinary');
        $alertIncident = $this->incident('from alert');
        $reportId = $this->alert($alertRisk, $alertIncident);
        $this->assertTrue((new Risk())->can($alertRisk, READ), 'Lisible à l\'écran par cette personne.');

        $check = function () use ($risk, $alertRisk, $incident, $alertIncident): void {
            $tools = self::tools();
            $risks = $tools->call('grc_list_risks', ['search' => $this->marker])->data['items'];
            $this->assertSame([$risk], array_column($risks, 'id'));
            $this->assertRefused($tools, 'grc_get_risk', $alertRisk);
            $incidents = $tools->call('grc_list_security_incidents', ['search' => $this->marker])->data['items'];
            $this->assertSame([$incident], array_column($incidents, 'id'));
            $this->assertRefused($tools, 'grc_get_security_incident', $alertIncident);
        };
        $check();

        // Alerte purgée : la provenance reste connue par le journal d'audit.
        $class = WhistleblowReport::class;
        $this->assertTrue(AuditLog::record('update', $class, $reportId, $alertIncident, 'success', [
            'action' => 'create_incident',
        ]));
        $this->assertTrue(AuditLog::record('update', $class, $reportId, 0, 'success', [
            'action' => 'create_risk', 'risk' => $alertRisk,
        ]));
        $DB->delete(WhistleblowingTables::REPORTS, ['id' => $reportId]);
        $ids = McpAlertOrigin::ids();
        $this->assertContains($alertRisk, $ids['risks']);
        $this->assertContains($alertIncident, $ids['incidents']);
        $this->assertNotContains($risk, $ids['risks']);
        $check();
    }

    public function testNamesOfPeopleAreHiddenUnlessTheAdministratorAllowsThem(): void
    {
        $owner = $this->createTestUser('Mcpnom', 'Proprietaire');
        $risk = $this->risk('owned', ['users_id' => $owner]);
        $orphan = $this->risk('without owner', ['users_id' => 0]);
        $audit = (int) (new Audit())->add([
            'title' => $this->marker . ' audit', 'entities_id' => 0, 'users_id' => $owner,
            'lead_auditor' => 'Mcpnom Externe',
        ]);
        $plan = (int) (new ContinuityPlan())->add([
            'name' => $this->marker . ' plan', 'plan_type' => 'pri', 'entities_id' => 0, 'users_id' => $owner,
            'activation_authority' => 'Mcpnom Decideur',
        ]);

        $read = static fn (McpTools $tools): array => [
            'risk'  => $tools->call('grc_get_risk', ['id' => $risk])->data['risk'],
            'audit' => $tools->call('grc_get_audit', ['id' => $audit])->data['audit'],
            'plan'  => $tools->call('grc_get_continuity_plan', ['id' => $plan])->data['plan'],
        ];
        $hidden = $read(self::tools());
        $this->assertStringNotContainsStringIgnoringCase('mcpnom', (string) json_encode($hidden));
        $this->assertSame(McpToolkit::HIDDEN_NAME, $hidden['risk']['owner']);
        $this->assertSame(McpToolkit::HIDDEN_NAME, $hidden['audit']['lead_auditor']);
        $this->assertSame(McpToolkit::HIDDEN_NAME, $hidden['plan']['activation_authority']);
        $this->assertSame(
            '',
            self::tools()->call('grc_get_risk', ['id' => $orphan])->data['risk']['owner'],
            'Sans propriétaire : distinct d\'un nom masqué.'
        );

        $shown = $read(self::tools(McpRules::SCOPES, true));
        $this->assertStringContainsStringIgnoringCase('proprietaire', $shown['risk']['owner']);
        $this->assertSame('Mcpnom Externe', $shown['audit']['lead_auditor']);
        $this->assertSame('Mcpnom Decideur', $shown['plan']['activation_authority']);

        // Réglage : masqués par défaut, enregistré, puis retiré.
        Config::deleteConfigurationValues(McpSettings::CONTEXT, McpTables::CONFIG_KEYS);
        $this->assertFalse(McpSettings::all()['names']);
        $this->assertSame(true, McpSettings::save([McpTables::NAMES_KEY => 1])['mcp_names'] ?? null);
        $this->assertTrue(McpSettings::all()['names']);
        $this->assertSame(false, McpSettings::save([])['mcp_names'] ?? null);
        $this->assertFalse(McpSettings::all()['names']);
    }

    public function testADomainNeverQuotesAnotherDomainThatIsNotExposed(): void
    {
        global $DB;

        $supplier = (int) (new Supplier())->add(['name' => $this->marker . ' supplier', 'entities_id' => 0]);
        $supplierRisk = (int) (new SupplierRisk())->add([
            'title' => $this->marker . ' supplier risk', 'suppliers_id' => $supplier, 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $supplierRisk);

        // Fiche fournisseur : risques du registre général, sans ceux venus d'une alerte.
        $linked = $this->risk('linked');
        $alertRisk = $this->risk('linked from alert');
        $this->alert($alertRisk, 0);
        foreach ([$linked, $alertRisk] as $riskId) {
            $DB->insert('glpi_plugin_grcmanager_risks_items', [
                'plugin_grcmanager_risks_id' => $riskId, 'itemtype' => Supplier::class, 'items_id' => $supplier,
            ]);
        }
        $titles = static fn (array $scopes): array => array_column(
            self::tools($scopes)->call('grc_get_supplier', ['id' => $supplier])->data['supplier']['linked_risks'],
            'title'
        );
        $this->assertSame([], $titles([McpRules::SCOPE_SUPPLIERS]));
        $this->assertSame([$this->marker . ' linked'], $titles([McpRules::SCOPE_SUPPLIERS, McpRules::SCOPE_RISKS]));

        // Preuve portée par un risque fournisseur : citée seulement si les fournisseurs sont exposés.
        $file = 'mcp876-' . uniqid() . '.txt';
        file_put_contents(GLPI_TMP_DIR . '/' . $file, 'Fictitious');
        $document = (int) (new Document())->add([
            'name' => $this->marker, 'entities_id' => 0, '_filename' => [$file], '_tag_filename' => [$file],
        ]);
        $this->documents[] = $document;
        $this->assertGreaterThan(0, (int) (new Document_Item())->add([
            'documents_id' => $document, 'itemtype' => SupplierRisk::class, 'items_id' => $supplierRisk,
        ]));
        $evidence = static fn (array $scopes): array => array_column(
            self::tools($scopes)->call('grc_list_evidence', ['limit' => 50])->data['items'],
            'document_id'
        );
        $this->assertNotContains($document, $evidence([McpRules::SCOPE_EVIDENCE]));
        $this->assertContains($document, $evidence([McpRules::SCOPE_EVIDENCE, McpRules::SCOPE_SUPPLIERS]));
    }

    public function testACrisisIsNamedOnlyWithTheIncidentsAndNeverFromAnAlert(): void
    {
        $process = (int) (new BusinessProcess())->add([
            'name' => $this->marker . ' process', 'entities_id' => 0, 'rto_hours' => 4,
        ]);
        $exerciseId = CrisisExercise::launch('outage');
        $this->assertGreaterThan(0, $exerciseId);
        $this->assertGreaterThan(0, (int) (new BusinessProcessRecovery())->add([
            'plugin_grcmanager_businessprocesses_id' => $process,
            BusinessProcessRecovery::EXERCISE_FIELD   => $exerciseId,
            'test_date' => date('Y-m-d'), 'measured_minutes' => 60,
        ]));
        $exercise = static fn (array $scopes): string => self::tools($scopes)
            ->call('grc_get_business_process', ['id' => $process])->data['process']['tests'][0]['exercise'];

        $this->assertSame('', $exercise([McpRules::SCOPE_CONTINUITY]));
        $both = [McpRules::SCOPE_CONTINUITY, McpRules::SCOPE_INCIDENTS];
        $this->assertNotSame('', $exercise($both));

        $crisis = new CrisisExercise();
        $this->assertTrue($crisis->getFromDB($exerciseId));
        $this->alert(0, (int) $crisis->fields['plugin_grcmanager_securityincidents_id']);
        $this->assertSame('', $exercise($both));
    }

    public function testAccessIsLoggedWhateverTheLogLevelOfGlpi(): void
    {
        global $CFG_GLPI;

        Config::setConfigurationValues(McpSettings::CONTEXT, [McpTables::ENABLED_KEY => 1]);
        $token = McpToken::generate((int) $_SESSION['glpiID'], $this->marker, 30);
        $where = ['type' => McpToken::class, 'service' => 'security'];
        $before = countElementsInTable('glpi_events', $where);
        $CFG_GLPI['event_loglevel'] = 1;

        $response = McpEndpoint::process(
            'POST',
            ['authorization' => 'Bearer ' . $token],
            '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"grc_soa_status","arguments":{}}}',
            '203.0.113.' . random_int(1, 254) . '-' . bin2hex(random_bytes(4))
        );
        $_SESSION = $this->savedSession;

        $this->assertSame(200, $response->status);
        $this->assertSame($before + 1, countElementsInTable('glpi_events', $where));
        $this->assertSame(0, countElementsInTable('glpi_events', $where + [
            'message' => ['LIKE', '%' . substr($token, -64) . '%'],
        ]), 'Le jeton n\'est jamais recopié au journal.');
    }
}
