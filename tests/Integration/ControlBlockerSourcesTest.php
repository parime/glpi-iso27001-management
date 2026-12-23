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
use GlpiPlugin\Grcmanager\ComplianceAudit;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlBlocker;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\DiskEncryption;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Services\Compliance\DiskEncryptionRules;
use GlpiPlugin\Grcmanager\Services\Control\ControlBlockerRules as Rules;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\SophosCentralAlert;
use GlpiPlugin\Grcmanager\Waiver;

/**
 * Couverture (#867) : sources de blocage d'une mesure que ControlBlockerTest ne parcourt pas.
 * Dérogation échue rattachée à la mesure ou à une politique, test d'efficacité en retard sur le
 * plan de test, non-conformité sans titre, contrôle technique automatique en écart, couverture
 * d'un EDR incomplète, et onglet de la mesure. Date du jour passée à collect(), dates fixes ; seuls
 * les catégories, gravités, noms de données fictives et liens sont comparés.
 */
final class ControlBlockerSourcesTest extends GrcmanagerIntegrationTestCase
{
    private const TODAY = '2026-06-30';

    /** @var array<string, int> */
    private array $controls = [];

    private string $suffix = '';

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->suffix = bin2hex(random_bytes(3));
        $byCode = EntityPerimeter::controlIdsByCode();
        foreach (['A.5.1', 'A.5.9', 'A.8.7', 'A.8.16', 'A.8.24'] as $code) {
            $this->controls[$code] = (int) $byCode[$code];
            $DB->update(Control::getTable(), ['applicability' => 'yes'], ['id' => $this->controls[$code]]);
        }
        DiskEncryption::reset();
    }

    protected function tearDown(): void
    {
        DiskEncryption::reset();
        parent::tearDown();
    }

    /** @return list<array<string, mixed>> */
    private function blockers(string $code): array
    {
        $id = $this->controls[$code];

        return ControlBlocker::collect($id, self::TODAY)[$id]['blockers'] ?? [];
    }

    /**
     * @param list<array<string, mixed>> $blockers
     * @return list<array<string, mixed>>
     */
    private static function ofCategory(array $blockers, string $category): array
    {
        return array_values(array_filter(
            $blockers,
            static fn (array $blocker): bool => $blocker['category'] === $category
        ));
    }

    public function testExpiredWaiversBlockTheirControlOrThePolicyControl(): void
    {
        global $DB;

        $DB->insert(Policy::getTable(), [
            'title' => 'PHPU politique ' . $this->suffix, 'status' => 'approved', 'users_id' => 2,
        ]);
        $policy = (int) $DB->insertId();
        $waivers = [
            'mesure'    => ['plugin_grcmanager_controls_id' => $this->controls['A.5.9']],
            'politique' => ['plugin_grcmanager_policies_id' => $policy],
            'encours'   => ['plugin_grcmanager_controls_id' => $this->controls['A.5.9'], 'date_end' => '2027-12-31'],
        ];
        foreach ($waivers as $key => $fields) {
            $DB->insert(Waiver::getTable(), $fields + [
                'name' => 'PHPU dérogation ' . $key . ' ' . $this->suffix, 'status' => 'approved',
                'is_deleted' => 0, 'date_end' => '2026-01-31', 'entities_id' => 0,
            ]);
        }

        $names = array_column(self::ofCategory($this->blockers('A.5.9'), Rules::CATEGORY_WAIVER), 'name');
        $this->assertContains('PHPU dérogation mesure ' . $this->suffix, $names);
        $this->assertNotContains('PHPU dérogation politique ' . $this->suffix, $names);
        $this->assertNotContains('PHPU dérogation encours ' . $this->suffix, $names, 'Dérogation encore valable.');

        $policyNames = array_column(self::ofCategory($this->blockers('A.5.1'), Rules::CATEGORY_WAIVER), 'name');
        $this->assertContains('PHPU dérogation politique ' . $this->suffix, $policyNames);
    }

    public function testOverdueEffectivenessTestBlocksTheControl(): void
    {
        global $DB;

        $id = $this->controls['A.5.9'];
        $DB->update(Control::getTable(), ['test_frequency_months' => 12], ['id' => $id]);
        $DB->delete(ControlTest::getTable(), ['plugin_grcmanager_controls_id' => $id]);
        $DB->insert(ControlTest::getTable(), [
            'plugin_grcmanager_controls_id' => $id, 'test_date' => '2024-01-15', 'result' => 'effective',
        ]);

        $tests = self::ofCategory($this->blockers('A.5.9'), Rules::CATEGORY_TEST);
        $this->assertCount(1, $tests, 'Test efficace mais en retard : un seul blocage.');
        $this->assertSame(ControlTest::getControlTabURL($id), $tests[0]['url']);
        $this->assertStringContainsString('2025', $tests[0]['detail'], 'Échéance dépassée citée.');

        // Le même test récent ne bloque plus.
        $DB->update(ControlTest::getTable(), ['test_date' => '2026-06-01'], ['plugin_grcmanager_controls_id' => $id]);
        $this->assertSame([], self::ofCategory($this->blockers('A.5.9'), Rules::CATEGORY_TEST));
    }

    public function testUntitledNonconformityIsNamedByItsId(): void
    {
        global $DB;

        $DB->insert(Nonconformity::getTable(), [
            'title'                 => '',
            'status'                => 'open',
            'finding_type'          => 'nonconformity',
            'severity'              => 'major',
            'requirement_reference' => 'A.5.9',
            'due_date'              => '2027-12-31',
        ]);
        $nc = (int) $DB->insertId();

        $found = array_values(array_filter(
            self::ofCategory($this->blockers('A.5.9'), Rules::CATEGORY_NONCONFORMITY),
            static fn (array $blocker): bool => $blocker['url'] === Nonconformity::getFormURLWithID($nc)
        ));
        $this->assertCount(1, $found);
        $this->assertStringContainsString((string) $nc, $found[0]['name']);
        $this->assertSame('high', $found[0]['severity'], 'Non-conformité majeure.');
    }

    public function testTechnicalCheckWithGapsBlocksItsControl(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPU blocage technique ' . $this->suffix);
        $computer = (int) (new Computer())->add(['name' => 'phpu-clair-' . $this->suffix, 'entities_id' => $entity]);
        $this->assertGreaterThan(0, $computer);
        $DB->insert('glpi_items_disks', [
            'itemtype' => Computer::class, 'items_id' => $computer, 'name' => 'C', 'mountpoint' => 'C:',
            'is_deleted' => 0, 'encryption_status' => DiskEncryptionRules::DISK_NO,
        ]);

        $technical = self::ofCategory($this->blockers('A.8.24'), Rules::CATEGORY_TECHNICAL);
        $this->assertNotSame([], $technical, 'Au moins un poste en clair : contrôle du chiffrement en écart.');
        $this->assertContains(ComplianceAudit::getSearchURL(), array_column($technical, 'url'));
        foreach ($technical as $blocker) {
            $this->assertContains($blocker['severity'], ['high', 'medium']);
        }
    }

    public function testIncompleteEdrCoverageBlocksTheMonitoringControls(): void
    {
        global $DB;

        $entity = $this->createTestEntity(0, 'PHPU blocage EDR ' . $this->suffix);
        $this->assertGreaterThan(0, (int) (new Computer())->add([
            'name' => 'phpu-sans-agent-' . $this->suffix, 'entities_id' => $entity,
        ]));
        // Sophos Central configuré et déjà lu (secret factice, jamais déchiffré ici), un seul agent,
        // rapproché d'aucun ordinateur : aucun ordinateur couvert.
        \Config::setConfigurationValues(SophosCentralConfig::CONTEXT, [
            SophosCentralConfig::CLIENT_ID_KEY => 'phpu-blocage',
            SophosCentralConfig::SECRET_KEY    => 'secret-factice',
            SophosCentralConfig::LAST_RUN_KEY  => (string) json_encode([
                'date' => '2026-06-29 08:00:00', 'steps' => [],
            ]),
        ]);
        $DB->delete(SophosCentralAlert::AGENTS_TABLE, ['id' => ['>', 0]]);
        $DB->insert(SophosCentralAlert::AGENTS_TABLE, [
            'endpoint_id' => 'phpu-ep', 'computer_name' => 'phpu-ep', 'is_active' => 1,
            'last_seen' => '2026-06-29 07:00:00', 'computers_id' => 0, 'entities_id' => $entity,
        ]);

        foreach (['A.8.7', 'A.8.16'] as $code) {
            $sophos = array_values(array_filter(
                self::ofCategory($this->blockers($code), Rules::CATEGORY_TECHNICAL),
                static fn (array $blocker): bool => str_contains((string) $blocker['name'], 'Sophos Central')
            ));
            $this->assertCount(1, $sophos, $code);
            $this->assertSame('high', $sophos[0]['severity'], $code);
            $this->assertSame(Control::getFormURLWithID($this->controls[$code]), $sophos[0]['url'], $code);
        }
    }

    public function testControlTabListsTheBlockers(): void
    {
        global $DB;

        $DB->insert(Waiver::getTable(), [
            'name' => 'PHPU dérogation onglet ' . $this->suffix, 'status' => 'approved', 'is_deleted' => 0,
            'date_end' => '2020-01-31', 'entities_id' => 0,
            'plugin_grcmanager_controls_id' => $this->controls['A.5.9'],
        ]);
        $control = new Control();
        $this->assertTrue($control->getFromDB($this->controls['A.5.9']));

        ob_start();
        try {
            $shown = ControlBlocker::displayTabContentForItem($control);
        } finally {
            $html = (string) ob_get_clean();
        }
        $this->assertTrue($shown);
        $this->assertStringContainsString('PHPU dérogation onglet ' . $this->suffix, $html);

        $this->assertFalse(ControlBlocker::displayTabContentForItem(new Policy()), 'Onglet réservé aux mesures.');

        $categories = ControlBlocker::getCategories();
        foreach (Rules::CONSISTENCY_RULES as $category) {
            $this->assertArrayHasKey($category, $categories);
        }
        $this->assertArrayHasKey(Rules::CATEGORY_TECHNICAL, $categories);
        foreach ($categories as $category) {
            $this->assertStringStartsWith('ti-', $category['icon']);
            $this->assertNotSame('', $category['label']);
        }
        $this->assertStringEndsWith('/front/controlblocker.php', ControlBlocker::getSearchURL());
        $this->assertSame('/plugins/grcmanager/front/controlblocker.php', ControlBlocker::getSearchURL(false));
    }
}
