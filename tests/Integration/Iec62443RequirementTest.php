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
use GlpiPlugin\Grcmanager\Config\Block\Iec62443Block;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\Iec62443Feature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Iec62443Requirement;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1871 : registre IEC 62443 par entité GLPI. Données fictives ; assertions sur les codes et les
 * compteurs, jamais sur des libellés traduits.
 */
final class Iec62443RequirementTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<string> */
    private array $frameworks = [];

    /** Site industriel, son atelier (sous-entité) et une autre entité. */
    private int $site = 0;

    private int $workshop = 0;

    private int $other = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->session = $_SESSION;
        $this->frameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save([...$this->frameworks, FrameworkSelection::IEC62443]);

        // Réglages de l'instance écartés (annulé avec la transaction) : registres de ce test seulement.
        $DB->delete(Iec62443Requirement::ENTITIES_TABLE, ['id' => ['>', 0]]);
        $_SESSION['glpiactive_entity'] = 0;
        $this->site = $this->createTestEntity(0, 'PHPUnit IEC site');
        $this->workshop = $this->createTestEntity($this->site, 'PHPUnit IEC workshop');
        $DB->update(
            'glpi_entities',
            ['level' => 2, 'ancestors_cache' => json_encode([0 => 0, $this->site => $this->site])],
            ['id' => $this->workshop]
        );
        $this->other = $this->createTestEntity(0, 'PHPUnit IEC other');
        EntityPerimeter::reset();
        Iec62443Requirement::resetCategories();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        FrameworkConfig::save($this->frameworks);
        EntityPerimeter::reset();
        Iec62443Requirement::resetCategories();
        parent::tearDown();
    }

    /** @param list<int> $parents */
    private function limitTo(int $entityId, array $parents = [0]): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = (string) $entityId;
        $_SESSION['glpiparententities'] = $parents;
        EntityPerimeter::reset();
    }

    private function record(string $code): Iec62443Requirement
    {
        $item = new Iec62443Requirement();
        $this->assertTrue($item->getFromDBByCrit(['entities_id' => $this->site, 'code' => $code]), $code);

        return $item;
    }

    private function statusOf(string $code): string
    {
        return (string) $this->record($code)->fields['implementation_status'];
    }

    public function testNothingIsShownWhileTheFrameworkIsDisabled(): void
    {
        Iec62443Requirement::setCategory($this->site, 'sp+sl1');
        $id = (int) $this->record('SR 1.5')->getID();
        $this->limitTo($this->site);
        $visible = static fn (): array => [
            Iec62443Requirement::canView(), (new Iec62443Requirement())->can($id, READ),
            (new Iec62443Requirement())->can($id, UPDATE), Iec62443Requirement::getMenuContent() !== false,
            Iec62443Feature::dashboardCards() !== [], Iec62443Requirement::evidence('A.5.17') !== null,
            Iec62443Block::data()['iec62443_rows'] !== null,
            isset(FrameworkAssessment::assessAll([])[FrameworkSelection::FRAMEWORKS[FrameworkSelection::IEC62443]]),
        ];
        $this->assertSame(array_fill(0, 8, true), $visible());

        FrameworkConfig::save(array_values(array_diff($this->frameworks, [FrameworkSelection::IEC62443])));
        $this->assertSame(array_fill(0, 8, false), $visible());
        $this->assertSame(0, Iec62443Requirement::dashboardCard()['number']);
    }

    public function testConfigurationChoosesThePartsAndKeepsEntries(): void
    {
        $count = fn (): int => count(Iec62443Requirement::registerRows($this->site));
        $_SESSION['glpiactiveentities'] = [$this->site, $this->workshop];
        $_SESSION['glpiactiveentities_string'] = $this->site . ',' . $this->workshop;

        // Entité hors de la session et niveau inconnu : ignorés.
        $changes = Iec62443Block::save(
            [$this->site => '2', $this->workshop => 'x', $this->other => '4'],
            [$this->site => '1']
        );
        $this->assertSame(['iec62443_' . $this->site => 'sp+sl2'], $changes);
        $this->assertSame(87 + 60, $count());
        $this->assertSame([], Iec62443Block::save([$this->site => '2'], [$this->site => '1']), 'Inchangé.');
        $this->assertSame(1, Iec62443Requirement::saveStatuses([
            (int) $this->record('NET 1.1')->getID() => 'verified',
        ]));

        Iec62443Block::save([$this->site => '4'], []);
        $this->assertSame(100, $count());
        Iec62443Block::save([$this->site => '0'], []);
        $this->assertSame(0, $count());
        Iec62443Block::save([$this->site => '0'], [$this->site => 'on']);
        $this->assertSame(87, $count());
        $this->assertSame('verified', $this->statusOf('NET 1.1'), 'Changer de volet ne perd rien.');
    }

    public function testSubEntityFollowsItsParentAndOtherEntitiesCannotRead(): void
    {
        Iec62443Requirement::setCategory($this->site, 'sl1');
        $id = (int) $this->record('SR 1.1')->getID();

        $this->limitTo($this->workshop, [0, $this->site]);
        $this->assertSame($this->site, Iec62443Requirement::registerEntity());
        $this->assertTrue((new Iec62443Requirement())->can($id, READ));

        $this->limitTo($this->other);
        $this->assertFalse((new Iec62443Requirement())->can($id, READ));
        $this->assertSame([], Iec62443Requirement::availableRegisters());
        $this->assertSame(0, Iec62443Requirement::saveStatuses([$id => 'verified']));
        $this->assertSame('not_started', $this->statusOf('SR 1.1'));
        $this->assertNull(Iec62443Requirement::assessmentMeasures(static fn (int $id): string => 'none'));
    }

    public function testInputIsValidated(): void
    {
        Iec62443Requirement::setCategory($this->site, 'sl1');
        $id = (int) $this->record('SR 2.4')->getID();
        $item = new Iec62443Requirement();
        $this->assertFalse($item->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($item->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Fictitious reason.', 'code' => 'SR 1.1',
            'entities_id' => $this->other,
        ]));
        $this->assertSame('no', $this->record('SR 2.4')->fields['applicability'], 'Code et entité inchangés.');
        $this->assertFalse($item->add(['entities_id' => $this->site, 'code' => 'SR 9.9']));
        $this->assertFalse(Iec62443Requirement::canCreate() || Iec62443Requirement::canDelete());
        $this->assertFalse(Iec62443Requirement::canPurge());

        // Ligne non touchée, état inconnu ou fiche absente : rien n'est écrit.
        $id = (int) $this->record('SR 1.1')->getID();
        $this->assertSame(1, Iec62443Requirement::saveStatuses([$id => 'in_progress'], [$id => 'not_started']));
        $this->assertSame(0, Iec62443Requirement::saveStatuses([$id => 'not_started'], [$id => 'not_started']));
        $this->assertSame(0, Iec62443Requirement::saveStatuses([$id => 'bogus', 0 => 'verified']));
        $this->assertSame(0, Iec62443Requirement::saveStatuses([$id => ['verified']]));
        $this->assertSame('in_progress', $this->statusOf('SR 1.1'));
    }

    public function testSummaryShowsTheLevelReachedPerFoundationalRequirement(): void
    {
        Iec62443Requirement::setCategory($this->site, 'sp+sl2');
        $this->assertSame(1, Iec62443Requirement::saveStatuses([
            (int) $this->record('SR 6.1')->getID() => 'implemented',
        ]));
        [$program, $system] = Iec62443Requirement::dashboard($this->site)['parts'];
        $this->assertSame([87, 60], [$program['summary']['total'], $system['summary']['total']]);
        $this->assertSame([0, 2], [$program['target'], $system['target']]);
        $this->assertSame(array_fill(0, 8, null), array_column($program['groups'], 'reached'));
        $this->assertSame([0, 0, 0, 0, 0, 1, 0], array_column($system['groups'], 'reached'), 'SR 6.2 manque.');

        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::IEC62443];
        $this->limitTo($this->site);
        $assessment = FrameworkAssessment::assessAll([]);
        $this->assertSame([147, 1], [$assessment[$label]['applicable'], $assessment[$label]['done']]);
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $assessment[$label]['basis']);
        $detail = FrameworkAssessment::detail($assessment, FrameworkSelection::IEC62443);
        $this->assertStringContainsString('iec62443requirement.php', (string) ($detail['manage_url'] ?? ''));
    }

    public function testPagesAndExportsAreRendered(): void
    {
        $canary = '<b>iec</b>';
        Iec62443Requirement::setCategory($this->site, 'sp+sl4');
        $id = (int) $this->record('SR 5.1')->getID();
        (new Iec62443Requirement())->update([
            'id' => $id, 'applicability' => 'partial', 'justification' => $canary,
        ]);
        $this->limitTo($this->site);
        $twig = TemplateRenderer::getInstance();
        $page = [
            'registers' => Iec62443Requirement::availableRegisters(), 'entity_id' => $this->site,
            'dashboard' => Iec62443Requirement::dashboard($this->site), 'register_url' => '/r', 'form_url' => '/f',
            'statuses' => Control::getImplementationStatuses(), 'export_url' => '/e', 'assessment_url' => '/a',
            'csrf_token' => 'x',
        ] + Iec62443Requirement::context();
        $html = $twig->render('@grcmanager/iec62443_register.html.twig', $page);
        $this->assertSame(187, substr_count($html, 'name="statuses['));
        $this->assertSame(187, substr_count($html, 'name="shown['));
        $this->assertStringContainsString(htmlescape($canary), $html);
        $readOnly = ['dashboard' => ['can_edit' => false] + $page['dashboard']] + $page;
        $this->assertStringNotContainsString(
            'save_statuses',
            $twig->render('@grcmanager/iec62443_register.html.twig', $readOnly)
        );
        $this->assertStringNotContainsString(
            '<form',
            $twig->render('@grcmanager/iec62443_register.html.twig', ['dashboard' => null] + $page)
        );
        $card = $twig->render(
            '@grcmanager/referentiels_iec62443_card.html.twig',
            ['iec62443' => Iec62443Requirement::referentialCard()]
        );
        $this->assertStringContainsString('SR 7.8', $card);
        $config = $twig->render(
            Iec62443Block::template(),
            Iec62443Block::data() + ['csrf_token' => 'x', 'can_edit_config' => true]
        );
        $this->assertStringContainsString('name="iec62443_target[' . $this->site . ']"', $config);
        $evidence = $twig->render(
            '@grcmanager/_iec62443_evidence.html.twig',
            ['evidence' => Iec62443Requirement::evidence('A.8.22')]
        );
        $this->assertStringContainsString('SR 5.1 RE 3', $evidence);
        ob_start();
        (new Iec62443Requirement())->showForm($id);
        $form = (string) ob_get_clean();
        $this->assertStringContainsString('SR 5.1', $form);
        $report = Iec62443Requirement::reportHtml($this->site);
        $this->assertStringContainsString('AVAIL 2.5', $report);
        foreach ([$html, $card, $evidence, $form, $report] as $output) {
            $this->assertStringNotContainsString($canary, $output);
        }

        $csv = Iec62443Requirement::csvRows($this->site);
        $this->assertCount(188, $csv);
        $levels = array_column($csv, 3, 0);
        $this->assertSame(['', 'SL 1', 'SL 4'], [$levels['ORG 1.1'], $levels['SR 1.1'], $levels['SR 1.1 RE 3']]);
        $this->assertStringNotContainsString('SL', $levels['SR 3.4'], 'Niveau à confirmer dans la norme.');
    }
}
