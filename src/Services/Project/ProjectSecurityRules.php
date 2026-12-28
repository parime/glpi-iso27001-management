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

namespace GlpiPlugin\Grcmanager\Services\Project;

use GlpiPlugin\Grcmanager\Services\Classification\ClassificationLevels;

/**
 * Issue #1868 : règles de la sécurité dans les projets (mesure A.5.8), en PHP pur (ni base, ni session,
 * ni traduction) pour être testées seules.
 *
 * - Un questionnaire court donne le niveau de sécurité du projet : le plus haut des niveaux apportés
 *   par ses réponses (aucun, léger, complet).
 * - Le niveau fixe les jalons à viser : aucun, cadrage et mise en service (léger), ou les trois (complet).
 * - Chaque exigence s'applique à partir d'un niveau, ou quand une question reçoit « oui » ; elle est à
 *   satisfaire avant un jalon (le suivant quand le sien n'est pas demandé par le niveau).
 * - Les visas se donnent dans l'ordre. Un visa sans réserve est refusé tant qu'une exigence du jalon
 *   n'est pas satisfaite ; un visa avec réserves et un refus exigent un motif.
 */
final class ProjectSecurityRules
{
    public const LEVEL_NONE = 'none';
    public const LEVEL_LIGHT = 'light';
    public const LEVEL_FULL = 'full';

    /** Du plus bas au plus haut. */
    public const LEVELS = [self::LEVEL_NONE, self::LEVEL_LIGHT, self::LEVEL_FULL];

    public const YES = 'yes';
    public const NO = 'no';

    /** Question à choix (niveau de classification #26) ; toutes les autres se répondent par oui ou non. */
    public const QUESTION_CLASSIFICATION = 'data_classification';
    public const QUESTION_PERSONAL_DATA = 'personal_data';
    public const QUESTION_NEW_SUPPLIER = 'new_supplier';
    public const QUESTION_ONLINE_SERVICE = 'online_service';
    public const QUESTION_INTERNET = 'internet_exposed';
    public const QUESTION_CONTINUITY = 'continuity';
    public const QUESTION_PREMISES = 'premises';

    public const GATE_FRAMING = 'framing';
    public const GATE_DESIGN = 'design';
    public const GATE_GO_LIVE = 'go_live';

    /** Dans l'ordre du projet. */
    public const GATES = [self::GATE_FRAMING, self::GATE_DESIGN, self::GATE_GO_LIVE];

    public const DECISION_APPROVED = 'approved';
    public const DECISION_RESERVED = 'approved_reserved';
    public const DECISION_REJECTED = 'rejected';
    public const DECISION_REOPENED = 'reopened';

    /** Décisions proposées ; la réouverture a son propre bouton. */
    public const DECISIONS = [self::DECISION_APPROVED, self::DECISION_RESERVED, self::DECISION_REJECTED];

    public const REFUSED_NOT_QUALIFIED = 'not_qualified';
    public const REFUSED_GATE = 'gate';
    public const REFUSED_ORDER = 'order';
    public const REFUSED_ALREADY = 'already';
    public const REFUSED_DECISION = 'decision';
    public const REFUSED_REQUIREMENTS = 'requirements';
    public const REFUSED_REASON = 'reason';

    /** États d'un projet pour la preuve de la mesure. */
    public const STATE_NOT_QUALIFIED = 'not_qualified';
    public const STATE_NOT_NEEDED = 'not_needed';
    public const STATE_IN_PROGRESS = 'in_progress';
    public const STATE_APPROVED = 'approved';
    public const STATE_APPROVED_LATE = 'approved_late';
    public const STATE_MISSING = 'missing';

    /** Clé d'un élément ajouté par l'administrateur (question ou exigence). */
    public const CUSTOM_PREFIX = 'custom_';
    public const MAX_CUSTOM = 20;
    public const MAX_LABEL = 250;

    /** « when » d'une exigence déclenchée par une question. */
    public const WHEN_QUESTION = 'question:';

