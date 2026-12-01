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

namespace GlpiPlugin\Grcmanager\Services\Risk;

/**
 * Issue #1183 : règles de la base des événements de perte (pertes, quasi-accidents, gains), sans
 * dépendance à GLPI pour rester testables unitairement.
 *
 * L'historique des trois dernières années suggère la cotation d'un risque :
 * - probabilité : fréquence annuelle des pertes et des quasi-accidents (nombre / 3), comparée aux
 *   bornes de fréquence de chaque niveau de probabilité ;
 * - impact : plus grande perte réelle, comparée aux bornes financières de chaque niveau d'impact
 *   (critères d'impact économique réglés dans la configuration).
 * Un niveau a une borne haute ; le dernier niveau de l'échelle n'en a pas (tout ce qui dépasse).
 * Les gains sont comptés à part : ils ne rendent jamais un risque plus probable ni plus grave.
 * Perte annuelle attendue (ALE) : fréquence annuelle observée des pertes réelles (nombre / 3) multipliée
 * par la perte moyenne par événement ; null sans perte réelle sur la période.
 * Un risque est sous-estimé quand le niveau suggéré dépasse son niveau actuel (résiduel s'il est
 * évalué, initial sinon) sur l'un des deux axes. Rien n'est modifié automatiquement.
 */
final class LossEventRules
{
    public const TYPE_LOSS = 'loss';
    public const TYPE_NEAR_MISS = 'near_miss';
    public const TYPE_GAIN = 'gain';

    /** @var list<string> */
    public const TYPES = [self::TYPE_LOSS, self::TYPE_NEAR_MISS, self::TYPE_GAIN];

    /** Fenêtre d'observation, en années. */
    public const WINDOW_YEARS = 3;

    /** Montant maximal accepté (colonne decimal(14,2)). */
    public const AMOUNT_MAX = 999999999999.99;

    /**
     * Bornes hautes de fréquence annuelle proposées par défaut, selon le nombre de niveaux de
     * probabilité (le dernier niveau n'a pas de borne). 0,34 par an : une fois en trois ans.
     *
     * @var array<int, list<float>>
     */
    public const DEFAULT_FREQUENCY_BOUNDS = [
        3 => [0.34, 2.0],
        4 => [0.34, 1.0, 4.0],
        5 => [0.34, 1.0, 4.0, 12.0],
    ];

    public static function normalizeType(mixed $type): string
    {
        return is_string($type) && in_array($type, self::TYPES, true) ? $type : self::TYPE_LOSS;
    }

    /**
     * Montant positif, arrondi au centime (virgule ou point décimal acceptés, espaces ignorés).
     */
    public static function normalizeAmount(mixed $amount): float
    {
        if (is_string($amount)) {
            $amount = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($amount));
        }
        if (!is_numeric($amount)) {
            return 0.0;
        }
        $value = round((float) $amount, 2);

