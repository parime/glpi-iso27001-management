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
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\FinopsCosts;
use GlpiPlugin\Grcmanager\SupplierSecurityTab;
use PHPUnit\Framework\Attributes\DataProvider;
use Supplier;

/**
 * Issue #1992 : coûts cloud de FinOps sur la fiche fournisseur et le processus métier, avec une fausse
 * API. Les textes ne sont pas comparés : la suite tourne en anglais et en français.
 */
final class FinopsCostsTest extends GrcmanagerIntegrationTestCase
{
    private const MARKER = 'id="grc-finops-costs"';
    private const TODAY = '2026-01-31';

    protected function setUp(): void
    {
        parent::setUp();
        FakeFinopsCostApi::reset();
    }

    private static function costs(): FinopsCosts
    {
        return new FinopsCosts(FakeFinopsCostApi::class, true);
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(string $provider, string $month, string $currency, float $cost): array
    {
        return ['provider' => $provider, 'month' => $month, 'currency' => $currency, 'cost' => $cost];
    }

    /**
     * @return array<string, mixed>
     */
    private static function itemRow(string $itemtype, int $id, string $provider, string $currency, float $cost): array
    {
        return ['itemtype' => $itemtype, 'items_id' => $id] + self::row($provider, '2025-12', $currency, $cost);
    }

    /**
     * @return array<string, mixed>
     */
    private static function dependency(string $itemtype, int $id, int $depth = 0): array
    {
        return ['itemtype' => $itemtype, 'items_id' => $id, 'depth' => $depth];
    }

    /**
     * @param array<string, mixed>|null $view
     */
    private static function render(?array $view): string
    {
        return TemplateRenderer::getInstance()->render('@grcmanager/tabs/_finops_costs.html.twig', ['costs' => $view]);
    }

    public function testSupplierCostAndSharePerCurrency(): void
    {
        FakeFinopsCostApi::$supplierRows = [
            self::row('cloud-a', '2025-11', 'EUR', 100.0),
            self::row('cloud-a', '2025-12', 'EUR', 50.0),
            self::row('cloud-b', '2025-12', 'USD', 30.0),
        ];
        FakeFinopsCostApi::$providerRows = [
            ...FakeFinopsCostApi::$supplierRows,
            self::row('cloud-c', '2025-12', 'EUR', 450.0),
            // Avoirs supérieurs aux coûts : ne fausse pas la part des autres.
            self::row('cloud-d', '2025-12', 'EUR', -80.0),
        ];
        $view = self::costs()->forSupplier(7, self::TODAY);
        $this->assertNotNull($view);
        $this->assertSame(['2025-01', '2025-12', 2], [$view['from'], $view['to'], $view['months']]);
        $this->assertSame([
            ['currency' => 'EUR', 'cost' => 150.0, 'share' => 25.0],
            ['currency' => 'USD', 'cost' => 30.0, 'share' => 100.0],
        ], $view['totals']);
        $this->assertSame(['cloud-a', 'cloud-b'], $view['providers']);
        $this->assertSame([
            ['forSupplier', 7, '2025-01', '2025-12'],
            ['byProvider', '2025-01', '2025-12'],
        ], FakeFinopsCostApi::$calls);

        $html = self::render($view);
        $this->assertStringContainsString(self::MARKER, $html);
        $this->assertStringContainsString('/plugins/finops/front/dependency.php?months=12', $html);
        $this->assertStringContainsString('150.00 EUR', str_replace(',', '.', $html));
        $this->assertStringNotContainsString('180', $html, 'Deux monnaies ne sont jamais additionnées.');
    }

    public function testCreditsHaveNoShare(): void
    {
        FakeFinopsCostApi::$supplierRows = [self::row('cloud-a', '2025-12', 'EUR', -5.0)];
        FakeFinopsCostApi::$providerRows = FakeFinopsCostApi::$supplierRows;
        $view = self::costs()->forSupplier(7, self::TODAY);
        $this->assertSame([['currency' => 'EUR', 'cost' => -5.0, 'share' => null]], $view['totals'] ?? null);
    }

    public function testProcessCostGroupsTheItemsByType(): void
    {
        FakeFinopsCostApi::$itemRows = [
            self::itemRow('Computer', 1, 'cloud-a', 'EUR', 10.0),
            self::itemRow('Computer', 2, 'cloud-a', 'EUR', 20.0),
            self::itemRow('Computer', 3, 'cloud-b', 'EUR', 40.0),
            self::itemRow('Appliance', 1, 'cloud-a', 'USD', 5.0),
        ];
        $view = self::costs()->forDependencies([
            self::dependency('Computer', 1),
            self::dependency('Computer', 2),
            self::dependency('Appliance', 1),
            self::dependency('Supplier', 9),
            self::dependency('Computer', 3, 1),
        ], self::TODAY);
        $this->assertNotNull($view);
        $this->assertTrue($view['has_indirect']);
        $this->assertSame([
            ['currency' => 'EUR', 'cost' => 30.0, 'all' => 70.0],
            ['currency' => 'USD', 'cost' => 5.0, 'all' => 5.0],
        ], $view['totals']);
        $this->assertSame([
            ['provider' => 'cloud-b', 'currency' => 'EUR', 'cost' => 0.0, 'all' => 40.0],
            ['provider' => 'cloud-a', 'currency' => 'EUR', 'cost' => 30.0, 'all' => 30.0],
            ['provider' => 'cloud-a', 'currency' => 'USD', 'cost' => 5.0, 'all' => 5.0],
        ], $view['lines']);
        // Un seul appel par type ; aucun pour un type qui ne porte pas de coût.
        $this->assertSame([
            ['forItems', 'Computer', [1, 2, 3], '2025-01', '2025-12'],
            ['forItems', 'Appliance', [1], '2025-01', '2025-12'],
        ], FakeFinopsCostApi::$calls);
        $this->assertStringContainsString('cloud-b', self::render($view));
    }

    public function testProviderNamesAreEscaped(): void
    {
        $name = '<script>alert(1)</script>';
        FakeFinopsCostApi::$supplierRows = [self::row($name, '2025-12', 'EUR', 1.0)];
        FakeFinopsCostApi::$itemRows = [self::itemRow('Computer', 1, $name, 'EUR', 1.0)];
        $views = [
            self::costs()->forSupplier(7, self::TODAY),
            self::costs()->forDependencies([self::dependency('Computer', 1)], self::TODAY),
        ];
        foreach ($views as $view) {
            $html = self::render($view);
            $this->assertStringNotContainsString($name, $html);
            $this->assertStringContainsString('&lt;script&gt;', $html);
        }
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool}>
     */
    public static function silentCases(): array
    {
        return [
            'plugin inactif' => [FakeFinopsCostApi::class, false, true, false],
            'classe absente' => ['GlpiPlugin\\Finops\\Missing', true, true, false],
            'sans version'   => [self::class, true, true, false],
            'sans droit'     => [FakeFinopsCostApi::class, true, false, false],
            'erreur FinOps'  => [FakeFinopsCostApi::class, true, true, true],
        ];
    }

    #[DataProvider('silentCases')]
    public function testNothingIsShownAndThePageSurvives(string $api, bool $active, bool $right, bool $broken): void
    {
        FakeFinopsCostApi::$supplierRows = [self::row('cloud-a', '2025-12', 'EUR', 1.0)];
        FakeFinopsCostApi::$itemRows = [self::itemRow('Computer', 1, 'cloud-a', 'EUR', 1.0)];
        FakeFinopsCostApi::$available = $right;
        FakeFinopsCostApi::$broken = $broken;
        $costs = new FinopsCosts($api, $active);
        $this->assertNull($costs->forSupplier(7, self::TODAY));
        $this->assertNull($costs->forDependencies([self::dependency('Computer', 1)], self::TODAY));
        $this->assertStringNotContainsString(self::MARKER, self::render(null));
    }

    public function testNoCostShowsNothing(): void
    {
        $this->assertNull(self::costs()->forSupplier(7, self::TODAY));
        $this->assertNull(self::costs()->forDependencies([], self::TODAY));
        $this->assertNull(self::costs()->forDependencies([self::dependency('Computer', 1)], self::TODAY));
    }

    /**
     * Fournisseur et processus sans coût importé, avec ou sans le vrai FinOps : les onglets s'affichent
     * sans le bloc.
     */
    public function testTabsWithoutCostKeepTheirContent(): void
    {
        $supplier = new Supplier();
        $supplier->getFromDB((int) $supplier->add(['name' => 'PHPUnit supplier 1992', 'entities_id' => 0]));
        $process = new BusinessProcess();
        $process->getFromDB((int) $process->add(['name' => 'PHPUnit process 1992', 'entities_id' => 0]));
        ob_start();
        $shown = SupplierSecurityTab::displayTabContentForItem($supplier)
            && BusinessProcessItem::displayTabContentForItem($process);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('grc-supplier-security-tab', $html);
        $this->assertStringNotContainsString(self::MARKER, $html);
    }
}
