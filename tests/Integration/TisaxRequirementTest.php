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

use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Feature\TisaxFeature;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Referentials;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\TisaxRequirement;

/**
 * Issue #1870 : registre TISAX / VDA ISA par entité GLPI. Données fictives ; assertions sur les codes
 * et les compteurs, jamais sur des libellés traduits.
 */
final class TisaxRequirementTest extends GrcmanagerIntegrationTestCase
{
    private const SESSION_KEYS = [
        'glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities',
        'glpiactiveprofile',
    ];

    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<string> */
    private array $savedFrameworks = [];

    private int $plant = 0;

    private int $workshop = 0;

    private int $other = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        foreach (self::SESSION_KEYS as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::setEnabled(FrameworkSelection::TISAX, true);
        // Périmètres de l'instance écartés (annulé avec la transaction).
        $DB->delete(TisaxRequirement::ENTITIES_TABLE, ['id' => ['>', 0]]);

        $_SESSION['glpiactive_entity'] = 0;
        $this->plant = $this->createTestEntity(0, 'PHPUnit Usine');
        $this->workshop = $this->createTestEntity($this->plant, 'PHPUnit Atelier');
        $DB->update(
            'glpi_entities',
            ['level' => 2, 'ancestors_cache' => json_encode([0 => 0, $this->plant => $this->plant])],
            ['id' => $this->workshop]
        );
        $this->other = $this->createTestEntity(0, 'PHPUnit Autre usine');
        EntityPerimeter::reset();
        TisaxRequirement::resetCategories();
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
        TisaxRequirement::resetCategories();

        parent::tearDown();
    }