    /**
     * Questionnaire d'origine : clé => niveau apporté par un « oui ». La classification apporte le sien
     * (classificationLevel()).
     *
     * @return array<string, string>
     */
    public static function builtinQuestions(): array
    {
        return [
            self::QUESTION_CLASSIFICATION => '',
            self::QUESTION_PERSONAL_DATA  => self::LEVEL_LIGHT,
            self::QUESTION_NEW_SUPPLIER   => self::LEVEL_LIGHT,
            self::QUESTION_ONLINE_SERVICE => self::LEVEL_LIGHT,
            self::QUESTION_INTERNET       => self::LEVEL_FULL,
            self::QUESTION_CONTINUITY     => self::LEVEL_FULL,
            self::QUESTION_PREMISES       => self::LEVEL_LIGHT,
        ];
    }

    /**
     * Exigences d'origine : clé => [condition, jalon].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function builtinRequirements(): array
    {
        return [
            'security_contact'    => [self::LEVEL_LIGHT, self::GATE_FRAMING],
            'risk_assessment'     => [self::LEVEL_LIGHT, self::GATE_FRAMING],
            'supplier_assessment' => [self::WHEN_QUESTION . self::QUESTION_NEW_SUPPLIER, self::GATE_DESIGN],
            'service_approval'    => [self::WHEN_QUESTION . self::QUESTION_ONLINE_SERVICE, self::GATE_DESIGN],
            'dpia'                => [self::WHEN_QUESTION . self::QUESTION_PERSONAL_DATA, self::GATE_DESIGN],
            'premises'            => [self::WHEN_QUESTION . self::QUESTION_PREMISES, self::GATE_DESIGN],
            'access_design'       => [self::LEVEL_FULL, self::GATE_DESIGN],
            'hardening'           => [self::LEVEL_FULL, self::GATE_GO_LIVE],
            'security_test'       => [self::WHEN_QUESTION . self::QUESTION_INTERNET, self::GATE_GO_LIVE],
            'recovery_test'       => [self::WHEN_QUESTION . self::QUESTION_CONTINUITY, self::GATE_GO_LIVE],
            'go_live_check'       => [self::LEVEL_LIGHT, self::GATE_GO_LIVE],
        ];
    }

    public static function level(mixed $value): string
    {
        return is_string($value) && in_array($value, self::LEVELS, true) ? $value : self::LEVEL_NONE;
    }

    private static function rank(string $level): int
    {
        return (int) array_search($level, self::LEVELS, true);
    }

    public static function classificationLevel(string $classification): string
    {
        return match ($classification) {
            ClassificationLevels::HIGH   => self::LEVEL_FULL,
            ClassificationLevels::MEDIUM => self::LEVEL_LIGHT,
            default                      => self::LEVEL_NONE,
        };
    }

    // ------------------------------------------------------------------ Réglages.

    /**
     * Questions réglées par l'administrateur, à partir du JSON enregistré ou du formulaire. Les questions
     * d'origine sont toujours présentes (désactivables), les questions ajoutées gardent leur clé ; une
     * question ajoutée sans texte disparaît.
     *
     * @return array<string, array{label: string, level: string, active: bool}> label vide : texte d'origine
     */
    public static function questions(mixed $stored): array
    {
        $stored = self::decode($stored);
        $questions = [];
        foreach (self::builtinQuestions() as $key => $level) {
            $row = is_array($stored[$key] ?? null) ? $stored[$key] : null;
            $questions[$key] = [
                'label'  => self::label($row['label'] ?? ''),
                'level'  => $level === '' || $row === null || !isset($row['level'])
                    ? $level : self::level($row['level']),
                'active' => $row === null || !empty($row['active']),
            ];
        }
        foreach (self::customRows($stored) as $key => $row) {
            $questions[$key] = [
                'label'  => self::label($row['label'] ?? ''),
                'level'  => self::level($row['level'] ?? ''),
                'active' => !empty($row['active']),
            ];
        }

        return $questions;
    }

