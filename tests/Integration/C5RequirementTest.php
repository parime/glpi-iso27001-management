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
use GlpiPlugin\Grcmanager\C5Requirement;
use GlpiPlugin\Grcmanager\Config\Block\C5Block;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\C5Feature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1872 : registre BSI C5 par entité GLPI. Données fictives ; assertions sur les codes et les
 * compteurs, jamais sur des libellés traduits.
 */
final class C5RequirementTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<string> */
    private array $savedFrameworks = [];

    private int $head = 0;

    private int $site = 0;

    private int $other = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $keys = ['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities'];
        foreach ($keys as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_merge($this->savedFrameworks, [FrameworkSelection::BSI_C5]));

        // Rôles de l'instance écartées (annulé avec la transaction) : registres de ce test seulement.
        global $DB;
        $DB->delete(C5Requirement::ENTITIES_TABLE, ['id' => ['>', 0]]);

        $_SESSION['glpiactive_entity'] = 0;
        $this->head = $this->createTestEntity(0, 'PHPUnit C5 head');
        $this->site = $this->createTestEntity($this->head, 'PHPUnit C5 site');
        // Sous-entité : ses ancêtres comprennent la filiale (droits sur les fiches récursives).
        $DB->update(
            'glpi_entities',
            ['level' => 2, 'ancestors_cache' => json_encode([0 => 0, $this->head => $this->head])],
            ['id' => $this->site]
        );
        $this->other = $this->createTestEntity(0, 'PHPUnit C5 other');
        EntityPerimeter::reset();
        C5Requirement::resetCategories();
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
        C5Requirement::resetCategories();

        parent::tearDown();
    }

    /**
     * @param list<int> $parents entités parentes (vue d'une sous-entité)
     */
    private function limitTo(int $entityId, array $parents = [0]): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = (string) $entityId;
        $_SESSION['glpiparententities'] = $entityId === 0 ? [] : $parents;
        EntityPerimeter::reset();
    }

    private function requirementId(int $entityId, string $code): int
    {
        $requirement = new C5Requirement();
        $this->assertTrue($requirement->getFromDBByCrit(['entities_id' => $entityId, 'code' => $code]));

        return (int) $requirement->getID();
    }

    public function testDisabledByDefaultAndHiddenEverywhereWhenDisabled(): void
    {
        $this->assertContains(FrameworkSelection::BSI_C5, FrameworkSelection::OPTIONAL);
        C5Requirement::setCategory($this->head, 'provider');
        $id = $this->requirementId($this->head, 'CRY-05');
        $this->limitTo($this->head);
        $this->assertTrue((new C5Requirement())->can($id, READ));
        $this->assertNotFalse(C5Requirement::getMenuContent());
        $this->assertNotSame([], C5Feature::dashboardCards());
        $this->assertNotNull(C5Requirement::evidence('A.8.24'));

        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::storedEnabled(), [FrameworkSelection::BSI_C5])));
        $this->assertFalse(C5Requirement::canView());
        $this->assertFalse(C5Requirement::canUpdate());
        $this->assertFalse((new C5Requirement())->can($id, READ));
        $this->assertFalse(C5Requirement::getMenuContent());
        $this->assertSame([], C5Feature::dashboardCards());
        $this->assertSame(0, C5Requirement::dashboardCard()['number']);
        $this->assertNull(C5Requirement::evidence('A.8.24'));
        $this->assertFalse(C5Block::data()['c5_enabled']);
        $this->assertArrayNotHasKey(
            FrameworkSelection::FRAMEWORKS[FrameworkSelection::BSI_C5],
            FrameworkAssessment::assessAll([])
        );
    }

    public function testRoleChoosesTheCriteriaAndKeepsEntries(): void
    {
        $this->assertSame(307, C5Requirement::setCategory($this->head, 'provider'));
        $this->assertCount(168, C5Requirement::registerRows($this->head));
        $id = $this->requirementId($this->head, 'AM-01');
        $this->assertTrue((new C5Requirement())->update(['id' => $id, 'implementation_status' => 'implemented']));

        $this->assertSame(0, C5Requirement::setCategory($this->head, 'provider_plus'));
        $this->assertCount(247, C5Requirement::registerRows($this->head));
        $this->assertSame(0, C5Requirement::setCategory($this->head, 'customer'));
        $this->assertCount(60, C5Requirement::registerRows($this->head));
        $this->assertSame(0, C5Requirement::setCategory($this->head, 'bogus'));
        $this->assertSame([], C5Requirement::registerRows($this->head));

        C5Requirement::setCategory($this->head, 'provider');
        $requirement = new C5Requirement();
        $this->assertTrue($requirement->getFromDB($id));
        $this->assertSame('implemented', $requirement->fields['implementation_status']);
    }

    public function testSubEntityFollowsItsParentAndOtherEntitiesCannotRead(): void
    {
        C5Requirement::setCategory($this->head, 'provider');
        $id = $this->requirementId($this->head, 'AM-01');

        $this->limitTo($this->site, [0, $this->head]);
        $this->assertSame($this->head, C5Requirement::registerEntity());
        $this->assertTrue((new C5Requirement())->can($id, READ), 'Récursif.');

        $this->limitTo($this->other);
        $this->assertFalse((new C5Requirement())->can($id, READ));
        $this->assertSame([], C5Requirement::availableRegisters());
        $this->assertNull(C5Requirement::selectedRegister(C5Requirement::availableRegisters(), $this->head));
        $this->assertSame(0, C5Requirement::saveStatuses([$id => 'verified']), 'Autre entité : rien.');
        $requirement = new C5Requirement();
        $requirement->getFromDB($id);
        $this->assertSame('not_started', $requirement->fields['implementation_status']);
    }

    public function testInputIsValidatedAndIdentityIsFixed(): void
    {
        C5Requirement::setCategory($this->head, 'provider');
        $id = $this->requirementId($this->head, 'OPS-32');
        $requirement = new C5Requirement();

        $this->assertFalse($requirement->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($requirement->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Fictitious reason.',
            'code' => 'AM-01', 'entities_id' => $this->other, 'due_date' => '',
        ]));
        $requirement->getFromDB($id);
        $this->assertSame('OPS-32', $requirement->fields['code']);
        $this->assertSame($this->head, (int) $requirement->fields['entities_id']);
        $this->assertFalse((new C5Requirement())->add(['entities_id' => $this->head, 'code' => 'XX-99']));
        $this->assertFalse(C5Requirement::canCreate());
        $this->assertFalse(C5Requirement::canPurge());
    }

    public function testStatusesSavedFromTheTable(): void
    {
        C5Requirement::setCategory($this->head, 'provider');
        $first = $this->requirementId($this->head, 'OIS-01');
        $second = $this->requirementId($this->head, 'OIS-02');
        // Inchangé, inconnu, tableau forgé et fiche absente : ignorés.
        $this->assertSame(1, C5Requirement::saveStatuses([
            $first => 'in_progress', $second => 'not_started', 0 => 'verified',
        ]));
        $this->assertSame(0, C5Requirement::saveStatuses([$first => 'bogus', $second => ['verified']]));
        $requirement = new C5Requirement();
        $requirement->getFromDB($first);
        $this->assertSame('in_progress', $requirement->fields['implementation_status']);
        // Ligne non touchée d'une page ouverte avant la saisie d'une autre personne : rien n'est écrasé.
        $this->assertSame(0, C5Requirement::saveStatuses([$first => 'not_started'], [$first => 'not_started']));
    }

    public function testDashboardAndExportsUseTheRegister(): void
    {
        C5Requirement::setCategory($this->head, 'provider_plus');
        $id = $this->requirementId($this->head, 'OIS-01');
        (new C5Requirement())->update(['id' => $id, 'implementation_status' => 'verified']);

        $dashboard = C5Requirement::dashboard($this->head);
        $this->assertSame(247, $dashboard['summary']['total']);
        $this->assertSame(['basic', 'additional'], array_column($dashboard['parts'], 'key'));
        $this->assertSame([1, 0], [
            $dashboard['parts'][0]['summary']['done'], $dashboard['parts'][1]['summary']['done'],
        ]);
        $this->assertCount(17, $dashboard['domains']);

        $csv = C5Requirement::csvRows($this->head);
        $this->assertCount(248, $csv);
        $this->assertSame('OIS-01', $csv[1][0]);
        $this->assertSame('OIS-01.01B, OIS-01.02B, OIS-01.03B', $csv[1][2]);
        $this->assertSame('OIS-01.01AS, OIS-01.01AC', $csv[2][2]);

        $html = C5Requirement::reportHtml($this->head);
        $this->assertStringContainsString('PSS-12', $html);
        $this->assertStringContainsString('licenses/by-nd/4.0', $html);

        ob_start();
        $shown = (new C5Requirement())->showForm($id);
        $form = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('OIS-01.03B', $form);
    }

    public function testFrameworkAssessmentUsesTheAccessibleRegister(): void
    {
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::BSI_C5];
        C5Requirement::setCategory($this->head, 'customer');
        $id = $this->requirementId($this->head, 'BCM-02-CUST');
        $this->assertTrue((new C5Requirement())->update(['id' => $id, 'implementation_status' => 'implemented']));

        $this->limitTo($this->site, [0, $this->head]);
        $assessments = FrameworkAssessment::assessAll([]);
        $this->assertArrayHasKey($label, $assessments);
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $assessments[$label]['basis']);
        $this->assertSame(60, $assessments[$label]['applicable']);
        $this->assertSame(1, $assessments[$label]['done']);
        $this->assertSame(0, $assessments[$label]['compliant'], 'Mise en œuvre sans preuve : écart.');
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::BSI_C5);
        $this->assertNotNull($detail);
        $this->assertStringContainsString('c5requirement.php', (string) $detail['manage_url']);

        $this->limitTo($this->other);
        $this->assertArrayNotHasKey($label, FrameworkAssessment::assessAll([]), 'Registre d\'une autre entité.');
    }

    public function testPagesAreRendered(): void
    {
        $canary = '<b>c5</b>';
        C5Requirement::setCategory($this->head, 'provider_plus');
        $id = $this->requirementId($this->head, 'CRY-05');
        $this->assertTrue((new C5Requirement())->update([
            'id' => $id, 'applicability' => 'partial', 'justification' => $canary,
        ]));
        $this->limitTo($this->head);
        $twig = TemplateRenderer::getInstance();
        $page = [
            'registers' => C5Requirement::availableRegisters(), 'entity_id' => $this->head,
            'dashboard' => C5Requirement::dashboard($this->head), 'roles' => C5Requirement::roleLabels(),
            'statuses' => Control::getImplementationStatuses(), 'register_url' => '/r', 'form_url' => '/f',
            'export_url' => '/e', 'config_url' => '/c', 'can_configure' => true, 'assessment_url' => '/a',
            'csrf_token' => 'x',
        ] + C5Requirement::sources();

        $html = $twig->render('@grcmanager/c5_register.html.twig', $page);
        $this->assertSame(247, substr_count($html, 'name="statuses['));
        $this->assertSame(247, substr_count($html, 'name="before['));
        $this->assertStringNotContainsString($canary, $html);
        $this->assertStringContainsString(htmlescape($canary), $html);
        $readOnly = ['dashboard' => ['can_edit' => false] + $page['dashboard']] + $page;
        $html = $twig->render('@grcmanager/c5_register.html.twig', $readOnly);
        $this->assertStringNotContainsString('save_statuses', $html);
        $html = $twig->render('@grcmanager/c5_register.html.twig', ['dashboard' => null] + $page);
        $this->assertStringNotContainsString('<form', $html, 'Aucun registre : explication seulement.');

        $html = $twig->render('@grcmanager/referentiels_c5_card.html.twig', ['c5' => C5Requirement::referentialCard()]);
        $this->assertStringContainsString('PSS-12', $html);
        $html = $twig->render(C5Block::template(), C5Block::data() + ['csrf_token' => 'x', 'can_edit_config' => true]);
        $this->assertStringContainsString('name="c5_role[' . $this->head . ']"', $html);
        $html = $twig->render('@grcmanager/_c5_evidence.html.twig', ['evidence' => C5Requirement::evidence('A.8.24')]);
        $this->assertStringContainsString('CRY-05', $html);
    }
}
