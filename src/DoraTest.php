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

use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\DoraTestBase;
use GlpiPlugin\Grcmanager\Install\DoraTestingTables;
use GlpiPlugin\Grcmanager\Services\Dora\RegisterRules;
use GlpiPlugin\Grcmanager\Services\Dora\ResilienceTestRules as Rules;
use GlpiPlugin\Grcmanager\Traits\DoraTestingTrait;
use Html;
use Log;
use Supplier;

/**
 * Issue #1893 : test du programme de tests de résilience opérationnelle numérique (DORA, articles 24 et
 * 25). Une fiche par test : type, systèmes testés, fonctions couvertes (processus métier du registre
 * DORA), testeur interne ou externe et son indépendance, date prévue et date réalisée, résultat. Les
 * constats sont suivis par les non-conformités et leurs actions correctives (DoraTestFindings) ; un
 * rapport de scanner ou de test d'intrusion importé et un exercice de crise se rattachent au lieu d'être
 * ressaisis. L'année du programme est celle de la date prévue.
 *
 * Droits : rubrique « Réglementations » (SectionRights::REGULATION), référentiel DORA activé, entités de
 * la session. Les documents joints ne se lisent qu'avec le droit de lire la fiche (RestrictedDocument).
 */
class DoraTest extends DoraTestBase
{
    use DoraTestingTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    /** Exigence reprise dans les non-conformités créées. */
    public const CLAUSE = 'DORA, art. 24';

    /** Options de recherche des filtres et de la liste par défaut. */
    public const SEARCH_YEAR = 3;
    public const SEARCH_PLANNED = 5;
    public const SEARCH_PERFORMED = 6;

    public static function getTable($classname = null)
    {
        return DoraTestingTables::TESTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Digital resilience test', 'Digital resilience tests', $nb, 'grcmanager');
    }

    /** Entrée de la rubrique et sous-page TLPT, trouvée même avec le seul droit dédié (src/Navigation/Section/). */
    public static function getMenuContent()
    {
        return Menu::withSubPages(self::class, parent::getMenuContent());
    }

