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
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\Config\Block\FrameworksNationalBlock;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\Ii901Feature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Ii901Requirement;
use GlpiPlugin\Grcmanager\Install\Ii901Tables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Ii901\Ii901Rules;

/**
 * Issue #1882 : registre II 901 par système homologué. Données fictives ; assertions sur les codes et les
 * compteurs, jamais sur des libellés traduits.
 */
final class Ii901RequirementTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<string> */
    private array $savedFrameworks = [];

    private int $entity = 0;

    private int $other = 0;

    private Accreditation $dossier;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (
            ['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities'] as $key
        ) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_merge($this->savedFrameworks, [FrameworkSelection::II901]));

        // Systèmes de l'instance écartés (annulé avec la transaction) : ceux de ce test seulement.
        global $DB;
        $DB->delete(Ii901Tables::SYSTEMS, ['id' => ['>', 0]]);

        $this->entity = $this->createTestEntity(0, 'PHPUnit II901 A');
        $this->other = $this->createTestEntity(0, 'PHPUnit II901 B');
        $this->limitTo($this->entity);
        $id = (int) (new Accreditation())->add(['name' => 'PHPUNIT-II901', 'entities_id' => $this->entity]);
        $this->dossier = new Accreditation();
        $this->assertTrue($this->dossier->getFromDB($id));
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
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        FrameworkConfig::save($this->savedFrameworks);
        EntityPerimeter::reset();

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

    private function follow(string $profile = Ii901Rules::PROFILE_RESTRICTED): int
    {
        return Ii901Requirement::setProfile($this->dossier, $profile);
    }

    private function rule(string $code): Ii901Requirement
    {
        $rule = new Ii901Requirement();
        $this->assertTrue($rule->getFromDBByCrit([
            Ii901Requirement::SYSTEM_FIELD => $this->dossier->getID(), 'code' => $code,
        ]));

        return $rule;
    }

    /** @return array<string, mixed> */
    private function dashboard(): array
    {
        return Ii901Requirement::dashboard(Ii901Requirement::systems()[(int) $this->dossier->getID()]);
    }

    public function testDisabledByDefaultAndRefusedEverywhereWhenDisabled(): void
    {
        $this->assertContains(FrameworkSelection::II901, FrameworkSelection::OPTIONAL);
        $this->assertContains(FrameworkSelection::II901, FrameworksNationalBlock::members()[0]['children']);
        $this->follow();
        $id = (int) $this->rule('Art. 13')->getID();
        $this->assertTrue((new Ii901Requirement())->can($id, READ));
        $this->assertNotFalse(Ii901Requirement::getMenuContent());
        $this->assertNotSame([], Ii901Feature::dashboardCards());
        $this->assertNotNull(Ii901Requirement::evidence('A.8.24'));
        $this->assertTrue(Ii901Requirement::linkFor((int) $this->dossier->getID())['followed'] ?? false);

        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::storedEnabled(), [FrameworkSelection::II901])));
        $this->assertFalse(Ii901Requirement::canView());
        $this->assertFalse(Ii901Requirement::canUpdate());
        $this->assertFalse((new Ii901Requirement())->can($id, READ));
        $this->assertFalse(Ii901Requirement::getMenuContent());
        $this->assertSame([], Ii901Requirement::systems());
        $this->assertSame([], Ii901Feature::dashboardCards());
        $this->assertNull(Ii901Requirement::evidence('A.8.24'));
        $this->assertNull(Ii901Requirement::linkFor((int) $this->dossier->getID()));
        $this->assertSame(0, Ii901Requirement::saveStatuses([$id => 'verified'], [$id => 'not_started']));
        $this->assertArrayNotHasKey(
            FrameworkSelection::FRAMEWORKS[FrameworkSelection::II901],
            FrameworkAssessment::assessAll([])
        );
    }

    public function testProfileChoosesTheRulesAndKeepsEntries(): void
    {
        $this->assertArrayHasKey((int) $this->dossier->getID(), Ii901Requirement::candidates());
        $this->assertSame(196, $this->follow());
        $this->assertArrayNotHasKey((int) $this->dossier->getID(), Ii901Requirement::candidates());
        $this->assertSame(196, $this->dashboard()['summary']['total']);
        $this->assertTrue($this->rule('ORG-RSSI')->update([
            'id' => $this->rule('ORG-RSSI')->getID(), 'implementation_status' => 'verified',
        ]));
        $this->assertSame(1, $this->dashboard()['summary']['done']);

        $this->assertSame(0, $this->follow(Ii901Rules::PROFILE_STATE_RESTRICTED));
        $this->assertSame(6, $this->dashboard()['summary']['total']);
        $this->assertSame(0, $this->follow(''));
        $this->assertSame([], Ii901Requirement::systems());
        $this->assertSame(0, $this->follow());
        $this->assertSame(1, $this->dashboard()['summary']['done'], 'Saisie gardée.');
        $this->assertSame('draft', $this->dossier->fields['status'], 'Aucune homologation déduite.');
    }

    public function testOtherEntitiesCannotReadAndRulesFollowTheirDossier(): void
    {
        $this->follow();
        $id = (int) $this->rule('EXP-CONFIG')->getID();

        $this->limitTo($this->other);
        $this->assertFalse((new Ii901Requirement())->can($id, READ));
        $this->assertSame([], Ii901Requirement::systems());
        $this->assertNull(Ii901Requirement::selectedSystem([], $this->dossier->getID()));
        $this->assertSame(0, Ii901Requirement::saveStatuses([$id => 'verified'], [$id => 'not_started']));
        $this->assertSame('not_started', $this->rule('EXP-CONFIG')->fields['implementation_status']);

        $this->dossier->fields['entities_id'] = $this->other;
        Ii901Requirement::followDossier($this->dossier);
        $this->assertSame($this->other, (int) $this->rule('EXP-CONFIG')->fields['entities_id']);
        $this->assertTrue((new Ii901Requirement())->can($id, READ));
    }

    public function testPurgingTheDossierRemovesItsRules(): void
    {
        $this->follow();
        $criteria = [Ii901Requirement::SYSTEM_FIELD => (int) $this->dossier->getID()];
        $this->assertTrue((new Accreditation())->delete(['id' => $this->dossier->getID()], true));
        $this->assertSame(0, countElementsInTable(Ii901Tables::REQUIREMENTS, $criteria));
        $this->assertSame(0, countElementsInTable(Ii901Tables::SYSTEMS, $criteria));
    }

    public function testInputIsValidatedAndIdentityIsFixed(): void
    {
        $this->follow();
        $rule = $this->rule('INT-REX-HB');
        $id = (int) $rule->getID();
        $this->assertFalse($rule->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($this->rule('INT-REX-HB')->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Fictitious reason.', 'code' => 'Art. 5',
            'entities_id' => $this->other, Ii901Requirement::SYSTEM_FIELD => 0, 'due_date' => '',
        ]));
        $this->assertSame($id, (int) $this->rule('INT-REX-HB')->getID());
        $this->assertSame($this->entity, (int) $this->rule('INT-REX-HB')->fields['entities_id']);
        $this->assertFalse((new Ii901Requirement())->add([
            Ii901Requirement::SYSTEM_FIELD => $this->dossier->getID(), 'code' => 'ZZ-1',
        ]));
        $this->assertFalse(Ii901Requirement::canCreate());
        $this->assertFalse(Ii901Requirement::canPurge());

        // Valeur forgée, ligne sans état d'origine, page ouverte avant la saisie d'une autre personne.
        $first = (int) $this->rule('Art. 5')->getID();
        $this->assertSame(0, Ii901Requirement::saveStatuses([$first => 'bogus'], [$first => 'not_started']));
        $this->assertSame(0, Ii901Requirement::saveStatuses([$first => 'verified'], []));
        $this->assertSame(1, Ii901Requirement::saveStatuses([$first => 'verified'], [$first => 'not_started']));
        $this->assertSame(0, Ii901Requirement::saveStatuses([$first => 'not_started'], [$first => 'not_started']));
        $this->assertSame('verified', $this->rule('Art. 5')->fields['implementation_status']);
    }

    public function testAssessmentCountsEachRuleOfTheSystem(): void
    {
        $this->follow(Ii901Rules::PROFILE_SENSITIVE);
        $first = (int) $this->rule('Art. 5')->getID();
        Ii901Requirement::saveStatuses([$first => 'implemented'], [$first => 'not_started']);
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::II901];
        $assessments = FrameworkAssessment::assessAll([]);
        $this->assertArrayHasKey($label, $assessments);
        $this->assertSame(190, $assessments[$label]['applicable']);
        $this->assertSame(1, $assessments[$label]['done']);
        $this->assertSame(0, $assessments[$label]['compliant'], 'Mise en œuvre sans preuve : écart.');
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::II901);
        $this->assertStringContainsString('ii901requirement.php', (string) ($detail['manage_url'] ?? ''));
    }

    public function testPagesAreRenderedWithTheWarning(): void
    {
        $canary = '<b>ii901</b>';
        $this->follow();
        $rule = $this->rule('EXP-PROT-INF');
        $this->assertTrue($rule->update([
            'id' => $rule->getID(), 'applicability' => 'partial', 'justification' => $canary, 'comment' => $canary,
        ]));
        $twig = TemplateRenderer::getInstance();
        $systems = Ii901Requirement::systems();
        $dashboard = $this->dashboard();
        $page = [
            'systems' => $systems, 'candidates' => [7 => $canary], 'chosen' => 0,
            'system_id' => $this->dossier->getID(), 'dashboard' => $dashboard,
            'profiles' => Ii901Requirement::profileLabels(), 'statuses' => Control::getImplementationStatuses(),
            'can_update' => true, 'register_url' => '/r', 'form_url' => '/f', 'export_url' => '/e',
            'accreditation_url' => '/h', 'assessment_url' => '/a', 'csrf_token' => 'x',
        ] + Ii901Requirement::sources();
        $html = $twig->render('@grcmanager/ii901_register.html.twig', $page);
        $this->assertSame(196, substr_count($html, 'name="statuses['));
        $this->assertSame(2, substr_count($html, 'name="set_profile"'));

        $readOnly = ['can_update' => false, 'dashboard' => ['can_edit' => false] + $dashboard] + $page;
        $this->assertStringNotContainsString(
            '<form',
            $twig->render('@grcmanager/ii901_register.html.twig', $readOnly)
        );

        ob_start();
        $rule->showForm($rule->getID());
        $card = ['ii901' => Ii901Requirement::referentialCard()];
        $screens = [
            'registre'     => $html,
            'aucun'        => $twig->render('@grcmanager/ii901_register.html.twig', ['dashboard' => null] + $page),
            'fiche'        => (string) ob_get_clean(),
            'PDF'          => Ii901Requirement::reportHtml($dashboard),
            'referentiels' => $twig->render('@grcmanager/referentiels_ii901_card.html.twig', $card),
        ];
        foreach ($screens as $screen => $content) {
            $this->assertStringContainsString('data-ii901-warning', $content, $screen);
            $this->assertStringNotContainsString($canary, $content, $screen);
        }

        $evidence = $twig->render(
            Ii901Feature::controlEvidenceTemplate(),
            ['evidence' => Ii901Requirement::evidence('A.8.24')]
        );
        $this->assertStringContainsString('EXP-PROT-INF', $evidence);
        $csv = Ii901Requirement::csvRows($dashboard);
        $this->assertCount(197, $csv);
        $this->assertSame('Art. 5', $csv[1][1]);
        $this->assertSame([12], array_values(array_unique(array_map('count', $csv))));
    }
}
