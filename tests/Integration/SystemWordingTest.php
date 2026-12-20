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
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SystemWording;

/**
 * Issue #1567 : textes communs de l'organisation. Ils parlent du SMSI avec ISO 27001 active, du
 * système de management sinon. Chaque texte attendu est traduit dans la langue de la session, comme
 * le code : aucun libellé écrit en dur n'est comparé (CI en anglais, instance de dev en français).
 */
final class SystemWordingTest extends GrcmanagerIntegrationTestCase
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

    private function renderRolesBlock(): string
    {
        return TemplateRenderer::getInstance()->render(
            IsmsRolesBlock::template(),
            IsmsRolesBlock::data() + ['csrf_token' => 'token', 'can_edit_config' => true]
        );
    }

    public function testIso9001AloneUsesTheNeutralWording(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));

        $this->assertFalse(SystemWording::isms());
        $this->assertSame(
            _n('Management system function', 'Management system functions', 2, 'grcmanager'),
            IsmsFunction::getTypeName(2)
        );
        $this->assertSame(
            _n('Management system activity', 'Management system activities', 1, 'grcmanager'),
            ResponsibilityActivity::getTypeName(1)
        );
        $this->assertSame(
            __('Internal audit of the management system', 'grcmanager'),
            ResponsibilityActivity::defaultLabels()['internal_audit']
        );
        $help = PageHelp::texts();
        $this->assertSame(
            __('Clause 5.3 of the ISO management system standards', 'grcmanager'),
            $help['responsibilityactivity']['reference'] ?? null
        );
        $this->assertSame(
            __('Clause 7.2 of the ISO management system standards', 'grcmanager'),
            $help['ismsfunction']['reference'] ?? null
        );
        $this->assertStringNotContainsString(
            '27001',
            __('Clause 7.2 of the ISO management system standards', 'grcmanager')
        );

        $this->assertStringStartsWith(
            __('Management system organisation', 'grcmanager'),
            SectionRights::all()[SectionRights::ORGANISATION] ?? ''
        );

        $html = $this->renderRolesBlock();
        $this->assertStringContainsString(htmlescape(__('Management system roles', 'grcmanager')), $html);
        $this->assertStringNotContainsString(htmlescape(__('ISMS roles', 'grcmanager')), $html);
    }

    public function testIso27001KeepsTheIsmsWording(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));

        $this->assertTrue(SystemWording::isms());
        $this->assertSame(_n('ISMS function', 'ISMS functions', 2, 'grcmanager'), IsmsFunction::getTypeName(2));
        $this->assertSame(
            _n('ISMS activity', 'ISMS activities', 1, 'grcmanager'),
            ResponsibilityActivity::getTypeName(1)
        );
        $this->assertSame(
            __('ISO/IEC 27001, clause 5.3 and control A.5.3', 'grcmanager'),
            PageHelp::texts()['responsibilityactivity']['reference'] ?? null
        );
        $this->assertStringStartsWith(
            __('ISMS organisation', 'grcmanager'),
            SectionRights::all()[SectionRights::ORGANISATION] ?? ''
        );

        $html = $this->renderRolesBlock();
        $this->assertStringContainsString(htmlescape(__('ISMS roles', 'grcmanager')), $html);
        $this->assertStringNotContainsString(htmlescape(__('Management system roles', 'grcmanager')), $html);
    }
}
