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

namespace GlpiPlugin\Grcmanager\Services\Quality;

/**
 * Issue #1690 : règles du registre « Conception et développement » (ISO 9001, 8.3), sans GLPI ni base.
 *
 * Un dossier suit les étapes de la clause : planification (8.3.2), éléments d'entrée (8.3.3), maîtrise
 * par des revues, vérifications et validations (8.3.4), éléments de sortie (8.3.5) et modifications
 * (8.3.6). Les revues, vérifications, validations et modifications sont des enregistrements datés du
 * dossier (kind). Rien ne change automatiquement : le statut est choisi par l'utilisateur, ces règles
 * refusent seulement un statut « terminé » tant qu'une étape manque.
 */
final class DesignProjectRules
{
    public const STATUS_PLANNING = 'planning';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PLANNING, self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED, self::STATUS_CANCELLED,
    ];

    public const KIND_REVIEW = 'review';
    public const KIND_VERIFICATION = 'verification';
    public const KIND_VALIDATION = 'validation';
    public const KIND_CHANGE = 'change';

    public const KINDS = [self::KIND_REVIEW, self::KIND_VERIFICATION, self::KIND_VALIDATION, self::KIND_CHANGE];

    public const RESULT_CONFORM = 'conform';
    public const RESULT_ACTIONS = 'actions';
    public const RESULT_NOT_CONFORM = 'not_conform';

    public const RESULTS = [self::RESULT_CONFORM, self::RESULT_ACTIONS, self::RESULT_NOT_CONFORM];

    /** Étapes de la clause 8.3, dans l'ordre de la fiche. */
    public const STEP_PLANNING = 'planning';
    public const STEP_INPUTS = 'inputs';
    public const STEP_REVIEW = 'review';
    public const STEP_VERIFICATION = 'verification';
    public const STEP_VALIDATION = 'validation';
    public const STEP_OUTPUTS = 'outputs';

    public const STEPS = [
        self::STEP_PLANNING, self::STEP_INPUTS, self::STEP_REVIEW, self::STEP_VERIFICATION,
        self::STEP_VALIDATION, self::STEP_OUTPUTS,
    ];

    /** Numéro de clause de chaque étape (références seulement, jamais le texte de la norme). */
    public const CLAUSES = [
        self::STEP_PLANNING     => '8.3.2',
        self::STEP_INPUTS       => '8.3.3',
        self::STEP_REVIEW       => '8.3.4',
        self::STEP_VERIFICATION => '8.3.4',
        self::STEP_VALIDATION   => '8.3.4',
        self::STEP_OUTPUTS      => '8.3.5',
        self::KIND_CHANGE       => '8.3.6',
    ];

    /** Erreurs d'un enregistrement (revue, vérification, validation, modification). */
    public const RECORD_MISSING_DATE = 'record_date';
    public const RECORD_DATE_FUTURE = 'record_date_future';
    public const RECORD_MISSING_SUMMARY = 'summary';
    public const RECORD_MISSING_ACTIONS = 'actions';
    public const RECORD_MISSING_AUTHORISER = 'users_id_decision';

    public static function status(mixed $value): string
    {
        return in_array($value, self::STATUSES, true) ? (string) $value : self::STATUS_PLANNING;
    }

    public static function kind(mixed $value): string
    {
        return in_array($value, self::KINDS, true) ? (string) $value : '';
    }

    public static function result(mixed $value): string
    {
        return in_array($value, self::RESULTS, true) ? (string) $value : '';
    }

    public static function date(mixed $value): ?string
    {
        return CalibrationRules::date($value);
    }

    /**
     * Dates du dossier : l'échéance ne précède pas le début. Code d'erreur, vide si tout va.
     */
    public static function dateError(?string $start, ?string $target): string
    {
        $start = self::date($start);
        $target = self::date($target);

        return $start !== null && $target !== null && strcmp($target, $start) < 0 ? 'target_before_start' : '';
    }

    /**
     * Étapes faites, d'après les champs du dossier et ses enregistrements : planification et éléments
     * d'entrée et de sortie renseignés, au moins une revue, une vérification et une validation
     * enregistrées, la validation avec un résultat conforme.
     *
     * @param array<string, mixed> $fields
     * @param list<array<string, mixed>> $records
     * @return array<string, bool>
     */
    public static function steps(array $fields, array $records): array
    {
        $kinds = [];
        $validated = false;
        foreach ($records as $record) {
            $kind = self::kind($record['kind'] ?? '');
            $kinds[$kind] = true;
            if ($kind === self::KIND_VALIDATION && self::result($record['result'] ?? '') === self::RESULT_CONFORM) {
                $validated = true;
            }
        }
        $filled = static fn (string $field): bool => trim((string) ($fields[$field] ?? '')) !== '';

        return [
            self::STEP_PLANNING     => $filled('planned_stages'),
            self::STEP_INPUTS       => $filled('inputs'),
            self::STEP_REVIEW       => isset($kinds[self::KIND_REVIEW]),
            self::STEP_VERIFICATION => isset($kinds[self::KIND_VERIFICATION]),
            self::STEP_VALIDATION   => $validated,
            self::STEP_OUTPUTS      => $filled('outputs'),
        ];
    }

    /**
     * Étapes qui manquent pour passer au statut $status (seul « terminé » en exige).
     *
     * @param array<string, mixed> $fields
     * @param list<array<string, mixed>> $records
     * @return list<string>
     */
    public static function missing(string $status, array $fields, array $records): array
    {
        if (self::status($status) !== self::STATUS_COMPLETED) {
            return [];
        }

        return array_keys(array_filter(self::steps($fields, $records), static fn (bool $done): bool => !$done));
    }

    /** Pourcentage d'étapes faites (0 à 100). */
    public static function progress(array $steps): int
    {
        if ($steps === []) {
            return 0;
        }

        return (int) round(100 * count(array_filter($steps)) / count($steps));
    }

    /**
     * Erreurs d'un enregistrement : date (pas dans le futur), compte rendu, actions décidées quand le
     * résultat n'est pas conforme, personne qui autorise une modification.
     *
     * @param array<string, mixed> $record
     * @return list<string>
     */
    public static function recordErrors(array $record, string $today): array
    {
        $errors = [];
        $date = self::date($record['record_date'] ?? null);
        if ($date === null) {
            $errors[] = self::RECORD_MISSING_DATE;
        } elseif (strcmp($date, $today) > 0) {
            $errors[] = self::RECORD_DATE_FUTURE;
        }
        if (trim((string) ($record['summary'] ?? '')) === '') {
            $errors[] = self::RECORD_MISSING_SUMMARY;
        }
        $kind = self::kind($record['kind'] ?? '');
        $result = self::result($record['result'] ?? '');
        if (
            $kind !== self::KIND_CHANGE && $result !== '' && $result !== self::RESULT_CONFORM
            && trim((string) ($record['actions'] ?? '')) === ''
        ) {
            $errors[] = self::RECORD_MISSING_ACTIONS;
        }
        if ($kind === self::KIND_CHANGE && (int) ($record['users_id_decision'] ?? 0) <= 0) {
            $errors[] = self::RECORD_MISSING_AUTHORISER;
        }

        return $errors;
    }

    /** Un dossier encore ouvert (ni terminé ni abandonné) ? */
    public static function isOpen(string $status): bool
    {
        return !in_array(self::status($status), [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true);
    }

    /** @return array{color: string, icon: string} */
    public static function statusStyle(string $status): array
    {
        return match (self::status($status)) {
            self::STATUS_PLANNING    => ['color' => 'azure', 'icon' => 'ti-calendar-event'],
            self::STATUS_IN_PROGRESS => ['color' => 'blue', 'icon' => 'ti-progress'],
            self::STATUS_COMPLETED   => ['color' => 'green', 'icon' => 'ti-circle-check'],
            default                  => ['color' => 'secondary', 'icon' => 'ti-ban'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function kindStyle(string $kind): array
    {
        return match (self::kind($kind)) {
            self::KIND_REVIEW       => ['color' => 'azure', 'icon' => 'ti-messages'],
            self::KIND_VERIFICATION => ['color' => 'cyan', 'icon' => 'ti-list-check'],
            self::KIND_VALIDATION   => ['color' => 'green', 'icon' => 'ti-rosette-discount-check'],
            default                 => ['color' => 'purple', 'icon' => 'ti-git-branch'],
        };
    }

    /** @return array{color: string, icon: string} */
    public static function resultStyle(string $result): array
    {
        return match (self::result($result)) {
            self::RESULT_CONFORM     => ['color' => 'green', 'icon' => 'ti-circle-check'],
            self::RESULT_ACTIONS     => ['color' => 'orange', 'icon' => 'ti-alert-triangle'],
            self::RESULT_NOT_CONFORM => ['color' => 'red', 'icon' => 'ti-circle-x'],
            default                  => ['color' => 'secondary', 'icon' => 'ti-minus'],
        };
    }
}
