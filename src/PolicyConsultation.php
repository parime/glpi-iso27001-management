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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\PolicyLibraryAccessTables;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalConfig;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLibraryRules as Rules;
use Html;
use Session;

/**
 * Issue #1783 (lot 4) : journal de consultation facultatif d'une politique dans « Mes politiques ».
 *
 * - Une case par politique (`log_consultations`), décochée par défaut. Case décochée : aucune
 *   ligne n'est écrite.
 * - Case cochée : chaque ouverture de la politique (page de lecture de « Mes politiques », ou
 *   téléchargement d'un de ses documents par un lecteur) écrit qui, quand et quelle version.
 * - Lecture : onglet « Journal de consultation » de la politique, réservé aux gestionnaires
 *   (droit de modifier les politiques). Données personnelles : lignes supprimées avec la politique.
 * - Issue #1826 : lignes d'un utilisateur supprimées quand il est purgé de GLPI (Hooks::ITEM_PURGE
 *   sur User), et lignes plus anciennes que la durée de conservation (365 jours par défaut, 0 :
 *   sans limite, réglage du bloc de la bibliothèque des politiques) supprimées chaque jour par la
 *   tâche automatique `policyconsultationretention`.
 */
class PolicyConsultation extends CommonDBTM
{
    public const RIGHTNAME = SectionRights::POLICY;

    /** Nombre de lignes montrées dans l'onglet (les plus récentes). */
    public const TAB_LIMIT = 500;

    /** Issue #1826 : clé de la durée de conservation (jours) dans la configuration du plugin. */
    public const RETENTION_KEY = 'policy_consultation_retention_days';

    /** Issue #1826 : nom de la tâche automatique de suppression des lignes expirées. */
    public const CRON_NAME = 'policyconsultationretention';

    public static function getTable($classname = null)
    {
        return PolicyLibraryAccessTables::CONSULTATIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return __('Consultation log', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-eye-check';
    }

    /** Lecture : gestionnaires des politiques seulement (canReadLog()). */
    public static function canView(): bool
    {
        return self::canReadLog();
    }

    /** Aucune saisie à la main : le journal n'est écrit que par la bibliothèque. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canUpdate(): bool
    {
        return false;
    }

    public static function canDelete(): bool
    {
        return false;
    }

    public static function canPurge(): bool
    {
        return false;
    }

    /** Gestionnaires des politiques : droit de modifier les politiques. */
    public static function canReadLog(): bool
    {
        return (bool) Session::haveRight(Policy::RIGHTNAME, UPDATE);
    }

    /**
     * Note l'ouverture de la politique par la personne, seulement si la case de la politique est
     * cochée. Renvoie vrai si une ligne a été écrite.
     */
    public static function recordIfEnabled(int $policyId, int $usersId): bool
    {
        global $DB;

        $policy = new Policy();
        if ($usersId <= 0 || !$policy->getFromDB($policyId) || empty($policy->fields['log_consultations'])) {
            return false;
        }

        return (bool) $DB->insert(self::getTable(), [
            'plugin_grcmanager_policies_id' => $policyId,
            'users_id'                      => $usersId,
            'version'                       => mb_substr((string) ($policy->fields['version'] ?? ''), 0, 32),
            'date_consultation'             => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
    }

    /** Supprime le journal d'une politique (politique purgée). */
    public static function purgePolicy(int $policyId): void
    {
        global $DB;

        $DB->delete(self::getTable(), ['plugin_grcmanager_policies_id' => $policyId]);
    }

    /**
     * Issue #1826 : supprime le journal d'un utilisateur (utilisateur purgé de GLPI). Renvoie le
     * nombre de lignes supprimées.
     */
    public static function purgeUser(int $usersId): int
    {
        global $DB;

        if ($usersId <= 0 || !$DB->tableExists(self::getTable())) {
            return 0;
        }
        $DB->delete(self::getTable(), ['users_id' => $usersId]);

        return (int) $DB->affectedRows();
    }

    /** Issue #1826 : durée de conservation réglée, en jours (0 : sans limite). */
    public static function retentionDays(): int
    {
        $values = Config::getConfigurationValues(PolicyApprovalConfig::CONTEXT, [self::RETENTION_KEY]);

        return Rules::normalizeConsultationRetention($values[self::RETENTION_KEY] ?? null);
    }

    /**
     * Issue #1826 : enregistre la durée saisie, bornée. Renvoie vrai si elle a changé.
     */
    public static function saveRetention(mixed $days): bool
    {
        $before = self::retentionDays();
        $after = Rules::normalizeConsultationRetention($days);
        Config::setConfigurationValues(PolicyApprovalConfig::CONTEXT, [self::RETENTION_KEY => $after]);
        if ($before !== $after) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [self::RETENTION_KEY => $after],
            ]);
        }

        return $before !== $after;
    }

