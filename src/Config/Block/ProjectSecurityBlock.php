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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\ProjectSecurity;
use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityRules as Rules;
use Session;

/** Issue #1868 : types de projet soumis, questionnaire et exigences de la sécurité dans les projets. */
final class ProjectSecurityBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-project-security-config';

    /** Lignes vides proposées pour ajouter une question ou une exigence. */
    private const NEW_ROWS = 2;

    public static function tab(): string
    {
        return 'controls';
    }

    public static function order(): int
    {
        return 95;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_project_security.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $types = Settings::types();
        $questions = self::rows(Settings::questions(), Settings::questionLabels());
        $requirements = self::rows(Settings::requirements(), Settings::requirementLabels());
        $levels = array_map(static fn (array $info): string => $info['label'], ProjectSecurity::levelInfos());
        $whens = [
            Rules::LEVEL_LIGHT => __('Light and full security', 'grcmanager'),
            Rules::LEVEL_FULL  => __('Full security only', 'grcmanager'),
        ];
        foreach ($questions as $key => $question) {
            if ($key !== Rules::QUESTION_CLASSIFICATION && $question['active']) {
                $whens[Rules::WHEN_QUESTION . $key] = sprintf(
                    __('If yes to: %s', 'grcmanager'),
                    $question['label']
                );
            }
        }

        return [
            'project_security' => [
                'all_types'       => $types === null,
                'types'           => $types ?? [],
                'type_choices'    => self::typeChoices(),
                'questions'       => $questions,
                'requirements'    => $requirements,
                'levels'          => $levels,
                'whens'           => $whens,
                'gates'           => ProjectSecurity::gateLabels(),
                'choice_question' => Rules::QUESTION_CLASSIFICATION,
                'default_gate'    => Rules::GATE_GO_LIVE,
                'new_rows'        => self::NEW_ROWS,
                'max_label'       => Rules::MAX_LABEL,
                'can_edit'        => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE),
            ],
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $rows
     * @param array<string, string> $labels
     * @return array<string, array<string, mixed>>
     */
    private static function rows(array $rows, array $labels): array
    {
        foreach ($rows as $key => $row) {
            $rows[$key]['label'] = $labels[$key];
            $rows[$key]['custom'] = str_starts_with($key, Rules::CUSTOM_PREFIX);
        }

        return $rows;
    }

    /** @return array<int, string> */
    private static function typeChoices(): array
    {
        global $DB;

        $choices = [0 => __('Projects without a type', 'grcmanager')];
        foreach ($DB->request(['FROM' => 'glpi_projecttypes', 'ORDER' => 'name']) as $row) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }

        return $choices;
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_project_security_settings'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Settings::save($_POST);
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