    /** @param list<int> $parents entités parentes (vue d'une sous-entité) */
    private function limitTo(int $entityId, array $parents = [0]): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = (string) $entityId;
        $_SESSION['glpiparententities'] = $parents;
        EntityPerimeter::reset();
    }

    private function questionId(int $entityId, string $code): int
    {
        $item = new TisaxRequirement();
        $this->assertTrue($item->getFromDBByCrit(['entities_id' => $entityId, 'code' => $code]));

        return (int) $item->getID();
    }

    public function testDisabledFrameworkAppearsNowhere(): void
    {
        TisaxRequirement::setCategory($this->plant, 'al2+info');
        $this->limitTo($this->plant);
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::TISAX];
        $this->assertIsArray(TisaxRequirement::getMenuContent());
        $this->assertNotSame([], TisaxFeature::dashboardCards());
        $this->assertNotNull(TisaxFeature::controlEvidence('A.8.13'));
        $this->assertArrayHasKey(TisaxRequirement::class, Referentials::getMenuContent()['options'] ?? []);
        $this->assertArrayHasKey($label, FrameworkAssessment::assessAll([]));

        FrameworkConfig::setEnabled(FrameworkSelection::TISAX, false);
        $this->assertContains(FrameworkSelection::TISAX, FrameworkSelection::OPTIONAL);
        $this->assertFalse(TisaxRequirement::canView());
        $this->assertFalse(TisaxRequirement::canUpdate());
        $this->assertFalse(TisaxRequirement::getMenuContent());
        $this->assertSame([], TisaxFeature::dashboardCards());
        $this->assertSame(0, TisaxRequirement::dashboardCard()['number']);
        $this->assertNull(TisaxFeature::controlEvidence('A.8.13'));
        $this->assertArrayNotHasKey(TisaxRequirement::class, Referentials::getMenuContent()['options'] ?? []);
        $this->assertArrayNotHasKey($label, FrameworkAssessment::assessAll([]));
    }

    public function testModulesAreSelectedPerEntityWithoutLosingAnswers(): void
    {
        $this->assertSame(77, TisaxRequirement::setCategory($this->plant, 'al3+info+proto'));
        $this->assertCount(65, TisaxRequirement::registerRows($this->plant));
        $id = $this->questionId($this->plant, '8.1.8');
        $this->assertTrue((new TisaxRequirement())->update(['id' => $id, 'maturity' => 2]));

        $this->assertSame(0, TisaxRequirement::setCategory($this->plant, 'al2+data'));
        $this->assertCount(57, TisaxRequirement::registerRows($this->plant), 'Données, avec le socle.');
        $this->assertSame(0, TisaxRequirement::setCategory($this->plant, ''));
        $this->assertSame([], TisaxRequirement::registerRows($this->plant));

        TisaxRequirement::setCategory($this->plant, 'al3+proto');
        $rows = array_column(TisaxRequirement::registerRows($this->plant), 'maturity', 'code');
        $this->assertCount(20, $rows);
        $this->assertSame(2, (int) $rows['8.1.8']);
        $this->assertSame(-1, (int) $rows['8.1.1'], 'Pas encore évaluée.');
    }

    public function testInputIsValidatedAndIdentityIsFixed(): void
    {
        TisaxRequirement::setCategory($this->plant, 'al2+info+data');
        $id = $this->questionId($this->plant, '5.3.4');
        $item = new TisaxRequirement();
        $this->assertFalse($item->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($item->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Aucun service mutualisé (fictif).',
            'code' => '1.1.1', 'entities_id' => $this->other, 'maturity' => '9', 'answer' => 'ok', 'due_date' => '',
        ]));
        $item->getFromDB($id);
        $this->assertSame('5.3.4', $item->fields['code']);
        $this->assertSame($this->plant, (int) $item->fields['entities_id']);
        $this->assertSame(-1, (int) $item->fields['maturity']);
        $this->assertSame('', $item->fields['answer']);

        $dataId = $this->questionId($this->plant, '9.3.1');
        $this->assertTrue($item->update(['id' => $dataId, 'answer' => 'ok', 'maturity' => 4]));
        $item->getFromDB($dataId);
        $this->assertSame('ok', $item->fields['answer']);
        $this->assertSame(-1, (int) $item->fields['maturity']);

        $this->assertFalse((new TisaxRequirement())->add(['entities_id' => $this->plant, 'code' => '3.1.2']));
        $this->assertFalse(TisaxRequirement::canCreate());
        $this->assertFalse(TisaxRequirement::canPurge());
    }

    public function testAnswersOfTheTableRespectRightsAndEntities(): void
    {
        TisaxRequirement::setCategory($this->plant, 'al2+info+data');
        TisaxRequirement::setCategory($this->other, 'al2+info');
        $mine = $this->questionId($this->plant, '1.1.1');
        $data = $this->questionId($this->plant, '9.1.1');
        $foreign = $this->questionId($this->other, '1.1.1');

        $this->limitTo($this->plant);
        $answers = [$mine => '3', $data => 'not_ok', $foreign => '5', 'x' => '1'];
        $this->assertSame(2, TisaxRequirement::saveAnswers($answers));
        $this->assertSame(0, TisaxRequirement::saveAnswers($answers), 'Rien de changé.');
        $item = new TisaxRequirement();
        $item->getFromDB($foreign);
        $this->assertSame(-1, (int) $item->fields['maturity'], 'Autre entité : intacte.');

        // Sous-entité : lecture du registre parent, sans modification.
        $this->limitTo($this->workshop, [0, $this->plant]);
        $this->assertSame([$this->plant], array_keys(TisaxRequirement::availableRegisters()));
        $this->assertTrue((new TisaxRequirement())->can($mine, READ));
        $this->assertFalse(TisaxRequirement::dashboard($this->plant)['can_edit']);
        $this->assertSame(0, TisaxRequirement::saveAnswers([$mine => '1']));

        // Droit de lecture seule.
        $this->limitTo($this->plant);
        $_SESSION['glpiactiveprofile'][TisaxRequirement::RIGHTNAME] = READ;
        $this->assertSame(0, TisaxRequirement::saveAnswers([$mine => '1']));

        // Autre entité : aucun registre.
        $this->limitTo($this->workshop, [0]);
        $this->assertFalse((new TisaxRequirement())->can($foreign, READ));
        $this->assertNull(TisaxRequirement::selectedRegister([], $this->other));
    }

    public function testResultsAssessmentAndExports(): void
    {
        TisaxRequirement::setCategory($this->plant, 'al2+info+data');
        $this->limitTo($this->plant);
        TisaxRequirement::saveAnswers([
            $this->questionId($this->plant, '5.2.9') => 5,
            $this->questionId($this->plant, '1.1.1') => 1,
            $this->questionId($this->plant, '9.1.1') => 'ok',
        ]);

        $dashboard = TisaxRequirement::dashboard($this->plant);
        $this->assertTrue($dashboard['can_edit']);
        $this->assertSame(['info', 'data'], array_column($dashboard['modules'], 'key'));
        $this->assertSame(2.0, $dashboard['modules'][0]['summary']['score']);
        $this->assertSame(1, $dashboard['modules'][1]['summary']['reached']);
        $this->assertSame(4, TisaxRequirement::dashboardCard()['number'], '2 questions sur 57.');

        $assessments = FrameworkAssessment::assessAll([]);
        $tisax = $assessments[FrameworkSelection::FRAMEWORKS[FrameworkSelection::TISAX]];
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $tisax['basis']);
        $this->assertSame(57, $tisax['applicable']);
        $this->assertSame(2, $tisax['done']);
        $this->assertSame(0, $tisax['compliant'], 'Sans preuve : écart.');
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::TISAX);
        $this->assertStringContainsString('tisaxrequirement.php', (string) ($detail['manage_url'] ?? ''));

        $csv = TisaxRequirement::csvRows($this->plant);
        $this->assertCount(58, $csv);
        $this->assertSame('1.1.1', $csv[1][0]);
        $this->assertStringContainsString('9.8.1', TisaxRequirement::reportHtml($this->plant));

        $this->limitTo($this->other);
        $this->assertNull(TisaxRequirement::assessmentMeasures(static fn (int $id): string => ''));
    }

    public function testFormAndControlEvidenceAreDisplayed(): void
    {
        TisaxRequirement::setCategory($this->plant, 'al3+info+proto');
        $this->limitTo($this->plant);
        $item = new TisaxRequirement();
        $id = $this->questionId($this->plant, '5.2.9');
        $this->assertTrue($item->getFromDB($id));
        ob_start();
        $item->showForm($id);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('5.2.9', $html);
        // Guillemets simples ou doubles selon la version de GLPI.
        $this->assertMatchesRegularExpression('/name=["\']maturity["\']/', $html);
        $this->assertDoesNotMatchRegularExpression('/name=["\']answer["\']/', $html);
        $this->assertSame(2, substr_count($html, 'ti-shield-plus'), 'Besoins élevés et très élevés.');

        $evidence = TisaxRequirement::evidence('A.8.13');
        $this->assertSame(['5.2.9'], array_column($evidence['lines'] ?? [], 'code'));
        $this->assertNull(TisaxRequirement::evidence('A.8.33'), 'Aucune question reliée.');
        $rows = (new Control())->find(['code' => 'A.8.13'], ['id'], 1);
        $this->assertNotSame([], $rows);
    }
}
