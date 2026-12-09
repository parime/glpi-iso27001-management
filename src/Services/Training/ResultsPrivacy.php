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

namespace GlpiPlugin\Grcmanager\Services\Training;

/**
 * Issue #1426 : confidentialité des résultats des formations, sans base de données.
 *
 * Sous un seuil minimal de répondants (réglable, 5 par défaut), un taux de réussite ou une
 * statistique par question peut désigner une personne : il est masqué partout (pages, tableau de
 * bord, exports). Les nombres de répondants restent visibles, jamais le nombre de réussites.
 */
final class ResultsPrivacy
{
    public const DEFAULT_MIN_RESPONDENTS = 5;
    public const MIN_RESPONDENTS_LOWEST = 1;
    public const MIN_RESPONDENTS_HIGHEST = 100;

    /** Niveau d'une question dont la statistique est masquée (badge dédié). */
    public const LEVEL_MASKED = 'masked';

    /**
     * Seuil enregistré ou saisi, ramené entre 1 et 100 ; 5 si la valeur est vide ou invalide.
     */
    public static function normalize(mixed $value): int
    {
        if (is_int($value)) {
            $number = $value;
        } elseif (is_string($value) && preg_match('/^\s*\d+\s*$/', $value) === 1) {
            $number = (int) trim($value);
        } else {
            return self::DEFAULT_MIN_RESPONDENTS;
        }

        return max(self::MIN_RESPONDENTS_LOWEST, min(self::MIN_RESPONDENTS_HIGHEST, $number));
    }

    /**
     * Vrai quand il y a des répondants, mais moins que le seuil : le taux est masqué. Sans
     * répondant, il n'y a rien à masquer (aucun taux n'est calculé).
     */
    public static function isMasked(int $respondents, int $minRespondents): bool
    {
        return $respondents > 0 && $respondents < $minRespondents;
    }

    /**
     * Taux de réussite d'une session ou d'une formation, masqué sous le seuil : le nombre de
     * réussites et le taux deviennent null, la clé `masked` le signale à l'écran.
     *
     * @param array{passed: int, assessed: int, rate: ?int} $rate
     * @return array{passed: ?int, assessed: int, rate: ?int, masked: bool}
     */
    public static function maskRate(array $rate, int $minRespondents): array
    {
        $masked = self::isMasked($rate['assessed'], $minRespondents);

        return [
            'passed'   => $masked ? null : $rate['passed'],
            'assessed' => $rate['assessed'],
            'rate'     => $masked ? null : $rate['rate'],
            'masked'   => $masked,
        ];
    }

    /**
     * Statistique d'une question masquée : ni taux, ni bonnes réponses, ni réponses fausses.
     * Le nombre de fois où la question a été posée reste visible.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function maskQuestion(array $row): array
    {
        return array_merge($row, [
            'right'      => null,
            'unanswered' => null,
            'rate'       => null,
            'level'      => self::LEVEL_MASKED,
            'wrong'      => [],
            'masked'     => true,
        ]);
    }
}
