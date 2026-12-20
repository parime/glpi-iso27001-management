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
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\BreachExposure;
use GlpiPlugin\Grcmanager\CisoGroupWording;
use GlpiPlugin\Grcmanager\Config\StartChecklist;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\NotificationTargetBreachExposure;
use GlpiPlugin\Grcmanager\RiskProfiles;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Group;

/**
 * Issue #1567, lot 4 : textes du groupe RSSI et rôle proposé sans ISO 27001. Aucun libellé comparé
 * (CI en anglais, instance de dev en français) : le test compare les textes obtenus avec et sans
 * ISO 27001, qui doivent différer.
 */
final class IsmsWordingCisoGroupTest extends GrcmanagerIntegrationTestCase
{
    private const ISMS = [StandardRules::ISO27001, StandardRules::ISO9001];
    private const NEUTRAL = [StandardRules::ISO9001];

    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
    }

    /**
     * @param list<string> $standards
     * @return array<string, string>
     */
    private function textsWith(array $standards): array
    {
        $this->assertTrue(ActiveStandards::save($standards));
        $texts = [];
        foreach (get_class_methods(CisoGroupWording::class) as $method) {
            $texts[$method] = (string) CisoGroupWording::$method();
        }
        $texts['role'] = IsmsRoles::getRoles()[IsmsRoles::ROLE_CISO] ?? '';
        $texts['profile'] = RiskProfiles::definitions()['internal_audit']['purpose'];
        $event = BreachExposure::NEW_EXPOSURES_EVENT;
        $target = new NotificationTargetBreachExposure(0, $event, new BreachExposure());
        $target->addAdditionalTargets($event);
        $labels = $target->notification_targets_labels[\Notification::USER_TYPE] ?? [];
        $texts['target'] = (string) ($labels[NotificationTargetBreachExposure::TARGET_CISO_GROUP] ?? '');

        return $texts;
    }

    public function testTheCisoGroupWordingFollowsIso27001(): void
    {
        $neutral = $this->textsWith(self::NEUTRAL);
        $isms = $this->textsWith(self::ISMS);

        $this->assertSame(array_keys($isms), array_keys($neutral));
        $this->assertGreaterThan(10, count($neutral));
        foreach ($neutral as $key => $text) {
            $this->assertNotSame('', $text, $key);
            $this->assertNotSame($isms[$key], $text, "$key : même texte avec et sans ISO 27001");
        }
    }

    public function testTheCisoGroupIsSetInTheRolesWithoutIso27001(): void
    {
        $this->assertTrue(ActiveStandards::save(self::NEUTRAL));
        $group = (int) (new Group())->add(['name' => 'PHPUnit 1567 ' . bin2hex(random_bytes(3)), 'entities_id' => 0]);
        $this->assertGreaterThan(0, $group);

        // Le groupe d'accès à tous les audits se règle dans les rôles, comme le groupe RSSI.
        $result = IsmsRoles::save(['ciso_groups_id' => $group, 'system_manager_groups_id' => $group]);
        $this->assertSame([], $result['invalid']);
        $this->assertSame($group, AuditTeam::getCisoGroupId());

        // Il reste facultatif dans la liste de démarrage : seul le responsable compte sans ISO 27001.
        IsmsRoles::save(['ciso_groups_id' => 0]);
        $this->assertSame(0, AuditTeam::getCisoGroupId());
        $this->assertTrue(StartChecklist::state()['roles']);
    }
}
