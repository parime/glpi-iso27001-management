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

use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskEffectiveness;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\RiskTreatmentItem;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentItemRules as Rules;

/**
 * Issue #1200 : un projet GLPI, une politique ou une procédure d'exploitation comme élément du
 * plan de traitement d'un risque ; son état est recopié dans le statut de l'action, l'onglet
 * inverse ne montre que les risques des entités de la session. Aucun texte attendu dans une langue
 * donnée : seules les valeurs et les identifiants sont comparés.
 */
final class RiskTreatmentItemTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];
    private int $north = 0;
    private int $south = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $keys = ['glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities'];
        foreach ($keys as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->north = $this->createTestEntity(0, 'PHPUnit Traitement Nord');
        $this->south = $this->createTestEntity(0, 'PHPUnit Traitement Sud');
        $this->rootTree();
        RiskTreatmentItem::clearCache();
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
        EntityPerimeter::reset();
        RiskTreatmentItem::clearCache();

        parent::tearDown();
    }

    private function limitTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = (string) $entityId;
        $_SESSION['glpiparententities'] = $entityId === 0 ? [] : [0];
        EntityPerimeter::reset();
    }

    private function rootTree(): void
    {
        $entities = [0, $this->north, $this->south];
        $_SESSION['glpiactive_entity'] = 0;
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
        $_SESSION['glpiparententities'] = [];
        EntityPerimeter::reset();
    }

    private function risk(int $entityId): int
    {
        $id = (int) (new Risk())->add([
            'title' => 'Risque fictif ' . uniqid(), 'category' => 'technical', 'entities_id' => $entityId,
            'probability' => 'probable', 'impact' => 'high', 'treatment' => 'mitigate',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @param array<string, mixed> $extra */
    private function project(int $entityId, array $extra = []): int
    {
        $id = (int) (new \Project())->add($extra + [
            'name' => 'Projet fictif ' . uniqid(), 'entities_id' => $entityId, 'is_recursive' => 0,
            'percent_done' => 0,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function policy(string $category): int
    {
        $id = (int) (new Policy())->add([
            'title' => 'Texte fictif ' . uniqid(), 'status' => 'draft', 'category' => $category,
            'procedure_domain' => $category === 'operating_procedure' ? 'backup' : '',
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @param array<string, mixed> $input */
    private function addAction(int $riskId, array $input): int|false
    {
        RiskTreatmentItem::clearCache();
        $id = (new RiskTreatmentAction())->add($input + ['plugin_grcmanager_risks_id' => $riskId, 'users_id' => 2]);

        return $id === false ? false : (int) $id;
    }

    /** @return array<string, mixed> */
    private function action(int $id): array
    {
        RiskTreatmentItem::clearCache();
        $action = new RiskTreatmentAction();
        $this->assertTrue($action->getFromDB($id));
        // Comme la fiche du risque : lecture du plan, qui recopie l'état des éléments liés.
        foreach (RiskTreatmentAction::getActionsForRisk((int) $action->fields['plugin_grcmanager_risks_id']) as $row) {
            if ((int) $row['id'] === $id) {
                return $row;
            }
        }
        $this->fail('action absente du plan');
    }

    public function testColumnsExist(): void
    {
        global $DB;

        $this->assertTrue($DB->fieldExists(RiskTreatmentAction::getTable(), 'itemtype'));
        $this->assertTrue($DB->fieldExists(RiskTreatmentAction::getTable(), 'items_id'));
    }

    public function testAFreeActionStillWorksWithoutAnyLink(): void
    {
        $riskId = $this->risk($this->north);
        $id = $this->addAction($riskId, ['description' => 'Action libre', 'status' => 'in_progress']);
        $this->assertNotFalse($id);
        $row = $this->action($id);
        $this->assertSame('', $row['itemtype']);
        $this->assertSame(0, (int) $row['items_id']);
        $this->assertSame('in_progress', $row['status']);
        $this->assertNull(RiskTreatmentItem::describe($row));
    }

    public function testALinkedProjectMirrorsItsProgressAndCountsInTheEffectiveness(): void
    {
        $riskId = $this->risk($this->north);
        $projectId = $this->project($this->north, ['percent_done' => 40, 'plan_end_date' => '2030-01-15']);
        $project = new \Project();
        $this->assertTrue($project->getFromDB($projectId));

        $id = $this->addAction($riskId, [
            'link_kind' => Rules::KIND_PROJECT, 'items_id_' . Rules::KIND_PROJECT => $projectId, 'description' => '',
        ]);
        $this->assertNotFalse($id);
        $row = $this->action($id);
        $this->assertSame('Project', $row['itemtype']);
        $this->assertSame($projectId, (int) $row['items_id']);
        $this->assertSame($project->fields['name'], $row['description'], 'nom du projet repris');
        $this->assertSame('2030-01-15', substr((string) $row['due_date'], 0, 10), 'fin prévue reprise');
        $this->assertSame('in_progress', $row['status']);
        $this->assertNull($row['completion_date']);

        $described = RiskTreatmentItem::describe($row);
        $this->assertNotNull($described);
        $this->assertSame(Rules::KIND_PROJECT, $described['kind']);
        $this->assertSame(40, $described['progress']);
        $this->assertFalse($described['missing']);

        // Le projet se termine : l'action est faite, datée de la fin réelle, et compte dans l'efficacité.
        $this->assertTrue($project->update([
            'id' => $projectId, 'percent_done' => 100, 'real_end_date' => '2026-02-02',
        ]));
        $row = $this->action($id);
        $this->assertSame('done', $row['status']);
        $this->assertSame('2026-02-02', substr((string) $row['completion_date'], 0, 10));
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($riskId));
        $effectiveness = RiskEffectiveness::forRisk($risk->fields);
        $this->assertSame(1, $effectiveness['total']);
        $this->assertSame(1, $effectiveness['done']);

        // Le projet repart : le statut suit, et un statut saisi à la main est ignoré.
        $this->assertTrue($project->update(['id' => $projectId, 'percent_done' => 60]));
        $this->assertSame('in_progress', $this->action($id)['status']);
        $this->assertTrue((new RiskTreatmentAction())->update(['id' => $id, 'status' => 'done']));
        $this->assertSame('in_progress', $this->action($id)['status']);

        // L'export du registre résume le plan avec l'élément lié.
        $summary = RiskTreatmentItem::planSummary($riskId);
        $this->assertStringContainsString($project->fields['name'], $summary);
        $this->assertStringContainsString('60 %', $summary);
    }

    public function testAFinishedProjectStateClosesTheAction(): void
    {
        $stateId = (int) (new \ProjectState())->add(['name' => 'Etat final fictif ' . uniqid(), 'is_finished' => 1]);
        $this->assertGreaterThan(0, $stateId);
        $riskId = $this->risk($this->north);
        $projectId = $this->project($this->north, ['percent_done' => 10, 'projectstates_id' => $stateId]);
        $id = $this->addAction($riskId, ['itemtype' => 'Project', 'items_id' => $projectId]);
        $this->assertNotFalse($id);
        $this->assertSame('done', $this->action($id)['status']);
    }

    public function testAPolicyAndAProcedureFollowTheirLifecycle(): void
    {
        global $DB;

        $riskId = $this->risk($this->north);
        $policyId = $this->policy('policy');
        $procedureId = $this->policy('operating_procedure');

        // La sorte annoncée doit correspondre à la catégorie du texte.
        $this->assertFalse($this->addAction($riskId, [
            'link_kind' => Rules::KIND_PROCEDURE, 'items_id_' . Rules::KIND_PROCEDURE => $policyId,
        ]));
        $this->assertFalse($this->addAction($riskId, [
            'link_kind' => Rules::KIND_POLICY, 'items_id_' . Rules::KIND_POLICY => $procedureId,
        ]));

        $policyAction = $this->addAction($riskId, [
            'link_kind' => Rules::KIND_POLICY, 'items_id_' . Rules::KIND_POLICY => $policyId,
        ]);
        $procedureAction = $this->addAction($riskId, [
            'link_kind' => Rules::KIND_PROCEDURE, 'items_id_' . Rules::KIND_PROCEDURE => $procedureId,
        ]);
        $this->assertNotFalse($policyAction);
        $this->assertNotFalse($procedureAction);
        $this->assertSame('in_progress', $this->action($policyAction)['status'], 'brouillon = en cours');
        $this->assertSame(Rules::KIND_POLICY, RiskTreatmentItem::describe($this->action($policyAction))['kind']);
        $this->assertSame(Rules::KIND_PROCEDURE, RiskTreatmentItem::describe($this->action($procedureAction))['kind']);

        // Approbation (écrite directement : le circuit d'approbation est testé ailleurs).
        $DB->update(Policy::getTable(), [
            'status' => 'approved', 'approval_date' => '2026-03-03', 'next_review_date' => '2026-01-01',
        ], ['id' => $policyId]);
        $row = $this->action($policyAction);
        $this->assertSame('done', $row['status']);
        $this->assertSame('2026-03-03', substr((string) $row['completion_date'], 0, 10));
        $described = RiskTreatmentItem::describe($row);
        $this->assertTrue($described['review_due'], 'revue passée signalée');
        $this->assertSame('2026-01-01', $described['next_review']);

        // Archivage : le texte ne traite plus le risque.
        $DB->update(Policy::getTable(), ['status' => 'archived'], ['id' => $procedureId]);
        $this->assertSame('planned', $this->action($procedureAction)['status']);

        // Un texte supprimé définitivement laisse une action libre, avec sa description.
        $policy = new Policy();
        $this->assertTrue($policy->getFromDB($procedureId));
        $title = (string) $policy->fields['title'];
        $this->assertTrue($policy->delete(['id' => $procedureId], true));
        $row = $this->action($procedureAction);
        $this->assertSame('', $row['itemtype']);
        $this->assertSame(0, (int) $row['items_id']);
        $this->assertSame($title, $row['description']);
    }

    public function testUnknownForeignOrMissingItemsAreRefused(): void
    {
        $riskId = $this->risk($this->north);
        $this->assertFalse($this->addAction($riskId, ['itemtype' => 'Computer', 'items_id' => 1]));
        $this->assertFalse($this->addAction($riskId, ['itemtype' => 'Project', 'items_id' => 999999999]));
        $this->assertFalse($this->addAction($riskId, ['link_kind' => Rules::KIND_PROJECT]));

        // Projet d'une autre entité : invisible de la session, donc refusé.
        $southProject = $this->project($this->south);
        $this->limitTo($this->north);
        $this->assertFalse($this->addAction($riskId, ['itemtype' => 'Project', 'items_id' => $southProject]));
        $this->rootTree();
        $this->assertNotFalse($this->addAction($riskId, ['itemtype' => 'Project', 'items_id' => $southProject]));
    }

    public function testAMissingItemKeepsTheLastStatusAndIsFlagged(): void
    {
        global $DB;

        $riskId = $this->risk($this->north);
        $projectId = $this->project($this->north, ['percent_done' => 30]);
        $id = $this->addAction($riskId, ['itemtype' => 'Project', 'items_id' => $projectId]);
        $this->assertNotFalse($id);
        // Disparition sans passer par le rappel de GLPI (base restaurée, par exemple).
        $DB->delete('glpi_projects', ['id' => $projectId]);
        $row = $this->action($id);
        $this->assertSame('in_progress', $row['status']);
        $described = RiskTreatmentItem::describe($row);
        $this->assertTrue($described['missing']);
        $this->assertSame('', $described['url']);

        // Le rappel de GLPI, lui, libère l'action.
        $projectId = $this->project($this->north, ['percent_done' => 30]);
        $id = $this->addAction($riskId, ['itemtype' => 'Project', 'items_id' => $projectId]);
        $this->assertNotFalse($id);
        $project = new \Project();
        $this->assertTrue($project->getFromDB($projectId));
        RiskTreatmentItem::forgetItem($project);
        $this->assertSame('', $this->action($id)['itemtype']);
    }

    public function testTheInverseTabOnlyListsTheRisksOfTheSessionEntities(): void
    {
        $projectId = $this->project(0, ['is_recursive' => 1, 'percent_done' => 20]);
        $northRisk = $this->risk($this->north);
        $southRisk = $this->risk($this->south);
        $this->assertNotFalse($this->addAction($northRisk, ['itemtype' => 'Project', 'items_id' => $projectId]));
        $this->assertNotFalse($this->addAction($southRisk, ['itemtype' => 'Project', 'items_id' => $projectId]));

        $ids = array_column(RiskTreatmentItem::risksFor('Project', $projectId), 'risk_id');
        sort($ids);
        $expected = [$northRisk, $southRisk];
        sort($expected);
        $this->assertSame($expected, $ids);
        $this->assertSame(2, RiskTreatmentItem::countFor('Project', $projectId));

        $this->limitTo($this->north);
        $rows = RiskTreatmentItem::risksFor('Project', $projectId);
        $this->assertSame([$northRisk], array_column($rows, 'risk_id'));
        $this->assertStringContainsString('ti-', $rows[0]['status_badge_html']);
        $this->assertSame(Risk::getFormURLWithID($northRisk), $rows[0]['risk_url']);

        // Rendu de l'onglet : le risque de l'autre entité n'y est pas.
        $project = new \Project();
        $this->assertTrue($project->getFromDB($projectId));
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($southRisk));
        ob_start();
        $shown = RiskTreatmentItem::displayTabContentForItem($project);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString(Risk::getFormURLWithID($northRisk), $html);
        $this->assertStringNotContainsString($risk->fields['title'], $html);

        // Sans la lecture du registre des risques : ni onglet ni contenu.
        $rights = $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME];
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = 0;
        try {
            $this->assertSame('', (new RiskTreatmentItem())->getTabNameForItem($project));
            $this->assertSame([], RiskTreatmentItem::risksFor('Project', $projectId));
            ob_start();
            $this->assertFalse(RiskTreatmentItem::displayTabContentForItem($project));
            ob_end_clean();
        } finally {
            $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = $rights;
        }
    }

    public function testFreeActionsOfARiskStayEditableAndTheTabIgnoresOtherItemtypes(): void
    {
        $riskId = $this->risk($this->north);
        $id = $this->addAction($riskId, ['description' => 'Action libre']);
        $this->assertNotFalse($id);
        $this->assertTrue((new RiskTreatmentAction())->update(['id' => $id, 'status' => 'done']));
        $this->assertSame('done', $this->action($id)['status']);

        $computer = new \Computer();
        $this->assertSame('', (new RiskTreatmentItem())->getTabNameForItem($computer));
        $this->assertFalse(RiskTreatmentItem::displayTabContentForItem($computer));
    }
}
