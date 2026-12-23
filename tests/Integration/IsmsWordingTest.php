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
use GlpiPlugin\Grcmanager\Config\Block\IsmsRolesBlock;
use GlpiPlugin\Grcmanager\IsmsFunction;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\IsmsWording;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1567 : textes communs de l'organisation. Ils parlent du SMSI avec ISO 27001 active, du
 * système de management sinon. Aucun libellé comparé (CI en anglais, instance de dev en français) :
 * le test compare les textes obtenus sous les deux réglages, qui doivent différer, et cherche
 * seulement le numéro « 27001 », identique dans toutes les langues.
 */
final class IsmsWordingTest extends GrcmanagerIntegrationTestCase
{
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
     * Textes du lot, sous le réglage $standards.
     *
     * @param list<string> $standards
     * @return array<string, string>
     */
    private function textsWith(array $standards): array
    {
        $this->assertTrue(ActiveStandards::save($standards));
        $help = PageHelp::texts();
        $html = TemplateRenderer::getInstance()->render(
            IsmsRolesBlock::template(),
            IsmsRolesBlock::data() + ['csrf_token' => 'token', 'can_edit_config' => true]
        );
        $this->assertSame(1, preg_match('#<h2[^>]*>(.*?)</h2>#s', $html, $heading));

        return [
            'function'        => IsmsFunction::getTypeName(2),
            'activity'        => ResponsibilityActivity::getTypeName(1),
            'internal_audit'  => ResponsibilityActivity::defaultLabels()['internal_audit'],
            'clause_4_3'      => IsmsRequirement::getClauseTitles()['4.3'],
            'right'           => SectionRights::all()[SectionRights::ORGANISATION],
            'matrix_help'     => $help['responsibilityactivity']['purpose'],
            'matrix_ref'      => $help['responsibilityactivity']['reference'] ?? '',
            'competence_ref'  => $help['ismsfunction']['reference'] ?? '',
            'myspace_help'    => $help['myspace']['purpose'],
            'roles_heading'   => trim(strip_tags($heading[1])),
        ];
    }

    public function testTheWordingFollowsIso27001(): void
    {
        $neutral = $this->textsWith([StandardRules::ISO9001]);
        $this->assertFalse(IsmsWording::isms());
        $isms = $this->textsWith([StandardRules::ISO27001, StandardRules::ISO9001]);
        $this->assertTrue(IsmsWording::isms());

        foreach ($neutral as $key => $text) {
            $this->assertNotSame('', $text, $key);
            $this->assertNotSame($isms[$key], $text, "$key : même texte avec et sans ISO 27001");
        }
        // Les références des aides citent ISO 27001 seulement quand la norme est active.
        $this->assertStringNotContainsString('27001', $neutral['matrix_ref']);
        $this->assertStringNotContainsString('27001', $neutral['competence_ref']);
        $this->assertStringContainsString('27001', $isms['matrix_ref']);
        $this->assertStringContainsString('27001', $isms['competence_ref']);
    }
}
