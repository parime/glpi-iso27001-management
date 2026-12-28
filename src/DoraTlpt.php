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

use CronTask;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\DoraTlptBase;
use GlpiPlugin\Grcmanager\Install\DoraTestingTables;
use GlpiPlugin\Grcmanager\Services\Dora\RegisterRules;
use GlpiPlugin\Grcmanager\Services\Dora\ResilienceTestRules;
use GlpiPlugin\Grcmanager\Services\Dora\TlptRules as Rules;
use GlpiPlugin\Grcmanager\Traits\DoraTestingTrait;
use Html;
use Log;
use NotificationEvent;
use Supplier;

/**
 * Issue #1893 : test de pénétration fondé sur la menace (TLPT), articles 26 et 27 de DORA et règlement
 * délégué (UE) 2025/1190. Une fiche par TLPT : nom de code, chef de l'équipe chargée du contrôle, testeurs,
 * phases, jalons et leurs délais, attestation, échéance du suivant (calculée, voir TlptRules).
 *
 * Facultatif : seules les entités désignées par leur autorité y sont tenues. Le module n'est ouvert que si
 * DORA est activé et que l'établissement s'est déclaré désigné (DoraTestingConfig).
 *
 * Confidentialité : droit dédié (RIGHTNAME) qu'aucun profil n'a par défaut, entités de la session ; aucun autre
 * écran ne dit qu'un TLPT existe à qui n'a pas ce droit.
 */
class DoraTlpt extends DoraTlptBase
{
    use DoraTestingTrait;

    public const RIGHTNAME = DoraTestingTables::TLPT_RIGHT;

    /** Exigence reprise dans les non-conformités créées. */
    public const CLAUSE = 'DORA, art. 26';

    public const CRON_NAME = 'doratlptdue';
    public const EVENT = 'tlpt_due';

    public static function getTable($classname = null)
    {
        return DoraTestingTables::TLPTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Threat-led penetration test (TLPT)', 'Threat-led penetration tests (TLPT)', $nb, 'grcmanager');
    }

    public static function getMenuName()
    {
        return self::getTypeName(2);
    }

    public static function getIcon()
    {
        return 'ti ti-target-arrow';
    }

    public static function moduleEnabled(): bool
    {
        return DoraTestingConfig::tlptEnabled();
    }

    /** Constats enregistrés à partir de la clôture : avant, le test est secret. */
    public function findingsOpen(): bool
    {
        return Rules::isTested(Rules::phase($this->fields['phase'] ?? ''));
    }

    // ------------------------------------------------------------------ Libellés

