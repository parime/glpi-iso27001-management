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

use GlpiPlugin\Grcmanager\Config\Block\FrameworksEuropeBlock;
use GlpiPlugin\Grcmanager\Dl125Requirement;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1255 : registre NIS2 Portugal (DL n.º 125/2025) par entité GLPI, sur le modèle des tests
 * ACN. Données fictives ; assertions sur les codes et les compteurs, jamais sur des libellés traduits
 * (la CI tourne en anglais et en français).
 */
final class Dl125RequirementTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var list<string> */
    private array $savedFrameworks = [];

    private int $lisboa = 0;

    private int $site = 0;

    private int $other = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $keys = ['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities'];
        foreach ($keys as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        // Déclinaison Portugal de NIS2, active seulement avec NIS2.
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(
            array_merge($this->savedFrameworks, [FrameworkSelection::NIS2, FrameworkSelection::DL125_PT])
        );

        // Catégories de l'instance écartées (annulé avec la transaction) : registres de ce test seulement.
        global $DB;
        $DB->delete(Dl125Requirement::ENTITIES_TABLE, ['id' => ['>', 0]]);

        $_SESSION['glpiactive_entity'] = 0;
        $this->lisboa = $this->createTestEntity(0, 'PHPUnit Filial Lisboa');
        $this->site = $this->createTestEntity($this->lisboa, 'PHPUnit Delegacao Porto');
        // Sous-entité : ses ancêtres comprennent la filiale (droits sur les fiches récursives).
        $DB->update(
            'glpi_entities',
            ['level' => 2, 'ancestors_cache' => json_encode([0 => 0, $this->lisboa => $this->lisboa])],
            ['id' => $this->site]
        );
        $this->other = $this->createTestEntity(0, 'PHPUnit Filial Outra');
        EntityPerimeter::reset();
        Dl125Requirement::resetCategories();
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
        Dl125Requirement::resetCategories();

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
        $requirement = new Dl125Requirement();
        $this->assertTrue($requirement->getFromDBByCrit(['entities_id' => $entityId, 'code' => $code]));

        return (int) $requirement->getID();
    }

    public function testPortugalIsANationalImplementationOfNis2DisabledByDefault(): void
    {
        $this->assertContains(FrameworkSelection::DL125_PT, FrameworkSelection::OPTIONAL);
        $nis2 = FrameworksEuropeBlock::members()[0];
        $this->assertIsArray($nis2);
        $this->assertSame(FrameworkSelection::NIS2, $nis2['parent']);
        $this->assertContains(FrameworkSelection::DL125_PT, $nis2['children']);

        // Sans NIS2, la déclinaison est en pause : réglage gardé, registre fermé.
        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::storedEnabled(), [FrameworkSelection::NIS2])));
        $this->assertContains(FrameworkSelection::DL125_PT, FrameworkConfig::storedEnabled());
        $this->assertFalse(Dl125Requirement::isFrameworkEnabled());
        $this->assertFalse(Dl125Requirement::canView());
    }

    public function testClassificationCreatesTheWholeCatalogOnceAndKeepsEntries(): void
    {
        $this->assertSame(34, Dl125Requirement::setCategory($this->lisboa, 'important'));
        $this->assertSame('important', Dl125Requirement::categoryOf($this->lisboa));
        $this->assertCount(28, Dl125Requirement::registerRows($this->lisboa));

        $id = $this->requirementId($this->lisboa, 'DL125-ART42-1');
        $this->assertTrue((new Dl125Requirement())->update([
            'id' => $id, 'implementation_status' => 'implemented', 'comment' => 'Procedimento ficticio.',
        ]));

        // Passage en entité publique pertinente du groupe A : rien n'est recréé, la saisie reste.
        $this->assertSame(0, Dl125Requirement::setCategory($this->lisboa, 'public_a'));
        $this->assertCount(16, Dl125Requirement::registerRows($this->lisboa));
        $requirement = new Dl125Requirement();
        $requirement->getFromDB($id);
        $this->assertSame('implemented', $requirement->fields['implementation_status']);

        // Retrait : registre masqué, fiches conservées.
        $this->assertSame(0, Dl125Requirement::setCategory($this->lisboa, ''));
        $this->assertSame([], Dl125Requirement::registerRows($this->lisboa));
        $this->assertSame(34, countElementsInTable(Dl125Requirement::getTable(), ['entities_id' => $this->lisboa]));
    }

    public function testSubEntityFollowsItsParentAndOtherEntitiesCannotRead(): void
    {
        Dl125Requirement::setCategory($this->lisboa, 'essential');
        $id = $this->requirementId($this->lisboa, 'DL125-ART27-1A');

        $this->assertSame($this->lisboa, Dl125Requirement::registerEntity($this->site));
        $this->assertNull(Dl125Requirement::registerEntity($this->other));

        $this->limitTo($this->site, [0, $this->lisboa]);
        $this->assertTrue((new Dl125Requirement())->can($id, READ), 'Récursif.');
        $this->assertSame([$this->lisboa], array_keys(Dl125Requirement::availableRegisters()));

        $this->limitTo($this->other);
        $this->assertFalse((new Dl125Requirement())->can($id, READ));
        $this->assertSame([], Dl125Requirement::availableRegisters());
        $this->assertNull(Dl125Requirement::selectedRegister(Dl125Requirement::availableRegisters(), $this->lisboa));
    }

    public function testInputIsValidatedAndIdentityIsFixed(): void
    {
        Dl125Requirement::setCategory($this->lisboa, 'important');
        $id = $this->requirementId($this->lisboa, 'DL125-ART27-1G');
        $requirement = new Dl125Requirement();

        $this->assertFalse($requirement->update(['id' => $id, 'applicability' => 'no', 'justification' => '']));
        $this->assertTrue($requirement->update([
            'id' => $id, 'applicability' => 'no', 'justification' => 'Sem dados cifrados (ficticio).',
            'code' => 'DL125-ART08-1', 'entities_id' => $this->other, 'implementation_status' => 'bogus',
            'due_date' => '',
        ]));
        $requirement->getFromDB($id);
        $this->assertSame('DL125-ART27-1G', $requirement->fields['code']);
        $this->assertSame($this->lisboa, (int) $requirement->fields['entities_id']);
        $this->assertSame('not_started', $requirement->fields['implementation_status']);
        $this->assertNull($requirement->fields['due_date']);

        // Exigence hors catalogue : jamais créée.
        $this->assertFalse((new Dl125Requirement())->add(['entities_id' => $this->lisboa, 'code' => 'DL125-XX']));
        $this->assertFalse(Dl125Requirement::canCreate());
        $this->assertFalse(Dl125Requirement::canPurge());
    }

    public function testDashboardAndExportsUseTheRegister(): void
    {
        Dl125Requirement::setCategory($this->lisboa, 'public_b');
        $id = $this->requirementId($this->lisboa, 'DL125-ART33-GB-TEC');
        (new Dl125Requirement())->update(['id' => $id, 'implementation_status' => 'verified']);

        $dashboard = Dl125Requirement::dashboard($this->lisboa);
        $this->assertSame(13, $dashboard['summary']['total']);
        $this->assertSame(1, $dashboard['summary']['done']);
        $this->assertSame([1, 3, 4, 5], array_column($dashboard['themes'], 'number'));

        $csv = Dl125Requirement::csvRows($this->lisboa);
        $this->assertCount(14, $csv, 'En-tête et 13 exigences.');
        $this->assertSame('DL125-ART08-1', $csv[1][0]);
        $this->assertContains('DL125-ART33-GB-TEC', array_column($csv, 0));
        $this->assertNotContains('DL125-ART33-GA-TEC', array_column($csv, 0), 'Groupe A seulement.');

        $html = Dl125Requirement::reportHtml($this->lisboa);
        $this->assertStringContainsString('DL125-ART33-GB-HUM', $html);
        $this->assertStringContainsString('125/2025', $html);
    }

    public function testDisabledFrameworkHidesTheRegister(): void
    {
        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::enabled(), [FrameworkSelection::DL125_PT])));
        $this->assertFalse(Dl125Requirement::canView());
        $this->assertFalse(Dl125Requirement::canUpdate());
    }

    /**
     * L'évaluation par référentiel mesure NIS2 Portugal sur les exigences du registre accessible
     * (entité active ou parente récursive), jamais sur celui d'une autre entité, ni quand la
     * déclinaison est désactivée.
     */
    public function testFrameworkAssessmentUsesTheAccessibleRegister(): void
    {
        $label = FrameworkSelection::FRAMEWORKS[FrameworkSelection::DL125_PT];
        Dl125Requirement::setCategory($this->lisboa, 'essential');
        $id = $this->requirementId($this->lisboa, 'DL125-ART27-1A');
        $this->assertTrue((new Dl125Requirement())->update(['id' => $id, 'implementation_status' => 'implemented']));

        $this->limitTo($this->site, [0, $this->lisboa]);
        $assessments = FrameworkAssessment::assessAll([]);
        $this->assertArrayHasKey($label, $assessments);
        $portugal = $assessments[$label];
        $this->assertSame(FrameworkSelection::DL125_PT, $portugal['key']);
        $this->assertSame(FrameworkAssessment::BASIS_OWN, $portugal['basis']);
        $this->assertSame(28, $portugal['applicable']);
        $this->assertSame(1, $portugal['done']);
        $this->assertSame(0, $portugal['compliant'], 'Mise en œuvre sans preuve : écart.');
        $this->assertContains('DL125-ART27-1A', array_column($portugal['gaps'], 'code'));
        $detail = FrameworkAssessment::detail($assessments, FrameworkSelection::DL125_PT);
        $this->assertNotNull($detail);
        $this->assertStringContainsString('dl125requirement.php', (string) $detail['manage_url']);

        $this->limitTo($this->other);
        $this->assertArrayNotHasKey($label, FrameworkAssessment::assessAll([]), 'Registre d\'une autre entité.');

        $this->limitTo($this->site, [0, $this->lisboa]);
        FrameworkConfig::save(array_values(array_diff(FrameworkConfig::enabled(), [FrameworkSelection::DL125_PT])));
        $this->assertArrayNotHasKey($label, FrameworkAssessment::assessAll([]), 'Référentiel désactivé.');
    }
}
