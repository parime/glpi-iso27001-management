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

namespace GlpiPlugin\Grcmanager\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\Approval\AssessmentRules;

/**
 * Issue #1889 : règles de l'évaluation d'impact d'un système d'IA, sans dépendance à GLPI. Deux types :
 *
 * - KIND_FRIA : analyse d'impact sur les droits fondamentaux, article 27 du règlement (UE) 2024/1689,
 *   version consolidée du 27/07/2026 (CELEX 02024R1689-20260727), modifiée par le règlement (UE)
 *   2026/1744. Avant la première utilisation d'un système à haut risque de l'annexe III (point 2,
 *   infrastructures critiques, exclu), par les organismes de droit public, les entités privées qui
 *   fournissent des services publics et les déployeurs des systèmes de l'annexe III, points 5 b) et c)
 *   (solvabilité, assurance-vie et assurance maladie). Contenu : paragraphe 1, points a) à f). Mise à
 *   jour quand un élément change (paragraphe 2), notification à l'autorité de surveillance du marché
 *   (paragraphe 3), renvois possibles à l'AIPD (paragraphe 4). Application au 2/12/2027 (article 113,
 *   troisième alinéa, point c) i)).
 * - KIND_ISO : évaluation d'impact d'ISO/IEC 42001 (6.1.4, 8.4 et groupe A.5) : mêmes questions, plus la
 *   société et les mauvais usages. Questions rédigées par nous, aucun texte de la norme.
 *
 * Rien n'est conclu à la place de la personne : raison, conclusion et notification sont choisies par elle.
 */
final class AiImpactRules
{
    public const KIND_FRIA = 'fria';
    public const KIND_ISO = 'iso42001';

    /** Type => numéro de l'onglet de la fiche. */
    public const TABS = [self::KIND_FRIA => 1, self::KIND_ISO => 2];

    /** @var array<string, list<string>> étape => questions, toutes attendues pour l'approbation */
    public const QUESTIONS = [
        'use'      => ['process', 'period'],
        'people'   => ['groups', 'harms'],
        'society'  => ['society', 'misuse'],
        'measures' => ['oversight', 'response', 'governance'],
    ];

    /** Étape propre à ISO/IEC 42001. */
    public const ISO_STEP = 'society';

    /** Question => point de l'article 27, paragraphe 1. */
    public const POINTS = [
        'process' => 'a', 'period' => 'b', 'groups' => 'c', 'harms' => 'd', 'oversight' => 'e', 'response' => 'f',
        'governance' => 'f',
    ];

    /** Questions auxquelles une AIPD peut répondre (article 27, paragraphe 4). */
    public const DPIA_QUESTIONS = ['process', 'groups', 'harms', 'response'];

    /** L'AIPD ne traite que les données personnelles : une réponse reste attendue en plus du renvoi. */
    public const DPIA_NOT_ENOUGH = ['harms'];

    public const GROUND_NOT_CONCERNED = 'not_concerned';
    /** Raisons pour lesquelles l'article 27 impose l'analyse. */
    public const REQUIRED_GROUNDS = ['public_body', 'public_service', 'credit', 'insurance'];
    public const GROUNDS = [...self::REQUIRED_GROUNDS, 'voluntary', self::GROUND_NOT_CONCERNED];

    /** Droits de la Charte des droits fondamentaux de l'UE => articles. */
    public const RIGHTS = [
        'dignity' => '1', 'privacy' => '7, 8', 'expression' => '11', 'non_discrimination' => '21', 'children' => '24',
        'disability' => '26', 'work' => '31', 'social' => '34, 35', 'administration' => '41', 'remedy' => '47',
    ];

    public const CONCLUSION_NOT_ACCEPTABLE = 'not_acceptable';
    public const CONCLUSIONS = ['acceptable', 'conditions', self::CONCLUSION_NOT_ACCEPTABLE];

    /** Champs de la fiche sur lesquels porte l'évaluation. */
    public const TRACKED_FIELDS = [
        'org_role', 'risk_category', 'purpose', 'user_services', 'data_description', 'human_oversight',
    ];

    public const HINT_LIKELY = 'likely';
    public const HINT_UNCLASSIFIED = 'unclassified';
    public const HINT_NOT_REQUIRED = 'not_required';

