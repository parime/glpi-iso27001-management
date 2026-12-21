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
use GlpiPlugin\Grcmanager\ControlWording;
use GlpiPlugin\Grcmanager\Navigation\Section\ControlSection;
use GlpiPlugin\Grcmanager\PageHelp;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1693 : rubrique des mesures sans ISO 27001. Aucun libellé comparé (CI en anglais, instance
 * de dev en français) : le test compare les textes obtenus avec et sans ISO 27001, qui doivent
 * différer, et cherche le lien vers la page d'approbation dans l'en-tête rendu.
 */
final class IsmsWordingControlsTest extends GrcmanagerIntegrationTestCase
{
    private const APPROVAL_PAGE = 'soaapproval.php';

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

    /** @return array<string, string> */
    private function textsWith(string ...$standards): array
    {
        $this->assertTrue(ActiveStandards::save($standards));
        $texts = [
            'title'       => ControlSection::title(),
            'description' => ControlSection::description(),
            'header'      => ControlWording::listHeader(),
        ];
        foreach (ControlWording::perimeterTexts() as $key => $text) {
            $texts['perimeter_' . $key] = $text;
        }
        foreach (PageHelp::texts()['control'] as $key => $text) {
            $texts['help_' . $key] = (string) $text;
        }

        return $texts;
    }

    private function headerWith(string ...$standards): string
    {
        $this->assertTrue(ActiveStandards::save($standards));

        return TemplateRenderer::getInstance()->render('@grcmanager/control_list_header.html.twig', [
            'report_url'        => 'control.report.php',
            'csv_url'           => 'control.csv.php',
            'approval_url'      => self::APPROVAL_PAGE,
            'intro'             => ControlWording::listHeader(),
            'approval_offered'  => ControlWording::soaApprovalOffered(),
            'pending_version'   => 3,
            'changed_since'     => 2,
            'perimeter'         => null,
            'perimeter_texts'   => ControlWording::perimeterTexts(),
            'attribute_summary' => [],
            'theme_summary'     => [],
            'oscal_menu'        => [],
        ]);
    }

    public function testTheControlsWordingFollowsIso27001(): void
    {
        $neutral = $this->textsWith(StandardRules::ISO9001);
        $isms = $this->textsWith(StandardRules::ISO27001, StandardRules::ISO9001);

        $this->assertSame(array_keys($isms), array_keys($neutral));
        $this->assertCount(12, $neutral);
        foreach ($neutral as $key => $text) {
            $this->assertNotSame('', $text, $key);
            $this->assertNotSame($isms[$key], $text, "$key : même texte avec et sans ISO 27001");
        }
    }

    public function testTheSoaApprovalIsOnlyOfferedWithIso27001(): void
    {
        $this->assertStringNotContainsString(self::APPROVAL_PAGE, $this->headerWith(StandardRules::ISO9001));
        $this->assertFalse(ControlWording::soaApprovalOffered());

        $this->assertStringContainsString(
            self::APPROVAL_PAGE,
            $this->headerWith(StandardRules::ISO27001, StandardRules::ISO9001)
        );
        $this->assertTrue(ControlWording::soaApprovalOffered());
    }
}
