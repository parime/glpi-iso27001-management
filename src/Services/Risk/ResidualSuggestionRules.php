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

use GlpiPlugin\Grcmanager\Services\Control\ControlTestRules;

/**
 * Issue #1444 : cotation résiduelle proposée d'après les mesures liées au risque et les actions
 * terminées de son plan de traitement (ISO/IEC 27001, clauses 6.1.3 et 8.3). Une proposition
 * seulement : rien n'est enregistré tant que le propriétaire ne l'a pas acceptée.
 *
 * Formule, volontairement simple pour être expliquée à un auditeur :
 *
 * 1. Effet de chaque mesure liée applicable, de 0 à 1 : le plus faible de quatre signaux.
 *    - statut de mise en œuvre : non démarrée 0, en cours 0,25, mise en œuvre 0,75, vérifiée 1 ;
 *    - dernier test d'efficacité retenu : efficace 1, partiellement efficace 0,5, inefficace 0
 *      (aucun test : pas de limite) ;
 *    - maturité de la dernière campagne (#603) : niveau / 5 (non évaluée : pas de limite) ;
 *    - tests automatiques actifs (#2012) : part de ceux réussis à leur dernier relevé (aucun relevé
 *      récent : pas de limite). Ils peuvent limiter l'effet d'une mesure, jamais l'augmenter.
 *    Une mesure dont le dernier test d'efficacité est inefficace est « en échec » ; un test automatique,
 *    qui peut varier d'un jour à l'autre, ne suffit pas à la déclarer telle.
 * 2. Couverture du risque, de 0 à 1 : moyenne de l'effet moyen des mesures et de la part des
 *    actions terminées du plan (seulement les éléments présents ; ni mesure ni action : aucune
 *    proposition).
 * 3. Baisse proposée de la probabilité : couverture x baisse maximale réglée (2 crans par défaut,
 *    onglet « Risques » de la configuration), arrondie au cran le plus proche, depuis la
 *    probabilité initiale, sans descendre sous le premier cran. Les mesures agissent surtout sur la
 *    vraisemblance : l'impact proposé est l'impact résiduel déjà évalué, sinon l'impact initial.
 *
 * PHP pur, sans GLPI : testé seul (tests/Unit/Services/Risk/ResidualSuggestionRulesTest.php).
 */
final class ResidualSuggestionRules
{
    /** Effet d'une mesure selon son statut de mise en œuvre. */
    public const STATUS_FACTORS = [
        'not_started' => 0.0,
        'in_progress' => 0.25,
        'implemented' => 0.75,
        'verified'    => 1.0,
    ];

    /** Limite apportée par le dernier test d'efficacité retenu. */
    public const TEST_FACTORS = [
        'effective'   => 1.0,
        'partial'     => 0.5,
        'ineffective' => 0.0,
    ];

    public const MATURITY_MAX = 5;

    public const LIMIT_STATUS   = 'status';
    public const LIMIT_TEST     = 'test';
    public const LIMIT_MATURITY = 'maturity';
    public const LIMIT_AUTO_TEST = 'auto_test';

    public const DEFAULT_MAX_STEPS = 2;
    public const MIN_MAX_STEPS = 1;
    public const MAX_MAX_STEPS = 4;

    /** Résultat d'un test inefficace : la mesure est en échec. */
    public const FAILED_RESULT = ControlTestRules::RESULT_INEFFECTIVE;

    /**
     * Effet d'une mesure, de 0 à 1, et signal qui le limite.
     *
     * @param float|null $autoTestShare part des tests automatiques réussis, de 0 à 1 (null : aucun)
     * @return array{effect: float, limited_by: string, failing: bool}
     */
    public static function controlEffect(
        string $status,
        ?string $testResult,
        ?int $maturityLevel,
        ?float $autoTestShare = null
    ): array {
        $effect = self::STATUS_FACTORS[$status] ?? 0.0;
        $limitedBy = self::LIMIT_STATUS;
        $testFactor = $testResult === null ? null : (self::TEST_FACTORS[$testResult] ?? null);
        if ($testFactor !== null && $testFactor < $effect) {
            $effect = $testFactor;
            $limitedBy = self::LIMIT_TEST;
        }
        if ($maturityLevel !== null) {
            $maturity = max(0, min(self::MATURITY_MAX, $maturityLevel)) / self::MATURITY_MAX;
            if ($maturity < $effect) {
                $effect = $maturity;
                $limitedBy = self::LIMIT_MATURITY;
            }
        }
        if ($autoTestShare !== null && max(0.0, $autoTestShare) < $effect) {
            $effect = max(0.0, $autoTestShare);
            $limitedBy = self::LIMIT_AUTO_TEST;
        }

        return [
            'effect'     => round($effect, 4),
            'limited_by' => $limitedBy,
            'failing'    => $testResult === self::FAILED_RESULT,
        ];
    }

