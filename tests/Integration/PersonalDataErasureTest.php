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

use Document_Item;
use GlpiPlugin\Grcmanager\DataSubjectExecution;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Install\DataSubjectExecutionTables;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataEraser;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataErasureRules;
use GlpiPlugin\Grcmanager\Services\Privacy\PersonalDataInventory;
use Ticket;
use User;
use UserEmail;

/**
 * Issue #1824 : inventaire des données d'une personne, export du droit d'accès et anonymisation sur
 * confirmation. Personne fictive créée par le test.
 */
final class PersonalDataErasureTest extends GrcmanagerIntegrationTestCase
{
    private function person(): int
    {
        $user = new User();
        $id = (int) $user->add([
            'name'      => 'phpunit-rgpd-' . bin2hex(random_bytes(4)),
            'realname'  => 'Fictif',
            'firstname' => 'Personne',
            'phone'     => '0100000000',
            // Profil Self-Service à la racine : compte visible des entités de la session.
            '_profiles_id' => 1,
            '_entities_id' => 0,
            '_is_recursive' => 1,
        ]);
        $this->assertGreaterThan(0, $id);
        (new UserEmail())->add(['users_id' => $id, 'email' => 'personne.fictive@example.invalid']);

        return $id;
    }

    private function request(string $type): DataSubjectRequest
    {
        $request = new DataSubjectRequest();
        $id = (int) $request->add([
            'entities_id' => 0, 'requester' => 'Personne Fictive', 'date_received' => date('Y-m-d'),
            'request_type' => $type,
        ]);
        $this->assertGreaterThan(0, $id);
        $request->getFromDB($id);

        return $request;
    }

    /**
     * @return array<string, int>
     */
    private function counts(int $usersId): array
    {
        $counts = [];
        foreach (PersonalDataInventory::collect($usersId) as $category) {
            $counts[$category['key']] = (int) $category['count'];
        }

        return $counts;
    }

    public function testInventoryFindsTheAccountTicketsAndEmails(): void
    {
        $usersId = $this->person();
        $ticketId = (int) (new Ticket())->add([
            'name' => 'PHPUnit ticket RGPD', 'content' => 'Contenu fictif', 'entities_id' => 0,
            '_users_id_requester' => $usersId,
        ]);
        $this->assertGreaterThan(0, $ticketId);

        $counts = $this->counts($usersId);
        $this->assertSame(1, $counts['account']);
        $this->assertSame(1, $counts['emails']);
        $this->assertSame(1, $counts['glpi_tickets_1'], 'Demandeur du ticket.');
        $this->assertSame(0, $counts['glpi_tickets_3']);

        $request = $this->request('access');
        $this->assertTrue(DataSubjectExecution::setSubject($request, $usersId));
        $this->assertSame($usersId, DataSubjectExecution::subjectOf((int) $request->getID()));

        // Export du droit d'accès : jamais de secret de connexion, les lignes des catégories non vides.
        $data = json_decode(DataSubjectExecution::accessJson($request, $usersId), true);
        $this->assertIsArray($data);
        $keys = array_column($data['categories'], 'key');
        $this->assertContains('account', $keys);
        $this->assertContains('glpi_tickets_1', $keys);
        $account = $data['categories'][array_search('account', $keys, true)]['rows'][0];
        $this->assertSame('Fictif', $account['realname']);
        $this->assertArrayNotHasKey('password', $account);
        $this->assertArrayNotHasKey('api_token', $account);
        $this->assertSame(1, countElementsInTable(DataSubjectExecutionTables::EXECUTIONS, [
            'plugin_grcmanager_datasubjectrequests_id' => (int) $request->getID(),
            'action' => DataSubjectExecution::ACTION_ACCESS_EXPORT,
        ]));

        // Une demande purgée n'oublie aucune ligne liée.
        $requestId = (int) $request->getID();
        $request->delete(['id' => $requestId], true);
        $linked = ['plugin_grcmanager_datasubjectrequests_id' => $requestId];
        $this->assertSame(0, countElementsInTable(DataSubjectExecutionTables::SUBJECTS, $linked));
        $this->assertSame(0, countElementsInTable(DataSubjectExecutionTables::EXECUTIONS, $linked));
    }