    public static function getMenuName()
    {
        return __('Testing programme', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-test-pipe';
    }

    /** Constats enregistrés une fois le test réalisé. */
    public function findingsOpen(): bool
    {
        return RegisterRules::date($this->fields['performed_date'] ?? null) !== null;
    }

    // ------------------------------------------------------------------ Libellés

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return [
            'vulnerability'         => __('Vulnerability assessment or scan', 'grcmanager'),
            'open_source'           => __('Open source analysis', 'grcmanager'),
            'network'               => __('Network security assessment', 'grcmanager'),
            'gap_analysis'          => __('Gap analysis', 'grcmanager'),
            'physical'              => __('Physical security review', 'grcmanager'),
            'questionnaire'         => __('Questionnaire or scanning software', 'grcmanager'),
            'source_code'           => __('Source code review', 'grcmanager'),
            'scenario'              => __('Scenario-based test', 'grcmanager'),
            'compatibility'         => __('Compatibility test', 'grcmanager'),
            'performance'           => __('Performance test', 'grcmanager'),
            'end_to_end'            => __('End-to-end test', 'grcmanager'),
            Rules::TYPE_PENETRATION => __('Penetration test', 'grcmanager'),
            Rules::TYPE_SWITCHOVER  => __('Switchover to the backup facilities', 'grcmanager'),
            Rules::TYPE_OTHER       => __('Other test', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function resultLabels(): array
    {
        return [
            Rules::RESULT_PASSED   => __('No weakness found', 'grcmanager'),
            Rules::RESULT_FINDINGS => __('Weaknesses to remedy', 'grcmanager'),
            Rules::RESULT_FAILED   => __('Test failed or not completed', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            Rules::STATE_PLANNED => __('Planned', 'grcmanager'),
            Rules::STATE_SOON    => __('Planned within 30 days', 'grcmanager'),
            Rules::STATE_OVERDUE => __('Overdue', 'grcmanager'),
            Rules::STATE_DONE    => __('Performed', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Saisie

    protected static function selectChoices(): array
    {
        return [
            'test_type' => self::typeLabels(),
            'tester'    => self::testerLabels(),
            'result'    => self::withEmpty(self::resultLabels()),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::cleanInput($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Name the test.', 'grcmanager'));
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        $message = [
            ''                               => '',
            Rules::ERROR_PLANNED_MISSING     => __('Give the planned date of the test.', 'grcmanager'),
            Rules::ERROR_PERFORMED_FUTURE    => __('The date of the test cannot be in the future.', 'grcmanager'),
            Rules::ERROR_RESULT_WITHOUT_DATE => __('Give the date of the test with its result.', 'grcmanager'),
            Rules::ERROR_DATE_WITHOUT_RESULT => __('Give the result of the test with its date.', 'grcmanager'),
        ][Rules::error($merged, CalibrationPlan::today())];
        $message = $message !== '' ? $message : $this->unreadableLinkMessage($input, [
            'suppliers_id' => [Supplier::class, __('Choose a supplier you can view.', 'grcmanager')],
        ]);
        if ($message === '' && $this->sourceUnreadable($input)) {
            $message = __('Choose a report or an exercise you can view.', 'grcmanager');
        }
        if ($message !== '') {
            return self::refuse($message);
        }
        $input['year'] = Rules::year(RegisterRules::date($merged['planned_date'] ?? null));

        return $input;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function cleanInput(array $input, bool $isAdd): array
    {
        foreach (['name', 'tester_name'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        foreach (['planned_date', 'performed_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = RegisterRules::date($input[$field]);
            }
        }
        foreach (['suppliers_id', 'users_id_owner', 'scannerimports_id', 'crisisexercises_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = max(0, (int) $input[$field]);
            }
        }
        if ($isAdd || array_key_exists('test_type', $input)) {
            $input['test_type'] = Rules::type($input['test_type'] ?? '');
        }
        if ($isAdd || array_key_exists('tester', $input)) {
            $input['tester'] = Rules::tester($input['tester'] ?? '');
        }
        if (array_key_exists('result', $input)) {
            $input['result'] = Rules::result($input['result']);
        }
        // Un testeur interne n'a pas de fournisseur.
        if (($input['tester'] ?? '') === Rules::INTERNAL) {
            $input['suppliers_id'] = 0;
        }
        // Tirée de la date prévue, jamais saisie.
        unset($input['year']);

        return $input;
    }

    /**
     * Rapport importé ou exercice changé pour un que la personne ne peut pas lire ?
     *
     * @param array<string, mixed> $input
     */
    private function sourceUnreadable(array $input): bool
    {
        $import = (int) ($input['scannerimports_id'] ?? 0);
        $exercise = (int) ($input['crisisexercises_id'] ?? 0);

        return ($import > 0 && $import !== (int) ($this->fields['scannerimports_id'] ?? 0)
                && ScannerImport::imports(['id' => $import]) === [])
            || ($exercise > 0 && $exercise !== (int) ($this->fields['crisisexercises_id'] ?? 0)
                && BusinessProcessRecovery::readableExercise($exercise) === null);
    }

    // ------------------------------------------------------------------ Fiche

    public function post_addItem()
    {
        $this->saveFunctions();
    }

    public function post_updateItem($history = true)
    {
        $this->saveFunctions();
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(DoraTestFindings::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            FormPreset::forget($this, ['scannerimports_id', 'crisisexercises_id', 'suppliers_id']);
            $this->fields['tester'] = Rules::INTERNAL;
            $this->fields['test_type'] = Rules::TYPES[0];
        }
        $fields = $this->fields;
        $state = Rules::state(
            RegisterRules::date($fields['planned_date'] ?? null),
            RegisterRules::date($fields['performed_date'] ?? null),
            CalibrationPlan::today()
        );
        $imports = self::importChoices();
        $exercises = BusinessProcessRecovery::exerciseChoices();
        $importId = (int) ($fields['scannerimports_id'] ?? 0);
        $exerciseId = (int) ($fields['crisisexercises_id'] ?? 0);

        TemplateRenderer::getInstance()->display('@grcmanager/dora/test_form.html.twig', [
            'types'           => self::typeLabels(),
            'results'         => self::withEmpty(self::resultLabels()),
            'state_label'     => self::stateLabels()[$state],
            'state_style'     => Rules::stateStyle($state),
            'imports'         => [0 => Dropdown::EMPTY_VALUE] + $imports,
            'import_hidden'   => $importId > 0 && !isset($imports[$importId]),
            'import'          => self::importSummary($importId),
            'exercises'       => [0 => Dropdown::EMPTY_VALUE] + $exercises,
            'exercise_hidden' => $exerciseId > 0 && !isset($exercises[$exerciseId]),
            'exercise_url'    => isset($exercises[$exerciseId]) ? CrisisExercise::getFormURLWithID($exerciseId) : '',
        ] + $this->commonFormData($options));

        return true;
    }

    /**
     * Rapports de scanners et de tests d'intrusion importés que la personne peut lire (ScannerImport).
     *
     * @return array<int, string>
     */
    private static function importChoices(): array
    {
        $choices = [];
        foreach (ScannerImport::imports() as $row) {
            $choices[$row['id']] = sprintf(
                '%s (%s)',
                (string) $row['file_name'] !== '' ? (string) $row['file_name'] : (string) $row['scanner'],
                Html::convDate(substr((string) ($row['scan_start'] ?? $row['date_import']), 0, 10))
            );
        }

        return $choices;
    }

    /**
     * Constats du rapport importé, par gravité, avec le lien vers la page des rapports.
     *
     * @return array{critical: int, high: int, medium: int, low: int, url: string}|null
     */
    private static function importSummary(int $importId): ?array
    {
        $row = $importId > 0 ? (ScannerImport::imports(['id' => $importId])[0] ?? null) : null;

        return $row === null ? null : [
            'critical' => (int) $row['critical_count'],
            'high'     => (int) $row['high_count'],
            'medium'   => (int) $row['medium_count'],
            'low'      => (int) $row['low_count'],
            'url'      => ScannerImport::getSearchURL() . '?status=all',
        ];
    }

    // ------------------------------------------------------------------ Liste

    public function rawSearchOptions()
    {
        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            self::columnOption(1, 'name', __('Test', 'grcmanager'), 'itemlink'),
            self::columnOption(2, 'id', __('ID'), 'number'),
            self::columnOption(self::SEARCH_YEAR, 'year', __('Programme year', 'grcmanager'), 'number'),
            self::columnOption(4, 'test_type', __('Type of test', 'grcmanager'), 'specific'),
            self::columnOption(self::SEARCH_PLANNED, 'planned_date', __('Planned date', 'grcmanager'), 'date'),
            self::columnOption(self::SEARCH_PERFORMED, 'performed_date', __('Date performed', 'grcmanager'), 'date'),
            self::columnOption(7, 'result', __('Result', 'grcmanager'), 'specific'),
            self::columnOption(8, 'tester', __('Testers', 'grcmanager'), 'specific'),
            self::columnOption(9, 'is_independent', __('Independence checked', 'grcmanager'), 'bool'),
            self::columnOption(10, 'scope', __('Systems and applications tested', 'grcmanager'), 'text'),
            self::columnOption(11, 'summary', __('Conclusions', 'grcmanager'), 'text'),
            [
                'id' => 12, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_owner',
                'name' => __('Person in charge', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
                'massiveaction' => false,
            ],
            [
                'id' => 13, 'table' => Supplier::getTable(), 'field' => 'name', 'linkfield' => 'suppliers_id',
                'name' => Supplier::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
            ],
            ...EntityPerimeter::searchOptions(self::getTable()),
        ];
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;

        return match ($field) {
            'test_type' => self::typeLabels()[Rules::type($value)],
            'tester'    => self::testerLabels()[Rules::tester($value)],
            'result'    => Rules::result($value) === Rules::RESULT_NONE
                ? '' : self::badge(self::resultLabels()[Rules::result($value)], Rules::resultStyle((string) $value)),
            default     => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }
}
