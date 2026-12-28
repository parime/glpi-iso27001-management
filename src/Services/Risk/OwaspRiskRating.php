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
 * Issue #1904 : méthode « OWASP Risk Rating » (https://owasp.org/www-community/OWASP_Risk_Rating_Methodology,
 * contenu de l'OWASP Foundation sous licence CC BY-SA 4.0). Repris de la page : les seize facteurs,
 * la note de chaque réponse, les trois niveaux (0 à moins de 3, 3 à moins de 6, 6 à 9) et le tableau
 * de sévérité. Les libellés affichés sont rédigés par le plugin (RiskScoringLabels).
 *
 * Vraisemblance : moyenne des huit facteurs de l'agent de menace et de la vulnérabilité. Impact :
 * moyenne des quatre facteurs métier s'ils sont renseignés, sinon des quatre facteurs techniques.
 */
final class OwaspRiskRating
{
    public const MAX = 9;

    public const LIKELIHOOD = 'likelihood';
    public const TECHNICAL = 'technical';
    public const BUSINESS = 'business';

    /**
     * Notes proposées pour chaque facteur (deux réponses de même note sont réunies).
     *
     * @var array<string, array<string, list<int>>>
     */
    public const FACTORS = [
        self::LIKELIHOOD => [
            'skill'       => [1, 3, 5, 6, 9],
            'motive'      => [1, 4, 9],
            'opportunity' => [0, 4, 7, 9],
            'size'        => [2, 4, 5, 6, 9],
            'discovery'   => [1, 3, 7, 9],
            'exploit'     => [1, 3, 5, 9],
            'awareness'   => [1, 4, 6, 9],
            'detection'   => [1, 3, 8, 9],
        ],
        self::TECHNICAL => [
            'confidentiality' => [2, 6, 7, 9],
            'integrity'       => [1, 3, 5, 7, 9],
            'availability'    => [1, 5, 7, 9],
            'accountability'  => [1, 7, 9],
        ],
        self::BUSINESS => [
            'financial'  => [1, 3, 7, 9],
            'reputation' => [1, 4, 5, 9],
            'compliance' => [2, 5, 7],
            'privacy'    => [3, 5, 7, 9],
        ],
    ];

    /** Sévérité globale : niveau de vraisemblance, puis niveau d'impact. */
    private const SEVERITIES = [
        'low'    => ['low' => 'note', 'medium' => 'low', 'high' => 'medium'],
        'medium' => ['low' => 'low', 'medium' => 'medium', 'high' => 'high'],
        'high'   => ['low' => 'medium', 'medium' => 'high', 'high' => 'critical'],
    ];

    /**
     * Notes connues de la saisie ; un facteur absent ou une note hors liste est ignoré.
     *
     * @param array<mixed> $input facteur => note
     * @return array<string, int>
     */
    public static function sanitize(array $input): array
    {
        $ratings = [];
        foreach (self::FACTORS as $factors) {
            foreach ($factors as $factor => $values) {
                $value = $input[$factor] ?? '';
                if (is_scalar($value) && ctype_digit((string) $value) && in_array((int) $value, $values, true)) {
                    $ratings[$factor] = (int) $value;
                }
            }
        }

        return $ratings;
    }

    /**
     * Résultat, null si un facteur de vraisemblance manque ou si aucun des deux groupes d'impact
     * n'est complet.
     *
     * @param array<string, int> $ratings
     * @return array{likelihood: float, impact: float, impact_group: string, likelihood_level: string,
     *     impact_level: string, severity: string}|null
     */
    public static function evaluate(array $ratings): ?array
    {
        $likelihood = self::average($ratings, self::LIKELIHOOD);
        $business = self::average($ratings, self::BUSINESS);
        $impact = $business ?? self::average($ratings, self::TECHNICAL);
        if ($likelihood === null || $impact === null) {
            return null;
        }
        $likelihoodLevel = self::level($likelihood);
        $impactLevel = self::level($impact);

        return [
            'likelihood'       => $likelihood,
            'impact'           => $impact,
            'impact_group'     => $business === null ? self::TECHNICAL : self::BUSINESS,
            'likelihood_level' => $likelihoodLevel,
            'impact_level'     => $impactLevel,
            'severity'         => self::SEVERITIES[$likelihoodLevel][$impactLevel],
        ];
    }

    /**
     * Moyenne d'un groupe de facteurs, null s'il est incomplet.
     *
     * @param array<string, int> $ratings
     */
    public static function average(array $ratings, string $group): ?float
    {
        $values = array_intersect_key($ratings, self::FACTORS[$group]);

        return count($values) === count(self::FACTORS[$group]) ? array_sum($values) / count($values) : null;
    }

    public static function level(float $value): string
    {
        return match (true) {
            $value >= 6.0 => 'high',
            $value >= 3.0 => 'medium',
            default       => 'low',
        };
    }
}
