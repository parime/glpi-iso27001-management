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

use CronTask;
use Document_Item;
use GlpiPlugin\Grcmanager\Config\Block\IsmsCommunicationBlock;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Feature\IsmsCommunicationFeature;
use GlpiPlugin\Grcmanager\Install\IsmsCommunicationTables;
use GlpiPlugin\Grcmanager\IsmsCommunication;
use GlpiPlugin\Grcmanager\IsmsCommunicationOccurrence as Occurrence;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Clause\IsmsClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationDefaults;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationRules as Rules;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Group;
use Log;
use Profile;
use Profile_User;
use ProfileRight;

/**
 * Issue #1866 : plan de communication (exigence 7.4). Occurrences créées sans doublon, clôture datée
 * et prouvée par l'émetteur, valeurs forgées ignorées, entités, plan prérempli proposé une seule fois,
 * « Mon espace GRC », preuve de 7.4, réglages, écrans. Données fictives ; aucun libellé comparé.
 */
final class IsmsCommunicationTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $_SESSION['glpiactiveprofile'][SectionRights::ORGANISATION] = ALLSTANDARDRIGHT;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        Settings::save(30, false);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    private static function day(string $offset): string
    {
        return date('Y-m-d', (int) strtotime($offset));
    }

    /** @param array<string, mixed> $input */
    private function plan(array $input = []): IsmsCommunication
    {
        $item = new IsmsCommunication();
        $id = (int) $item->add($input + [
            'name'         => 'Comite fictif 1866 ' . mt_rand(),
            'entities_id'  => 0,
            'users_id'     => (int) $_SESSION['glpiID'],
            'period_unit'  => 'year',
            'period_count' => 1,
            'date_first'   => self::day('+10 days'),
            'is_active'    => 1,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    private function occurrence(IsmsCommunication $plan, string $date): Occurrence
    {
        $item = new Occurrence();
        $this->assertTrue($item->getFromDBByCrit([Occurrence::FK => (int) $plan->getID(), 'date_due' => $date]));

        return $item;
    }

    /** @return array<string, string> */
    private function dates(IsmsCommunication $plan): array
    {
        return Occurrence::statusByDate((int) $plan->getID());
    }

    public function testOccurrencesAreCreatedOnceAndFollowTheSchedule(): void
    {
        $plan = $this->plan();
        $due = self::day('+10 days');
        $this->assertSame([$due => Rules::STATUS_OPEN], $this->dates($plan));

        // Enregistrement et tâche automatique rejoués : aucun doublon.
        $this->assertTrue($plan->update(['id' => $plan->getID(), 'content' => 'Ordre du jour']));
        IsmsCommunication::createAllOccurrences(date('Y-m-d'));
        IsmsCommunication::createAllOccurrences(date('Y-m-d'));
        $this->assertCount(1, $this->dates($plan));
        $this->assertSame(0, Occurrence::createFor($plan, $due, true));

        // Un an plus tard : la première est en retard, la suivante est créée.
        $this->assertSame(1, $plan->createOccurrences(self::day('+370 days')));
        $this->assertCount(2, $this->dates($plan));

        // Nouvelle date : les occurrences à venir de l'ancien rythme laissent la place.
        $moved = self::day('+20 days');
        $this->assertTrue($plan->update(['id' => $plan->getID(), 'date_first' => $moved]));
        $this->assertSame([$moved => Rules::STATUS_OPEN], $this->dates($plan));

        // Désactivée : plus rien d'attendu ni de créé ; réactivée : l'échéance revient.
        $this->assertTrue($plan->update(['id' => $plan->getID(), 'is_active' => 0]));
        $this->assertSame([], $this->dates($plan));
        IsmsCommunication::createAllOccurrences(date('Y-m-d'));
        $this->assertSame([], $this->dates($plan));
        $this->assertTrue($plan->update(['id' => $plan->getID(), 'is_active' => 1]));
        $this->assertCount(1, $this->dates($plan));

        // Suppression du plan : ses occurrences partent avec lui.
        $this->assertTrue($plan->delete(['id' => $plan->getID()], true));
        $this->assertSame([], $this->dates($plan));
    }

    public function testScheduledTaskIsRegisteredAndHarmlessWhenReplayed(): void
    {
        $task = new CronTask();
        $this->assertTrue($task->getFromDBbyName(IsmsCommunication::class, IsmsCommunication::CRON_NAME));
        $this->assertSame(CronTask::MODE_EXTERNAL, (int) $task->fields['mode']);
        $this->assertNotSame([], IsmsCommunication::cronInfo(IsmsCommunication::CRON_NAME));
        $this->assertSame([], IsmsCommunication::cronInfo('autre'));
        $queued = countElementsInTable('glpi_queuednotifications');
        $this->plan();
        IsmsCommunication::cronIsmscommunications($task);
        $this->assertSame(0, IsmsCommunication::cronIsmscommunications($task));
        // Aucun courriel, ni à la création ni par la tâche.
        $this->assertSame($queued, countElementsInTable('glpi_queuednotifications'));
    }

    public function testActivationRequiresASenderAndADate(): void
    {
        $item = new IsmsCommunication();
        $base = ['name' => 'Plan 1866', 'entities_id' => 0, 'period_unit' => 'month', 'is_active' => 1];
        $this->assertFalse($item->add($base));
        $this->assertFalse($item->add($base + ['users_id' => (int) $_SESSION['glpiID']]));
        $this->assertFalse($item->add(['name' => '  ', 'entities_id' => 0]));
        // Au besoin, sans date : aucune échéance, une occurrence s'ajoute à la main.
        $onDemand = $this->plan(['period_unit' => '', 'date_first' => '']);
        $this->assertSame([], $this->dates($onDemand));
        $past = self::day('-3 days');
        $this->assertGreaterThan(0, Occurrence::createFor($onDemand, $past, true));
        // Un ajout manuel survit à la désactivation.
        $this->assertTrue($onDemand->update(['id' => $onDemand->getID(), 'is_active' => 0]));
        $this->assertSame([$past => Rules::STATUS_OPEN], $this->dates($onDemand));
    }

    public function testClosingNeedsARealDateAndProof(): void
    {
        $plan = $this->plan();
        $item = $this->occurrence($plan, self::day('+10 days'));
        $id = (int) $item->getID();

        // Formulaire forgé ou API : ni statut, ni date, ni échéance ne s'écrivent directement.
        $item->update([
            'id' => $id, 'status' => Rules::STATUS_DONE, 'date_done' => date('Y-m-d'), 'closing' => true,
            'date_due' => '2020-01-01', 'users_id_done' => 99, 'entities_id' => 999,
        ]);
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame(Rules::STATUS_OPEN, $item->fields['status']);
        $this->assertNull($item->fields['date_done']);
        $this->assertSame(0, (int) $item->fields['entities_id']);
        $this->assertSame(self::day('+10 days'), $item->fields['date_due']);
        $forged = new Occurrence();
        $forgedId = (int) $forged->add([
            Occurrence::FK => (int) $plan->getID(), 'date_due' => self::day('-1 day'),
            'status' => Rules::STATUS_DONE, 'date_done' => self::day('-1 day'),
        ]);
        $this->assertTrue($forged->getFromDB($forgedId));
        $this->assertSame(Rules::STATUS_OPEN, $forged->fields['status']);
        $this->assertFalse((new Occurrence())->add([Occurrence::FK => 0, 'date_due' => date('Y-m-d')]));

        $this->assertFalse($item->complete('', '', null));
        $this->assertFalse($item->complete(self::day('+1 day'), '', null));
        Settings::save(30, true);
        $this->assertFalse($item->complete(date('Y-m-d'), 'Sans fichier', null));
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame(Rules::STATUS_OPEN, $item->fields['status']);

        // Avec un fichier : date réelle, auteur, pièce jointe.
        $path = GLPI_TMP_DIR . '/grc1866-' . mt_rand() . '.txt';
        file_put_contents($path, "Compte rendu fictif 1866\n");
        $this->assertTrue($item->complete(date('Y-m-d'), 'Douze participants', ['path' => $path, 'name' => 'cr.txt']));
        if (is_file($path)) {
            unlink($path);
        }
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame(Rules::STATUS_DONE, $item->fields['status']);
        $this->assertSame(date('Y-m-d'), $item->fields['date_done']);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $item->fields['users_id_done']);
        $this->assertCount(1, $item->documents());
        $this->assertSame(1, countElementsInTable(Document_Item::getTable(), [
            'itemtype' => Occurrence::class, 'items_id' => $id,
        ]));
        $this->assertGreaterThan(0, countElementsInTable(Log::getTable(), [
            'itemtype' => IsmsCommunication::class, 'items_id' => (int) $plan->getID(),
            'itemtype_link' => Occurrence::class,
        ]));
        // Déjà close : ni de nouveau, ni annulée ; rouverte, la pièce reste.
        $this->assertFalse($item->complete(date('Y-m-d'), '', null));
        $this->assertFalse($item->cancel('Trop tard'));
        $this->assertTrue($item->reopen());
        $this->assertTrue($item->getFromDB($id));
        $this->assertNull($item->fields['date_done']);
        $this->assertFalse($item->cancel(' '));
        $this->assertTrue($item->cancel('Comite reporte'));
        $this->assertFalse(Occurrence::canPurge());
    }

    /** Utilisateur au profil libre-service, avec ou sans droit de lecture de la rubrique. */
    private function person(int $entityId, int $right): int
    {
        global $DB;

        $profileId = (int) (new Profile())->add(['name' => 'PHPUnit 1866 ' . mt_rand(), 'interface' => 'central']);
        ProfileRight::updateProfileRights($profileId, [SectionRights::ORGANISATION => $right]);
        $usersId = $this->createTestUser('Smsi', 'Emetteur1866 ' . mt_rand());
        $DB->delete(Profile_User::getTable(), ['users_id' => $usersId]);
        (new Profile_User())->add([
            'users_id' => $usersId, 'profiles_id' => $profileId, 'entities_id' => $entityId, 'is_recursive' => 0,
        ]);

        return $usersId;
    }

    public function testTheSenderNeedsNoOtherRight(): void
    {
        $sender = $this->person(0, 0);
        $plan = $this->plan(['users_id' => $sender]);
        $item = $this->occurrence($plan, self::day('+10 days'));

        // Autre personne sans droit : ni lecture, ni clôture, rien dans son espace.
        $_SESSION['glpiactiveprofile'][SectionRights::ORGANISATION] = 0;
        $this->assertFalse($item->isReadable());
        $this->assertFalse($item->complete(date('Y-m-d'), '', null));
        $this->assertSame([], Occurrence::visibleRows());
        $this->assertNull(IsmsCommunication::evidence(IsmsCommunication::CLAUSE));
        $this->assertSame([], IsmsCommunicationFeature::dashboardCards());
        $this->assertSame(0, IsmsCommunication::overdueCard()['number']);

        $_SESSION['glpiID'] = $sender;
        $mine = static fn (): array => array_values(array_filter(
            MySpaceProvider::items($sender, date('Y-m-d')),
            static fn (array $row): bool => $row['source'] === 'isms_communication'
        ));
        $this->assertCount(1, $mine());
        $this->assertSame((int) $item->getID(), $mine()[0]['id']);
        $this->assertTrue($item->isReadable());
        $this->assertFalse($item->isManageable());
        $this->assertTrue($item->complete(date('Y-m-d'), '', null));
        $this->assertSame([], $mine());
        // Rouvrir demande de pouvoir modifier le plan.
        $this->assertFalse($item->reopen());
    }

    public function testEntitiesAreRespected(): void
    {
        $entity = $this->createTestEntity(0, 'Entite 1866 ' . mt_rand());
        $_SESSION['glpiactiveentities'][$entity] = $entity;
        $_SESSION['glpiactiveentities_string'] = "'" . implode("', '", $_SESSION['glpiactiveentities']) . "'";
        // L'émetteur doit avoir un profil dans l'entité du plan.
        $item = new IsmsCommunication();
        $this->assertFalse($item->add([
            'name' => 'Plan 1866', 'entities_id' => $entity, 'users_id' => $this->person(0, 0),
        ]));
        $sender = $this->person($entity, 0);
        $plan = $this->plan(['entities_id' => $entity, 'users_id' => $sender]);
        $row = $this->occurrence($plan, self::day('+10 days'));
        $input = [Occurrence::FK => (int) $plan->getID(), 'date_due' => date('Y-m-d'), 'entities_id' => 0];
        $this->assertTrue((new Occurrence())->can(-1, CREATE, $input));
        $this->assertSame($entity, (int) $row->fields['entities_id']);
        $visible = static fn (): array => array_map(intval(...), array_column(Occurrence::visibleRows(), 'id'));
        $this->assertContains((int) $row->getID(), $visible());

        // Session limitée à la racine : ni lue, ni comptée, ni close, même par l'émetteur.
        $_SESSION['glpiactiveentities'] = [0 => 0];
        $_SESSION['glpiactiveentities_string'] = "'0'";
        $_SESSION['glpiID'] = $sender;
        $this->assertFalse($row->isReadable());
        $this->assertFalse($row->canClose());
        // Ni ajout par l'API sur une communication d'une autre entité, même en annonçant la sienne.
        $this->assertFalse((new Occurrence())->can(-1, CREATE, $input));
        $this->assertSame([], Occurrence::openFor($sender));
        $this->assertNotContains((int) $row->getID(), $visible());
    }

    public function testAudienceKeepsWhatThePersonCannotRead(): void
    {
        $group = (int) (new Group())->add(['name' => 'Groupe fictif 1866 ' . mt_rand(), 'entities_id' => 0]);
        $party = (int) (new ContextItem())->add([
            'name' => 'Client fictif 1866 ' . mt_rand(), 'kind' => 'party', 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $party);
        $plan = $this->plan([
            IsmsCommunication::AUDIENCE_MARKER => 1, '_audience_groups' => [$group, 'x', 999999],
            '_audience_parties' => [$party],
        ]);
        $id = (int) $plan->getID();
        $this->assertSame([$group], IsmsCommunication::audienceIds($id, Group::class));
        $this->assertSame([$party], IsmsCommunication::audienceIds($id, ContextItem::class));
        $this->assertArrayHasKey($party, IsmsCommunication::partyChoices());
        $this->assertCount(2, IsmsCommunication::audience($id)['items']);

        // Sans le marqueur, rien ne change ; sans le droit de lire les groupes, le groupe reste et n'est
        // que compté, sauf pour l'émetteur.
        $this->assertTrue($plan->update(['id' => $id, 'audience' => 'Clients']));
        $this->assertCount(2, IsmsCommunication::audience($id)['items']);
        $_SESSION['glpiactiveprofile']['group'] = 0;
        $this->assertTrue($plan->update([
            'id' => $id, 'audience' => 'Aucun', IsmsCommunication::AUDIENCE_MARKER => 1,
        ]));
        $this->assertSame([$group], IsmsCommunication::audienceIds($id, Group::class));
        $this->assertSame([], IsmsCommunication::audienceIds($id, ContextItem::class));
        $this->assertSame(1, IsmsCommunication::audience($id)['hidden']);
        $this->assertCount(1, IsmsCommunication::audience($id, true)['items']);
    }

    public function testThePrefilledPlanIsOfferedOnlyOnce(): void
    {
        global $DB;

        $rows = IsmsCommunicationDefaults::rows(static fn (string $text): string => $text);
        $this->assertCount(5, $rows);
        $texts = IsmsCommunicationDefaults::texts();
        foreach ($rows as $row) {
            $this->assertArrayHasKey($row['name'], $texts);
            $this->assertArrayHasKey($row['content'], $texts);
            $this->assertArrayHasKey($row['audience'], $texts);
        }

        $DB->delete(IsmsCommunicationTables::COMMUNICATIONS, [['id' => ['>', 0]]]);
        // Déjà proposé (installation) : une mise à jour ne ramène pas les lignes supprimées.
        $this->assertTrue(Settings::isSeeded());
        $this->assertSame(0, IsmsCommunicationTables::seedPlan());
        $this->assertSame(0, countElementsInTable(IsmsCommunicationTables::COMMUNICATIONS));

        \Config::deleteConfigurationValues(Settings::CONTEXT, [Settings::SEEDED_KEY]);
        $this->assertSame(5, IsmsCommunicationTables::seedPlan());
        $this->assertSame(0, IsmsCommunicationTables::seedPlan());
        $this->assertSame(5, countElementsInTable(IsmsCommunicationTables::COMMUNICATIONS, ['is_active' => 0]));
        // Inactif : aucune échéance tant que le plan n'est pas complété.
        $before = countElementsInTable(IsmsCommunicationTables::OCCURRENCES);
        IsmsCommunication::createAllOccurrences(date('Y-m-d'));
        $this->assertSame($before, countElementsInTable(IsmsCommunicationTables::OCCURRENCES));
    }

    public function testEvidenceMenuSettingsAndScreens(): void
    {
        $plan = $this->plan();
        $before = IsmsCommunication::evidence(IsmsCommunication::CLAUSE);
        $this->assertNotNull($before);
        $this->assertNull(IsmsCommunication::evidence('7.3'));
        $this->assertGreaterThanOrEqual(1, $before['active']);
        $this->assertGreaterThan(0, Occurrence::createFor($plan, self::day('-2 days'), true));
        $after = IsmsCommunication::evidence(IsmsCommunication::CLAUSE);
        $this->assertSame($before['overdue'] + 1, $after['overdue'] ?? 0);
        $this->assertSame($after['overdue'] ?? 0, IsmsCommunication::overdueCard()['number']);

        $this->assertSame(
            IsmsCommunication::class,
            IsmsClauseCatalog::SUBCLAUSES[IsmsCommunication::CLAUSE]['module'] ?? ''
        );
        $this->assertArrayHasKey(IsmsCommunication::class, Sections::pages(ContextItem::class));

        Settings::save('500', true);
        $this->assertSame(Settings::MAX_LEAD, Settings::leadDays());
        $this->assertTrue(Settings::attachmentRequired());
        $this->assertFalse(IsmsCommunicationBlock::handle());
        $this->assertSame(Settings::MAX_LEAD, IsmsCommunicationBlock::data()['isms_communication']['lead_days']);

        ob_start();
        $plan->showForm((int) $plan->getID());
        IsmsCommunication::showOverview();
        Occurrence::displayTabContentForItem($plan);
        $this->occurrence($plan, self::day('-2 days'))->showPage();
        $html = (string) ob_get_clean();
        foreach (['state', 'occurrences', 'occurrence', 'complete', 'cancel'] as $anchor) {
            $this->assertStringContainsString('id="grc-isms-communication-' . $anchor . '"', $html);
        }
        $this->assertStringContainsString('id="grc-isms-communications-todo"', $html);
    }
}
