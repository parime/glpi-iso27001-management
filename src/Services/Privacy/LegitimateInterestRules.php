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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

/**
 * Issue #1898 : règles de l'analyse d'intérêt légitime (RGPD, article 6.1.f), sans dépendance à GLPI.
 * Trois étapes cumulatives (finalité, nécessité, mise en balance), questions rédigées par nous.
 * Rien n'est conclu à la place de la personne : la conclusion est toujours choisie par elle.
 *
 * Sources :
 * - EDPB, lignes directrices 1/2024 sur l'article 6.1.f, version 2.0 (EDPB_SOURCE) ;
 * - CNIL, « L'intérêt légitime : comment fonder un traitement sur cette base légale ? » (CNIL_SOURCE).
 */
final class LegitimateInterestRules
{
    public const EDPB_SOURCE = 'https://www.edpb.europa.eu/documents/guideline/'
        . 'guidelines-12024-on-processing-of-personal-data-based-on-article-61f-gdpr_en';
    public const CNIL_SOURCE = 'https://www.cnil.fr/fr/les-bases-legales/interet-legitime';

    public const LEGAL_BASIS = 'legitimate_interests';

    /** @var array<string, list<string>> étape => questions, toutes attendues pour l'approbation */
    public const QUESTIONS = [
        'purpose'   => ['interest', 'lawfulness', 'benefit'],
        'necessity' => ['effectiveness', 'alternatives', 'minimisation'],
        'balancing' => ['expectations', 'impact', 'objection'],
    ];

    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';

    public const CONCLUSION_VALID = 'valid';
    public const CONCLUSION_SAFEGUARDS = 'valid_with_safeguards';
    public const CONCLUSION_NOT_VALID = 'not_valid';
    public const CONCLUSIONS = [self::CONCLUSION_VALID, self::CONCLUSION_SAFEGUARDS, self::CONCLUSION_NOT_VALID];

    /**
     * Champs du traitement sur lesquels porte l'analyse. La date de revue, le commentaire ou le statut de
     * l'AIPD ne la remettent pas en cause.
     */
    public const TRACKED_FIELDS = [
        'purpose', 'sub_purposes', 'legal_basis_detail', 'data_subjects', 'data_categories', 'sensitive_data',
        'data_details', 'recipients', 'transfers_outside_eu', 'transfer_countries', 'retention_period',
        'security_measures',
    ];

    public const GAP_MISSING = 'lia_missing';
    public const GAP_NOT_VALID = 'lia_not_valid';
    public const GAP_OUTDATED = 'lia_outdated';

    /**
     * @param mixed $value Tableau du formulaire ou JSON enregistré.
     * @return array<string, string> question connue => réponse (vide si absente)
     */
    public static function normalizeAnswers(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $decoded = is_array($decoded) ? $decoded : [];
        $answers = [];
        foreach (array_merge(...array_values(self::QUESTIONS)) as $question) {
            $answer = $decoded[$question] ?? '';
            $answers[$question] = is_scalar($answer) ? self::text($answer) : '';
        }

        return $answers;
    }

    public static function encodeAnswers(mixed $value): string
    {
        return (string) json_encode(self::normalizeAnswers($value), JSON_UNESCAPED_UNICODE);
    }

    /** Conclusion connue, ou chaîne vide (pas encore choisie). */
    public static function normalizeConclusion(mixed $value): string
    {
        return is_string($value) && in_array($value, self::CONCLUSIONS, true) ? $value : '';
    }

    /**
     * Le traitement demande-t-il une analyse ? Base « intérêts légitimes », pas terminé, et l'organisme
     * n'est pas simple sous-traitant (l'analyse revient alors au responsable de traitement).
     *
     * @param array<string, mixed> $activity
     */
    public static function isConcerned(array $activity): bool
    {
        return ($activity['legal_basis'] ?? '') === self::LEGAL_BASIS
            && ($activity['status'] ?? '') !== 'archived'
            && ($activity['role'] ?? '') !== 'processor';
    }

