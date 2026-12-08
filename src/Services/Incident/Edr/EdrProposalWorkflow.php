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

use Computer;
use CronTask;
use GlpiPlugin\Grcmanager\SecurityIncidentEdrImport;
use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;
use PluginGrcmanagerSecurityIncident_Item;
use Session;

/**
 * Issue #850 : circuit commun des alertes d'un EDR proposées comme incidents de sécurité, partagé
 * par les connecteurs en lecture seule (SentinelOne #707, Sophos Central #850). Extrait de
 * SentinelOneAlert sans changement de comportement.
 *
 * Une alerte lue n'est JAMAIS un incident d'elle-même : elle est gardée comme proposition (statut
 * « pending »), revue dans l'écran de l'import EDR (Assistance > Incidents de sécurité), puis
 * créée par SecurityIncidentEdrImport::import() comme une ligne de fichier CSV (même anti-doublon
 * par identifiant d'alerte), ou écartée. Rien n'est jamais écrit vers l'éditeur.
 *
 * Cloisonnement par entité : une proposition prend l'entité de l'ordinateur GLPI reconnu, sinon
 * l'entité choisie dans la configuration du connecteur ; on ne voit et ne traite que celles de ses
 * entités.
 *
 * La classe qui l'utilise est un CommonDBTM (table des propositions) qui déclare les constantes
 * STATUS_PENDING, STATUS_IMPORTED, STATUS_IGNORED, AGENTS_TABLE (colonnes computer_name, serial,
 * os, computers_id), MAX_SHOWN et ERROR_CODES, et les méthodes errorLabel(), defaultEntityId(),
 * importSource() et cronName().
 */
trait EdrProposalWorkflow
{
    /** Entité des alertes dont l'ordinateur n'est pas reconnu dans GLPI (réglage du connecteur). */
    abstract public static function defaultEntityId(): int;

    /** Source inscrite dans le journal de l'import EDR (par exemple « SentinelOne API »). */
    abstract public static function importSource(): string;

    /** Nom de la tâche automatique de lecture. */
    abstract public static function cronName(): string;

    /** Message lisible d'un code d'erreur (jamais de secret ni d'adresse complète). */
    abstract public static function errorLabel(string $error): string;

    /**
     * Ordinateur GLPI d'un poste : numéro de série d'abord, puis nom exact (voir EdrComputerMatcher).
     */
    public static function matchComputer(string $name, string $serial): int
    {
        return EdrComputerMatcher::match($name, $serial);
    }

    /** Entité d'un ordinateur reconnu, sinon l'entité choisie dans la configuration. */
    protected static function entityFor(int $computerId): int
    {
        return EdrComputerMatcher::entityOf($computerId, static::defaultEntityId());
    }

    /**
     * Propositions en attente des entités actives de l'utilisateur, les plus récentes d'abord.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public static function pendingForCurrentUser(): array
    {
        global $DB;

        $where = ['status' => static::STATUS_PENDING] + getEntitiesRestrictCriteria(static::getTable(), '', '', false);
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => static::getTable(),
                'WHERE' => $where,
                'ORDER' => ['detected_at DESC', 'id DESC'],
                'LIMIT' => static::MAX_SHOWN,
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return ['rows' => $rows, 'total' => countElementsInTable(static::getTable(), $where)];
    }

    /**
     * Lignes affichées dans l'écran de vérification (ordinateur reconnu, entité, lien console).
     *
     * @param list<array<string, mixed>> $pending
     * @return list<array<string, mixed>>
     */
    protected static function reviewRows(array $pending): array
    {
        $rows = [];
        foreach ($pending as $row) {
            $computerId = (int) $row['computers_id'];
            $data = json_decode((string) $row['data'], true);
            $consoleUrl = is_array($data) ? (string) ($data['console_url'] ?? '') : '';
            $rows[] = [
                'id'           => (int) $row['id'],
                'kind'         => (string) $row['kind'],
                'name'         => (string) $row['name'],
                'detected_at'  => (string) $row['detected_at'],
                'severity'     => (string) $row['severity'],
                'hostname'     => (string) $row['hostname'],
                'username'     => (string) $row['username'],
                'computer'     => $computerId > 0 ? \Dropdown::getDropdownName(Computer::getTable(), $computerId) : '',
                'computer_url' => $computerId > 0 ? Computer::getFormURLWithID($computerId) : '',
                'entity'       => \Dropdown::getDropdownName('glpi_entities', (int) $row['entities_id']),
                // Lien vers la console seulement s'il est bien en HTTP(S).
                'console_url'  => preg_match('#^https?://#i', $consoleUrl) === 1 ? $consoleUrl : '',
            ];
        }

        return $rows;
    }

