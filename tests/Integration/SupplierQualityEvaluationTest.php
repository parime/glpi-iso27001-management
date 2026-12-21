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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Install\SupplierQualityTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Quality\SupplierQualityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\SupplierQualityEvaluation;
use Supplier;

/**
 * Issue #1507 (lot 7) : maîtrise des prestataires externes (ISO 9001, 8.4). Onglet « Qualité » des
 * fournisseurs proposé seulement avec ISO 9001 active, l'accès à la norme et le droit de la rubrique ;
 * évaluation, score, décision et réévaluation ; liste limitée aux entités ; suppression du fournisseur.
 * Données fictives ; aucun libellé comparé.
 */
final class SupplierQualityEvaluationTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $this->grant([]);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    /** @param array<string, int> $override */
    private function grant(array $override): void
    {
        $_SESSION['glpiactiveprofile'] = $override + [
            SectionRights::QUALITY   => ALLSTANDARDRIGHT,
            StandardRights::ISO9001  => READ,
            StandardRights::ISO27001 => READ,
            Supplier::$rightname     => ALLSTANDARDRIGHT,
        ] + $_SESSION['glpiactiveprofile'];
    }

    private function supplier(int $entityId = 0, string $name = 'Fournisseur fictif 1507-7'): Supplier
    {
        $item = new Supplier();
        $id = (int) $item->add(['name' => $name, 'entities_id' => $entityId]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    /** @param array<string, mixed> $input */
    private function evaluate(Supplier $supplier, array $input = []): int
    {
        return SupplierQualityEvaluation::evaluate($supplier, $input + [
            'evaluation_date' => '2026-03-10',
            'kind'            => Rules::KIND_SELECTION,
            'criteria'        => ['conformity' => 4, 'delivery' => 3, 'quality_system' => 4],
            'decision'        => Rules::DECISION_APPROVED,
        ]);
    }

    public function testTheTabNeedsTheActiveStandardItsAccessAndTheQualityRight(): void
    {
        $supplier = $this->supplier();
        $tab = new SupplierQualityEvaluation();
        $this->assertTrue(SupplierQualityEvaluation::canViewSupplier($supplier));
        $this->assertTrue(SupplierQualityEvaluation::canEvaluate($supplier));
        $this->assertNotSame('', $tab->getTabNameForItem($supplier));
        $this->assertNotEmpty(SupplierQualityEvaluation::getMenuContent());
        ActiveStandards::checkFor(SupplierQualityEvaluation::class);

        // Sans le droit de la rubrique.
        $this->grant([SectionRights::QUALITY => 0]);
        $this->assertSame('', $tab->getTabNameForItem($supplier));
        $this->assertFalse(SupplierQualityEvaluation::displayTabContentForItem($supplier));

        // Lecture seule de la rubrique : l'onglet s'ouvre, sans saisie.
        $this->grant([SectionRights::QUALITY => READ]);
        $this->assertNotSame('', $tab->getTabNameForItem($supplier));
        $this->assertFalse(SupplierQualityEvaluation::canEvaluate($supplier));
        $this->assertFalse(SupplierQualityEvaluation::tabData($supplier)['can_edit']);

        // Sans la lecture des fournisseurs.
        $this->grant([Supplier::$rightname => 0]);
        $this->assertSame('', $tab->getTabNameForItem($supplier));
        $this->assertSame([], SupplierQualityEvaluation::supplierList());

        // Sans l'accès à ISO 9001.
        $this->grant([StandardRights::ISO9001 => 0]);
        $this->assertSame('', $tab->getTabNameForItem($supplier));
        $this->assertEmpty(SupplierQualityEvaluation::getMenuContent());
        try {
            ActiveStandards::checkFor(SupplierQualityEvaluation::class);
            $this->fail('Sans accès à la norme, la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
        }

        // ISO 9001 inactive : rien n'apparaît, même avec tous les droits.
        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(SupplierQualityEvaluation::canView());
        $this->assertSame('', $tab->getTabNameForItem($supplier));
        $this->assertFalse(SupplierQualityEvaluation::displayTabContentForItem($supplier));
        $this->assertEmpty(SupplierQualityEvaluation::getMenuContent());
        try {
            ActiveStandards::checkFor(SupplierQualityEvaluation::class);
            $this->fail('Norme inactive : la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
        }
    }

    public function testAnEvaluationKeepsItsScoreDecisionAndReview(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $supplier = $this->supplier();
        $id = $this->evaluate($supplier, ['next_review_date' => '']);
        $this->assertGreaterThan(0, $id);
        $evaluation = new SupplierQualityEvaluation();
        $this->assertTrue($evaluation->getFromDB($id));
        $this->assertSame((int) $supplier->fields['entities_id'], (int) $evaluation->fields['entities_id']);
        // (4 + 3 + 4) / 3, ramené de 1-4 à 0-100 ; critères non notés ignorés.
        $this->assertSame(89, (int) $evaluation->fields['score']);
        $this->assertSame(3, (int) $evaluation->fields['score_delivery']);
        $this->assertSame(0, (int) $evaluation->fields['score_complaints']);
        $this->assertSame('2027-03-10', (string) $evaluation->fields['next_review_date'], 'Un an par défaut.');

        $data = SupplierQualityEvaluation::tabData($supplier);
        $this->assertTrue($data['can_edit']);
        $this->assertSame(Rules::STATUS_OK, $data['status']);
        $this->assertSame($id, $data['last']['id']);
        $this->assertTrue($data['can_delete'][$id]);

        // Une décision autre qu'« approuvé » exige ses conditions ; date future et aucun critère refusés.
        $this->assertSame(0, $this->evaluate($supplier, ['decision' => Rules::DECISION_CONDITIONAL]));
        $this->assertSame(0, $this->evaluate($supplier, ['evaluation_date' => '2026-03-11']));
        $this->assertSame(0, $this->evaluate($supplier, ['criteria' => ['conformity' => 0]]));
        $this->assertSame(0, $this->evaluate($supplier, ['decision' => 'unknown']));
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        // Réévaluation : non approuvé avec son motif ; la dernière évaluation fait le statut.
        $later = $this->evaluate($supplier, [
            'evaluation_date'  => '2026-03-10',
            'kind'             => Rules::KIND_EVENT,
            'criteria'         => ['conformity' => 1, 'delivery' => 1],
            'decision'         => Rules::DECISION_REJECTED,
            'justification'    => 'Livraisons non conformes repetees 1507-7',
            'next_review_date' => '2026-09-10',
        ]);
        $this->assertGreaterThan($id, $later);
        $data = SupplierQualityEvaluation::tabData($supplier);
        $this->assertSame(Rules::STATUS_REJECTED, $data['status']);
        $this->assertSame([$later, $id], array_column($data['evaluations'], 'id'));
        $this->assertSame(0, $data['last']['score']);

        // Le gabarit de l'onglet se compile et montre l'évaluation.
        $html = TemplateRenderer::getInstance()->render('@grcmanager/tabs/supplier_quality.html.twig', $data);
        $this->assertStringContainsString('Livraisons non conformes repetees 1507-7', $html);
        $this->assertStringContainsString('name="add_evaluation"', $html);
    }

    public function testTheListIsLimitedToTheEntitiesOfTheSessionAndFollowsTheLastEvaluation(): void
    {
        $this->freezeClock((int) strtotime('2026-03-10 09:00:00'));
        $entityA = $this->createTestEntity(0, 'PHPUnit 1507-7 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1507-7 B ' . bin2hex(random_bytes(3)));
        $inA = $this->supplier($entityA, 'Fournisseur qualite A 1507-7');
        $inB = $this->supplier($entityB, 'Fournisseur qualite B 1507-7');
        $this->assertGreaterThan(0, $this->evaluate($inA, [
            'evaluation_date' => '2025-03-01', 'next_review_date' => '2026-03-01',
        ]));
        $this->assertGreaterThan(0, $this->evaluate($inB, ['next_review_date' => '2026-03-20']));

        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $rows = SupplierQualityEvaluation::supplierList();
        $this->assertSame([(int) $inA->getID()], array_column($rows, 'suppliers_id'));
        $this->assertSame(Rules::STATUS_OVERDUE, $rows[0]['status']);
        $this->assertSame([], SupplierQualityEvaluation::forSupplier((int) $inB->getID()));

        $_SESSION['glpiactiveentities'] = [$entityA, $entityB];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA, $entityB]);
        $rows = SupplierQualityEvaluation::supplierList();
        $statuses = array_column($rows, 'status');
        $this->assertSame([Rules::STATUS_OVERDUE, Rules::STATUS_DUE_SOON], $statuses, 'Retard en tete.');
        $this->assertSame(1, SupplierQualityEvaluation::counts($rows)[Rules::STATUS_DUE_SOON]);
        $this->assertCount(1, SupplierQualityEvaluation::supplierList(Rules::STATUS_DUE_SOON));

        // La page de la liste s'affiche (gabarit compilé).
        $html = TemplateRenderer::getInstance()->render('@grcmanager/supplier_quality_list.html.twig', [
            'rows' => $rows, 'counts' => SupplierQualityEvaluation::counts($rows), 'status' => '',
            'labels' => SupplierQualityEvaluation::statusLabels(), 'url' => SupplierQualityEvaluation::getSearchURL(),
            'styles' => array_map(
                static fn (string $key): array => Rules::statusStyle($key),
                array_combine(Rules::STATUSES, Rules::STATUSES)
            ),
            'suppliers_url' => Supplier::getSearchURL(),
        ]);
        $this->assertStringContainsString('Fournisseur qualite B 1507-7', $html);

        // Fournisseur supprimé définitivement : ses évaluations disparaissent.
        $this->assertTrue((new Supplier())->delete(['id' => (int) $inB->getID()], true));
        $left = countElementsInTable(SupplierQualityTables::TABLE, ['suppliers_id' => (int) $inB->getID()]);
        $this->assertSame(0, $left);
        $this->assertCount(1, SupplierQualityEvaluation::supplierList());
    }
}