    /**
     * Ce qui manque pour approuver. L'avis du DPO est recommandé mais n'empêche pas l'approbation : tous
     * les organismes n'ont pas de DPO.
     *
     * @param array<string, mixed> $fields
     * @return list<string> purpose, necessity, balancing, safeguards, conclusion, conclusion_detail
     */
    public static function missingForApproval(array $fields): array
    {
        $answers = self::normalizeAnswers($fields['answers'] ?? '');
        $missing = [];
        foreach (self::QUESTIONS as $step => $questions) {
            foreach ($questions as $question) {
                if ($answers[$question] === '') {
                    $missing[] = $step;
                    break;
                }
            }
        }
        $conclusion = self::normalizeConclusion($fields['conclusion'] ?? '');
        if ($conclusion === self::CONCLUSION_SAFEGUARDS && self::text($fields['safeguards'] ?? '') === '') {
            $missing[] = 'safeguards';
        }
        if ($conclusion === '') {
            $missing[] = 'conclusion';
        }
        if (self::text($fields['conclusion_detail'] ?? '') === '') {
            $missing[] = 'conclusion_detail';
        }

        return $missing;
    }

    /**
     * Empreinte de chaque champ suivi du traitement, gardée à l'approbation : elle dit quel champ a changé
     * depuis, sans recopier son contenu.
     *
     * @param array<string, mixed> $activity
     * @return array<string, string>
     */
    public static function activityState(array $activity): array
    {
        $state = [];
        foreach (self::TRACKED_FIELDS as $field) {
            $value = self::text($activity[$field] ?? '');
            // Liste vide : NULL, chaîne vide et « [] » se valent.
            $state[$field] = hash('sha256', $value === '[]' ? '' : $value);
        }

        return $state;
    }

    /**
     * Champs du traitement modifiés depuis l'approbation.
     *
     * @param mixed                $state    JSON enregistré à l'approbation
     * @param array<string, mixed> $activity
     * @return list<string>
     */
    public static function changedFields(mixed $state, array $activity): array
    {
        $before = is_string($state) ? json_decode($state, true) : $state;
        if (!is_array($before)) {
            return [];
        }
        $changed = [];
        foreach (self::activityState($activity) as $field => $hash) {
            if (isset($before[$field]) && $before[$field] !== $hash) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /**
     * Écarts d'un traitement fondé sur l'intérêt légitime.
     *
     * @param array<string, mixed>      $activity
     * @param array<string, mixed>|null $assessment
     * @return list<string>
     */
    public static function gaps(array $activity, ?array $assessment): array
    {
        if (!self::isConcerned($activity)) {
            return [];
        }
        if ($assessment === null || ($assessment['status'] ?? '') !== self::STATUS_APPROVED) {
            return [self::GAP_MISSING];
        }
        $gaps = [];
        if (($assessment['conclusion'] ?? '') === self::CONCLUSION_NOT_VALID) {
            $gaps[] = self::GAP_NOT_VALID;
        }
        if (self::changedFields($assessment['activity_state'] ?? '', $activity) !== []) {
            $gaps[] = self::GAP_OUTDATED;
        }

        return $gaps;
    }

    /**
     * Points d'attention tirés de la fiche, affichés pour aider : ils ne décident de rien.
     *
     * @param array<string, mixed> $activity
     * @return list<string> minors, employees, sensitive
     */
    public static function watchPoints(array $activity): array
    {
        $subjects = ProcessingActivityRules::decodeList(
            $activity['data_subjects'] ?? '',
            ProcessingActivityRules::DATA_SUBJECTS
        );
        $points = array_values(array_intersect(['minors', 'employees'], $subjects));
        $sensitive = ProcessingActivityRules::decodeList(
            $activity['sensitive_data'] ?? '',
            ProcessingActivityRules::SENSITIVE_DATA
        );

        return $sensitive === [] ? $points : [...$points, 'sensitive'];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim(str_replace(["\r\n", "\r"], "\n", (string) $value)) : '';
    }
}