    public const GAP_FRIA_MISSING = 'fria_missing';
    public const GAP_ISO_MISSING = 'iso_missing';
    public const GAP_NOT_ACCEPTABLE = 'not_acceptable';
    public const GAP_OUTDATED = 'outdated';

    public static function sanitizeKind(mixed $value): string
    {
        return $value === self::KIND_ISO ? self::KIND_ISO : self::KIND_FRIA;
    }

    /** @param list<string> $allowed */
    public static function choice(mixed $value, array $allowed): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : '';
    }

    /**
     * @param mixed        $value   Tableau du formulaire ou JSON enregistré.
     * @param list<string> $allowed
     * @return list<string> valeurs connues, sans doublon, dans l'ordre du catalogue
     */
    public static function choices(mixed $value, array $allowed): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $selected = is_array($decoded) ? array_filter($decoded, is_string(...)) : [];

        return array_values(array_intersect($allowed, $selected));
    }

    /** @return array<string, list<string>> étape => questions du type */
    public static function steps(string $kind): array
    {
        return $kind === self::KIND_ISO ? self::QUESTIONS : array_diff_key(self::QUESTIONS, [self::ISO_STEP => true]);
    }

    /** @return array<string, string> */
    public static function answers(mixed $value): array
    {
        return AssessmentRules::answers($value, array_merge(...array_values(self::QUESTIONS)));
    }

    /**
     * Ce qui manque pour approuver. « Pas concerné par l'article 27 » demande seulement ses motifs.
     *
     * @param array<string, mixed> $fields
     * @param bool $dpiaUsable AIPD approuvée du traitement lié, lisible par la personne
     * @return list<string> ground, ground_detail, use, people, society, measures, dpia, conclusion,
     *     conclusion_detail
     */
    public static function missingForApproval(array $fields, bool $dpiaUsable): array
    {
        $kind = self::sanitizeKind($fields['kind'] ?? '');
        $ground = self::choice($fields['ground'] ?? '', self::GROUNDS);
        $missing = [];
        if ($kind === self::KIND_FRIA) {
            if ($ground === '') {
                $missing[] = 'ground';
            }
            if (AssessmentRules::text($fields['ground_detail'] ?? '') === '') {
                $missing[] = 'ground_detail';
            }
            if ($ground === self::GROUND_NOT_CONCERNED) {
                return $missing;
            }
        }
        $answers = self::answers($fields['answers'] ?? '');
        $dpia = self::choices($fields['dpia_answers'] ?? '', self::DPIA_QUESTIONS);
        $covered = array_diff($dpia, self::DPIA_NOT_ENOUGH);
        foreach (self::steps($kind) as $step => $questions) {
            foreach ($questions as $question) {
                if ($answers[$question] === '' && !in_array($question, $covered, true)) {
                    $missing[] = $step;
                    break;
                }
            }
        }
        if ($dpia !== [] && !$dpiaUsable) {
            $missing[] = 'dpia';
        }
        if (self::choice($fields['conclusion'] ?? '', self::CONCLUSIONS) === '') {
            $missing[] = 'conclusion';
        }
        if (AssessmentRules::text($fields['conclusion_detail'] ?? '') === '') {
            $missing[] = 'conclusion_detail';
        }

        return $missing;
    }

    /**
     * Réponses proposées pour une évaluation à commencer : celles de l'autre type si elle existe, sinon ce
     * que dit déjà la fiche. Rien n'est enregistré sans la personne.
     *
     * @param array<string, mixed>      $system
     * @param array<string, mixed>|null $other
     * @return array<string, string>
     */
    public static function proposedAnswers(array $system, ?array $other): array
    {
        $answers = self::answers($other['answers'] ?? '');
        $fromSheet = [
            'process'   => trim(AssessmentRules::text($system['purpose'] ?? '') . "\n"
                . AssessmentRules::text($system['user_services'] ?? '')),
            'oversight' => AssessmentRules::text($system['human_oversight'] ?? ''),
        ];
        foreach ($fromSheet as $question => $text) {
            if ($answers[$question] === '') {
                $answers[$question] = $text;
            }
        }

        return $answers;
    }

    /**
     * Aide au choix de la raison, d'après le rôle et la catégorie : elle ne décide de rien.
     *
     * @param array<string, mixed> $system
     */
    public static function articleHint(array $system): string
    {
        $category = AiSystemRules::sanitizeCategory($system['risk_category'] ?? '');
        if (AiSystemRules::sanitizeRole($system['org_role'] ?? '') !== AiSystemRules::ROLE_DEPLOYER) {
            return self::HINT_NOT_REQUIRED;
        }

        return match ($category) {
            AiSystemRules::CATEGORY_HIGH => self::HINT_LIKELY,
            AiSystemRules::CATEGORY_NONE => self::HINT_UNCLASSIFIED,
            default                      => self::HINT_NOT_REQUIRED,
        };
    }

    /**
     * Évaluations attendues d'un système : à haut risque, celle de chaque référentiel activé ; l'analyse des
     * droits fondamentaux seulement d'un déployeur. « Pas concerné par l'article 27 » s'y approuve aussi.
     *
     * @param array<string, mixed> $system
     * @param list<string>         $enabledKinds
     * @return list<string>
     */
    public static function expectedKinds(array $system, array $enabledKinds): array
    {
        if (
            ($system['status'] ?? '') === AiSystemRules::STATUS_REFUSED
            || ($system['risk_category'] ?? '') !== AiSystemRules::CATEGORY_HIGH
        ) {
            return [];
        }
        $isDeployer = self::articleHint($system) === self::HINT_LIKELY;

        return array_values(array_filter(
            $enabledKinds,
            static fn (string $kind): bool => $kind === self::KIND_ISO || $isDeployer
        ));
    }

    /**
     * Écarts d'un système : évaluation attendue pas approuvée, conclusion défavorable, fiche modifiée
     * depuis l'approbation.
     *
     * @param array<string, mixed>                $system
     * @param array<string, array<string, mixed>> $assessments  type => évaluation
     * @param list<string>                        $enabledKinds
     * @return list<string>
     */
    public static function gaps(array $system, array $assessments, array $enabledKinds): array
    {
        if (($system['status'] ?? '') === AiSystemRules::STATUS_REFUSED) {
            return [];
        }
        $expected = self::expectedKinds($system, $enabledKinds);
        $gaps = [];
        foreach ($enabledKinds as $kind) {
            $assessment = $assessments[$kind] ?? [];
            if (($assessment['status'] ?? '') !== AssessmentRules::STATUS_APPROVED) {
                if (in_array($kind, $expected, true)) {
                    $gaps[] = $kind === self::KIND_FRIA ? self::GAP_FRIA_MISSING : self::GAP_ISO_MISSING;
                }
                continue;
            }
            if (
                ($assessment['conclusion'] ?? '') === self::CONCLUSION_NOT_ACCEPTABLE
                && !self::isNotConcerned($assessment)
            ) {
                $gaps[] = self::GAP_NOT_ACCEPTABLE;
            }
            if (self::changedFields($assessment['system_state'] ?? '', $system) !== []) {
                $gaps[] = self::GAP_OUTDATED;
            }
        }

        return array_values(array_unique($gaps));
    }

    /** @param array<string, mixed> $assessment */
    public static function isNotConcerned(array $assessment): bool
    {
        return ($assessment['kind'] ?? '') === self::KIND_FRIA
            && ($assessment['ground'] ?? '') === self::GROUND_NOT_CONCERNED;
    }

    /**
     * L'article 27, paragraphe 3, demande-t-il de notifier cette analyse, une fois approuvée ?
     *
     * @param array<string, mixed> $assessment
     */
    public static function isNotifiable(array $assessment): bool
    {
        return ($assessment['kind'] ?? '') === self::KIND_FRIA
            && ($assessment['status'] ?? '') === AssessmentRules::STATUS_APPROVED
            && in_array($assessment['ground'] ?? '', self::REQUIRED_GROUNDS, true);
    }

    /** Date de notification au plus tard aujourd'hui, null si elle n'est pas valable. */
    public static function notificationDate(mixed $value, string $today): ?string
    {
        $date = AiSystemRules::sanitizeDate($value);

        return $date !== null && $date <= $today ? $date : null;
    }

    /**
     * @param array<string, mixed> $system
     * @return array<string, string>
     */
    public static function systemState(array $system): array
    {
        return AssessmentRules::state($system, self::TRACKED_FIELDS);
    }

    /**
     * @param array<string, mixed> $system
     * @return list<string>
     */
    public static function changedFields(mixed $state, array $system): array
    {
        return AssessmentRules::changed($state, $system, self::TRACKED_FIELDS);
    }
}