    /**
     * Issue #1826 : réglage montré dans le bloc de la bibliothèque des politiques.
     *
     * @return array{days: int, max: int, default: int}
     */
    public static function retentionConfig(): array
    {
        return [
            'days'    => self::retentionDays(),
            'max'     => Rules::CONSULTATION_RETENTION_MAX_DAYS,
            'default' => Rules::CONSULTATION_RETENTION_DEFAULT_DAYS,
        ];
    }

    /**
     * Issue #1826 : supprime les consultations plus anciennes que la durée donnée, comptée depuis
     * l'instant donné (Y-m-d H:i:s). Sans effet pour 0 (sans limite). Renvoie le nombre de lignes
     * supprimées.
     */
    public static function purgeExpired(int $days, string $now): int
    {
        global $DB;

        $limit = Rules::consultationRetentionLimit($days, $now);
        if ($limit === null || !$DB->tableExists(self::getTable())) {
            return 0;
        }
        $DB->delete(self::getTable(), ['date_consultation' => ['<', $limit]]);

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
                'Policy consultation log: delete the entries past the retention period',
                'grcmanager'
            )]
            : [];
    }

    /**
     * Issue #1826 : tâche quotidienne, supprime les consultations plus anciennes que la durée de
     * conservation réglée. Sans effet si la durée est 0 (sans limite).
     */
    public static function cronPolicyconsultationretention(CronTask $task): int
    {
        $done = self::purgeExpired(self::retentionDays(), date('Y-m-d H:i:s'));
        $task->addVolume($done);

        return $done > 0 ? 1 : 0;
    }

    public static function countFor(int $policyId): int
    {
        return countElementsInTable(self::getTable(), ['plugin_grcmanager_policies_id' => $policyId]);
    }

    /**
     * Lignes du journal d'une politique, les plus récentes d'abord.
     *
     * @return list<array{user: string, date: string, version: string}>
     */
    public static function rowsFor(int $policyId, int $limit = self::TAB_LIMIT): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['plugin_grcmanager_policies_id' => $policyId],
                'ORDER' => ['date_consultation DESC', 'id DESC'],
                'LIMIT' => $limit,
            ]) as $row
        ) {
            $rows[] = [
                'user'    => (string) getUserName((int) $row['users_id']),
                'date'    => Html::convDateTime((string) $row['date_consultation']),
                'version' => (string) $row['version'],
            ];
        }

        return $rows;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Policy || $item->isNewItem() || !self::canReadLog()) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(),
            $_SESSION['glpishow_count_on_tabs'] ? self::countFor($item->getID()) : 0,
            null,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem().
        if (!$item instanceof Policy || !self::canReadLog() || !$item->can($item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/policy_consultation_tab.html.twig', [
            'enabled' => !empty($item->fields['log_consultations']),
            'total'   => self::countFor($item->getID()),
            'rows'    => self::rowsFor($item->getID()),
            'limit'   => self::TAB_LIMIT,
        ]);

        return true;
    }
}
