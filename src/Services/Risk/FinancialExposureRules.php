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
 * Issue #541 : estimation financière prospective d'un risque (facultative), règles de calcul sans
 * base de données ni session.
 *
 * Saisie : fréquence annuelle estimée des événements de perte et fourchette de perte par
 * événement (minimum, probable, maximum), avant traitement puis, au choix, après traitement.
 *
 * Calcul, affiché et expliqué à l'écran :
 * - perte par événement = moyenne PERT (minimum + 4 x probable + maximum) / 6, l'estimation à trois
 *   points d'usage courant (PERT, et les estimations calibrées « minimum, plus probable, maximum »
 *   de la méthode FAIR, The Open Group, norme O-RA) ;
 * - perte annuelle estimée = fréquence annuelle x perte par événement (fréquence des événements de
 *   perte x ampleur de la perte, découpage de FAIR) ;
 * - perte évitée par le traitement = perte annuelle avant - perte annuelle après ;
 * - retour sur investissement d'une action (ROSI de l'ENISA, « Introduction to Return on Security
 *   Investment », 2012) = (perte annuelle évitée par l'action - coût) / coût, où la perte évitée par
 *   l'action est la part de la réduction qu'on lui attribue (pourcentage saisi) ; délai de
 *   rentabilisation = coût / perte évitée par an.
 *
 * Valeurs absentes : un minimum ou un maximum vide vaut le montant probable ; une valeur après
 * traitement vide reprend celle d'avant traitement ; sans aucune valeur après traitement, la perte
 * après traitement n'est pas estimée. Rien ne modifie la cotation qualitative (probabilité x impact).
 */
final class FinancialExposureRules
{
    /** Plus grand montant enregistrable (decimal(14,2)). */
    public const AMOUNT_MAX = 999999999999.99;

    /** Plus grande fréquence annuelle acceptée (plus d'une fois par heure n'a pas de sens ici). */
    public const FREQUENCY_MAX = 10000.0;

    /** Champs saisis, avant traitement. */
    public const BEFORE_FIELDS = ['financial_frequency', 'financial_loss_min', 'financial_loss_likely',
        'financial_loss_max'];

    /** Champs saisis, après traitement. */
    public const AFTER_FIELDS = ['financial_residual_frequency', 'financial_residual_loss_min',
        'financial_residual_loss_likely', 'financial_residual_loss_max'];

    /** Résultats enregistrés pour trier et filtrer le registre, jamais saisis. */
    public const COMPUTED_FIELDS = ['financial_ale', 'financial_residual_ale'];

    public const ERROR_INVALID = 'invalid';
    public const ERROR_NEGATIVE = 'negative';
    public const ERROR_TOO_LARGE = 'too_large';
    public const ERROR_INCOMPLETE = 'incomplete';
    public const ERROR_ORDER = 'order';
    public const ERROR_RESIDUAL_ORDER = 'residual_order';
    public const ERROR_RESIDUAL_WITHOUT_ESTIMATE = 'residual_without_estimate';
    public const ERROR_SHARES_OVER_100 = 'shares_over_100';
    public const ERROR_SHARE_RANGE = 'share_range';

    /**
     * @return list<string>
     */
    public static function inputFields(): array
    {
        return array_merge(self::BEFORE_FIELDS, self::AFTER_FIELDS);
    }

    /**
     * Nombre saisi : vide = null ; virgule ou point décimal, espaces ignorés.
     *
     * @return array{0: float|null, 1: string|null} valeur, code d'erreur
     */
    public static function parseNumber(mixed $value, float $max): array
    {
        if ($value === null) {
            return [null, null];
        }
        if (is_string($value)) {
            $value = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($value));
            if ($value === '') {
                return [null, null];
            }
        }
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return [null, self::ERROR_INVALID];
        }
        $number = (float) $value;
        if (!is_finite($number)) {
            return [null, self::ERROR_INVALID];
        }
        if ($number < 0) {
            return [null, self::ERROR_NEGATIVE];
        }
        if ($number > $max) {
            return [null, self::ERROR_TOO_LARGE];
        }

        return [round($number, 4), null];
    }

    /**
     * Valide et normalise l'estimation saisie (les huit champs, présents ou non).
     *
     * @param array<string, mixed> $input
     *
     * @return array{values: array<string, float|null>, errors: list<string>}
     */
    public static function normalize(array $input): array
    {
        $values = [];
        $errors = [];
        foreach (self::inputFields() as $field) {
            $isFrequency = str_ends_with($field, 'frequency');
            [$value, $error] = self::parseNumber(
                $input[$field] ?? null,
                $isFrequency ? self::FREQUENCY_MAX : self::AMOUNT_MAX
            );
            if ($error !== null) {
                $errors[] = $error;
            }
            $values[$field] = $value === null ? null : round($value, $isFrequency ? 4 : 2);
        }
        if ($errors !== []) {
            return ['values' => $values, 'errors' => array_values(array_unique($errors))];
        }

        $before = self::effectiveBefore($values);
        $hasBefore = self::anySet($values, self::BEFORE_FIELDS);
        if ($hasBefore && $before === null) {
            $errors[] = self::ERROR_INCOMPLETE;
        } elseif ($before !== null && !self::ordered($before)) {
            $errors[] = self::ERROR_ORDER;
        }
        if (self::anySet($values, self::AFTER_FIELDS)) {
            if (!$hasBefore) {
                $errors[] = self::ERROR_RESIDUAL_WITHOUT_ESTIMATE;
            } elseif ($before !== null) {
                $after = self::effectiveAfter($values, $before);
                if ($after !== null && !self::ordered($after)) {
                    $errors[] = self::ERROR_RESIDUAL_ORDER;
                }
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * @param array<string, float|null> $values
     * @param list<string>              $fields
     */
    private static function anySet(array $values, array $fields): bool
    {
        foreach ($fields as $field) {
            if (($values[$field] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{frequency: float, min: float, likely: float, max: float} $estimate
     */
    private static function ordered(array $estimate): bool
    {
        return $estimate['min'] <= $estimate['likely'] && $estimate['likely'] <= $estimate['max'];
    }

    /**
     * Estimation avant traitement utilisable : fréquence et montant probable indispensables, minimum
     * et maximum vides remplacés par le montant probable. Null si incomplète.
     *
     * @param array<string, mixed> $values
     *
     * @return array{frequency: float, min: float, likely: float, max: float}|null
     */
    public static function effectiveBefore(array $values): ?array
    {
        $frequency = self::number($values['financial_frequency'] ?? null);
        $likely = self::number($values['financial_loss_likely'] ?? null);
        if ($frequency === null || $likely === null) {
            return null;
        }

        return [
            'frequency' => $frequency,
            'min'       => self::number($values['financial_loss_min'] ?? null) ?? $likely,
            'likely'    => $likely,
            'max'       => self::number($values['financial_loss_max'] ?? null) ?? $likely,
        ];
    }

    /**
     * Estimation après traitement : chaque valeur vide reprend celle d'avant traitement ; null sans
     * aucune valeur après traitement (non estimée).
     *
     * @param array<string, mixed>                                            $values
     * @param array{frequency: float, min: float, likely: float, max: float} $before
     *
     * @return array{frequency: float, min: float, likely: float, max: float}|null
     */
    public static function effectiveAfter(array $values, array $before): ?array
    {
        $frequency = self::number($values['financial_residual_frequency'] ?? null);
        $min = self::number($values['financial_residual_loss_min'] ?? null);
        $likely = self::number($values['financial_residual_loss_likely'] ?? null);
        $max = self::number($values['financial_residual_loss_max'] ?? null);
        if ($frequency === null && $min === null && $likely === null && $max === null) {
            return null;
        }
        $likely ??= $before['likely'];

        return [
            'frequency' => $frequency ?? $before['frequency'],
            'min'       => $min ?? min($before['min'], $likely),
            'likely'    => $likely,
            'max'       => $max ?? max($before['max'], $likely),
        ];
    }

    private static function number(mixed $value): ?float
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    /**
     * Moyenne PERT d'une estimation à trois points.
     */
    public static function pert(float $min, float $likely, float $max): float
    {
        return ($min + 4 * $likely + $max) / 6;
    }

    /**
     * Pertes annuelles estimées avant et après traitement, et perte évitée.
     *
     * @param array<string, mixed> $values champs enregistrés ou saisis
     *
     * @return array{before: array{frequency: float, min: float, likely: float, max: float}|null,
     *     after: array{frequency: float, min: float, likely: float, max: float}|null,
     *     per_event_before: float|null, per_event_after: float|null,
     *     ale_before: float|null, ale_after: float|null, avoided: float|null}
     */
    public static function compute(array $values): array
    {
        $before = self::effectiveBefore($values);
        $after = $before !== null ? self::effectiveAfter($values, $before) : null;
        $perEventBefore = null;
        $aleBefore = null;
        if ($before !== null) {
            $perEventBefore = self::pert($before['min'], $before['likely'], $before['max']);
            $aleBefore = self::money($before['frequency'] * $perEventBefore);
        }
        $perEventAfter = null;
        $aleAfter = null;
        if ($after !== null) {
            $perEventAfter = self::pert($after['min'], $after['likely'], $after['max']);
            $aleAfter = self::money($after['frequency'] * $perEventAfter);
        }

        return [
            'before'           => $before,
            'after'            => $after,
            'per_event_before' => $perEventBefore !== null ? self::money($perEventBefore) : null,
            'per_event_after'  => $perEventAfter !== null ? self::money($perEventAfter) : null,
            'ale_before'       => $aleBefore,
            'ale_after'        => $aleAfter,
            'avoided'          => $aleBefore !== null && $aleAfter !== null ? round($aleBefore - $aleAfter, 2) : null,
        ];
    }

    private static function money(float $value): float
    {
        return round(min(self::AMOUNT_MAX, $value), 2);
    }

    /**
     * Part de la réduction attribuée à une action, en pourcentage : vide = null.
     *
     * @return array{0: float|null, 1: string|null}
     */
    public static function parseShare(mixed $value): array
    {
        [$share, $error] = self::parseNumber($value, 100.0);
        if ($error === self::ERROR_TOO_LARGE) {
            return [null, self::ERROR_SHARE_RANGE];
        }

        return [$share === null ? null : round($share, 2), $error];
    }

    /**
     * Les parts attribuées aux actions d'un même risque ne dépassent pas 100 %.
     *
     * @param list<float|null> $shares
     */
    public static function sharesWithinTotal(array $shares): bool
    {
        return array_sum(array_map(static fn(?float $share): float => $share ?? 0.0, $shares)) <= 100.0001;
    }

    /**
     * Retour sur investissement d'une action chiffrée (ou du plan entier).
     *
     * @return array{avoided: float|null, net: float|null, rosi: float|null, payback_months: float|null}
     *     avoided : perte évitée par an attribuée ; net : avoided - coût ; rosi : ratio (0.5 = 50 %) ;
     *     payback_months : délai de rentabilisation en mois (null sans perte évitée)
     */
    public static function actionReturn(?float $cost, ?float $riskAvoided, ?float $share): array
    {
        $avoided = $riskAvoided !== null && $share !== null ? round($riskAvoided * $share / 100, 2) : null;

        return self::returnOn($cost, $avoided);
    }

    /**
     * @return array{avoided: float|null, net: float|null, rosi: float|null, payback_months: float|null}
     */
    public static function returnOn(?float $cost, ?float $avoided): array
    {
        $result = ['avoided' => $avoided, 'net' => null, 'rosi' => null, 'payback_months' => null];
        if ($cost === null || $avoided === null) {
            return $result;
        }
        $result['net'] = round($avoided - $cost, 2);
        if ($cost > 0) {
            $result['rosi'] = round(($avoided - $cost) / $cost, 4);
        }
        if ($avoided > 0) {
            $result['payback_months'] = round($cost / $avoided * 12, 1);
        }

        return $result;
    }
}
