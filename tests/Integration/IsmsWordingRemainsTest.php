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
use GlpiPlugin\Grcmanager\EvidencePack;
use GlpiPlugin\Grcmanager\Feature\CloudSecurityFeature;
use GlpiPlugin\Grcmanager\Feature\ScannerImportFeature;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\OscalExport;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1567 (dernier lot) : sans ISO 27001 active, le pack de preuves, l'export OSCAL et HDS ne sont
 * plus proposés ; les exigences des articles 4 à 10 (communes aux normes de systèmes de management),
 * les aides et les descriptions communes ne citent plus le SMSI ni ISO/IEC 27001. Aucun libellé
 * traduit comparé : seulement des écarts et des clés.
 */
final class IsmsWordingRemainsTest extends GrcmanagerIntegrationTestCase
{
    /** Pages communes dont la référence cite des articles communs aux normes de systèmes de management. */
    private const CLAUSE_PAGES = [
        'ismsrequirement', 'contextitem', 'complianceobligation', 'policy', 'objective', 'competence',
        'competencedeclaration', 'training', 'managementreview', 'nonconformity',
    ];

    /** Pages communes dont la description parlait du SMSI. */
    private const PURPOSE_PAGES = ['dashboard', 'maturity', 'consistencycheck', 'certificationreadiness'];

    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
        FrameworkConfig::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
        FrameworkConfig::reset();
    }

    /** @param list<string> $standards */
    private function activate(array $standards): void
    {
        $this->assertTrue(ActiveStandards::save($standards));
        FrameworkConfig::reset();
    }

    /** @return array<string, string> description de chaque fonction d'import */
    private static function featurePurposes(): array
    {
        return [
            'cloudsecurity' => (string) CloudSecurityFeature::pageHelp()['cloudsecurity']['purpose'],
            'scannerimport' => (string) ScannerImportFeature::pageHelp()['scannerimport']['purpose'],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function texts(array $pages): array
    {
        return array_intersect_key(PageHelp::texts(), array_flip($pages));
    }

    public function testWithoutIso27001TheIsmsScreensAreNoLongerOffered(): void
    {
        $this->activate([StandardRules::ISO27001, StandardRules::ISO9001]);
        $this->assertTrue(EvidencePack::canView());
        $this->assertTrue(OscalExport::canExport());
        $this->assertArrayNotHasKey(FrameworkSelection::HDS, FrameworkConfig::lockedByStandard());

        $this->activate([StandardRules::ISO9001]);
        $this->assertFalse(EvidencePack::canView());
        $this->assertFalse(EvidencePack::canGenerate());
        $this->assertFalse(OscalExport::canExport());
        $this->assertSame([], OscalExport::menu(['catalog']));
        $this->assertSame(StandardRules::ISO27001, FrameworkConfig::lockedByStandard()[FrameworkSelection::HDS] ?? '');
        // Articles 4 à 10 communs aux normes de systèmes de management : toujours proposés (grille
        // d'audit, étape de périmètre de la préparation à la certification ISO 9001).
        $this->assertTrue((bool) IsmsRequirement::canView());
    }

    public function testClausesFourToTenAreNamedWithoutTheIsms(): void
    {
        $this->activate([StandardRules::ISO27001, StandardRules::ISO9001]);
        $names = [IsmsRequirement::getTypeName(1), IsmsRequirement::getTypeName(2)];
        $objectives = IsmsRequirement::getClauseTitle('6.2');

        $this->activate([StandardRules::ISO9001]);
        $this->assertNotSame($names[0], IsmsRequirement::getTypeName(1));
        $this->assertNotSame($names[1], IsmsRequirement::getTypeName(2));
        $this->assertNotSame($objectives, IsmsRequirement::getClauseTitle('6.2'));
    }

    public function testCommonTextsNoLongerCiteIso27001WithoutIt(): void
    {
        $this->activate([StandardRules::ISO27001, StandardRules::ISO9001]);
        $features = self::featurePurposes();
        $clauses = self::texts(self::CLAUSE_PAGES);
        $purposes = self::texts(self::PURPOSE_PAGES);
        $this->assertCount(count(self::CLAUSE_PAGES), $clauses);
        $this->assertCount(count(self::PURPOSE_PAGES), $purposes);
        foreach ($clauses as $page => $text) {
            $this->assertStringContainsString('27001', (string) $text['reference'], $page);
        }

        $this->activate([StandardRules::ISO9001]);
        foreach (self::featurePurposes() as $key => $purpose) {
            $this->assertNotSame('', $purpose, $key);
            $this->assertNotSame($features[$key], $purpose, $key);
        }
        foreach (self::texts(self::CLAUSE_PAGES) as $page => $text) {
            $reference = (string) ($text['reference'] ?? '');
            $this->assertNotSame('', $reference, $page);
            $this->assertStringNotContainsString('27001', $reference, $page);
            $this->assertNotSame($clauses[$page]['reference'], $reference, $page);
        }
        foreach (self::texts(self::PURPOSE_PAGES) as $page => $text) {
            $this->assertNotSame($purposes[$page]['purpose'], $text['purpose'], $page);
        }
    }

    public function testCompetenceGapNotificationCommentIsCommonToAllStandards(): void
    {
        $definition = NotificationTemplateDefaults::definitions()['competence_gaps_unplanned'] ?? null;
        $this->assertIsArray($definition);
        // Commentaire par défaut (msgid anglais, quatrième élément) : sans fonction du SMSI.
        $this->assertStringNotContainsString('ISMS', (string) $definition[3]);
    }
}
