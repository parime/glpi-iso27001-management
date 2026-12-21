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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationConfig;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use GlpiPlugin\Grcmanager\SoaVersion;

/**
 * Issue #1693 : sans ISO 27001, la page d'approbation de la SoA est refusée. Mon espace GRC (et donc
 * l'accueil des rubriques et le récapitulatif par e-mail, qui le lisent) ne propose plus d'approuver
 * une version en attente, ni pour soi ni pour un absent qu'on remplace. Aucun libellé comparé.
 */
final class SoaApprovalWithoutIso27001Test extends GrcmanagerIntegrationTestCase
{
    private const SOURCE = 'soa_approval';

    private int $holder = 0;
    private int $substitute = 0;
    private int $version = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        ActiveStandards::reset();
        $this->holder = $this->createTestUser('Marie', 'Approbatrice');
        $this->substitute = $this->createTestUser('Paul', 'Suppleant');
        // Le titulaire est absent et remplacé, comme dans DelegationTest.
        $now = strtotime((string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')));
        $DB->update('glpi_users', [
            'substitution_start_date' => date('Y-m-d H:i:s', strtotime('-1 day', $now)),
            'substitution_end_date'   => date('Y-m-d H:i:s', strtotime('+7 days', $now)),
        ], ['id' => $this->holder]);
        $DB->insert('glpi_validatorsubstitutes', [
            'users_id'            => $this->holder,
            'users_id_substitute' => $this->substitute,
        ]);
        DelegationConfig::save([DelegationRules::TYPE_SOA_APPROVAL]);
        $DB->insert(SoaVersion::getTable(), [
            'version'  => random_int(900000, 999999),
            'status'   => 'pending',
            'users_id' => 2,
        ]);
        $this->version = (int) $DB->insertId();
        $DB->insert(SoaVersion::APPROVERS_TABLE, [
            'plugin_grcmanager_soaversions_id' => $this->version,
            'users_id'                         => $this->holder,
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
    }

    /** @return list<int> versions de la SoA proposées à l'approbation dans Mon espace */
    private function offeredTo(int $usersId): array
    {
        $ids = [];
        foreach (MySpaceProvider::items($usersId, date('Y-m-d')) as $item) {
            if ($item['source'] === self::SOURCE) {
                $ids[] = (int) $item['id'];
            }
        }

        return $ids;
    }

    public function testThePendingVersionIsOfferedWithIso27001(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));

        $this->assertContains($this->version, $this->offeredTo($this->holder));
        $this->assertContains($this->version, $this->offeredTo($this->substitute));
    }

    public function testThePendingVersionIsNoLongerOfferedWithoutIso27001(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));

        $this->assertNotContains($this->version, $this->offeredTo($this->holder));
        $this->assertNotContains($this->version, $this->offeredTo($this->substitute));
    }
}
