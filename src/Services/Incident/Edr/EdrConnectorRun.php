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

namespace GlpiPlugin\Grcmanager\Services\Incident\Edr;

use CronTask;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidenceProvider;
use Session;

/**
 * Issue #1918 : passage de lecture et données d'écran communs aux connecteurs EDR (CrowdStrike
 * Falcon, Trend Vision One), extraits de CrowdStrikeFalconAlert sans changement de comportement :
 * enchaînement des listes, journal de la tâche automatique, couverture du parc, carte de revue des
 * alertes et état de la tâche dans le bloc de réglage.
 *
 * S'utilise avec EdrProposalWorkflow. La classe déclare en plus la constante SKIPPED (liste non
 * lue pendant ce passage) et la méthode getStepLabels() ; sa table AGENTS_TABLE a les colonnes
 * is_active, computers_id et date_mod.
 */
trait EdrConnectorRun
{
    /**
     * @return array<string, string>
     */
    abstract public static function getStepLabels(): array;

    /**
     * Lit les listes dans l'ordre. Après une erreur de $blocking, les suivantes ne sont pas lues.
     *
     * @param array<string, callable(): array{items: int, new: int, complete: bool, error: string}> $readers
     * @param list<string> $blocking
     * @return array<string, array{items: int, new: int, complete: bool, error: string}>
     */
    protected static function runEdrSteps(array $readers, array $blocking): array
    {
        $steps = [];
        $stop = false;
        foreach ($readers as $list => $reader) {
            if ($stop) {
                $steps[$list] = ['items' => 0, 'new' => 0, 'complete' => false, 'error' => static::SKIPPED];
                continue;
            }
            $steps[$list] = $reader();
            $stop = in_array($steps[$list]['error'], $blocking, true);
        }

        return $steps;
    }

    /**
     * Volume et erreurs d'un passage dans le journal de la tâche automatique (code d'erreur et
     * libellé seulement : ni secret, ni jeton). Renvoie le résultat attendu de la tâche.
     *
     * @param array<string, array{items: int, new: int, complete: bool, error: string}> $steps
     */
    protected static function logEdrSteps(CronTask $task, string $vendor, array $steps): int
    {
        $volume = 0;
        foreach ($steps as $name => $step) {
            $volume += $step['items'];
            if ($step['error'] !== '') {
                $task->log(sprintf('%s %s: %s', $vendor, $name, static::errorLabel($step['error'])));
            }
        }
        $task->addVolume($volume);

        return $volume > 0 ? 1 : 0;
    }

    /**
     * Couverture du parc visible (ordinateurs des entités actives), d'après les postes lus.
     * « inactive » : postes que la console n'a pas vus récemment.
     *
     * @return array{agents: int, active: int, covered: int, computers: int, rate: float|null,
     *     inactive: int, updated: string}
     */
    protected static function edrFleetCoverage(): array
    {
        global $DB;

        $total = 0;
        $active = 0;
        $covered = [];
        $updated = '';
        $request = [
            'SELECT' => ['is_active', 'computers_id', 'date_mod'],
            'FROM'   => static::AGENTS_TABLE,
        ];
        foreach ($DB->request($request) as $row) {
            $total++;
            $updated = max($updated, (string) $row['date_mod']);
            if ((int) $row['is_active'] !== 1) {
                continue;
            }
            $active++;
            if ((int) $row['computers_id'] > 0) {
                $covered[(int) $row['computers_id']] = true;
            }
        }
        $computerIds = WazuhEvidenceProvider::visibleComputerIds();

        return WazuhEvidence::coverage(
            $total,
            $active,
            count(array_intersect_key($covered, $computerIds)),
            count($computerIds)
        ) + [
            'inactive' => $total - $active,
            'updated'  => $updated,
        ];
    }

    /**
     * Carte de revue de l'import EDR (_edr_vendor_review.html.twig) : null si le connecteur n'est
     * pas configuré et que rien n'attend.
     *
     * @param array{prefix: string, anchor: string, vendor: string, labels: array<string, string>} $identity
     * @param array{date: string, steps: array<string, mixed>}|null $run bilan du dernier passage
     * @param string $configAnchor ancre du bloc de réglage
     * @return array<string, mixed>|null
     */
    protected static function edrReview(
        array $identity,
        bool $configured,
        bool $enabled,
        ?array $run,
        string $configAnchor
    ): ?array {
        global $DB;

        if (!$DB->tableExists(static::getTable())) {
            return null;
        }
        $pending = static::pendingForCurrentUser();
        if (!$configured && $pending['total'] === 0) {
            return null;
        }
        $canEditConfig = (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE);

        return $identity + [
            'rows'         => static::reviewRows($pending['rows']),
            'total'        => $pending['total'],
            'enabled'      => $enabled,
            'last_run'     => $run['date'] ?? '',
            'kinds'        => ['alert' => __('Alert', 'grcmanager')],
            'severities'   => \PluginGrcmanagerSecurityIncident::getSeverities(),
            'can_import'   => SecurityIncidentEdrImport::canImport(),
            'config_url'   => $canEditConfig ? ConfigTabs::anchorUrl($configAnchor) : '',
            'can_fetch'    => $canEditConfig && $configured,
            'steps'        => $run['steps'] ?? [],
            'step_labels'  => static::getStepLabels(),
            'error_labels' => static::errorLabels(),
            'agents'       => $DB->tableExists(static::AGENTS_TABLE)
                ? static::unmatchedAgents() : ['rows' => [], 'total' => 0, 'agents' => 0],
        ];
    }

    /**
     * État de la tâche automatique et libellés du dernier passage, pour le bloc de réglage
     * (config/_edr_connector_status.html.twig).
     *
     * @return array{cron_url: string, cron_active: bool, step_labels: array<string, string>,
     *     error_labels: array<string, string>}
     */
    protected static function edrTaskData(): array
    {
        $task = new CronTask();
        $hasTask = $task->getFromDBbyName(static::class, static::cronName());

        return [
            'cron_url'     => $hasTask ? CronTask::getFormURLWithID($task->getID()) : '',
            'cron_active'  => $hasTask && (int) $task->fields['state'] !== CronTask::STATE_DISABLE,
            'step_labels'  => static::getStepLabels(),
            'error_labels' => static::errorLabels(),
        ];
    }
}
