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

use GlpiPlugin\Grcmanager\AcnRequirement;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1513 (couverture) : écrans du registre NIS2 Italia - ACN (#703). Registre ouvert choisi
 * parmi ceux de la session seulement, fiche d'un point avec ses correspondances (ISO 27001,
 * NIS2, NIST) selon les référentiels actifs, liens vers les politiques remplacés par le seul formulaire,
 * badges, carte de la page Référentiels. Aucune assertion sur un libellé traduit.
 */
final class AcnRequirementScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    /** @var list<string> */
    private array $frameworks = [];

    private int $north = 0;

    private int $south = 0;

    protected function setUp(): void
    {
        global $DB;

        parent::setUp();
        $this->session = $_SESSION;
        $this->frameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save(array_values(array_unique(array_merge($this->frameworks, [
            FrameworkSelection::ISO27001, FrameworkSelection::NIS2, FrameworkSelection::ACN_IT,
            FrameworkSelection::NIST_CSF,
        ]))));
        $DB->delete(AcnRequirement::ENTITIES_TABLE, ['id' => ['>', 0]]);
        $_SESSION['glpiactive_entity'] = 0;
        $this->north = $this->createTestEntity(0, 'PHPU-1513-ACN-NORTH');
        $this->south = $this->createTestEntity(0, 'PHPU-1513-ACN-SOUTH');
        EntityPerimeter::reset();
        AcnRequirement::resetCategories();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        FrameworkConfig::save($this->frameworks);
        EntityPerimeter::reset();
        AcnRequirement::resetCategories();
        parent::tearDown();
    }

    private function pointId(int $entityId, string $code, int $point): int
    {
        $requirement = new AcnRequirement();
        $this->assertTrue($requirement->getFromDBByCrit([
            'entities_id' => $entityId, 'code' => $code, 'point' => $point,
        ]));

        return (int) $requirement->getID();
    }

    public function testTheOpenedRegisterIsAlwaysOneOfTheSession(): void
    {
        AcnRequirement::setCategory($this->north, 'important');
        AcnRequirement::setCategory($this->south, 'essential');

        $registers = AcnRequirement::availableRegisters();
        $this->assertArrayHasKey($this->north, $registers);
        $this->assertArrayHasKey($this->south, $registers);
        $this->assertSame('essential', $registers[$this->south]['category']);
        $this->assertSame($this->south, AcnRequirement::selectedRegister($registers, (string) $this->south));
        // Registre demandé hors de la session ou illisible : le premier accessible.
        $this->assertContains(
            AcnRequirement::selectedRegister($registers, 999999999),
            [$this->north, $this->south]
        );
        $this->assertContains(AcnRequirement::selectedRegister($registers, 'x;DROP'), [$this->north, $this->south]);
        $this->assertNull(AcnRequirement::selectedRegister([], $this->north));

        $rows = array_column(AcnRequirement::configRows(), 'category', 'id');
        $this->assertSame('important', $rows[$this->north]);
        $this->assertSame('essential', $rows[$this->south]);

        // Session limitée au Sud : le registre du Nord n'est plus proposé.
        $_SESSION['glpiactive_entity'] = $this->south;
        $_SESSION['glpiactiveentities'] = [$this->south];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->south]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
        $registers = AcnRequirement::availableRegisters();
        $this->assertSame([$this->south], array_keys($registers));
        $this->assertSame($this->south, AcnRequirement::selectedRegister($registers, $this->north));
        $this->assertSame([$this->south], array_column(AcnRequirement::configRows(), 'id'));
    }

    public function testThePointFormShowsTheMappingsOfTheActiveFrameworks(): void
    {
        AcnRequirement::setCategory($this->north, 'important');
        $id = $this->pointId($this->north, 'GV.PO-01', 3);
        $policyId = (int) (new Policy())->add(['title' => 'PHPU-1513-ACN-POL', 'entities_id' => $this->north]);
        $this->assertGreaterThan(0, $policyId);
        (new AcnRequirement())->update([
            'id' => $id, AcnRequirement::LINKS_MARKER => 1, '_linked_policies' => [$policyId],
        ]);

        $requirement = new AcnRequirement();
        $this->assertNotEmpty($requirement->defineTabs());
        ob_start();
        $this->assertTrue($requirement->showForm($id));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('GV.PO-01', $html);
        $this->assertStringContainsString('PHPU-1513-ACN-POL', $html);

        // Liens remplacés seulement par le formulaire (marqueur) : une liste vide les retire.
        (new AcnRequirement())->update(['id' => $id, AcnRequirement::LINKS_MARKER => 1, '_linked_policies' => []]);
        $this->assertSame([], AcnRequirement::getLinkedPolicyIds($id));
    }

    public function testBadgesAndTheReferentialCard(): void
    {
        $this->assertStringContainsString('bg-red-subtle', AcnRequirement::categoryBadge('essential'));
        $this->assertStringContainsString('bg-blue-subtle', AcnRequirement::categoryBadge('important'));
        $this->assertStringContainsString('bg-blue-subtle', AcnRequirement::categoryBadge('<bogus>'));
        $this->assertStringContainsString('bg-green-subtle', AcnRequirement::statusBadge('implemented'));
        $this->assertStringContainsString('bg-teal-subtle', AcnRequirement::statusBadge('verified'));
        $this->assertStringContainsString('bg-secondary-subtle', AcnRequirement::statusBadge('bogus'));
        $this->assertStringContainsString('bg-yellow-subtle', AcnRequirement::applicabilityBadge('partial'));
        $this->assertStringContainsString('bg-secondary-subtle', AcnRequirement::applicabilityBadge('no'));

        AcnRequirement::setCategory(0, 'essential');
        $card = AcnRequirement::referentialCard();
        $this->assertNotEmpty($card['functions']);
        $this->assertTrue($card['has_register']);
        $this->assertNotSame('', $card['own_category']);
        // Une entité essentielle a au moins autant de points qu'une entité importante.
        $this->assertGreaterThanOrEqual($card['important'][1], $card['essential'][1]);
        foreach ($card['functions'] as $function) {
            foreach ($function['measures'] as $measure) {
                $this->assertGreaterThanOrEqual($measure['important'], $measure['essential']);
            }
        }
        $this->assertTrue((bool) $card['can_configure'], 'Droit de configuration (booléen ou entier selon la version de GLPI).');
    }
}
