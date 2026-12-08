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
 * Issue #1183, dernier lot : simulation de Monte-Carlo de la perte annuelle, par risque et pour le
 * portefeuille, sans base de données ni session.
 *
 * Méthode (modèle « fréquence x ampleur » classique en actuariat et dans la méthode FAIR, The Open
 * Group, norme O-RA) : chaque itération est une année possible.
 * - nombre d'événements de perte dans l'année : loi de Poisson de moyenne la fréquence annuelle ;
 * - montant de chaque événement :
 *   - estimation financière du risque (issue #541, FinancialExposureRules) : loi bêta-PERT sur la
 *     fourchette minimum, plus probable, maximum (moyenne (minimum + 4 x probable + maximum) / 6,
 *     la même que la perte par événement de l'estimation) ;
 *   - sinon, historique des trois dernières années (LossEventRules) : loi lognormale ajustée sur les
 *     pertes réelles (écart type des logarithmes des montants, moyenne égale à la perte moyenne
 *     observée) ; fréquence = nombre de pertes chiffrées / 3. La moyenne simulée retrouve donc la
 *     perte annuelle attendue de l'historique ;
 * - perte de l'année = somme des montants ; au-delà de DIRECT_SUM_MAX événements dans l'année, la
 *   somme est approchée par la loi normale de même moyenne et variance (théorème central limite),
 *   pour borner le temps de calcul.
 * Portefeuille : somme, itération par itération, des pertes des risques, simulés indépendamment.
 * Après traitement : valeurs après traitement de l'estimation, simulées avec la même graine que le
 * calcul avant traitement (graine propre au risque) ; un risque sans estimation après traitement
 * garde exactement ses pertes d'avant traitement.
 * Résultats : moyenne, percentiles P50, P90, P95, P99 (rang le plus proche sur l'échantillon trié),
 * probabilité d'une perte dans l'année et courbe de dépassement (probabilité de perdre plus que X).
 */
final class MonteCarloRules
{
    public const SOURCE_ESTIMATE = 'estimate';
    public const SOURCE_HISTORY = 'history';

    public const ITERATIONS_DEFAULT = 10000;
    public const ITERATIONS_MIN = 1000;
    public const ITERATIONS_MAX = 50000;

    public const SEED_DEFAULT = 27001;
    public const SEED_MAX = 2147483647;

    /**
     * Charge de calcul au plus (itérations x charge d'une itération, voir workPerIteration()), soit
     * quelques secondes : au-delà, moins d'itérations.
     */
    public const WORK_BUDGET = 4000000;

    /** Au-delà de ce nombre d'événements dans l'année, somme approchée par la loi normale. */
    public const DIRECT_SUM_MAX = 50;

    /** @var list<int> */
    public const PERCENTILES = [50, 90, 95, 99];

    /**
     * Probabilités de dépassement (en %) où la courbe est relevée, en plus de la probabilité d'une
     * perte dans l'année.
     *
     * @var list<float>
     */
    public const CURVE_PROBABILITIES = [95.0, 90.0, 80.0, 70.0, 60.0, 50.0, 40.0, 30.0, 25.0, 20.0, 15.0, 10.0,
        7.5, 5.0, 4.0, 3.0, 2.0, 1.0, 0.5, 0.2, 0.1];

    /**
     * Itérations retenues : réglage borné, puis réduit (par milliers, jamais sous le minimum) si la
     * charge d'une itération ferait dépasser le budget de calcul.
     */
    public static function iterations(int $requested, int $workPerIteration): int
    {
        $iterations = max(self::ITERATIONS_MIN, min(self::ITERATIONS_MAX, $requested));
        if ($workPerIteration > 0 && $workPerIteration * $iterations > self::WORK_BUDGET) {
            $iterations = max(
                self::ITERATIONS_MIN,
                intdiv(intdiv(self::WORK_BUDGET, $workPerIteration), 1000) * 1000
            );
        }

        return $iterations;
    }

    /**
     * Charge d'une itération : pour chaque calcul (avant, et après traitement s'il est estimé), un
     * tirage du nombre d'événements plus un tirage par événement attendu (au plus DIRECT_SUM_MAX).
     *
     * @param list<array{before: array{frequency: float}, after: array{frequency: float}|null}> $risks
     */
    public static function workPerIteration(array $risks): int
    {
        $work = 0.0;
        foreach ($risks as $risk) {
            foreach ([$risk['before'], $risk['after']] as $model) {
                if ($model !== null) {
                    $work += 1 + min((float) self::DIRECT_SUM_MAX, $model['frequency']);
                }
            }
        }

        return (int) ceil($work);
    }

    public static function seed(mixed $seed): int
    {
        if (is_string($seed)) {
            $seed = trim($seed);
        }
        if (!is_numeric($seed) || (float) $seed < 0 || (float) $seed > self::SEED_MAX) {
            return self::SEED_DEFAULT;
        }

        return (int) $seed;
    }

    /**
     * Modèle d'un risque d'après son estimation financière (issue #541), avant ou après traitement :
     * fréquence et fourchette (FinancialExposureRules::effectiveBefore() ou effectiveAfter()).
     *
     * @param array{frequency: float, min: float, likely: float, max: float} $estimate
     *
     * @return array{frequency: float, severity: array<string, float|string>}
     */
    public static function estimateModel(array $estimate): array
    {
        return [
            'frequency' => max(0.0, (float) $estimate['frequency']),
            'severity'  => [
                'type'   => 'pert',
                'min'    => (float) $estimate['min'],
                'likely' => (float) $estimate['likely'],
                'max'    => (float) $estimate['max'],
            ],
        ];
    }

    /**
     * Modèle d'un risque d'après ses pertes réelles des trois dernières années : null sans perte
     * chiffrée sur la période (quasi-accidents et gains ne coûtent rien).
     *
     * @param list<array{type: string, date: string, amount: float|int|string}> $events
     *
     * @return array{frequency: float, severity: array<string, float|string>, losses: int}|null
     */
    public static function historyModel(array $events, string $today): ?array
    {
        $amounts = [];
        foreach ($events as $event) {
            if (
                LossEventRules::normalizeType($event['type']) !== LossEventRules::TYPE_LOSS
                || !LossEventRules::inWindow((string) $event['date'], $today)
            ) {
                continue;
            }
            $amount = LossEventRules::normalizeAmount($event['amount']);
            if ($amount > 0) {
                $amounts[] = $amount;
            }
        }
        $count = count($amounts);
        if ($count === 0) {
            return null;
        }
        $mean = array_sum($amounts) / $count;
        $sigma = 0.0;
        if ($count > 1) {
            $logs = array_map('log', $amounts);
            $logMean = array_sum($logs) / $count;
            $squares = array_sum(array_map(static fn(float $l): float => ($l - $logMean) ** 2, $logs));
            $sigma = sqrt($squares / ($count - 1));
        }

        return [
            'frequency' => $count / LossEventRules::WINDOW_YEARS,
            'severity'  => [
                'type'  => 'lognormal',
                'mu'    => log($mean) - $sigma * $sigma / 2,
                'sigma' => $sigma,
            ],
            'losses'    => $count,
        ];
    }

    /**
     * Paramètres bêta d'une loi PERT (somme 6), ou null si la fourchette est un seul montant.
     *
     * @param array<string, float|string> $severity
     *
     * @return array{0: float, 1: float, 2: float, 3: float}|null alpha, bêta, minimum, étendue
     */
    private static function pertShape(array $severity): ?array
    {
        $min = (float) $severity['min'];
        $range = (float) $severity['max'] - $min;
        if ($range <= 1e-9) {
            return null;
        }
        $alpha = 1 + 4 * ((float) $severity['likely'] - $min) / $range;

        return [$alpha, 6 - $alpha, $min, $range];
    }

    /**
     * Montant moyen d'un événement.
     *
     * @param array<string, float|string> $severity
     */
    public static function severityMean(array $severity): float
    {
        if ($severity['type'] === 'pert') {
            return FinancialExposureRules::pert(
                (float) $severity['min'],
                (float) $severity['likely'],
                (float) $severity['max']
            );
        }
        $sigma = (float) $severity['sigma'];

        return exp((float) $severity['mu'] + $sigma * $sigma / 2);
    }

    /**
     * Variance du montant d'un événement.
     *
     * @param array<string, float|string> $severity
     */
    public static function severityVariance(array $severity): float
    {
        if ($severity['type'] === 'pert') {
            $shape = self::pertShape($severity);
            if ($shape === null) {
                return 0.0;
            }
            [$alpha, $beta, , $range] = $shape;

            return $alpha * $beta / (36 * 7) * $range * $range;
        }
        $sigma2 = (float) $severity['sigma'] ** 2;

        return (exp($sigma2) - 1) * exp(2 * (float) $severity['mu'] + $sigma2);
    }

    /**
     * Perte annuelle moyenne attendue du modèle (fréquence x montant moyen).
     *
     * @param array{frequency: float, severity: array<string, float|string>} $model
     */
    public static function expectedLoss(array $model): float
    {
        return $model['frequency'] * self::severityMean($model['severity']);
    }

    /**
     * @param array<string, float|string> $severity
     */
    private static function drawSeverity(array $severity, SeededRandom $random): float
    {
        if ($severity['type'] === 'pert') {
            $shape = self::pertShape($severity);
            if ($shape === null) {
                return (float) $severity['likely'];
            }
            [$alpha, $beta, $min, $range] = $shape;

            return $min + $random->beta($alpha, $beta) * $range;
        }

        return exp((float) $severity['mu'] + (float) $severity['sigma'] * $random->normal());
    }

    /**
     * Pertes annuelles simulées d'un risque, une par itération.
     *
     * @param array{frequency: float, severity: array<string, float|string>} $model
     *
     * @return list<float>
     */
    public static function simulateRisk(array $model, int $iterations, int $seed): array
    {
        $random = new SeededRandom($seed);
        $severity = $model['severity'];
        $mean = self::severityMean($severity);
        $deviation = sqrt(self::severityVariance($severity));
        $losses = [];
        for ($i = 0; $i < $iterations; $i++) {
            $events = $random->poisson($model['frequency']);
            $loss = 0.0;
            if ($events > self::DIRECT_SUM_MAX) {
                $loss = max(0.0, $events * $mean + sqrt($events) * $deviation * $random->normal());
            } else {
                for ($e = 0; $e < $events; $e++) {
                    $loss += self::drawSeverity($severity, $random);
                }
            }
            $losses[] = $loss;
        }

        return $losses;
    }

    /**
     * Valeur au percentile $percent d'un échantillon trié (rang le plus proche).
     *
     * @param list<float> $sorted
     */
    public static function percentile(array $sorted, float $percent): float
    {
        $count = count($sorted);
        if ($count === 0) {
            return 0.0;
        }
        $rank = (int) ceil($percent / 100 * $count) - 1;

        return $sorted[max(0, min($count - 1, $rank))];
    }

    /**
     * Part (en %) des valeurs d'un échantillon trié strictement supérieures à $threshold.
     *
     * @param list<float> $sorted
     */
    public static function exceedance(array $sorted, float $threshold): float
    {
        $count = count($sorted);
        if ($count === 0) {
            return 0.0;
        }
        // Recherche dichotomique de la première valeur > $threshold.
        $low = 0;
        $high = $count;
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($sorted[$middle] > $threshold) {
                $high = $middle;
            } else {
                $low = $middle + 1;
            }
        }

        return ($count - $low) / $count * 100;
    }

    /**
     * Synthèse d'un échantillon de pertes annuelles : moyenne, percentiles, probabilité d'une perte
     * dans l'année et courbe de dépassement ([montant, probabilité de le dépasser en %], montants
     * croissants).
     *
     * @param list<float> $losses
     *
     * @return array{mean: float, p50: float, p90: float, p95: float, p99: float, loss_probability: float,
     *     curve: list<array{0: float, 1: float}>}
     */
    public static function summarize(array $losses): array
    {
        sort($losses);
        $count = count($losses);
        $summary = ['mean' => $count > 0 ? round(array_sum($losses) / $count, 2) : 0.0];
        foreach (self::PERCENTILES as $percent) {
            $summary['p' . $percent] = round(self::percentile($losses, $percent), 2);
        }
        $lossProbability = self::exceedance($losses, 0.0);
        $curve = [[0.0, round($lossProbability, 2)]];
        $previous = 0.0;
        foreach (self::CURVE_PROBABILITIES as $probability) {
            if ($probability >= $lossProbability) {
                continue;
            }
            $amount = round(self::percentile($losses, 100 - $probability), 0);
            if ($amount <= $previous) {
                continue;
            }
            $curve[] = [$amount, round(self::exceedance($losses, $amount), 2)];
            $previous = $amount;
        }

        return $summary + ['loss_probability' => round($lossProbability, 2), 'curve' => $curve];
    }

    /**
     * Simulation des risques et du portefeuille.
     *
     * @param list<array{id: int, source: string,
     *     before: array{frequency: float, severity: array<string, float|string>},
     *     after: array{frequency: float, severity: array<string, float|string>}|null}> $risks
     *
     * @return array{iterations: int, requested_iterations: int, seed: int,
     *     portfolio: array{before: array<string, mixed>, after: array<string, mixed>, treated: int},
     *     risks: list<array<string, mixed>>}
     */
    public static function simulate(array $risks, int $requestedIterations, int $seed): array
    {
        $iterations = self::iterations($requestedIterations, self::workPerIteration($risks));
        $portfolioBefore = array_fill(0, $iterations, 0.0);
        $portfolioAfter = $portfolioBefore;
        $results = [];
        $treated = 0;
        foreach ($risks as $risk) {
            $riskSeed = SeededRandom::seedFor($seed, $risk['id']);
            $before = self::simulateRisk($risk['before'], $iterations, $riskSeed);
            $after = $risk['after'] !== null ? self::simulateRisk($risk['after'], $iterations, $riskSeed) : $before;
            for ($i = 0; $i < $iterations; $i++) {
                $portfolioBefore[$i] += $before[$i];
                $portfolioAfter[$i] += $after[$i];
            }
            if ($risk['after'] !== null) {
                $treated++;
            }
            $results[] = [
                'id'        => $risk['id'],
                'source'    => $risk['source'],
                'treated'   => $risk['after'] !== null,
                'frequency' => round($risk['before']['frequency'], 4),
                'before'    => self::summarize($before),
                'after'     => self::summarize($after),
            ];
        }

        return [
            'iterations'           => $iterations,
            'requested_iterations' => $requestedIterations,
            'seed'                 => $seed,
            'portfolio'            => [
                'before'  => self::summarize($portfolioBefore),
                'after'   => self::summarize($portfolioAfter),
                'treated' => $treated,
            ],
            'risks'                => $results,
        ];
    }
}
