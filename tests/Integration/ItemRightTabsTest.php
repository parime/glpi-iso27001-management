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
use CommonDBTM;
use Computer;
use ComputerModel;
use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\ApplicationSecurity;
use GlpiPlugin\Grcmanager\ApprovedApplication;
use GlpiPlugin\Grcmanager\AssetClassification;
use GlpiPlugin\Grcmanager\AssetSecurity360;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BusinessData;
use GlpiPlugin\Grcmanager\BusinessDataItem;
use GlpiPlugin\Grcmanager\BusinessDataProcess;
use GlpiPlugin\Grcmanager\BusinessImpact;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\BusinessProcessLink;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\BusinessProcessRisk;
use GlpiPlugin\Grcmanager\CausalLink;
use GlpiPlugin\Grcmanager\CodeSecurity;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlAutoTest;
use GlpiPlugin\Grcmanager\CrisisAlert;
use GlpiPlugin\Grcmanager\CrisisScenario;
use GlpiPlugin\Grcmanager\CrisisScenarioReadiness;
use GlpiPlugin\Grcmanager\DataSubjectExecution;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\HardwareModelEol;
use GlpiPlugin\Grcmanager\ProductSbom;
use GlpiPlugin\Grcmanager\RecoveryResource;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\SupplierReport;
use GlpiPlugin\Grcmanager\SupplierSecurityTab;
use GlpiPlugin\Grcmanager\ThreatModel;
use GlpiPlugin\Grcmanager\ZabbixMonitoring;
use PHPUnit\Framework\Attributes\DataProvider;
use Supplier;

/**
 * Contrôle des droits harmonisé, suite : onglets et liens suivent can(), avec le droit du profil et
 * l'entité. Données fictives ; aucun libellé traduit n'est comparé.
 */
