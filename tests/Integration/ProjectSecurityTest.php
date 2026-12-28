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

use Config;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Delegation;
use GlpiPlugin\Grcmanager\Dpia;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\ProjectSecurityTables as Tables;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\ProjectSecurity;
use GlpiPlugin\Grcmanager\ProjectSecurityEvidence;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskTreatmentItem;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationConfig;
use GlpiPlugin\Grcmanager\Services\Delegation\DelegationRules;
use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Group;
use Group_User;
use Project;
use ProjectTask;
use ProjectType;

/**
 * Issue #1868 : sécurité dans les projets GLPI sur une vraie instance. Exemples fictifs ; aucun texte
 * traduit n'est comparé.
 */
final class ProjectSecurityTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];
    private int $entity = 0;
    private int $other = 0;
    private int $cisoGroup = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $keys = [
            'glpiactiveentities', 'glpiactiveentities_string', 'glpiactive_entity', 'glpiparententities',
            'glpiactiveprofile', 'glpiID',
        ];
        foreach ($keys as $key) {
            $this->savedSession[$key] = $_SESSION[$key] ?? null;
        }
        $this->entity = $this->createTestEntity(0, 'PHPUnit Projets Nord');
        $this->other = $this->createTestEntity(0, 'PHPUnit Projets Sud');
        $this->limitTo([$this->entity]);
        $this->cisoGroup = (int) (new Group())->add([
            'name' => 'RSSI fictifs ' . random_int(1000, 9999), 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        AuditTeam::setCisoGroupId($this->cisoGroup);
        Config::setConfigurationValues('plugin:grcmanager', [
            Settings::TYPES => 'null', Settings::QUESTIONS => '', Settings::REQUIREMENTS => '',
        ]);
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
        ProjectSecurityEvidence::reset();
        RiskTreatmentItem::clearCache();

        parent::tearDown();
    }

    /** @param list<int> $entities */
    private function limitTo(array $entities): void
    {
        $_SESSION['glpiactive_entity'] = $entities[0];
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
        $_SESSION['glpiparententities'] = $entities[0] === 0 ? [] : [0];
        EntityPerimeter::reset();
        ProjectSecurityEvidence::reset();
    }

    /** @param array<string, mixed> $extra */
    private function project(array $extra = []): Project
    {
        $id = (int) (new Project())->add($extra + [
            'name' => 'Migration de la messagerie (fictif)', 'entities_id' => $this->entity,
        ]);
        $this->assertGreaterThan(0, $id);
        $project = new Project();
        $this->assertTrue($project->getFromDB($id));

        return $project;
    }

    /** @param array<string, string> $changes */
    private function qualify(Project $project, array $changes = []): ?string
    {
        $answers = array_fill_keys(array_keys(Rules::builtinQuestions()), Rules::NO);
        $answers[Rules::QUESTION_CLASSIFICATION] = 'low';

        return ProjectSecurity::qualify($project, ['answers' => $changes + $answers]);
    }

    private function beCiso(): void
    {
        $this->assertGreaterThan(0, (int) (new Group_User())->add([
            'groups_id' => $this->cisoGroup, 'users_id' => (int) $_SESSION['glpiID'],
        ]));
    }

    private function finishTasks(Project $project): void
    {
        foreach (ProjectSecurity::tasks([$project->getID()])[$project->getID()] ?? [] as $task) {
            $this->assertTrue((new ProjectTask())->update(['id' => $task['id'], 'percent_done' => 100]));
        }
    }

    public function testQualificationNeedsEveryAnswerAndKeepsItsAuthor(): void
    {
        $project = $this->project();
        $this->assertNotNull(ProjectSecurity::qualify($project, ['answers' => [Rules::QUESTION_INTERNET => 'yes']]));
        $this->assertNull(ProjectSecurity::getForProject($project->getID()));

        $this->assertNull($this->qualify($project, [Rules::QUESTION_INTERNET => Rules::YES]));
        $this->assertNull($this->qualify($project, [Rules::QUESTION_PREMISES => Rules::YES]));
        $row = ProjectSecurity::getForProject($project->getID());
        $this->assertSame(Rules::LEVEL_LIGHT, $row['level']);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $row['users_id_qualification']);
        $this->assertNotEmpty($row['date_qualification']);
        $this->assertSame(1, countElementsInTable(Tables::QUALIFICATIONS, ['projects_id' => $project->getID()]));
        $this->assertSame(2, countElementsInTable('glpi_logs', [
            'itemtype' => Project::class, 'items_id' => $project->getID(), 'itemtype_link' => ProjectSecurity::class,
        ]));
    }

    public function testTasksAreCreatedOnRequestAndNeverTwice(): void
    {
        $project = $this->project();
        $count = static fn (): int => countElementsInTable(
            'glpi_projecttasks',
            ['projects_id' => $project->getID()]
        );
        $this->assertIsString(ProjectSecurity::createTasks($project));
        $this->assertNull($this->qualify($project, [Rules::QUESTION_INTERNET => Rules::YES]));
        $this->assertSame(0, $count(), 'aucune tâche sans demande');

        $expected = count(ProjectSecurity::requirementsOf(ProjectSecurity::getForProject($project->getID())));
        $this->assertGreaterThan(3, $expected);
        $this->assertSame($expected, ProjectSecurity::createTasks($project));
        $this->assertSame(0, ProjectSecurity::createTasks($project));
        $this->assertSame($expected, $count());

        // Une tâche supprimée est de nouveau à planifier ; les autres ne sont pas recréées.
        $tasks = ProjectSecurity::tasks([$project->getID()])[$project->getID()];
        $this->assertTrue((new ProjectTask())->delete(['id' => $tasks['hardening']['id']], true));
        $this->assertSame(1, ProjectSecurity::createTasks($project));
        $this->assertSame($expected, $count());

        // Une tâche déplacée vers un autre projet ne satisfait plus l'exigence.
        global $DB;
        $moved = ProjectSecurity::tasks([$project->getID()])[$project->getID()]['hardening']['id'];
        $DB->update('glpi_projecttasks', ['projects_id' => $this->project()->getID()], ['id' => $moved]);
        $this->assertArrayNotHasKey('hardening', ProjectSecurity::tasks([$project->getID()])[$project->getID()]);
    }

    public function testOnlyTheCisoSignsWithRequirementsMetAndAnswersAreThenFrozen(): void
    {
        $project = $this->project();
        $id = $project->getID();
        $this->assertNull($this->qualify($project, [Rules::QUESTION_PREMISES => Rules::YES]));
        ProjectSecurity::createTasks($project);
        $sign = static fn (string $gate, string $decision, string $why = ''): ?string
            => ProjectSecurity::sign($project, $gate, $decision, $why);

        // Super-administrateur, mais pas membre du groupe RSSI.
        $this->assertNotNull($sign(Rules::GATE_FRAMING, Rules::DECISION_APPROVED));
        $this->assertNotNull($sign(Rules::GATE_FRAMING, Rules::DECISION_REJECTED, 'Motif'));
        $this->beCiso();
        $this->assertNotNull($sign(Rules::GATE_FRAMING, Rules::DECISION_APPROVED), 'tâches non terminées');
        $this->assertNotNull($sign(Rules::GATE_GO_LIVE, Rules::DECISION_RESERVED, 'Motif'), 'jalon suivant');
        $this->assertSame([], ProjectSecurity::decisionRows([$id]));
        $this->assertSame([], ProjectSecurityEvidence::awaiting((int) $_SESSION['glpiID']));

        $this->finishTasks($project);
        $this->assertSame([$id], array_column(ProjectSecurityEvidence::awaiting((int) $_SESSION['glpiID']), 'id'));
        $this->assertNull($sign(Rules::GATE_FRAMING, Rules::DECISION_APPROVED));
        $row = ProjectSecurity::decisionRows([$id])[$id][0];
        $this->assertSame([(int) $_SESSION['glpiID'], 0], [(int) $row['users_id'], (int) $row['users_id_holder']]);
        $this->assertNotEmpty($row['date_creation']);
        $this->assertNotNull($this->qualify($project), 'réponses figées après un visa');
        $this->assertNotNull($sign(Rules::GATE_FRAMING, Rules::DECISION_REJECTED, 'Motif'), 'déjà visé');

        // Rouvrir garde la décision d'origine.
        $this->assertNull(ProjectSecurity::reopen($project, Rules::GATE_FRAMING));
        $this->assertCount(2, ProjectSecurity::decisionRows([$id])[$id]);
        $this->assertNull($this->qualify($project));
    }

    public function testTheSubstituteOfAnAbsentCisoSignsAndBothNamesAreKept(): void
    {
        global $DB;

        $holder = $this->createTestUser('Vera', 'Rssi');
        (new Group_User())->add(['groups_id' => $this->cisoGroup, 'users_id' => $holder]);
        // Seulement l'autre entité : GLPI donne un profil par défaut à la création du compte.
        $DB->delete('glpi_profiles_users', ['users_id' => $holder]);
        $DB->insert('glpi_profiles_users', [
            'users_id' => $holder, 'profiles_id' => 4, 'entities_id' => $this->other, 'is_recursive' => 0,
        ]);
        $DB->update('glpi_users', [
            'substitution_start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
            'substitution_end_date'   => date('Y-m-d H:i:s', strtotime('+7 days')),
        ], ['id' => $holder]);
        $me = (int) $_SESSION['glpiID'];
        $DB->insert('glpi_validatorsubstitutes', ['users_id' => $holder, 'users_id_substitute' => $me]);
        DelegationConfig::save([DelegationRules::TYPE_PROJECT_SIGNOFF]);

        $project = $this->project();
        $this->assertNull($this->qualify($project, [Rules::QUESTION_PREMISES => Rules::YES]));
        ProjectSecurity::createTasks($project);
        $this->finishTasks($project);
        // Le titulaire n'a pas accès à l'entité du projet : son suppléant ne décide pas à sa place.
        $this->assertNull(ProjectSecurity::signerFor($project, $me));
        $DB->insert('glpi_profiles_users', [
            'users_id' => $holder, 'profiles_id' => 4, 'entities_id' => $this->entity, 'is_recursive' => 0,
        ]);
        $this->assertSame($holder, ProjectSecurity::signerFor($project, $me));
        $this->assertContains('project_signoff', array_column(MySpaceProvider::items($me, date('Y-m-d')), 'source'));

        $this->assertNull(ProjectSecurity::sign($project, Rules::GATE_FRAMING, Rules::DECISION_APPROVED, ''));
        $row = ProjectSecurity::decisionRows([$project->getID()])[$project->getID()][0];
        $this->assertSame([$me, $holder], [(int) $row['users_id'], (int) $row['users_id_holder']]);
        $this->assertSame(1, countElementsInTable(Delegation::TABLE, [
            'decision_type'   => DelegationRules::TYPE_PROJECT_SIGNOFF, 'items_id' => $project->getID(),
            'users_id_holder' => $holder, 'users_id_substitute' => $me,
        ]));

        DelegationConfig::save([DelegationRules::TYPE_POLICY_APPROVAL]);
        $this->assertNull(ProjectSecurity::signerFor($project, $me), 'type de décision non délégable');
        $this->assertNotNull(ProjectSecurity::reopen($project, Rules::GATE_FRAMING));
    }

    public function testRiskAndDpiaAreCreatedOnceInTheEntityOfTheProject(): void
    {
        $project = $this->project();
        $input = ['title' => 'Fuite pendant la migration', 'probability' => 'possible', 'impact' => 'high'];
        $this->assertIsString(ProjectSecurity::createRisk($project, ['impact' => 'wrong'] + $input));
        $first = ProjectSecurity::createRisk($project, $input);
        $this->assertIsArray($first);
        $this->assertTrue($first['created']);
        $risk = new Risk();
        $this->assertTrue($risk->getFromDB($first['id']));
        $this->assertSame($this->entity, (int) $risk->fields['entities_id']);
        RiskTreatmentItem::clearCache();
        $linked = RiskTreatmentItem::risksFor(Project::class, $project->getID());
        $this->assertSame([$first['id']], array_map('intval', array_column($linked, 'risk_id')));
        $again = ProjectSecurity::createRisk($project, ['title' => ' fuite pendant la MIGRATION '] + $input);
        $this->assertSame(['id' => $first['id'], 'created' => false], $again);

        // AIPD : refusée tant que la qualification ne parle pas de données personnelles.
        $this->assertNull($this->qualify($project));
        $this->assertIsString(ProjectSecurity::createDpia($project));
        $this->assertNull($this->qualify($project, [Rules::QUESTION_PERSONAL_DATA => Rules::YES]));
        $dpia = ProjectSecurity::createDpia($project);
        $this->assertIsArray($dpia);
        $this->assertTrue($dpia['created']);
        $this->assertNotNull(Dpia::forActivity($dpia['id']));
        $this->assertSame(['id' => $dpia['id'], 'created' => false], ProjectSecurity::createDpia($project));
        $this->assertSame(1, countElementsInTable(ProcessingActivity::getTable(), [
            'entities_id' => $this->entity, 'name' => $project->fields['name'],
        ]));
    }

    public function testHiddenLinkedItemIsNeitherNamedNorReplaced(): void
    {
        $project = $this->project();
        $this->assertNull($this->qualify($project, [Rules::QUESTION_ONLINE_SERVICE => Rules::YES]));
        $appliance = static fn (int $entity): int => (int) (new \Appliance())->add([
            'name' => 'Service en ligne ' . $entity, 'entities_id' => $entity,
        ]);
        $this->limitTo([$this->entity, $this->other]);
        $hidden = $appliance($this->other);
        $visible = $appliance($this->entity);
        $this->assertNull(ProjectSecurity::saveLinks($project, ['appliances_id' => $hidden]));
        $this->limitTo([$this->entity]);

        $link = ProjectSecurity::viewData($project)['links'][0];
        $this->assertSame([true, false, ''], [$link['hidden'], $link['editable'], $link['name']]);
        $this->assertNull(ProjectSecurity::saveLinks($project, ['appliances_id' => $visible]));
        $row = ProjectSecurity::getForProject($project->getID());
        $this->assertSame($hidden, (int) $row['appliances_id']);

        $second = $this->project();
        $this->assertNull($this->qualify($second, [Rules::QUESTION_ONLINE_SERVICE => Rules::YES]));
        $this->assertNotNull(ProjectSecurity::saveLinks($second, ['appliances_id' => $hidden]));
        $this->assertNull(ProjectSecurity::saveLinks($second, ['appliances_id' => $visible]));
    }

    public function testEvidenceCountsVisibleProjectsInScopeOnly(): void
    {
        $this->assertNull(ProjectSecurityEvidence::evidence('A.5.9'));
        $type = (int) (new ProjectType())->add(['name' => 'Informatique fictive']);
        $scope = ['projecttypes_id' => $type];
        Config::setConfigurationValues('plugin:grcmanager', [Settings::TYPES => (string) json_encode([$type])]);
        $this->project();                                                          // autre type
        $this->project($scope + ['date' => date('Y-m-d H:i:s', strtotime('-2 years'))]); // trop ancien
        $this->project($scope + ['is_template' => 1, 'template_name' => 'Modele']);
        $this->limitTo([$this->entity, $this->other]);
        $this->project(['entities_id' => $this->other] + $scope);                  // autre entité
        $this->limitTo([$this->entity]);
        $open = $this->project($scope);
        $late = $this->project($scope + ['percent_done' => 100]);
        $this->assertNull($this->qualify($late, [Rules::QUESTION_PREMISES => Rules::YES]));

        ProjectSecurityEvidence::reset();
        $evidence = ProjectSecurityEvidence::evidence(ProjectSecurityEvidence::CONTROL_CODE);
        $this->assertSame([2, 1, 50], [
            $evidence['indicators']['total'], $evidence['indicators']['qualified'], $evidence['indicators']['rate'],
        ]);
        $this->assertSame(1, $evidence['indicators']['counts'][Rules::STATE_MISSING]);
        $this->assertSame(1, $evidence['indicators']['counts'][Rules::STATE_NOT_QUALIFIED]);
        $this->assertCount(2, $evidence['rows']);
        $this->assertSame(50, ProjectSecurityEvidence::rateCard()['number']);
        $this->assertSame(1, ProjectSecurityEvidence::missingCard()['number']);
        $this->assertSame(1.0, ProjectSecurityEvidence::missingCount([$this->entity]));
        $this->assertSame(0.0, ProjectSecurityEvidence::missingCount([$this->other]));
        $this->assertNull(ProjectSecurityEvidence::missingCount([]));

        // Sans le droit de voir tous les projets, ceux dont la personne n'est pas acteur sont exclus.
        $_SESSION['glpiactiveprofile']['project'] = Project::READMY;
        ProjectSecurityEvidence::reset();
        $limited = ProjectSecurityEvidence::evidence(ProjectSecurityEvidence::CONTROL_CODE);
        $this->assertSame(0, $limited['indicators']['total']);
        $_SESSION['glpiactiveprofile']['project'] = 0;
        ProjectSecurityEvidence::reset();
        $this->assertNull(ProjectSecurityEvidence::evidence(ProjectSecurityEvidence::CONTROL_CODE));
        $this->assertSame(0, ProjectSecurityEvidence::missingCard()['number']);
        $this->assertSame('', (new ProjectSecurity())->getTabNameForItem($open));
    }

    public function testTabNeedsBothRightsAndTheEntity(): void
    {
        $project = $this->project(['name' => 'Projet & essai']);
        $shown = static function () use ($project): bool {
            ob_start();
            $result = ProjectSecurity::displayTabContentForItem($project);
            $html = (string) ob_get_clean();

            return $result && str_contains($html, 'id="grc-project-security"');
        };
        $this->assertTrue($shown());
        $this->assertNull($this->qualify($project, [
            Rules::QUESTION_CLASSIFICATION => 'high', Rules::QUESTION_PERSONAL_DATA => Rules::YES,
        ]));
        $this->beCiso();
        $this->assertTrue($shown());

        $this->limitTo([$this->other]);
        $this->assertFalse($shown());
        $this->limitTo([$this->entity]);
        $_SESSION['glpiactiveprofile'][ProjectSecurity::RIGHTNAME] = 0;
        $this->assertFalse($shown());
    }

    public function testPurgedProjectLeavesNothingBehindButItsRisk(): void
    {
        $project = $this->project();
        $this->beCiso();
        $this->assertNull($this->qualify($project, [Rules::QUESTION_PREMISES => Rules::YES]));
        ProjectSecurity::createTasks($project);
        $this->finishTasks($project);
        $this->assertNull(ProjectSecurity::sign($project, Rules::GATE_FRAMING, Rules::DECISION_APPROVED, ''));
        $risk = ProjectSecurity::createRisk($project, [
            'title' => 'Risque conservé', 'probability' => 'possible', 'impact' => 'high',
        ]);
        $id = $project->getID();
        $tables = [Tables::QUALIFICATIONS, Tables::DECISIONS, Tables::TASKS];
        foreach ($tables as $table) {
            $this->assertGreaterThan(0, countElementsInTable($table, ['projects_id' => $id]));
        }
        $this->assertTrue($project->delete(['id' => $id], true));
        foreach ($tables as $table) {
            $this->assertSame(0, countElementsInTable($table, ['projects_id' => $id]));
        }
        $this->assertTrue((new Risk())->getFromDB($risk['id']));
    }

    public function testSettingsAreSavedCleanedAndRemoved(): void
    {
        $post = ['types' => ['0'], 'questions' => [], 'requirements' => []];
        foreach (Settings::questionLabels() as $key => $label) {
            $post['questions'][$key] = ['label' => $label, 'level' => Rules::LEVEL_LIGHT, 'active' => '1'];
        }
        foreach (Settings::requirements() as $key => $row) {
            $post['requirements'][$key] = ['label' => '', 'when' => $row['when'], 'gate' => $row['gate']];
        }
        $post['questions']['new_1'] = ['label' => 'Sous-traitance étrangère ?', 'level' => Rules::LEVEL_FULL];
        $post['questions']['new_2'] = ['label' => ''];
        Settings::save($post);

        $this->assertSame([0], Settings::types());
        $added = array_values(array_filter(
            array_keys(Settings::questions()),
            static fn (string $key): bool => str_starts_with($key, Rules::CUSTOM_PREFIX)
        ));
        $this->assertCount(1, $added);
        $this->assertTrue(Settings::questions()[$added[0]]['active'], 'une question ajoutée est posée');
        $this->assertSame(Rules::LEVEL_LIGHT, Settings::questions()[Rules::QUESTION_INTERNET]['level']);
        $this->assertSame([], array_filter(Settings::requirements(), static fn (array $row): bool => $row['active']));

        $post['questions'][$added[0]] = ['label' => ''];
        unset($post['questions']['new_1']);
        Settings::save(['all_types' => '1'] + $post);
        $this->assertNull(Settings::types());
        $this->assertArrayNotHasKey($added[0], Settings::questions());
    }
}
