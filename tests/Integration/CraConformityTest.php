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
use GlpiPlugin\Grcmanager\CraConformity;
use GlpiPlugin\Grcmanager\CraDeclaration;
use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\CraTechnicalFile;
use GlpiPlugin\Grcmanager\Feature\CraConformityFeature;
use GlpiPlugin\Grcmanager\Install\CraConformityTables as Tables;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\RestrictedDocument;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Cra\CraConformityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Cra\CraRules;
use Supplier;

/**
 * Issue #1895 : classe, procédure, documentation technique et déclaration UE de conformité d'un produit CRA
 * fictif. Aucun libellé traduit comparé.
 */
final class CraConformityTest extends GrcmanagerIntegrationTestCase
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

    private function product(string $name): CraProduct
    {
        $id = (int) (new CraProduct())->add([
            'name' => $name, 'product_version' => '1.0', 'entities_id' => 0, 'support_end_date' => '2040-01-01',
        ]);
        $product = new CraProduct();
        $this->assertTrue($product->getFromDB($id));

        return $product;
    }

    /** @return array<string, mixed> formulaire « Classe et procédure » d'un produit par défaut en module A */
    private static function choices(): array
    {
        return [
            'core_functionality' => 'PHPUNIT-CRA-CORE', 'category' => 'none', 'class_reason' => 'PHPUNIT-CRA-MOTIF',
            'conformity_procedure' => 'a', 'procedure_reason' => 'PHPUNIT-CRA-MODULE',
        ];
    }

    /** @return array<string, string> formulaire de la déclaration */
    private static function declaration(): array
    {
        return [
            'manufacturer_name' => 'PHPUNIT-CRA-FABRICANT', 'manufacturer_address' => '1 rue de l exemple',
            'issue_place' => 'Paris', 'signatory_name' => 'Personne fictive', 'signatory_function' => 'Direction',
        ];
    }

    private function approve(CraProduct $product): bool
    {
        return CraDeclaration::approve($product, CraDeclaration::tabData($product)['fingerprint']);
    }

    public function testDecisionsAreKeptWithTheirReasons(): void
    {
        $product = $this->product('PHPUNIT-CRA-CONF-1');
        $id = (int) $product->getID();
        $this->assertSame([], CraConformity::rowOf($id));

        $this->assertTrue(CraConformity::save($product, self::choices()));
        $this->assertSame(['procedure', 'class'], array_column(CraConformity::decisions($id), 'kind'));
        // Rien de changé : aucune décision en double.
        $this->assertTrue(CraConformity::save($product, self::choices()));
        $this->assertCount(2, CraConformity::decisions($id));

        // Choix contraire à l'article 32 : enregistré, signalé, avec l'avis du plugin.
        $this->assertTrue(CraConformity::save($product, [
            'category' => 'III.II.2', 'procedure_reason' => 'PHPUNIT-CRA-CHOIX',
        ] + self::choices()));
        $decisions = CraConformity::decisions($id);
        $this->assertCount(4, $decisions);
        $this->assertSame(Rules::VERDICT_REFUSED, $decisions[0]['verdict']);
        $this->assertSame('III.II.2', $decisions[1]['value']);
        $this->assertSame(2, (int) $decisions[1]['users_id']);
        $overview = CraConformity::overviewOf(CraConformity::rowOf($id), $product->fields, '2026-12-28');
        $this->assertSame(Rules::CLASS_IMPORTANT_2, $overview['class']);
        $this->assertSame('procedure_refused', $overview['alerts'][0]['key']);
        $this->assertSame(1, $overview['open']);
    }

    public function testInvalidValuesAreNotStored(): void
    {
        $product = $this->product('PHPUNIT-CRA-CONF-2');
        $id = (int) $product->getID();
        $this->assertFalse(CraConformity::save($product, ['suppliers_id' => 99999999] + self::choices()));
        $this->assertSame([], CraConformity::rowOf($id));

        $this->assertTrue(CraConformity::save($product, [
            'category' => 'III.I.99', 'conformity_procedure' => 'z', 'certificate_date' => '2027-02-30',
            'status' => Rules::STATUS_APPROVED, 'users_id_approval' => 2, 'class_reason' => ['x'],
        ]));
        $row = CraConformity::rowOf($id);
        $this->assertSame('', $row['category']);
        $this->assertSame('', $row['conformity_procedure']);
        $this->assertSame('', (string) $row['class_reason']);
        $this->assertNull($row['certificate_date']);
        $this->assertSame(Rules::STATUS_DRAFT, $row['status'], 'Le statut ne se lit jamais dans la saisie.');
        $this->assertSame(0, (int) $row['users_id_approval']);
        $this->assertSame([], CraConformity::decisions($id));

        $supplierId = (int) (new Supplier())->add(['name' => 'PHPUNIT-CRA-ORGANISME', 'entities_id' => 0]);
        $this->assertTrue(CraConformity::save($product, ['suppliers_id' => $supplierId] + self::choices()));
        $this->assertSame($supplierId, (int) CraConformity::rowOf($id)['suppliers_id']);
        // Champ absent (sans lecture des fournisseurs) : valeur gardée.
        $this->assertTrue(CraConformity::save($product, self::choices()));
        $this->assertSame($supplierId, (int) CraConformity::rowOf($id)['suppliers_id']);
    }

    public function testApprovalFreezesTheDeclaration(): void
    {
        $product = $this->product('PHPUNIT-CRA-CONF-3');
        $id = (int) $product->getID();
        $this->assertFalse($this->approve($product), 'Éléments manquants.');
        $this->assertTrue(CraConformity::save($product, self::choices()));
        $this->assertTrue(CraDeclaration::save($product, self::declaration()));
        $this->assertFalse(CraDeclaration::approve($product, 'empreinte-perimee'));
        $this->assertSame([], CraDeclaration::versions($id));
        $this->assertSame('missing', CraDeclaration::evidence($id)['state']);

        $this->assertTrue($this->approve($product));
        $version = CraDeclaration::versions($id)[0];
        $pdf = (string) CraDeclaration::frozenPdf($id, 1);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(hash('sha256', $pdf), $version['sha256']);
        $this->assertNull(CraDeclaration::frozenPdf($id, 2));
        $documentId = (int) $version['documents_id'];
        $this->assertSame(CraProduct::class, RestrictedDocument::sourceOf($documentId)['itemtype'] ?? '');
        $this->assertSame('ok', CraDeclaration::evidence($id)['state']);

        // Approuvée : classe, procédure et contenu verrouillés, dates encore modifiables.
        $this->assertFalse($this->approve($product));
        $this->assertFalse(CraConformity::save($product, ['category' => 'IV.1'] + self::choices()));
        $this->assertFalse(CraDeclaration::save($product, ['issue_place' => 'Lyon']));
        $this->assertTrue(CraDeclaration::saveDates($product, [
            'market_date' => '2028-01-15', 'ce_marking_date' => '2028-01-10',
        ]));
        $row = CraConformity::rowOf($id);
        $this->assertSame('none', $row['category']);
        $this->assertSame('Paris', $row['issue_place']);
        $this->assertSame('2028-01-15', $row['market_date']);

        // Une nouvelle version du produit périme la déclaration.
        $this->assertTrue($product->update(['id' => $id, 'product_version' => '2.0']));
        $this->assertTrue($product->getFromDB($id));
        $this->assertContains('declaration_outdated', array_column(
            CraConformity::overviewOf($row, $product->fields, '2028-02-01')['alerts'],
            'key'
        ));
        $this->assertTrue(CraDeclaration::reopen($product));
        $this->assertFalse(CraDeclaration::reopen($product));
        $this->assertTrue($this->approve($product));
        $this->assertSame(['2.0', '1.0'], array_column(CraDeclaration::versions($id), 'product_version'));
        $this->assertSame($pdf, CraDeclaration::frozenPdf($id, 1));

        // Tout part avec le produit, documents compris.
        $this->assertTrue((new CraProduct())->delete(['id' => $id], true));
        foreach (Tables::ALL as $table) {
            $this->assertSame(0, countElementsInTable($table, [Tables::PRODUCT_FK => $id]), $table);
        }
        $this->assertFalse((new Document())->getFromDB($documentId));
    }

    public function testTechnicalFileIsSavedWithItsRules(): void
    {
        $product = $this->product('PHPUNIT-CRA-CONF-4');
        $id = (int) $product->getID();
        $this->assertSame([
            ['code' => 'VII.3', 'error' => CraRules::ERROR_NOT_APPLICABLE],
            ['code' => 'VII.6', 'error' => 'document'],
        ], CraTechnicalFile::save($id, [
            'VII.1.a' => ['status' => 'ready', 'justification' => 'PHPUNIT-CRA-USAGE'],
            'VII.1.c' => ['status' => 'not_applicable', 'justification' => 'Logiciel seul'],
            'VII.3'   => ['status' => 'not_applicable', 'justification' => 'Raison'],
            'VII.6'   => ['status' => 'ready', 'documents_id' => 99999999],
        ]));
        $this->assertSame(['VII.1.a', 'VII.1.c'], array_keys(CraTechnicalFile::rowsOf($id)));
        $this->assertSame(
            ['ready' => 1, 'applicable' => 12, 'rate' => 8],
            CraTechnicalFile::tabData($product)['summary']
        );
    }

    public function testScreensRender(): void
    {
        $product = $this->product('PHPUNIT-CRA-CONF-5');
        $id = (int) $product->getID();
        $this->assertTrue(CraConformity::save($product, ['category' => 'III.I.6'] + self::choices()));
        $this->assertTrue(CraDeclaration::save($product, self::declaration()));
        $tabs = [new CraConformity(), new CraTechnicalFile(), new CraDeclaration()];

        ob_start();
        foreach ($tabs as $tab) {
            $this->assertArrayHasKey(1, (array) $tab->getTabNameForItem($product));
            $this->assertTrue($tab::displayTabContentForItem($product));
        }
        CraProduct::showOverview();
        $this->assertTrue($product->showForm($id));
        $html = (string) ob_get_clean();
        foreach (
            [
                'PHPUNIT-CRA-CORE', 'PHPUNIT-CRA-MODULE', 'PHPUNIT-CRA-FABRICANT', 'id="grc-cra-VII-2-b"',
                'id="grc-cra-procedures"', 'id="grc-cra-decisions"', 'id="grc-cra-approval"', 'value="IV.3"',
                'data-alert="procedure_conditional"', 'name="sections[VII.8][status]"',
            ] as $expected
        ) {
            $this->assertStringContainsString($expected, $html);
        }
        foreach ([...array_keys(CraConformityFeature::pageHelp())] as $page) {
            $this->assertArrayHasKey($page, PageHelp::texts());
        }

        // Écrans après approbation, puis sans le référentiel : ni onglet ni contenu.
        $this->assertTrue($this->approve($product));
        ob_start();
        foreach ($tabs as $tab) {
            $this->assertTrue($tab::displayTabContentForItem($product));
        }
        $this->assertStringContainsString('id="grc-cra-versions"', (string) ob_get_clean());
        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::enabled(), [FrameworkSelection::CRA])));
        ob_start();
        foreach ($tabs as $tab) {
            $this->assertSame('', $tab->getTabNameForItem($product));
            $this->assertFalse($tab::displayTabContentForItem($product));
        }
        $this->assertSame('', (string) ob_get_clean());
    }
}