    public function testErasureOnlyAfterTheConfirmedPreviewAndKeepsTheLinks(): void
    {
        $usersId = $this->person();
        $ticketId = (int) (new Ticket())->add([
            'name' => 'PHPUnit ticket RGPD', 'content' => 'Contenu fictif', 'entities_id' => 0,
            '_users_id_requester' => $usersId,
        ]);
        $oldName = User::getNameForLog($usersId);
        $request = $this->request('erasure');
        $requestId = (int) $request->getID();
        DataSubjectExecution::setSubject($request, $usersId);

        $plan = PersonalDataEraser::plan($usersId);
        $this->assertTrue($plan['found']);
        $this->assertSame(1, array_column($plan['operations'], 'count', 'key')[PersonalDataEraser::OP_EMAILS]);
        $this->assertGreaterThan(0, array_column($plan['operations'], 'count', 'key')[PersonalDataEraser::OP_ACCOUNT]);

        // Une donnée ajoutée après l'aperçu : l'empreinte change, rien n'est fait.
        (new UserEmail())->add(['users_id' => $usersId, 'email' => 'autre.fictive@example.invalid']);
        $refused = DataSubjectExecution::erase($request, $usersId, $plan['fingerprint'], true);
        $this->assertFalse($refused['done']);
        $this->assertSame(2, countElementsInTable('glpi_useremails', ['users_id' => $usersId]));
        $user = new User();
        $user->getFromDB($usersId);
        $this->assertSame('Fictif', $user->fields['realname']);

        // Aperçu refait puis confirmé.
        $plan = PersonalDataEraser::plan($usersId);
        $done = DataSubjectExecution::erase($request, $usersId, $plan['fingerprint'], true);
        $this->assertTrue($done['done'], $done['message']);

        $user->getFromDB($usersId);
        $login = PersonalDataErasureRules::login(PersonalDataEraser::pattern(), $usersId);
        $this->assertSame($login, $user->fields['name']);
        $this->assertSame(PersonalDataEraser::anonymizedLabel(), $user->fields['realname']);
        $this->assertEmpty($user->fields['firstname']);
        $this->assertEmpty($user->fields['phone']);
        $this->assertSame(0, (int) $user->fields['is_active']);
        $this->assertSame(0, countElementsInTable('glpi_useremails', ['users_id' => $usersId]));
        // Les liens restent : la personne est toujours demandeur du ticket, sous son compte anonymisé.
        $actor = ['tickets_id' => $ticketId, 'users_id' => $usersId];
        $this->assertSame(1, countElementsInTable('glpi_tickets_users', $actor));
        // Plus aucune trace du nom dans l'historique.
        $this->assertSame(0, countElementsInTable('glpi_logs', [
            'OR' => [
                'user_name' => ['LIKE', '%' . $oldName . '%'],
                'old_value' => ['LIKE', '%' . $oldName . '%'],
                'new_value' => ['LIKE', '%' . $oldName . '%'],
            ],
        ]));
        // Preuve : exécution tracée, rapport joint, demande passée à « répondue » sur demande.
        $this->assertSame(1, countElementsInTable(DataSubjectExecutionTables::EXECUTIONS, [
            'plugin_grcmanager_datasubjectrequests_id' => $requestId,
            'action' => DataSubjectExecution::ACTION_ERASURE,
        ]));
        $this->assertGreaterThan(0, $done['documents_id']);
        $this->assertSame(1, countElementsInTable(Document_Item::getTable(), [
            'documents_id' => $done['documents_id'], 'itemtype' => DataSubjectRequest::class, 'items_id' => $requestId,
        ]));
        $request->getFromDB($requestId);
        $this->assertSame('answered', $request->fields['status']);
        // Tout est fait : un nouvel aperçu n'a plus rien à changer.
        $this->assertSame(0, PersonalDataEraser::plan($usersId)['total']);
    }

