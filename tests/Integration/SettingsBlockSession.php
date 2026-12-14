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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\RedirectException;
use GLPIKey;

/**
 * Issue #1513 : envoi d'un formulaire de la page de configuration du plugin comme depuis le
 * navigateur (ConfigBlock::handle()), avec une session valide au sens de
 * Session::checkValidSessionId() (appelée par Session::checkRight()). Même mécanisme que
 * ConnectorSettingsBlocksTest. À appeler dans setUp() et tearDown() de la classe de test.
 */
trait SettingsBlockSession
{
    /** @var array<string, mixed> */
    private array $blockSession = [];

    private function openBlockSession(): void
    {
        global $DB;

        $this->blockSession = ['profile' => $_SESSION['glpiactiveprofile'] ?? []];
        foreach (['valid_id', 'login_session_uid', 'MESSAGE_AFTER_REDIRECT'] as $key) {
            $this->blockSession[$key] = $_SESSION[$key] ?? null;
        }
        $_SESSION['valid_id'] = session_id();
        $_SESSION['glpiactiveprofile']['id'] ??= 4;
        // Profil déjà à jour : les droits réduits par un test ne sont pas rechargés depuis la base.
        $_SESSION['glpiactiveprofile']['last_rights_update'] = '2999-12-31 00:00:00';
        if ($DB->tableExists('glpi_users_sessions')) {
            $uid = 'phpunit-' . bin2hex(random_bytes(8));
            $DB->insert('glpi_users_sessions', [
                'users_id'          => (int) $_SESSION['glpiID'],
                'login_session_uid' => $uid,
                'session_file'      => 'sess_phpunit',
                'ip_address'        => '127.0.0.1',
                'user_agent'        => 'PHPUnit',
                'auth_type'         => 1,
                'created_at'        => date('Y-m-d H:i:s'),
            ]);
            $_SESSION['login_session_uid'] = $uid;
        }
    }

    private function closeBlockSession(): void
    {
        $_POST = [];
        foreach (['valid_id', 'login_session_uid', 'MESSAGE_AFTER_REDIRECT'] as $key) {
            if ($this->blockSession[$key] === null) {
                unset($_SESSION[$key]);
            } else {
                $_SESSION[$key] = $this->blockSession[$key];
            }
        }
        $_SESSION['glpiactiveprofile'] = $this->blockSession['profile'];
    }

    /**
     * Tous les droits du profil actif ramenés à la lecture seule.
     */
    private function readOnlyProfile(): void
    {
        foreach ($_SESSION['glpiactiveprofile'] as $name => $value) {
            if (is_int($value) && !in_array($name, ['id'], true)) {
                $_SESSION['glpiactiveprofile'][$name] = $value > 0 ? READ : 0;
            }
        }
    }

    /**
     * @param class-string $block
     * @param array<string, mixed> $post
     * @return array{result: string, errors: int, infos: int}
     */
    private function submit(string $block, array $post): array
    {
        $_POST = $post;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        try {
            $result = $block::handle() ? 'handled' : 'ignored';
        } catch (RedirectException $e) {
            $result = 'redirect';
        } catch (AccessDeniedHttpException $e) {
            $result = 'denied';
        } finally {
            $_POST = [];
        }
        $messages = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];

        return [
            'result' => $result,
            'errors' => count($messages[ERROR] ?? []),
            'infos'  => count($messages[INFO] ?? []) + count($messages[WARNING] ?? []),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderBlock(string $template, array $data): string
    {
        return TemplateRenderer::getInstance()->render($template, $data + [
            'csrf_token' => 'phpunit-csrf', 'can_edit_config' => true, 'can_edit_sensitive' => true,
        ]);
    }

    /** Valeur brute en base, chiffrée par GLPI pour une configuration sécurisée. */
    private function assertEncrypted(string $key, string $plain): void
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['value'],
            'FROM'   => 'glpi_configs',
            'WHERE'  => ['context' => 'plugin:grcmanager', 'name' => $key],
        ])->current();
        $raw = (string) ($row['value'] ?? '');
        self::assertNotSame('', $raw, $key);
        self::assertStringNotContainsString($plain, $raw, $key . ' : secret en clair en base.');
        self::assertSame($plain, (new GLPIKey())->decrypt($raw), $key);
    }

    /** @return array<string, string> réglages du plugin (nom => valeur) */
    private function configRows(): array
    {
        global $DB;

        $rows = [];
        foreach ($DB->request(['FROM' => 'glpi_configs', 'WHERE' => ['context' => 'plugin:grcmanager']]) as $row) {
            $rows[(string) $row['name']] = (string) $row['value'];
        }
        ksort($rows);

        return $rows;
    }
}
