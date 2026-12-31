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

/**
 * Courriels mis en file par GLPI pendant un test : adresse de chaque destinataire. Tout est annulé avec
 * la transaction du test.
 */
trait MailQueueTrait
{
    /** Active le courriel et vide la file pour ces types, le temps du test. */
    private function withMail(\Closure $test): void
    {
        global $CFG_GLPI, $DB;

        $saved = [];
        $mail = [
            'use_notifications' => 1, 'notifications_mailing' => 1,
            'admin_email' => 'glpi@example.test', 'from_email' => 'glpi@example.test',
        ];
        foreach ($mail as $key => $value) {
            $saved[$key] = $CFG_GLPI[$key] ?? null;
            $CFG_GLPI[$key] = $value;
        }
        $DB->delete('glpi_queuednotifications', ['id' => ['>', 0]]);
        try {
            $test();
        } finally {
            // Clé par clé : GLPI 12 garde sa configuration dans un objet, pas dans un tableau.
            foreach ($saved as $key => $value) {
                $CFG_GLPI[$key] = $value;
            }
        }
    }

    private function enableNotification(string $itemtype, string $event): int
    {
        global $DB;

        $where = ['itemtype' => $itemtype, 'event' => $event];
        $row = $DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->current();
        $this->assertIsArray($row, "Notification $event créée à l'installation.");
        $this->assertSame(0, (int) $row['is_active'], "Notification $event désactivée à l'installation.");
        $DB->update('glpi_notifications', ['is_active' => 1], ['id' => (int) $row['id']]);

        return (int) $row['id'];
    }

    /** @return list<string> destinataires des messages en file, triés */
    private function recipients(string $itemtype): array
    {
        global $DB;

        $request = $DB->request(['FROM' => 'glpi_queuednotifications', 'WHERE' => ['itemtype' => $itemtype]]);
        $list = array_map(strval(...), array_column(iterator_to_array($request, false), 'recipient'));
        sort($list);

        return $list;
    }

    private function lastBody(string $itemtype): string
    {
        global $DB;

        $row = $DB->request([
            'FROM' => 'glpi_queuednotifications', 'WHERE' => ['itemtype' => $itemtype],
            'ORDER' => 'id DESC', 'LIMIT' => 1,
        ])->current();

        return is_array($row) ? $row['name'] . "\n" . $row['body_text'] : '';
    }

    /** Compte avec une adresse, et le profil donné dans l'entité (0 : aucun profil). */
    private function mailUser(string $name, int $profileId, int $entity = 0): int
    {
        global $DB;

        $id = $this->createTestUser($name, 'Fictif');
        $DB->delete('glpi_profiles_users', ['users_id' => $id]);
        if ($profileId > 0) {
            $DB->insert('glpi_profiles_users', [
                'users_id' => $id, 'profiles_id' => $profileId, 'entities_id' => $entity, 'is_recursive' => 1,
            ]);
        }
        $DB->insert('glpi_useremails', [
            'users_id' => $id, 'is_default' => 1, 'email' => strtolower($name) . '@example.test',
        ]);

        return $id;
    }

    /** $substitute remplace $holder, absent depuis hier et pour une semaine. */
    private function absent(int $holder, int $substitute): void
    {
        global $DB;

        $DB->update('glpi_users', [
            'substitution_start_date' => date('Y-m-d H:i:s', strtotime('-1 day')),
            'substitution_end_date'   => date('Y-m-d H:i:s', strtotime('+7 days')),
        ], ['id' => $holder]);
        $DB->insert('glpi_validatorsubstitutes', ['users_id' => $holder, 'users_id_substitute' => $substitute]);
    }
}
