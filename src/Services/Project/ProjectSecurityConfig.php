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

use Config;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityRules as Rules;

/**
 * Issue #1868 : réglages de la sécurité dans les projets (page de configuration du plugin) : types de
 * projet soumis, questionnaire et exigences. Sans réglage, tous les projets sont soumis et les textes
 * d'origine, traduits, s'appliquent. Un texte modifié par l'administrateur s'affiche tel quel dans
 * toutes les langues.
 */
final class ProjectSecurityConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const TYPES = 'project_security_types';
    public const QUESTIONS = 'project_security_questions';
    public const REQUIREMENTS = 'project_security_requirements';

    /** @return array<string, mixed> */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [self::TYPES, self::QUESTIONS, self::REQUIREMENTS]);
    }

    /** @return list<int>|null null : tous les types */
    public static function types(): ?array
    {
        return Rules::types(self::values()[self::TYPES] ?? null);
    }

    /** @return array<string, array{label: string, level: string, active: bool}> */
    public static function questions(): array
    {
        return Rules::questions(self::values()[self::QUESTIONS] ?? null);
    }

    /** @return array<string, array{label: string, when: string, gate: string, active: bool}> */
    public static function requirements(): array
    {
        return Rules::requirements(self::values()[self::REQUIREMENTS] ?? null, self::questions());
    }

    /** @return array<string, string> */
    public static function defaultQuestionLabels(): array
    {
        return [
            Rules::QUESTION_CLASSIFICATION => __(
                'What is the highest classification level of the information handled by the project?',
                'grcmanager'
            ),
            Rules::QUESTION_PERSONAL_DATA  => __('Does the project process personal data?', 'grcmanager'),
            Rules::QUESTION_NEW_SUPPLIER   => __('Does the project rely on a new supplier?', 'grcmanager'),
            Rules::QUESTION_ONLINE_SERVICE => __(
                'Does the project introduce a new application or online service (SaaS)?',
                'grcmanager'
            ),
            Rules::QUESTION_INTERNET       => __(
                'Will something be reachable from the Internet (website, remote access, API)?',
                'grcmanager'
            ),
            Rules::QUESTION_CONTINUITY     => __(
                'Would a failure of the result stop an essential activity?',
                'grcmanager'
            ),
            Rules::QUESTION_PREMISES       => __(
                'Does the project change premises (move, works, new site)?',
                'grcmanager'
            ),
        ];
    }

    /** @return array<string, string> */
    public static function defaultRequirementLabels(): array
    {
        return [
            'security_contact'    => __('Name the person in charge of security in the project', 'grcmanager'),
            'risk_assessment'     => __(
                'Identify the security risks of the project and record them in the risk register',
                'grcmanager'
            ),
            'supplier_assessment' => __(
                'Assess the security of the supplier and add security clauses to the contract',
                'grcmanager'
            ),
            'service_approval'    => __(
                'Have the application or online service approved in the register of approved applications',
                'grcmanager'
            ),
            'dpia'                => __(
                'Record the processing of personal data and carry out the DPIA if it is required',
                'grcmanager'
            ),
            'premises'            => __(
                'Plan the physical security of the premises (access, alarm, network and server rooms)',
                'grcmanager'
            ),
            'access_design'       => __(
                'Define accounts, roles and access rights, limited to what each person needs',
                'grcmanager'
            ),
            'hardening'           => __('Set up hardening, logging and monitoring', 'grcmanager'),
            'security_test'       => __(
                'Test the security of what is exposed to the Internet and fix the findings',
                'grcmanager'
            ),
            'recovery_test'       => __('Set up the backup and test the recovery', 'grcmanager'),
            'go_live_check'       => __(
                'Before go-live, remove test accounts and data and hand over the documentation',
                'grcmanager'
            ),
        ];
    }

    /** @return array<string, string> texte affiché de chaque question */
    public static function questionLabels(): array
    {
        return self::labels(self::questions(), self::defaultQuestionLabels());
    }

    /** @return array<string, string> texte affiché de chaque exigence */
    public static function requirementLabels(): array
    {
        return self::labels(self::requirements(), self::defaultRequirementLabels());
    }

    /**
     * @param array<string, array<string, mixed>> $rows
     * @param array<string, string> $defaults
     * @return array<string, string>
     */
    private static function labels(array $rows, array $defaults): array
    {
        $labels = [];
        foreach ($rows as $key => $row) {
            $labels[$key] = (string) $row['label'] !== '' ? (string) $row['label'] : ($defaults[$key] ?? $key);
        }

        return $labels;
    }

    /**
     * Enregistre le formulaire de la page de configuration (l'appelant a vérifié les droits) et trace le
     * changement au journal d'audit.
     *
     * @param array<string, mixed> $post
     */
    public static function save(array $post): void
    {
        $before = self::values();
        $types = empty($post['all_types']) ? Rules::types((array) ($post['types'] ?? [])) : null;
        $questions = Rules::questions(self::formRows($post['questions'] ?? [], self::defaultQuestionLabels()));
        $requirements = Rules::requirements(
            self::formRows($post['requirements'] ?? [], self::defaultRequirementLabels()),
            $questions
        );
        $after = [
            self::TYPES        => (string) json_encode($types),
            self::QUESTIONS    => (string) json_encode($questions, JSON_UNESCAPED_UNICODE),
            self::REQUIREMENTS => (string) json_encode($requirements, JSON_UNESCAPED_UNICODE),
        ];
        Config::setConfigurationValues(self::CONTEXT, $after);
        $changed = array_filter(
            $after,
            static fn (string $value, string $key): bool => $value !== (string) ($before[$key] ?? ''),
            ARRAY_FILTER_USE_BOTH
        );
        if ($changed !== []) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => array_keys($changed)]);
        }
    }

    /**
     * Lignes du formulaire : une ligne ajoutée (« new_0 »...) reçoit une clé, un texte resté égal au
     * texte d'origine n'est pas enregistré (il suit alors la langue de chacun).
     *
     * @param array<string, string> $defaults
     * @return array<string, array<mixed>>
     */
    private static function formRows(mixed $rows, array $defaults): array
    {
        $clean = [];
        foreach (is_array($rows) ? $rows : [] as $key => $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = (string) $key;
            // Pas un simple préfixe : la question d'origine « new_supplier » commence aussi par « new_ ».
            if (preg_match('/^new_[0-9]+$/', $key) === 1) {
                $key = Rules::CUSTOM_PREFIX . bin2hex(random_bytes(4));
                $row['active'] = 1;
            } elseif (is_string($row['label'] ?? null) && trim($row['label']) === ($defaults[$key] ?? null)) {
                $row['label'] = '';
            }
            $clean[$key] = $row;
        }

        return $clean;
    }
}
