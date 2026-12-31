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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Install\AuditBusinessProcessTables;

/**
 * Issue 2042 : ce que le programme d'audit relit pour chaque audit (équipe, processus visés, grille,
 * mesures, remise du rapport), lu ensemble pour tous les audits du cycle. Mêmes lignes et même ordre que
 * les lectures audit par audit ; un audit qui n'est pas du lot est inconnu de cette classe.
 */
final class AuditBatch
{
    private const AUDIT_FK = 'plugin_grcmanager_audits_id';

    /** @var array<int, list<array<string, mixed>>> */
    private array $members;

    /** @var array<int, list<array<string, mixed>>> */
    private array $processes;

    /** @var array<int, list<array<string, mixed>>> */
    private array $businessProcesses;

    /** @var array<int, list<array<string, mixed>>> */
    private array $lines;

    /** @var array<int, list<array<string, mixed>>> */
    private array $deliveries;

    /** @var array<int, list<string>> */
    private array $controlCodes = [];

    /** @var array<int, list<int>> */
    private array $groups = [];

    /** @var array<int, array<string, mixed>> */
    private array $competences;

    /** @var list<array<string, mixed>>|null activités de la session, lues seulement si une grille le demande */
    private ?array $activities = null;

    /** @var array<int, list<array{id: int, itemtype: string, items_id: int, role: string}>>|null */
    private ?array $assignments = null;

    /** @var array<int, list<array<string, mixed>>>|null */
    private ?array $businessWaivers = null;

    private LinkedItems $linked;

    /**
     * @param array<int, array<string, mixed>> $audits lignes des audits, par id
     */
    public function __construct(array $audits)
    {
        $ids = array_keys($audits);
        $this->members = LinkedItems::rowsBy(AuditTeam::TABLE, self::AUDIT_FK, $ids, [], ['role', 'id']);
        $this->processes = LinkedItems::rowsBy(AuditProgramme::PROCESSES_TABLE, self::AUDIT_FK, $ids, [], ['id']);
        $this->businessProcesses = LinkedItems::rowsBy(
            AuditBusinessProcessTables::LINKS,
            self::AUDIT_FK,
            $ids,
            [],
            ['id']
        );
        $this->lines = LinkedItems::rowsBy(AuditChecklist::TABLE, self::AUDIT_FK, $ids, [], ['rank', 'id']);
        $this->deliveries = LinkedItems::rowsBy(AuditProgramme::DELIVERIES_TABLE, self::AUDIT_FK, $ids);
        $links = LinkedItems::rowsBy(Audit::LINK_TABLE, self::AUDIT_FK, $ids);
        $controls = LinkedItems::rowsBy(
            Control::getTable(),
            'id',
            array_column(array_merge(...$links), 'plugin_grcmanager_controls_id')
        );
        foreach ($links as $auditId => $rows) {
            foreach ($rows as $row) {
                $control = $controls[(int) $row['plugin_grcmanager_controls_id']][0] ?? null;
                if ($control !== null) {
                    $this->controlCodes[$auditId][] = (string) $control['code'];
                }
            }
        }
        $users = [];
        foreach ($audits as $id => $audit) {
            foreach ([(int) $audit['users_id'], ...array_column($this->members[$id] ?? [], 'users_id')] as $userId) {
                if ((int) $userId > 0) {
                    $users[(int) $userId] = (int) $userId;
                }
            }
        }
        $users = array_values($users);
        foreach (LinkedItems::rowsBy('glpi_groups_users', 'users_id', $users) as $userId => $rows) {
            $this->groups[$userId] = array_map('intval', array_column($rows, 'groups_id'));
        }
        $this->competences = AuditProgramme::competences($users);
        $this->linked = (new LinkedItems())->load(\User::class, $users)->load(
            BusinessProcess::class,
            array_column(array_merge(...$this->businessProcesses), AuditBusinessProcess::PROCESS_FK)
        );
    }

    /** @return list<array{id: int, users_id: int, role: string}> */
    public function members(int $auditId): array
    {
        return array_map(static fn (array $row): array => [
            'id'       => (int) $row['id'],
            'users_id' => (int) $row['users_id'],
            'role'     => (string) $row['role'],
        ], $this->members[$auditId] ?? []);
    }

    /** @return list<int> */
    public function processIds(int $auditId): array
    {
        return array_map('intval', array_column($this->processes[$auditId] ?? [], AuditProgramme::ACTIVITY_FK));
    }

    /** @return list<int> */
    public function businessProcessIds(int $auditId): array
    {
        return array_map(
            'intval',
            array_column($this->businessProcesses[$auditId] ?? [], AuditBusinessProcess::PROCESS_FK)
        );
    }

    /** @return list<array<string, mixed>> */
    public function lines(int $auditId): array
    {
        return $this->lines[$auditId] ?? [];
    }

    /** @return list<string> codes des mesures liées à la fiche de l'audit */
    public function controlCodes(int $auditId): array
    {
        return $this->controlCodes[$auditId] ?? [];
    }

    /** @return array<string, mixed>|null */
    public function delivery(int $auditId): ?array
    {
        return $this->deliveries[$auditId][0] ?? null;
    }

    /**
     * @param list<int> $userIds
     * @return array<int, list<int>>
     */
    public function groupsOf(array $userIds): array
    {
        return array_intersect_key($this->groups, array_flip($userIds));
    }

    /**
     * @param list<int> $userIds
     * @return array<int, array<string, mixed>>
     */
    public function competences(array $userIds): array
    {
        $competences = [];
        foreach ($userIds as $userId) {
            $competences[$userId] = $this->competences[$userId];
        }

        return $competences;
    }

    /** @return list<array<string, mixed>> ResponsibilityActivity::visibleActivities() */
    public function activities(): array
    {
        return $this->activities ??= ResponsibilityActivity::visibleActivities();
    }

    /**
     * ResponsibilityActivity::assignmentsFor() : affectations des processus des audits du lot.
     *
     * @param list<int> $activityIds
     * @return array<int, list<array{id: int, itemtype: string, items_id: int, role: string}>>
     */
    public function assignments(array $activityIds): array
    {
        if ($this->assignments === null) {
            $ids = array_map('intval', array_column($this->activities(), 'id'));
            foreach ($this->processes as $rows) {
                $ids = array_merge($ids, array_map('intval', array_column($rows, AuditProgramme::ACTIVITY_FK)));
            }
            $this->assignments = ResponsibilityActivity::assignmentsFor(array_values(array_unique($ids)));
        }

        return array_intersect_key($this->assignments, array_flip($activityIds));
    }

    /** Comptes et processus métier des audits du lot. */
    public function linked(): LinkedItems
    {
        return $this->linked;
    }

    /** @return list<array<string, mixed>> justifications des conflits avec les processus métier */
    public function businessWaivers(int $auditId): array
    {
        $this->businessWaivers ??= LinkedItems::rowsBy(
            AuditBusinessProcessTables::WAIVERS,
            self::AUDIT_FK,
            array_keys($this->businessProcesses),
            [],
            ['id']
        );

        return $this->businessWaivers[$auditId] ?? [];
    }

    public function userName(int $userId): string
    {
        return $this->linked->userName($userId);
    }
}
