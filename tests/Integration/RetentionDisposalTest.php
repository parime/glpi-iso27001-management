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

use Document;
use DocumentCategory;
use GlpiPlugin\Grcmanager\Install\RetentionTables;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Privacy\CitationScan;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal as Disposal;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDueItems as Due;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionExceptions;
use Session;
use Ticket;
use User;

/**
 * Issue #1907, lot 2 : effacement des données à échéance. Chaque refus, l'aperçu, l'exécution limitée à la
 * liste vue, le procès-verbal. Données fictives créées par le test ; aucun libellé traduit comparé.
 */
final class RetentionDisposalTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $category = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $_SESSION['glpiactiveprofile'][Disposal::RIGHT] = Disposal::EXECUTE;
        Disposal::setEnabled(true);
        $this->category = (int) (new DocumentCategory())->add(['name' => 'PHPUNIT-1907b']);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /** @param array<string, mixed> $input */
    private function rule(array $input = []): RetentionRule
    {
        $rule = new RetentionRule();
        $id = (int) $rule->add($input + [
            'name' => 'PHPUNIT-1907b', 'entities_id' => 0, 'is_recursive' => 1, 'duration_value' => '1',
            'duration_unit' => 'year', 'source' => 'document', 'documentcategories_id' => $this->category,
            'final_action' => 'delete', 'last_review_date' => date('Y-m-d'),
        ]);
        $this->assertTrue($rule->getFromDB($id));

        return $rule;
    }

    private function accountRule(): RetentionRule
    {
        return $this->rule(['source' => 'user', 'final_action' => 'anonymize']);
    }

    private function document(string $name = 'Nom fictif 1907b'): int
    {
        global $DB;

        $DB->insert('glpi_documents', [
            'name' => $name, 'entities_id' => 0, 'documentcategories_id' => $this->category,
            'date_creation' => '2015-01-05 10:00:00', 'date_mod' => '2015-01-05 10:00:00',
        ]);

        return (int) $DB->insertId();
    }

    /** Compte désactivé avant tous les autres : toujours sur la première page de la liste. */
    private function account(string $realname): int
    {
        global $DB;

        $id = $this->createTestUser('Fictive', $realname);
        $DB->update('glpi_users', ['is_active' => 0, 'date_mod' => '2001-01-01 10:00:00'], ['id' => $id]);

        return $id;
    }

    /** @return array<int, string> élément => résultat enregistré */
    private function results(int $operation): array
    {
        global $DB;

        $results = [];
        foreach (
            $DB->request([
                'FROM'  => RetentionTables::DISPOSAL_ITEMS,
                'WHERE' => ['plugin_grcmanager_retentiondisposals_id' => $operation],
            ]) as $row
        ) {
            $results[(int) $row['items_id']] = (string) $row['result'];
        }

        return $results;
    }

    private function prepare(RetentionRule $rule): int
    {
        $prepared = Disposal::prepare($rule, 0);
        $this->assertSame('', $prepared['error']);
        $this->assertGreaterThan(0, $prepared['id']);

        return $prepared['id'];
    }

    private function attach(int $document, string $itemtype, int $itemsId): void
    {
        global $DB;

        $DB->insert('glpi_documents_items', [
            'documents_id' => $document, 'itemtype' => $itemtype, 'items_id' => $itemsId,
        ]);
    }

    private function ticket(int $status): int
    {
        global $DB;

        $DB->insert('glpi_tickets', [
            'name' => 'PHPUNIT-1907b', 'content' => 'fictif', 'entities_id' => 0, 'status' => $status,
        ]);

        return (int) $DB->insertId();
    }

    /**
     * Recherche de citations dont la liste des tables devient vide après $good lectures.
     */
    private function failingScan(int $good): CitationScan
    {
        return new CitationScan(
            static function () use (&$good): array {
                return $good-- > 0 ? [RetentionTables::DISPOSALS] : [];
            },
            static fn (string $table): array => ['id'],
            static fn (string $table, array $columns, array $where): array => [],
            []
        );
    }

    private function isDeleted(int $document): bool
    {
        $item = new Document();
        $this->assertTrue($item->getFromDB($document), 'Jamais supprimé définitivement.');

        return (int) $item->fields['is_deleted'] === 1;
    }

    public function testNobodyHasTheRightAfterInstallation(): void
    {
        global $DB;

        $rows = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => Disposal::RIGHT]]);
        $this->assertGreaterThan(0, count($rows));
        foreach ($rows as $row) {
            $this->assertSame(0, (int) $row['rights']);
        }
    }

    public function testEveryConditionIsRequiredToPrepare(): void
    {
        $document = $this->document();
        $rule = $this->rule();
        $this->assertSame('', Disposal::refusal($rule));

        $refused = [
            'non validée'         => $this->rule(['last_review_date' => '']),
            'archivage'           => $this->rule(['final_action' => 'archive']),
            'document, anonymisé' => $this->rule(['final_action' => 'anonymize']),
            'compte, supprimé'    => $this->rule(['source' => 'user']),
            'ticket, anonymisé'   => $this->rule(['source' => 'ticket', 'final_action' => 'anonymize']),
            'ticket, supprimé'    => $this->rule(['source' => 'ticket']),
            'hors de GLPI'        => $this->rule(['source' => '']),
            'durée à fixer'       => $this->rule(['duration_value' => '']),
        ];
        foreach ($refused as $case => $other) {
            $this->assertNotSame('', Disposal::refusal($other), $case);
            $this->assertSame(0, Disposal::prepare($other, 0)['id'], $case);
        }

        $_SESSION['glpiactiveprofile'][Disposal::RIGHT] = 0;
        $this->assertSame(0, Disposal::prepare($rule, 0)['id'], 'Droit dédié absent.');
        $_SESSION['glpiactiveprofile'][Disposal::RIGHT] = Disposal::EXECUTE;
        Disposal::setEnabled(false);
        $this->assertSame(0, Disposal::prepare($rule, 0)['id'], 'Réglage désactivé.');
        $this->assertFalse($this->isDeleted($document));
    }

    public function testThePreviewChangesNothingThenTheExactListGoesToTheTrash(): void
    {
        global $DB;

        $rule = $this->rule();
        $seen = $this->document();
        $operation = $this->prepare($rule);
        $this->assertFalse($this->isDeleted($seen));
        $this->assertSame([$seen => ''], $this->results($operation));
        $view = Disposal::view((array) Disposal::readable($operation));
        $this->assertTrue($view['confirm']);
        $this->assertStringContainsString('Nom fictif 1907b', $view['rows'][0]['name']);

        // Arrivé à échéance après l'aperçu : pas dans la liste vue, donc pas touché.
        $later = $this->document();
        $this->assertSame('', Disposal::execute($operation));
        $this->assertTrue($this->isDeleted($seen));
        $this->assertFalse($this->isDeleted($later));
        $this->assertSame([$seen => Disposal::DONE], $this->results($operation));

        // Procès-verbal : identifiants seulement, une seule exécution.
        $row = (array) Disposal::readable($operation);
        $items = iterator_to_array($DB->request([
            'FROM'  => RetentionTables::DISPOSAL_ITEMS,
            'WHERE' => ['plugin_grcmanager_retentiondisposals_id' => $operation],
        ]), false);
        $this->assertStringNotContainsString('Nom fictif', (string) json_encode([$row, $items]));
        $view = Disposal::view($row);
        $this->assertSame(['pending' => 0, 'done' => 1, 'skipped' => 0], $view['counts']);
        $this->assertSame('', $view['rows'][0]['name']);
        $this->assertNotSame('', Disposal::execute($operation));
        $this->assertContains($operation, array_column(Disposal::reports(), 'id'));

        // Le procès-verbal survit à la ligne du référentiel.
        $rule->delete(['id' => $rule->getID()], true);
        $this->assertSame('PHPUNIT-1907b', Disposal::view((array) Disposal::readable($operation))['rule_name']);
    }

    public function testItemsChangedProtectedOrCitedSinceThePreviewAreLeftOut(): void
    {
        global $DB;

        $rule = $this->rule();
        $documents = [];
        foreach (['renomme', 'exception', 'preuve', 'joint', 'rubrique', 'corbeille', 'purge', 'ok'] as $case) {
            $documents[$case] = $this->document();
        }
        $operation = $this->prepare($rule);

        $DB->update('glpi_documents', ['name' => 'Autre nom'], ['id' => $documents['renomme']]);
        $this->assertSame('', RetentionExceptions::save('Document', $documents['exception'], 'legal_hold', 'x', ''));
        $DB->insert('glpi_plugin_grcmanager_policyversions', ['documents_id' => $documents['preuve']]);
        $DB->insert('glpi_documents_items', [
            'documents_id' => $documents['joint'], 'itemtype' => 'GlpiPlugin\\Grcmanager\\DataBreach', 'items_id' => 1,
        ]);
        $DB->update('glpi_documents', ['documentcategories_id' => 0], ['id' => $documents['rubrique']]);
        $DB->update('glpi_documents', ['is_deleted' => 1], ['id' => $documents['corbeille']]);
        $DB->delete('glpi_documents', ['id' => $documents['purge']]);

        $this->assertSame('', Disposal::execute($operation));
        $this->assertEquals([
            $documents['renomme']   => 'changed',
            $documents['exception'] => 'exception',
            $documents['preuve']    => 'evidence',
            $documents['joint']     => 'evidence',
            $documents['rubrique']  => 'changed',
            $documents['corbeille'] => 'changed',
            $documents['purge']     => 'not_found',
            $documents['ok']        => Disposal::DONE,
        ], $this->results($operation));
        foreach (['renomme', 'exception', 'preuve', 'joint', 'rubrique'] as $case) {
            $this->assertFalse($this->isDeleted($documents[$case]), $case);
        }

        // Un nouvel aperçu montre d'avance ce qui est gardé.
        $results = $this->results($this->prepare($rule));
        $this->assertSame('evidence', $results[$documents['preuve']]);
        $this->assertArrayNotHasKey($documents['exception'], $results);
    }

    public function testADocumentOfATicketLinkedToAnIncidentIsKept(): void
    {
        global $DB;

        $document = $this->document();
        $ticket = $this->ticket(Ticket::CLOSED);
        $this->attach($document, 'Ticket', $ticket);
        $rule = $this->rule();
        $operation = $this->prepare($rule);
        $this->assertSame('', $this->results($operation)[$document]);
        $DB->insert('glpi_plugin_grcmanager_securityincidents_tickets', ['tickets_id' => $ticket]);
        $this->assertSame('', Disposal::execute($operation));
        $this->assertSame('evidence', $this->results($operation)[$document]);
        $this->assertFalse($this->isDeleted($document));
    }

    public function testDocumentsOfOtherPluginsAndOfOpenTicketsAreKept(): void
    {
        global $DB;

        $documents = [];
        foreach (['ancien', 'recent', 'resolu', 'suivi', 'clos', 'contrat', 'ajoute'] as $case) {
            $documents[$case] = $this->document();
        }
        $this->attach($documents['ancien'], 'PluginFictifHandover', 1);
        $this->attach($documents['resolu'], 'Ticket', $this->ticket(Ticket::SOLVED));
        $DB->insert('glpi_itilfollowups', [
            'itemtype' => 'Ticket', 'items_id' => $this->ticket(Ticket::INCOMING), 'content' => 'fictif',
        ]);
        $this->attach($documents['suivi'], 'ITILFollowup', (int) $DB->insertId());
        $this->attach($documents['clos'], 'Ticket', $this->ticket(Ticket::CLOSED));
        $this->attach($documents['contrat'], 'Contract', 1);
        $this->attach($documents['contrat'], 'Contract', 2);

        $operation = $this->prepare($this->rule());
        $results = $this->results($operation);
        $this->assertSame('other_plugin', $results[$documents['ancien']]);
        $this->assertSame('open_itil', $results[$documents['resolu']]);
        $this->assertSame('open_itil', $results[$documents['suivi']]);
        foreach (['recent', 'clos', 'contrat', 'ajoute'] as $case) {
            $this->assertSame('', $results[$documents[$case]], $case);
        }
        $used = array_column(Disposal::view((array) Disposal::readable($operation))['rows'], 'used', 'id');
        $this->assertStringContainsString('(2)', $used[$documents['contrat']], 'Type et nombre, sans nom.');
        $this->assertStringContainsString('PluginFictifHandover (1)', $used[$documents['ancien']]);
        $this->assertSame('', $used[$documents['recent']]);

        // Liens ajoutés depuis l'aperçu.
        $this->attach($documents['recent'], 'GlpiPlugin\\Fictif\\Handover', 1);
        $this->attach($documents['ajoute'], 'Contract', 1);
        $this->assertSame('', Disposal::execute($operation));
        $results = $this->results($operation);
        $this->assertSame('other_plugin', $results[$documents['recent']]);
        $this->assertSame('changed', $results[$documents['ajoute']], 'Joint à un objet que l\'aperçu ne montrait pas.');
        foreach (['clos', 'contrat'] as $case) {
            $this->assertSame(Disposal::DONE, $results[$documents[$case]], $case);
            $this->assertTrue($this->isDeleted($documents[$case]), $case);
        }
        foreach (['ancien', 'recent', 'resolu', 'suivi', 'ajoute'] as $case) {
            $this->assertFalse($this->isDeleted($documents[$case]), $case);
        }
    }

    public function testAnOldOrIncompleteReportIsShownWithoutAWarning(): void
    {
        global $DB;

        set_error_handler(static function (int $level, string $message): never {
            throw new \ErrorException($message, 0, $level);
        });
        try {
            foreach (['', 'pas du JSON', '{}', '{"name":"Ancien","duration_value":1}'] as $snapshot) {
                $DB->insert(RetentionTables::DISPOSALS, [
                    'entities_id' => 0, 'users_id' => 0, 'action' => 'trash', 'status' => Disposal::DONE,
                    'rule_snapshot' => $snapshot,
                ]);
                $view = Disposal::view((array) Disposal::readable((int) $DB->insertId()));
                $this->assertSame(NOT_AVAILABLE, $view['period'], $snapshot);
                $this->assertSame([], $view['rows']);
            }
            $this->assertNotEmpty(Disposal::reports());
        } finally {
            restore_error_handler();
        }
    }

    public function testTheOperationIsLoggedBeforeItStarts(): void
    {
        global $DB;

        $rule = $this->rule();
        $this->document();
        $operation = $this->prepare($rule);
        $this->assertSame('', Disposal::execute($operation));
        $states = [];
        foreach (
            $DB->request([
                'FROM'  => 'glpi_plugin_grcmanager_auditlogs',
                'WHERE' => ['action' => 'retention_disposal', 'items_id' => $rule->getID()],
                'ORDER' => 'id',
            ]) as $row
        ) {
            $details = json_decode((string) $row['details'], true);
            $this->assertSame($operation, $details['operation']);
            $states[] = $details['state'];
        }
        $this->assertSame(['started', 'finished'], $states);
    }

    public function testADecisionKeepsTheAccountButATrainingIsOnlyReported(): void
    {
        global $DB;

        $rule = $this->accountRule();
        $accepted = $this->account('Acceptation1907b');
        $trained = $this->account('Formation1907b');
        $DB->insert('glpi_plugin_grcmanager_risks', ['title' => 'PHPUNIT-1907b', 'users_id_acceptance' => $accepted]);
        foreach ([1, 2] as $training) {
            $DB->insert('glpi_plugin_grcmanager_trainings_users', [
                'plugin_grcmanager_trainings_id' => $training, 'users_id' => $trained,
            ]);
        }
        $operation = $this->prepare($rule);
        $results = $this->results($operation);
        $this->assertSame('evidence', $results[$accepted]);
        $this->assertSame('', $results[$trained]);
        $rows = Disposal::view((array) Disposal::readable($operation))['rows'];
        $this->assertSame(2, array_column($rows, 'acknowledged', 'id')[$trained]);
        $this->assertSame('', array_column($rows, 'used', 'id')[$trained], 'Pas un autre plugin.');
    }

    public function testNothingIsErasedWhenTheCitationsCannotBeRead(): void
    {
        $rule = $this->rule();
        $document = $this->document();
        $prepared = Disposal::prepare($rule, 0, $this->failingScan(0));
        $this->assertSame(0, $prepared['id']);
        $this->assertNotSame('', $prepared['error']);

        // Illisible avant de commencer : rien n'est fait et l'aperçu reste confirmable.
        $operation = $this->prepare($rule);
        $this->assertNotSame('', Disposal::execute($operation, $this->failingScan(0)));
        $this->assertSame([$document => ''], $this->results($operation));
        $this->assertSame(Disposal::PREVIEW, ((array) Disposal::readable($operation))['status']);
        $this->assertFalse($this->isDeleted($document));

        // Illisible en cours de route : l'élément est gardé.
        $this->assertSame('', Disposal::execute($operation, $this->failingScan(1)));
        $this->assertSame([$document => 'unverified'], $this->results($operation));
        $this->assertFalse($this->isDeleted($document));
    }

    public function testAnUnreadableContextForbidsTheConfirmation(): void
    {
        $rule = $this->accountRule();
        $this->account('Contexte1907b');
        $operation = (array) Disposal::readable($this->prepare($rule));
        $this->assertSame('', Disposal::view($operation)['warning']);
        $view = Disposal::view($operation, $this->failingScan(0));
        $this->assertNotSame('', $view['warning']);
        $this->assertFalse($view['confirm']);
    }

    public function testAnInterruptedOperationSaysSoAndNeverResumes(): void
    {
        global $DB;

        $rule = $this->rule();
        [$handled, $started, $waiting] = [$this->document(), $this->document(), $this->document()];
        $operation = $this->prepare($rule);
        // État laissé par un arrêt brutal pendant le deuxième élément.
        $DB->update(
            RetentionTables::DISPOSALS,
            ['status' => Disposal::RUNNING, 'date_execution' => date('Y-m-d H:i:s')],
            ['id' => $operation]
        );
        foreach ([$handled => Disposal::DONE, $started => Disposal::STARTED] as $document => $result) {
            $DB->update(RetentionTables::DISPOSAL_ITEMS, ['result' => $result], [
                'plugin_grcmanager_retentiondisposals_id' => $operation, 'items_id' => $document,
            ]);
        }

        $view = Disposal::view((array) Disposal::readable($operation));
        $this->assertTrue($view['interrupted']);
        $this->assertFalse($view['confirm']);
        $this->assertSame(['pending' => 2, 'done' => 1, 'skipped' => 0], $view['counts']);
        $rows = array_column($view['rows'], 'result', 'id');
        $this->assertSame('', $rows[$waiting]);
        $this->assertSame(Disposal::STARTED, $rows[$started]);
        $this->assertTrue(array_column(Disposal::reports(), 'interrupted', 'id')[$operation]);

        $this->assertNotSame('', Disposal::execute($operation), 'Jamais relancée.');
        $this->assertSame('', $this->results($operation)[$waiting]);
        $this->assertFalse($this->isDeleted($waiting));

        // Un nouvel aperçu reprend ce qui reste ; le procès-verbal interrompu est gardé.
        $this->assertSame('', $this->results($this->prepare($rule))[$waiting]);
        $this->assertNotNull(Disposal::readable($operation));
    }

    public function testAChangedRuleLeavesEveryItemOut(): void
    {
        $rule = $this->rule();
        $document = $this->document();
        $operation = $this->prepare($rule);
        $this->assertTrue($rule->update(['id' => $rule->getID(), 'duration_value' => '2']));
        $this->assertSame('', Disposal::execute($operation));
        $this->assertSame([$document => 'rule_changed'], $this->results($operation));
        $this->assertFalse($this->isDeleted($document));
    }

    public function testOnlyTheAuthorConfirmsAFreshPreviewWithTheRight(): void
    {
        global $DB;

        $rule = $this->rule();
        $document = $this->document();
        $operation = $this->prepare($rule);
        $key = ['id' => $operation];

        $DB->update(RetentionTables::DISPOSALS, ['users_id' => 999999], $key);
        $this->assertNull(Disposal::readable($operation), 'Aperçu d\'une autre personne.');
        $this->assertNotSame('', Disposal::execute($operation));
        $DB->update(RetentionTables::DISPOSALS, ['users_id' => (int) Session::getLoginUserID()], $key);

        $created = (string) ((array) Disposal::readable($operation))['date_creation'];
        $DB->update(
            RetentionTables::DISPOSALS,
            ['date_creation' => date('Y-m-d H:i:s', time() - 2 * HOUR_TIMESTAMP)],
            $key
        );
        $this->assertNotSame('', Disposal::execute($operation), 'Aperçu trop ancien.');
        $DB->update(RetentionTables::DISPOSALS, ['date_creation' => $created], $key);

        $_SESSION['glpiactiveprofile'][Disposal::RIGHT] = 0;
        $this->assertNotSame('', Disposal::execute($operation), 'Droit retiré.');
        $_SESSION['glpiactiveprofile'][Disposal::RIGHT] = Disposal::EXECUTE;
        Disposal::setEnabled(false);
        $this->assertNotSame('', Disposal::execute($operation), 'Réglage désactivé.');
        Disposal::setEnabled(true);

        $right = $_SESSION['glpiactiveprofile']['document'];
        $_SESSION['glpiactiveprofile']['document'] = READ;
        $this->assertSame('', Disposal::execute($operation));
        $_SESSION['glpiactiveprofile']['document'] = $right;
        $this->assertSame([$document => 'no_right'], $this->results($operation), 'Droit natif des documents.');
        $this->assertFalse($this->isDeleted($document));
    }

    public function testDisabledAccountsAreAnonymizedAndProtectedOnesKept(): void
    {
        global $DB;

        $rule = $this->accountRule();
        $person = $this->account('Phpunit1907b');
        $directory = $this->account('Annuaire1907b');
        $DB->update('glpi_users', ['user_dn' => 'uid=fictif'], ['id' => $directory]);
        $incident = $this->account('Incident1907b');
        $DB->insert('glpi_plugin_grcmanager_securityincidents_users', ['users_id' => $incident, 'type' => 1]);
        $reactivated = $this->account('Reactive1907b');
        $DB->insert('glpi_useremails', ['users_id' => $person, 'email' => 'fictif1907b@example.invalid']);
        $DB->insert('glpi_tickets', ['name' => 'PHPUNIT-1907b', 'content' => 'fictif', 'entities_id' => 0]);
        $link = ['tickets_id' => (int) $DB->insertId(), 'users_id' => $person, 'type' => 1];
        $DB->insert('glpi_tickets_users', $link);

        $operation = $this->prepare($rule);
        $results = $this->results($operation);
        $this->assertSame('', $results[$person]);
        $this->assertSame('directory', $results[$directory]);
        $this->assertSame('evidence', $results[$incident]);
        $DB->update('glpi_users', ['is_active' => 1], ['id' => $reactivated]);

        // Seul ce compte est traité ici : les autres lignes de l'aperçu ne viennent pas du test.
        $DB->delete(RetentionTables::DISPOSAL_ITEMS, [
            'plugin_grcmanager_retentiondisposals_id' => $operation,
            'NOT' => ['items_id' => [$person, $directory, $incident, $reactivated]],
        ]);
        $this->assertSame('', Disposal::execute($operation));
        $results = $this->results($operation);
        $this->assertSame(Disposal::DONE, $results[$person]);
        $this->assertSame('changed', $results[$reactivated]);

        $user = User::getById($person);
        $this->assertNotSame('Phpunit1907b', $user->fields['realname']);
        $this->assertSame(0, countElementsInTable('glpi_useremails', ['users_id' => $person]));
        $this->assertSame(1, countElementsInTable('glpi_tickets_users', $link), 'Le ticket garde son demandeur.');
        $this->assertSame(0, countElementsInTable('glpi_logs', [
            'itemtype' => 'User', 'items_id' => $person, 'old_value' => ['LIKE', '%fictif1907b@%'],
        ]), 'L\'adresse effacée n\'est pas recopiée dans l\'historique.');
        $this->assertSame('Incident1907b', User::getById($incident)->fields['realname']);
        $this->assertSame('Annuaire1907b', User::getById($directory)->fields['realname']);

        // Traité : il ne revient plus dans la liste, même longtemps après.
        $DB->update('glpi_users', ['date_mod' => '2001-01-01 10:00:00'], ['id' => $person]);
        $this->assertNull(Due::startOf($rule, $person));
    }

    public function testOnesOwnAccountAndForeignEntitiesAreRefused(): void
    {
        global $DB;

        $rule = $this->accountRule();
        $self = (int) Session::getLoginUserID();
        $DB->update('glpi_users', ['is_active' => 0, 'date_mod' => '2001-01-01 10:00:00'], ['id' => $self]);
        $child = $this->createTestEntity(0, 'PHPUNIT-1907b entite');
        $person = $this->account('Partage1907b');
        $DB->insert('glpi_profiles_users', ['users_id' => $person, 'profiles_id' => 1, 'entities_id' => 0]);
        $DB->insert('glpi_profiles_users', ['users_id' => $person, 'profiles_id' => 1, 'entities_id' => $child]);

        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $results = $this->results($this->prepare($rule));
        $this->assertContains($results[$self] ?? '', ['protected', 'evidence']);
        $this->assertSame('no_right', $results[$person], 'Compte aussi habilité dans une autre entité.');
    }

    public function testHandledDueDataAreCountedAsEvidence(): void
    {
        global $DB;

        $before = Disposal::evidence();
        $rule = $this->rule();
        $old = $this->document();
        $recent = $this->document();
        $DB->update(
            'glpi_documents',
            ['date_creation' => date('Y-m-d H:i:s', strtotime('-1 year -10 days'))],
            ['id' => $recent]
        );
        $operation = $this->prepare($rule);
        $this->assertSame($before, Disposal::evidence(), 'Un aperçu ne compte pas.');
        $this->assertSame('', Disposal::execute($operation));
        $this->assertTrue($this->isDeleted($old));
        $after = Disposal::evidence();
        $this->assertSame($before['handled'] + 2, $after['handled']);
        $this->assertSame($before['on_time'] + 1, $after['on_time']);
        $this->assertSame($after['handled'], RetentionRule::evidence('A.5.34')['handled']);
    }
}
