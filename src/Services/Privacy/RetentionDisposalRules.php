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
 * Issue #1907, lot 2 : règles pures de l'effacement des données arrivées à échéance, sans base de données.
 *
 * Deux opérations seulement, celles que GLPI ou le moteur de #1824 savent faire proprement : mettre un
 * document à la corbeille, anonymiser un compte désactivé. Les tickets restent en lecture seule.
 */
final class RetentionDisposalRules
{
    public const TRASH = 'trash';

    public const ANONYMIZE = 'anonymize';

    /** Un aperçu se confirme dans l'heure ; ensuite, il faut le refaire. */
    public const PREVIEW_SECONDS = 3600;

    /** Échéance traitée dans les délais : au plus 90 jours après sa date. */
    public const ON_TIME_DAYS = 90;

    /** Nombre maximal d'éléments effacés par opération ; l'historique d'un compte est long à relire. */
    public const LIMITS = [self::TRASH => 25, self::ANONYMIZE => 10];

    /** Champs de la ligne du référentiel dont dépend une opération : tout changement écarte l'aperçu. */
    private const RULE_FIELDS = [
        'entities_id', 'is_recursive', 'duration_value', 'duration_unit', 'final_action', 'source',
        'documentcategories_id',
    ];

    /** Tables du plugin qui suivent les lectures ou les échéances : y figurer ne fait pas une preuve. */
    private const TECHNICAL_TABLES = [
        'auditlogs', 'documentaccesses', 'documentdownloads', 'retentionexceptions', 'retentiondisposals',
        'retentiondisposals_items',
    ];

    /** Approbations, décisions, revues, versions figées, incidents et violations, d'après le nom de la table. */
    private const EVIDENCE_TABLES = '/version|incident|breach|approv|decision|validation|dossier|dpia'
        . '|legitimateinterest|accreditation|waiver|riskappetite|riskcategor|evidence|whistleblow'
        // Revues, essais et exclusions : la personne citée est celle qui a jugé. « accessreviews_users » n'y est
        // pas : ce sont les comptes revus.
        . '|riskreview|threatreview|exercisereview|accessreviews$|controltest|exclusion|vexstatement'
        . '|ignoredsoftware|calibrationrecord|supplier(quality)?evaluations$|transferassessment/';

    private const EVIDENCE_COLUMNS = '/approv|accept|decision|decider|validator|authority|dpo|review|qualification'
        . '|recorder|verifier|grantor|revoke|cancel/';

    /**
     * Prises de connaissance, formations et présences : elles ne bloquent pas l'anonymisation d'un compte,
     * sinon presque aucun ne pourrait l'être. L'aperçu les compte.
     */
    public const ACKNOWLEDGEMENT_TABLES = [
        'responsibilityacknowledgements', 'policycampaigns_users', 'trainings_users', 'managementreviews_users',
    ];

    /** Opération permise pour une ligne, vide sinon. */
    public static function actionFor(string $source, string $finalAction): string
    {
        return match ([$source, $finalAction]) {
            ['document', 'delete'] => self::TRASH,
            ['user', 'anonymize']  => self::ANONYMIZE,
            default                => '',
        };
    }

    /** @param array<string, mixed> $rule */
    public static function ruleHash(array $rule): string
    {
        return self::stateHash($rule, self::RULE_FIELDS);
    }

    /**
     * Empreinte des champs $keys d'une ligne, sans tenir compte du type rendu par la base.
     *
     * @param array<string, mixed> $row
     * @param list<string> $keys
     */
    public static function stateHash(array $row, array $keys): string
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = isset($row[$key]) && is_scalar($row[$key]) ? (string) $row[$key] : null;
        }

        return hash('sha256', (string) json_encode($values, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public static function isPreviewValid(string $created, string $now): bool
    {
        $age = (int) strtotime($now) - (int) strtotime($created);

        return $created !== '' && $age >= 0 && $age <= self::PREVIEW_SECONDS;
    }

    /**
     * Colonnes d'une table de plugin qui désignent un élément : documents_id, users_id_approver..., ou un
     * couple itemtype et items_id, avec le même préfixe ou suffixe.
     *
     * @param list<string> $columns
     * @return list<string>
     */
    public static function referenceColumns(string $itemtype, array $columns): array
    {
        $key = [
            'Document' => 'documents_id', 'User' => 'users_id', 'Ticket' => 'tickets_id',
            'Problem'  => 'problems_id', 'Change' => 'changes_id',
        ][$itemtype] ?? '';

        return array_values(array_filter($columns, static fn (string $column): bool =>
            ($key !== '' && preg_match('/(^|_)' . $key . '(_|$)/', $column) === 1)
            || (str_contains($column, 'items_id')
                && in_array(str_replace('items_id', 'itemtype', $column), $columns, true))));
    }

    /**
     * Colonnes d'une table du plugin qui citent un élément comme preuve. Documents et tickets : toute
     * citation compte. Comptes : seulement les approbations, décisions, versions figées, incidents et
     * violations, sinon aucun compte ne pourrait jamais être anonymisé.
     *
     * @param string $table nom sans le préfixe du plugin
     * @param list<string> $columns
     * @return list<string>
     */
    public static function citationColumns(string $itemtype, string $table, array $columns): array
    {
        if (in_array($table, self::TECHNICAL_TABLES, true)) {
            return [];
        }
        $found = self::referenceColumns($itemtype, $columns);
        if ($itemtype !== 'User' || preg_match(self::EVIDENCE_TABLES, $table) === 1) {
            return $found;
        }

        return array_values(array_filter(
            $found,
            static fn (string $column): bool => preg_match(self::EVIDENCE_COLUMNS, $column) === 1
        ));
    }
}