    /**
     * Exigences réglées par l'administrateur (même principe que questions()).
     *
     * @param array<string, array{label: string, level: string, active: bool}> $questions
     * @return array<string, array{label: string, when: string, gate: string, active: bool}>
     */
    public static function requirements(mixed $stored, array $questions): array
    {
        $stored = self::decode($stored);
        $requirements = [];
        foreach (self::builtinRequirements() as $key => [$when, $gate]) {
            $row = is_array($stored[$key] ?? null) ? $stored[$key] : null;
            $requirements[$key] = [
                'label'  => self::label($row['label'] ?? ''),
                'when'   => self::when($row['when'] ?? '', $questions) ?? $when,
                'gate'   => self::gate($row['gate'] ?? '') ?? $gate,
                'active' => $row === null || !empty($row['active']),
            ];
        }
        foreach (self::customRows($stored) as $key => $row) {
            $requirements[$key] = [
                'label'  => self::label($row['label'] ?? ''),
                'when'   => self::when($row['when'] ?? '', $questions) ?? self::LEVEL_LIGHT,
                'gate'   => self::gate($row['gate'] ?? '') ?? self::GATE_GO_LIVE,
                'active' => !empty($row['active']),
            ];
        }

        return $requirements;
    }

    /**
     * Types de projet soumis : null, tous ; sinon identifiants choisis (0 : projets sans type).
     *
     * @return list<int>|null
     */
    public static function types(mixed $stored): ?array
    {
        if (is_string($stored)) {
            $stored = json_decode($stored, true);
        }
        if (!is_array($stored)) {
            return null;
        }
        $ids = [];
        foreach ($stored as $id) {
            if (is_numeric($id) && (int) $id >= 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        sort($ids);

        return $ids;
    }

    /** @param list<int>|null $types */
    public static function inScope(int $typeId, ?array $types): bool
    {
        return $types === null || in_array($typeId, $types, true);
    }

    /** @return array<mixed> */
    private static function decode(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    private static function label(mixed $value): string
    {
        return is_scalar($value) ? mb_substr(trim((string) $value), 0, self::MAX_LABEL) : '';
    }

    /**
     * @param array<mixed> $stored
     * @return array<string, array<mixed>>
     */
    private static function customRows(array $stored): array
    {
        $rows = [];
        foreach ($stored as $key => $row) {
            if (
                is_string($key) && preg_match('/^' . self::CUSTOM_PREFIX . '[a-z0-9]{1,16}$/', $key) === 1
                && is_array($row) && self::label($row['label'] ?? '') !== '' && count($rows) < self::MAX_CUSTOM
            ) {
                $rows[$key] = $row;
            }
        }

        return $rows;
    }

    /**
     * Condition connue d'une exigence, null sinon : niveau léger ou complet, ou question existante à
     * réponse oui/non.
     *
     * @param array<string, array{label: string, level: string, active: bool}> $questions
     */
    private static function when(mixed $value, array $questions): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        if (in_array($value, [self::LEVEL_LIGHT, self::LEVEL_FULL], true)) {
            return $value;
        }
        $question = self::triggerQuestion($value);

        return $question !== '' && $question !== self::QUESTION_CLASSIFICATION && isset($questions[$question])
            ? $value : null;
    }

    private static function triggerQuestion(string $when): string
    {
        return str_starts_with($when, self::WHEN_QUESTION) ? substr($when, strlen(self::WHEN_QUESTION)) : '';
    }

    public static function gate(mixed $value): ?string
    {
        return is_string($value) && in_array($value, self::GATES, true) ? $value : null;
    }

    // ------------------------------------------------------------------ Qualification.

    /**
     * Réponses valides aux questions actives ; une réponse absente ou inconnue n'est pas retenue.
     *
     * @param array<string, array{label: string, level: string, active: bool}> $questions
     * @return array<string, string>
     */
    public static function answers(mixed $input, array $questions): array
    {
        $input = self::decode($input);
        $answers = [];
        foreach ($questions as $key => $question) {
            $value = $input[$key] ?? null;
            $allowed = $key === self::QUESTION_CLASSIFICATION ? ClassificationLevels::ALLOWED : [self::YES, self::NO];
            if ($question['active'] && is_string($value) && in_array($value, $allowed, true)) {
                $answers[$key] = $value;
            }
        }

        return $answers;
    }

    /**
     * Questions actives restées sans réponse : la qualification est refusée tant qu'il en reste.
     *
     * @param array<string, string> $answers
     * @param array<string, array{label: string, level: string, active: bool}> $questions
     * @return list<string>
     */
    public static function unanswered(array $answers, array $questions): array
    {
        $active = array_filter($questions, static fn (array $question): bool => $question['active']);

        return array_values(array_diff(array_keys($active), array_keys($answers)));
    }

    /**
     * Niveau de sécurité du projet : le plus haut des niveaux apportés par les réponses.
     *
     * @param array<string, string> $answers
     * @param array<string, array{label: string, level: string, active: bool}> $questions
     */
    public static function computeLevel(array $answers, array $questions): string
    {
        $level = self::LEVEL_NONE;
        foreach ($answers as $key => $answer) {
            if (!isset($questions[$key]) || !$questions[$key]['active']) {
                continue;
            }
            $brought = match (true) {
                $key === self::QUESTION_CLASSIFICATION => self::classificationLevel($answer),
                $answer === self::YES                  => self::level($questions[$key]['level']),
                default                                => self::LEVEL_NONE,
            };
            if (self::rank($brought) > self::rank($level)) {
                $level = $brought;
            }
        }

        return $level;
    }

    /** @return list<string> jalons demandés par un niveau */
    public static function gatesFor(string $level): array
    {
        return match ($level) {
            self::LEVEL_FULL  => self::GATES,
            self::LEVEL_LIGHT => [self::GATE_FRAMING, self::GATE_GO_LIVE],
            default           => [],
        };
    }

    /**
     * Exigences qui s'appliquent au projet : clé => jalon avant lequel la satisfaire. Aucune au niveau
     * « aucun ».
     *
     * @param array<string, string> $answers
     * @param array<string, array{label: string, when: string, gate: string, active: bool}> $requirements
     * @return array<string, string>
     */
    public static function applicable(string $level, array $answers, array $requirements): array
    {
        $gates = self::gatesFor($level);
        if ($gates === []) {
            return [];
        }
        $applicable = [];
        foreach ($requirements as $key => $requirement) {
            $question = self::triggerQuestion($requirement['when']);
            $applies = $question !== ''
                ? ($answers[$question] ?? '') === self::YES
                : self::rank($level) >= self::rank($requirement['when']);
            if (!$requirement['active'] || !$applies) {
                continue;
            }
            $wanted = (int) array_search($requirement['gate'], self::GATES, true);
            foreach ($gates as $gate) {
                if ((int) array_search($gate, self::GATES, true) >= $wanted) {
                    $applicable[$key] = $gate;
                    break;
                }
            }
        }

        return $applicable;
    }

    // ------------------------------------------------------------------ Visas.

    public static function isSigned(string $decision): bool
    {
        return in_array($decision, [self::DECISION_APPROVED, self::DECISION_RESERVED], true);
    }

    /**
     * Prochain jalon à viser : le premier jalon demandé sans visa. Vide si tous sont visés.
     *
     * @param array<string, string> $decisions jalon => dernière décision
     */
    public static function nextGate(string $level, array $decisions): string
    {
        foreach (self::gatesFor($level) as $gate) {
            if (!self::isSigned($decisions[$gate] ?? '')) {
                return $gate;
            }
        }

        return '';
    }

    /**
     * Raison pour laquelle une décision est refusée, null si elle est recevable.
     *
     * @param array<string, string> $decisions jalon => dernière décision
     * @param int $openRequirements exigences du jalon qui ne sont pas satisfaites
     */
    public static function signRefusal(
        ?string $level,
        array $decisions,
        string $gate,
        string $decision,
        string $reason,
        int $openRequirements
    ): ?string {
        if ($level === null) {
            return self::REFUSED_NOT_QUALIFIED;
        }
        if (!in_array($gate, self::gatesFor($level), true)) {
            return self::REFUSED_GATE;
        }
        if (self::isSigned($decisions[$gate] ?? '')) {
            return self::REFUSED_ALREADY;
        }
        if (self::nextGate($level, $decisions) !== $gate) {
            return self::REFUSED_ORDER;
        }
        if (!in_array($decision, self::DECISIONS, true)) {
            return self::REFUSED_DECISION;
        }
        if ($decision === self::DECISION_APPROVED) {
            return $openRequirements > 0 ? self::REFUSED_REQUIREMENTS : null;
        }

        return trim($reason) === '' ? self::REFUSED_REASON : null;
    }

    /**
     * Un visa ne se rouvre que s'il est le dernier donné : rouvrir un jalon déjà suivi d'un autre visa
     * laisserait un jalon visé après un jalon qui ne l'est plus.
     *
     * @param array<string, string> $decisions
     */
    public static function canReopen(string $level, array $decisions, string $gate): bool
    {
        $signed = array_values(array_filter(
            self::gatesFor($level),
            static fn (string $candidate): bool => self::isSigned($decisions[$candidate] ?? '')
        ));

        return $signed !== [] && $signed[count($signed) - 1] === $gate;
    }

    /**
     * Les réponses sont figées dès qu'un jalon est visé : le visa porte sur elles.
     *
     * @param array<string, string> $decisions
     */
    public static function isFrozen(array $decisions): bool
    {
        return array_filter($decisions, self::isSigned(...)) !== [];
    }

    // ------------------------------------------------------------------ Preuve.

    /**
     * État d'un projet : une mise en service (projet terminé) sans visa du dernier jalon, ou visée
     * après coup, est signalée.
     *
     * @param string|null $level niveau du projet, null s'il n'est pas qualifié
     * @param string $signedAt date du visa avant mise en service, vide sans visa
     * @param string $finishedAt date de fin réelle, vide si elle est inconnue
     */
    public static function projectState(?string $level, string $signedAt, bool $finished, string $finishedAt): string
    {
        if ($level === null) {
            return self::STATE_NOT_QUALIFIED;
        }
        if (self::gatesFor($level) === []) {
            return self::STATE_NOT_NEEDED;
        }
        if ($signedAt !== '') {
            // Comparaison au jour : la fin réelle d'un projet est souvent saisie sans heure.
            return $finished && $finishedAt !== '' && substr($signedAt, 0, 10) > substr($finishedAt, 0, 10)
                ? self::STATE_APPROVED_LATE : self::STATE_APPROVED;
        }

        return $finished ? self::STATE_MISSING : self::STATE_IN_PROGRESS;
    }

    /**
     * @param list<string> $states état de chaque projet
     * @return array{total: int, qualified: int, rate: int|null, counts: array<string, int>}
     */
    public static function indicators(array $states): array
    {
        $counts = array_fill_keys([
            self::STATE_NOT_QUALIFIED, self::STATE_NOT_NEEDED, self::STATE_IN_PROGRESS, self::STATE_APPROVED,
            self::STATE_APPROVED_LATE, self::STATE_MISSING,
        ], 0);
        foreach ($states as $state) {
            $counts[$state]++;
        }
        $total = count($states);
        $qualified = $total - $counts[self::STATE_NOT_QUALIFIED];

        return [
            'total'     => $total,
            'qualified' => $qualified,
            // Arrondi vers le bas : 100 % seulement quand tous les projets sont qualifiés.
            'rate'      => $total === 0 ? null : (int) floor($qualified * 100 / $total),
            'counts'    => $counts,
        ];
    }
}
