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
use GlpiPlugin\Grcmanager\ContinuityPlanTesting;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\CrisisExercise;
use GlpiPlugin\Grcmanager\CrisisExerciseReview;
use GlpiPlugin\Grcmanager\Install\ContinuityPlanTables;
use GlpiPlugin\Grcmanager\Install\McpTables;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables;
use GlpiPlugin\Grcmanager\RestrictedOrigin;
use GlpiPlugin\Grcmanager\McpEndpoint;
use GlpiPlugin\Grcmanager\McpSettings;
use GlpiPlugin\Grcmanager\McpToken;
use GlpiPlugin\Grcmanager\McpToolkit;
use GlpiPlugin\Grcmanager\McpTools;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\WhistleblowReport;
use PluginGrcmanagerSecurityIncident;
use Supplier;

/**
 * Issue #876 : ce que le serveur MCP ne transmet pas, même à une personne qui le lit à l'écran :
 * fiches dont le texte vient d'une alerte interne (aussi après la purge de l'alerte), noms de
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
        $ids = RestrictedOrigin::ids();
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

    private function nonconformity(string $suffix, int $incidentId, array $extra = []): int
    {
        $id = (int) (new Nonconformity())->add([
            'title' => $this->marker . ' ' . $suffix, 'description' => $this->marker . ' ' . $suffix,
            'severity' => 'minor', 'status' => 'open', 'entities_id' => 0,
            'plugin_grcmanager_securityincidents_id' => $incidentId,
        ] + $extra);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param list<string> $scopes
     * @return list<int>
     */
    private static function findings(array $scopes = McpRules::SCOPES): array
    {
        return array_column(self::tools($scopes)->call('grc_list_findings', ['limit' => 50])->data['items'], 'id');
    }

    public function testNonconformitiesOfAnIncidentCreatedFromAnAlertAreNeverReturned(): void
    {
        global $DB;

        $audit = (int) (new Audit())->add(['title' => $this->marker . ' audit', 'entities_id' => 0]);
        $ordinary = $this->nonconformity('ordinary', $this->incident('ordinary'), [
            'plugin_grcmanager_audits_id' => $audit,
        ]);
        $alertIncident = $this->incident('from alert');
        $hidden = $this->nonconformity('from alert', $alertIncident, ['plugin_grcmanager_audits_id' => $audit]);
        $read = static fn (): array => self::tools()->call('grc_get_audit', ['id' => $audit])->data['audit'];
        $this->assertSame(2, $read()['open_findings'], 'Avant l\'alerte, les deux sont comptées.');

        $reportId = $this->alert(0, $alertIncident);
        $this->assertTrue(AuditLog::record('update', WhistleblowReport::class, $reportId, $alertIncident, 'success', [
            'action' => 'create_incident',
        ]));
        $check = function () use ($read, $ordinary, $hidden, $audit): void {
            $this->assertTrue((new Nonconformity())->can($hidden, READ), 'Lisible à l\'écran.');
            $this->assertSame([$ordinary], array_column($read()['findings'], 'id'));
            $this->assertSame(1, $read()['open_findings']);
            $this->assertContains($ordinary, self::findings());
            $this->assertNotContains($hidden, self::findings());
            $list = self::tools()->call('grc_list_findings', ['audit_id' => $audit])->data['items'];
            $this->assertSame([$ordinary], array_column($list, 'id'));
        };
        $check();

        // Alerte puis incident supprimés : le lien et le journal gardent la provenance.
        $DB->delete(WhistleblowingTables::REPORTS, ['id' => $reportId]);
        $this->assertTrue((new PluginGrcmanagerSecurityIncident())->delete(['id' => $alertIncident], true));
        $check();
    }

    public function testACopyOfAnIncidentKeepsTheOriginOfItsOriginal(): void
    {
        $original = $this->incident('original');
        $incident = new PluginGrcmanagerSecurityIncident();
        $this->assertTrue($incident->getFromDB($original));
        $copy = (int) $incident->clone();
        $this->assertGreaterThan(0, $copy);
        $this->assertTrue($incident->getFromDB($copy));
        $second = (int) $incident->clone();
        $this->assertGreaterThan(0, $second);
        $finding = $this->nonconformity('from the copy', $second);
        $this->assertNotContains($copy, RestrictedOrigin::ids()['incidents'], 'Copie d\'un incident ordinaire.');
        $this->assertContains($finding, self::findings());

        $this->alert(0, $original);
        $ids = RestrictedOrigin::ids();
        $this->assertContains($copy, $ids['incidents']);
        $this->assertContains($second, $ids['incidents']);
        $this->assertRefused(self::tools(), 'grc_get_security_incident', $second);
        $this->assertNotContains($finding, self::findings());
    }

    public function testExerciseFindingsAndTestsOfSuchAnIncidentGiveNoText(): void
    {
        global $DB;

        $exerciseId = CrisisExercise::launch('outage');
        $exercise = new CrisisExercise();
        $this->assertTrue($exercise->getFromDB($exerciseId));

        // Constat d'exercice devenu non-conformité, dont le lien vers l'incident a été retiré.
        $findingId = CrisisExerciseReview::addFinding($exercise, $this->marker . ' finding', 'Fictitious.', 'minor');
        $type = CrisisExerciseReview::ACTION_NONCONFORMITY;
        $fromFinding = CrisisExerciseReview::createAction($exercise, $findingId, $type, 0, '');
        $this->assertGreaterThan(0, $fromFinding);
        $DB->update(
            Nonconformity::getTable(),
            ['plugin_grcmanager_securityincidents_id' => 0],
            ['id' => $fromFinding]
        );

        // Test de plan et sa non-conformité, test de reprise.
        $plan = new ContinuityPlan();
        $planId = (int) $plan->add([
            'name' => $this->marker . ' plan', 'plan_type' => 'pri', 'entities_id' => 0,
        ]);
        $this->assertTrue($plan->getFromDB($planId));
        $testId = ContinuityPlanTesting::add($plan, [
            'test_date' => date('Y-m-d'), 'summary' => $this->marker . ' summary', 'gaps' => $this->marker . ' gap',
            BusinessProcessRecovery::EXERCISE_FIELD => $exerciseId,
        ]);
        $this->assertGreaterThan(0, $testId);
        $fromTest = ContinuityPlanTesting::createNonconformity($plan, $testId);
        $this->assertGreaterThan(0, $fromTest);
        $process = (int) (new BusinessProcess())->add([
            'name' => $this->marker . ' process', 'entities_id' => 0, 'rto_hours' => 4,
        ]);
        $this->assertGreaterThan(0, (int) (new BusinessProcessRecovery())->add([
            'plugin_grcmanager_businessprocesses_id' => $process,
            BusinessProcessRecovery::EXERCISE_FIELD   => $exerciseId,
            'test_date' => date('Y-m-d'), 'measured_minutes' => 60, 'comment' => $this->marker . ' comment',
        ]));

        $planTest = static fn (): array => self::tools()
            ->call('grc_get_continuity_plan', ['id' => $planId])->data['plan']['tests'][0];
        $recovery = static fn (): array => self::tools()
            ->call('grc_get_business_process', ['id' => $process])->data['process'];
        $this->assertSame($this->marker . ' gap', $planTest()['gaps']);
        $this->assertSame($this->marker . ' comment', $recovery()['tests'][0]['comment']);
        $this->assertContains($fromFinding, self::findings());
        $this->assertContains($fromTest, self::findings());

        $check = function () use ($planTest, $recovery, $fromTest): void {
            $this->assertSame(['', ''], [$planTest()['summary'], $planTest()['gaps']]);
            $this->assertSame('', $recovery()['tests'][0]['comment']);
            $this->assertSame('', $recovery()['last_recovery_test']['comment']);
            $this->assertSame(60, $recovery()['tests'][0]['measured_minutes'], 'Les mesures restent données.');
            $this->assertNotContains($fromTest, self::findings());
        };
        $reportId = $this->alert(0, (int) $exercise->fields['plugin_grcmanager_securityincidents_id']);
        $check();
        $this->assertNotContains($fromFinding, self::findings());

        // Exercice introuvable : provenance invérifiable, textes écartés même sans alerte connue.
        $DB->delete(WhistleblowingTables::REPORTS, ['id' => $reportId]);
        $this->assertSame($this->marker . ' gap', $planTest()['gaps']);
        $DB->delete(CrisisExercise::getTable(), ['id' => $exerciseId]);
        $check();
        $this->assertSame(1, countElementsInTable(ContinuityPlanTables::TESTS, ['id' => $testId]));
    }

    public function testAFindingNeverNamesAnIncidentThatIsNotExposed(): void
    {
        $incidentId = $this->incident('secret name');
        $name = $this->marker . ' secret name';
        $cve = 'CVE-2026-12345';
        $texts = [
            'title' => 'Fix ' . $cve . ' (incident "' . $name . '")',
            'description' => 'Plan, incident "' . $name . '".' . "\n\nVendor text.",
        ];
        $finding = $this->nonconformity('cve', $incidentId, ['cve_id' => $cve]);
        $this->assertTrue((new Nonconformity())->update(['id' => $finding] + $texts));
        $read = static function (array $scopes) use ($finding): array {
            $items = self::tools($scopes)->call('grc_list_findings', ['limit' => 50])->data['items'];

            return array_column($items, null, 'id')[$finding];
        };

        $shown = $read([McpRules::SCOPE_AUDITS, McpRules::SCOPE_INCIDENTS]);
        $this->assertSame($texts['title'], $shown['title']);
        $hidden = $read([McpRules::SCOPE_AUDITS]);
        $this->assertStringNotContainsString('secret name', (string) json_encode($hidden));
        $this->assertStringContainsString('Vendor text.', $hidden['description']);

        // Incident renommé, puis supprimé : l'ancien nom ne sort pas davantage.
        $this->assertTrue((new PluginGrcmanagerSecurityIncident())->update([
            'id' => $incidentId, 'name' => $this->marker . ' other',
        ]));
        $this->assertStringNotContainsString('secret name', (string) json_encode($read([McpRules::SCOPE_AUDITS])));
        $this->assertTrue((new PluginGrcmanagerSecurityIncident())->delete(['id' => $incidentId], true));
        $gone = $read(McpRules::SCOPES);
        $this->assertStringNotContainsString('secret name', (string) json_encode($gone));
        $this->assertSame($cve, $gone['title']);
    }

    public function testADocumentOfSuchAnIncidentIsNotListedAsEvidence(): void
    {
        global $DB;

        $control = (int) ($DB->request([
            'SELECT' => ['id'], 'FROM' => Control::getTable(), 'WHERE' => Control::getSystemSQLCriteria(),
            'ORDER' => 'id ASC', 'LIMIT' => 1,
        ])->current()['id'] ?? 0);
        $this->assertGreaterThan(0, $control);
        $incidentId = $this->incident('with a document');
        $file = 'mcp876-' . uniqid() . '.txt';
        file_put_contents(GLPI_TMP_DIR . '/' . $file, 'Fictitious');
        $document = (int) (new Document())->add([
            'name' => $this->marker, 'entities_id' => 0, '_filename' => [$file], '_tag_filename' => [$file],
        ]);
        $this->documents[] = $document;
        foreach ([[Control::class, $control], [PluginGrcmanagerSecurityIncident::class, $incidentId]] as [$type, $id]) {
            $this->assertGreaterThan(0, (int) (new Document_Item())->add([
                'documents_id' => $document, 'itemtype' => $type, 'items_id' => $id,
            ]));
        }
        $listed = static fn (array $scopes): array => array_column(
            self::tools($scopes)->call('grc_list_evidence', ['limit' => 50])->data['items'],
            'document_id'
        );
        $this->assertContains($document, $listed([McpRules::SCOPE_EVIDENCE]));

        // Document généré depuis l'incident : il en porte le nom.
        $DB->insert(RestrictedDocument::TABLE, [
            'documents_id' => $document, 'itemtype' => PluginGrcmanagerSecurityIncident::class,
            'items_id' => $incidentId,
        ]);
        $this->assertNotContains($document, $listed([McpRules::SCOPE_EVIDENCE]));
        $DB->delete(RestrictedDocument::TABLE, ['documents_id' => $document]);

        $this->alert(0, $incidentId);
        $this->assertNotContains($document, $listed(McpRules::SCOPES));
    }

    public function testTheOriginIsReadInTheAuditLogWithItsOwnKey(): void
    {
        $this->assertTrue(isIndex(AuditLog::getTable(), 'itemtype_action'));
        $class = WhistleblowReport::class;
        $before = RestrictedOrigin::ids();
        foreach (['acknowledge', 'reply', 'feedback', 'close'] as $action) {
            AuditLog::record('update', $class, 987654321, 0, 'success', ['action' => $action]);
        }
        $this->assertSame($before, RestrictedOrigin::ids(), 'Ces actions ne créent aucune fiche.');
    }
}
