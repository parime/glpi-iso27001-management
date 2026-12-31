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

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditorAccess;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\EvidencePack;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\SecurityIncidentPostMortem;
use GlpiPlugin\Grcmanager\SupplierRisk;
use PluginGrcmanagerSecurityIncident as Incident;
use Supplier;

/**
 * Issue #2005 : documents joints aux politiques et aux risques fournisseurs, rapports post-incident, et
 * lien depuis l'espace auditeur. Le dossier ne contient que ce que son auteur peut lire. Données fictives.
 */
final class EvidencePackAttachedItemsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<int> documents à purger : leurs fichiers survivent au retour en arrière de la base */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        foreach ($this->created as $id) {
            (new Document())->delete(['id' => $id], true);
        }
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function attach(string $itemtype, int $itemsId, string $name, int $entityId = 0): int
    {
        $file = 'pack2005-' . uniqid() . '.txt';
        file_put_contents(GLPI_TMP_DIR . '/' . $file, $name . uniqid());
        $id = (int) (new Document())->add([
            'name' => $name, 'entities_id' => $entityId, '_filename' => [$file], '_tag_filename' => [$file],
        ]);
        $this->assertGreaterThan(0, $id);
        $this->created[] = $id;
        (new Document_Item())->add(['documents_id' => $id, 'itemtype' => $itemtype, 'items_id' => $itemsId]);

        return $id;
    }

    private function policy(string $title): int
    {
        $id = (int) (new Policy())->add(['title' => $title, 'status' => 'draft']);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function supplierRisk(string $title, int $entityId = 0): int
    {
        $supplier = (int) (new Supplier())->add(['name' => 'Fournisseur fictif 2005', 'entities_id' => $entityId]);
        $id = (int) (new SupplierRisk())->add([
            'title' => $title, 'suppliers_id' => $supplier, 'entities_id' => $entityId,
            'probability' => 2, 'impact' => 2,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @return array{0: Incident, 1: int} */
    private function incidentWithReport(string $name): array
    {
        $incident = new Incident();
        $id = (int) $incident->add(['name' => $name, 'content' => 'Contenu fictif', 'entities_id' => 0]);
        $incident->getFromDB($id);
        $documentsId = SecurityIncidentPostMortem::archive($incident);
        $this->assertGreaterThan(0, $documentsId);
        $this->created[] = $documentsId;

        return [$incident, $documentsId];
    }

    /** @return array<string, list<int>> groupe ou code => documents */
    private function contents(int $entityId = 0): array
    {
        $found = [];
        foreach (EvidencePack::collect($entityId)['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $key = $group['key'] === 'reports' ? $row['code'] : $group['key'];
                $found[$key] = array_merge($found[$key] ?? [], array_column($row['links'], 'documents_id'));
            }
        }

        return $found;
    }

    public function testAttachedDocumentsAndPostIncidentReportsEnterThePack(): void
    {
        global $DB;

        $policyDoc = $this->attach(Policy::class, $this->policy('Politique fictive 2005'), 'Annexe politique 2005');
        $riskDoc = $this->attach(SupplierRisk::class, $this->supplierRisk('Risque fictif 2005'), 'Attestation 2005');
        [$incident, $report] = $this->incidentWithReport('Incident fictif 2005');
        // Autre pièce réservée du même incident : jamais reprise comme rapport.
        $other = $this->attach(Incident::class, $incident->getID(), 'Trace technique 2005');
        RestrictedDocument::register($other, $incident);
        $this->policy('Politique sans document 2005');

        $contents = $this->contents();
        $this->assertContains($policyDoc, $contents['policies']);
        $this->assertContains($riskDoc, $contents['supplier_risks']);
        $this->assertContains($report, $contents['A.5.27']);
        $this->assertNotContains($other, array_merge(...array_values($contents)));

        $data = EvidencePack::collect(0);
        $index = implode('', EvidencePack::renderIndex(0, $data, '2032-01-01 10:00:00'));
        $this->assertStringContainsString('Politique fictive 2005', $index);
        $this->assertStringNotContainsString('Politique sans document 2005', $index);

        $result = EvidencePack::generate(0);
        $this->assertSame('', $result['error']);
        $row = $DB->request(['FROM' => EvidencePack::TABLE, 'WHERE' => ['id' => $result['id']]])->current();
        $this->created[] = (int) $row['documents_id'];
        $this->assertContains($report, json_decode((string) $row['documents'], true));
        $cited = array_column(json_decode((string) $row['items'], true), 0);
        $this->assertContains(Policy::class, $cited);
        $this->assertContains(SupplierRisk::class, $cited);

        // Une autre personne ne le lit que si elle peut lire chaque fiche et chaque pièce citées.
        $_SESSION['glpiID'] = $this->createTestUser('Relecteur', 'Fictif2005');
        $this->assertTrue(EvidencePack::canRead($result['id']));
        foreach ([Policy::RIGHTNAME, SupplierRisk::RIGHTNAME, Incident::$rightname] as $right) {
            $saved = $_SESSION['glpiactiveprofile'][$right];
            $_SESSION['glpiactiveprofile'][$right] = 0;
            $this->assertFalse(EvidencePack::canRead($result['id']), $right);
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }
    }

    public function testNothingThePersonCannotReadIsCollected(): void
    {
        $policyDoc = $this->attach(Policy::class, $this->policy('Politique fictive 2005'), 'Annexe politique 2005');
        $risk = $this->supplierRisk('Risque fictif 2005');
        $riskDoc = $this->attach(SupplierRisk::class, $risk, 'Attestation 2005');
        [$incident, $report] = $this->incidentWithReport('Incident fictif 2005');
        // Document public joint à un risque d'une entité hors du périmètre.
        $other = $this->createTestEntity(0, 'Entité fictive 2005');
        $foreign = $this->attach(SupplierRisk::class, $this->supplierRisk('Risque ailleurs 2005', $other), 'Doc 2005');
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        EntityPerimeter::reset();
        $this->assertNotContains($foreign, $this->contents()['supplier_risks']);

        $rights = [
            Policy::RIGHTNAME => $policyDoc, SupplierRisk::RIGHTNAME => $riskDoc, Incident::$rightname => $report,
        ];
        foreach ($rights as $right => $documentsId) {
            $saved = $_SESSION['glpiactiveprofile'][$right];
            $_SESSION['glpiactiveprofile'][$right] = 0;
            $this->assertNotContains($documentsId, array_merge(...array_values($this->contents())), $right);
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }

        // Droit « ses incidents » seulement : ni l'incident ni son rapport.
        $saved = $_SESSION['glpiactiveprofile'][Incident::$rightname];
        $_SESSION['glpiactiveprofile'][Incident::$rightname] = Incident::READMY;
        $me = $_SESSION['glpiID'];
        $_SESSION['glpiID'] = $this->createTestUser('Tiers', 'Fictif2005');
        $this->assertNotContains($report, $this->contents()['A.5.27']);
        $_SESSION['glpiID'] = $me;
        $_SESSION['glpiactiveprofile'][Incident::$rightname] = $saved;

        $this->assertContains($report, $this->contents()['A.5.27']);
        $incident->delete(['id' => $incident->getID()]);
        $this->assertNotContains($report, $this->contents()['A.5.27'], 'incident à la corbeille');
    }

    public function testReportOfAnIncidentFromAnInternalAlertIsNeverAdded(): void
    {
        global $DB;

        [$incident, $report] = $this->incidentWithReport('Incident sensible 2005');
        $DB->insert('glpi_plugin_grcmanager_auditlogs', [
            'action' => 'update', 'itemtype' => \GlpiPlugin\Grcmanager\WhistleblowReport::class, 'items_id' => 1,
            'plugin_grcmanager_securityincidents_id' => $incident->getID(), 'result' => 'success',
        ]);
        $this->assertNotContains($report, $this->contents()['A.5.27']);
    }

    public function testAuditorSpaceLinksToThePackOnlyWithTheRight(): void
    {
        $audit = new Audit();
        $audit->getFromDB((int) $audit->add(['title' => 'Audit fictif 2005', 'entities_id' => 0]));
        $links = AuditorAccess::buildSpace($audit, 2)['pack'];
        $this->assertStringContainsString('evidencepack.php?entities_id=0', $links['page']);

        $result = EvidencePack::generate(0);
        $this->assertSame('', $result['error']);
        $links = EvidencePack::auditorLinks(0);
        $this->assertStringContainsString('docid=', $links['download']);
        ob_start();
        AuditorAccess::showSpace($audit, 2);
        $this->assertStringContainsString('grc-auditor-pack-download', (string) ob_get_clean());

        $this->assertSame([], EvidencePack::auditorLinks(987654321));
        $_SESSION['glpiactiveprofile'][EvidencePack::RIGHTNAME] = 0;
        $this->assertSame([], EvidencePack::auditorLinks(0));
        ob_start();
        AuditorAccess::showSpace($audit, 2);
        $this->assertStringNotContainsString('grc-auditor-pack', (string) ob_get_clean());
    }
}
