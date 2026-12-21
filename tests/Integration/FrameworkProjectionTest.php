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
use GlpiPlugin\Grcmanager\FrameworkMapping;
use GlpiPlugin\Grcmanager\FrameworkProjection;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;
use GlpiPlugin\Grcmanager\Services\Mapping\ProjectionRules;

/**
 * Issue #1448 (lot 2) : projection de l'évaluation d'un référentiel personnalisé fictif sur un autre
 * à travers une table importée dans le sens inverse, puis copie sur clic sans rien écraser.
 * Assertions sur les codes, niveaux et statuts, jamais sur des libellés traduits.
 */
final class FrameworkProjectionTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];

    private int $source = 0;

    private int $target = 0;

    private int $mapping = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedFrameworks = FrameworkConfig::enabled();
        $_SESSION['glpiactive_entity'] = 0;
        EntityPerimeter::reset();
        CustomAssessment::reset();
        $this->source = $this->framework('PHPUnit projection source', ['SRC-1', 'SRC-2', 'SRC-3']);
        $this->target = $this->framework('PHPUnit projection cible', ['TGT-1', 'TGT-2', 'TGT-3', 'TGT-4']);
        $ids = $this->ids($this->source);
        $requirement = new CustomRequirement();
        $requirement->update(['id' => $ids['SRC-1'], 'status' => CustomRequirement::STATUS_COMPLIANT]);
        $requirement->update(['id' => $ids['SRC-2'], 'status' => CustomRequirement::STATUS_PARTIAL]);
        // SRC-3 n'est pas évaluée.
        $targetIds = $this->ids($this->target);
        $requirement->update([
            'id' => $targetIds['TGT-2'], 'status' => CustomRequirement::STATUS_NON_COMPLIANT,
            'comment' => 'Évaluation déjà faite',
        ]);
        // Table importée du référentiel cible vers le référentiel source : relations à inverser.
        $this->mapping = FrameworkMapping::create([
            'name'             => 'PHPUnit cible vers source',
            'source_framework' => CustomFrameworkCatalog::key($this->target),
            'target_framework' => CustomFrameworkCatalog::key($this->source),
            'source_reference' => '', 'licence' => 'Document interne fictif', 'comment' => '',
        ], [
            // TGT-1 demande davantage que SRC-1 : SRC-1 ne la satisfait qu'en partie.
            ['source_code' => 'TGT-1', 'target_code' => 'SRC-1',
                'relationship' => MappingRelationship::TARGET_IN_SOURCE, 'comment' => ''],
            ['source_code' => 'TGT-2', 'target_code' => 'SRC-1',
                'relationship' => MappingRelationship::EQUIVALENT, 'comment' => ''],
            ['source_code' => 'TGT-3', 'target_code' => 'SRC-2',
                'relationship' => MappingRelationship::EQUIVALENT, 'comment' => ''],
        ]);
        $this->assertGreaterThan(0, $this->mapping);
    }

    protected function tearDown(): void
    {
        FrameworkMapping::delete($this->mapping);
        foreach ([$this->source, $this->target] as $id) {
            if ($id > 0) {
                (new CustomFramework())->delete(['id' => $id], true);
            }
        }
        FrameworkConfig::save($this->savedFrameworks);
        CustomFrameworkCatalog::reset();
        CustomAssessment::reset();
        parent::tearDown();
        FrameworkConfig::reset();
    }

    /**
     * @param list<string> $codes
     */
    private function framework(string $name, array $codes): int
    {
        $id = (int) (new CustomFramework())->add(['name' => $name]);
        $this->assertGreaterThan(0, $id);
        $csv = "code;theme;title;description;annex_a\n";
        foreach ($codes as $code) {
            $csv .= "$code;Thème fictif;Exigence $code;;\n";
        }
        $parsed = CustomFrameworkCsv::parse($csv, CustomFramework::annexACodes());
        CustomFramework::applyPlan(
            $id,
            CustomFrameworkSync::plan(CustomFramework::getExistingForSync($id), $parsed['rows'])
        );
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
     * @return array<string, string> code => statut
     */
    private function targetStatuses(): array
    {
        return array_column(CustomAssessment::requirements($this->target, 0), 'status', 'code');
    }

    public function testTheProjectionGivesALevelAndItsSourceForEveryTargetRequirement(): void
    {
        $from = CustomFrameworkCatalog::key($this->source);
        $to = CustomFrameworkCatalog::key($this->target);
        $this->assertArrayHasKey($from, FrameworkProjection::sourceFrameworks());

        $projection = FrameworkProjection::project($from, $to);
        $this->assertNotNull($projection);
        $this->assertSame([
            'TGT-1' => ProjectionRules::LEVEL_PARTIAL,
            'TGT-2' => ProjectionRules::LEVEL_MET,
            'TGT-3' => ProjectionRules::LEVEL_PARTIAL,
            'TGT-4' => ProjectionRules::LEVEL_NONE,
        ], array_column($projection['rows'], 'level', 'code'), 'TGT-1 est plus large que SRC-1.');
        $this->assertSame(['SRC-1'], array_column($projection['rows'][1]['sources'], 'code'));
        $this->assertSame('PHPUnit cible vers source', $projection['rows'][1]['sources'][0]['mapping_name']);
        $this->assertSame([true, false, true, false], array_column($projection['rows'], 'copyable'));
        $this->assertTrue($projection['can_copy']);
        $this->assertNull(FrameworkProjection::project($from, $from));
        $this->assertNull(FrameworkProjection::project(FrameworkSelection::NIS2, $to), 'NIS2 sans état propre.');
    }

    public function testCopyFillsOnlyRequirementsNotYetAssessed(): void
    {
        $from = CustomFrameworkCatalog::key($this->source);
        $to = CustomFrameworkCatalog::key($this->target);

        $copied = FrameworkProjection::copy($from, $to, ['TGT-1', 'TGT-2', 'TGT-4']);

        $this->assertSame(1, $copied, 'TGT-2 déjà évaluée, TGT-4 sans correspondance, TGT-3 non cochée.');
        $this->assertSame([
            'TGT-1' => CustomRequirement::STATUS_PARTIAL,
            'TGT-2' => CustomRequirement::STATUS_NON_COMPLIANT,
            'TGT-3' => CustomRequirement::STATUS_NONE,
            'TGT-4' => CustomRequirement::STATUS_NONE,
        ], $this->targetStatuses());
        $comments = array_column(CustomAssessment::requirements($this->target, 0), 'comment', 'code');
        $this->assertStringContainsString('SRC-1', (string) $comments['TGT-1']);
        $this->assertSame('Évaluation déjà faite', $comments['TGT-2']);
        $this->assertSame(0, FrameworkProjection::copy(FrameworkSelection::NIS2, $to, ['TGT-3']));
    }

    public function testIsoStatesComeFromTheStatementOfApplicability(): void
    {
        $states = FrameworkProjection::sourceStates(FrameworkSelection::ISO27001);
        $this->assertIsArray($states);
        foreach (array_slice(array_keys($states), 0, 3) as $code) {
            $this->assertStringStartsWith('A.', $code);
        }
        $this->assertNull(FrameworkProjection::sourceStates(FrameworkSelection::NIST_CSF));
    }
}
