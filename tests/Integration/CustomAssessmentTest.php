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

use GlpiPlugin\Grcmanager\CustomAssessment;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\CustomRequirement;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Install\CustomAssessmentTables;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;

/**
 * Issue #1500 : un référentiel personnalisé commun, évalué par entité. Deux filiales fictives sous
 * la racine, et un site sous la filiale Nord. Assertions sur les codes et les statuts, jamais sur
 * des libellés traduits.
 */
final class CustomAssessmentTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    private int $north = 0;

    private int $south = 0;

    private int $northSite = 0;

    private int $framework = 0;

    /** @var list<string> */
    private array $savedFrameworks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedFrameworks = FrameworkConfig::enabled();

        $keys = ['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities'];
        foreach ($keys as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $_SESSION['glpiactive_entity'] = 0;
        $this->north = $this->createTestEntity(0, 'PHPUnit Filiale Nord');
        $this->south = $this->createTestEntity(0, 'PHPUnit Filiale Sud');
        $this->northSite = $this->createTestEntity($this->north, 'PHPUnit Site Nord');
        EntityPerimeter::reset();
        CustomAssessment::reset();
        $this->framework = $this->importFramework();
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            if ($value === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $value;
            }
        }
        EntityPerimeter::reset();
        CustomAssessment::reset();
        FrameworkConfig::save($this->savedFrameworks);
        CustomFrameworkCatalog::reset();

        parent::tearDown();
        FrameworkConfig::reset();
    }

    private function activate(int $entityId, ?array $visible = null): void
    {
        $visible ??= [$entityId];
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = $visible;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($visible);
        $_SESSION['glpiparententities'] = $entityId === 0 ? [] : [0];
        EntityPerimeter::reset();
        CustomAssessment::reset();
    }

    private function rootTree(): void
    {
        $this->activate(0, [0, $this->north, $this->south, $this->northSite]);
    }

    private function importFramework(): int
    {
        $id = (int) (new CustomFramework())->add(['name' => 'PHPUnit maturité par site']);
        $this->assertGreaterThan(0, $id);
        $csv = "code;theme;title;description;annex_a\n"
            . "SITE-01;Gouvernance;Politique approuvée;;\n"
            . "SITE-02;Fournisseurs;Clause de sécurité;;\n"
            . "SITE-03;Continuité;Plan de reprise;;\n";
        $parsed = CustomFrameworkCsv::parse($csv, CustomFramework::annexACodes());
        CustomFramework::applyPlan(
            $id,
            CustomFrameworkSync::plan(CustomFramework::getExistingForSync($id), $parsed['rows'])
        );
        $ids = $this->ids($id);
        $requirement = new CustomRequirement();
        $requirement->update(['id' => $ids['SITE-01'], 'status' => CustomRequirement::STATUS_COMPLIANT_PLUS]);
        $requirement->update([
            'id' => $ids['SITE-02'], 'status' => CustomRequirement::STATUS_NOT_APPLICABLE,
            'comment' => 'Aucun fournisseur',
        ]);
        FrameworkConfig::setEnabled(CustomFrameworkCatalog::key($id), true);
        CustomFrameworkCatalog::reset();

        return $id;
    }

    /**
     * @return array<string, int> code => id
     */
    private function ids(int $frameworkId): array
    {
        return array_map('intval', array_column(CustomFramework::getRequirements($frameworkId), 'id', 'code'));
    }

    /**
     * @return array<string, string> code => statut, dans l'évaluation de l'entité
     */
    private function statuses(int $entityId): array
    {
        return array_column(CustomAssessment::requirements($this->framework, $entityId), 'status', 'code');
    }

    public function testEveryEntityFollowsTheRootUntilItCreatesItsOwnAssessment(): void
    {
        $this->rootTree();
        $this->assertSame([0], CustomAssessment::entitiesWithOwn($this->framework));
        foreach ([0, $this->north, $this->south, $this->northSite] as $entityId) {
            $this->assertSame(0, CustomAssessment::followedEntity($this->framework, $entityId));
        }
        $this->assertFalse(CustomAssessment::canCreate($this->framework, 0), 'La racine a toujours la sienne.');

        $this->activate($this->north);
        $this->assertTrue(CustomAssessment::canCreate($this->framework, $this->north));
        $banner = CustomAssessment::banner($this->framework);
        $this->assertNotNull($banner);
        $this->assertFalse($banner['own']);
        $this->assertTrue($banner['can_create']);
        $this->assertSame(
            CustomRequirement::STATUS_COMPLIANT_PLUS,
            $this->statuses(CustomAssessment::followedEntity($this->framework))['SITE-01'],
            'La filiale lit l\'évaluation de la racine.'
        );

        $this->assertSame(3, CustomAssessment::create($this->framework, $this->north));
        $this->assertSame(0, CustomAssessment::create($this->framework, $this->north), 'Une seule fois.');
        $this->assertSame($this->north, CustomAssessment::followedEntity($this->framework));
        $this->assertSame(
            ['SITE-01' => '', 'SITE-02' => CustomRequirement::STATUS_NOT_APPLICABLE, 'SITE-03' => ''],
            $this->statuses($this->north),
            'Non applicable repris avec sa justification ; le reste est à évaluer sur le site.'
        );
        $this->assertSame(
            'Aucun fournisseur',
            array_column(CustomAssessment::requirements($this->framework, $this->north), 'comment', 'code')['SITE-02']
        );
        $banner = CustomAssessment::banner($this->framework);
        $this->assertTrue($banner['own']);
        $this->assertFalse($banner['can_create']);

        $this->rootTree();
        $this->assertSame($this->north, CustomAssessment::followedEntity($this->framework, $this->northSite));
        $this->assertSame(0, CustomAssessment::followedEntity($this->framework, $this->south));
    }

    public function testSavingAnEntityAssessmentLeavesTheRootUnchanged(): void
    {
        $this->activate($this->north);
        CustomAssessment::create($this->framework, $this->north);
        $ids = $this->ids($this->framework);

        $changed = CustomAssessment::save($this->framework, $this->north, [
            $ids['SITE-01'] => CustomRequirement::STATUS_PARTIAL,
            $ids['SITE-03'] => 'unknown',
        ], [$ids['SITE-01'] => 'Revue en cours sur le site']);
        $this->assertSame(1, $changed, 'SITE-03 reste non évaluée (statut inconnu).');
        $this->assertSame(CustomRequirement::STATUS_PARTIAL, $this->statuses($this->north)['SITE-01']);
        $this->assertSame(CustomRequirement::STATUS_COMPLIANT_PLUS, $this->statuses(0)['SITE-01'], 'Racine intacte.');

        // Liste, évaluation par référentiel et périmètres suivent l'entité active.
        $list = array_column(CustomFramework::getList(), null, 'id');
        $this->assertSame(2, $list[$this->framework]['assessed'], 'SITE-01 et SITE-02 dans la filiale.');
        $assessment = FrameworkAssessment::assessAll(FrameworkAssessment::controls(date('Y-m-d')))
            ['PHPUnit maturité par site'];
        $this->assertSame(0, $assessment['compliant'], 'Partiellement conforme dans la filiale.');

        $this->rootTree();
        $root = FrameworkAssessment::assessAll(FrameworkAssessment::controls(date('Y-m-d')))
            ['PHPUnit maturité par site'];
        $this->assertSame(2, $root['applicable'], 'SITE-02 non applicable à la racine.');
        $this->assertSame(1, $root['compliant'], 'SITE-01 Conforme + à la racine.');
        $rates = CustomAssessment::perimeterRates([0, $this->north, $this->south]);
        $this->assertSame(100, $rates[0][0]['rate'], 'Racine : SITE-01 Conforme + seule évaluée applicable.');
        $this->assertTrue($rates[0][0]['own']);
        $this->assertSame(50, $rates[$this->north][0]['rate']);
        $this->assertTrue($rates[$this->north][0]['own']);
        $this->assertSame(100, $rates[$this->south][0]['rate'], 'Le Sud suit la racine.');
        $this->assertFalse($rates[$this->south][0]['own']);

        // L'évaluation de la racine reste sur l'exigence.
        $this->assertSame(1, CustomAssessment::save($this->framework, 0, [
            $ids['SITE-03'] => CustomRequirement::STATUS_NON_COMPLIANT,
        ], []));
        $this->assertSame(CustomRequirement::STATUS_NON_COMPLIANT, $this->statuses(0)['SITE-03']);
        $this->assertSame('', $this->statuses($this->north)['SITE-03']);
    }

    public function testAnAssessmentIsOnlyEditableWithAccessToItsEntity(): void
    {
        $this->activate($this->south);
        $this->assertSame(0, CustomAssessment::followedEntity($this->framework));
        $this->assertFalse(CustomAssessment::canEdit(0), 'Le Sud lit l\'évaluation de la racine sans la modifier.');
        $ids = $this->ids($this->framework);
        $this->assertSame(0, CustomAssessment::save($this->framework, 0, [
            $ids['SITE-03'] => CustomRequirement::STATUS_COMPLIANT,
        ], []));
        $this->assertSame('', $this->statuses(0)['SITE-03']);
        $this->assertTrue(CustomAssessment::canEdit($this->south));
        $this->assertFalse(CustomAssessment::canCreate($this->framework, $this->north), 'Pas d\'accès au Nord.');
        $this->assertSame(0, CustomAssessment::create($this->framework, $this->north));
    }

    public function testPurgingTheFrameworkDeletesTheEntityAssessments(): void
    {
        global $DB;

        $this->activate($this->north);
        CustomAssessment::create($this->framework, $this->north);
        $this->rootTree();
        $this->assertTrue((new CustomFramework())->delete(['id' => $this->framework], true));
        $this->assertSame(0, countElementsInTable(CustomAssessmentTables::TABLE, ['entities_id' => $this->north]));
        $this->assertTrue($DB->tableExists(CustomAssessmentTables::TABLE));
    }
}
