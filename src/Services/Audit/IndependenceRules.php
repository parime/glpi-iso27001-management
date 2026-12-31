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

namespace GlpiPlugin\Grcmanager\Services\Audit;

/**
 * Issue #2005 : indépendance des auditeurs (ISO 19011), règles pures (sans GLPI) qui complètent
 * ProgrammeRules::conflicts() : responsables des processus métier, et auditeur interrogé sur sa
 * propre grille.
 */
final class IndependenceRules
{
    public const KIND_ACTIVITY = 'activity';
    public const KIND_BUSINESS = 'business';

    public const ROLE_OWNER = 'owner';
    public const ROLE_DEPARTMENT = 'department';

    /**
     * Auditeurs responsables d'un processus métier audité, ou membres du service qui en a la charge.
     *
     * @param list<int> $auditors
     * @param array<int, list<int>> $groupsOfUser
     * @param array<int, array{users_id: int, groups_id: int}> $owners processus => responsable et service
     * @return list<array{kind: string, users_id: int, process_id: int, role: string, groups_id: int}>
     */
    public static function ownerConflicts(array $auditors, array $groupsOfUser, array $owners): array
    {
        $conflicts = [];
        foreach (array_unique(array_filter($auditors, static fn (int $id): bool => $id > 0)) as $userId) {
            foreach ($owners as $processId => $owner) {
                $direct = $owner['users_id'] === $userId;
                $viaGroup = $owner['groups_id'] > 0
                    && in_array($owner['groups_id'], $groupsOfUser[$userId] ?? [], true);
                if ($direct || $viaGroup) {
                    $conflicts[] = [
                        'kind'       => self::KIND_BUSINESS,
                        'users_id'   => $userId,
                        'process_id' => $processId,
                        'role'       => $direct ? self::ROLE_OWNER : self::ROLE_DEPARTMENT,
                        'groups_id'  => $direct ? 0 : $owner['groups_id'],
                    ];
                }
            }
        }

        return $conflicts;
    }

    /** Clé distincte de ProgrammeRules::conflictKey() : les deux registres ont leurs propres numéros. */
    public static function businessKey(int $userId, int $processId): string
    {
        return self::KIND_BUSINESS . ':' . $userId . ':' . $processId;
    }

    /**
     * Lignes de la grille dont la personne interrogée est aussi un auditeur de l'audit.
     *
     * @param list<int> $auditors
     * @param array<int, int> $auditees ligne => personne interrogée
     * @return array<int, int> ligne => personne
     */
    public static function selfInterviews(array $auditors, array $auditees): array
    {
        return array_filter(
            $auditees,
            static fn (int $userId): bool => $userId > 0 && in_array($userId, $auditors, true)
        );
    }
}
