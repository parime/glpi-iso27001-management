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
use GlpiPlugin\Grcmanager\CompetenceDeclaration;
use GlpiPlugin\Grcmanager\CompetenceGapAlert;
use GlpiPlugin\Grcmanager\CompetenceMatrix;
use GlpiPlugin\Grcmanager\IsmsFunction;
use GlpiPlugin\Grcmanager\NotificationTargetCompetenceGapAlert;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Training;
use NotificationEvent;
use NotificationTarget;
use Profile;
use Profile_User;
use User;

/**
 * Issues #1557 et #2007 : chaque destinataire de l'alerte des écarts de compétence ne reçoit que les
 * écarts des fonctions et des personnes qu'il peut lire (rubrique « Personnes et sensibilisation » et
 * utilisateurs) ; responsable hiérarchique ; écart comblé puis revenu. Aucune assertion ne dépend de
 * la langue.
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

    /**
     * Texte reçu par ce destinataire (les noms des personnes et des compétences y figurent).
     */
    private function text(CompetenceGapAlert $alert, int $usersId): string
    {
        $target = NotificationTarget::getInstance($alert, CompetenceGapAlert::EVENT);
        $this->assertNotFalse($target);
        $target->addDataForTemplate(
            CompetenceGapAlert::EVENT,
            ['additionnaloption' => ['users_id' => $usersId]]
        );

        return $target->data['##competencegaps.gaps##'] . ' count=' . $target->data['##competencegaps.count##']
            . ' total=' . $target->data['##competencegaps.total##'];
    }

    /** Personne d'une seule entité, avec son responsable hiérarchique éventuel. */
    private function person(string $firstname, int $entity, int $supervisor = 0): int
    {
        global $DB;

        $id = $this->recipient($firstname, 1, [$entity]);
        $DB->update(User::getTable(), ['users_id_supervisor' => $supervisor], ['id' => $id]);

        return $id;
    }

    public function testEachRecipientReceivesOnlyTheGapsOfTheirEntities(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1557 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1557 B ' . bin2hex(random_bytes(3)));
        $other = $this->createTestEntity(0, 'PHPUnit 1557 C ' . bin2hex(random_bytes(3)));
        $profile = $this->readerProfile();
        $onlyB = $this->recipient('Bruno', $profile, [$entityB]);
        $both = $this->recipient('Carla', $profile, [$entityA, $entityB]);
        $none = $this->recipient('Denis', $profile, [$other]);
        $alix = $this->person('Alix', $entityA);
        $basile = $this->person('Basile', $entityB);
        $training = (int) (new Training())->add([
            'title' => 'PHPUnit formation cachée 2007', 'entities_id' => $entityA,
        ]);

        $alert = $this->alert([
            ['person' => $alix, 'competence_id' => 1, 'level' => 2, 'trainings' => [], 'entities' => [$entityA]],
            [
                'person' => $basile, 'competence_id' => 1, 'level' => 2, 'trainings' => [$training],
                'entities' => [$entityB],
            ],
        ]);
        $this->assertTrue($this->receives($alert, $onlyB), 'Reçoit la part de son entité.');
        $this->assertTrue($this->receives($alert, $both));
        $this->assertFalse($this->receives($alert, $none), 'Rien à lire : rien reçu.');

        $part = $this->text($alert, $onlyB);
        $this->assertStringContainsString('Basile', $part);
        $this->assertStringNotContainsString('Alix', $part, 'Personne d\'une autre entité.');
        $this->assertStringNotContainsString('PHPUnit formation cachée 2007', $part, 'Formation d\'une autre entité.');
        $this->assertStringContainsString('count=1 total=1', $part, 'Le total ne compte que ce qui est lisible.');

        $all = $this->text($alert, $both);
        $this->assertStringContainsString('Basile', $all);
        $this->assertStringContainsString('Alix', $all);
        $this->assertStringContainsString('PHPUnit formation cachée 2007', $all);

        // Compétence exigée dans deux entités : seulement à qui lit les deux.
        $shared = $this->alert([[
            'person' => $basile, 'competence_id' => 1, 'level' => 2, 'trainings' => [],
            'entities' => [$entityA, $entityB],
        ]]);
        $this->assertFalse($this->receives($shared, $onlyB));
        $this->assertTrue($this->receives($shared, $both));

        // Fonction de l'entité B tenue par une personne que le destinataire ne voit pas.
        $hidden = $this->alert([
            ['person' => $alix, 'competence_id' => 1, 'level' => 2, 'trainings' => [], 'entities' => [$entityB]],
        ]);
        $this->assertFalse($this->receives($hidden, $onlyB));
    }

    public function testAnAlertWithoutEntitiesNeedsTheRightsEverywhere(): void
    {
        $entityB = $this->createTestEntity(0, 'PHPUnit 1557 ancienne ' . bin2hex(random_bytes(3)));
        $profile = $this->readerProfile();
        $onlyB = $this->recipient('Bruno', $profile, [$entityB]);
        $basile = $this->person('Basile', $entityB);

        // Alerte enregistrée avant l'issue #1557 : aucune entité connue, toutes les entités exigées.
        $alert = $this->alert([['person' => $basile, 'competence_id' => 1, 'level' => 2, 'trainings' => []]]);
        $this->assertFalse($this->receives($alert, $onlyB));

        // Profil récursif à la racine : droits partout, l'alerte est reçue.
        $root = $this->createTestUser('Rita', 'Racine1557');
        (new Profile_User())->add([
            'users_id' => $root, 'profiles_id' => $profile, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $this->assertTrue($this->receives($alert, $root));
        $this->assertFalse($this->receives($this->alert([]), $root), 'Aucun écart : rien à envoyer.');
    }

    /**
     * Envoi réel par GLPI (file d'attente des courriels) : responsable hiérarchique limité à ses
     * collaborateurs, sauf s'il est aussi destinataire par un groupe ; rien sans droit de lecture.
     */
    public function testLineManagersReceiveTheirOwnReports(): void
    {
        global $DB, $CFG_GLPI, $GLPI_CACHE;

        $entity = $this->createTestEntity(0, 'PHPUnit 2007 responsables ' . bin2hex(random_bytes(3)));
        // Entité créée sans passer par GLPI : la liste des sous-entités gardée en cache l'ignore.
        $GLPI_CACHE->delete('sons_cache_glpi_entities_0');
        $profile = $this->readerProfile();
        $managers = [
            'seul'   => $this->recipient('Marc', $profile, [$entity]),
            'groupe' => $this->recipient('Gaelle', $profile, [$entity]),
            'sans'   => $this->recipient('Sacha', 1, [$entity]),
        ];
        $gaps = [];
        foreach ($managers as $key => $manager) {
            (new \UserEmail())->add([
                'users_id' => $manager, 'email' => $key . '@phpunit2007.example', 'is_default' => 1,
            ]);
            $gaps[] = [
                'person' => $this->person('Collab' . $key, $entity, $manager), 'competence_id' => 1, 'level' => 2,
                'trainings' => [], 'entities' => [$entity],
            ];
        }
        $group = (int) (new \Group())->add(['name' => 'PHPUnit 2007', 'entities_id' => 0, 'is_recursive' => 1]);
        (new \Group_User())->add(['groups_id' => $group, 'users_id' => $managers['groupe']]);

        $notification = $DB->request([
            'FROM'  => 'glpi_notifications',
            'WHERE' => ['itemtype' => CompetenceGapAlert::class, 'event' => CompetenceGapAlert::EVENT],
        ])->current();
        $this->assertIsArray($notification);
        $DB->delete('glpi_notificationtargets', ['notifications_id' => $notification['id']]);
        // La cible du responsable hiérarchique passe la première : l'ordre ne doit rien changer.
        $targets = [
            [NotificationTargetCompetenceGapAlert::TARGET_SUPERVISOR, \Notification::USER_TYPE],
            [$group, \Notification::GROUP_TYPE],
        ];
        foreach ($targets as [$itemsId, $type]) {
            $DB->insert('glpi_notificationtargets', [
                'notifications_id' => $notification['id'], 'items_id' => $itemsId, 'type' => $type,
            ]);
        }

        $saved = [$CFG_GLPI['use_notifications'] ?? 0, $CFG_GLPI['notifications_mailing'] ?? 0];
        $CFG_GLPI['use_notifications'] = 1;
        $CFG_GLPI['notifications_mailing'] = 1;
        try {
            $alert = $this->alert($gaps);
            NotificationEvent::raiseEvent(CompetenceGapAlert::EVENT, $alert);
        } finally {
            $GLPI_CACHE->delete('sons_cache_glpi_entities_0');
            [$CFG_GLPI['use_notifications'], $CFG_GLPI['notifications_mailing']] = $saved;
        }

        $mails = [];
        foreach (
            $DB->request([
                'FROM'  => 'glpi_queuednotifications',
                'WHERE' => ['itemtype' => CompetenceGapAlert::class, 'items_id' => $alert->getID()],
            ]) as $row
        ) {
            $mails[$row['recipient']] = (string) $row['body_text'];
        }
        ksort($mails);
        $this->assertSame(['groupe@phpunit2007.example', 'seul@phpunit2007.example'], array_keys($mails));
        $this->assertStringContainsString('Collabseul', $mails['seul@phpunit2007.example']);
        $this->assertStringNotContainsString('Collabgroupe', $mails['seul@phpunit2007.example']);
        $this->assertStringNotContainsString('Collabsans', $mails['seul@phpunit2007.example']);
        $this->assertStringContainsString('Collabseul', $mails['groupe@phpunit2007.example']);
        $this->assertStringContainsString('Collabgroupe', $mails['groupe@phpunit2007.example']);
    }

    public function testAFilledGapThatComesBackIsReportedAgain(): void
    {
        global $DB;

        $DB->delete(CompetenceGapAlert::getTable(), ['id' => ['>', 0]]);
        $person = $this->createTestUser('Paula', 'Retour2007');
        (new Profile_User())->add([
            'users_id' => $person, 'profiles_id' => 1, 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $competence = (int) (new Competence())->add([
            'name' => 'PHPUnit 2007 compétence', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $function = new IsmsFunction();
        $functionId = (int) $function->add([
            'name' => 'PHPUnit 2007 fonction', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $function->update(['id' => $functionId, '_add_users_id' => $person]);
        $function->update(['id' => $functionId, '_add_competences_id' => $competence, '_add_level' => 2]);
        $reported = static function () use ($DB, $competence): int {
            $count = 0;
            foreach ($DB->request(['FROM' => CompetenceGapAlert::getTable()]) as $row) {
                $alert = new CompetenceGapAlert();
                $alert->fields = $row;
                $count += count(array_keys(array_column($alert->gaps(), 'competence_id'), $competence, true));
            }

            return $count;
        };

        CompetenceGapAlert::runAlerts();
        CompetenceGapAlert::runAlerts();
        $this->assertSame(1, $reported(), 'Signalé une seule fois tant qu\'il reste ouvert.');

        // Comblé par une déclaration valable, puis la preuve expire : l'écart revient.
        $DB->insert(CompetenceDeclaration::getTable(), [
            'users_id' => $person, 'plugin_grcmanager_competences_id' => $competence, 'level' => 2,
            'evidence_reference' => 'PHPUnit 2007', 'date_acquired' => '2020-01-01',
        ]);
        $declaration = (int) $DB->insertId();
        CompetenceGapAlert::runAlerts();
        $this->assertSame(1, $reported());
        $DB->update(CompetenceDeclaration::getTable(), ['date_expiry' => '2021-01-01'], ['id' => $declaration]);
        CompetenceGapAlert::runAlerts();
        $this->assertSame(2, $reported(), 'Écart revenu : signalé de nouveau.');
        CompetenceGapAlert::runAlerts();
        $this->assertSame(2, $reported(), 'Et une seule fois.');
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
