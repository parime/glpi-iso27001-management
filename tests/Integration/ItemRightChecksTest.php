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

use Computer;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\BusinessData;
use GlpiPlugin\Grcmanager\BusinessDataProcess;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\BusinessProcessLink;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\CrisisScenario;
use GlpiPlugin\Grcmanager\ItemStandardTab;
use GlpiPlugin\Grcmanager\SectionRights;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Contrôle des droits harmonisé : lecture et modification d'un élément suivent can(), avec le droit du
 * profil et l'entité. Données fictives ; aucun libellé traduit n'est comparé.
 */
final class ItemRightChecksTest extends GrcmanagerIntegrationTestCase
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

    /** @return array<string, array{int, bool, bool}> droit du profil, lecture attendue, modification attendue */
    public static function profileRights(): array
    {
        return [
            'lecture et modification' => [READ | UPDATE | CREATE, true, true],
            'lecture seule'           => [READ, true, false],
            'aucun droit'             => [0, false, false],
        ];
    }

    /**
     * @param class-string<\CommonDBTM> $itemtype
     * @param array<string, mixed>      $fields
     */
    private function create(string $itemtype, array $fields): int
    {
        $id = (int) (new $itemtype())->add($fields + ['entities_id' => 0]);
        $this->assertGreaterThan(0, $id, $itemtype);

        return $id;
    }

    #[DataProvider('profileRights')]
    public function testContinuityLinksFollowTheItemRights(int $right, bool $read, bool $update): void
    {
        $processId = $this->create(BusinessProcess::class, ['name' => 'PHPU-DROITS-PROCESSUS']);
        $upstreamId = $this->create(BusinessProcess::class, ['name' => 'PHPU-DROITS-AMONT']);
        $dataId = $this->create(BusinessData::class, ['name' => 'PHPU-DROITS-DONNEE']);
        $computerId = $this->create(Computer::class, ['name' => 'PHPU-DROITS-POSTE']);

        $_SESSION['glpiactiveprofile'][BusinessProcess::RIGHTNAME] = $right;

        $scenario = new CrisisScenario();
        $scenario->fields = ['entities_id' => 0, 'is_recursive' => 1];
        $this->assertSame($read, $scenario->processAllowed($processId));
        $this->assertSame($update, BusinessDataProcess::canManage($dataId, $processId));
        $this->assertSame($update, (new BusinessProcessItem())->prepareInputForAdd([
            'plugin_grcmanager_businessprocesses_id' => $processId,
            'itemtype'                               => Computer::class,
            'items_id'                               => $computerId,
        ]) !== false);
        $this->assertSame($update, (new BusinessProcessLink())->prepareInputForAdd([
            'plugin_grcmanager_businessprocesses_id' => $processId,
            BusinessProcessLink::UPSTREAM_FIELD      => $upstreamId,
        ]) !== false);
    }

    #[DataProvider('profileRights')]
    public function testControlTestsFollowTheirControl(int $right, bool $read, bool $update): void
    {
        $controls = (new Control())->find(['entities_id' => 0], ['id ASC'], 1);
        $this->assertNotSame([], $controls);
        $test = new ControlTest();
        $test->fields = ['plugin_grcmanager_controls_id' => (int) array_key_first($controls)];

        $_SESSION['glpiactiveprofile'][SectionRights::CONTROL] = $right;

        $this->assertSame($read, $test->canViewItem());
        $this->assertSame($update, $test->canUpdateItem());
    }

    #[DataProvider('profileRights')]
    public function testStandardsOfAnItemFollowItsUpdateRight(int $right, bool $read, bool $update): void
    {
        $auditId = $this->create(Audit::class, ['title' => 'PHPU-DROITS-AUDIT']);

        $_SESSION['glpiactiveprofile'][Audit::$rightname] = $right;

        $audit = new Audit();
        $this->assertSame($read, $audit->can($auditId, READ));
        $result = ItemStandardTab::applyTo(Audit::class, $auditId, 'iso27001', ItemStandardTab::OPERATION_ADD);
        $this->assertSame($update, $result !== null);
    }
}
