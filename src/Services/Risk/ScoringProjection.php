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
 * Issue #1904 : projection du résultat d'une méthode de cotation (CVSS, OWASP, DREAD) sur les
 * échelles de probabilité et d'impact de l'organisation, quelle que soit la taille de la matrice
 * (trois à cinq niveaux par axe, RiskScale).
 *
 * Une correspondance est la liste croissante des valeurs à partir desquelles on passe au niveau
 * suivant (n - 1 seuils pour n niveaux), gardée pour chaque nombre de niveaux : changer la taille de
 * la matrice reprend la correspondance de la nouvelle taille. Par défaut :
 * - impact CVSS : bornes officielles de la gravité (4,0 ; 7,0 ; 9,0, et 0,1 pour cinq niveaux) ;
 * - OWASP et DREAD : parts égales de l'échelle de la méthode (avec trois niveaux, celles d'OWASP) ;
 * - vraisemblance CVSS : maturité de l'exploitation (métrique E) ; aucun exploit connu au premier
 *   niveau, preuve de concept au milieu, attaques au dernier. Sans cette métrique, aucune
 *   vraisemblance n'est proposée : un score CVSS de base n'en dit rien.
 */
final class ScoringProjection
{
    public const CVSS = 'cvss';
    public const OWASP = 'owasp';
    public const DREAD = 'dread';

    public const METHODS = [self::CVSS, self::OWASP, self::DREAD];

    /** Correspondances par seuils : axe de la matrice et bornes de l'échelle de la méthode. */
    public const SCALES = [
        'cvss_impact'      => ['axis' => 'impact', 'min' => 0.0, 'max' => 10.0],
        'owasp_likelihood' => ['axis' => 'probability', 'min' => 0.0, 'max' => 9.0],
        'owasp_impact'     => ['axis' => 'impact', 'min' => 0.0, 'max' => 9.0],
        'dread_likelihood' => ['axis' => 'probability', 'min' => 1.0, 'max' => 3.0],
        'dread_impact'     => ['axis' => 'impact', 'min' => 1.0, 'max' => 3.0],
    ];

    /** Clé de la correspondance de la maturité de l'exploitation (rang de niveau, à partir de 0). */
    public const THREAT = 'cvss_threat';

    /** Bornes officielles de la gravité CVSS, par nombre de niveaux. */
    private const CVSS_THRESHOLDS = [3 => [4.0, 7.0], 4 => [4.0, 7.0, 9.0], 5 => [0.1, 4.0, 7.0, 9.0]];

    /**
     * Correspondance par défaut.
     *
     * @return list<float|int>
     */
    public static function defaults(string $key, int $levels): array
    {
        if ($key === self::THREAT) {
            return [0, intdiv($levels, 2), $levels - 1];
        }
        if ($key === 'cvss_impact') {
            return self::CVSS_THRESHOLDS[$levels];
        }
        ['min' => $min, 'max' => $max] = self::SCALES[$key];

        return array_map(
            static fn (int $step): float => round($min + $step * ($max - $min) / $levels, 2),
            range(1, $levels - 1)
        );
    }

    /**
     * Correspondance saisie, null si elle n'est pas valable : bon nombre de valeurs, dans les bornes
     * de la méthode, strictement croissantes (croissantes au sens large pour la maturité).
     *
     * @param mixed $values
     * @return list<float|int>|null
     */
    public static function validate(string $key, int $levels, mixed $values): ?array
    {
        $threat = $key === self::THREAT;
        if (!is_array($values) || count($values) !== ($threat ? count(CvssVector::THREATS) : $levels - 1)) {
            return null;
        }
        $valid = [];
        $previous = $threat ? 0 : self::SCALES[$key]['min'];
        $max = $threat ? $levels - 1 : self::SCALES[$key]['max'];
        foreach ($values as $value) {
            $value = is_scalar($value) ? str_replace(',', '.', trim((string) $value)) : '';
            if (!is_numeric($value)) {
                return null;
            }
            $number = $threat ? (int) $value : round((float) $value, 2);
            if ($number > $max || $number < $previous || (!$threat && $number === $previous)) {
                return null;
            }
            $valid[] = $number;
            $previous = $number;
        }

        return $valid;
    }

    /**
     * Rang (à partir de 0) du niveau d'une valeur : nombre de seuils atteints. La valeur est comparée
     * au centième, comme les seuils.
     *
     * @param list<float|int> $thresholds
     */
    public static function rank(float $value, array $thresholds): int
    {
        $value = round($value, 2);

        return count(array_filter($thresholds, static fn (float|int $threshold): bool => $value >= $threshold));
    }

    /**
     * Niveaux proposés sur la matrice de l'organisation. Vraisemblance vide : la méthode n'en dit rien.
     *
     * @param array{likelihood: float|null, impact: float, threat: string} $result
     * @param \Closure(string, int): list<float|int> $mapping correspondance d'une clé pour n niveaux
     * @return array{probability: string, impact: string}
     */
    public static function project(string $method, array $result, int $size, \Closure $mapping): array
    {
        $probabilities = RiskScale::probabilityKeys($size);
        $impacts = RiskScale::impactKeys($size);
        $probability = '';
        if ($method === self::CVSS) {
            $state = array_search($result['threat'], CvssVector::THREATS, true);
            if ($state !== false) {
                $probability = $probabilities[(int) $mapping(self::THREAT, count($probabilities))[$state]];
            }
        } elseif ($result['likelihood'] !== null) {
            $probability = $probabilities[self::rank(
                $result['likelihood'],
                $mapping($method . '_likelihood', count($probabilities))
            )];
        }

        return [
            'probability' => $probability,
            'impact'      => $impacts[self::rank($result['impact'], $mapping($method . '_impact', count($impacts)))],
        ];
    }

    /**
     * Résultat commun aux trois méthodes, ou la raison du refus (CvssVector::ERROR_*, « incomplete »
     * s'il manque des réponses).
     *
     * @param array<mixed> $input vecteur (clé « vector ») ou notes par facteur
     * @return array{inputs: array<string, int|string>, score: float|null, severity: string, likelihood: float|null,
     *     impact: float, threat: string, details: array<string, string>}|string
     */
    public static function evaluate(string $method, array $input): array|string
    {
        if ($method === self::CVSS) {
            $vector = is_string($input['vector'] ?? null) ? trim($input['vector']) : '';
            $result = CvssVector::evaluate($vector);

            return is_string($result) ? $result : [
                'inputs'     => ['vector' => $vector],
                'score'      => $result['score'],
                'severity'   => $result['severity'],
                'likelihood' => null,
                'impact'     => $result['base_score'],
                'threat'     => $result['threat'],
                'details'    => ['version' => $result['version'], 'groups' => $result['groups']],
            ];
        }
        $owasp = $method === self::OWASP;
        $ratings = $owasp ? OwaspRiskRating::sanitize($input) : DreadRating::sanitize($input);
        $result = $owasp ? OwaspRiskRating::evaluate($ratings) : DreadRating::evaluate($ratings);
        if ($result === null) {
            return 'incomplete';
        }

        return [
            'inputs'     => $ratings,
            'score'      => isset($result['total']) ? (float) $result['total'] : null,
            'severity'   => $result['severity'],
            'likelihood' => $result['likelihood'],
            'impact'     => $result['impact'],
            'threat'     => '',
            'details'    => array_intersect_key(
                $result,
                array_flip(['impact_group', 'likelihood_level', 'impact_level'])
            ),
        ];
    }
}
