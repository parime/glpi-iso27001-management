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
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Install\RedTables;
use GlpiPlugin\Grcmanager\RedAssessment;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Red\RedRules;

/**
 * Issue #1879 : évaluation RED (EN 18031) de produits fictifs du registre CRA. Indépendant de la
 * langue : seuls les codes, les états et les valeurs enregistrées sont comparés.
 */
final class RedAssessmentTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        $this->enable([FrameworkSelection::CRA, FrameworkSelection::EN18031]);
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    /** @param list<string> $frameworks */
    private function enable(array $frameworks): void
    {
        $others = array_diff($this->savedFrameworks, [FrameworkSelection::CRA, FrameworkSelection::EN18031]);
        FrameworkConfig::save(array_values(array_merge($others, $frameworks)));
    }

    private function product(string $name): CraProduct
    {
        $product = new CraProduct();
        $id = (int) $product->add(['name' => $name, 'product_version' => '1.0', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($product->getFromDB($id));

        return $product;
    }

    /** Partie 1 appliquée en partie, parties 2 et 3 écartées. */
    private function decide(CraProduct $product): void
    {
        $this->assertTrue(RedAssessment::saveParts($product, [
            '1' => [
                'applies' => 'yes', 'basis' => 'partial', 'procedure' => 'III', 'conclusion' => 'PHPUNIT-RED-CONCL',
            ],
            '2' => ['applies' => 'no', 'reason' => 'Aucune donnée personnelle.'],
            '3' => ['applies' => 'no', 'reason' => 'Aucun paiement.'],
        ]));
    }

    public function testModuleNeedsItsFrameworkAndTheCraRegister(): void
    {
        $this->assertTrue(RedAssessment::canView());
        $this->enable([FrameworkSelection::EN18031]);
        $this->assertFalse(RedAssessment::canView(), 'Le registre des produits est celui du CRA.');
        $this->enable([FrameworkSelection::CRA]);
        $this->assertFalse(RedAssessment::canView());
        $this->assertNull(RedAssessment::measures());
        $this->assertSame(0, RedAssessment::toApproveCard()['number']);
        ob_start();
        RedAssessment::showFrame($this->product('PHPUNIT-RED-0'));
        $this->assertSame('', (string) ob_get_clean());
    }

    public function testAnswersAreCheckedThenSaved(): void
    {
        $product = $this->product('PHPUNIT-RED-1');
        $productId = (int) $product->getID();
        $documentId = (int) (new Document())->add(['name' => 'PHPUNIT-RED-DOC', 'entities_id' => 0]);
        (new Document_Item())->add([
            'documents_id' => $documentId, 'itemtype' => CraProduct::class, 'items_id' => $productId,
            'entities_id'  => 0,
        ]);

        // Aucune partie décidée : aucune réponse enregistrée.
        $this->assertTrue(RedAssessment::saveAnswers($product, ['ACM-1' => ['status' => 'compliant']]));
        $this->assertSame([], RedAssessment::answersOf($productId));

        $this->decide($product);
        $this->assertFalse(RedAssessment::saveAnswers($product, [
            'ACM-1' => ['status' => 'compliant', 'documents_id' => $documentId],
            'ACM-2' => ['status' => 'not_applicable'],
            'AUM-1' => ['status' => 'partial', 'documents_id' => 99999999],
            'LGM-1' => ['status' => 'compliant'],
            'R1.2'  => ['status' => RedRules::CONCERNED],
            'X-1'   => ['status' => 'compliant'],
        ]));
        $answers = RedAssessment::answersOf($productId);
        ksort($answers);
        $this->assertSame(['ACM-1', 'R1.2'], array_keys($answers), 'Rien pour une réponse refusée ou hors partie.');
        $this->assertSame($documentId, (int) $answers['ACM-1']['documents_id']);

        // Une seule ligne par code après une seconde saisie.
        $this->assertTrue(RedAssessment::saveAnswers($product, ['ACM-1' => ['status' => 'partial']]));
        $this->assertSame('partial', RedAssessment::answersOf($productId)['ACM-1']['status']);
        $this->assertSame(2, countElementsInTable(RedTables::ANSWERS, [RedTables::PRODUCT_FK => $productId]));

        $assessments = FrameworkAssessment::assessAll([]);
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::EN18031];
        $this->assertSame(FrameworkSelection::EN18031, $assessments[$label]['key']);
        $this->assertGreaterThanOrEqual(31, $assessments[$label]['applicable']);

        // Tout part avec le produit.
        $this->assertTrue((new CraProduct())->delete(['id' => $productId], true));
        foreach (RedTables::ALL as $table) {
            $this->assertSame(0, countElementsInTable($table, [RedTables::PRODUCT_FK => $productId]), $table);
        }
    }

    public function testApprovalFreezesWhatWasRead(): void
    {
        $product = $this->product('PHPUNIT-RED-2');
        $productId = (int) $product->getID();
        $this->assertFalse(RedAssessment::approve($product, RedAssessment::pageData($product)['fingerprint']));

        $this->decide($product);
        $read = RedAssessment::pageData($product);
        $this->assertSame([], $read['missing']);
        $this->assertTrue(RedAssessment::saveAnswers($product, ['ACM-1' => ['status' => 'compliant']]));
        $this->assertFalse(RedAssessment::approve($product, $read['fingerprint']), 'Contenu changé depuis la lecture.');
        $this->assertTrue(RedAssessment::approve($product, RedAssessment::pageData($product)['fingerprint']));

        // Figée : plus de modification, même par une requête directe.
        $this->assertFalse(RedAssessment::saveAnswers($product, ['ACM-1' => ['status' => 'partial']]));
        $this->assertFalse(RedAssessment::saveParts($product, ['1' => ['applies' => 'no']]));
        $this->assertSame('compliant', RedAssessment::answersOf($productId)['ACM-1']['status']);
        $data = RedAssessment::pageData($product);
        $this->assertFalse($data['can_edit']);
        $this->assertFalse($data['outdated']);

        // Nouvelle version du produit : l'approbation est signalée comme dépassée.
        $this->assertTrue($product->update(['id' => $productId, 'product_version' => '2.0']));
        $this->assertTrue($product->getFromDB($productId));
        $this->assertTrue(RedAssessment::pageData($product)['outdated']);

        $this->assertTrue(RedAssessment::reopen($product));
        $this->assertFalse(RedAssessment::reopen($product));
        $this->assertTrue(RedAssessment::saveAnswers($product, ['ACM-1' => ['status' => 'partial']]));
        $this->assertTrue(RedAssessment::approve($product, RedAssessment::pageData($product)['fingerprint']));
        $numbers = array_column(RedAssessment::versionsOf($productId), 'version');
        $this->assertSame([2, 1], array_map(intval(...), $numbers));

        // La première version garde son contenu.
        $first = RedAssessment::pageData($product, 1);
        $this->assertTrue($first['intact']);
        $this->assertSame('1.0', $first['product']['version']);
        $this->assertSame('compliant', $first['families']['ACM'][0]['status']);
    }

    public function testAlteredVersionIsReported(): void
    {
        global $DB;

        $product = $this->product('PHPUNIT-RED-3');
        $this->decide($product);
        $this->assertTrue(RedAssessment::approve($product, RedAssessment::pageData($product)['fingerprint']));
        $where = [RedTables::PRODUCT_FK => (int) $product->getID()];
        $DB->update(RedTables::VERSIONS, ['snapshot' => '{}'], $where);
        $this->assertFalse(RedAssessment::pageData($product, 1)['intact']);
        $this->expectException(NotFoundHttpException::class);
        RedAssessment::show($product, 9);
    }

    public function testScreensRender(): void
    {
        $product = $this->product('PHPUNIT-RED-4');
        ob_start();
        RedAssessment::show($product);
        $this->assertStringNotContainsString('grc-red-ACM-1', (string) ob_get_clean(), 'Rien à évaluer.');

        $this->decide($product);
        $this->assertTrue(RedAssessment::saveAnswers($product, [
            'R1.2' => ['status' => RedRules::CONCERNED, 'justification' => 'PHPUNIT-RED-JUSTIF'],
        ]));
        ob_start();
        RedAssessment::show($product);
        RedAssessment::showList();
        $this->assertTrue($product->showForm($product->getID()));
        $html = (string) ob_get_clean();
        foreach (
            ['PHPUNIT-RED-4', 'PHPUNIT-RED-JUSTIF', 'PHPUNIT-RED-CONCL', 'id="grc-red-ACM-1"', 'id="grc-red-R1-2"',
                'name="answers[RLM-1][status]"', 'name="parts[1][procedure]"', 'name="approve"', 'id="grc-red-frame"',
                'https://eur-lex.europa.eu/eli/dec_impl/2025/138/oj'] as $expected
        ) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringNotContainsString('id="grc-red-LGM-1"', $html, 'Exigence de la partie 2, écartée.');

        $this->assertTrue(RedAssessment::approve($product, RedAssessment::pageData($product)['fingerprint']));
        ob_start();
        RedAssessment::show($product, 1);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPUNIT-RED-JUSTIF', $html);
        $this->assertStringNotContainsString('name="approve"', $html);
        $this->assertStringNotContainsString('name="save_parts"', $html);
        $this->assertSame(44, RedAssessment::referentialCard()['count']);
    }
}
