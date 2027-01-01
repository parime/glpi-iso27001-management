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

namespace GlpiPlugin\Grcmanager\Services\Setup;

/**
 * Issue #1046 : liste de démarrage de l'administrateur (onglet Général de la configuration),
 * modèle des « Quick Start » des outils GRC du marché. Règles en PHP pur : l'état de chaque étape
 * est lu ailleurs (StartChecklist), ici on calcule l'avancement. Rien n'est jamais modifié.
 *
 * @phpstan-type Step array{key: string, done: bool}
 */
final class StartChecklistRules
{
    /**
     * Étapes, dans l'ordre d'affichage. Issue #1568 : le choix des normes vient en premier ; « roles »
     * (groupes des rôles proposés) remplace « ciso_group » sans ISO 27001 (voir skippedSteps()).
     */
    public const STEPS = [
        'standards',
        'frameworks',
        'risk_matrix',
        'profiles',
        'ciso_group',
        'roles',
        'connector',
        'soa_scope',
    ];

    /**
     * Étapes non proposées selon les normes actives (issues #1531 et #1568). Avec ISO 27001 : le
     * groupe RSSI, comme avant. Sans elle : ni groupe RSSI, ni connecteur (outils de sécurité qui
     * alimentent le SMSI), ni cadrage de la SoA ; les groupes des rôles proposés à la place.
     *
     * Issue #2058 : avec ISO 27001, les groupes des autres rôles (DPO, responsables des normes) sont aussi une
     * étape tant que l'un d'eux manque ($otherRolesMissing).
     *
     * @return list<string>
     */
    public static function skippedSteps(bool $iso27001Active, bool $otherRolesMissing = false): array
    {
        if ($iso27001Active && $otherRolesMissing) {
            return [];
        }

        return $iso27001Active ? ['roles'] : ['ciso_group', 'connector', 'soa_scope'];
    }

    /**
     * Les groupes des rôles proposés sont-ils choisis ? Oui quand chaque rôle proposé a un groupe.
     *
     * @param array<string, int> $groups rôle proposé => identifiant du groupe (0 : aucun)
     */
    public static function areRolesAssigned(array $groups): bool
    {
        if ($groups === []) {
            return false;
        }
        foreach ($groups as $group) {
            if ($group <= 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Avancement : nombre d'étapes faites, pourcentage arrondi vers le bas (100 seulement quand
     * tout est fait) et liste complète.
     *
     * @param array<string, bool> $done clé d'étape => faite ; une étape absente compte comme à faire
     * @param list<string> $skipped étapes non proposées (issue #1531 : cadrage de la SoA sans ISO 27001)
     * @return array{steps: list<Step>, done: int, total: int, percent: int, complete: bool}
     */
    public static function summarize(array $done, array $skipped = []): array
    {
        $steps = [];
        $count = 0;
        foreach (array_diff(self::STEPS, $skipped) as $key) {
            $isDone = ($done[$key] ?? false) === true;
            $count += $isDone ? 1 : 0;
            $steps[] = ['key' => $key, 'done' => $isDone];
        }
        $total = max(1, count($steps));

        return [
            'steps'    => $steps,
            'done'     => $count,
            'total'    => $total,
            'percent'  => intdiv($count * 100, $total),
            'complete' => $count === $total,
        ];
    }

    /**
     * La matrice des risques est-elle validée par l'administrateur ? Oui dès qu'elle a été
     * enregistrée depuis la configuration ($validatedAt), ou, pour une installation antérieure à ce
     * repère, dès qu'elle diffère de la grille livrée (taille, niveaux ou libellés).
     *
     * @param array<mixed> $matrix grille actuelle
     * @param array<mixed> $defaultMatrix grille livrée, pour la taille par défaut
     * @param array<string, array<string, string>> $labels libellés personnalisés par axe
     */
    public static function isMatrixValidated(
        string $validatedAt,
        array $matrix,
        array $defaultMatrix,
        int $size,
        int $defaultSize,
        array $labels
    ): bool {
        if (trim($validatedAt) !== '' || $size !== $defaultSize || $matrix != $defaultMatrix) {
            return true;
        }
        foreach ($labels as $axis) {
            if ($axis !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Un connecteur est-il « testé » ? Au moins une lecture réussie : une date, sans erreur.
     *
     * @param list<array{date: string, error: string}> $reads dernière lecture de chaque connecteur
     */
    public static function hasSuccessfulRead(array $reads): bool
    {
        foreach ($reads as $read) {
            if (trim($read['date']) !== '' && trim($read['error']) === '') {
                return true;
            }
        }

        return false;
    }

    /**
     * La SoA est-elle cadrée ? Toutes les questions du questionnaire de cadrage ont une réponse.
     *
     * @param array<string, string> $answers question => réponse
     * @param list<string> $questions questions du questionnaire
     */
    public static function isSoaScoped(array $answers, array $questions): bool
    {
        if ($questions === []) {
            return false;
        }
        foreach ($questions as $question) {
            if (($answers[$question] ?? '') === '') {
                return false;
            }
        }

        return true;
    }
}
