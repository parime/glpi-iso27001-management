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
 * Issue #1198 : critères de recherche GLPI des listes ouvertes par les chiffres du tableau de bord
 * des risques et du rapport au comité. Chaque chiffre mène à la liste exacte qu'il compte : ces
 * critères reprennent la définition du chiffre. PHP pur, sans GLPI (les numéros des options de
 * recherche sont donnés par l'appelant).
 */
final class RiskSearchCriteria
{
    /**
     * Paramètres d'adresse d'une liste filtrée sur ces critères (à ajouter après `?` à l'adresse de
     * la liste) ; `reset` remplace la recherche gardée en session.
     *
     * @param list<array<string, mixed>> $criteria
     */
    public static function query(array $criteria): string
    {
        return http_build_query(['criteria' => $criteria, 'reset' => 'reset']);
    }

    /**
     * Groupe « l'une de ces valeurs » sur une option de recherche.
     *
     * @param array<int, string> $values
     * @return list<array<string, mixed>>
     */
    public static function anyOf(int $field, array $values): array
    {
        $criteria = [];
        foreach (array_values($values) as $i => $value) {
            $criteria[] = ($i === 0 ? [] : ['link' => 'OR'])
                + ['field' => $field, 'searchtype' => 'equals', 'value' => $value];
        }

        return $criteria;
    }

    /**
     * Éléments d'une liste d'identifiants calculée en PHP (règle qui ne s'exprime pas en critères
     * de recherche). Liste vide : un identifiant impossible, pour une liste vide et non complète.
     *
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    public static function ids(int $idField, array $ids): array
    {
        if ($ids === []) {
            return [['field' => $idField, 'searchtype' => 'equals', 'value' => 0]];
        }

        return [['criteria' => self::anyOf($idField, array_map('strval', $ids))]];
    }

    /**
     * Actions de traitement en retard : échéance dépassée (avant aujourd'hui) et pas terminées,
     * même définition que TreatmentPlanRules::isOverdue() et le chiffre du tableau de bord. Une
     * action sans échéance n'est jamais en retard (« avant » écarte les dates vides).
     *
     * @return list<array<string, mixed>>
     */
    public static function overdueActions(int $statusField, int $dueDateField, string $today): array
    {
        return [
            ['field' => $statusField, 'searchtype' => 'notequals', 'value' => TreatmentPlanRules::STATUS_DONE],
            ['link' => 'AND', 'field' => $dueDateField, 'searchtype' => 'lessthan', 'value' => $today],
        ];
    }

    /**
     * Éléments créés entre deux dates incluses (AAAA-MM-JJ), sur une option de type date et heure :
     * même bornes que RiskCommitteeReport (du premier jour 00:00:00 au dernier 23:59:59).
     *
     * @return list<array<string, mixed>>
     */
    public static function createdBetween(int $field, string $start, string $end): array
    {
        $after = date('Y-m-d', (int) strtotime($start . ' -1 day')) . ' 23:59:59';
        $before = date('Y-m-d', (int) strtotime($end . ' +1 day')) . ' 00:00:00';

        return [
            ['field' => $field, 'searchtype' => 'morethan', 'value' => $after],
            ['link' => 'AND', 'field' => $field, 'searchtype' => 'lessthan', 'value' => $before],
        ];
    }

    /**
     * Tous ces groupes de critères à la fois (ET entre les groupes, chacun gardant ses liens).
     *
     * @param list<array<string, mixed>> ...$groups
     * @return list<array<string, mixed>>
     */
    public static function allOf(array ...$groups): array
    {
        $criteria = [];
        foreach ($groups as $group) {
            if ($group !== []) {
                $criteria[] = ($criteria === [] ? [] : ['link' => 'AND']) + ['criteria' => $group];
            }
        }

        return $criteria;
    }
}