    public function testLoginAndFormerNamesLeaveTheHistoryAndTheEvents(): void
    {
        global $DB;

        $usersId = $this->person();
        $user = new User();
        $user->getFromDB($usersId);
        $login = (string) $user->fields['name'];
        $computer = ['itemtype' => 'Computer', 'items_id' => 1, 'user_name' => 'glpi (2)', 'id_search_option' => 0];
        $DB->insert('glpi_logs', [
            'itemtype' => 'User', 'items_id' => $usersId, 'id_search_option' => 34, 'user_name' => 'glpi (2)',
            'old_value' => 'Anciennom', 'new_value' => 'Fictif',
        ]);
        $ids = [];
        foreach (["$login ($usersId)", "Anciennom ($usersId)", "Autre $login ($usersId)", $login] as $value) {
            $DB->insert('glpi_logs', $computer + ['new_value' => $value]);
            $ids[$value] = (int) $DB->insertId();
        }
        $events = [];
        foreach (["$login log in from IP 192.0.2.1", "Sauvegarde de $login"] as $message) {
            $DB->insert('glpi_events', [
                'items_id' => 0, 'type' => 'system', 'service' => 'login', 'level' => 3, 'message' => $message,
                'date' => date('Y-m-d H:i:s'),
            ]);
            $events[$message] = (int) $DB->insertId();
        }

        $plan = PersonalDataEraser::plan($usersId);
        $this->assertSame(1, array_column($plan['operations'], 'count', 'key')[PersonalDataEraser::OP_EVENTS]);
        $this->assertTrue(PersonalDataEraser::execute($usersId, $plan['fingerprint'])['done']);

        $neutral = PersonalDataEraser::anonymizedLabel() . " ($usersId)";
        $read = static fn (string $table, string $field, int $id): string => (string) $DB->request([
            'FROM' => $table, 'WHERE' => ['id' => $id],
        ])->current()[$field];
        $this->assertSame($neutral, $read('glpi_logs', 'new_value', $ids["$login ($usersId)"]));
        $this->assertSame($neutral, $read('glpi_logs', 'new_value', $ids["Anciennom ($usersId)"]));
        // Un autre texte n'est pas abîmé.
        foreach (["Autre $login ($usersId)", $login] as $value) {
            $this->assertSame($value, $read('glpi_logs', 'new_value', $ids[$value]));
        }
        $this->assertStringStartsWith(
            $plan['login'] . ' ',
            $read('glpi_events', 'message', $events["$login log in from IP 192.0.2.1"])
        );
        $this->assertSame("Sauvegarde de $login", $read('glpi_events', 'message', $events["Sauvegarde de $login"]));
        $this->assertSame(0, PersonalDataEraser::plan($usersId)['total']);
    }

    public function testErasureIsRefusedForAnotherTypeOrOneself(): void
    {
        $usersId = $this->person();
        $user = new User();
        $user->getFromDB($usersId);
        $access = $this->request('access');
        DataSubjectExecution::setSubject($access, $usersId);
        $this->assertNotEmpty(DataSubjectExecution::erasureBlockers($access, $user));
        $fingerprint = PersonalDataEraser::plan($usersId)['fingerprint'];
        $result = DataSubjectExecution::erase($access, $usersId, $fingerprint, false);
        $this->assertFalse($result['done']);

        $self = new User();
        $self->getFromDB((int) $_SESSION['glpiID']);
        $erasure = $this->request('erasure');
        $this->assertNotEmpty(DataSubjectExecution::erasureBlockers($erasure, $self));
        // Compte non désigné sur la demande : refusé.
        $this->assertFalse(DataSubjectExecution::erase($erasure, $usersId, $fingerprint, false)['done']);

        $user->getFromDB($usersId);
        $this->assertSame('Fictif', $user->fields['realname']);
    }

    /** Le droit sur les demandes ne donne pas accès aux comptes : il faut aussi celui de GLPI sur les comptes. */
    public function testAccountIsUnreadableWithoutTheRightOnUsers(): void
    {
        $usersId = $this->person();
        $request = $this->request('access');
        $this->assertTrue(DataSubjectExecution::setSubject($request, $usersId));
        $this->assertNotNull(DataSubjectExecution::readableUser($usersId));

        $saved = $_SESSION['glpiactiveprofile'];
        try {
            $_SESSION['glpiactiveprofile'][User::$rightname] = 0;
            $this->assertTrue($request->can((int) $request->getID(), UPDATE));
            $this->assertNull(DataSubjectExecution::readableUser($usersId));
            $this->assertFalse(DataSubjectExecution::setSubject($request, $usersId));
            $this->assertFalse(DataSubjectExecution::setSubject($request, 0));
            $this->assertSame($usersId, DataSubjectExecution::subjectOf((int) $request->getID()));
            ob_start();
            DataSubjectExecution::displayTabContentForItem($request);
            $html = (string) ob_get_clean();
            $this->assertStringNotContainsString('Fictif', $html);
            $this->assertStringNotContainsString('export_pdf', $html);
            $this->assertStringNotContainsString('set_subject', $html);
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
    }
}
