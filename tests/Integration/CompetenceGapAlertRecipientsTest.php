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

use GlpiPlugin\Grcmanager\Competence;
use GlpiPlugin\Grcmanager\CompetenceGapAlert;
use GlpiPlugin\Grcmanager\CompetenceMatrix;
use GlpiPlugin\Grcmanager\IsmsFunction;
use GlpiPlugin\Grcmanager\SectionRights;
use NotificationTarget;
use Profile;
use Profile_User;
use User;

/**
 * Issue #1557 : l'alerte des écarts de compétence ne part qu'à un destinataire qui lit la rubrique
 * « Personnes et sensibilisation » et les utilisateurs dans chacune des entités des fonctions
 * concernées. Un profil qui n'a ces droits que dans une sous-entité ne reçoit plus les personnes des
 * autres entités. Aucune assertion ne dépend de la langue.
 */
final class CompetenceGapAlertRecipientsTest extends GrcmanagerIntegrationTestCase
{
    private function readerProfile(): int
    {
        global $DB;

        $profileId = (int) (new Profile())->add([
            'name'      => 'PHPUnit 1557 personnes ' . bin2hex(random_bytes(3)),
            'interface' => 'central',
        ]);
        foreach ([SectionRights::PEOPLE, User::$rightname] as $right) {
            $DB->updateOrInsert('glpi_profilerights', ['rights' => READ], [
                'profiles_id' => $profileId,
                'name'        => $right,
            ]);
        }

        return $profileId;
    }

    /**
     * @param list<int> $entities
     */
    private function recipient(string $firstname, int $profileId, array $entities): int
    {
        global $DB;

        $usersId = $this->createTestUser($firstname, 'Destinataire1557');
        $DB->delete(Profile_User::getTable(), ['users_id' => $usersId]);
        foreach ($entities as $entityId) {
            (new Profile_User())->add([
                'users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => $entityId, 'is_recursive' => 0,
            ]);
        }

        return $usersId;
    }

    /**
     * @param list<array<string, mixed>> $gaps
     */
    private function alert(array $gaps): CompetenceGapAlert
    {
        $alert = new CompetenceGapAlert();
        $id = (int) $alert->add([
            'entities_id' => 0,
            'users_id'    => 0,
            'gaps'        => json_encode($gaps),
            'total'       => count($gaps),
            'is_sent'     => 1,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($alert->getFromDB($id));

        return $alert;
    }

    private function receives(CompetenceGapAlert $alert, int $usersId): bool
    {
        $target = NotificationTarget::getInstance($alert, CompetenceGapAlert::EVENT);
        $this->assertNotFalse($target);

        return (bool) $target->validateSendTo(CompetenceGapAlert::EVENT, ['users_id' => $usersId]);
    }

    public function testRecipientNeedsTheRightsInEveryEntityOfTheAlert(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1557 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1557 B ' . bin2hex(random_bytes(3)));
        $profile = $this->readerProfile();
        $onlyB = $this->recipient('Bruno', $profile, [$entityB]);
        $both = $this->recipient('Carla', $profile, [$entityA, $entityB]);

        $alert = $this->alert([
            ['person' => 2, 'competence_id' => 1, 'level' => 2, 'trainings' => [], 'entities' => [$entityA]],
            ['person' => 3, 'competence_id' => 1, 'level' => 2, 'trainings' => [], 'entities' => [$entityB]],
        ]);
        $this->assertSame([min($entityA, $entityB), max($entityA, $entityB)], $alert->perimeter());
        $this->assertFalse($this->receives($alert, $onlyB), 'Droits dans une seule des entités citées.');
        $this->assertTrue($this->receives($alert, $both), 'Droits dans chacune des entités citées.');

        // Alerte qui ne cite que l'entité B : le profil de B la reçoit.
        $alertB = $this->alert([
            ['person' => 3, 'competence_id' => 1, 'level' => 2, 'trainings' => [], 'entities' => [$entityB]],
        ]);
        $this->assertSame([$entityB], $alertB->perimeter());
        $this->assertTrue($this->receives($alertB, $onlyB));
    }

    public function testAnAlertWithoutEntitiesNeedsTheRightsEverywhere(): void
    {
        $entityB = $this->createTestEntity(0, 'PHPUnit 1557 ancienne ' . bin2hex(random_bytes(3)));
        $profile = $this->readerProfile();
        $onlyB = $this->recipient('Bruno', $profile, [$entityB]);

        // Alerte enregistrée avant la correction : aucune entité connue, toutes les entités exigées.
        $alert = $this->alert([['person' => 2, 'competence_id' => 1, 'level' => 2, 'trainings' => []]]);
        $perimeter = $alert->perimeter();
        $this->assertContains(0, $perimeter);
        $this->assertContains($entityB, $perimeter);
        $this->assertFalse($this->receives($alert, $onlyB));
        $this->assertSame($perimeter, $this->alert([])->perimeter(), 'Aucun écart : toutes les entités.');

        // Profil récursif à la racine : droits partout, l'alerte est reçue.
        $root = $this->createTestUser('Rita', 'Racine1557');
        (new Profile_User())->add([
            'users_id' => $root, 'profiles_id' => $profile, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $this->assertTrue($this->receives($alert, $root));
    }

    public function testGapsCarryTheEntitiesOfTheirFunctions(): void
    {
        global $DB;

        $DB->delete(CompetenceGapAlert::getTable(), ['id' => ['>', 0]]);
        $entityA = $this->createTestEntity(0, 'PHPUnit 1557 fonction ' . bin2hex(random_bytes(3)));
        $person = $this->createTestUser('Paul', 'Porteur1557');
        (new Profile_User())->add([
            'users_id' => $person, 'profiles_id' => 1, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $competence = (int) (new Competence())->add([
            'name' => 'PHPUnit 1557 compétence', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $function = new IsmsFunction();
        $functionId = (int) $function->add([
            'name' => 'PHPUnit 1557 fonction', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $this->assertGreaterThan(0, $functionId);
        $function->update(['id' => $functionId, '_add_users_id' => $person]);
        $function->update(['id' => $functionId, '_add_competences_id' => $competence, '_add_level' => 2]);
        // Fonction rangée ensuite dans l'entité A (créée après l'ouverture de la session de test).
        $DB->update(IsmsFunction::getTable(), ['entities_id' => $entityA], ['id' => $functionId]);

        $this->assertGreaterThanOrEqual(1, CompetenceGapAlert::runAlerts());
        $last = $DB->request(['FROM' => CompetenceGapAlert::getTable(), 'ORDER' => 'id DESC', 'LIMIT' => 1])->current();
        $alert = new CompetenceGapAlert();
        $this->assertTrue($alert->getFromDB((int) $last['id']));
        $own = array_values(array_filter(
            $alert->gaps(),
            static fn (array $gap): bool => $gap['competence_id'] === $competence
        ));
        $this->assertCount(1, $own);
        $this->assertSame([$entityA], $own[0]['entities'] ?? null);
        $this->assertContains($entityA, $alert->perimeter());
    }

    public function testFunctionEntitiesAreUniqueAndSorted(): void
    {
        $functions = [
            7 => ['entities_id' => 5],
            8 => ['entities_id' => 2],
            9 => ['entities_id' => 5],
        ];
        $this->assertSame([2, 5], CompetenceMatrix::functionEntities([7, 8, 9, 42], $functions));
        $this->assertSame([], CompetenceMatrix::functionEntities([], $functions));
    }
}