    /** @return array<string, string> */
    public static function phaseLabels(): array
    {
        return [
            Rules::PHASE_PREPARATION  => __('Preparation', 'grcmanager'),
            Rules::PHASE_INTELLIGENCE => __('Threat intelligence', 'grcmanager'),
            Rules::PHASE_RED_TEAM     => __('Active red team test', 'grcmanager'),
            Rules::PHASE_CLOSURE      => __('Closure', 'grcmanager'),
            Rules::PHASE_REMEDIATION  => __('Remediation plan', 'grcmanager'),
            Rules::PHASE_ATTESTED     => __('Attestation received', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_NONE    => __('No due date yet', 'grcmanager'),
            Rules::STATUS_OK      => __('Up to date', 'grcmanager'),
            Rules::STATUS_SOON    => __('Due soon', 'grcmanager'),
            Rules::STATUS_OVERDUE => __('Overdue', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function milestoneLabels(): array
    {
        return [
            'charter_date'     => __('Project charter and initiation information sent', 'grcmanager'),
            'scope_date'       => __('Scope document sent', 'grcmanager'),
            'red_report_date'  => __('Red team report', 'grcmanager'),
            'blue_report_date' => __('Blue team report', 'grcmanager'),
            'replay_date'      => __('Replay and purple teaming exercise', 'grcmanager'),
            'summary_date'     => __('Summary of the findings sent', 'grcmanager'),
            'plan_date'        => __('Remediation plan sent', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function warningTexts(): array
    {
        return [
            Rules::WARNING_RED_SHORT => __(
                'The active red team test lasts less than 12 weeks, the minimum set by the regulation.',
                'grcmanager'
            ),
            Rules::WARNING_INTELLIGENCE_MISSING => __(
                'No threat intelligence provider is given: it is external, even with internal testers.',
                'grcmanager'
            ),
            Rules::WARNING_FUNCTIONS_MISSING => __(
                'No critical or important function is linked: a TLPT covers several of them, or all.',
                'grcmanager'
            ),
            Rules::WARNING_EXTERNAL_NEEDED => __(
                'The two previous tests used internal testers: external testers are required every three tests.',
                'grcmanager'
            ),
        ];
    }

    protected static function selectChoices(): array
    {
        return ['phase' => self::phaseLabels(), 'tester' => self::testerLabels()];
    }

    // ------------------------------------------------------------------ Saisie

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::cleanInput($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Give the test a code name.', 'grcmanager'));
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        $message = [
            ''                               => '',
            Rules::ERROR_RED_ORDER           => __(
                'The end of the active test cannot be before its start.',
                'grcmanager'
            ),
            Rules::ERROR_RED_END_MISSING     => __(
                'Give the end date of the active test before moving to the closure phase.',
                'grcmanager'
            ),
            Rules::ERROR_RED_END_FUTURE      => __(
                'The active test is not over yet: the closure phase starts after its end date.',
                'grcmanager'
            ),
            Rules::ERROR_ATTESTATION_MISSING => __('Give the date of the attestation.', 'grcmanager'),
            Rules::ERROR_ATTESTATION_DATE    => __(
                'The attestation is dated after the end of the active test, and not in the future.',
                'grcmanager'
            ),
        ][Rules::error($merged, CalibrationPlan::today())];
        $supplier = __('Choose a supplier you can view.', 'grcmanager');
        $message = $message !== '' ? $message : $this->unreadableLinkMessage($input, [
            'suppliers_id'              => [Supplier::class, $supplier],
            'suppliers_id_intelligence' => [Supplier::class, $supplier],
        ]);
        if ($message !== '') {
            return self::refuse($message);
        }
        $input['next_due_date'] = Rules::nextDue($merged);
        // Échéance déplacée : le rappel repart de zéro.
        if (!$isAdd && $input['next_due_date'] !== RegisterRules::date($this->fields['next_due_date'] ?? null)) {
            $input['last_alert_status'] = '';
            $input['date_last_alert'] = null;
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function cleanInput(array $input, bool $isAdd): array
    {
        // Calculés, jamais saisis.
        unset($input['next_due_date'], $input['last_alert_status'], $input['date_last_alert']);
        foreach (['name', 'authority'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        foreach (Rules::DATE_FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = RegisterRules::date($input[$field]);
            }
        }
        foreach (['suppliers_id', 'suppliers_id_intelligence', 'users_id_lead'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = max(0, (int) $input[$field]);
            }
        }
        if ($isAdd || array_key_exists('phase', $input)) {
            $input['phase'] = Rules::phase($input['phase'] ?? '');
        }
        if ($isAdd || array_key_exists('tester', $input)) {
            $input['tester'] = ResilienceTestRules::tester($input['tester'] ?? '', ResilienceTestRules::EXTERNAL);
        }
        if ($isAdd || array_key_exists('frequency_months', $input)) {
            $input['frequency_months'] = Rules::months(
                $input['frequency_months'] ?? null,
                DoraTestingConfig::load()['months']
            );
        }
        if (($input['tester'] ?? '') === ResilienceTestRules::INTERNAL) {
            $input['suppliers_id'] = 0;
        }

        return $input;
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
            FormPreset::forget($this, ['suppliers_id', 'suppliers_id_intelligence', 'users_id_lead']);
            $this->fields['tester'] = ResilienceTestRules::EXTERNAL;
            $this->fields['phase'] = Rules::PHASE_PREPARATION;
            $this->fields['frequency_months'] = DoraTestingConfig::load()['months'];
            $this->fields['authority'] = DoraRegister::getSettings()['authority'];
        }
        $common = $this->commonFormData($options);
        $phase = Rules::phase($this->fields['phase'] ?? '');
        $status = $this->currentStatus();
        $due = RegisterRules::date($this->fields['next_due_date'] ?? null);
        $functions = count($common['functions']) + $common['functions_hidden'];
        $texts = self::warningTexts();

        TemplateRenderer::getInstance()->display('@grcmanager/dora/tlpt_form.html.twig', [
            'phases'       => self::phaseLabels(),
            'phase'        => $phase,
            'phase_index'  => (int) array_search($phase, Rules::PHASES, true),
            'status_label' => self::statusLabels()[$status],
            'status_style' => Rules::statusStyle($status),
            'next_due'     => $due === null ? '' : Html::convDate($due),
            'milestones'   => $this->milestones(),
            'warnings'     => $this->isNewItem() ? [] : array_map(
                static fn (string $warning): string => $texts[$warning],
                Rules::warnings($this->fields, $functions, $this->internalBefore())
            ),
            'max_months'   => Rules::MAX_MONTHS,
            'findings_open' => $this->findingsOpen(),
        ] + $common);

        return true;
    }

    /**
     * Jalons à délai réglementaire de la fiche, avec leur libellé et leur échéance affichable.
     *
     * @return array<string, array{label: string, due: string, done: bool, late: bool, article: string}>
     */
    private function milestones(): array
    {
        $labels = self::milestoneLabels();
        $rows = [];
        foreach (Rules::milestones($this->fields, CalibrationPlan::today()) as $field => $milestone) {
            $rows[$field] = [
                'label'   => $labels[$field],
                'due'     => $milestone['due'] === null ? '' : (string) Html::convDate($milestone['due']),
                'done'    => $milestone['done'] !== null,
                'late'    => $milestone['late'],
                'article' => $milestone['article'],
            ];
        }

        return $rows;
    }

    /** TLPT consécutifs menés par des testeurs internes juste avant celui-ci, dans la même entité. */
    private function internalBefore(): int
    {
        global $DB;

        $end = RegisterRules::date($this->fields['red_end_date'] ?? null);
        $testers = [];
        foreach (
            $DB->request([
                'SELECT' => ['tester'],
                'FROM'   => self::getTable(),
                'WHERE'  => [
                    'entities_id' => (int) $this->fields['entities_id'],
                    'phase'       => Rules::TESTED_PHASES,
                    'NOT'         => ['id' => (int) $this->getID()],
                ] + ($end === null ? [] : ['red_end_date' => ['<', $end]]),
                'ORDER'  => ['red_end_date DESC', 'id DESC'],
                'LIMIT'  => Rules::MAX_INTERNAL_IN_A_ROW,
            ]) as $row
        ) {
            $testers[] = (string) $row['tester'];
        }

        return Rules::internalInARow($testers);
    }

    /** Statut de l'échéance du TLPT suivant, aujourd'hui. */
    public function currentStatus(): string
    {
        return Rules::status(
            RegisterRules::date($this->fields['next_due_date'] ?? null),
            CalibrationPlan::today(),
            DoraTestingConfig::load()['alert_days']
        );
    }

    // ------------------------------------------------------------------ Liste et cycle

    public function rawSearchOptions()
    {
        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            self::columnOption(1, 'name', __('Code name', 'grcmanager'), 'itemlink'),
            self::columnOption(2, 'id', __('ID'), 'number'),
            self::columnOption(3, 'phase', __('Phase', 'grcmanager'), 'specific'),
            self::columnOption(4, 'red_start_date', __('Start of the active test', 'grcmanager'), 'date'),
            self::columnOption(5, 'red_end_date', __('End of the active test', 'grcmanager'), 'date'),
            self::columnOption(6, 'attestation_date', __('Date of the attestation', 'grcmanager'), 'date'),
            self::columnOption(7, 'next_due_date', __('Next TLPT due', 'grcmanager'), 'date', [
                'massiveaction' => false,
            ]),
            self::columnOption(8, 'tester', __('Testers', 'grcmanager'), 'specific'),
            self::columnOption(9, 'authority', __('Competent authority', 'grcmanager'), 'string'),
            self::columnOption(10, 'scope', __('Scope', 'grcmanager'), 'text'),
            [
                'id' => 11, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_lead',
                'name' => __('Control team lead', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
                'massiveaction' => false,
            ],
            [
                'id' => 12, 'table' => Supplier::getTable(), 'field' => 'name', 'linkfield' => 'suppliers_id',
                'name' => __('Provider of the external testers', 'grcmanager'), 'datatype' => 'dropdown',
                'massiveaction' => false,
            ],
            ...EntityPerimeter::searchOptions(self::getTable()),
        ];
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;

        return match ($field) {
            'phase'  => self::badge(self::phaseLabels()[Rules::phase($value)], [
                'color' => Rules::phase($value) === Rules::PHASE_ATTESTED ? 'green' : 'blue',
                'icon'  => 'ti-progress',
            ]),
            'tester' => self::testerLabels()[ResilienceTestRules::tester($value, ResilienceTestRules::EXTERNAL)],
            default  => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    /**
     * Cycle de chaque entité lisible par la session (dernier TLPT réalisé, TLPT en cours) ; vide sans le
     * droit dédié.
     *
     * @return list<array{entity: string, last: ?array<string, mixed>, ongoing: ?array<string, mixed>}>
     */
    public static function cycles(): array
    {
        if (!self::canView()) {
            return [];
        }
        $cycles = [];
        foreach (self::cyclesByEntity(EntityPerimeter::criteria(self::getTable())) as $entity => $cycle) {
            $last = $cycle['last'];
            $due = RegisterRules::date($last['next_due_date'] ?? null);
            $status = Rules::status($due, CalibrationPlan::today(), DoraTestingConfig::load()['alert_days']);
            $cycles[] = [
                'entity'  => (string) \Dropdown::getDropdownName('glpi_entities', $entity),
                'last'    => $last === null ? null : [
                    'name'         => (string) $last['name'],
                    'url'          => self::getFormURLWithID((int) $last['id']),
                    'date'         => (string) Html::convDate((string) $last['red_end_date']),
                    'attested'     => (string) $last['attestation_date'] !== '',
                    'due'          => $due === null ? '' : (string) Html::convDate($due),
                    'status'       => $status,
                    'status_label' => self::statusLabels()[$status],
                    'status_style' => Rules::statusStyle($status),
                ],
                'ongoing' => $cycle['ongoing'] === null ? null : [
                    'name'  => (string) $cycle['ongoing']['name'],
                    'url'   => self::getFormURLWithID((int) $cycle['ongoing']['id']),
                    'phase' => self::phaseLabels()[Rules::phase($cycle['ongoing']['phase'])],
                ],
            ];
        }

        return $cycles;
    }

    /**
     * @param array<int|string, mixed> $where
     * @return array<int, array{last: ?array<string, mixed>, ongoing: ?array<string, mixed>}>
     */
    private static function cyclesByEntity(array $where): array
    {
        global $DB;

        $rows = [];
        foreach ($DB->request(['FROM' => self::getTable(), 'WHERE' => $where, 'ORDER' => 'id']) as $row) {
            $rows[(int) $row['entities_id']][] = $row;
        }

        return array_map(Rules::cycle(...), $rows);
    }

    // ------------------------------------------------------------------ Rappel avant l'échéance

    /** @return array<string, string> */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? ['description' => __('Warns before the next threat-led penetration test (DORA) is due', 'grcmanager')]
            : [];
    }

    public static function cronDoratlptdue(CronTask $task): int
    {
        $sent = self::runAlerts();
        $task->addVolume($sent);

        return $sent > 0 ? 1 : 0;
    }

    /**
     * Rappel du TLPT suivant, par entité : le dernier TLPT réalisé approche de son échéance ou l'a passée, et
     * aucun autre n'est en cours. Ne modifie que la date et le statut du dernier rappel.
     *
     * @return int nombre de rappels envoyés
     */
    public static function runAlerts(): int
    {
        global $DB;

        if (!self::moduleEnabled()) {
            return 0;
        }
        $today = CalibrationPlan::today();
        $sent = 0;
        foreach (self::cyclesByEntity([]) as $cycle) {
            $tlpt = new self();
            if (
                $cycle['last'] === null || $cycle['ongoing'] !== null
                || !$tlpt->getFromDB((int) $cycle['last']['id'])
            ) {
                continue;
            }
            $status = $tlpt->currentStatus();
            $alert = Rules::shouldAlert(
                $status,
                (string) $tlpt->fields['last_alert_status'],
                RegisterRules::date($tlpt->fields['date_last_alert'] ?? null),
                $today
            );
            if (!$alert) {
                continue;
            }
            if (NotificationEvent::raiseEvent(self::EVENT, $tlpt)) {
                $sent++;
            }
            $DB->update(
                self::getTable(),
                ['last_alert_status' => $status, 'date_last_alert' => $today],
                ['id' => (int) $tlpt->getID()]
            );
        }

        return $sent;
    }
}
