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
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\Config\Block\FrameworksNationalBlock;
use GlpiPlugin\Grcmanager\Feature\RgsFeature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Install\RgsTables;
use GlpiPlugin\Grcmanager\RgsRequirement;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1882 : registre RGS par dossier d'homologation, droits, exports et écrans.
 */
final class RgsRequirementTest extends AccreditedRegisterTestCase
{
    protected function framework(): string
    {
        return FrameworkSelection::RGS;
    }

    protected function systemsTable(): string
    {
        return RgsTables::SYSTEMS;
    }

    private function follow(string $profile = 'all'): int
    {
        return RgsRequirement::chooseProfile(['system' => $this->dossier->getID(), 'profile' => $profile]);
    }

    private function requirement(string $code): RgsRequirement
    {
        $requirement = new RgsRequirement();
        $this->assertTrue($requirement->getFromDBByCrit([
            RgsRequirement::SYSTEM_FIELD => $this->dossier->getID(), 'code' => $code,
        ]));

        return $requirement;
    }

    private function countRecords(): int
    {
        return countElementsInTable(
            RgsTables::REQUIREMENTS,
            [RgsRequirement::SYSTEM_FIELD => (int) $this->dossier->getID()]
        );
    }

    public function testOptionalAndRefusedWhenDisabled(): void
    {
        $this->assertContains(FrameworkSelection::RGS, FrameworkSelection::OPTIONAL);
        $this->assertContains(FrameworkSelection::RGS, FrameworksNationalBlock::members()[0]['children']);
        $system = (int) $this->dossier->getID();
        $this->assertFalse(RgsRequirement::linkFor($system)['followed'] ?? true);
        $this->assertSame($system, $this->follow());
        $id = (int) $this->requirement('2.4')->getID();
        $this->assertTrue((new RgsRequirement())->can($id, UPDATE));
        $this->assertTrue(RgsRequirement::linkFor($system)['followed'] ?? false);
        $this->assertArrayHasKey('grcmanager_rgs_rate', RgsFeature::dashboardCards());
        $this->assertNotNull(RgsFeature::controlEvidence('A.8.24'));

        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::storedEnabled(), [FrameworkSelection::RGS])));
        $this->assertFalse((new RgsRequirement())->can($id, READ));
        $this->assertSame([], RgsRequirement::systems());
        $this->assertNull(RgsRequirement::linkFor($system));
        $this->assertNull(RgsRequirement::export($system, 'csv'));
        $this->assertSame([], RgsFeature::dashboardCards());
        $this->assertNull(RgsFeature::controlEvidence('A.8.24'));
    }

    public function testFollowingASystemCreatesItsRecordsOnceAndKeepsEntries(): void
    {
        $this->follow();
        $this->assertSame(35, $this->countRecords());
        $id = (int) $this->requirement('2.4')->getID();
        $this->assertSame(1, RgsRequirement::saveStatuses([$id => 'implemented'], [$id => 'not_started']));

        $this->follow('');
        $this->assertSame([], RgsRequirement::systems());
        $this->assertArrayHasKey((int) $this->dossier->getID(), RgsRequirement::candidates());
        $this->follow();
        $this->assertSame(35, $this->countRecords());
        $this->assertSame('implemented', $this->requirement('2.4')->fields['implementation_status']);
        $this->assertTrue($this->dossier->getFromDB($this->dossier->getID()));
        $this->assertSame('draft', $this->dossier->fields['status'], 'Aucune homologation déduite.');

        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::RGS];
        $assessments = FrameworkAssessment::assessAll([]);
        $this->assertSame([35, 1], [$assessments[$label]['applicable'], $assessments[$label]['done']]);
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::RGS);
        $this->assertStringContainsString('rgsrequirement.php', (string) ($detail['manage_url'] ?? ''));
        $card = RgsRequirement::dashboardCard();
        $this->assertSame(3, $card['number']);
        $this->assertArrayHasKey('url', $card);
    }

    public function testAnotherEntityHasNoAccess(): void
    {
        $this->follow();
        $id = (int) $this->requirement('7.5')->getID();
        $this->limitTo($this->other);
        $this->assertFalse((new RgsRequirement())->can($id, READ));
        $this->assertFalse((new RgsRequirement())->can($id, UPDATE));
        $this->assertSame([], RgsRequirement::systems());
        $this->assertSame(0, RgsRequirement::saveStatuses([$id => 'verified'], [$id => 'not_started']));
        $this->assertNull(RgsRequirement::export($this->dossier->getID(), 'csv'));
        $this->assertNull(RgsRequirement::pageVariables($this->dossier->getID())['dashboard']);

        $this->expectException(AccessDeniedHttpException::class);
        $this->follow('');
    }

    public function testRecordsFollowTheirDossier(): void
    {
        $this->follow();
        $id = (int) $this->dossier->getID();
        $this->assertTrue($this->dossier->update(['id' => $id, 'is_recursive' => 1]));
        $this->assertSame(1, (int) $this->requirement('2.1')->fields['is_recursive']);
        $this->assertTrue((new Accreditation())->delete(['id' => $id], true));
        $this->assertSame(0, $this->countRecords());
        $this->assertSame(0, countElementsInTable(RgsTables::SYSTEMS, [RgsRequirement::SYSTEM_FIELD => $id]));
    }

    public function testExclusionNeedsAReason(): void
    {
        $this->follow();
        $requirement = $this->requirement('3.2 b');
        $id = (int) $requirement->getID();
        $this->assertFalse($requirement->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($this->requirement('3.2 b')->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Fictitious reason.',
        ]));
        $system = RgsRequirement::systems()[(int) $this->dossier->getID()];
        $this->assertSame(34, RgsRequirement::dashboard($system)['summary']['applicable']);
        $this->assertFalse((new RgsRequirement())->add([
            RgsRequirement::SYSTEM_FIELD => $this->dossier->getID(), 'code' => 'Art. 5',
        ]));
    }

    public function testScreensAndExportsShowTheLegalNoticeAndEscapeEntries(): void
    {
        $canary = '<b>rgs</b>';
        $twig = TemplateRenderer::getInstance();
        $empty = $twig->render('@grcmanager/rgs_register.html.twig', RgsRequirement::pageVariables(null));
        $this->follow();
        $requirement = $this->requirement('5.1');
        $this->assertTrue($requirement->update([
            'id' => $requirement->getID(), 'applicability' => 'partial', 'justification' => $canary,
            'comment' => $canary,
        ]));
        $id = (int) $this->dossier->getID();
        $dashboard = RgsRequirement::dashboard(RgsRequirement::systems()[$id]);

        ob_start();
        RgsRequirement::showRegister($id);
        $register = (string) ob_get_clean();
        $this->assertSame(35, substr_count($register, 'name="statuses['));
        // Un seul profil : aucun choix proposé.
        $this->assertStringNotContainsString('id="grcmanager-rgs-profile"', $register);

        ob_start();
        $requirement->showForm($requirement->getID());
        $screens = [
            'aucun'        => $empty,
            'registre'     => $register,
            'fiche'        => (string) ob_get_clean(),
            'PDF'          => RgsRequirement::reportHtml($dashboard),
            'referentiels' => $twig->render(
                '@grcmanager/referentiels_rgs_card.html.twig',
                ['rgs' => RgsRequirement::referentialCard()]
            ),
        ];
        foreach ($screens as $screen => $content) {
            $this->assertStringContainsString('data-rgs-warning', $content, $screen);
            $this->assertStringContainsString('pjl24-033', $content, $screen);
            $this->assertStringNotContainsString($canary, $content, $screen);
            $this->assertStringNotContainsString('ii901', $content, $screen);
        }
        $this->assertStringContainsString('rgsrequirement.php', $twig->render(
            RgsFeature::controlEvidenceTemplate(),
            ['evidence' => RgsFeature::controlEvidence('A.5.20')]
        ));

        $csv = RgsRequirement::export($id, 'csv');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv['content'] ?? '');
        $this->assertStringStartsWith('rgs-' . $id, $csv['filename'] ?? '');
        $this->assertSame(36, substr_count($csv['content'] ?? '', "\n"));
        $pdf = RgsRequirement::export($id, 'pdf');
        $this->assertSame('application/pdf', $pdf['type'] ?? '');
        $this->assertStringStartsWith('%PDF', $pdf['content'] ?? '');
    }
}
