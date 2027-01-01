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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use Config;
use CronTask;
use GlpiPlugin\Grcmanager\Install\AccountActivityTables;
use GlpiPlugin\Grcmanager\Services\Access\DocumentDownloadRules as Rules;
use Session;

/**
 * Issue #1823 : journal facultatif des téléchargements de tous les documents GLPI (les documents
 * restreints du plugin ont déjà le leur, DocumentAccess, issue #140). Désactivé par défaut ; réglé
 * dans la configuration du plugin (onglet Personnes et politiques) : durée de conservation bornée et
 * comptes techniques exclus (agent d'inventaire, collecteur).
 *
 * Le téléchargement passe par front/document.send.php du cœur. Le contrôle Hooks::ITEM_CAN du
 * plugin (RestrictedDocument::itemCan()) a lieu avant la fin des vérifications de GLPI : la ligne
 * n'est écrite qu'en fin de requête, et seulement si le fichier est réellement parti (en-tête
 * Content-Disposition envoyé). Rien n'est écrit sans session (aucun point d'entrée public).
 *
 * Lecture : seulement dans la vue « Activité d'un compte » (droit des registres sensibles). Lignes
 * d'un utilisateur supprimées quand il est purgé de GLPI ; lignes expirées supprimées chaque jour
 * par la tâche `documentdownloadretention`.
 */
class DocumentDownload extends CommonGLPI
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'document_download_log';
    public const RETENTION_KEY = 'document_download_retention_days';
    public const EXCLUDED_KEY = 'document_download_excluded_users';
    public const CRON_NAME = 'documentdownloadretention';

    /** @var array<int, true> */
    private static array $pending = [];

    public static function getTable(): string
    {
        return AccountActivityTables::DOWNLOADS;
    }

    public static function getTypeName($nb = 0)
    {
        return __('Document downloads log', 'grcmanager');
    }

    /**
     * @return array{enabled: bool, retention: int, excluded: list<int>}
     */
    public static function settings(): array
    {
        $values = Config::getConfigurationValues(
            self::CONFIG_CONTEXT,
            [self::ENABLED_KEY, self::RETENTION_KEY, self::EXCLUDED_KEY]
        );

        return [
            'enabled'   => (bool) (int) ($values[self::ENABLED_KEY] ?? 0),
            'retention' => Rules::normalizeRetention($values[self::RETENTION_KEY] ?? null),
            'excluded'  => Rules::normalizeExcluded($values[self::EXCLUDED_KEY] ?? '[]'),
        ];
    }

    /**
     * Enregistre les réglages saisis ; chaque changement est inscrit au journal d'audit.
     *
     * @param array<string, mixed> $input
     */
    public static function saveSettings(array $input): bool
    {
        $before = self::settings();
        $after = [
            'enabled'   => !empty($input[self::ENABLED_KEY]),
            'retention' => Rules::normalizeRetention($input[self::RETENTION_KEY] ?? null),
            'excluded'  => Rules::normalizeExcluded($input[self::EXCLUDED_KEY] ?? []),
        ];
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [
            self::ENABLED_KEY   => $after['enabled'] ? '1' : '0',
            self::RETENTION_KEY => (string) $after['retention'],
            self::EXCLUDED_KEY  => (string) json_encode($after['excluded']),
        ]);
        if ($before !== $after) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [
                    self::ENABLED_KEY   => $after['enabled'],
                    self::RETENTION_KEY => $after['retention'],
                    self::EXCLUDED_KEY  => $after['excluded'],
                ],
            ]);
        }

        return $before !== $after;
    }

    public static function log(int $documentsId, int $usersId, string $ip, ?string $date = null): bool
    {
        global $DB;

        if ($documentsId <= 0 || $usersId <= 0 || !$DB->tableExists(self::getTable())) {
            return false;
        }

        return (bool) $DB->insert(self::getTable(), [
            'documents_id'  => $documentsId,
            'users_id'      => $usersId,
            'ip'            => mb_substr($ip, 0, 45),
            'date_download' => $date ?? date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Appelé par le contrôle d'accès des documents (Hooks::ITEM_CAN) pour un document qui n'est pas au
     * registre des documents restreints : note le téléchargement en fin de requête si le réglage est
     * actif, si la requête télécharge bien ce document et si le compte n'est pas exclu.
     */
    public static function logWhenSent(int $documentsId): void
    {
        if (isset(self::$pending[$documentsId]) || !DocumentAccess::isDownloadOf($documentsId)) {
            return;
        }
        $usersId = (int) Session::getLoginUserID();
        if ($usersId <= 0) {
            return;
        }
        if (!self::isLogged($usersId)) {
            return;
        }
        self::$pending[$documentsId] = true;
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        register_shutdown_function(static function () use ($documentsId, $usersId, $ip): void {
            foreach (headers_list() as $header) {
                if (stripos($header, 'Content-Disposition:') === 0) {
                    self::log($documentsId, $usersId, $ip);

                    return;
                }
            }
        });
    }

    /** Issue #2056 : lien web ouvert par le plugin, noté comme le téléchargement d'un fichier. */
    public static function recordOpening(int $documentsId): bool
    {
        $usersId = (int) Session::getLoginUserID();

        return $usersId > 0 && self::isLogged($usersId)
            && self::log($documentsId, $usersId, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    }

    private static function isLogged(int $usersId): bool
    {
        $settings = self::settings();

        return $settings['enabled'] && !in_array($usersId, $settings['excluded'], true);
    }

    /** Supprime les lignes d'un utilisateur purgé de GLPI ; renvoie le nombre de lignes supprimées. */
    public static function purgeUser(int $usersId): int
    {
        global $DB;

        if ($usersId <= 0 || !$DB->tableExists(self::getTable())) {
            return 0;
        }
        $DB->delete(self::getTable(), ['users_id' => $usersId]);

        return (int) $DB->affectedRows();
    }

    /** Supprime les lignes plus anciennes que la durée donnée ; renvoie le nombre supprimé. */
    public static function purgeExpired(int $days, string $now): int
    {
        global $DB;

        $limit = Rules::retentionLimit($days, $now);
        if ($limit === null || !$DB->tableExists(self::getTable())) {
            return 0;
        }
        $DB->delete(self::getTable(), ['date_download' => ['<', $limit]]);

        return (int) $DB->affectedRows();
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'Document downloads log: delete the entries past the retention period',
                'grcmanager'
            )]
            : [];
    }

    /**
     * Tâche quotidienne : supprime les téléchargements notés au-delà de la durée de conservation,
     * que le journal soit actif ou non (des lignes peuvent rester après sa désactivation).
     */
    public static function cronDocumentdownloadretention(CronTask $task): int
    {
        $done = self::purgeExpired(self::settings()['retention'], date('Y-m-d H:i:s'));
        $task->addVolume($done);

        return $done > 0 ? 1 : 0;
    }
}