    /**
     * Couverture du risque, de 0 à 1 : moyenne des composantes présentes (effet moyen des mesures,
     * part des actions terminées). Null sans mesure ni action.
     *
     * @param list<float> $effects
     */
    public static function coverage(array $effects, int $actionsTotal, int $actionsDone): ?float
    {
        $parts = [];
        if ($effects !== []) {
            $parts[] = array_sum($effects) / count($effects);
        }
        if ($actionsTotal > 0) {
            $parts[] = max(0, min($actionsTotal, $actionsDone)) / $actionsTotal;
        }
        if ($parts === []) {
            return null;
        }

        return round(array_sum($parts) / count($parts), 4);
    }

    public static function normalizeMaxSteps(mixed $value): int
    {
        $steps = is_numeric($value) ? (int) $value : self::DEFAULT_MAX_STEPS;

        return max(self::MIN_MAX_STEPS, min(self::MAX_MAX_STEPS, $steps));
    }

    /** Nombre de crans de baisse : couverture x baisse maximale, arrondi au plus proche. */
    public static function steps(float $coverage, int $maxSteps): int
    {
        $coverage = max(0.0, min(1.0, $coverage));

        return (int) round($coverage * self::normalizeMaxSteps($maxSteps), 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Probabilité et impact résiduels proposés. Null quand la cotation initiale est incomplète ou
     * hors de l'échelle.
     *
     * @param list<string> $probabilityKeys clés de probabilité, de la plus faible à la plus forte
     * @param list<string> $impactKeys      clés d'impact, de la plus faible à la plus forte
     *
     * @return array{probability: string, impact: string, steps: int}|null
     */
    public static function suggest(
        string $probability,
        string $impact,
        string $residualImpact,
        float $coverage,
        int $maxSteps,
        array $probabilityKeys,
        array $impactKeys
    ): ?array {
        $index = array_search($probability, $probabilityKeys, true);
        if ($index === false || !in_array($impact, $impactKeys, true)) {
            return null;
        }
        $steps = self::steps($coverage, $maxSteps);
        $suggested = $probabilityKeys[max(0, (int) $index - $steps)];

        return [
            'probability' => $suggested,
            'impact'      => in_array($residualImpact, $impactKeys, true) ? $residualImpact : $impact,
            'steps'       => (int) $index - array_search($suggested, $probabilityKeys, true),
        ];
    }

    /**
     * Un risque est jugé acceptable quand il est accepté, ou que son niveau retenu est dans
     * l'appétence.
     */
    public static function isJudgedAcceptable(string $treatment, string $appetitePosition): bool
    {
        return $treatment === 'accept' || $appetitePosition === RiskAppetiteRules::WITHIN;
    }

    /**
     * Le dernier test retenu d'une mesure : le plus récent qui n'a pas été renvoyé par son
     * relecteur ; un test efficace en attente de relecture ne compte pas encore (#607), un échec
     * compte tout de suite.
     *
     * @param list<array{result: string, review_status: string}> $testsNewestFirst
     */
    public static function retainedTestResult(array $testsNewestFirst): ?string
    {
        foreach ($testsNewestFirst as $test) {
            $result = $test['result'];
            $review = $test['review_status'];
            if ($review === ControlTestRules::REVIEW_RETURNED) {
                continue;
            }
            if ($review === ControlTestRules::REVIEW_PENDING && $result === ControlTestRules::RESULT_EFFECTIVE) {
                continue;
            }
            if (isset(self::TEST_FACTORS[$result])) {
                return $result;
            }
        }

        return null;
    }
}
