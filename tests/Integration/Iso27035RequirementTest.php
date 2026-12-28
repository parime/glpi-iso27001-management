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

use CommonITILObject;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\Block\Iso27035Block;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\Iso27035Feature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Iso27035Requirement;
use GlpiPlugin\Grcmanager\SecurityIncidentAction;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Incident\Iso27035Catalog;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso27035IncidentEvidence;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1877 : registre ISO/IEC 27035 par entité et indicateurs lus dans le module des incidents.
 * Données fictives ; assertions sur les codes et les valeurs, jamais sur des libellés traduits.
 */
final class Iso27035RequirementTest extends GrcmanagerIntegrationTestCase
{
    private const POINTS = 40;

    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<string> */
    private array $savedFrameworks = [];

    private int $head = 0;

    private int $other = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $keys = ['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities'];
        foreach ($keys as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_merge($this->savedFrameworks, [FrameworkSelection::ISO27035]));

        // Registres de ce test seulement (annulé avec la transaction).
        $DB->delete(Iso27035Requirement::ENTITIES_TABLE, ['id' => ['>', 0]]);
        $this->head = $this->createTestEntity(0, 'PHPUnit 27035 head');
        $this->other = $this->createTestEntity(0, 'PHPUnit 27035 other');
        Iso27035Requirement::resetCategories();
        $this->limitTo($this->head);
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            if ($value === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $value;
            }
        }
        FrameworkConfig::save($this->savedFrameworks);
        EntityPerimeter::reset();
        Iso27035Requirement::resetCategories();

        parent::tearDown();
    }

    private function limitTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = (string) $entityId;
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    private function point(int $entityId, string $code): Iso27035Requirement
    {
        $point = new Iso27035Requirement();
        $this->assertTrue($point->getFromDBByCrit(['entities_id' => $entityId, 'code' => $code]));

        return $point;
    }

    /** @param array<string, mixed> $fields */
    private function incident(array $fields): int
    {
        global $DB;

        $this->assertTrue((bool) $DB->insert(PluginGrcmanagerSecurityIncident::getTable(), $fields + [
            'name' => 'PHPUnit 27035', 'content' => 'Test', 'entities_id' => $this->head,
            'date' => date('Y-m-d H:i:s', (int) strtotime('-10 days')), 'status' => CommonITILObject::INCOMING,
        ]));

        return (int) $DB->insertId();
    }

    /** @return array<string, array<string, mixed>> */
    private function indicators(int $months = 3): array
    {
        return array_column(Iso27035IncidentEvidence::compute($months), null, 'key');
    }

    public function testDisabledByDefaultAndHiddenEverywhereWhenDisabled(): void
    {
        $this->assertContains(FrameworkSelection::ISO27035, FrameworkSelection::OPTIONAL);
        $this->assertSame(self::POINTS, Iso27035Requirement::setCategory($this->head, 'followed'));
        $id = (int) $this->point($this->head, '1-5.4')->getID();
        $this->assertTrue((new Iso27035Requirement())->can($id, READ));
        $this->assertIsArray(Iso27035Requirement::getMenuContent());
        $this->assertNotSame([], Iso27035Feature::dashboardCards());
        $this->assertNotNull(Iso27035Requirement::evidence('A.5.25'));
        $this->assertNull(Iso27035Requirement::evidence('A.7.1'), 'Mesure sans point relié.');

        FrameworkConfig::setEnabled(FrameworkSelection::ISO27035, false);
        $this->assertFalse((new Iso27035Requirement())->can($id, READ));
        $this->assertFalse((new Iso27035Requirement())->can($id, UPDATE));
        $this->assertFalse(Iso27035Requirement::getMenuContent());
        $this->assertSame([], Iso27035Feature::dashboardCards());
        $this->assertSame(0, Iso27035Requirement::dashboardCard()['number']);
        $this->assertNull(Iso27035Requirement::evidence('A.5.25'));
        $this->assertFalse(Iso27035Block::data()['iso27035_enabled']);
        $this->assertArrayNotHasKey('ISO/IEC 27035:2023', FrameworkAssessment::assessAll([]));
    }

    public function testRegisterKeepsItsEntriesAndIsClosedToOtherEntities(): void
    {
        Iso27035Requirement::setCategory($this->head, 'followed');
        $id = (int) $this->point($this->head, '1-5.2')->getID();
        $this->assertTrue((new Iso27035Requirement())->update(['id' => $id, 'implementation_status' => 'verified']));

        // Ne plus suivre, puis suivre à nouveau : rien n'est perdu ni recréé.
        Iso27035Requirement::setCategory($this->head, '');
        $this->assertSame([], Iso27035Requirement::availableRegisters());
        $this->assertSame(0, Iso27035Requirement::setCategory($this->head, 'followed'));
        $this->assertCount(self::POINTS, Iso27035Requirement::registerRows($this->head));
        $this->assertSame('verified', $this->point($this->head, '1-5.2')->fields['implementation_status']);

        $this->limitTo($this->other);
        $this->assertFalse((new Iso27035Requirement())->can($id, READ));
        $registers = Iso27035Requirement::availableRegisters();
        $this->assertSame([], $registers);
        $this->assertNull(Iso27035Requirement::selectedRegister($registers, $this->head));
        $this->assertNull(Iso27035Requirement::evidence('A.5.24'));
    }

    public function testExclusionIsJustifiedAndIdentityIsFixed(): void
    {
        Iso27035Requirement::setCategory($this->head, 'followed');
        $point = $this->point($this->head, '2-7.3.1');
        $id = (int) $point->getID();
        $this->assertFalse($point->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($point->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Fictitious reason.',
            'code' => '1-5.2', 'entities_id' => $this->other,
        ]));
        $point = $this->point($this->head, '2-7.3.1');
        $this->assertSame($id, (int) $point->getID());
        $this->assertFalse((new Iso27035Requirement())->add(['entities_id' => $this->head, 'code' => '9-9']));
        $this->assertFalse(Iso27035Requirement::canCreate());
        $this->assertFalse(Iso27035Requirement::canPurge());
        $this->assertSame(1, Iso27035Requirement::dashboard($this->head)['summary']['not_applicable']);
    }

    public function testAssessmentUsesTheRegister(): void
    {
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::ISO27035];
        $this->assertArrayNotHasKey($label, FrameworkAssessment::assessAll([]), 'Aucun registre.');
        Iso27035Requirement::setCategory($this->head, 'followed');
        $id = (int) $this->point($this->head, '1-5.5')->getID();
        (new Iso27035Requirement())->update(['id' => $id, 'implementation_status' => 'implemented']);

        $assessments = FrameworkAssessment::assessAll([]);
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $assessments[$label]['basis']);
        $this->assertSame(self::POINTS, $assessments[$label]['applicable']);
        $this->assertSame(1, $assessments[$label]['done']);
        $this->assertSame(0, $assessments[$label]['compliant'], 'Mis en œuvre sans preuve : écart.');
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::ISO27035);
        $this->assertStringContainsString('iso27035requirement.php', (string) ($detail['manage_url'] ?? ''));
        // 1 sur 40 : 2,5 %, arrondi.
        $this->assertSame(3, Iso27035Requirement::dashboardCard()['number']);
    }

    public function testIndicatorsReadTheIncidents(): void
    {
        global $DB;

        $detected = (int) strtotime('-10 days');
        $closed = $this->incident([
            'status' => CommonITILObject::CLOSED, 'date' => date('Y-m-d H:i:s', $detected),
            'acknowledged_at' => date('Y-m-d H:i:s', $detected + 7200),
            'lessons_learned' => 'Fictitious lesson', 'root_cause' => 'Fictitious cause',
        ]);
        $this->incident(['status' => CommonITILObject::CLOSED]);
        // Ni l'exercice, ni la corbeille, ni une autre entité, ni un incident plus ancien.
        $this->incident(['is_exercise' => 1]);
        $this->incident(['is_deleted' => 1]);
        $this->incident(['entities_id' => $this->other]);
        $this->incident(['date' => date('Y-m-d H:i:s', (int) strtotime('-200 days'))]);
        $this->assertTrue((bool) $DB->insert(SecurityIncidentAction::getTable(), [
            'plugin_grcmanager_securityincidents_id' => $closed,
        ]));

        $rows = $this->indicators();
        $this->assertSame(Iso27035IncidentEvidence::INDICATORS, array_keys($rows));
        $this->assertSame('2', $rows['reporting']['lines'][0]['value']);
        $this->assertSame('50 % (1 / 2)', $rows['qualification']['lines'][0]['value']);
        $this->assertSame('danger', $rows['qualification']['lines'][0]['level']);
        $this->assertStringContainsString('2', $rows['qualification']['lines'][1]['value']);
        $this->assertSame('0 % (0 / 2)', $rows['response']['lines'][0]['value']);
        $this->assertSame('50 % (1 / 2)', $rows['action_log']['lines'][0]['value']);
        $this->assertSame('50 % (1 / 2)', $rows['lessons']['lines'][0]['value']);
        $this->assertSame('50 % (1 / 2)', $rows['lessons']['lines'][1]['value']);
        $this->assertSame('0 / 2', $rows['improvements']['lines'][0]['value']);
        $this->assertNotSame('', $rows['notifications']['note']);
        $this->assertSame('0', $rows['exercises']['lines'][0]['value']);
        $this->assertStringContainsString('-3MONTH', urldecode($rows['reporting']['url']));
        $this->assertSame('3', $this->indicators(12)['reporting']['lines'][0]['value']);
        $this->assertContains(Iso27035Catalog::reference('1-5.6'), $rows['lessons']['references']);

        Iso27035Requirement::setCategory($this->head, 'followed');
        $this->indicators();
        $this->assertSame(
            ['not_started'],
            array_values(array_unique(array_column(
                Iso27035Requirement::registerRows($this->head),
                'implementation_status'
            ))),
            'Les indicateurs ne changent aucun état.'
        );
    }

    public function testIndicatorsNeedTheRightToReadAllIncidents(): void
    {
        $this->incident([]);
        $saved = $_SESSION['glpiactiveprofile'];
        try {
            $right = PluginGrcmanagerSecurityIncident::RIGHTNAME;
            $_SESSION['glpiactiveprofile'][$right] = PluginGrcmanagerSecurityIncident::READMY;
            $rows = $this->indicators();
            foreach (array_diff(Iso27035IncidentEvidence::INDICATORS, ['playbooks', 'contacts']) as $key) {
                $this->assertFalse($rows[$key]['allowed'], $key);
                $this->assertSame([], $rows[$key]['lines'], $key);
                $this->assertSame('', $rows[$key]['url'], $key);
            }
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
    }

    public function testPagesAndExportsAreRenderedAndEscaped(): void
    {
        $canary = '<b>27035</b>';
        Iso27035Requirement::setCategory($this->head, 'followed');
        $id = (int) $this->point($this->head, '1-5.4')->getID();
        $this->assertTrue((new Iso27035Requirement())->update([
            'id' => $id, 'applicability' => 'partial', 'justification' => $canary,
        ]));

        $twig = TemplateRenderer::getInstance();
        $page = [
            'registers' => Iso27035Requirement::availableRegisters(), 'entity_id' => $this->head,
            'dashboard' => Iso27035Requirement::dashboard($this->head),
            'indicators' => Iso27035IncidentEvidence::compute(3), 'period' => 3, 'periods' => [1, 3, 12],
            'register_url' => '/r', 'export_url' => '/e', 'config_url' => '/c', 'can_configure' => true,
            'assessment_url' => '/a', 'sources' => Iso27035Catalog::SOURCE_URLS,
        ];
        $html = $twig->render('@grcmanager/iso27035_register.html.twig', $page);
        foreach (Iso27035Catalog::codes() as $code) {
            $this->assertStringContainsString(Iso27035Catalog::reference($code), $html);
        }
        foreach (Iso27035IncidentEvidence::INDICATORS as $key) {
            $this->assertStringContainsString('grc-iso27035-' . $key, $html);
        }
        $html = $twig->render('@grcmanager/iso27035_register.html.twig', ['dashboard' => null] + $page);
        $this->assertStringNotContainsString('<form', $html, 'Aucun registre : explication seulement.');

        $html = $twig->render('@grcmanager/referentiels_iso27035_card.html.twig', [
            'card' => Iso27035Requirement::referentialCard(),
        ]);
        $this->assertStringContainsString('27035-2, 12.7', $html);
        $html = $twig->render(
            Iso27035Block::template(),
            Iso27035Block::data() + ['csrf_token' => 'x', 'can_edit_config' => true]
        );
        $this->assertStringContainsString('name="iso27035_followed[' . $this->head . ']"', $html);
        $html = $twig->render(Iso27035Feature::controlEvidenceTemplate(), [
            'evidence' => Iso27035Feature::controlEvidence('A.5.25'),
        ]);
        $this->assertStringContainsString('27035-1, 5.4', $html);

        ob_start();
        (new Iso27035Requirement())->showForm($id);
        $form = (string) ob_get_clean();
        $this->assertStringContainsString('27035-1, 5.4', $form);
        foreach ([$form, Iso27035Requirement::reportHtml($this->head)] as $html) {
            $this->assertStringNotContainsString($canary, $html);
            $this->assertStringContainsString(htmlescape($canary), $html);
        }

        $csv = Iso27035Requirement::csvRows($this->head);
        $this->assertCount(self::POINTS + 1, $csv);
        $this->assertSame([13], array_values(array_unique(array_map('count', $csv))));
        $this->assertSame('27035-1, 5.2', $csv[1][0]);
        $this->assertSame('A.5.24', $csv[1][9]);
    }
}
