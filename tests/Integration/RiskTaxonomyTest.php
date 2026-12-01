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

use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\RiskCategory;
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskTaxonomyRules;

/**
 * Issue #1181 : taxonomie hiérarchique des risques, appétence héritée, position enregistrée de
 * chaque risque, vélocité et tendance. Libellés des fixtures en codes (PHPUNIT-TAXO-...) : aucun
 * texte attendu dans une langue donnée.
 */
final class RiskTaxonomyTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        $DB->delete(RiskAppetite::getTable(), ['id' => ['>', 0]]);
        RiskAppetite::clearCache();
        RiskCategory::clearCache();
        $_SESSION['glpi_currenttime'] ??= date('Y-m-d H:i:s');
    }

    protected function tearDown(): void
    {
        RiskAppetite::clearCache();
        RiskCategory::clearCache();
        parent::tearDown();
    }

    /** @param array<string, mixed> $input */
    private function category(array $input): int
    {
        $id = (int) (new RiskCategory())->add($input);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @param array<string, mixed> $extra */
    private function risk(array $extra = []): int
    {
        $id = (int) (new Risk())->add($extra + [
            'title' => 'PHPUNIT-TAXO-RISK-' . uniqid(), 'category' => 'technical',
            'probability' => 'certain', 'impact' => 'critical',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @return array<string, mixed> */
    private function row(int $id): array
    {
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($id));

        return $risk->fields;
    }

    public function testSchema(): void
    {
        global $DB;

        $this->assertTrue($DB->tableExists(RiskCategory::getTable()));
        foreach (['plugin_grcmanager_riskcategories_id', 'velocity', 'trend', 'appetite_position'] as $field) {
            $this->assertTrue($DB->fieldExists(Risk::getTable(), $field), $field);
        }
    }

    public function testAddedFamilyJoinsTheRegisterCategories(): void
    {
        $family = $this->category(['name' => 'PHPUNIT-TAXO-FAM', 'code' => 'PTF']);
        $key = RiskTaxonomyRules::familyKey($family);

        $this->assertArrayHasKey($key, Risk::getCategories());
        $this->assertArrayNotHasKey($key, Risk::builtinCategories());
        $this->assertSame('PHPUNIT-TAXO-FAM', Risk::getCategories()[$key]);
        $this->assertSame($key, RiskCategory::familyOf($family));

        // Une sous-catégorie postée « sous la famille » se rattache à sa ligne.
        $child = $this->category(['name' => 'PHPUNIT-TAXO-1', 'category' => $key]);
        $this->assertSame($key, RiskCategory::familyOf($child));
        $this->assertSame([$child => 1], RiskCategory::familyTree($key));
    }

    public function testUnknownParentsAndFamiliesAreRefused(): void
    {
        $this->assertFalse((new RiskCategory())->add(['name' => 'PHPUNIT-TAXO-X', 'plugin_grcmanager_riskcategories_id' => 999999999]));
        $this->assertFalse((new RiskCategory())->add(['name' => 'PHPUNIT-TAXO-X', 'category' => 'nope']));
        $this->assertFalse((new RiskCategory())->add(['name' => '  ', 'category' => 'technical']));
    }

    public function testDepthIsLimited(): void
    {
        $parent = $this->category(['name' => 'PHPUNIT-TAXO-L1', 'category' => 'technical']);
        for ($level = 2; $level <= RiskTaxonomyRules::MAX_DEPTH; $level++) {
            $parent = $this->category(['name' => 'PHPUNIT-TAXO-L' . $level, 'plugin_grcmanager_riskcategories_id' => $parent]);
        }
        $this->assertFalse((new RiskCategory())->add(['name' => 'PHPUNIT-TAXO-TOO-DEEP', 'plugin_grcmanager_riskcategories_id' => $parent]));
    }

    public function testAppetiteIsInheritedAndPositionStored(): void
    {
        $parent = $this->category(['name' => 'PHPUNIT-TAXO-1', 'category' => 'technical']);
        $child = $this->category(['name' => 'PHPUNIT-TAXO-2', 'plugin_grcmanager_riskcategories_id' => $parent]);
        $this->assertSame('technical', RiskCategory::familyOf($child));

        // Famille tolérante : le risque critique de la sous-catégorie est dans l'appétence.
        RiskAppetite::save(['technical' => ['appetite_level' => 'critical', 'tolerance_level' => '', 'statement' => 'S']]);
        $risk = $this->risk(['plugin_grcmanager_riskcategories_id' => $child]);
        $this->assertSame(RiskAppetiteRules::WITHIN, $this->row($risk)['appetite_position']);

        // Le parent devient plus strict : la sous-catégorie en hérite, la position suit.
        $this->assertSame([], RiskAppetite::saveSubcategories([
            $parent => ['appetite_level' => 'low', 'tolerance_level' => 'high', 'statement' => 'PHPUNIT-TAXO-S'],
        ]));
        $effective = RiskCategory::effective('technical', $child);
        $this->assertSame(['low', 'high', $parent], [$effective['appetite'], $effective['tolerance'], $effective['source']]);
        $this->assertGreaterThan(0, RiskAppetite::refreshPositions());
        $this->assertSame(RiskAppetiteRules::ABOVE_TOLERANCE, $this->row($risk)['appetite_position']);
        $this->assertContains($risk, array_map(static fn (array $r): int => (int) $r['id'], RiskAppetite::risksAboveAppetite()));

        // Réglage propre de la sous-catégorie, qui l'emporte ; incohérent : refusé.
        $this->assertSame([$child], RiskAppetite::saveSubcategories([
            $child => ['appetite_level' => 'high', 'tolerance_level' => 'low'],
        ]));
        RiskAppetite::saveSubcategories([$child => ['appetite_level' => 'high', 'tolerance_level' => 'critical']]);
        RiskAppetite::refreshPositions();
        $this->assertSame(RiskAppetiteRules::ABOVE_APPETITE, $this->row($risk)['appetite_position']);
        $node = RiskCategory::nodes()[$child];
        $this->assertSame((int) $_SESSION['glpiID'], (int) $node['users_id_approval']);

        // Retour à l'héritage : appétence vide.
        RiskAppetite::saveSubcategories([$child => ['appetite_level' => '']]);
        $this->assertSame($parent, RiskCategory::effective('technical', $child)['source']);
    }

    public function testTheFamilyFollowsTheSubcategory(): void
    {
        $sub = $this->category(['name' => 'PHPUNIT-TAXO-3', 'category' => 'people']);
        $risk = $this->risk(['category' => 'technical', 'plugin_grcmanager_riskcategories_id' => $sub]);
        $this->assertSame('people', $this->row($risk)['category']);

        // Changer de famille retire une sous-catégorie qui n'en fait plus partie.
        (new Risk())->update(['id' => $risk, 'category' => 'physical']);
        $this->assertSame(0, (int) $this->row($risk)['plugin_grcmanager_riskcategories_id']);

        // Une famille ajoutée n'est pas une sous-catégorie.
        $family = $this->category(['name' => 'PHPUNIT-TAXO-FAM2']);
        (new Risk())->update(['id' => $risk, 'plugin_grcmanager_riskcategories_id' => $family]);
        $this->assertSame(0, (int) $this->row($risk)['plugin_grcmanager_riskcategories_id']);
    }

    public function testVelocityAndTrend(): void
    {
        $risk = $this->risk(['velocity' => 'weeks', 'trend' => 'increasing']);
        $this->assertSame(['weeks', 'increasing'], [$this->row($risk)['velocity'], $this->row($risk)['trend']]);
        (new Risk())->update(['id' => $risk, 'velocity' => 'tomorrow', 'trend' => '<b>']);
        $this->assertSame(['', ''], [$this->row($risk)['velocity'], $this->row($risk)['trend']]);
    }

    public function testCategoriesInUseCannotBeDeleted(): void
    {
        $family = $this->category(['name' => 'PHPUNIT-TAXO-FAM3']);
        $key = RiskTaxonomyRules::familyKey($family);
        $sub = $this->category(['name' => 'PHPUNIT-TAXO-4', 'plugin_grcmanager_riskcategories_id' => $family]);
        $risk = $this->risk(['plugin_grcmanager_riskcategories_id' => $sub]);
        $this->assertSame($key, $this->row($risk)['category']);

        $category = new RiskCategory();
        $this->assertTrue($category->getFromDB($family));
        $this->assertNotSame('', $category->deletionBlocker());
        $this->assertFalse($category->delete(['id' => $family], true));
        $this->assertTrue($category->getFromDB($sub));
        $this->assertFalse($category->delete(['id' => $sub], true));

        // Plus de risque : la sous-catégorie puis la famille (et son appétence) disparaissent.
        (new Risk())->delete(['id' => $risk], true);
        RiskAppetite::save([$key => ['appetite_level' => 'medium', 'tolerance_level' => '', 'statement' => '']]);
        $this->assertArrayHasKey($key, RiskAppetite::all());
        $this->assertTrue($category->getFromDB($sub));
        $this->assertTrue($category->delete(['id' => $sub], true));
        $this->assertTrue($category->getFromDB($family));
        $this->assertTrue($category->delete(['id' => $family], true));
        $this->assertSame(0, countElementsInTable(RiskAppetite::getTable(), ['category' => $key]));
        $this->assertArrayNotHasKey($key, Risk::getCategories());
        $this->assertSame(0, countElementsInTable(RiskCategory::getTable(), ['id' => [$family, $sub]]));
    }

    public function testRenameKeepsThePlaceInTheTree(): void
    {
        $sub = $this->category(['name' => 'PHPUNIT-TAXO-5', 'category' => 'process']);
        (new RiskCategory())->update([
            'id' => $sub, 'name' => 'PHPUNIT-TAXO-5B', 'code' => 'P5', 'category' => 'people',
            'plugin_grcmanager_riskcategories_id' => 42, 'appetite_level' => 'low',
        ]);
        RiskCategory::clearCache();
        $row = RiskCategory::nodes()[$sub];
        $this->assertSame(['PHPUNIT-TAXO-5B', 'P5', 'process', 0, ''], [
            $row['name'], $row['code'], $row['category'], (int) $row['plugin_grcmanager_riskcategories_id'], $row['appetite_level'],
        ]);
    }
}
