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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\DesignProject;
use GlpiPlugin\Grcmanager\Feature\DesignProjectFeature;
use GlpiPlugin\Grcmanager\Install\DesignProjectTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Section\QualitySection;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Quality\DesignProjectRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Project;

/**
 * Issue #1690 : registre de conception et développement (ISO 9001, 8.3). Droit de la rubrique
 * « Qualité », accès à ISO 9001 et norme active exigés ensemble ; étapes faites avant « terminé » ;
 * enregistrements (revues, vérifications, validations, modifications) contrôlés ; projet GLPI lisible,
 * onglet du projet et oubli à la purge ; non-conformité créée une seule fois et rattachée à ISO 9001 ;
 * entités ; purge des enregistrements. Données fictives ; aucun libellé comparé.
 */
final class DesignProjectTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $this->grant([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    /**
     * Session : droits complets de la rubrique, de la norme, des non-conformités et des projets,
     * modifiés par $override.
     *
     * @param array<string, int> $override
     */
    private function grant(array $override): void
    {
        $_SESSION['glpiactiveprofile'] = $override + [
            SectionRights::QUALITY     => ALLSTANDARDRIGHT,
            StandardRights::ISO9001    => READ,
            StandardRights::ISO27001   => READ,
            SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT,
            Project::$rightname        => ALLSTANDARDRIGHT | Project::READALL,
        ] + $_SESSION['glpiactiveprofile'];
    }

    /** @param array<string, mixed> $input */
    private function newDesign(array $input = []): DesignProject
    {
        $item = new DesignProject();
        $id = (int) $item->add($input + ['name' => 'Portail client fictif 1690', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function newProject(string $name = 'Projet fictif 1690'): Project
    {
        $project = new Project();
        $id = (int) $project->add(['name' => $name, 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($project->getFromDB($id));

        return $project;
    }

    /** @param array<string, mixed> $input */
    private function record(DesignProject $design, string $kind, array $input = []): int
    {
        return DesignProject::addRecord($design, $input + [
            'kind' => $kind, 'record_date' => CalibrationPlan::today(), 'summary' => 'Compte rendu fictif',
            'result' => Rules::RESULT_CONFORM,
        ]);
    }

    public function testQualityRightStandardAccessAndActiveStandardAreAllRequired(): void
    {
        $design = $this->newDesign();
        $project = $this->newProject();
        $this->assertTrue(DesignProject::canView());
        $this->assertTrue(DesignProject::canCreate());
        $this->assertNotSame('', (new DesignProject())->getTabNameForItem($project));
        $this->assertNotSame('', (new DesignProject())->getTabNameForItem($design));
        $this->assertArrayHasKey('grcmanager_design_projects_open', DesignProjectFeature::dashboardCards());
        $this->assertGreaterThanOrEqual(1, DesignProject::openCard()['number']);
        ActiveStandards::checkFor(DesignProject::class);
        $this->assertTrue(QualitySection::enabled());
        $menu = CalibrationPlan::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertArrayHasKey(DesignProject::class, $menu['options']);
        $this->assertArrayHasKey(DesignProject::class, DesignProjectFeature::menuPages()[CalibrationPlan::class]);

        // Sans le droit de la rubrique.
        $this->grant([SectionRights::QUALITY => 0]);
        $this->assertFalse(DesignProject::canView());
        $this->assertSame('', (new DesignProject())->getTabNameForItem($project));
        $this->assertFalse(DesignProject::displayTabContentForItem($project));
        $this->assertSame([], DesignProjectFeature::dashboardCards());
        $this->assertSame(0, DesignProject::openCard()['number']);
        $this->assertSame([], DesignProject::forProject((int) $project->getID()));

        // Sans l'accès à ISO 9001.
        $this->grant([StandardRights::ISO9001 => 0]);
        $this->assertFalse(DesignProject::canView());
        $this->assertFalse(DesignProject::canCreate());
        $this->assertEmpty(DesignProject::getMenuContent());
        try {
            ActiveStandards::checkFor(DesignProject::class);
            $this->fail('Sans accès à la norme, la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
        }

        // Norme ISO 9001 inactive : rien n'apparaît, même avec tous les droits.
        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(DesignProject::canView());
        $this->assertSame([], DesignProjectFeature::dashboardCards());
        $this->assertSame('', (new DesignProject())->getTabNameForItem($project));
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(DesignProject::class);
    }

    public function testTheDesignCannotBeCompletedBeforeEveryStep(): void
    {
        $item = new DesignProject();
        $this->assertFalse($item->add(['name' => '  ', 'entities_id' => 0]), 'Produit ou service obligatoire.');
        $this->assertFalse($item->add([
            'name' => 'Dates inversees', 'start_date' => '2026-03-01', 'target_date' => '2026-02-01',
        ]));
        $this->assertFalse($item->add(['name' => 'Termine direct', 'status' => Rules::STATUS_COMPLETED]));

        $design = $this->newDesign(['status' => 'bogus', 'start_date' => 'pas une date']);
        $this->assertSame(Rules::STATUS_PLANNING, $design->fields['status']);
        $this->assertNull($design->fields['start_date']);
        $id = (int) $design->getID();
        $this->assertTrue($design->update([
            'id' => $id, 'status' => Rules::STATUS_IN_PROGRESS, 'planned_stages' => 'Maquette puis prototype',
            'inputs' => 'Exigences fictives', 'outputs' => 'Specifications fictives',
        ]));
        $this->assertFalse($design->update(['id' => $id, 'status' => Rules::STATUS_COMPLETED]));

        // Enregistrements contrôlés.
        $this->assertSame(0, DesignProject::addRecord($design, ['kind' => 'audit', 'summary' => 'x']));
        $this->assertSame(0, $this->record($design, Rules::KIND_REVIEW, ['summary' => ' ']));
        $this->assertSame(0, $this->record($design, Rules::KIND_REVIEW, ['record_date' => '2999-01-01']));
        $this->assertSame(0, $this->record($design, Rules::KIND_REVIEW, ['result' => Rules::RESULT_NOT_CONFORM]));
        $this->assertSame(0, $this->record($design, Rules::KIND_CHANGE), 'Modification sans personne qui autorise.');
        $this->assertGreaterThan(0, $this->record($design, Rules::KIND_CHANGE, ['users_id_decision' => 2]));
        $this->assertGreaterThan(0, $this->record($design, Rules::KIND_REVIEW, [
            'result' => Rules::RESULT_ACTIONS, 'actions' => 'Revoir le parcours fictif',
        ]));
        $this->assertGreaterThan(0, $this->record($design, Rules::KIND_VERIFICATION));
        $this->assertGreaterThan(0, $this->record($design, Rules::KIND_VALIDATION, [
            'result' => Rules::RESULT_NOT_CONFORM, 'actions' => 'Corriger le prototype',
        ]));
        $completed = ['id' => $id, 'status' => Rules::STATUS_COMPLETED];
        $this->assertFalse($design->update($completed), 'Validation non conforme.');
        $validation = $this->record($design, Rules::KIND_VALIDATION);
        $this->assertGreaterThan(0, $validation);
        $records = DesignProject::records($id);
        $this->assertCount(5, $records);
        $change = array_values(array_filter(
            $records,
            static fn (array $row): bool => $row['kind'] === Rules::KIND_CHANGE
        ));
        $this->assertSame('', $change[0]['result'], 'Une modification n\'a pas de résultat.');
        $this->assertTrue($design->update(['id' => $id, 'status' => Rules::STATUS_COMPLETED]));
        $this->assertSame(100, DesignProject::describe($design->fields)['progress']);

        // Suppression d'un enregistrement, limitée au dossier.
        $other = $this->newDesign(['name' => 'Autre dossier fictif']);
        DesignProject::deleteRecord($other, $validation);
        $this->assertCount(5, DesignProject::records($id));
        $this->assertTrue(DesignProject::deleteRecord($design, $validation));
        $this->assertCount(4, DesignProject::records($id));
        $this->assertFalse(DesignProject::deleteRecord($design, 0));

        // L'onglet des enregistrements s'affiche (gabarit compilé).
        ob_start();
        $this->assertTrue(DesignProject::displayTabContentForItem($design));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-design-records', $html);
        $this->assertStringContainsString('Revoir le parcours fictif', $html);
        $this->assertStringContainsString('add_record', $html);

        // Purge : les enregistrements partent avec le dossier.
        $this->assertTrue($design->delete(['id' => $id], true));
        $this->assertSame([], DesignProject::records($id));
        global $DB;
        $left = $DB->request(['FROM' => DesignProjectTables::RECORDS, 'WHERE' => [DesignProject::FK => $id]]);
        $this->assertSame(0, count($left));
    }

    public function testTheGlpiProjectIsCheckedShownAndForgottenOnPurge(): void
    {
        $project = $this->newProject();
        $projectId = (int) $project->getID();
        $design = $this->newDesign(['projects_id' => $projectId]);
        $this->assertSame($projectId, (int) $design->fields['projects_id']);
        $linked = DesignProject::linkedProject($projectId);
        $this->assertNotNull($linked);
        $this->assertStringContainsString((string) $projectId, $linked['url']);
        $this->assertSame([(int) $design->getID()], array_column(DesignProject::forProject($projectId), 'id'));

        // Onglet du projet GLPI, avec le bouton d'ouverture d'un dossier prérempli.
        ob_start();
        $this->assertTrue(DesignProject::displayTabContentForItem($project));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-design-project-tab', $html);
        $this->assertStringContainsString('projects_id=' . $projectId, $html);

        // Fiche nouvelle préremplie depuis le projet (gabarit compilé).
        ob_start();
        (new DesignProject())->showForm(-1, ['projects_id' => $projectId]);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-design-steps', $html);
        $this->assertStringContainsString('Projet fictif 1690', $html);

        // Projet non lisible : refusé.
        $this->grant([Project::$rightname => 0]);
        $this->assertNull(DesignProject::linkedProject($projectId));
        $this->assertFalse((new DesignProject())->add(['name' => 'Sans droit projet', 'projects_id' => $projectId]));
        $this->grant([]);

        // Projet supprimé définitivement : le dossier reste, sans lien.
        $this->assertTrue($project->delete(['id' => $projectId], true));
        DesignProject::forgetProject($project);
        $this->assertTrue($design->getFromDB((int) $design->getID()));
        $this->assertSame(0, (int) $design->fields['projects_id']);
        DesignProject::forgetProject(new Nonconformity());
    }

    public function testANonconformityIsCreatedOnceAndAttachedToIso9001(): void
    {
        $design = $this->newDesign(['users_id_manager' => 2]);
        $this->assertGreaterThan(0, $this->record($design, Rules::KIND_VERIFICATION, [
            'result' => Rules::RESULT_NOT_CONFORM, 'summary' => 'Essai de charge fictif rate', 'actions' => 'Optimiser',
        ]));
        $this->assertTrue($design->canCreateNonconformity());
        $ncId = $design->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame($ncId, (int) $design->fields['nonconformities_id']);
        $this->assertSame([StandardRules::ISO9001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(DesignProject::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertFalse($design->canCreateNonconformity());
        $this->assertSame(0, $design->createNonconformity(), 'Une seule non-conformité.');

        // La fiche s'affiche avec la non-conformité liée.
        ob_start();
        $design->showForm((int) $design->getID());
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('nonconformities_id', $html);
        $this->assertStringContainsString('Portail client fictif 1690', $html);

        // Sans le droit de créer une non-conformité, rien n'est créé.
        $other = $this->newDesign();
        $this->grant([SectionRights::IMPROVEMENT => READ]);
        $this->assertFalse($other->canCreateNonconformity());
        $this->assertSame(0, $other->createNonconformity());
    }

    public function testTheListIsLimitedToTheEntitiesOfTheSession(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1690 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1690 B ' . bin2hex(random_bytes(3)));
        $this->newDesign(['name' => 'Conception A', 'entities_id' => $entityA]);
        $this->newDesign(['name' => 'Conception B', 'entities_id' => $entityB]);

        $both = DesignProject::counts()[Rules::STATUS_PLANNING];
        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $this->assertSame(1, DesignProject::counts()[Rules::STATUS_PLANNING]);
        $this->assertLessThan($both, DesignProject::counts()[Rules::STATUS_PLANNING]);

        ob_start();
        DesignProject::showOverview();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-design-projects', $html);
        $this->assertStringContainsString('criteria', DesignProject::listUrl(Rules::STATUS_PLANNING));
        $this->assertStringNotContainsString('criteria', DesignProject::listUrl());
    }

    public function testSearchOptionsAndDisplayValues(): void
    {
        $ids = array_column((new DesignProject())->rawSearchOptions(), 'id');
        foreach ([1, 2, DesignProject::SEARCH_STATUS, 7, 8, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $status = DesignProject::getSpecificValueToDisplay('status', ['status' => Rules::STATUS_COMPLETED]);
        $this->assertStringContainsString('bg-green-subtle', $status);
        $this->assertSame(count(Rules::STATUSES), count(DesignProject::statusLabels()));
        $this->assertSame(count(Rules::KINDS), count(DesignProject::kindLabels()));
        $this->assertSame(count(Rules::RESULTS), count(DesignProject::resultLabels()));
        $this->assertSame(count(Rules::STEPS), count(DesignProject::stepLabels()));
        $this->assertArrayHasKey('designproject', DesignProjectFeature::pageHelp());
        $this->assertSame('ti ti-bulb', DesignProject::getIcon());
        $this->assertContains(DesignProject::class, DesignProjectTables::pluginClasses());
    }
}
