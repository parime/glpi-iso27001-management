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

namespace GlpiPlugin\Grcmanager\Services\Control;

use GlpiPlugin\Grcmanager\Services\Risk\KriRules;

/**
 * Issue #1440 : règles des tests automatiques d'une mesure, sans dépendance à GLPI (testées
 * unitairement).
 *
 * Un test automatique lit la dernière valeur d'un indicateur (KRI : recherche enregistrée de GLPI,
 * donnée d'un connecteur ou saisie) et la compare à une condition d'échec : indicateur au rouge,
 * indicateur à l'orange ou au rouge, ou seuil propre au test (dans le sens de l'indicateur, atteint
 * dès l'égalité, comme les seuils des KRI).
 *
 * Escalade : au premier échec, le responsable du plan de test est prévenu ; si l'échec dure depuis
 * N jours (réglage, 0 : jamais), le groupe RSSI l'est aussi. Une réussite remet le compteur à zéro ;
 * un relevé impossible ne change rien.
 */
final class ControlAutoTestRules
{
    public const FAIL_RED = 'red';
    public const FAIL_ORANGE = 'orange';
    public const FAIL_THRESHOLD = 'threshold';
    public const FAIL_LEVELS = [self::FAIL_RED, self::FAIL_ORANGE, self::FAIL_THRESHOLD];

    public const PASSED = 'passed';
    public const FAILED = 'failed';
    public const NOT_MEASURED = 'not_measured';
    public const RESULTS = [self::PASSED, self::FAILED, self::NOT_MEASURED];

    /** Personne prévenue : aucune, responsable du plan de test, puis groupe RSSI (escalade). */
    public const NOTIFIED_NONE = 0;
    public const NOTIFIED_OWNER = 1;
    public const NOTIFIED_ESCALATED = 2;

    /** Escalade par défaut après 7 jours d'échec ; 0 la désactive, 365 au plus. */
    public const DEFAULT_ESCALATION_DAYS = 7;
    public const MAX_ESCALATION_DAYS = 365;

    /** Historique affiché sur la fiche de la mesure (les plus récents). */
    public const HISTORY_LIMIT = 60;

    public static function normalizeFailLevel(mixed $value): string
    {
        $value = (string) $value;

        return in_array($value, self::FAIL_LEVELS, true) ? $value : self::FAIL_RED;
    }

    public static function isResult(mixed $value): bool
    {
        return in_array($value, self::RESULTS, true);
    }

    public static function normalizeEscalationDays(mixed $value): int
    {
        if (!is_numeric($value)) {
            return self::DEFAULT_ESCALATION_DAYS;
        }

        return max(0, min(self::MAX_ESCALATION_DAYS, (int) $value));
    }

    /**
     * Seuil saisi (virgule ou point décimal, espaces admis), null s'il est vide ou illisible.
     */
    public static function normalizeThreshold(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = str_replace([' ', ','], ['', '.'], (string) $value);

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Résultat d'un relevé.
     *
     * @param ?float $value     dernière valeur de l'indicateur, null s'il n'en a pas
     * @param string $kriStatus statut de l'indicateur pour cette valeur (KriRules::GREEN...)
     * @param string $direction sens de l'indicateur (KriRules::HIGHER_IS_WORSE...)
     */
    public static function result(
        ?float $value,
        string $kriStatus,
        string $failLevel,
        ?float $threshold,
        string $direction
    ): string {
        if ($value === null) {
            return self::NOT_MEASURED;
        }

        switch (self::normalizeFailLevel($failLevel)) {
            case self::FAIL_THRESHOLD:
                if ($threshold === null) {
                    return self::NOT_MEASURED;
                }
                $reached = $direction === KriRules::LOWER_IS_WORSE ? $value <= $threshold : $value >= $threshold;

                return $reached ? self::FAILED : self::PASSED;

            case self::FAIL_ORANGE:
                if ($kriStatus === KriRules::NONE) {
                    return self::NOT_MEASURED;
                }

                return in_array($kriStatus, [KriRules::ORANGE, KriRules::RED], true) ? self::FAILED : self::PASSED;

            default:
                if ($kriStatus === KriRules::NONE) {
                    return self::NOT_MEASURED;
                }

                return $kriStatus === KriRules::RED ? self::FAILED : self::PASSED;
        }
    }

    /**
     * Date du début de l'échec en cours : conservée tant que l'échec dure, effacée par une réussite,
     * inchangée par un relevé impossible.
     */
    public static function failingSince(?string $previous, string $result, string $date): ?string
    {
        $previous = $previous === '' ? null : $previous;

        return match ($result) {
            self::FAILED => $previous ?? $date,
            self::PASSED => null,
            default      => $previous,
        };
    }

    /**
     * Nombre de jours d'échec à une date (0 sans échec en cours).
     */
    public static function failingDays(?string $failingSince, string $today): int
    {
        if ($failingSince === null || $failingSince === '') {
            return 0;
        }
        $since = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($failingSince, 0, 10));
        $now = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($today, 0, 10));
        if ($since === false || $now === false || $now < $since) {
            return 0;
        }

        return (int) $since->diff($now)->days;
    }

    /**
     * Prochaine étape de la notification d'un test, après un relevé.
     *
     * - Réussite : rien à envoyer, l'état revient à « personne prévenue ».
     * - Échec pas encore signalé : le responsable du plan de test est prévenu.
     * - Échec qui dure depuis au moins N jours (N > 0), pas encore escaladé : le groupe RSSI l'est.
     * - Relevé impossible : rien ne change.
     *
     * @return array{event: ?string, notified: int} event : 'failed', 'escalated' ou null
     */
    public static function notificationStep(
        string $result,
        int $notified,
        ?string $failingSince,
        int $escalationDays,
        string $today
    ): array {
        if ($result === self::PASSED) {
            return ['event' => null, 'notified' => self::NOTIFIED_NONE];
        }
        if ($result !== self::FAILED) {
            return ['event' => null, 'notified' => $notified];
        }
        if (
            $escalationDays > 0
            && $notified < self::NOTIFIED_ESCALATED
            && self::failingDays($failingSince, $today) >= $escalationDays
        ) {
            return ['event' => 'escalated', 'notified' => self::NOTIFIED_ESCALATED];
        }
        if ($notified < self::NOTIFIED_OWNER) {
            return ['event' => 'failed', 'notified' => self::NOTIFIED_OWNER];
        }

        return ['event' => null, 'notified' => $notified];
    }

    /**
     * Synthèse d'un historique (du plus récent au plus ancien) : relevés réussis, en échec, non
     * mesurés, et taux de réussite sur les relevés mesurés (null sans relevé mesuré).
     *
     * @param list<array{result: string}> $history
     * @return array{passed: int, failed: int, not_measured: int, rate: ?int}
     */
    public static function summarize(array $history): array
    {
        $counts = [self::PASSED => 0, self::FAILED => 0, self::NOT_MEASURED => 0];
        foreach ($history as $row) {
            $result = (string) ($row['result'] ?? '');
            if (isset($counts[$result])) {
                $counts[$result]++;
            }
        }
        $measured = $counts[self::PASSED] + $counts[self::FAILED];

        return [
            'passed'       => $counts[self::PASSED],
            'failed'       => $counts[self::FAILED],
            'not_measured' => $counts[self::NOT_MEASURED],
            'rate'         => $measured === 0 ? null : (int) round(100 * $counts[self::PASSED] / $measured),
        ];
    }
}