final class ItemRightTabsTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        parent::tearDown();
    }

    /**
     * @template T of CommonDBTM
     * @param class-string<T>      $itemtype
     * @param array<string, mixed> $fields
     * @return T
     */
    private function create(string $itemtype, array $fields = []): CommonDBTM
    {
        $item = new $itemtype();
        $label = 'PHPU-DROITS-' . random_int(100000, 999999);
        $id = (int) $item->add($fields + ['name' => $label, 'title' => $label, 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id, $itemtype);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    /** Session placée dans une autre entité que celle des éléments créés. */
    private function moveToAnotherEntity(): void
    {
        $entityId = $this->createTestEntity(0, 'PHPU-DROITS-ENTITE');
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
    }

    /**
     * @param class-string $tab
     * @return array{bool, string} résultat et contenu de l'onglet
     */
    private static function show(string $tab, CommonDBTM $item, int $tabnum = 1): array
    {
        ob_start();
        try {
            $shown = (bool) $tab::displayTabContentForItem($item, $tabnum);
        } finally {
            $html = (string) ob_get_clean();
        }

        return [$shown, $html];
    }

    /** @return array<string, array{class-string, class-string<CommonDBTM>}> onglet, élément porteur */
    public static function editableTabs(): array
    {
        return [
            'impact'                  => [BusinessImpact::class, BusinessProcess::class],
            'éléments du processus'   => [BusinessProcessItem::class, BusinessProcess::class],
            'dépendances'             => [BusinessProcessLink::class, BusinessProcess::class],
            'données du processus'    => [BusinessDataProcess::class, BusinessProcess::class],
            'reprise'                 => [BusinessProcessRecovery::class, BusinessProcess::class],
            'ressources'              => [RecoveryResource::class, BusinessProcess::class],
            'éléments de la donnée'   => [BusinessDataItem::class, BusinessData::class],
            'processus de la donnée'  => [BusinessDataProcess::class, BusinessData::class],
        ];
    }

    /**
     * @param class-string             $tab
     * @param class-string<CommonDBTM> $itemtype
     */
    #[DataProvider('editableTabs')]
    public function testFormsOfATabFollowTheUpdateRight(string $tab, string $itemtype): void
    {
        $item = $this->create($itemtype);

        [$shown, $html] = self::show($tab, $item);
        $this->assertTrue($shown);
        $this->assertStringContainsString('type="submit"', $html);

        $_SESSION['glpiactiveprofile'][$itemtype::$rightname] = READ;
        [$shown, $html] = self::show($tab, $item);
        $this->assertTrue($shown);
        $this->assertStringNotContainsString('type="submit"', $html);

        $this->moveToAnotherEntity();
        $this->assertSame([false, ''], self::show($tab, $item));
        $this->assertSame([false, ''], self::show($tab, new $itemtype()));
    }

    /** @return array<string, array{class-string, class-string<CommonDBTM>}> onglet, élément porteur */
    public static function readTabs(): array
    {
        return [
            'classification'  => [AssetClassification::class, Computer::class],
            'sécurité 360'    => [AssetSecurity360::class, Computer::class],
            'supervision'     => [ZabbixMonitoring::class, Computer::class],
            'application'     => [ApplicationSecurity::class, Appliance::class],
            'approbation'     => [ApprovedApplication::class, Appliance::class],
            'code'            => [CodeSecurity::class, Appliance::class],
            'composants'      => [ProductSbom::class, Appliance::class],
            'menaces'         => [ThreatModel::class, Appliance::class],
            'fournisseur'     => [SupplierSecurityTab::class, Supplier::class],
            'plans'           => [ContinuityPlan::class, BusinessProcess::class],
            'scénarios'       => [CrisisScenario::class, BusinessProcess::class],
            'préparation'     => [CrisisScenarioReadiness::class, CrisisScenario::class],
        ];
    }

    /**
     * @param class-string             $tab
     * @param class-string<CommonDBTM> $itemtype
     */
    #[DataProvider('readTabs')]
    public function testATabFollowsTheReadRightOfItsItem(string $tab, string $itemtype): void
    {
        $item = $this->create($itemtype);
        $this->assertTrue(self::show($tab, $item)[0]);
        $this->assertSame([false, ''], self::show($tab, new $itemtype()));

        $rights = $_SESSION['glpiactiveprofile'][$itemtype::$rightname];
        $_SESSION['glpiactiveprofile'][$itemtype::$rightname] = 0;
        $this->assertSame([false, ''], self::show($tab, $item));

        $_SESSION['glpiactiveprofile'][$itemtype::$rightname] = $rights;
        $this->moveToAnotherEntity();
        $this->assertSame([false, ''], self::show($tab, $item));
    }

    public function testHardwareModelTabFollowsTheModel(): void
    {
        $model = $this->create(ComputerModel::class);
        $this->assertTrue(self::show(HardwareModelEol::class, $model)[0]);

        $_SESSION['glpiactiveprofile'][ComputerModel::$rightname] = 0;
        $this->assertSame([false, ''], self::show(HardwareModelEol::class, $model));
    }

    public function testSupplierReportsTabFollowsTheSupplier(): void
    {
        $supplier = $this->create(Supplier::class);
        $_SESSION['glpiactiveprofile'][Supplier::$rightname] = 0;
        $this->assertSame([false, ''], self::show(SupplierReport::class, $supplier));
    }

    public function testBackupStatusFollowsTheAsset(): void
    {
        $computer = $this->create(Computer::class);
        $this->assertIsArray(BackupCoverage::assetBackupRuns($computer));

        $_SESSION['glpiactiveprofile'][Computer::$rightname] = 0;
        $this->assertNull(BackupCoverage::assetBackupRuns($computer));
        $this->assertNull(BackupCoverage::assetBackupStatus($computer));
        $this->assertNull(BackupCoverage::assetBackupStatus(new Computer()));
    }

    public function testRiskLinksFollowTheProcessAndTheRisk(): void
    {
        $processId = (int) $this->create(BusinessProcess::class)->getID();
        $riskId = (int) $this->create(Risk::class)->getID();
        $input = static fn (int $process, int $risk): array => [
            'plugin_grcmanager_businessprocesses_id' => $process,
            'plugin_grcmanager_risks_id'             => $risk,
        ];
        $link = new BusinessProcessRisk();

        $this->assertNotFalse($link->prepareInputForAdd($input($processId, $riskId)));
        $this->assertFalse($link->prepareInputForAdd($input(0, $riskId)));
        $this->assertFalse($link->prepareInputForAdd($input($processId, 0)));
        $this->assertTrue(ThreatModel::riskAllowed($riskId));
        $this->assertContains(
            CausalLink::key(Risk::class, $riskId),
            array_merge(...array_map('array_keys', array_values(CausalLink::getChoices())))
        );

        $_SESSION['glpiactiveprofile'][BusinessProcess::RIGHTNAME] = READ;
        $this->assertFalse($link->prepareInputForAdd($input($processId, $riskId)));
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = 0;
        $this->assertFalse(ThreatModel::riskAllowed($riskId));
    }

    public function testRecoveryResourceFollowsItsProcess(): void
    {
        $processId = (int) $this->create(BusinessProcess::class)->getID();
        $resource = new RecoveryResource();
        $resource->fields = [RecoveryResource::PROCESS_FIELD => $processId];
        $this->assertTrue($resource->canViewItem());
        $this->assertTrue($resource->canUpdateItem());

        $_SESSION['glpiactiveprofile'][BusinessProcess::RIGHTNAME] = READ;
        $this->assertTrue($resource->canViewItem());
        $this->assertFalse($resource->canUpdateItem());
        $this->assertFalse($resource->prepareInputForAdd([RecoveryResource::PROCESS_FIELD => $processId]));

        $resource->fields = [RecoveryResource::PROCESS_FIELD => 0];
        $this->assertFalse($resource->canViewItem());
    }

    public function testCrisisAlertsFollowThePlan(): void
    {
        $plan = $this->create(ContinuityPlan::class);
        $this->assertTrue(CrisisAlert::canRead($plan));
        $this->assertTrue(CrisisAlert::canManage($plan));

        $_SESSION['glpiactiveprofile'][CrisisAlert::RIGHTNAME] = READ;
        $this->assertTrue(CrisisAlert::canRead($plan));
        $this->assertFalse(CrisisAlert::canManage($plan));

        $this->moveToAnotherEntity();
        $this->assertFalse(CrisisAlert::canRead($plan));
    }

    public function testCampaignButtonsFollowTheUpdateRight(): void
    {
        $campaign = $this->create(AccessReview::class, ['due_date' => '2030-01-31']);
        [, $html] = self::show(AccessReview::class, $campaign);
        $this->assertStringContainsString('type="submit"', $html);

        $_SESSION['glpiactiveprofile'][AccessReview::RIGHTNAME] = READ;
        [, $html] = self::show(AccessReview::class, $campaign);
        $this->assertStringNotContainsString('name="close"', $html);
        $this->assertStringNotContainsString('name="refresh_suggestions"', $html);
    }

    public function testDataSubjectTabFollowsTheRequest(): void
    {
        $request = $this->create(DataSubjectRequest::class, ['request_type' => 'access']);
        [$shown, $html] = self::show(DataSubjectExecution::class, $request);
        $this->assertTrue($shown);
        $this->assertStringContainsString('type="submit"', $html);

        $_SESSION['glpiactiveprofile'][DataSubjectRequest::RIGHTNAME] = READ;
        [$shown, $html] = self::show(DataSubjectExecution::class, $request);
        $this->assertTrue($shown);
        $this->assertStringNotContainsString('type="submit"', $html);
    }

    public function testIndicatorChoicesFollowTheRiskRight(): void
    {
        $controls = (new Control())->find(['entities_id' => 0], ['id ASC'], 1);
        $control = new Control();
        $this->assertTrue($control->getFromDB((int) array_key_first($controls)));
        $kriId = (int) $this->create(RiskIndicator::class)->getID();

        $this->assertTrue(ControlAutoTest::canUseKri($kriId, $control));
        $this->assertArrayHasKey($kriId, ControlAutoTest::kriChoices($control));
        $this->assertFalse(ControlAutoTest::canUseKri(0, $control));

        $_SESSION['glpiactiveprofile'][RiskIndicator::RIGHTNAME] = 0;
        $this->assertFalse(ControlAutoTest::canUseKri($kriId, $control));
        $this->assertSame([], ControlAutoTest::kriChoices($control));
    }

    public function testSectionGuardExpectsAnExistingItem(): void
    {
        $this->assertTrue(SectionRights::can(SectionRights::RISK, READ, $this->create(Risk::class)));
        $this->assertFalse(SectionRights::can(SectionRights::RISK, READ, new Risk()));
    }
}