        return max(0.0, min(self::AMOUNT_MAX, $value));
    }

    /**
     * Date AAAA-MM-JJ valide, sinon ''.
     */
    public static function normalizeDate(mixed $date): string
    {
        if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m)) {
            return '';
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%s-%s-%s', $m[1], $m[2], $m[3]) : '';
    }

    /**
     * Premier jour de la fenêtre d'observation (inclus) : même jour, trois ans plus tôt.
     */
    public static function windowStart(string $today): string
    {
        $time = strtotime($today . ' -' . self::WINDOW_YEARS . ' years');

        return date('Y-m-d', $time === false ? time() : $time);
    }

    public static function inWindow(string $date, string $today): bool
    {
        $date = self::normalizeDate($date);

        return $date !== '' && $date >= self::windowStart($today) && $date <= $today;
    }

    /**
     * Bornes lues de la configuration, ramenées aux clés de l'échelle (sauf la dernière) : nombres
     * positifs, sinon null (borne non renseignée).
     *
     * @param list<string>        $keys   clés de l'échelle, de la plus faible à la plus forte
     * @param array<mixed, mixed> $stored clé => borne haute
     *
     * @return array<string, float|null>
     */
    public static function sanitizeBounds(array $keys, array $stored): array
    {
        $bounds = [];
        foreach (array_slice($keys, 0, -1) as $key) {
            $value = $stored[$key] ?? null;
            if (is_string($value)) {
                $value = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($value));
            }
            $bounds[$key] = is_numeric($value) && (float) $value >= 0 ? round((float) $value, 2) : null;
        }

        return $bounds;
    }

    /**
     * Bornes de fréquence par défaut pour les clés d'une échelle de probabilité.
     *
     * @param list<string> $keys
     *
     * @return array<string, float>
     */
    public static function defaultFrequencyBounds(array $keys): array
    {
        $values = self::DEFAULT_FREQUENCY_BOUNDS[count($keys)] ?? [];
        $bounds = [];
        foreach (array_slice($keys, 0, -1) as $i => $key) {
            if (isset($values[$i])) {
                $bounds[$key] = $values[$i];
            }
        }

        return $bounds;
    }

    /**
     * Bornes complètes (une par niveau sauf le dernier) et croissantes ?
     *
     * @param list<string>              $keys
     * @param array<string, float|null> $bounds
     */
    public static function boundsComplete(array $keys, array $bounds): bool
    {
        $previous = -1.0;
        foreach (array_slice($keys, 0, -1) as $key) {
            $value = $bounds[$key] ?? null;
            if ($value === null || $value <= $previous) {
                return false;
            }
            $previous = $value;
        }

        return count($keys) > 1;
    }

    /**
     * Niveau dont la borne haute couvre la valeur ; le dernier niveau au-delà de toutes les bornes.
     * Null si les bornes sont incomplètes ou incohérentes.
     *
     * @param list<string>              $keys
     * @param array<string, float|null> $bounds
     */
    public static function levelFor(float $value, array $keys, array $bounds): ?string
    {
        if (!self::boundsComplete($keys, $bounds)) {
            return null;
        }
        foreach (array_slice($keys, 0, -1) as $key) {
            if ($value <= (float) $bounds[$key]) {
                return $key;
            }
        }

        return $keys[count($keys) - 1];
    }

    /**
     * Synthèse de l'historique d'un risque sur la fenêtre d'observation (sans cotation) : nombres,
     * fréquences, montants et perte annuelle attendue.
     *
     * @param list<array{type: string, date: string, amount: float|int|string}> $events
     *
     * @return array{losses: int, near_misses: int, gains: int, occurrences: int, frequency: float,
     *     max_loss: float, total_loss: float, total_gain: float, loss_frequency: float,
     *     average_loss: float, ale: ?float}
     */
    public static function history(array $events, string $today): array
    {
        $summary = [
            'losses' => 0, 'near_misses' => 0, 'gains' => 0, 'occurrences' => 0, 'frequency' => 0.0,
            'max_loss' => 0.0, 'total_loss' => 0.0, 'total_gain' => 0.0,
            'loss_frequency' => 0.0, 'average_loss' => 0.0, 'ale' => null,
        ];
        foreach ($events as $event) {
            if (!self::inWindow((string) $event['date'], $today)) {
                continue;
            }
            $amount = self::normalizeAmount($event['amount']);
            switch (self::normalizeType($event['type'])) {
                case self::TYPE_GAIN:
                    $summary['gains']++;
                    $summary['total_gain'] += $amount;
                    break;
                case self::TYPE_NEAR_MISS:
                    $summary['near_misses']++;
                    break;
                default:
                    $summary['losses']++;
                    $summary['total_loss'] += $amount;
                    $summary['max_loss'] = max($summary['max_loss'], $amount);
            }
        }
        $summary['occurrences'] = $summary['losses'] + $summary['near_misses'];
        $summary['frequency'] = round($summary['occurrences'] / self::WINDOW_YEARS, 2);
        if ($summary['losses'] > 0) {
            $lossFrequency = $summary['losses'] / self::WINDOW_YEARS;
            $averageLoss = $summary['total_loss'] / $summary['losses'];
            $summary['loss_frequency'] = round($lossFrequency, 2);
            $summary['average_loss'] = round($averageLoss, 2);
            $summary['ale'] = round($lossFrequency * $averageLoss, 2);
        }
        $summary['total_loss'] = round($summary['total_loss'], 2);
        $summary['total_gain'] = round($summary['total_gain'], 2);

        return $summary;
    }

    /**
     * Synthèse de l'historique d'un risque sur la fenêtre d'observation, et cotation suggérée.
     *
     * @param list<array{type: string, date: string, amount: float|int|string}> $events
     * @param list<string>              $probabilityKeys
     * @param list<string>              $impactKeys
     * @param array<string, float|null> $frequencyBounds
     * @param array<string, float|null> $amountBounds
     *
     * @return array{losses: int, near_misses: int, gains: int, occurrences: int, frequency: float,
     *     max_loss: float, total_loss: float, total_gain: float, loss_frequency: float,
     *     average_loss: float, ale: ?float, probability: ?string, impact: ?string}
     */
    public static function suggest(
        array $events,
        string $today,
        array $probabilityKeys,
        array $impactKeys,
        array $frequencyBounds,
        array $amountBounds
    ): array {
        $summary = self::history($events, $today) + ['probability' => null, 'impact' => null];
        if ($summary['occurrences'] > 0) {
            $summary['probability'] = self::levelFor(
                $summary['occurrences'] / self::WINDOW_YEARS,
                $probabilityKeys,
                $frequencyBounds
            );
        }
        if ($summary['max_loss'] > 0) {
            $summary['impact'] = self::levelFor($summary['max_loss'], $impactKeys, $amountBounds);
        }

        return $summary;
    }

    /**
     * Axes sur lesquels le niveau suggéré dépasse le niveau actuel ('probability', 'impact').
     * Un axe non évalué (valeur actuelle inconnue de l'échelle) n'est pas comparé.
     *
     * @param list<string> $probabilityKeys
     * @param list<string> $impactKeys
     *
     * @return list<string>
     */
    public static function underestimatedAxes(
        ?string $suggestedProbability,
        ?string $suggestedImpact,
        string $currentProbability,
        string $currentImpact,
        array $probabilityKeys,
        array $impactKeys
    ): array {
        $axes = [];
        $checks = [
            'probability' => [$suggestedProbability, $currentProbability, $probabilityKeys],
            'impact'      => [$suggestedImpact, $currentImpact, $impactKeys],
        ];
        foreach ($checks as $axis => [$suggested, $current, $keys]) {
            if ($suggested === null) {
                continue;
            }
            $suggestedRank = array_search($suggested, $keys, true);
            $currentRank = array_search($current, $keys, true);
            if ($suggestedRank !== false && $currentRank !== false && $suggestedRank > $currentRank) {
                $axes[] = $axis;
            }
        }

        return $axes;
    }

    /**
     * Valeur actuelle d'un axe : résiduelle si elle est évaluée, initiale sinon.
     */
    public static function currentValue(string $residual, string $inherent): string
    {
        return $residual !== '' ? $residual : $inherent;
    }
}
