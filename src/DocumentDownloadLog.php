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

use CommonDBTM;
use CommonGLPI;
use Config;
use CronTask;
use Document;
use GlpiPlugin\Grcmanager\Services\AccountActivity\AccountActivityRules as Rules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;

/**
 * Issue #1823 : traçabilité facultative du téléchargement de TOUS les documents (désactivée par
 * défaut), lue par la vue « Activité d'un compte ».
 *
 * Même mécanisme que les documents restreints (issue #140, DocumentAccess) : GLPI 11 n'a pas de
 * point d'accroche propre au téléchargement. front/document.send.php appelle
 * Document::canViewFile(), qui passe par CommonDBTM::can() et donc par Hooks::ITEM_CAN sur
 * Document (RestrictedDocument::itemCan()). Pour un document hors du registre des documents
 * restreints, et seulement pendant une requête front/document.send.php?docid=N, l'accès est noté en
 * fin de requête si le fichier est réellement parti (en-tête Content-Disposition). La ligne porte
 * itemtype = Document, ce qui la distingue des téléchargements de documents restreints.
 *
 * Données personnelles : durée de conservation réglable (365 jours par défaut, 0 : sans limite),
 * tâche quotidienne `documentdownloadretention` ; lignes d'un utilisateur purgé supprimées ; comptes
 * techniques exclus (agent d'inventaire, collecteur) par leur identifiant de connexion.
 */
class DocumentDownloadLog extends CommonGLPI
{
    public const ENABLED_KEY = 'account_activity_log_all_downloads';
    public const RETENTION_KEY = 'account_activity_download_retention_days';
    public const EXCLUDED_KEY = 'account_activity_excluded_accounts';

    public const CRON_NAME = 'documentdownloadretention';

    public static function getTypeName($nb = 0)
    {
        return __('Document downloads', 'grcmanager');
    }

    /**
     * Réglages enregistrés.
     *
     * @return array{enabled: bool, retention_days: int, excluded: list<string>}
     */
    public static function config(): array
    {
        $values = Config::getConfigurationValues(
            PolicyApprovalConfig::CONTEXT,
            [self::ENABLED_KEY, self::RETENTION_KEY, self::EXCLUDED_KEY]
        );
        $excluded = json_decode((string) ($values[self::EXCLUDED_KEY] ?? ''), true);

        return [
            'enabled'        => (int) ($values[self::ENABLED_KEY] ?? 0) === 1,
            'retention_days' => Rules::normalizeRetention($values[self::RETENTION_KEY] ?? null),
            'excluded'       => Rules::parseExcluded(is_array($excluded) ? $excluded : []),
        ];
    }

    /**
     * Enregistre les réglages saisis. Renvoie vrai si quelque chose a changé ; le changement est
     * inscrit au journal d'audit du plugin.
     */
    public static function saveConfig(mixed $enabled, mixed $retentionDays, mixed $excluded): bool
    {
        $before = self::config();
        $after = [
            'enabled'        => (string) (is_scalar($enabled) ? $enabled : '') === '1',
            'retention_days' => Rules::normalizeRetention($retentionDays),
            'excluded'       => Rules::parseExcluded($excluded),
        ];
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [
            self::ENABLED_KEY   => $after['enabled'] ? 1 : 0,
            self::RETENTION_KEY => $after['retention_days'],
            self::EXCLUDED_KEY  => (string) json_encode($after['excluded'], JSON_UNESCAPED_UNICODE),
        ]);
        if ($before === $after) {
            return false;
        }
        AuditLog::record('config_change', 'Config', 0, 0, 'success', [
            'changes' => [
                self::ENABLED_KEY   => $after['enabled'] ? 1 : 0,
                self::RETENTION_KEY => $after['retention_days'],
                self::EXCLUDED_KEY  => $after['excluded'],
            ],
        ]);

        return true;
    }

    /**
     * Hooks::ITEM_CAN sur Document (après le contrôle des documents restreints) : note le
     * téléchargement d'un document hors du registre, si l'option est cochée et que le compte n'est
     * pas exclu.
     */
    public static function onDocumentCan(CommonDBTM $document): void
    {
        if (
            !$document instanceof Document
            || $document->isNewItem()
            || !DocumentAccess::isDownloadOf($document->getID())
            || RestrictedDocument::sourceOf($document->getID()) !== null
        ) {
            return;
        }
        $config = self::config();
        if (!$config['enabled'] || Rules::isExcluded((string) ($_SESSION['glpiname'] ?? ''), $config['excluded'])) {
            return;
        }
        DocumentAccess::logWhenSent($document->getID(), Document::class, $document->getID());
    }

    /** Supprime les téléchargements notés d'un utilisateur purgé de GLPI (pas ceux des documents restreints). */
    public static function purgeUser(int $usersId): int
    {
        global $DB;

        if ($usersId <= 0) {
            return 0;
        }
        $DB->delete(DocumentAccess::TABLE, ['users_id' => $usersId, 'itemtype' => Document::class]);

        return (int) $DB->affectedRows();
    }

    /**
     * Supprime les téléchargements notés plus anciens que la durée donnée (sans effet pour 0), sans
     * toucher à l'historique des documents restreints. Renvoie le nombre de lignes supprimées.
     */
    public static function purgeExpired(int $days, string $now): int
    {
        global $DB;

        $limit = Rules::retentionLimit($days, $now);
        if ($limit === null) {
            return 0;
        }
        $DB->delete(DocumentAccess::TABLE, [
            'itemtype'    => Document::class,
            'date_access' => ['<', $limit],
        ]);

        return (int) $DB->affectedRows();
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __('Document downloads: delete the entries past the retention period', 'grcmanager')]
            : [];
    }

    public static function cronDocumentdownloadretention(CronTask $task): int
    {
        $done = self::purgeExpired(self::config()['retention_days'], date('Y-m-d H:i:s'));
        $task->addVolume($done);

        return $done > 0 ? 1 : 0;
    }
}
