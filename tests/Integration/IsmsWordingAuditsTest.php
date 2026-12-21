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
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AuditChecklist;
use GlpiPlugin\Grcmanager\Config\Block\AuditTeamBlock;
use GlpiPlugin\Grcmanager\CoverageRule;
use GlpiPlugin\Grcmanager\IsmsWording;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Services\Audit\ChecklistRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1567, lot 2 : textes des audits. SMSI avec ISO 27001 active, système de management sinon.
 * Aucun libellé comparé (CI en anglais, instance de dev en français) : le test compare les textes
 * obtenus sous les deux réglages, qui doivent différer, et cherche seulement les numéros de normes.
 */
final class IsmsWordingAuditsTest extends GrcmanagerIntegrationTestCase
{
    /**
     * Textes d'IsmsWording du lot 2, appelés par les gabarits des audits.
     *
     * @return array<string, string>
     */
    private static function wordings(): array
    {
        return [
            'auditRequirement' => IsmsWording::auditRequirement(),
            'auditRequirementGroup' => IsmsWording::auditRequirementGroup(),
            'auditCatalogHelp' => IsmsWording::auditCatalogHelp(),
            'auditCoverageHelp' => IsmsWording::auditCoverageHelp(),
            'auditCoverageEmpty' => IsmsWording::auditCoverageEmpty(),
            'auditUncovered' => IsmsWording::auditUncovered(),
            'auditNoProcess' => IsmsWording::auditNoProcess(),
            'auditProcessesHelp' => IsmsWording::auditProcessesHelp(),
            'auditNoActivity' => IsmsWording::auditNoActivity(),
            'auditReportingHelp' => IsmsWording::auditReportingHelp(),
            'samplingNoProcess' => IsmsWording::samplingNoProcess(),
            'samplingProcessesHelp' => IsmsWording::samplingProcessesHelp(),
            'auditGroup' => IsmsWording::auditGroup(),
            'auditGroupAccess' => IsmsWording::auditGroupAccess(),
            'auditGroupMissing' => IsmsWording::auditGroupMissing(),
            'checklistReserved' => IsmsWording::checklistReserved(),
            'checklistHelp' => IsmsWording::checklistHelp(),
            'documentAccessesHelp' => IsmsWording::documentAccessesHelp(),
        ];
    }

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
     * Textes du lot sous le réglage $standards.
     *
     * @param list<string> $standards
     * @return array<string, string>
     */
    private function auditTextsWith(array $standards): array
    {
        $this->assertTrue(ActiveStandards::save($standards));
        $texts = self::wordings();
        $help = PageHelp::texts();
        foreach (['auditprogramme', 'certificationsampling'] as $page) {
            $texts[$page . '_purpose'] = (string) $help[$page]['purpose'];
        }
        foreach (['audit', 'auditprogramme', 'certificationsampling'] as $page) {
            $texts[$page . '_reference'] = (string) ($help[$page]['reference'] ?? '');
        }
        $texts['ref_type'] = AuditChecklist::getRefTypes()[ChecklistRules::TYPE_CLAUSE];
        $options = array_column((new CoverageRule())->rawSearchOptions(), 'name', 'id');
        $texts['coverage_option'] = (string) $options[6];
        $html = TemplateRenderer::getInstance()->render(AuditTeamBlock::template(), AuditTeamBlock::data());
        $texts['audit_block'] = trim((string) preg_replace('/\s+/', ' ', strip_tags($html)));

        return $texts;
    }

    public function testTheAuditWordingFollowsIso27001(): void
    {
        $neutral = $this->auditTextsWith([StandardRules::ISO9001]);
        $isms = $this->auditTextsWith([StandardRules::ISO27001, StandardRules::ISO9001]);

        $this->assertSame(array_keys($isms), array_keys($neutral));
        foreach ($neutral as $key => $text) {
            $this->assertNotSame('', $text, $key);
            $this->assertNotSame($isms[$key], $text, "$key : même texte avec et sans ISO 27001");
        }
        // Les références des aides citent ISO 27001 seulement quand la norme est active.
        foreach (['audit_reference', 'auditprogramme_reference', 'certificationsampling_reference'] as $key) {
            $this->assertStringNotContainsString('27001', $neutral[$key], $key);
            $this->assertStringContainsString('27001', $isms[$key], $key);
        }
        $this->assertStringContainsString('17021', $neutral['certificationsampling_reference']);
        $this->assertStringContainsString('27006', $isms['certificationsampling_reference']);
    }
}
