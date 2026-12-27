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

use Appliance;
use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\CraAssessment;
use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Install\CraTables;
use GlpiPlugin\Grcmanager\Install\SbomTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Cra\CraCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules;

/**
 * Issue #1809 : produits du Cyber Resilience Act et évaluation de l'Annexe I, sur des produits
 * fictifs. Indépendant de la langue : seuls les codes, les états et les valeurs enregistrées sont
 * comparés.
 */
final class CraProductTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_values(array_unique(
            array_merge($this->savedFrameworks, [FrameworkSelection::CRA])
        )));
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function product(array $fields): int
    {
        return (int) (new CraProduct())->add($fields + ['entities_id' => 0]);
    }

    public function testRegisterFollowsTheFramework(): void
    {
        $this->assertTrue(CraProduct::canView());
        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::enabled(), [FrameworkSelection::CRA])));
        $this->assertFalse(CraProduct::canView());
        $this->assertFalse(CraProduct::getMenuContent());
        $this->assertSame([], CraProduct::products());
    }

    public function testRefusesInvalidProductsAndSanitizes(): void
    {
        $this->assertSame(0, $this->product(['name' => ' ']));
        $this->assertSame(0, $this->product(['name' => 'PHPUNIT-CRA-0', 'appliances_id' => 99999999]));
        $this->assertSame(0, $this->product(['name' => 'PHPUNIT-CRA-0', 'cvd_policy_url' => 'javascript:alert(1)']));

        $id = $this->product([
            'name' => ' PHPUNIT-CRA-1 ', 'support_end_date' => '2030-02-30',
            'vulnerability_contact' => ' security@example.com ', 'cvd_policy_url' => 'https://example.com/cvd',
        ]);
        $this->assertGreaterThan(0, $id);
        $product = new CraProduct();
        $this->assertTrue($product->getFromDB($id));
        $this->assertSame('PHPUNIT-CRA-1', $product->fields['name']);
        $this->assertNull($product->fields['support_end_date']);
        $this->assertSame('security@example.com', $product->fields['vulnerability_contact']);
        $this->assertSame('missing', CraProduct::supportBadge($product->fields, '2026-12-24')['state']);

        $this->assertTrue($product->update(['id' => $id, 'support_end_date' => '2026-01-31']));
        $this->assertTrue($product->getFromDB($id));
        $this->assertSame('warning', CraProduct::supportBadge($product->fields, '2026-12-24')['state']);
    }

    public function testAssessmentIsSavedWithItsRules(): void
    {
        $id = $this->product(['name' => 'PHPUNIT-CRA-2']);
        $documentId = (int) (new Document())->add(['name' => 'PHPUNIT-CRA-ANALYSE', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $documentId);
        $this->assertGreaterThan(0, (int) (new Document_Item())->add([
            'documents_id' => $documentId, 'itemtype' => CraProduct::class, 'items_id' => $id, 'entities_id' => 0,
        ]));
        $otherDocument = (int) (new Document())->add(['name' => 'PHPUNIT-CRA-AUTRE', 'entities_id' => 0]);
        $this->assertSame([$documentId], array_keys(CraProduct::documentsOf($id)));

        $refused = CraAssessment::save($id, [
            'I.1'   => [
                'status' => 'compliant', 'justification' => 'Analyse de risque faite.', 'documents_id' => $documentId,
            ],
            'I.2.g' => ['status' => 'not_applicable', 'justification' => 'Aucune donnée traitée.'],
            'I.2.m' => ['status' => 'not_applicable', 'justification' => ''],
            'II.1'  => ['status' => 'not_applicable', 'justification' => 'Raison'],
            'II.2'  => ['status' => 'partial', 'documents_id' => $otherDocument],
            'II.3'  => ['status' => 'bogus'],
            'II.4'  => ['status' => '', 'justification' => ''],
            'II.99' => ['status' => 'compliant'],
        ]);
        $this->assertSame(
            [
                ['code' => 'I.2.m', 'error' => CraRules::ERROR_JUSTIFICATION],
                ['code' => 'II.1', 'error' => CraRules::ERROR_NOT_APPLICABLE],
                ['code' => 'II.2', 'error' => 'document'],
                ['code' => 'II.3', 'error' => CraRules::ERROR_STATUS],
            ],
            $refused
        );
        $rows = CraProduct::assessmentsOf($id);
        $this->assertSame(['I.1', 'I.2.g'], array_keys($rows), 'Rien pour une exigence refusée ou laissée vide.');
        $this->assertSame($documentId, (int) $rows['I.1']['documents_id']);
        $this->assertSame(2, (int) $rows['I.1']['users_id']);

        // Mise à jour d'une ligne existante.
        $this->assertSame([], CraAssessment::save($id, ['I.1' => ['status' => 'partial', 'documents_id' => 0]]));
        $rows = CraProduct::assessmentsOf($id);
        $this->assertSame('partial', $rows['I.1']['status']);
        $this->assertSame(0, (int) $rows['I.1']['documents_id']);

        $summary = CraProduct::summaryOf(['id' => $id, 'support_end_date' => null], '2026-12-24');
        $this->assertSame(2, $summary['assessed']);
        $this->assertSame(21, $summary['applicable']);

        // Les évaluations partent avec le produit.
        $this->assertTrue((new CraProduct())->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(CraTables::ASSESSMENTS, ['plugin_grcmanager_craproducts_id' => $id]));
    }

    public function testEvidenceComesFromTheSbomAndVexOfTheAppliance(): void
    {
        global $DB;

        $applianceId = (int) (new Appliance())->add(['name' => 'PHPUNIT-CRA-APPLIANCE', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $applianceId);
        $id = $this->product([
            'name' => 'PHPUNIT-CRA-3', 'appliances_id' => $applianceId, 'support_end_date' => '2031-12-31',
            'vulnerability_contact' => 'security@example.com',
        ]);
        $product = new CraProduct();
        $this->assertTrue($product->getFromDB($id));

        $evidence = CraProduct::evidenceLinks($product->fields, '2026-12-24');
        $this->assertSame('missing', $evidence[CraCatalogDefaults::LINK_SBOM]['state']);
        $this->assertSame('missing', $evidence[CraCatalogDefaults::LINK_VEX]['state']);
        $this->assertSame('warning', $evidence[CraCatalogDefaults::LINK_CONTACT]['state'], 'Pas de politique.');
        $this->assertSame('ok', $evidence[CraCatalogDefaults::LINK_SUPPORT]['state']);

        $DB->insert(SbomTables::SBOMS, [
            'appliances_id' => $applianceId, 'product_version' => '2.1.0', 'format' => 'cyclonedx',
            'components' => 12, 'date_creation' => '2026-12-01 10:00:00',
        ]);
        $DB->insert(SbomTables::VEX, [
            'appliances_id' => $applianceId, 'vulnerability_id' => 'CVE-2026-0001', 'status' => 'affected',
            'date_mod' => '2026-12-02 10:00:00',
        ]);
        $evidence = CraProduct::evidenceLinks($product->fields, '2026-12-24');
        $this->assertSame('ok', $evidence[CraCatalogDefaults::LINK_SBOM]['state']);
        $this->assertStringContainsString('2.1.0', $evidence[CraCatalogDefaults::LINK_SBOM]['label']);
        $this->assertStringContainsString((string) $applianceId, $evidence[CraCatalogDefaults::LINK_SBOM]['url']);
        $this->assertSame(
            'warning',
            $evidence[CraCatalogDefaults::LINK_VEX]['state'],
            'Une vulnérabilité affecte le produit.'
        );

        // Onglet de l'application et carte de la page Référentiels.
        $appliance = new Appliance();
        $this->assertTrue($appliance->getFromDB($applianceId));
        $this->assertNotSame('', (new CraProduct())->getTabNameForItem($appliance));
        $this->assertSame([$id], array_map(
            static fn (array $row): int => (int) $row['id'],
            CraProduct::products(['appliances_id' => $applianceId])
        ));
        $card = CraProduct::referentialCard();
        $this->assertSame(22, $card['count']);
        $this->assertSame(['I', 'II'], array_column($card['parts'], 'part'));
        $this->assertSame(['notified_bodies', 'reporting', 'application'], array_column($card['deadlines'], 'key'));
    }

    public function testFrameworkAssessmentUsesTheProductAssessments(): void
    {
        $id = $this->product(['name' => 'PHPUNIT-CRA-4']);
        $this->assertSame([], CraAssessment::save($id, [
            'I.1'   => ['status' => 'compliant'],
            'I.2.g' => ['status' => 'not_applicable', 'justification' => 'Aucune donnée traitée.'],
        ]));
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::CRA];
        $assessments = FrameworkAssessment::assessAll([]);
        $this->assertArrayHasKey($label, $assessments);
        $this->assertSame(FrameworkSelection::CRA, $assessments[$label]['key']);
        $this->assertGreaterThanOrEqual(21, $assessments[$label]['applicable']);
        $this->assertGreaterThanOrEqual(1, $assessments[$label]['done']);
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::CRA);
        $this->assertNotNull($detail);
        $this->assertStringContainsString('craproduct.php', $detail['manage_url']);
    }

    public function testScreensRender(): void
    {
        $applianceId = (int) (new Appliance())->add(['name' => 'PHPUNIT-CRA-SCREENS', 'entities_id' => 0]);
        $id = $this->product([
            'name' => 'PHPUNIT-CRA-5', 'appliances_id' => $applianceId, 'support_end_date' => '2031-12-31',
            'vulnerability_contact' => 'security@example.com', 'cvd_policy_url' => 'https://example.com/cvd',
        ]);
        $this->assertSame([], CraAssessment::save($id, [
            'I.1'  => ['status' => 'compliant'],
            'II.1' => ['status' => 'partial', 'justification' => 'PHPUNIT-CRA-JUSTIF'],
        ]));
        $product = new CraProduct();
        $this->assertTrue($product->getFromDB($id));
        $appliance = new Appliance();
        $this->assertTrue($appliance->getFromDB($applianceId));

        $this->assertArrayHasKey(1, (array) (new CraAssessment())->getTabNameForItem($product));
        $this->assertSame('', (new CraAssessment())->getTabNameForItem($appliance));

        ob_start();
        $this->assertTrue($product->showForm($id));
        $this->assertTrue(CraAssessment::displayTabContentForItem($product));
        CraProduct::showOverview();
        $this->assertTrue(CraProduct::displayTabContentForItem($appliance));
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('PHPUNIT-CRA-5', $html);
        $this->assertStringContainsString('PHPUNIT-CRA-JUSTIF', $html);
        $this->assertStringContainsString('id="grc-cra-I-2-a"', $html);
        $this->assertStringContainsString('id="grc-cra-II-8"', $html);
        $this->assertStringContainsString('https://example.com/cvd', $html);
        $this->assertStringContainsString('name="assessment[II.1][status]"', $html);
        $this->assertStringContainsString(CraProduct::assessUrl($id), html_entity_decode($html));

        // Sans le référentiel : ni onglet ni contenu.
        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::enabled(), [FrameworkSelection::CRA])));
        $this->assertSame('', (new CraProduct())->getTabNameForItem($appliance));
        ob_start();
        $this->assertFalse(CraAssessment::displayTabContentForItem($product));
        $this->assertFalse(CraProduct::displayTabContentForItem($appliance));
        $this->assertSame('', (string) ob_get_clean());
    }
}
