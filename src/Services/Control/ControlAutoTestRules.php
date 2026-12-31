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
 * N jours (réglage, 0 : jamais), le groupe RSSI l'est aussi. Une réussite remet le compteur à zéro et,
 * après un échec signalé, annonce le retour au vert (issue #2012) ; un relevé impossible ne change rien.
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

    /** Issue #2012 : période d'un historique archivé ou résumé pour un test d'efficacité, en mois. */
    public const EVIDENCE_MONTHS = 12;

    /** Au-delà, un résultat est trop ancien pour décrire l'état actuel de la mesure, en jours. */
    public const FRESH_DAYS = 31;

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
     * - Réussite : l'état revient à « personne prévenue » ; retour au vert annoncé si l'échec l'avait été.
     * - Échec pas encore signalé : le responsable du plan de test est prévenu.
     * - Échec qui dure depuis au moins N jours (N > 0), pas encore escaladé : le groupe RSSI l'est.
     * - Relevé impossible : rien ne change.
     *
     * @return array{event: ?string, notified: int} event : 'failed', 'escalated', 'recovered' ou null
     */
    public static function notificationStep(
        string $result,
        int $notified,
        ?string $failingSince,
        int $escalationDays,
        string $today
    ): array {
        if ($result === self::PASSED) {
            return [
                'event'    => $notified >= self::NOTIFIED_OWNER ? 'recovered' : null,
                'notified' => self::NOTIFIED_NONE,
            ];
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
     * Issue #2012 : résultat de test d'efficacité proposé d'après un historique, à confirmer par une
     * personne : inefficace si le dernier relevé mesuré est en échec, partiellement efficace si la
     * période compte un échec, efficace sinon ; null sans relevé mesuré.
     *
     * @param list<array<string, mixed>> $history du plus récent au plus ancien
     */
    public static function proposedTestResult(array $history): ?string
    {
        $results = array_values(array_filter(
            array_map(static fn (array $row): string => (string) ($row['result'] ?? ''), $history),
            static fn (string $result): bool => in_array($result, [self::PASSED, self::FAILED], true)
        ));
        if ($results === []) {
            return null;
        }
        if ($results[0] === self::FAILED) {
            return ControlTestRules::RESULT_INEFFECTIVE;
        }

        return in_array(self::FAILED, $results, true)
            ? ControlTestRules::RESULT_PARTIAL
            : ControlTestRules::RESULT_EFFECTIVE;
    }

    /**
     * Issue #2012 : part des tests actifs d'une mesure réussis à leur dernier relevé, de 0 à 1 ; null si
     * aucun n'a de résultat récent. Un test en pause, non mesuré ou relevé il y a trop longtemps est ignoré.
     *
     * @param list<array<string, mixed>> $tests lignes des tests (is_active, last_result, last_check_date)
     * @return array{passed: int, total: int, share: float}|null
     */
    public static function passingShare(array $tests, string $today): ?array
    {
        $limit = date('Y-m-d', (int) strtotime($today . ' -' . self::FRESH_DAYS . ' days'));
        $total = 0;
        $passed = 0;
        foreach ($tests as $test) {
            $result = (string) ($test['last_result'] ?? '');
            if (
                (int) ($test['is_active'] ?? 0) !== 1
                || !in_array($result, [self::PASSED, self::FAILED], true)
                || substr((string) ($test['last_check_date'] ?? ''), 0, 10) < $limit
            ) {
                continue;
            }
            $total++;
            $passed += $result === self::PASSED ? 1 : 0;
        }

        return $total === 0 ? null : ['passed' => $passed, 'total' => $total, 'share' => $passed / $total];
    }

    /**
     * Synthèse d'un historique (du plus récent au plus ancien) : relevés réussis, en échec, non
     * mesurés, et taux de réussite sur les relevés mesurés (null sans relevé mesuré).
     *
     * @param list<array<string, mixed>> $history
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
