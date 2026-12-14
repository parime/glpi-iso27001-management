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

namespace GlpiPlugin\Grcmanager\Services\Compliance;

/**
 * Issue #1500 : règles de l'auto-évaluation par entité d'un référentiel personnalisé, sans base de
 * données. Une entité suit l'évaluation de l'entité la plus proche, elle comprise, qui tient la
 * sienne (la racine en tient toujours une), comme pour la Déclaration d'applicabilité.
 */
final class CustomAssessmentRules
{
    private const NOT_APPLICABLE = 'not_applicable';

    /**
     * Exigences avec le statut et le commentaire de l'évaluation d'une entité. Une exigence sans
     * ligne dans cette évaluation (ajoutée par un réimport depuis) n'est pas encore évaluée.
     *
     * @param list<array<string, mixed>> $requirements exigences (CustomFramework::getRequirements())
     * @param array<int, array{status: string, comment: string}> $own évaluation de l'entité, par exigence
     * @return list<array<string, mixed>>
     */
    public static function overlay(array $requirements, array $own): array
    {
        foreach ($requirements as $index => $requirement) {
            $row = $own[(int) $requirement['id']] ?? ['status' => '', 'comment' => ''];
            $requirements[$index]['status'] = $row['status'];
            $requirements[$index]['comment'] = $row['comment'];
        }

        return $requirements;
    }

    /**
     * Point de départ de l'évaluation propre d'une entité, à partir de celle qu'elle suivait : comme
     * pour une nouvelle SoA, l'applicabilité et sa justification sont reprises (non applicable et son
     * commentaire), tout le reste est à évaluer dans l'entité.
     *
     * @param list<array<string, mixed>> $requirements exigences avec l'évaluation suivie jusque-là
     * @return array<int, array{status: string, comment: string}> par exigence
     */
    public static function startingPoint(array $requirements): array
    {
        $start = [];
        foreach ($requirements as $requirement) {
            $notApplicable = (string) $requirement['status'] === self::NOT_APPLICABLE;
            $start[(int) $requirement['id']] = [
                'status'  => $notApplicable ? self::NOT_APPLICABLE : '',
                'comment' => $notApplicable ? (string) ($requirement['comment'] ?? '') : '',
            ];
        }

        return $start;
    }

    /**
     * Changements à enregistrer depuis le formulaire : seules les exigences connues, et seulement si
     * le statut ou le commentaire change. Un statut inconnu revient à « non évaluée ».
     *
     * @param list<array<string, mixed>> $requirements exigences avec l'évaluation actuelle
     * @param array<mixed, mixed> $statuses statut demandé, par exigence
     * @param array<mixed, mixed> $comments commentaire demandé, par exigence
     * @param list<string> $allowed statuts admis
     * @return array<int, array{status: string, comment: string}> nouvel état, par exigence modifiée
     */
    public static function changes(array $requirements, array $statuses, array $comments, array $allowed): array
    {
        $changes = [];
        foreach ($requirements as $requirement) {
            $id = (int) $requirement['id'];
            $before = [
                'status'  => (string) $requirement['status'],
                'comment' => (string) ($requirement['comment'] ?? ''),
            ];
            $after = $before;
            if (array_key_exists($id, $statuses)) {
                $status = is_scalar($statuses[$id]) ? (string) $statuses[$id] : '';
                $after['status'] = in_array($status, $allowed, true) ? $status : '';
            }
            if (array_key_exists($id, $comments) && is_scalar($comments[$id])) {
                $after['comment'] = (string) $comments[$id];
            }
            if ($after !== $before) {
                $changes[$id] = $after;
            }
        }

        return $changes;
    }
}
