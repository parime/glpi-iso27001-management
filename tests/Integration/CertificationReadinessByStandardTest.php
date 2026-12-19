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
use GlpiPlugin\Grcmanager\CertificationReadiness;
use GlpiPlugin\Grcmanager\Services\Readiness\CertificationReadinessRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1566 : préparation à la certification selon les normes actives. Étapes d'ISO 27001
 * seulement si elle est active, un indicateur par norme certifiable. Aucun libellé comparé.
 */
final class CertificationReadinessByStandardTest extends GrcmanagerIntegrationTestCase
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

    /** @param list<string> $standards */
    private function report(array $standards): array
    {
        $this->assertTrue(ActiveStandards::save($standards));

        return CertificationReadiness::report();
    }

    private function render(array $report): string
    {
        return TemplateRenderer::getInstance()->render('@grcmanager/certification_readiness.html.twig', $report + [
            'styles'        => CertificationReadiness::getStatusStyles(),
            'pdf_url'       => CertificationReadiness::getPdfURL(),
            'settings_link' => null,
        ]);
    }

    public function testIso27001AloneKeepsEveryStep(): void
    {
        $report = $this->report([StandardRules::ISO27001]);

        $this->assertSame(array_keys(Rules::STEPS), array_column($report['steps'], 'key'));
        $this->assertTrue($report['iso27001']);
        $this->assertSame([StandardRules::ISO27001], array_column($report['standards'], 'key'));
        $this->assertStringNotContainsString('grc-readiness-standard"', $this->render($report));
    }

    public function testIso9001AloneShowsTheHarmonisedStructureSteps(): void
    {
        $report = $this->report([StandardRules::ISO9001]);

        $keys = array_column($report['steps'], 'key');
        $this->assertSame(Rules::stepsFor(StandardRules::ISO9001), $keys);
        foreach (['scope', 'management_review', 'internal_audit', 'nonconformities'] as $step) {
            $this->assertContains($step, $keys);
        }
        foreach (Rules::ISO27001_STEPS as $step) {
            $this->assertNotContains($step, $keys);
        }
        $this->assertFalse($report['iso27001']);
        $this->assertSame(range(1, count($keys)), array_column($report['steps'], 'number'));
        $this->assertSame(count($keys), $report['summary']['total']);
        $this->assertSame([StandardRules::ISO9001], array_column($report['standards'], 'key'));
        $html = $this->render($report);
        $this->assertStringNotContainsString('data-step="soa"', $html);
        $this->assertStringContainsString('data-step="management_review"', $html);
        $this->assertNotSame('', CertificationReadiness::renderPdf($report));
    }

    public function testIso27001AndIso9001HaveOneIndicatorEach(): void
    {
        $report = $this->report([StandardRules::ISO27001, StandardRules::ISO9001]);

        $standards = array_column($report['standards'], null, 'key');
        $this->assertSame([StandardRules::ISO27001, StandardRules::ISO9001], array_keys($standards));
        $this->assertSame(count(Rules::STEPS), $standards[StandardRules::ISO27001]['total']);
        $this->assertSame(
            count(Rules::stepsFor(StandardRules::ISO9001)),
            $standards[StandardRules::ISO9001]['total']
        );
        $html = $this->render($report);
        $this->assertStringContainsString('data-standard="' . StandardRules::ISO27001 . '"', $html);
        $this->assertStringContainsString('data-standard="' . StandardRules::ISO9001 . '"', $html);
    }
}
