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
use GlpiPlugin\Grcmanager\Config\Block\EnsBlock;
use GlpiPlugin\Grcmanager\Config\Block\FrameworksNationalBlock;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EnsRequirement;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\EnsFeature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1874 : registre ENS par entité GLPI. Données fictives ; assertions sur les codes et les
 * compteurs, jamais sur des libellés traduits.
 */
final class EnsRequirementTest extends GrcmanagerIntegrationTestCase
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
        FrameworkConfig::save(array_merge($this->savedFrameworks, [FrameworkSelection::ENS_ES]));

        // Catégorisations de l'instance écartées (annulé avec la transaction) : registres de ce test seulement.
        global $DB;
        $DB->delete(EnsRequirement::ENTITIES_TABLE, ['id' => ['>', 0]]);

        $_SESSION['glpiactive_entity'] = 0;
        $this->head = $this->createTestEntity(0, 'PHPUnit ENS head');
        $this->site = $this->createTestEntity($this->head, 'PHPUnit ENS site');
        // Sous-entité : ses ancêtres comprennent la filiale (droits sur les fiches récursives).
        $DB->update(
            'glpi_entities',
            ['level' => 2, 'ancestors_cache' => json_encode([0 => 0, $this->head => $this->head])],
            ['id' => $this->site]
        );
        $this->other = $this->createTestEntity(0, 'PHPUnit ENS other');
        EntityPerimeter::reset();
        EnsRequirement::resetCategories();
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
        EnsRequirement::resetCategories();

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
        $requirement = new EnsRequirement();
        $this->assertTrue($requirement->getFromDBByCrit(['entities_id' => $entityId, 'code' => $code]));

        return (int) $requirement->getID();
    }

    /** @param array<string, mixed> $input */
    private function update(int $id, array $input): bool
    {
        return (new EnsRequirement())->update(['id' => $id] + $input);
    }

    /** @return array<string, mixed> */
    private function fields(int $id): array
    {
        $requirement = new EnsRequirement();
        $this->assertTrue($requirement->getFromDB($id));

        return $requirement->fields;
    }

    public function testDisabledByDefaultAndHiddenEverywhereWhenDisabled(): void
    {
        $this->assertContains(FrameworkSelection::ENS_ES, FrameworkSelection::OPTIONAL);
        $this->assertContains(FrameworkSelection::ENS_ES, FrameworksNationalBlock::members());
        EnsRequirement::setCategory($this->head, 'MMMMM');
        $id = $this->requirementId($this->head, 'op.exp.10');
        $this->limitTo($this->head);
        $this->assertTrue((new EnsRequirement())->can($id, READ));
        $this->assertNotFalse(EnsRequirement::getMenuContent());
        $this->assertNotSame([], EnsFeature::dashboardCards());
        $this->assertNotNull(EnsRequirement::evidence('A.8.24'));

        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::storedEnabled(), [FrameworkSelection::ENS_ES])));
        $this->assertFalse(EnsRequirement::canView());
        $this->assertFalse(EnsRequirement::canUpdate());
        $this->assertFalse((new EnsRequirement())->can($id, READ));
        $this->assertFalse(EnsRequirement::getMenuContent());
        $this->assertSame([], EnsFeature::dashboardCards());
        $this->assertSame(0, EnsRequirement::dashboardCard()['number']);
        $this->assertNull(EnsRequirement::evidence('A.8.24'));
        $this->assertFalse(EnsBlock::data()['ens_enabled']);
        $this->assertSame([], EnsBlock::data()['ens_entities']);
        $this->assertArrayNotHasKey(
            FrameworkSelection::FRAMEWORKS[FrameworkSelection::ENS_ES],
            FrameworkAssessment::assessAll([])
        );
    }

    public function testLevelsChooseTheMeasuresAndKeepEntries(): void
    {
        $this->assertSame(73, EnsRequirement::setCategory($this->head, 'BBBBB'));
        $this->assertCount(52, EnsRequirement::registerRows($this->head));
        $id = $this->requirementId($this->head, 'op.pl.2');
        $this->assertTrue($this->update($id, ['implementation_status' => 'implemented']));
        $this->assertSame(1, EnsRequirement::dashboard($this->head)['summary']['done']);

        // Catégorie MEDIA : renfort R1 exigé, la mesure n'est plus comptée tant qu'il n'est pas coché.
        $this->assertSame(0, EnsRequirement::setCategory($this->head, 'MMMMM'));
        $dashboard = EnsRequirement::dashboard($this->head);
        $this->assertSame(68, $dashboard['summary']['total']);
        $this->assertSame(0, $dashboard['summary']['done']);
        $this->assertSame('implemented', $this->fields($id)['implementation_status'], 'Saisie gardée.');
        $this->assertTrue($this->update($id, ['reinforcements' => ['', 'R1', 'R77']]));
        $this->assertSame('R1', $this->fields($id)['reinforcements']);
        $this->assertSame(1, EnsRequirement::dashboard($this->head)['summary']['done']);

        $this->assertSame(0, EnsRequirement::setCategory($this->head, 'bogus'));
        $this->assertSame([], EnsRequirement::registerRows($this->head));
        $this->assertSame(73, countElementsInTable(EnsRequirement::getTable(), ['entities_id' => $this->head]));
    }

    public function testSubEntityFollowsItsParentAndOtherEntitiesCannotRead(): void
    {
        EnsRequirement::setCategory($this->head, 'MMMMM');
        $id = $this->requirementId($this->head, 'org.1');

        $this->limitTo($this->site, [0, $this->head]);
        $this->assertSame($this->head, EnsRequirement::registerEntity());
        $this->assertTrue((new EnsRequirement())->can($id, READ), 'Récursif.');

        $this->limitTo($this->other);
        $this->assertFalse((new EnsRequirement())->can($id, READ));
        $this->assertSame([], EnsRequirement::availableRegisters());
        $this->assertNull(EnsRequirement::selectedRegister(EnsRequirement::availableRegisters(), $this->head));
        $before = [$id => ['status' => 'not_started', 'reinforcements' => '']];
        $this->assertSame(0, EnsRequirement::saveTable([$id => 'verified'], [], $before), 'Autre entité : rien.');
        $this->assertSame('not_started', $this->fields($id)['implementation_status']);
    }

    public function testInputIsValidatedAndIdentityIsFixed(): void
    {
        EnsRequirement::setCategory($this->head, 'AAAAA');
        $id = $this->requirementId($this->head, 'mp.info.3');

        $this->assertFalse($this->update($id, ['applicability' => 'no', 'justification' => '']));
        $this->assertTrue($this->update($id, [
            'applicability' => 'no', 'justification' => 'Fictitious reason.',
            'code' => 'org.1', 'entities_id' => $this->other, 'due_date' => '',
        ]));
        $fields = $this->fields($id);
        $this->assertSame('mp.info.3', $fields['code']);
        $this->assertSame($this->head, (int) $fields['entities_id']);
        $this->assertFalse((new EnsRequirement())->add(['entities_id' => $this->head, 'code' => 'xx.99']));
        $this->assertFalse(EnsRequirement::canCreate());
        $this->assertFalse(EnsRequirement::canPurge());
    }

    public function testTableSavesStatusesAndReinforcements(): void
    {
        EnsRequirement::setCategory($this->head, 'MMMMM');
        $first = $this->requirementId($this->head, 'op.acc.6');
        $second = $this->requirementId($this->head, 'org.1');
        // R7 : renfort non exigé à ce niveau, coché sur la fiche, donc absent du tableau.
        $this->update($first, ['reinforcements' => ['R7']]);
        $before = [
            $first  => ['status' => 'not_started', 'reinforcements' => 'R7'],
            $second => ['status' => 'not_started', 'reinforcements' => ''],
        ];
        $this->assertSame(1, EnsRequirement::saveTable(
            [$first => 'in_progress', $second => 'not_started', 0 => 'verified'],
            [$first => ['R2', 'R5', 'R99']],
            $before
        ));
        $this->assertSame('in_progress', $this->fields($first)['implementation_status']);
        $this->assertSame('R2,R5,R7', $this->fields($first)['reinforcements']);

        // Valeurs forgées, ligne sans état d'origine, et page ouverte avant la saisie : rien ne change.
        $this->assertSame(0, EnsRequirement::saveTable([$first => 'bogus', $second => ['verified']], [
            $first => ['R2', 'R5'],
        ], [
            $first  => ['status' => 'in_progress', 'reinforcements' => 'R2,R5,R7'],
            $second => ['status' => 'not_started', 'reinforcements' => ''],
        ]));
        $this->assertSame(0, EnsRequirement::saveTable([$second => 'verified'], [], []));
        $this->assertSame(0, EnsRequirement::saveTable([$first => 'not_started'], [], $before));
        $this->assertSame('R2,R5,R7', $this->fields($first)['reinforcements']);
        // Tout décoché : les renforts du tableau partent, celui de la fiche reste.
        $this->assertSame(1, EnsRequirement::saveTable([$first => 'in_progress'], [], [
            $first => ['status' => 'in_progress', 'reinforcements' => 'R2,R5,R7'],
        ]));
        $this->assertSame('R7', $this->fields($first)['reinforcements']);
    }

    public function testDashboardAndExportsUseTheRegister(): void
    {
        // Disponibilité élevée, le reste bas : système de catégorie ALTA.
        EnsRequirement::setCategory($this->head, 'BBBBA');
        $id = $this->requirementId($this->head, 'mp.info.6');
        $this->update($id, ['implementation_status' => 'verified', 'compensation' => 'Fictitious replica.']);

        $dashboard = EnsRequirement::dashboard($this->head);
        $this->assertSame('A', $dashboard['profile']['key']);
        $this->assertSame(['org', 'op', 'mp'], array_column($dashboard['groups'], 'key'));
        $this->assertSame([0, 0, 1], array_map(
            static fn (array $group): int => $group['summary']['done'],
            $dashboard['groups']
        ));
        $notRequired = array_column($dashboard['not_required'], 'code');
        $this->assertContains('mp.info.2', $notRequired, 'Confidentialité basse.');
        $this->assertSame(73, $dashboard['summary']['total'] + count($notRequired));

        $csv = EnsRequirement::csvRows($this->head);
        $this->assertCount($dashboard['summary']['total'] + 1, $csv);
        $this->assertSame('org.1', $csv[1][0]);
        $line = $csv[array_search('mp.info.6', array_column($csv, 0), true)];
        $this->assertSame(['R1 + R2', '', ''], array_slice($line, 3, 3), 'Compensé : rien ne manque.');
        $this->assertSame('Fictitious replica.', $line[8]);

        $html = EnsRequirement::reportHtml($this->head);
        $this->assertStringContainsString('mp.s.4', $html);
        $this->assertStringContainsString('ALTA', $html);
        $this->assertStringContainsString('BOE-A-2022-7191', $html);

        ob_start();
        $shown = (new EnsRequirement())->showForm($id);
        $form = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('5.7.6', $form);
        $this->assertSame(3, substr_count($form, 'name="reinforcements[]"'), 'Champ vide, R1 et R2.');
    }

    public function testFrameworkAssessmentUsesTheAccessibleRegister(): void
    {
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::ENS_ES];
        EnsRequirement::setCategory($this->head, 'BBBBB');
        $this->assertTrue($this->update(
            $this->requirementId($this->head, 'org.1'),
            ['implementation_status' => 'implemented']
        ));
        // Renfort exigé absent (un parmi R1 à R4) : écart, compté comme en cours.
        $this->assertTrue($this->update(
            $this->requirementId($this->head, 'op.acc.5'),
            ['implementation_status' => 'implemented']
        ));

        $this->limitTo($this->site, [0, $this->head]);
        $assessments = FrameworkAssessment::assessAll([]);
        $this->assertArrayHasKey($label, $assessments);
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $assessments[$label]['basis']);
        $this->assertSame(52, $assessments[$label]['applicable']);
        $this->assertSame(1, $assessments[$label]['done']);
        $this->assertSame(0, $assessments[$label]['compliant'], 'Mise en œuvre sans preuve : écart.');
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::ENS_ES);
        $this->assertNotNull($detail);
        $this->assertStringContainsString('ensrequirement.php', (string) $detail['manage_url']);

        $this->limitTo($this->other);
        $this->assertArrayNotHasKey($label, FrameworkAssessment::assessAll([]), 'Registre d\'une autre entité.');
    }

    public function testPagesAreRendered(): void
    {
        $canary = '<b>ens</b>';
        EnsRequirement::setCategory($this->head, 'AAAAA');
        $id = $this->requirementId($this->head, 'op.exp.10');
        $this->assertTrue($this->update($id, [
            'applicability' => 'partial', 'justification' => $canary, 'compensation' => $canary,
        ]));
        $this->limitTo($this->head);
        $twig = TemplateRenderer::getInstance();
        $page = [
            'registers' => EnsRequirement::availableRegisters(), 'entity_id' => $this->head,
            'dashboard' => EnsRequirement::dashboard($this->head),
            'statuses' => Control::getImplementationStatuses(), 'register_url' => '/r', 'form_url' => '/f',
            'export_url' => '/e', 'config_url' => '/c', 'can_configure' => true, 'assessment_url' => '/a',
            'csrf_token' => 'x',
        ] + EnsRequirement::sources();

        $html = $twig->render('@grcmanager/ens_register.html.twig', $page);
        $this->assertSame(73, substr_count($html, 'name="statuses['));
        $this->assertSame(146, substr_count($html, 'name="before['));
        $this->assertStringNotContainsString($canary, $html);
        $this->assertStringContainsString(htmlescape($canary), $html);
        $readOnly = ['dashboard' => ['can_edit' => false] + $page['dashboard']] + $page;
        $html = $twig->render('@grcmanager/ens_register.html.twig', $readOnly);
        $this->assertStringNotContainsString('save_measures', $html);
        $this->assertStringNotContainsString('name="reinforcements[', $html);
        $html = $twig->render('@grcmanager/ens_register.html.twig', ['dashboard' => null] + $page);
        $this->assertStringNotContainsString('<form', $html, 'Aucun registre : explication seulement.');

        $evidence = EnsRequirement::evidence('A.8.24');
        $this->assertNotNull($evidence);
        $html = $twig->render(EnsFeature::controlEvidenceTemplate(), ['evidence' => $evidence]);
        $this->assertStringContainsString('op.exp.10', $html);
        $card = ['ens' => EnsRequirement::referentialCard()];
        $html = $twig->render('@grcmanager/referentiels_ens_card.html.twig', $card);
        $this->assertStringContainsString('[R2 / R3] + R4', $html);

        $data = EnsBlock::data();
        $this->assertSame([$this->head], array_column($data['ens_entities'], 'id'));
        $html = $twig->render(EnsBlock::template(), $data + ['csrf_token' => 'x', 'can_edit_config' => true]);
        $this->assertSame(5, substr_count($html, 'name="ens_level[' . $this->head . ']['));
        $html = $twig->render(EnsBlock::template(), $data + ['csrf_token' => 'x', 'can_edit_config' => false]);
        $this->assertStringNotContainsString('update_ens_entities', $html);
    }
}
