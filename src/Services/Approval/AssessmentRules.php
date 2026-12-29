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

namespace GlpiPlugin\Grcmanager\Services\Approval;

/**
 * Issue #1889 : règles communes aux évaluations guidées puis approuvées (analyse d'intérêt légitime,
 * issue #1898 ; évaluation d'impact d'un système d'IA). Réponses à une liste fermée de questions, et
 * empreinte des champs de la fiche évaluée, pour dire ce qui a changé depuis l'approbation. Sans base.
 */
final class AssessmentRules
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';

    /** Texte saisi : fins de ligne unifiées, sans espace autour ; vide si ce n'est pas un texte. */
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? trim(str_replace(["\r\n", "\r"], "\n", (string) $value)) : '';
    }

    /**
     * @param mixed        $value     Tableau du formulaire ou JSON enregistré.
     * @param list<string> $questions
     * @return array<string, string> question connue => réponse (vide si absente)
     */
    public static function answers(mixed $value, array $questions): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $decoded = is_array($decoded) ? $decoded : [];
        $answers = [];
        foreach ($questions as $question) {
            $answers[$question] = self::text($decoded[$question] ?? '');
        }

        return $answers;
    }

    /**
     * Empreinte de chaque champ suivi, gardée à l'approbation : elle dit quel champ a changé depuis, sans
     * recopier son contenu.
     *
     * @param array<string, mixed> $fields
     * @param list<string>         $tracked
     * @return array<string, string>
     */
    public static function state(array $fields, array $tracked): array
    {
        $state = [];
        foreach ($tracked as $field) {
            $value = self::text($fields[$field] ?? '');
            // Liste vide : NULL, chaîne vide et « [] » se valent.
            $state[$field] = hash('sha256', $value === '[]' ? '' : $value);
        }

        return $state;
    }

    /**
     * Champs suivis modifiés depuis l'approbation.
     *
     * @param mixed                $state   JSON enregistré à l'approbation
     * @param array<string, mixed> $fields
     * @param list<string>         $tracked
     * @return list<string>
     */
    public static function changed(mixed $state, array $fields, array $tracked): array
    {
        $before = is_string($state) ? json_decode($state, true) : $state;
        if (!is_array($before)) {
            return [];
        }
        $changed = [];
        foreach (self::state($fields, $tracked) as $field => $hash) {
            if (isset($before[$field]) && $before[$field] !== $hash) {
                $changed[] = $field;
            }
        }

        return $changed;
    }
}
