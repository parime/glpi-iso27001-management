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

namespace GlpiPlugin\Grcmanager\Services\Continuity;

/**
 * Issue #1329 : règles des données métier (fichier clients, paie, plans de production...), sans
 * GLPI pour être testées seules.
 *
 * - usage d'une donnée par un processus métier : création, modification ou lecture ;
 * - rôle d'un élément GLPI pour une donnée : il la stocke ou il la traite ;
 * - cohérence des RPO : la donnée doit perdre au plus ce que tolèrent les processus qui la créent
 *   ou la modifient, et l'élément qui la stocke doit la restaurer au moins aussi récemment.
 */
final class BusinessDataRules
{
    public const USAGE_CREATE = 'create';
    public const USAGE_UPDATE = 'update';
    public const USAGE_READ = 'read';

    /** Du plus fort au plus faible : l'ordre d'affichage. */
    public const USAGES = [self::USAGE_CREATE, self::USAGE_UPDATE, self::USAGE_READ];

    public const ROLE_STORAGE = 'storage';
    public const ROLE_PROCESSING = 'processing';

    public const ROLES = [self::ROLE_STORAGE, self::ROLE_PROCESSING];

    /** Écart : le RPO de la donnée est moins exigeant que celui d'un processus qui l'écrit. */
    public const ISSUE_RPO_LOOSER_THAN_PROCESS = 'data_rpo_looser_than_process';

    /** Écart : l'élément qui stocke la donnée ne tient pas son RPO (ou n'en a pas). */
    public const ISSUE_STORAGE_RPO = 'storage_rpo';

    public static function normalizeUsage(mixed $value): string
    {
        $value = is_string($value) ? $value : '';

        return in_array($value, self::USAGES, true) ? $value : self::USAGE_READ;
    }

    public static function normalizeRole(mixed $value): string
    {
        $value = is_string($value) ? $value : '';

        return in_array($value, self::ROLES, true) ? $value : self::ROLE_STORAGE;
    }

    /** Un processus qui crée ou modifie la donnée impose son RPO ; une simple lecture, non. */
    public static function writes(string $usage): bool
    {
        return in_array($usage, [self::USAGE_CREATE, self::USAGE_UPDATE], true);
    }

    /**
     * RPO exigé de la donnée par les processus qui l'écrivent : le plus court de leurs RPO définis.
     *
     * @param array<int|string, array{usage: string, rpo: int}> $processes clé => usage et RPO (heures)
     * @return array{rpo: int, from: int|string|null} 0 et null si aucun processus n'en impose
     */
    public static function requiredRpo(array $processes): array
    {
        $required = ['rpo' => 0, 'from' => null];
        foreach ($processes as $key => $process) {
            $rpo = (int) $process['rpo'];
            if ($rpo <= 0 || !self::writes((string) $process['usage'])) {
                continue;
            }
            if ($required['rpo'] === 0 || $rpo < $required['rpo']) {
                $required = ['rpo' => $rpo, 'from' => $key];
            }
        }

        return $required;
    }

    /**
     * RPO à tenir par la donnée : le sien s'il est défini et assez exigeant, sinon celui des
     * processus qui l'écrivent.
     */
    public static function effectiveRpo(int $dataRpo, int $requiredRpo): int
    {
        if ($dataRpo <= 0) {
            return max(0, $requiredRpo);
        }

        return $requiredRpo > 0 ? min($dataRpo, $requiredRpo) : $dataRpo;
    }

    /** Le RPO de la donnée tolère-t-il plus de perte qu'un processus qui l'écrit ? */
    public static function dataRpoTooLoose(int $dataRpo, int $requiredRpo): bool
    {
        return $dataRpo > 0 && $requiredRpo > 0 && $dataRpo > $requiredRpo;
    }

    /**
     * L'élément qui stocke la donnée la restaure-t-il assez récemment ? Un élément sans RPO alors
     * que la donnée en exige un est signalé : rien ne garantit la sauvegarde.
     */
    public static function storageLate(string $role, int $itemRpo, int $effectiveRpo): bool
    {
        if ($role !== self::ROLE_STORAGE || $effectiveRpo <= 0) {
            return false;
        }

        return $itemRpo <= 0 || $itemRpo > $effectiveRpo;
    }
}
