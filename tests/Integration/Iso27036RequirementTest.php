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

use Contract;
use Contract_Supplier;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\Iso27036Block;
use GlpiPlugin\Grcmanager\DoraArrangement;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\Iso27036Feature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Install\Iso27036Tables;
use GlpiPlugin\Grcmanager\Iso27036Register;
use GlpiPlugin\Grcmanager\Iso27036Relationship;
use GlpiPlugin\Grcmanager\Iso27036Requirement;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Catalog;
use GlpiPlugin\Grcmanager\SupplierRisk;
use Supplier;

/**
 * Issue #1876 : registre ISO/IEC 27036 par entité et étapes suivies pour chaque fournisseur. Données
 * fictives ; assertions sur les codes et les valeurs, jamais sur des libellés traduits.
 */
final class Iso27036RequirementTest extends GrcmanagerIntegrationTestCase
{
    private const POINTS = 23;

    private const TODAY = '2026-03-01';

    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<string> */
    private array $frameworks = [];

    private int $entity = 0;

    private int $foreign = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->session = $_SESSION;
        $this->frameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_merge(
            $this->frameworks,
            [FrameworkSelection::ISO27036, FrameworkSelection::DORA]
        ));
        // Registres et étapes de ce test seulement (annulé avec la transaction).
        $DB->delete(Iso27036Tables::ENTITIES, ['id' => ['>', 0]]);
        $DB->delete(Iso27036Tables::STEPS, ['id' => ['>', 0]]);
        $this->entity = $this->createTestEntity(0, 'PHPUnit 27036 A');
        $this->foreign = $this->createTestEntity(0, 'PHPUnit 27036 B');
        Iso27036Requirement::resetCategories();
        $this->enter($this->entity);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        FrameworkConfig::save($this->frameworks);
        EntityPerimeter::reset();
        Iso27036Requirement::resetCategories();

        parent::tearDown();
    }

    private function enter(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    private function idOf(string $code): int
    {
        $point = new Iso27036Requirement();
        $this->assertTrue($point->getFromDBByCrit(['entities_id' => $this->entity, 'code' => $code]));

        return (int) $point->getID();
    }

    private function supplier(int $entityId, string $name): int
    {
        global $DB;

        $this->assertTrue((bool) $DB->insert(Supplier::getTable(), ['name' => $name, 'entities_id' => $entityId]));

        return (int) $DB->insertId();
    }

    /** @return array<string, list<string>> étape => clés des signaux */
    private function signalsOf(int $suppliersId): array
    {
        $view = Iso27036Relationship::view($suppliersId, self::TODAY);
        $this->assertNotNull($view);
        $keys = [];
        foreach ($view['steps'] as $step) {
            $keys[$step['code']] = array_column($step['signals'], 'key');
        }

        return $keys;
    }

    public function testNothingIsShownWhileTheFrameworkIsDisabled(): void
    {
        $this->assertContains(FrameworkSelection::ISO27036, FrameworkSelection::OPTIONAL);
        $this->assertSame(self::POINTS, Iso27036Requirement::setCategory($this->entity, 'followed'));
        $id = $this->idOf('2-7.3');
        $supplier = $this->supplier($this->entity, 'PHPUnit 27036');
        $this->assertTrue((new Iso27036Requirement())->can($id, UPDATE));
        $this->assertIsArray(Iso27036Requirement::getMenuContent());
        $this->assertNotSame([], Iso27036Feature::dashboardCards());
        $this->assertCount(3, Iso27036Feature::controlEvidence('A.5.20')['points'] ?? []);
        $this->assertNotNull(Iso27036Relationship::view($supplier, self::TODAY));

        FrameworkConfig::setEnabled(FrameworkSelection::ISO27036, false);
        $this->assertFalse((new Iso27036Requirement())->can($id, READ));
        $this->assertFalse(Iso27036Requirement::getMenuContent());
        $this->assertSame([], Iso27036Feature::dashboardCards());
        $this->assertSame(0, Iso27036Register::dashboardCard()['number']);
        $this->assertNull(Iso27036Feature::controlEvidence('A.5.20'));
        $this->assertNull(Iso27036Relationship::view($supplier, self::TODAY));
        $this->assertSame('rights', Iso27036Relationship::save($supplier, ['states' => ['2-7.1' => 'met']]));
        $this->assertNull(Iso27036Block::data()['iso27036_entities']);
    }

    public function testRegisterIsKeptAndClosedToOtherEntities(): void
    {
        Iso27036Requirement::setCategory($this->entity, 'followed');
        $id = $this->idOf('2-6.1.1');
        $point = new Iso27036Requirement();
        $this->assertFalse($point->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($point->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Raison fictive', 'code' => '2-7.1',
            'entities_id' => $this->foreign,
        ]));
        $this->assertSame($id, $this->idOf('2-6.1.1'), 'Code et entité ne changent pas.');
        $this->assertFalse((new Iso27036Requirement())->add(['entities_id' => $this->entity, 'code' => '2-9']));

        Iso27036Requirement::setCategory($this->entity, '');
        $this->assertSame([], Iso27036Requirement::availableRegisters());
        $this->assertSame(0, Iso27036Requirement::setCategory($this->entity, 'followed'));
        $this->assertSame(1, Iso27036Register::overview($this->entity)['summary']['not_applicable']);

        $this->enter($this->foreign);
        $this->assertFalse((new Iso27036Requirement())->can($id, READ));
        $this->assertNull(Iso27036Requirement::selectedRegister(
            Iso27036Requirement::availableRegisters(),
            $this->entity
        ));
        $this->assertNull(Iso27036Register::evidence('A.5.19'));
    }

    public function testAssessmentReadsTheRegister(): void
    {
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::ISO27036];
        $this->assertArrayNotHasKey($label, FrameworkAssessment::assessAll([]), 'Aucun registre.');
        Iso27036Requirement::setCategory($this->entity, 'followed');
        $this->assertTrue((new Iso27036Requirement())->update([
            'id' => $this->idOf('2-7.2'), 'implementation_status' => 'verified',
        ]));

        $assessments = FrameworkAssessment::assessAll([]);
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $assessments[$label]['basis']);
        $this->assertSame(self::POINTS, $assessments[$label]['applicable']);
        $this->assertSame(1, $assessments[$label]['done']);
        $this->assertSame(0, $assessments[$label]['compliant'], 'Vérifié sans preuve : écart.');
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::ISO27036);
        $this->assertStringContainsString('iso27036requirement.php', (string) ($detail['manage_url'] ?? ''));
        // 1 sur 23 : 4,3 %, arrondi.
        $this->assertSame(4, Iso27036Register::dashboardCard()['number']);
    }

    public function testStepsReadTheExistingRegisters(): void
    {
        global $DB;

        $supplier = $this->supplier($this->entity, 'PHPUnit 27036');
        $signals = $this->signalsOf($supplier);
        $this->assertContains('no_risk', $signals['2-7.1']);
        $this->assertContains('no_evaluation', $signals['2-7.2']);
        $this->assertSame(['no_contract'], $signals['2-7.3']);
        $this->assertSame(['no_review'], $signals['2-7.4']);
        $this->assertSame([], $signals['2-7.5']);
        $this->assertSame([], Iso27036Relationship::overview(self::TODAY)['rows'], 'Fournisseur jamais suivi.');

        foreach ([[$this->entity, '2026-02-01'], [$this->foreign, '2020-01-01']] as [$entity, $review]) {
            $DB->insert(SupplierRisk::getTable(), [
                'title' => 'PHPUnit 27036', 'suppliers_id' => $supplier, 'entities_id' => $entity,
                'review_date' => $review, 'status' => 'identified',
            ]);
        }
        $DB->insert(Contract::getTable(), [
            'name' => 'PHPUnit 27036', 'entities_id' => $this->entity, 'begin_date' => '2025-04-01', 'duration' => 12,
        ]);
        $contract = (int) $DB->insertId();
        $DB->insert(Contract_Supplier::getTable(), ['contracts_id' => $contract, 'suppliers_id' => $supplier]);
        $DB->insert(DoraArrangement::getTable(), ['contracts_id' => $contract, 'exit_plan' => 2]);

        $signals = $this->signalsOf($supplier);
        $this->assertContains('risks', $signals['2-7.1']);
        $this->assertSame(['contracts'], $signals['2-7.3']);
        $this->assertSame(['review_overdue'], $signals['2-7.4']);
        $this->assertSame(['no_exit_plan', 'contract_end'], $signals['2-7.5']);
        $steps = array_column(Iso27036Relationship::view($supplier, self::TODAY)['steps'] ?? [], null, 'code');
        $this->assertSame('1', $steps['2-7.1']['signals'][0]['value'], 'Risque de l\'autre entité non compté.');
        $this->assertSame('2026-02-01', $steps['2-7.4']['signals'][0]['value']);

        $overview = Iso27036Relationship::overview(self::TODAY);
        $this->assertSame(1, $overview['total']);
        $this->assertSame(['met' => 0, 'applicable' => 5], $overview['rows'][0]['progress'], 'Aucun état déduit.');
    }

    public function testStepsAreSavedByAPersonInTheEntityOfTheSupplier(): void
    {
        global $DB;

        $supplier = $this->supplier($this->entity, 'PHPUnit 27036');
        $hidden = $this->supplier($this->foreign, 'PHPUnit 27036 B');
        $input = ['states' => ['2-7.1' => 'met', '2-7.5' => 'na', '2-7.2' => ''], 'notes' => ['2-7.1' => 'Note']];
        $this->assertSame('reason', Iso27036Relationship::save($supplier, $input));
        $this->assertSame(0, countElementsInTable(Iso27036Tables::STEPS, ['suppliers_id' => $supplier]));

        $input['notes']['2-7.5'] = 'Raison fictive';
        $this->assertSame('', Iso27036Relationship::save($supplier, $input));
        $this->assertSame('', Iso27036Relationship::save($supplier, $input), 'Renvoi identique.');
        $this->assertSame(2, countElementsInTable(Iso27036Tables::STEPS, ['suppliers_id' => $supplier]));
        $this->assertSame(
            ['met' => 1, 'applicable' => 4],
            Iso27036Relationship::view($supplier, self::TODAY)['progress'] ?? null
        );
        $this->assertSame(['total' => 1, 'met' => 1, 'na' => 0], Iso27036Relationship::stepTotals('2-7.1'));
        $this->assertNull(Iso27036Relationship::stepTotals('2-6.1.1'));
        $this->assertCount(6, Iso27036Relationship::csvRows(self::TODAY));

        // Fournisseur d'une autre entité, puis profil en lecture seule.
        $this->assertSame('rights', Iso27036Relationship::save($hidden, $input));
        $this->assertNull(Iso27036Relationship::view($hidden, self::TODAY));
        $_SESSION['glpiactiveprofile'][Iso27036Requirement::RIGHTNAME] = READ;
        $this->assertSame('rights', Iso27036Relationship::save($supplier, $input));
        $this->assertFalse(Iso27036Relationship::view($supplier, self::TODAY)['can_manage'] ?? null);
        $_SESSION['glpiactiveprofile'][Iso27036Requirement::RIGHTNAME] = 0;
        $this->assertNull(Iso27036Relationship::view($supplier, self::TODAY));
        $this->assertSame([], Iso27036Relationship::overview(self::TODAY)['rows']);

        $item = new Supplier();
        $item->getFromDB($supplier);
        Iso27036Relationship::forgetSupplier($item);
        $this->assertSame(0, countElementsInTable(Iso27036Tables::STEPS, ['suppliers_id' => $supplier]));
    }

    public function testScreensAndExportsAreRenderedAndEscaped(): void
    {
        $canary = '<b>27036</b>';
        Iso27036Requirement::setCategory($this->entity, 'followed');
        $id = $this->idOf('2-7.3');
        (new Iso27036Requirement())->update(['id' => $id, 'applicability' => 'partial', 'justification' => $canary]);
        $supplier = $this->supplier($this->entity, $canary);
        Iso27036Relationship::save($supplier, ['states' => ['2-7.1' => 'partial'], 'notes' => ['2-7.1' => $canary]]);

        $twig = TemplateRenderer::getInstance();
        $page = [
            'registers' => Iso27036Requirement::availableRegisters(), 'entity_id' => $this->entity,
            'overview' => Iso27036Register::overview($this->entity),
            'relationships' => Iso27036Relationship::overview(self::TODAY),
            'register_url' => '/r', 'export_url' => '/e', 'config_url' => '', 'assessment_url' => '/a',
            'sources' => Iso27036Catalog::SOURCE_URLS,
        ];
        $register = $twig->render('@grcmanager/iso27036_register.html.twig', $page);
        foreach (Iso27036Catalog::codes() as $code) {
            $this->assertStringContainsString(Iso27036Catalog::reference($code) . '</a>', $register);
        }
        $none = $twig->render('@grcmanager/iso27036_register.html.twig', ['overview' => null] + $page);
        $this->assertStringContainsString('grc-iso27036-empty', $none);
        $this->assertStringContainsString('grc-iso27036-suppliers', $none);

        $tab = $twig->render('@grcmanager/tabs/supplier_iso27036.html.twig', [
            'r' => Iso27036Relationship::view($supplier, self::TODAY),
        ]);
        $this->assertStringContainsString('name="states[2-7.5]"', $tab);
        ob_start();
        (new Iso27036Requirement())->showForm($id);
        $form = (string) ob_get_clean();
        $this->assertStringContainsString('grc-iso27036-step-totals', $form);
        foreach ([$register, $tab, $form, Iso27036Register::reportHtml($this->entity)] as $html) {
            $this->assertStringNotContainsString($canary, $html);
            $this->assertStringContainsString(htmlescape($canary), $html);
        }

        $html = $twig->render('@grcmanager/referentiels_iso27036_card.html.twig', [
            'card' => Iso27036Register::referentialCard(),
        ]);
        $this->assertStringContainsString('27036-2, 6.4.2', $html);
        $html = $twig->render(
            Iso27036Block::template(),
            Iso27036Block::data() + ['csrf_token' => 'x', 'can_edit_config' => true]
        );
        $this->assertStringContainsString('name="iso27036_followed[' . $this->entity . ']"', $html);
        $html = $twig->render(Iso27036Feature::controlEvidenceTemplate(), [
            'evidence' => Iso27036Feature::controlEvidence('A.5.22'),
        ]);
        $this->assertStringContainsString('27036-2, 7.4', $html);

        $csv = Iso27036Register::csvRows($this->entity);
        $this->assertCount(self::POINTS + 1, $csv);
        $this->assertSame([13], array_values(array_unique(array_map('count', $csv))));
        $this->assertSame('A.5.19, A.5.20', $csv[1][9]);
    }
}
