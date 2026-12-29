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
use GlpiPlugin\Grcmanager\AiSystemLiteracy;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\AiLiteracyTables as Tables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiLiteracyRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingCycle;
use GlpiPlugin\Grcmanager\TrainingResultsPrivacy;
use Group;
use Group_User;

/**
 * Issue #1891 : formation des utilisateurs d'un système d'IA, sur des personnes fictives. Aucun texte
 * traduit n'est comparé.
 */
final class AiSystemLiteracyTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<string> */
    private array $savedFrameworks = [];
    /** @var array<string, mixed> */
    private array $savedProfile = [];
    private int $group = 0;
    private int $training = 0;
    private AiSystem $system;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        FrameworkConfig::save(array_values(array_unique(
            array_merge($this->savedFrameworks, [FrameworkSelection::AI_ACT])
        )));
        $_SESSION['glpiactiveprofile'][TrainingResultsPrivacy::RIGHT] = READ;

        $this->group = $this->group('Utilisateurs IA fictifs');
        $this->training = (int) (new Training())->add(['title' => 'Bien utiliser l\'IA (fictif)', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $this->training);
        $this->system = new AiSystem();
        $id = (int) $this->system->add(['name' => 'PHPUNIT-AI-1891', 'entities_id' => 0]);
        $this->assertTrue($this->system->getFromDB($id));
    }

    protected function tearDown(): void
    {
        FrameworkConfig::save($this->savedFrameworks);
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        EntityPerimeter::reset();

        parent::tearDown();
    }

    private function group(string $name): int
    {
        $id = (int) (new Group())->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @param array<string, mixed> $extra */
    private function member(string $firstname, int $group, int $entity = 0, array $extra = []): int
    {
        global $DB;

        $user = $this->createTestUser($firstname, 'Fictif1891', $extra);
        $this->assertGreaterThan(0, (int) (new Group_User())->add(['groups_id' => $group, 'users_id' => $user]));
        // Un seul profil, dans l'entité voulue : le profil par défaut de GLPI ne décide pas du test.
        $DB->delete('glpi_profiles_users', ['users_id' => $user]);
        $DB->insert('glpi_profiles_users', [
            'users_id' => $user, 'profiles_id' => 1, 'entities_id' => $entity, 'is_recursive' => 0,
        ]);

        return $user;
    }

    private function complete(int $trainingId, int $userId, string $date): void
    {
        global $DB;

        $DB->updateOrInsert(
            Training::PARTICIPANTS_TABLE,
            ['completion_status' => 'completed', 'completion_date' => $date, 'assessment_result' => 'not_applicable'],
            ['plugin_grcmanager_trainings_id' => $trainingId, 'users_id' => $userId]
        );
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        $id = (int) $this->system->getID();

        return AiSystemLiteracy::followUp([$id], date('Y-m-d'))[$id];
    }

    private function saveDefaults(): void
    {
        AiSystemLiteracy::save($this->system, [
            'groups_user' => [(string) $this->group], 'trainings' => [(string) $this->training],
        ]);
    }

    public function testFollowsTheMembersOfTheGroups(): void
    {
        $operators = $this->group('Exploitants IA fictifs');
        $alice = $this->member('Alice', $this->group);
        $bob = $this->member('Bob', $this->group);
        $this->member('Inactif', $this->group, 0, ['is_active' => 0]);
        (new Group_User())->add(['groups_id' => $operators, 'users_id' => $alice]);
        AiSystemLiteracy::save($this->system, [
            'groups_user' => [$this->group, 99999999], 'groups_operator' => [$operators],
            'trainings'   => [$this->training, 99999999],
        ]);
        // Une session de la formation compte comme la formation.
        $session = (int) (new Training())->add([
            'title' => 'Session fictive', 'entities_id' => 0, 'plugin_grcmanager_trainings_id' => $this->training,
        ]);
        $this->complete($session, $alice, date('Y-m-d'));

        $data = $this->data();
        $this->assertSame([$this->group], array_keys($data['groups'][Rules::ROLE_USER]));
        $this->assertSame([$this->training], array_keys($data['trainings']));
        $this->assertEqualsCanonicalizing([$alice, $bob], array_keys($data['people']));
        $this->assertSame([Rules::ROLE_USER, Rules::ROLE_OPERATOR], $data['people'][$alice]['roles']);
        $this->assertSame(Rules::STATE_TRAINED, $data['people'][$alice]['state']);
        $this->assertSame(Rules::STATE_NONE, $data['people'][$bob]['state']);

        $view = AiSystemLiteracy::view($this->system);
        $this->assertSame(50, $view['summary']['rate']);
        $this->assertCount(1, $view['people']['rows']);
        $this->assertStringContainsString('Bob', $view['people']['rows'][0]['name']);
        // En-tête et une ligne.
        $this->assertCount(2, AiSystemLiteracy::csvRows((int) $this->system->getID()));
    }

    public function testWithoutTheNominativeRightOnlyNumbersAreGiven(): void
    {
        $this->member('Alice', $this->group);
        $this->saveDefaults();
        $id = (int) $this->system->getID();

        foreach ([TrainingResultsPrivacy::RIGHT, Training::RIGHTNAME] as $right) {
            $saved = $_SESSION['glpiactiveprofile'][$right] ?? 0;
            $_SESSION['glpiactiveprofile'][$right] = 0;
            $this->assertFalse(AiSystemLiteracy::canSeeNominative());
            $view = AiSystemLiteracy::view($this->system);
            $this->assertNull($view['people']);
            // Une seule personne : aucun taux, il la désignerait.
            $this->assertTrue($view['summary']['masked']);
            $this->assertNull($view['summary']['rate']);
            $this->assertStringNotContainsString('Fictif1891', (string) json_encode($view));
            ob_start();
            AiSystemLiteracy::displayTabContentForItem($this->system);
            $this->assertStringNotContainsString('Fictif1891', (string) ob_get_clean());
            $this->assertStringNotContainsString(
                'Fictif1891',
                (string) json_encode(AiSystemLiteracy::evidence(AiSystemLiteracy::CONTROL))
            );
            $this->assertNull(AiSystemLiteracy::enrol($this->system, $this->training));
            $_SESSION['glpiactiveprofile'][$right] = $saved;
        }

        // Sans lecture des formations, enregistrer les groupes ne retire pas les formations attendues.
        $_SESSION['glpiactiveprofile'][Training::RIGHTNAME] = 0;
        AiSystemLiteracy::save($this->system, ['groups_user' => []]);
        $data = AiSystemLiteracy::followUp([$id], date('Y-m-d'))[$id];
        $this->assertSame([], $data['groups'][Rules::ROLE_USER]);
        $this->assertSame([$this->training], array_keys($data['trainings']));
    }

    public function testPeopleOutsideTheEntitiesAreCountedNotNamed(): void
    {
        $entity = $this->createTestEntity(0, 'PHPUnit IA Nord');
        $other = $this->createTestEntity(0, 'PHPUnit IA Sud');
        $this->member('Nord', $this->group, $entity);
        $this->member('Sud', $this->group, $other);
        $this->saveDefaults();

        $saved = [];
        $limits = [
            'glpiactive_entity'          => $entity,
            'glpiactiveentities'         => [$entity],
            'glpiactiveentities_string'  => self::entitiesString([$entity]),
            'glpiparententities'         => [0],
        ];
        foreach ($limits as $key => $value) {
            $saved[$key] = $_SESSION[$key] ?? null;
            $_SESSION[$key] = $value;
        }
        try {
            $people = AiSystemLiteracy::view($this->system)['people'];
            $this->assertSame(2, $people['total']);
            $this->assertSame(1, $people['hidden']);
            $this->assertStringContainsString('Nord', $people['rows'][0]['name']);
        } finally {
            foreach ($saved as $key => $value) {
                $_SESSION[$key] = $value;
            }
        }
    }

    public function testEnrolAddsOnlyTheMissingPeopleToTheProgrammeAndItsLastCycle(): void
    {
        $alice = $this->member('Alice', $this->group);
        $bob = $this->member('Bob', $this->group);
        $this->saveDefaults();
        $this->complete($this->training, $alice, date('Y-m-d'));
        $session = TrainingCycle::open($this->training, 2);
        $this->assertGreaterThan(0, $session);

        $this->assertNull(AiSystemLiteracy::enrol($this->system, 99999999));
        $this->assertSame(1, AiSystemLiteracy::enrol($this->system, $this->training));
        $this->assertSame(0, AiSystemLiteracy::enrol($this->system, $this->training));
        $this->assertEqualsCanonicalizing([$alice, $bob], Training::getParticipantIds($this->training));
        $this->assertContains($bob, TrainingCycle::pendingUserIds($session));

        $data = $this->data();
        // La formation déjà faite d'Alice n'est pas effacée par l'inscription de Bob.
        $this->assertSame(Rules::STATE_TRAINED, $data['people'][$alice]['state']);
        $this->assertSame(Rules::STATE_PENDING, $data['people'][$bob]['state']);
        $sources = array_column(MySpaceProvider::items($bob, date('Y-m-d')), 'source');
        $this->assertContains('training', $sources);
    }

    public function testEvidenceCardAndPurge(): void
    {
        $this->member('Alice', $this->group);
        $this->saveDefaults();
        $id = (int) $this->system->getID();

        $this->assertNull(AiSystemLiteracy::evidence('A.5.1'));
        $evidence = AiSystemLiteracy::evidence(AiSystemLiteracy::CONTROL);
        $this->assertNotNull($evidence);
        $rows = array_column($evidence['rows'], null, 'name');
        $this->assertSame(Rules::SYSTEM_INCOMPLETE, $rows['PHPUNIT-AI-1891']['key']);
        $this->assertGreaterThanOrEqual(1, array_sum(array_column(AiSystemLiteracy::statusCard()['data'], 'number')));

        $this->assertTrue((new Training())->delete(['id' => $this->training], true));
        $this->assertSame(0, countElementsInTable(Tables::TRAININGS, ['plugin_grcmanager_aisystems_id' => $id]));
        $this->assertSame(1, countElementsInTable(Tables::GROUPS, ['plugin_grcmanager_aisystems_id' => $id]));
        $this->assertTrue($this->system->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(Tables::GROUPS, ['plugin_grcmanager_aisystems_id' => $id]));

        // Registre désactivé : ni preuve, ni carte.
        FrameworkConfig::save(array_values(array_diff(
            FrameworkConfig::storedEnabled(),
            [FrameworkSelection::AI_ACT, FrameworkSelection::ISO42001, FrameworkSelection::ISO23894]
        )));
        $this->assertNull(AiSystemLiteracy::evidence(AiSystemLiteracy::CONTROL));
        $this->assertSame([], AiSystemLiteracy::statusCard()['data']);
    }
}
