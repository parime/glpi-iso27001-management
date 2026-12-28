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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\CeEvidence;
use GlpiPlugin\Grcmanager\CeRequirement;
use GlpiPlugin\Grcmanager\Config\Block\CeBlock;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Feature\CeFeature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\CyberEssentials\CeCatalogDefaults;

/**
 * Issue #1884 : registre Cyber Essentials par entité GLPI et preuves proposées. Données fictives ;
 * assertions sur les codes, les clés et les compteurs, jamais sur des libellés traduits.
 */
final class CeRequirementTest extends NationalRegisterTestCase
{
    protected static function register(): string
    {
        return CeRequirement::class;
    }

    protected static function framework(): string
    {
        return FrameworkSelection::CYBER_ESSENTIALS;
    }

    public function testNothingIsShownWhenTheFrameworkIsDisabled(): void
    {
        CeRequirement::setCategory($this->head, 'whole');
        $id = $this->requirementId($this->head, 'UM-04');
        $this->limitTo($this->head);
        $this->assertTrue((new CeRequirement())->can($id, READ));
        $this->assertNotFalse(CeRequirement::getMenuContent());
        $this->assertCount(1, CeFeature::dashboardCards());
        $this->assertNotNull(CeRequirement::evidence('A.8.8'));
        $this->assertNull(CeRequirement::evidence('A.7.1'), 'Mesure sans exigence reliée.');
        $this->assertTrue(CeBlock::data()['ce_enabled']);

        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::storedEnabled(), [self::framework()])));
        $this->assertFalse((new CeRequirement())->can($id, READ));
        $this->assertFalse((new CeRequirement())->can($id, UPDATE));
        $this->assertSame(0, CeRequirement::saveStatuses([$id => 'verified']));
        $this->assertFalse(CeRequirement::getMenuContent());
        $this->assertSame([], CeFeature::dashboardCards());
        $this->assertSame(0, CeRequirement::dashboardCard()['number']);
        $this->assertNull(CeRequirement::evidence('A.8.8'));
        $this->assertFalse(CeBlock::data()['ce_enabled']);
        $this->assertArrayNotHasKey(
            FrameworkSelection::FRAMEWORKS[self::framework()],
            FrameworkAssessment::assessAll([])
        );
    }

    public function testRegisterIsCreatedOnceAndKeptWhenTheChoiceChanges(): void
    {
        $total = count(CeCatalogDefaults::codes());
        $this->assertSame($total, CeRequirement::setCategory($this->head, 'whole'));
        $id = $this->requirementId($this->head, 'AC-04');
        $this->assertTrue((new CeRequirement())->update(['id' => $id, 'implementation_status' => 'implemented']));
        $this->assertSame(0, CeRequirement::setCategory($this->head, 'subset'));
        $this->assertCount($total, CeRequirement::registerRows($this->head));
        $this->assertSame(0, CeRequirement::setCategory($this->head, ''));
        $this->assertSame([], CeRequirement::registerRows($this->head));
        CeRequirement::setCategory($this->head, 'whole');
        $this->assertSame(1, CeRequirement::dashboard($this->head)['summary']['done']);
    }

    public function testOtherEntitiesCannotReadNorChangeARecord(): void
    {
        CeRequirement::setCategory($this->head, 'whole');
        $id = $this->requirementId($this->head, 'FW-01');
        $this->limitTo($this->site, [0, $this->head]);
        $this->assertSame($this->head, CeRequirement::registerEntity());
        $this->assertTrue((new CeRequirement())->can($id, READ), 'Récursif.');

        $this->limitTo($this->other);
        $this->assertFalse((new CeRequirement())->can($id, READ));
        $this->assertSame([], CeRequirement::availableRegisters());
        $this->assertNull(CeRequirement::selectedRegister(CeRequirement::availableRegisters(), $this->head));
        $this->assertSame(0, CeRequirement::saveStatuses([$id => 'verified']));
    }

    public function testInputIsValidated(): void
    {
        CeRequirement::setCategory($this->head, 'whole');
        $id = $this->requirementId($this->head, 'MP-03');
        $requirement = new CeRequirement();
        $this->assertFalse($requirement->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($requirement->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Fictitious reason.', 'code' => 'FW-01',
        ]));
        $requirement->getFromDB($id);
        $this->assertSame('MP-03', $requirement->fields['code']);
        $this->assertFalse((new CeRequirement())->add(['entities_id' => $this->head, 'code' => 'XX-99']));
        $this->assertFalse(CeRequirement::canCreate());
        $this->assertFalse(CeRequirement::canPurge());
    }

    public function testSuggestedEvidenceUsesTheInventoryAndNeverChangesAStatus(): void
    {
        CeRequirement::setCategory($this->head, 'whole');
        $id = $this->requirementId($this->head, 'MP-01');
        $computer = new Computer();
        $this->assertGreaterThan(0, (int) $computer->add([
            'name' => 'PHPUnit CE computer', 'entities_id' => $this->head,
        ]));
        $this->limitTo($this->head);

        $keys = array_column(CeEvidence::forRequirement('MP-01'), 'key');
        $this->assertContains('antivirus', $keys);
        $this->assertSame([], CeEvidence::forRequirement('FW-05'), 'Exigence que GLPI ne mesure pas.');
        $this->assertSame([], CeEvidence::forRequirement('XX-99'));
        foreach (CeCatalogDefaults::codes() as $code) {
            foreach (CeEvidence::forRequirement($code) as $source) {
                $this->assertNotSame('', $source['url'], $code);
                $this->assertNotSame([], $source['badges'], $code);
            }
        }
        $requirement = new CeRequirement();
        $requirement->getFromDB($id);
        $this->assertSame('not_started', $requirement->fields['implementation_status']);

        // Entité sans ordinateur : pas de chiffre d'une autre entité.
        $this->limitTo($this->other);
        $this->assertNotContains('antivirus', array_column(CeEvidence::forRequirement('MP-01'), 'key'));

        // Sans le droit de la page d'origine, la source disparaît.
        $this->limitTo($this->head);
        $saved = $_SESSION['glpiactiveprofile'];
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = 0;
        try {
            $this->assertNotContains('antivirus', array_column(CeEvidence::forRequirement('MP-01'), 'key'));
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
    }

    public function testDashboardExportsAndAssessment(): void
    {
        CeRequirement::setCategory($this->head, 'whole');
        $id = $this->requirementId($this->head, 'FW-01');
        $this->assertSame(1, CeRequirement::saveStatuses([$id => 'implemented'], [$id => 'not_started']));
        $this->limitTo($this->head);

        $dashboard = CeRequirement::dashboard($this->head);
        $this->assertSame(array_keys(CeCatalogDefaults::THEMES), array_column($dashboard['themes'], 'key'));
        $this->assertSame(1, $dashboard['themes'][0]['summary']['done']);

        $csv = CeRequirement::csvRows($this->head);
        $this->assertCount(count(CeCatalogDefaults::codes()) + 1, $csv);
        $this->assertSame('FW-01', $csv[1][0]);
        foreach ($csv as $line) {
            $this->assertCount(count($csv[0]), $line);
        }
        $html = CeRequirement::reportHtml($this->head);
        $this->assertStringContainsString('MP-03', $html);
        $this->assertStringContainsString('open-government-licence', $html);

        $label = FrameworkSelection::FRAMEWORKS[self::framework()];
        $assessment = FrameworkAssessment::assessAll([])[$label];
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $assessment['basis']);
        $this->assertSame(1, $assessment['done']);
        $this->assertSame(0, $assessment['compliant'], 'Mise en œuvre sans preuve : écart.');
    }

    public function testPagesAreRendered(): void
    {
        $canary = '<b>ce</b>';
        CeRequirement::setCategory($this->head, 'whole');
        $id = $this->requirementId($this->head, 'UM-04');
        $this->assertTrue((new CeRequirement())->update([
            'id' => $id, 'applicability' => 'partial', 'justification' => $canary,
        ]));
        $this->limitTo($this->head);
        $twig = TemplateRenderer::getInstance();
        $page = [
            'registers' => CeRequirement::availableRegisters(), 'entity_id' => $this->head,
            'dashboard' => CeRequirement::dashboard($this->head), 'scopes' => CeRequirement::scopeLabels(),
            'statuses' => Control::getImplementationStatuses(), 'register_url' => '/r', 'form_url' => '/f',
            'export_url' => '/e', 'config_url' => '/c', 'can_configure' => true, 'assessment_url' => '/a',
            'csrf_token' => 'x',
        ] + CeRequirement::sources();
        $html = $twig->render('@grcmanager/ce_register.html.twig', $page);
        $this->assertSame(count(CeCatalogDefaults::codes()), substr_count($html, 'name="statuses['));
        $this->assertStringNotContainsString($canary, $html);
        $this->assertStringContainsString(htmlescape($canary), $html);
        $readOnly = ['dashboard' => ['can_edit' => false] + $page['dashboard']] + $page;
        $readOnlyHtml = $twig->render('@grcmanager/ce_register.html.twig', $readOnly);
        $this->assertStringContainsString('grcmanager-ce-', $readOnlyHtml);
        $this->assertStringNotContainsString('save_statuses', $readOnlyHtml);
        $this->assertStringNotContainsString('method="post"', $readOnlyHtml, 'Lecture seule : aucun formulaire.');
        $this->assertStringNotContainsString(
            '<form',
            $twig->render('@grcmanager/ce_register.html.twig', ['dashboard' => null] + $page)
        );

        ob_start();
        (new CeRequirement())->showForm($id);
        $form = (string) ob_get_clean();
        $this->assertStringContainsString('grc-ce-suggested', $form);
        $this->assertStringNotContainsString($canary, $form);

        $this->assertStringContainsString('MP-03', $twig->render(
            '@grcmanager/referentiels_ce_card.html.twig',
            ['ce' => CeRequirement::referentialCard()]
        ));
        $this->assertStringContainsString('name="ce_scope[' . $this->head . ']"', $twig->render(
            CeBlock::template(),
            CeBlock::data() + ['csrf_token' => 'x', 'can_edit_config' => true]
        ));
        $this->assertStringContainsString('UM-04', $twig->render(
            CeFeature::controlEvidenceTemplate(),
            ['evidence' => CeFeature::controlEvidence('A.8.8')]
        ));
    }
}
