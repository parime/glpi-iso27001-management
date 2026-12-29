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
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules as Rules;
use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use Software;

/**
 * Issue #1513 (couverture) : registre des systèmes d'IA (issue #621). Registre fermé quand ni l'AI
 * Act ni l'ISO/IEC 42001 ne sont activés, systèmes et onglets limités aux entités de la session,
 * lien refusé vers un risque invisible, écarts calculés (catégorie, justification, responsable,
 * finalité, contrôle humain du haut risque, niveau de données), registre et cartes du tableau de
 * bord cohérents. Codes et valeurs enregistrées seulement, aucun libellé traduit.
 */
final class AiSystemRegisterTest extends GrcmanagerIntegrationTestCase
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
        $this->enable(true);
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function enable(bool $on): void
    {
        $others = array_values(array_diff(
            $this->savedFrameworks,
            [FrameworkSelection::AI_ACT, FrameworkSelection::ISO42001, FrameworkSelection::ISO23894]
        ));
        FrameworkConfig::save($on ? array_merge($others, [FrameworkSelection::AI_ACT]) : $others);
    }

    /** @param array<string, mixed> $fields */
    private function system(array $fields): int
    {
        return (int) (new AiSystem())->add($fields + ['entities_id' => 0]);
    }

    public function testTheRegisterIsClosedWhenNoAiFrameworkIsEnabled(): void
    {
        $softwareId = (int) (new Software())->add(['name' => 'PHPU-1513-CHATBOT', 'entities_id' => 0]);
        $id = $this->system(['name' => 'PHPU-1513-CHATBOT', 'softwares_id' => $softwareId]);
        $this->assertGreaterThan(0, $id);
        $software = new Software();
        $software->getFromDB($softwareId);
        $this->assertNotSame('', (new AiSystem())->getTabNameForItem($software));
        $this->assertIsArray(AiSystem::getMenuContent());

        $this->enable(false);
        $this->assertFalse(AiSystem::isModuleEnabled());
        $this->assertFalse(AiSystem::canView());
        $this->assertFalse(AiSystem::canCreate());
        $this->assertFalse(AiSystem::canUpdate());
        $this->assertFalse(AiSystem::canDelete());
        $this->assertFalse(AiSystem::canPurge());
        $this->assertFalse(AiSystem::getMenuContent());
        $this->assertSame([], AiSystem::systems());
        $this->assertSame('', (new AiSystem())->getTabNameForItem($software));
        $this->assertFalse(AiSystem::displayTabContentForItem($software));
        $this->assertSame(0, AiSystem::notApprovedCard()['number']);
        $this->assertSame([], AiSystem::byCategoryCard()['data']);

        // ISO/IEC 42001 seule : registre ouvert, sans les obligations de l'AI Act.
        FrameworkConfig::save([FrameworkSelection::ISO42001]);
        $this->assertTrue(AiSystem::isModuleEnabled());
        $this->assertFalse(AiSystem::isAiActEnabled());
    }

    public function testGapsAreComputedFromTheRecordedFields(): void
    {
        $id = $this->system([
            'name' => 'PHPU-1513-SCORING', 'risk_category' => 'high', 'status' => 'evaluation',
        ]);
        $system = AiSystem::getById($id)->fields;
        $this->assertSame([
            Rules::GAP_NO_JUSTIFICATION, Rules::GAP_NO_OWNER, Rules::GAP_NO_PURPOSE, Rules::GAP_NO_OVERSIGHT,
            Rules::GAP_NO_DATA_LEVEL,
        ], Rules::gaps($system));
        $rows = AiSystem::rows([$system], date('Y-m-d'));
        $this->assertCount(5, $rows[0]['gaps']);
        $this->assertSame(Rules::CATEGORY_HIGH, $rows[0]['category']['key']);

        $this->assertTrue((new AiSystem())->update([
            'id' => $id, 'category_justification' => 'PHPU-1513-CREDIT-DECISIONS', 'users_id_owner' => 2,
            'purpose' => 'PHPU-1513-SCORING', 'human_oversight' => 'PHPU-1513-ANL-REV',
            'max_data_level' => 'high', 'review_months' => 999, 'last_review_date' => 'not a date',
        ]));
        $system = AiSystem::getById($id)->fields;
        $this->assertSame([], Rules::gaps($system));
        $this->assertSame(60, (int) $system['review_months'], 'durée de revue bornée');
        $this->assertNull($system['last_review_date']);

        // Un système refusé n'a plus d'écart à combler.
        $refused = $this->system(['name' => 'PHPU-1513-REF', 'status' => 'refused']);
        $this->assertSame([], Rules::gaps(AiSystem::getById($refused)->fields));
        // Responsable inexistant refusé.
        $this->assertFalse((new AiSystem())->update(['id' => $id, 'users_id_owner' => 99999999]));
        $this->assertSame(2, (int) AiSystem::getById($id)->fields['users_id_owner']);
    }

    public function testSystemsAndLinksStayWithinTheSessionEntities(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-AI-NORTH');
        $south = $this->createTestEntity(0, 'PHPU-1513-AI-SOUTH');
        EntityPerimeter::reset();
        $southRisk = (int) (new Risk())->add(['title' => 'PHPU-1513-SOUTH-RSK', 'entities_id' => $south]);
        $northId = $this->system(['name' => 'PHPU-1513-NORTH-AI', 'entities_id' => $north]);
        $southId = $this->system(['name' => 'PHPU-1513-SOUTH-AI', 'entities_id' => $south]);

        $_SESSION['glpiactive_entity'] = $north;
        $_SESSION['glpiactiveentities'] = [$north];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$north]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();

        $ids = array_map('intval', array_column(AiSystem::systems(), 'id'));
        $this->assertContains($northId, $ids);
        $this->assertNotContains($southId, $ids);
        $this->assertFalse((bool) (new AiSystem())->can($southId, READ));
        $this->assertFalse(
            (new AiSystem())->update(['id' => $northId, 'plugin_grcmanager_risks_id' => $southRisk]),
            'risque d\'une autre entité refusé'
        );
        $this->assertSame(0, (int) AiSystem::getById($northId)->fields['plugin_grcmanager_risks_id']);
        $this->assertFalse((bool) $this->system(['name' => 'PHPU-1513-OUT', 'entities_id' => $south]));

        // Encadré du registre : seulement les systèmes visibles.
        ob_start();
        AiSystem::showOverview();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-NORTH-AI', $html);
        $this->assertStringNotContainsString('PHPU-1513-SOUTH-AI', $html);
    }

    public function testTheFormAndTheSoftwareTabShowTheSystem(): void
    {
        $softwareId = (int) (new Software())->add(['name' => 'PHPU-1513-COPILOT', 'entities_id' => 0]);
        $riskId = (int) (new Risk())->add(['title' => 'PHPU-1513-AI-RSK', 'entities_id' => 0]);
        $id = $this->system([
            'name' => 'PHPU-1513-COPILOT-AI', 'softwares_id' => $softwareId, 'risk_category' => 'limited',
            'plugin_grcmanager_risks_id' => $riskId, 'review_months' => 6, 'last_review_date' => '2020-01-01',
        ]);
        $this->assertGreaterThan(0, $id);
        $item = new AiSystem();
        $item->getFromDB($id);

        ob_start();
        $this->assertTrue($item->showForm($id));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-COPILOT-AI', $html);
        $this->assertStringContainsString(Risk::getFormURLWithID($riskId), $html, 'lien vers le risque');

        // Nouveau système ouvert depuis le logiciel : le logiciel est proposé.
        ob_start();
        (new AiSystem())->showForm(0, ['softwares_id' => $softwareId]);
        $this->assertStringContainsString('PHPU-1513-COPILOT', (string) ob_get_clean());

        $software = new Software();
        $software->getFromDB($softwareId);
        ob_start();
        $this->assertTrue(AiSystem::displayTabContentForItem($software));
        $tab = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-COPILOT-AI', $tab);
        $rows = AiSystem::rows(AiSystem::systems(['id' => $id]), date('Y-m-d'));
        $this->assertSame(ApprovedApplicationRules::REVIEW_OVERDUE, $rows[0]['review']['key'], 'revue en retard');

        // Valeurs affichées dans la recherche : codes inconnus ramenés à la valeur par défaut.
        $this->assertSame(
            htmlescape(AiSystem::roleLabels()[Rules::ROLE_DEPLOYER]),
            AiSystem::getSpecificValueToDisplay('org_role', ['org_role' => 'bogus'])
        );
        $this->assertSame(
            htmlescape(AiSystem::categoryLabels()[Rules::CATEGORY_LIMITED]),
            AiSystem::getSpecificValueToDisplay('risk_category', ['risk_category' => 'limited'])
        );
        $select = (string) AiSystem::getSpecificValueToSelect('risk_category', 'risk_category', '');
        $this->assertMatchesRegularExpression('/value=[\'"]prohibited[\'"]/', $select);
        $this->assertStringContainsString('reset=reset', AiSystem::categorySearchUrl('high'));
    }
}
