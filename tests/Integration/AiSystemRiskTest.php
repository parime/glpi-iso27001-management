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

use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemRisk;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\AiSystemRiskTables;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiRiskRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1878 : grille des risques d'un système d'IA, sur des données fictives. Codes et valeurs enregistrées
 * seulement, aucun libellé traduit.
 */
final class AiSystemRiskTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::save([FrameworkSelection::ISO23894]);
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function system(string $name, int $entity = 0): AiSystem
    {
        $system = new AiSystem();
        $this->assertGreaterThan(0, (int) $system->add(['name' => $name, 'entities_id' => $entity]));

        return $system;
    }

    private function risk(string $title, int $entity = 0): int
    {
        $id = (int) (new Risk())->add([
            'title' => $title, 'entities_id' => $entity, 'category' => 'technical', 'probability' => 'possible',
            'impact' => 'high',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @return array<string, mixed> */
    private function cell(AiSystem $system, string $topic): array
    {
        $id = (int) $system->getID();

        return AiSystemRisk::grids([$id])[$id][$topic];
    }

    private function countRows(int $systemId): int
    {
        return countElementsInTable(AiSystemRiskTables::TABLE, ['plugin_grcmanager_aisystems_id' => $systemId]);
    }

    private function gridHtml(AiSystem $system): string
    {
        ob_start();
        AiSystemRisk::showGrid($system, []);

        return (string) ob_get_clean();
    }

    public function testARiskIsLinkedOnceAndIsNotRatedHere(): void
    {
        $system = $this->system('PHPU-1878-LINK');
        $riskId = $this->risk('PHPU-1878-RISK');
        $before = Risk::getById($riskId)->fields;
        $this->assertSame(Rules::STATE_OPEN, $this->cell($system, 'B.4')['state']);

        $this->assertTrue(AiSystemRisk::link($system, 'B.4', $riskId));
        $this->assertFalse(AiSystemRisk::link($system, 'B.4', $riskId), 'Lien en double.');
        $this->assertFalse(AiSystemRisk::link($system, '', $riskId), 'Point inconnu.');
        $this->assertFalse(AiSystemRisk::link($system, 'B.5', 0), 'Aucun risque.');
        $this->assertTrue(AiSystemRisk::link($system, 'A.6', $riskId), 'Un risque peut couvrir plusieurs points.');

        $cell = $this->cell($system, 'B.4');
        $this->assertSame(Rules::STATE_LINKED, $cell['state']);
        $this->assertSame([$riskId], array_map('intval', array_column($cell['links'], 'id')));
        $this->assertSame($before, Risk::getById($riskId)->fields, 'Le risque n\'est pas modifié.');

        $this->assertTrue(AiSystemRisk::remove($system, (int) array_key_first($cell['links'])));
        $this->assertSame(Rules::STATE_OPEN, $this->cell($system, 'B.4')['state']);
        $this->assertNotFalse(Risk::getById($riskId), 'Le risque reste au registre.');
    }

    public function testAPointIsSetAsideWithAReasonThenReopened(): void
    {
        $system = $this->system('PHPU-1878-ASIDE');
        $riskId = $this->risk('PHPU-1878-ASIDE-RISK');
        $this->assertFalse(AiSystemRisk::setAside($system, 'A.5', '   '), 'Raison obligatoire.');
        $this->assertTrue(AiSystemRisk::setAside($system, 'A.5', 'PHPU-1878-WHY'));
        $this->assertTrue(AiSystemRisk::setAside($system, 'A.5', 'PHPU-1878-WHY-2'), 'Raison corrigée.');
        $this->assertSame(1, $this->countRows((int) $system->getID()));

        $cell = $this->cell($system, 'A.5');
        $this->assertSame(Rules::STATE_ASIDE, $cell['state']);
        $this->assertSame('PHPU-1878-WHY-2', $cell['aside']['comment']);
        $this->assertFalse(AiSystemRisk::link($system, 'A.5', $riskId), 'Rouvrir d\'abord.');

        $this->assertFalse(AiSystemRisk::remove($this->system('PHPU-1878-OTHER'), (int) $cell['aside']['id']));
        $this->assertTrue(AiSystemRisk::remove($system, (int) $cell['aside']['id']));
        $this->assertTrue(AiSystemRisk::link($system, 'A.5', $riskId));
        $this->assertFalse(AiSystemRisk::setAside($system, 'A.5', 'PHPU-1878-WHY'), 'Un risque est déjà lié.');
    }

    public function testAnUnreadableRiskIsNeitherNamedNorCounted(): void
    {
        $system = $this->system('PHPU-1878-HIDDEN');
        $other = $this->createTestEntity(0, 'PHPUnit entité grille IA');
        EntityPerimeter::reset();
        $riskId = $this->risk('PHPU-1878-SECRET', $other);
        $this->assertTrue(AiSystemRisk::link($system, 'B.4', $riskId));
        $linkId = (int) array_key_first($this->cell($system, 'B.4')['links']);

        $_SESSION['glpiactive_entity'] = 0;
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $_SESSION['glpiparententities'] = [];
        EntityPerimeter::reset();
        $cell = $this->cell($system, 'B.4');
        $this->assertSame(Rules::STATE_HIDDEN, $cell['state']);
        $this->assertSame([], $cell['links']);
        $this->assertStringNotContainsString('PHPU-1878-SECRET', $this->gridHtml($system));
        $this->assertFalse(AiSystemRisk::remove($system, $linkId));
        $this->assertFalse(AiSystemRisk::link($system, 'B.5', $riskId));
        $this->assertFalse(AiSystemRisk::setAside($system, 'B.4', 'PHPU-1878-WHY'));

        // Sans le droit du registre des risques : même règle.
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = 0;
        $visible = $this->risk('PHPU-1878-VISIBLE');
        $this->assertFalse(AiSystemRisk::link($system, 'B.5', $visible));
    }

    public function testNothingIsShownWhenTheFrameworkIsDisabled(): void
    {
        $system = $this->system('PHPU-1878-OFF');
        $this->assertTrue(AiSystemRisk::canView(), 'ISO/IEC 23894 seule ouvre le registre et la grille.');
        $this->assertIsArray(AiSystemRisk::getMenuContent());
        $this->assertGreaterThan(0, AiSystemRisk::toCompleteCard()['number']);
        ob_start();
        AiSystemRisk::showForSystem($system);
        $this->assertStringContainsString('grc-ai-system-risks', (string) ob_get_clean());

        FrameworkConfig::save([FrameworkSelection::ISO42001]);
        $this->assertTrue(AiSystem::canView());
        $this->assertFalse(AiSystemRisk::canView());
        $this->assertFalse(AiSystemRisk::getMenuContent());
        $this->assertSame(0, AiSystemRisk::toCompleteCard()['number']);
        ob_start();
        AiSystemRisk::showForSystem($system);
        $this->assertSame('', (string) ob_get_clean());
    }

    public function testLinksFollowThePurgeOfTheSystemAndOfTheRisk(): void
    {
        $system = $this->system('PHPU-1878-PURGE');
        $systemId = (int) $system->getID();
        $riskId = $this->risk('PHPU-1878-PURGE-RISK');
        $kept = $this->risk('PHPU-1878-KEPT-RISK');
        $this->assertTrue(AiSystemRisk::link($system, 'B.2', $riskId));
        $this->assertTrue(AiSystemRisk::link($system, 'B.3', $kept));
        $this->assertTrue(AiSystemRisk::setAside($system, 'B.6', 'PHPU-1878-WHY'));
        $this->assertStringContainsString('PHPU-1878-KEPT-RISK', $this->gridHtml($system));

        $this->assertTrue((new Risk())->delete(['id' => $riskId], true));
        $this->assertSame(2, $this->countRows($systemId));
        $this->assertTrue((new AiSystem())->delete(['id' => $systemId], true));
        $this->assertSame(0, $this->countRows($systemId));
        $this->assertNotFalse(Risk::getById($kept));
    }
}
