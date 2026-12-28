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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Services\AiSystem\AiSystemRules;
use GlpiPlugin\Grcmanager\Services\Incident\AiActDeadlines;
use GlpiPlugin\Grcmanager\Services\Incident\AiActReportingConfig;
use GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines;
use PluginGrcmanagerSecurityIncident;
use Session;

/**
 * Issue #1888 : incident grave lié à un système d'IA (règlement (UE) 2024/1689, articles 26 et 73) sur
 * l'incident de sécurité : libellés, saisie, encadré de la section « Notifications réglementaires » et
 * colonnes de recherche. La qualification est une décision de l'équipe : le plugin ne coche rien et
 * n'envoie rien. Les délais sont calculés par AiActDeadlines.
 */
final class AiActIncident
{
    /** Premier numéro des colonnes de recherche de l'incident réservées à l'AI Act. */
    private const FIRST_SEARCH_OPTION = 280;

    /** @return array<string, string> */
    public static function caseLabels(): array
    {
        return [
            AiActDeadlines::CASE_GENERAL => __('General case (15 days)', 'grcmanager'),
            AiActDeadlines::CASE_DEATH => __('Death of a person (10 days)', 'grcmanager'),
            AiActDeadlines::CASE_INFRASTRUCTURE => __('Critical infrastructure (2 days)', 'grcmanager'),
            AiActDeadlines::CASE_WIDESPREAD => __('Widespread infringement (2 days)', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function annexLabels(): array
    {
        return [
            AiActDeadlines::ANNEX_III => __('Annex III use (from 2 December 2027)', 'grcmanager'),
            AiActDeadlines::ANNEX_I => __('Annex I product (from 2 August 2028)', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function deadlineLabels(): array
    {
        return [
            AiActDeadlines::REPORT => __('AI Act: report to the market surveillance authority', 'grcmanager'),
            AiActDeadlines::COMPLETE_REPORT => __(
                'AI Act: complete report, if the first one was incomplete',
                'grcmanager'
            ),
            AiActDeadlines::INFORM_PROVIDER => __('AI Act: inform the provider of the AI system', 'grcmanager'),
            AiActDeadlines::INFORM_AUTHORITY => __(
                'AI Act: then inform the importer or distributor, and the authority',
                'grcmanager'
            ),
        ];
    }

    /**
     * Saisie des champs AI Act : listes fermées, système que la personne peut lire. Le rôle est
     * repris de la fiche du système quand celui-ci change, sauf si la personne en choisit un autre.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $stored champs déjà enregistrés (vide à la création)
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input, array $stored): array
    {
        if (array_key_exists(AiActDeadlines::FLAG, $input)) {
            $input[AiActDeadlines::FLAG] = AiActDeadlines::sanitizeCase($input[AiActDeadlines::FLAG]);
        }
        if (array_key_exists('ai_act_role', $input)) {
            $input['ai_act_role'] = AiActDeadlines::sanitizeRole($input['ai_act_role']);
        }
        if (array_key_exists('ai_act_annex', $input)) {
            $input['ai_act_annex'] = AiActDeadlines::sanitizeAnnex($input['ai_act_annex']);
        }
        if (array_key_exists('ai_act_provider_unreachable', $input)) {
            $input['ai_act_provider_unreachable'] = empty($input['ai_act_provider_unreachable']) ? 0 : 1;
        }
        $field = AiActDeadlines::SYSTEM_FIELD;
        if (!array_key_exists($field, $input)) {
            return $input;
        }
        $id = max(0, (int) $input[$field]);
        $input[$field] = $id;
        if ($id === 0 || $id === (int) ($stored[$field] ?? 0)) {
            return $input;
        }
        $system = new AiSystem();
        $readable = Session::getLoginUserID() === false
            ? $system->getFromDB($id)
            : $system->can($id, READ);
        if (!$readable) {
            // Même règle que le risque lié : un élément illisible n'est jamais lié ni révélé.
            unset($input[$field]);

            return $input;
        }
        $storedRole = AiActDeadlines::sanitizeRole($stored['ai_act_role'] ?? '');
        if (($input['ai_act_role'] ?? $storedRole) === $storedRole) {
            $input['ai_act_role'] = AiSystemRules::sanitizeRole($system->fields['org_role']);
        }

        return $input;
    }

    /**
     * Encadré AI Act de la section « Notifications réglementaires » ; null quand il est désactivé.
     *
     * @return array<string, mixed>|null
     */
    public static function sectionData(PluginGrcmanagerSecurityIncident $incident): ?array
    {
        if (!AiActReportingConfig::isEnabled()) {
            return null;
        }
        $systemId = (int) ($incident->fields[AiActDeadlines::SYSTEM_FIELD] ?? 0);
        $systems = [];
        foreach (AiSystem::systems() as $row) {
            $systems[(int) $row['id']] = (string) $row['name'];
        }
        $system = new AiSystem();
        $linked = null;
        if ($systemId > 0) {
            if ($system->can($systemId, READ)) {
                $linked = [
                    'name'      => (string) $system->fields['name'],
                    'url'       => AiSystem::getFormURLWithID($systemId),
                    'category'  => AiSystem::categoryBadge((string) $system->fields['risk_category']),
                    'high_risk' => $system->fields['risk_category'] === AiSystemRules::CATEGORY_HIGH,
                ];
            }
            // Système hors de la liste (autre entité, sans droit) : gardé tel quel, par son numéro.
            $systems[$systemId] ??= $linked['name'] ?? '#' . $systemId;
        }

        return [
            'case'         => AiActDeadlines::sanitizeCase($incident->fields[AiActDeadlines::FLAG] ?? ''),
            'cases'        => self::caseLabels(),
            'role'         => AiActDeadlines::sanitizeRole($incident->fields['ai_act_role'] ?? ''),
            'roles'        => AiSystem::roleLabels(),
            'annex'        => AiActDeadlines::sanitizeAnnex($incident->fields['ai_act_annex'] ?? ''),
            'annexes'      => self::annexLabels(),
            'unreachable'  => (bool) ($incident->fields['ai_act_provider_unreachable'] ?? false),
            'system_field' => AiActDeadlines::SYSTEM_FIELD,
            'system_id'    => $systemId,
            'systems'      => $systems,
            'system'       => $linked,
            'register_url' => AiSystem::canView() ? AiSystem::getSearchURL() : '',
            'source_url'   => AiSystem::eurLexUrl(),
        ];
    }

    /**
     * Colonnes de recherche de l'incident.
     *
     * @return list<array<string, mixed>>
     */
    public static function searchOptions(string $table): array
    {
        $id = self::FIRST_SEARCH_OPTION;
        $tab = [
            [
                'id' => $id++, 'table' => $table, 'field' => AiActDeadlines::FLAG,
                'name' => __('Serious incident (AI Act)', 'grcmanager'),
                'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
            ],
            [
                'id' => $id++, 'table' => $table, 'field' => 'ai_act_role',
                'name' => __('AI Act: role of the organisation', 'grcmanager'),
                'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
            ],
        ];
        foreach (self::deadlineLabels() as $key => $label) {
            $tab[] = [
                'id' => $id++, 'table' => $table, 'field' => RegulatoryDeadlines::DEADLINES[$key][2],
                'name' => sprintf(__('%s: notified on', 'grcmanager'), $label),
                'datatype' => 'datetime',
            ];
        }

        return $tab;
    }

    /**
     * Valeurs d'un champ à liste fermée, null si le champ n'en est pas un.
     *
     * @return array<string, string>|null
     */
    public static function fieldValues(string $field): ?array
    {
        return match ($field) {
            AiActDeadlines::FLAG => self::caseLabels(),
            'ai_act_role'        => AiSystem::roleLabels(),
            default              => null,
        };
    }

    /**
     * Critère « incident grave (AI Act) », vide tant que la table n'a pas la colonne : pendant une mise
     * à jour, le cron de GLPI peut tourner avec ce code avant la fin de la migration.
     *
     * @return array<string, list<string>>
     */
    public static function caseCriteria(string $table, string $prefix = ''): array
    {
        global $DB;

        return $DB->fieldExists($table, AiActDeadlines::FLAG)
            ? [$prefix . AiActDeadlines::FLAG => AiActDeadlines::CASES]
            : [];
    }

    /** Système d'IA supprimé définitivement : lien retiré, rôle et dates de l'incident gardés. */
    public static function forgetSystem(int $systemId): void
    {
        global $DB;

        $table = PluginGrcmanagerSecurityIncident::getTable();
        if (!$DB->fieldExists($table, AiActDeadlines::SYSTEM_FIELD)) {
            return;
        }
        $DB->update(
            $table,
            [AiActDeadlines::SYSTEM_FIELD => 0],
            [AiActDeadlines::SYSTEM_FIELD => $systemId]
        );
    }
}
