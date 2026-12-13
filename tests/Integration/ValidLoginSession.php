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
 * Issue #1513 : session de connexion valide pour le code qui appelle Session::checkRight() (blocs de
 * la configuration, pages). Le cœur contrôle d'abord la session (Session::checkValidSessionId()) :
 * identifiant de session, profil du compte « glpi » (Super-Admin, id 4) sur l'entité racine et, en
 * GLPI 12, session de connexion enregistrée (glpi_users_sessions, ligne annulée avec la transaction
 * du test). Les droits du profil restent ceux de la session du test : la date de mise à jour des
 * droits est placée dans le futur pour que le cœur ne les recharge pas depuis la base.
 *
 * À appeler dans setUp() après parent::setUp() ; restoreLoginSession() dans tearDown() avant
 * parent::tearDown().
 */
trait ValidLoginSession
{
    /** @var array<string, mixed> */
    private array $savedLoginSession = [];

    private function openValidLoginSession(): void
    {
        global $DB;

        foreach (['valid_id', 'login_session_uid', 'glpiactiveprofile'] as $key) {
            $this->savedLoginSession[$key] = $_SESSION[$key] ?? null;
        }
        $_SESSION['valid_id'] = session_id();
        $_SESSION['glpiactiveprofile']['id'] ??= 4;
        $_SESSION['glpiactiveprofile']['last_rights_update'] = '9999-12-31 23:59:59';
        if ($DB->tableExists('glpi_users_sessions')) {
            $uid = 'phpunit-' . bin2hex(random_bytes(8));
            $row = ['login_session_uid' => $uid, 'users_id' => (int) $_SESSION['glpiID']];
            // Autres colonnes obligatoires sans valeur par défaut (session_file...) : valeur neutre.
            foreach ($DB->listFields('glpi_users_sessions') as $name => $column) {
                if (
                    isset($row[$name]) || ($column['Null'] ?? 'YES') !== 'NO' || ($column['Default'] ?? null) !== null
                    || str_contains((string) ($column['Extra'] ?? ''), 'auto_increment')
                ) {
                    continue;
                }
                $type = strtolower((string) ($column['Type'] ?? ''));
                $row[$name] = match (true) {
                    str_contains($type, 'int') || str_contains($type, 'decimal') => 0,
                    str_contains($type, 'date') || str_contains($type, 'time') => date('Y-m-d H:i:s'),
                    default => 'phpunit',
                };
            }
            $DB->insert('glpi_users_sessions', $row);
            $_SESSION['login_session_uid'] = $uid;
        }
    }

    private function restoreLoginSession(): void
    {
        foreach ($this->savedLoginSession as $key => $value) {
            if ($value === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $value;
            }
        }
        $this->savedLoginSession = [];
    }
}
