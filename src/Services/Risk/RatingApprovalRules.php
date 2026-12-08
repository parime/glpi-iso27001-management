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
 * Issue #885 : règles pures de la validation en plusieurs étapes d'une modification de cotation
 * (clauses 6.1.2 et 8.2). Sans GLPI : testées seules
 * (tests/Unit/Services/Risk/RatingApprovalRulesTest.php).
 *
 * - Cotation concernée : probabilité et impact, du risque initial (brut) ET du risque résiduel. Les
 *   niveaux et scores ne sont jamais saisis : ils suivent les valeurs validées.
 * - Une demande passe ses étapes dans l'ordre ; chaque étape est validée par un membre du groupe de
 *   l'étape, jamais par l'auteur de la demande ni par une personne qui a déjà validé une étape
 *   précédente de la même demande (quatre yeux, même si un groupe revient à deux étapes).
 * - Un refus, à n'importe quelle étape, clôt la demande : la cotation en vigueur ne change pas.
 * - La cotation demandée n'est appliquée qu'à la validation de la dernière étape.
 */
final class RatingApprovalRules
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_APPROVED  = 'approved';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_WITHDRAWN = 'withdrawn';
    public const STATUS_CANCELLED = 'cancelled';

    public const DECISION_APPROVED = 'approved';
    public const DECISION_REJECTED = 'rejected';

    /** Champs de cotation soumis à validation, initial puis résiduel. */
    public const FIELDS = ['probability', 'impact', 'residual_probability', 'residual_impact'];

    /** Champs résiduels : la valeur vide (« À évaluer ») y est permise. */
    public const RESIDUAL_FIELDS = ['residual_probability', 'residual_impact'];

    public const MIN_STEPS = 1;
    public const MAX_STEPS = 5;

    /**
     * Modifications de cotation réellement demandées par une saisie : champ présent, valeur connue
     * de l'échelle configurée (vide permis pour le résiduel) et différente de la valeur en vigueur.
     * Une valeur hors échelle est ignorée ici comme dans le calcul du niveau (issue #706).
     *
     * @param array<string, mixed> $current ligne du risque
     * @param array<string, mixed> $input saisie
     * @param array<string, mixed> $probabilities clés des probabilités permises
     * @param array<string, mixed> $impacts clés des impacts permis
     * @return array<string, array{before: string, after: string}>
     */
    public static function changes(array $current, array $input, array $probabilities, array $impacts): array
    {
        $changes = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $input) || is_array($input[$field])) {
                continue;
            }
            $after = trim((string) $input[$field]);
            $allowed = str_ends_with($field, 'probability') ? $probabilities : $impacts;
            $isResidual = in_array($field, self::RESIDUAL_FIELDS, true);
            if (!array_key_exists($after, $allowed) && !($isResidual && $after === '')) {
                continue;
            }
            $before = trim((string) ($current[$field] ?? ''));
            if ($before !== $after) {
                $changes[$field] = ['before' => $before, 'after' => $after];
            }
        }

        return $changes;
    }

    /**
     * Groupes valideurs des étapes, dans l'ordre : identifiants positifs seulement. Un même groupe
     * peut revenir à deux étapes (deux personnes différentes du groupe valideront).
     *
     * @param array<mixed> $groups
     * @return list<int>
     */
    public static function sanitizeGroups(array $groups): array
    {
        $clean = [];
        foreach ($groups as $group) {
            if (is_numeric($group) && (int) $group > 0) {
                $clean[] = (int) $group;
            }
        }

        return array_slice($clean, 0, self::MAX_STEPS);
    }

    /** Nombre d'étapes reçu d'un formulaire, ramené entre MIN_STEPS et MAX_STEPS. */
    public static function sanitizeSteps(mixed $value): int
    {
        $steps = is_numeric($value) ? (int) $value : self::MIN_STEPS;

        return max(self::MIN_STEPS, min(self::MAX_STEPS, $steps));
    }

    /**
     * Groupes des $steps premières étapes d'un formulaire ; null si une de ces étapes n'a pas de
     * groupe (le réglage est alors refusé : une demande ne pourrait jamais aboutir).
     *
     * @param array<int|string, mixed> $groupsByStep groupe choisi pour chaque étape (clé 1, 2...)
     * @return list<int>|null
     */
    public static function stepGroups(int $steps, array $groupsByStep): ?array
    {
        $groups = [];
        for ($step = 1; $step <= self::sanitizeSteps($steps); $step++) {
            $group = $groupsByStep[$step] ?? 0;
            if (!is_numeric($group) || (int) $group <= 0) {
                return null;
            }
            $groups[] = (int) $group;
        }

        return $groups;
    }

    /**
     * La personne peut-elle trancher l'étape en cours ? Membre du groupe de l'étape, pas l'auteur de
     * la demande, et pas une personne qui a déjà validé une étape de cette demande.
     *
     * @param list<int> $previousDeciders personnes qui ont déjà validé une étape
     */
    public static function canDecide(
        int $usersId,
        int $requesterId,
        bool $isMemberOfStepGroup,
        array $previousDeciders
    ): bool {
        return $usersId > 0
            && $isMemberOfStepGroup
            && $usersId !== $requesterId
            && !in_array($usersId, $previousDeciders, true);
    }

    /**
     * État de la demande après une décision à l'étape $step sur $totalSteps.
     *
     * @return array{status: string, step: int, apply: bool}
     */
    public static function afterDecision(int $step, int $totalSteps, bool $approve): array
    {
        if (!$approve) {
            return ['status' => self::STATUS_REJECTED, 'step' => $step, 'apply' => false];
        }
        if ($step >= $totalSteps) {
            return ['status' => self::STATUS_APPROVED, 'step' => $totalSteps, 'apply' => true];
        }

        return ['status' => self::STATUS_PENDING, 'step' => $step + 1, 'apply' => false];
    }

    /** Un refus doit être motivé ; une validation peut l'être. */
    public static function isCommentValid(bool $approve, string $comment): bool
    {
        return $approve || trim($comment) !== '';
    }

    /**
     * Les valeurs demandées sont-elles encore sur l'échelle configurée ? Faux après un changement
     * de taille de la matrice (RiskScaleChange) : la demande est alors annulée, jamais appliquée.
     *
     * @param array<string, string> $after
     * @param array<string, mixed> $probabilities
     * @param array<string, mixed> $impacts
     */
    public static function fitsScale(array $after, array $probabilities, array $impacts): bool
    {
        foreach ($after as $field => $value) {
            $allowed = str_ends_with($field, 'probability') ? $probabilities : $impacts;
            if ($value === '' && in_array($field, self::RESIDUAL_FIELDS, true)) {
                continue;
            }
            if (!array_key_exists($value, $allowed)) {
                return false;
            }
        }

        return true;
    }

    public static function isOpen(string $status): bool
    {
        return $status === self::STATUS_PENDING;
    }
}