    /**
     * Crée un incident par proposition choisie (une alerte = une ligne de l'import EDR), dans
     * l'entité de la proposition, et y rattache l'ordinateur reconnu. Une proposition hors des
     * entités de l'utilisateur, déjà traitée ou déjà importée est ignorée.
     *
     * @param list<int> $ids
     * @return array{created: list<int>, updated: list<int>, skipped: int}
     */
    public static function importProposals(array $ids): array
    {
        $result = ['created' => [], 'updated' => [], 'skipped' => 0];
        if (!SecurityIncidentEdrImport::canImport()) {
            return $result;
        }
        foreach (array_unique($ids) as $id) {
            $proposal = new static();
            if (!self::canDecide($proposal, (int) $id)) {
                $result['skipped']++;
                continue;
            }
            $data = json_decode((string) $proposal->fields['data'], true);
            $data = is_array($data) ? array_map('strval', array_filter($data, 'is_scalar')) : [];
            $import = EdrCsvImport::toImportRow($data);
            $outcome = SecurityIncidentEdrImport::import(
                ['headers' => $import['headers'], 'rows' => [$import['row']]],
                $import['mapping'],
                'detection',
                'UTC',
                0,
                static::importSource(),
                hash('sha256', (string) $proposal->fields['data']),
                (int) $proposal->fields['entities_id']
            );
            $incidentId = (int) ($outcome['created'][0] ?? 0);
            if ($incidentId > 0) {
                $result['created'][] = $incidentId;
                $computerId = (int) $proposal->fields['computers_id'];
                if ($computerId > 0) {
                    self::linkComputer($incidentId, $computerId);
                }
            } else {
                $result['skipped']++;
            }
            self::decide((int) $id, static::STATUS_IMPORTED, $incidentId);
        }

        return $result;
    }

    /**
     * Écarte les propositions choisies (fausse alerte, déjà traitée ailleurs).
     *
     * @param list<int> $ids
     */
    public static function ignoreProposals(array $ids): int
    {
        $count = 0;
        if (!SecurityIncidentEdrImport::canImport()) {
            return 0;
        }
        foreach (array_unique($ids) as $id) {
            $proposal = new static();
            if (self::canDecide($proposal, (int) $id)) {
                self::decide((int) $id, static::STATUS_IGNORED, 0);
                $count++;
            }
        }

        return $count;
    }

    private static function canDecide(\CommonDBTM $proposal, int $id): bool
    {
        return $proposal->getFromDB($id)
            && $proposal->fields['status'] === static::STATUS_PENDING
            && Session::haveAccessToEntity((int) $proposal->fields['entities_id']);
    }

    private static function decide(int $id, string $status, int $incidentId): void
    {
        global $DB;

        $DB->update(static::getTable(), [
            'status'                                 => $status,
            'plugin_grcmanager_securityincidents_id' => $incidentId,
            'users_id'                               => (int) Session::getLoginUserID(),
            'date_mod'                               => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ], ['id' => $id, 'status' => static::STATUS_PENDING]);
    }

    private static function linkComputer(int $incidentId, int $computerId): void
    {
        $criteria = [
            'plugin_grcmanager_securityincidents_id' => $incidentId,
            'itemtype' => Computer::class,
            'items_id' => $computerId,
        ];
        if (countElementsInTable(PluginGrcmanagerSecurityIncident_Item::getTable(), $criteria) === 0) {
            (new PluginGrcmanagerSecurityIncident_Item())->add($criteria);
        }
    }

    /**
     * Postes de la console sans ordinateur GLPI reconnu (nom et numéro de série), pour les
     * rapprocher à la main dans l'inventaire.
     *
     * @return array{rows: list<array{computer_name: string, serial: string, os: string}>, total: int, agents: int}
     */
    public static function unmatchedAgents(int $limit = 20): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'SELECT' => ['computer_name', 'serial', 'os'],
                'FROM'   => static::AGENTS_TABLE,
                'WHERE'  => ['computers_id' => 0],
                'ORDER'  => ['computer_name'],
                'LIMIT'  => $limit,
            ]) as $row
        ) {
            $rows[] = [
                'computer_name' => (string) $row['computer_name'],
                'serial'        => (string) $row['serial'],
                'os'            => (string) $row['os'],
            ];
        }

        return [
            'rows'   => $rows,
            'total'  => countElementsInTable(static::AGENTS_TABLE, ['computers_id' => 0]),
            'agents' => countElementsInTable(static::AGENTS_TABLE),
        ];
    }

    /** La tâche automatique suit l'interrupteur du connecteur (désactivée par défaut). */
    public static function syncCronState(bool $enabled): void
    {
        $task = new CronTask();
        if ($task->getFromDBbyName(static::class, static::cronName())) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    protected static function errorLabels(): array
    {
        return array_combine(
            static::ERROR_CODES,
            array_map(static fn (string $code): string => static::errorLabel($code), static::ERROR_CODES)
        );
    }
}
