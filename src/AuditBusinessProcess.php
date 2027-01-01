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

use GlpiPlugin\Grcmanager\Install\AuditBusinessProcessTables as Tables;
use GlpiPlugin\Grcmanager\Services\Audit\IndependenceRules;
use GlpiPlugin\Grcmanager\Services\Audit\ProgrammeRules;
use GlpiPlugin\Grcmanager\Services\Perimeter\PerimeterRules;
use Html;
use Log;
use Session;

/**
 * Issue #2005 : processus métier (registre de continuité) visés par un audit interne. Un auditeur
 * responsable d'un de ces processus, ou membre du service qui en a la charge, est en conflit
 * d'indépendance (ISO 19011), comme pour la matrice des responsabilités : AuditProgramme::conflicts()
 * réunit les deux.
 *
 * Le nom d'un processus que la personne ne peut pas lire n'est jamais affiché, mais le conflit
 * compte toujours.
 */
final class AuditBusinessProcess
{
    public const AUDIT_FK = 'plugin_grcmanager_audits_id';
    public const PROCESS_FK = 'plugin_grcmanager_businessprocesses_id';

    /**
     * Processus métier que l'audit peut viser : lisibles par la personne, et dans l'entité de
     * l'audit ou visibles depuis elle.
     *
     * @return array<int, string> id => nom
     */
    public static function choices(Audit $audit): array
    {
        global $DB;

        if (!BusinessProcess::canView()) {
            return [];
        }
        $table = BusinessProcess::getTable();
        $entityId = (int) ($audit->fields['entities_id'] ?? 0);
        $parents = EntityPerimeter::parents();
        $chain = PerimeterRules::chain($entityId, $parents);
        $subtree = PerimeterRules::subtree($entityId, $parents);
        $choices = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => EntityPerimeter::criteria($table),
                'ORDER' => ['name', 'id'],
            ]) as $row
        ) {
            $fits = ProgrammeRules::processFitsAudit(
                (int) $row['entities_id'],
                !empty($row['is_recursive']),
                $chain,
                $subtree,
                !empty($audit->fields['is_recursive'])
            );
            if ($fits && (new BusinessProcess())->can((int) $row['id'], READ)) {
                $choices[(int) $row['id']] = (string) $row['name'];
            }
        }

        return $choices;
    }

    /** @return list<int> */
    public static function ids(int $auditId): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => [self::PROCESS_FK],
                'FROM'   => Tables::LINKS,
                'WHERE'  => [self::AUDIT_FK => $auditId],
                'ORDER'  => 'id',
            ]) as $row
        ) {
            $ids[] = (int) $row[self::PROCESS_FK];
        }

        return $ids;
    }

    /**
     * Remplace les processus métier de l'audit. Ceux que la personne ne peut pas choisir sont
     * ignorés à l'ajout et gardés s'ils étaient déjà enregistrés.
     *
     * @param array<mixed> $processIds
     */
    public static function set(Audit $audit, array $processIds): void
    {
        global $DB;

        $choices = self::choices($audit);
        $auditId = (int) $audit->getID();
        $current = array_values(array_intersect(self::ids($auditId), array_keys($choices)));
        $wanted = array_values(array_intersect(array_unique(array_map('intval', $processIds)), array_keys($choices)));
        $removed = array_values(array_diff($current, $wanted));
        $added = array_values(array_diff($wanted, $current));
        if ($removed !== []) {
            $DB->delete(Tables::LINKS, [self::AUDIT_FK => $auditId, self::PROCESS_FK => $removed]);
        }
        foreach ($added as $processId) {
            $DB->insert(Tables::LINKS, [
                self::AUDIT_FK   => $auditId,
                self::PROCESS_FK => $processId,
                'date_creation'  => date('Y-m-d H:i:s'),
            ]);
        }
        if ($added !== [] || $removed !== []) {
            // L'historique de l'audit se lit sans le droit des processus métier : un nombre, pas les noms.
            Log::history($auditId, Audit::class, [
                0,
                '',
                sprintf(__('Audited business processes: %d', 'grcmanager'), count(self::ids($auditId))),
            ], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
        }
    }

    /**
     * Noms des processus métier visés, pour l'affichage ; « non visible » pour ceux que la personne
     * ne peut pas lire.
     *
     * @return array<int, string>
     */
    public static function names(int $auditId): array
    {
        $names = [];
        foreach (self::ids($auditId) as $id) {
            $names[$id] = FormPreset::linkName(BusinessProcess::class, $id);
        }

        return $names;
    }

    /**
     * Conflits d'indépendance avec les processus métier visés, au format de AuditProgramme::conflicts().
     *
     * @param list<int> $auditors
     * @param array<int, list<int>> $groupsOfUser
     * @param AuditBatch|null $batch audits lus ensemble
     * @return list<array<string, mixed>>
     */
    public static function conflicts(
        int $auditId,
        array $auditors,
        array $groupsOfUser,
        ?AuditBatch $batch = null
    ): array {
        $ids = $batch?->businessProcessIds($auditId) ?? self::ids($auditId);
        if ($ids === [] || $auditors === []) {
            return [];
        }
        $linked = $batch?->linked() ?? (new LinkedItems())->load(BusinessProcess::class, $ids);
        $owners = [];
        foreach ($ids as $id) {
            $fields = $linked->get(BusinessProcess::class, $id)?->fields;
            if ($fields !== null) {
                $owners[$id] = ['users_id' => (int) $fields['users_id'], 'groups_id' => (int) $fields['groups_id']];
            }
        }
        // Issue #2042 : noms et justifications lus seulement s'il y a un conflit.
        $found = IndependenceRules::ownerConflicts($auditors, $groupsOfUser, $owners);
        $waivers = $found === [] ? [] : self::waivers($batch?->businessWaivers($auditId) ?? self::waiverRows($auditId));
        $conflicts = [];
        foreach ($found as $conflict) {
            $key = IndependenceRules::businessKey($conflict['users_id'], $conflict['process_id']);
            $conflicts[] = $conflict + [
                'key'        => $key,
                'user'       => $linked->userName($conflict['users_id']),
                'process'    => sprintf(
                    __('%1$s: %2$s', 'grcmanager'),
                    BusinessProcess::getTypeName(1),
                    $linked->linkName(BusinessProcess::class, $conflict['process_id'])
                ),
                'role_label' => $conflict['groups_id'] > 0
                    ? __('Department in charge of the business process', 'grcmanager')
                    : __('Owner of the business process', 'grcmanager'),
                'group'      => $conflict['groups_id'] > 0
                    ? (string) \Dropdown::getDropdownName('glpi_groups', $conflict['groups_id'])
                    : '',
                'waiver'     => $waivers[$key] ?? null,
                'measures'   => [],
            ];
        }

        return $conflicts;
    }

    /** @return list<array<string, mixed>> */
    private static function waiverRows(int $auditId): array
    {
        return LinkedItems::rowsBy(Tables::WAIVERS, self::AUDIT_FK, [$auditId], [], ['id'])[$auditId] ?? [];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private static function waivers(array $rows): array
    {
        $waivers = [];
        foreach ($rows as $row) {
            $waivers[IndependenceRules::businessKey((int) $row['users_id'], (int) $row[self::PROCESS_FK])] = [
                'id'            => (int) $row['id'],
                'justification' => (string) $row['justification'],
                'author'        => (string) getUserName((int) $row['users_id_author']),
                'date'          => Html::convDateTime($row['date_creation']),
            ];
        }

        return $waivers;
    }

    /** Enregistre la justification d'un conflit vérifié par AuditProgramme::justify(). */
    public static function addWaiver(int $auditId, int $userId, int $processId, string $justification): void
    {
        global $DB;

        $DB->insert(Tables::WAIVERS, [
            self::AUDIT_FK    => $auditId,
            'users_id'        => $userId,
            self::PROCESS_FK  => $processId,
            'justification'   => $justification,
            'users_id_author' => (int) Session::getLoginUserID(),
            'date_creation'   => date('Y-m-d H:i:s'),
        ]);
    }

    public static function purgeAudit(int $auditId): void
    {
        self::purge([self::AUDIT_FK => $auditId]);
    }

    public static function purgeProcess(int $processId): void
    {
        self::purge([self::PROCESS_FK => $processId]);
    }

    /**
     * @param array<string, int> $where
     */
    private static function purge(array $where): void
    {
        global $DB;

        foreach ([Tables::LINKS, Tables::WAIVERS] as $table) {
            $DB->delete($table, $where);
        }
    }
}
