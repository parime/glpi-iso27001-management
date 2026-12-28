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
use GlpiPlugin\Grcmanager\CareModules;
use GlpiPlugin\Grcmanager\CareObjective;
use GlpiPlugin\Grcmanager\Config\Block\CareBlock;
use GlpiPlugin\Grcmanager\Config\Block\FrameworksSectorBlock;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\CareFeature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1883 : registre CaRE par entité GLPI. Données fictives ; assertions sur les codes et les
 * compteurs, jamais sur des libellés traduits.
 */
final class CareObjectiveTest extends GrcmanagerIntegrationTestCase
{
    private const SESSION_KEYS = [
        'glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities',
    ];

    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<string> */
    private array $frameworks = [];

    private int $group = 0;

    private int $site = 0;

    private int $other = 0;

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;

        $this->session = array_intersect_key($_SESSION, array_flip(self::SESSION_KEYS));
        $this->frameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save([...$this->frameworks, FrameworkSelection::CARE]);
        // Réglages de l'instance écartés (annulé avec la transaction) : registres de ce test seulement.
        $DB->delete(CareObjective::ENTITIES_TABLE, ['id' => ['>', 0]]);

        $_SESSION['glpiactive_entity'] = 0;
        $this->group = $this->createTestEntity(0, 'PHPUnit CaRE group');
        $this->site = $this->createTestEntity($this->group, 'PHPUnit CaRE site');
        // Ancêtres de la sous-entité (droits sur les fiches récursives).
        $ancestors = json_encode([0 => 0, $this->group => $this->group]);
        $DB->update('glpi_entities', ['level' => 2, 'ancestors_cache' => $ancestors], ['id' => $this->site]);
        $this->other = $this->createTestEntity(0, 'PHPUnit CaRE other');
        $this->resetCaches();
    }

    protected function tearDown(): void
    {
        foreach (self::SESSION_KEYS as $key) {
            unset($_SESSION[$key]);
        }
        $_SESSION = $this->session + $_SESSION;
        FrameworkConfig::save($this->frameworks);
        $this->resetCaches();
        parent::tearDown();
    }

    private function resetCaches(): void
    {
        EntityPerimeter::reset();
        CareObjective::resetCategories();
    }

    /** @param list<int> $parents entités parentes */
    private function workIn(int $entityId, array $parents = [0]): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = (string) $entityId;
        $_SESSION['glpiparententities'] = $parents;
        EntityPerimeter::reset();
    }

    private function objective(int $entityId, string $code): CareObjective
    {
        $objective = new CareObjective();
        $this->assertTrue($objective->getFromDBByCrit(['entities_id' => $entityId, 'code' => $code]), $code);

        return $objective;
    }

    /** @param array<string, mixed> $input */
    private function save(string $code, array $input): bool
    {
        $id = $this->objective($this->group, $code)->getID();

        return (new CareObjective())->update(['id' => $id] + $input);
    }

    public function testDisabledByDefaultAndHiddenEverywhereWhenDisabled(): void
    {
        $this->assertContains(FrameworkSelection::CARE, FrameworkSelection::OPTIONAL);
        $this->assertContains(FrameworkSelection::CARE, FrameworksSectorBlock::members());
        CareObjective::setCategory($this->group, 'ght+1+2');
        $id = $this->objective($this->group, 'D2.O4')->getID();
        $this->workIn($this->group);
        $this->assertTrue((new CareObjective())->can($id, READ));
        $this->assertNotFalse(CareObjective::getMenuContent());
        $this->assertNotSame([], CareFeature::dashboardCards());
        $this->assertNotNull(CareObjective::evidence('A.8.13'));

        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::storedEnabled(), [FrameworkSelection::CARE])));
        $this->assertFalse(CareObjective::canView());
        $this->assertFalse(CareObjective::canUpdate());
        $this->assertFalse((new CareObjective())->can($id, READ));
        $this->assertFalse(CareObjective::getMenuContent());
        $this->assertSame([], CareFeature::dashboardCards());
        $this->assertSame(0, CareObjective::dashboardCard()['number']);
        $this->assertNull(CareObjective::evidence('A.8.13'));
        $this->assertSame([], CareBlock::data()['care_entities']);
        $this->assertArrayNotHasKey(
            FrameworkSelection::FRAMEWORKS[FrameworkSelection::CARE],
            FrameworkAssessment::assessAll([])
        );
    }

    public function testDomainsChooseTheObjectivesAndKeepEntries(): void
    {
        $this->assertSame(23, CareObjective::setCategory($this->group, 'ght+1'));
        $this->assertCount(10, CareObjective::registerRows($this->group));
        $this->assertTrue($this->save('D1.O3', ['implementation_status' => 'implemented', 'achieved' => '100']));

        // Domaine 1 bis : mêmes fiches, rien n'est recréé ni perdu.
        $this->assertSame(0, CareObjective::setCategory($this->group, 'private+1b+2'));
        $dashboard = CareObjective::dashboard($this->group);
        $this->assertSame(['1b', '2'], array_column($dashboard['domains'], 'key'));
        $this->assertSame(21, $dashboard['summary']['total']);
        $this->assertSame(1, $dashboard['domains'][0]['summary']['done']);

        $this->assertSame(0, CareObjective::setCategory($this->group, 'bogus'));
        $this->assertSame([], CareObjective::registerRows($this->group));
        $this->assertSame(23, countElementsInTable(CareObjective::getTable(), ['entities_id' => $this->group]));
    }

    public function testValuesAreCheckedAndComparedToTheTarget(): void
    {
        CareObjective::setCategory($this->group, 'ght+1+2');
        $this->assertTrue($this->save('D1.O1.B', [
            'implementation_status' => 'implemented', 'achieved' => '1,5', 'measured_on' => '2026-01-15',
        ]));
        $fields = $this->objective($this->group, 'D1.O1.B')->fields;
        $this->assertEqualsWithDelta(1.5, (float) $fields['achieved'], 0.001);
        $this->assertSame('2026-01-15', $fields['measured_on']);
        $this->assertSame('implemented', $fields['implementation_status']);
        $summary = CareObjective::dashboard($this->group)['summary'];
        $this->assertSame([0, 1], [$summary['done'], $summary['missed']], 'Sous la cible : pas compté.');

        $this->assertFalse($this->save('D1.O1.B', ['achieved' => 'deux']));
        $this->assertFalse($this->save('D1.O1.B', ['achieved' => '-1']));
        $this->assertFalse($this->save('D1.O1.B', ['measured_on' => date('Y-m-d', strtotime('+2 days'))]));
        $this->assertTrue($this->save('D1.O1.B', ['achieved' => '', 'measured_on' => '']));
        $fields = $this->objective($this->group, 'D1.O1.B')->fields;
        $this->assertNull($fields['achieved'], 'Vide : aucune valeur, pas zéro.');
        $this->assertNull($fields['measured_on']);

        // Zéro vulnérabilité est une valeur ; un objectif sans mesure n'en garde pas.
        $this->assertTrue($this->save('D1.O2.B', ['achieved' => '0', 'implementation_status' => 'verified']));
        $this->assertNotNull($this->objective($this->group, 'D1.O2.B')->fields['achieved']);
        $this->assertTrue($this->save('D2.P2', ['achieved' => '12']));
        $this->assertNull($this->objective($this->group, 'D2.P2')->fields['achieved']);
    }

    public function testInputIsValidatedAndIdentityIsFixed(): void
    {
        CareObjective::setCategory($this->group, 'ght+1');
        $this->assertFalse($this->save('D1.O6.A', ['applicability' => 'no', 'justification' => '']));
        $this->assertTrue($this->save('D1.O6.A', [
            'applicability' => 'no', 'justification' => 'Fictitious reason.',
            'code' => 'D1.P1', 'entities_id' => $this->other, 'due_date' => '',
        ]));
        $this->assertSame('no', $this->objective($this->group, 'D1.O6.A')->fields['applicability']);
        $this->assertFalse((new CareObjective())->add(['entities_id' => $this->group, 'code' => 'D3.O1']));
        $this->assertFalse(CareObjective::canCreate());
        $this->assertFalse(CareObjective::canPurge());
    }

    public function testSubEntityReadsItsParentAndOtherEntitiesCannot(): void
    {
        CareObjective::setCategory($this->group, 'ght+2');
        $id = $this->objective($this->group, 'D2.P1')->getID();

        $this->workIn($this->site, [0, $this->group]);
        $this->assertSame($this->group, CareObjective::registerEntity());
        $this->assertTrue((new CareObjective())->can($id, READ), 'Récursif.');

        $this->workIn($this->other);
        $this->assertFalse((new CareObjective())->can($id, READ));
        $this->assertNull(CareObjective::selectedRegister(CareObjective::availableRegisters(), $this->group));
        $this->assertSame(0, CareObjective::saveStatuses([$id => 'verified'], [$id => 'not_started']));
        $this->assertSame('not_started', $this->objective($this->group, 'D2.P1')->fields['implementation_status']);
    }

    public function testTableSavesOnlyWhatTheUserChanged(): void
    {
        CareObjective::setCategory($this->group, 'ght+1');
        $first = $this->objective($this->group, 'D1.O3')->getID();
        $second = $this->objective($this->group, 'D1.O4')->getID();
        $before = [$first => 'not_started', $second => 'not_started'];
        $this->assertSame(1, CareObjective::saveStatuses(
            [$first => 'in_progress', $second => 'not_started', 0 => 'verified'],
            $before + [0 => 'not_started']
        ));
        $this->assertSame('in_progress', $this->objective($this->group, 'D1.O3')->fields['implementation_status']);

        // Page ouverte avant la saisie d'un collègue, valeur forgée, ligne sans état d'origine.
        $this->assertSame(0, CareObjective::saveStatuses([$first => 'not_started'], $before));
        $this->assertSame(0, CareObjective::saveStatuses([$first => 'bogus', $second => ['verified']], $before));
        $this->assertSame(0, CareObjective::saveStatuses([$second => 'verified'], []));
    }

    public function testExportsUseTheRegister(): void
    {
        CareObjective::setCategory($this->group, 'public+2');
        $this->assertTrue($this->save('D2.O4', ['comment' => 'Fictitious note.', 'achieved' => '2']));
        $csv = CareObjective::csvRows($this->group);
        $this->assertCount(14, $csv);
        $line = $csv[array_search('D2.O4', array_column($csv, 0), true)];
        $this->assertSame(count($csv[0]), count($line));
        $this->assertContains('Fictitious note.', $line);
        $this->assertStringContainsString('A.8.13', $line[12]);

        $html = CareObjective::reportHtml($this->group);
        $this->assertStringContainsString('D2.O3.D', $html);
        $this->assertStringContainsString('Fictitious note.', $html);
        $this->assertStringNotContainsString('D1.O3', $html);
    }

    public function testFrameworkAssessmentUsesTheAccessibleRegister(): void
    {
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::CARE];
        CareObjective::setCategory($this->group, 'public+1b');
        $this->assertTrue($this->save('D1.O4', ['implementation_status' => 'implemented', 'achieved' => '100']));
        // Sous la cible : écart, compté comme en cours.
        $this->assertTrue($this->save('D1.O3', ['implementation_status' => 'implemented', 'achieved' => '50']));

        $this->workIn($this->site, [0, $this->group]);
        $assessments = FrameworkAssessment::assessAll([]);
        $this->assertArrayHasKey($label, $assessments);
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $assessments[$label]['basis']);
        $this->assertSame(8, $assessments[$label]['applicable']);
        $this->assertSame(1, $assessments[$label]['done']);
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::CARE);
        $this->assertNotNull($detail);
        $this->assertStringContainsString('careobjective.php', (string) $detail['manage_url']);

        $this->workIn($this->other);
        $this->assertArrayNotHasKey($label, FrameworkAssessment::assessAll([]), 'Registre d\'une autre entité.');
    }

    public function testPagesAreRendered(): void
    {
        $canary = '<b>care</b>';
        CareObjective::setCategory($this->group, 'ght+1b+2');
        $this->assertTrue($this->save('D2.O4', [
            'applicability' => 'partial', 'justification' => $canary, 'comment' => $canary, 'achieved' => '0',
        ]));
        $this->workIn($this->group);
        $twig = TemplateRenderer::getInstance();
        $page = [
            'registers' => CareObjective::availableRegisters(), 'entity_id' => $this->group,
            'dashboard' => CareObjective::dashboard($this->group), 'csrf_token' => 'x',
            'statuses' => Control::getImplementationStatuses(), 'register_url' => '/r', 'form_url' => '/f',
            'export_url' => '/e', 'assessment_url' => '/a',
        ] + CareObjective::pageContext();
        $html = $twig->render('@grcmanager/care_register.html.twig', $page);
        $this->assertSame(23, substr_count($html, 'name="statuses['));
        $this->assertSame(23, substr_count($html, 'name="before['));
        $this->assertStringContainsString('JORFTEXT000053417291', $html);
        $this->assertStringNotContainsString($canary, $html);
        $this->assertStringContainsString(htmlescape($canary), $html);
        $readOnly = ['dashboard' => ['can_edit' => false] + $page['dashboard']] + $page;
        $html = $twig->render('@grcmanager/care_register.html.twig', $readOnly);
        $this->assertStringNotContainsString('save_objectives', $html);
        $html = $twig->render('@grcmanager/care_register.html.twig', ['dashboard' => null] + $page);
        $this->assertStringNotContainsString('<form', $html, 'Aucun registre : explication seulement.');

        ob_start();
        $shown = (new CareObjective())->showForm($this->objective($this->group, 'D2.O4')->getID());
        $form = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('name="achieved"', $form);
        $this->assertStringNotContainsString($canary, $form);

        $evidence = CareObjective::evidence('A.8.13');
        $this->assertNotNull($evidence);
        $html = $twig->render(CareFeature::controlEvidenceTemplate(), ['evidence' => $evidence]);
        $this->assertStringContainsString('D2.O4', $html);
        $card = ['care' => CareObjective::referentialCard()];
        $html = $twig->render('@grcmanager/referentiels_care_card.html.twig', $card);
        $this->assertSame(33, substr_count($html, '<code>'), 'Domaines 1 et 1 bis : mêmes dix objectifs.');

        $data = CareBlock::data();
        $this->assertSame([$this->group], array_column($data['care_entities'], 'id'));
        $html = $twig->render(CareBlock::template(), $data + ['csrf_token' => 'x', 'can_edit_config' => true]);
        $this->assertStringContainsString('name="care[' . $this->group . '][domain1]"', $html);
        $this->assertMatchesRegularExpression('/value="1b"\s+selected/', $html);
        $html = $twig->render(CareBlock::template(), $data + ['csrf_token' => 'x', 'can_edit_config' => false]);
        $this->assertStringNotContainsString('update_care_entities', $html);
    }

    public function testModulesAreLinkedWithoutChangingAnything(): void
    {
        $modules = CareModules::available();
        foreach ($modules as $module) {
            $this->assertNotSame('', $module['label']);
            $this->assertStringContainsString('/front/', $module['url']);
        }
        $this->assertArrayHasKey('exercises', $modules);
        $this->assertArrayHasKey('backups', $modules);
    }
}
