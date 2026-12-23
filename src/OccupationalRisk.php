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
use GlpiPlugin\Grcmanager\Compat\Base\OccupationalRiskBase;
use GlpiPlugin\Grcmanager\Install\OccupationalRiskTables;
use GlpiPlugin\Grcmanager\Services\Hse\OccupationalRiskRules as Rules;
use GlpiPlugin\Grcmanager\Traits\Iso45001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Html;
use Location;
use Log;

/**
 * Issue #1508 (lot 1) : registre des dangers et risques professionnels (ISO 45001, exigence 6.1.2),
 * page de la rubrique « Santé et sécurité au travail (ISO 45001) ». En France, il tient lieu de
 * document unique d'évaluation des risques (DUERP) : l'export CSV ou PDF de la liste en donne
 * l'inventaire par unité de travail.
 *
 * Un risque par fiche : unité de travail (et lieu de GLPI au besoin), famille de danger, situation
 * d'exposition et nombre de personnes exposées, cotation initiale (gravité x probabilité, de 1 à 4),
 * mesures en place et cotation résiduelle, actions prévues avec leur type (du plus efficace, éviter le
 * risque, au moins efficace, la protection individuelle), leur échéance et leur responsable, date de la
 * dernière mise à jour (au moins une fois par an), non-conformité liée ou créée, rattachée à ISO 45001.
 * Sources publiques et choix de la grille : OccupationalRiskRules. Aucun texte de norme n'est repris.
 *
 * Droits : celui de la rubrique (SectionRights::HSE), l'accès à ISO 45001 et la norme active
 * (Iso45001ScopedTrait), les entités de la session. Rien ne change automatiquement : le statut est
 * choisi par l'utilisateur ; seuls les scores et le niveau sont recalculés depuis la cotation.
 */
class OccupationalRisk extends OccupationalRiskBase
{
    use Iso45001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::HSE;

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '6.1.2';

    /** Options de recherche des filtres (liste, cartes des indicateurs). */
    public const SEARCH_LEVEL = 3;
    public const SEARCH_STATUS = 4;

    public static function getTable($classname = null)
    {
        return OccupationalRiskTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Occupational risk', 'Occupational risks', $nb, 'grcmanager');
    }

    /** Onglet de la rubrique et menu : le nom de la page, pas celui d'un risque. */
    public static function getMenuName()
    {
        return __('Occupational hazards and risks', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-helmet';
    }

    /** Issue #1508 : entrée de la rubrique « Santé et sécurité au travail » (src/Navigation/Section/). */
    public static function getMenuContent()
    {
        return Menu::withSubPages(self::class, parent::getMenuContent());
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function categoryLabels(): array
    {
        return [
            Rules::CATEGORY_FALLS        => __('Falls (same level or from height)', 'grcmanager'),
            Rules::CATEGORY_HANDLING     => __('Manual handling and postures', 'grcmanager'),
            Rules::CATEGORY_MACHINERY    => __('Machines and tools', 'grcmanager'),
            Rules::CATEGORY_TRAFFIC      => __('Traffic and travel (vehicles, road)', 'grcmanager'),
            Rules::CATEGORY_CHEMICAL     => __('Chemical products', 'grcmanager'),
            Rules::CATEGORY_BIOLOGICAL   => __('Biological agents', 'grcmanager'),
            Rules::CATEGORY_PHYSICAL     => __('Noise, vibration, heat, cold, radiation', 'grcmanager'),
            Rules::CATEGORY_ELECTRICAL   => __('Electricity', 'grcmanager'),
            Rules::CATEGORY_FIRE         => __('Fire and explosion', 'grcmanager'),
            Rules::CATEGORY_PSYCHOSOCIAL => __('Psychosocial risks (workload, violence, isolation)', 'grcmanager'),
            Rules::CATEGORY_OTHER        => __('Other', 'grcmanager'),
        ];
    }

    /**
     * Types de mesures, dans l'ordre des principes généraux de prévention (INRS,
     * https://www.inrs.fr/demarche/principes-generaux).
     *
     * @return array<string, string>
     */
    public static function measureLabels(): array
    {
        return [
            Rules::MEASURE_AVOID        => __('Avoid the risk', 'grcmanager'),
            Rules::MEASURE_SOURCE       => __('Combat the risk at source', 'grcmanager'),
            Rules::MEASURE_SUBSTITUTE   => __('Replace what is dangerous by what is less dangerous', 'grcmanager'),
            Rules::MEASURE_COLLECTIVE   => __('Collective protection', 'grcmanager'),
            Rules::MEASURE_ORGANISATION => __('Organisation, instructions and training', 'grcmanager'),
            Rules::MEASURE_INDIVIDUAL   => __('Personal protective equipment', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_IDENTIFIED => __('Identified, to treat', 'grcmanager'),
            Rules::STATUS_ACTIONS    => __('Actions in progress', 'grcmanager'),
            Rules::STATUS_CONTROLLED => __('Controlled', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function levelLabels(): array
    {
        return [
            Rules::LEVEL_HIGH   => __('High', 'grcmanager'),
            Rules::LEVEL_MEDIUM => __('Medium', 'grcmanager'),
            Rules::LEVEL_LOW    => __('Low', 'grcmanager'),
        ];
    }

    /** @return array<int, string> */
    public static function severityLabels(): array
    {
        return [
            1 => __('1 - Minor (first aid)', 'grcmanager'),
            2 => __('2 - Significant (lost time)', 'grcmanager'),
            3 => __('3 - Serious (lasting effects)', 'grcmanager'),
            4 => __('4 - Very serious (permanent disability or death)', 'grcmanager'),
        ];
    }

    /** @return array<int, string> */
    public static function probabilityLabels(): array
    {
        return [
            1 => __('1 - Unlikely', 'grcmanager'),
            2 => __('2 - Possible', 'grcmanager'),
            3 => __('3 - Likely', 'grcmanager'),
            4 => __('4 - Almost certain', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function missingLabels(): array
    {
        return [
            Rules::MISSING_ACTIONS  => __('the actions planned', 'grcmanager'),
            Rules::MISSING_DUE_DATE => __('the due date of the actions', 'grcmanager'),
            Rules::MISSING_MEASURES => __('the measures in place', 'grcmanager'),
            Rules::MISSING_RESIDUAL => __('the residual rating', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    /** Saisi par ne change pas après la création. */
    protected static function fixedFields(): array
    {
        return ['users_id'];
    }

    protected static function selectChoices(): array
    {
        return [
            'status'          => self::statusLabels(),
            'hazard_category' => self::categoryLabels(),
            'measure_type'    => self::measureLabels(),
            'current_level'   => self::levelLabels(),
        ];
    }

    /**
     * Normalise et vérifie la saisie : risque et unité de travail, cotations, dates, statut et ce qu'il
     * exige, lieu et non-conformité lisibles ; recalcule les scores et le niveau.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::normalize($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Describe the risk.', 'grcmanager'));
        }
        if (($isAdd || array_key_exists('work_unit', $input)) && ($input['work_unit'] ?? '') === '') {
            return self::refuse(__('Give the work unit concerned.', 'grcmanager'));
        }

        $merged = $input + ($isAdd ? [] : $this->fields);
        $error = self::ruleError($merged);
        if ($error !== '') {
            return self::refuse($error);
        }
        if ($this->linksUnreadable($input, 'locations_id', Location::class)) {
            return self::refuse(__('Choose a location you can view.', 'grcmanager'));
        }
        if ($this->linksUnreadable($input, 'nonconformities_id', Nonconformity::class)) {
            return self::refuse(__('Choose a nonconformity you can view.', 'grcmanager'));
        }

        return $input + Rules::computed($merged);
    }

    /**
     * Valeurs reçues remises en forme (textes coupés, listes fermées, cotations, dates, nombres).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function normalize(array $input, bool $isAdd): array
    {
        foreach (['name', 'work_unit'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        if ($isAdd || array_key_exists('hazard_category', $input)) {
            $input['hazard_category'] = Rules::category($input['hazard_category'] ?? '');
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = Rules::status($input['status'] ?? Rules::STATUS_IDENTIFIED);
        }
        if (array_key_exists('measure_type', $input)) {
            $input['measure_type'] = Rules::measure($input['measure_type']);
        }
        foreach (['severity', 'probability'] as $field) {
            if ($isAdd || array_key_exists($field, $input)) {
                $input[$field] = Rules::rating($input[$field] ?? 1);
            }
        }
        foreach (['residual_severity', 'residual_probability'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::rating($input[$field], true);
            }
        }
        foreach (['action_due_date', 'last_review_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        foreach (['exposed_count', 'users_id_owner', 'locations_id', 'nonconformities_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::count($input[$field]);
            }
        }
        // Calculés à chaque enregistrement, jamais saisis.
        unset($input['initial_score'], $input['residual_score'], $input['current_level']);

        return $input;
    }

    /**
     * Message d'erreur des règles (cotation résiduelle, date, ce que le statut exige), vide si tout va.
     *
     * @param array<string, mixed> $merged valeurs après la saisie
     */
    private static function ruleError(array $merged): string
    {
        $error = Rules::error($merged, CalibrationPlan::today());
        if ($error !== '') {
            return match ($error) {
                'residual_incomplete'    => __(
                    'Give both the severity and the probability of the residual rating, or neither.',
                    'grcmanager'
                ),
                'residual_above_initial' => __(
                    'The residual rating cannot be higher than the initial rating: measures do not increase a risk.',
                    'grcmanager'
                ),
                default                  => __('The date of the last update cannot be in the future.', 'grcmanager'),
            };
        }
        $missing = Rules::missing((string) ($merged['status'] ?? Rules::STATUS_IDENTIFIED), $merged);
        if ($missing === []) {
            return '';
        }
        $labels = array_map(static fn (string $key): string => self::missingLabels()[$key], $missing);

        return sprintf(__('To set this status, give %s.', 'grcmanager'), implode(', ', $labels));
    }

    // ------------------------------------------------------------------
    // Non-conformité liée
    // ------------------------------------------------------------------

    /**
     * Crée la non-conformité du risque (mesure insuffisante ou action non tenue), rattachée à
     * ISO 45001, une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        if (!$this->canCreateNonconformity()) {
            return 0;
        }
        $level = Rules::level($this->fields['current_level'] ?? '');
        $lines = [
            sprintf(__('Work unit: %s', 'grcmanager'), (string) $this->fields['work_unit']),
            sprintf(__('Current level of the risk: %s', 'grcmanager'), self::levelLabels()[$level]),
        ];
        if (trim((string) $this->fields['existing_measures']) !== '') {
            $lines[] = sprintf(
                __('Measures in place: %s', 'grcmanager'),
                trim((string) $this->fields['existing_measures'])
            );
        }
        if (trim((string) $this->fields['planned_actions']) !== '') {
            $lines[] = sprintf(
                __('Actions planned: %s', 'grcmanager'),
                trim((string) $this->fields['planned_actions'])
            );
        }

        return $this->addLinkedNonconformity(
            sprintf(__('Occupational risk: %s', 'grcmanager'), (string) $this->fields['name']),
            $lines,
            (int) $this->fields['users_id_owner']
        );
    }

    /** Issue #1508 (lot 2) : un risque supprimé définitivement n'est plus lié aux accidents et incidents. */
    public function cleanDBonPurge()
    {
        WorkIncident::forgetRisk($this);
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            // Liens repris de l'adresse seulement s'ils sont lisibles (contrôlés à l'enregistrement).
            FormPreset::forget($this, ['nonconformities_id']);
            $this->fields['status'] = Rules::STATUS_IDENTIFIED;
            $this->fields['hazard_category'] = Rules::category($this->fields['hazard_category'] ?? '');
            $this->fields['severity'] = Rules::rating($this->fields['severity'] ?? 1);
            $this->fields['probability'] = Rules::rating($this->fields['probability'] ?? 1);
        }
        $ncId = (int) ($this->fields['nonconformities_id'] ?? 0);
        $level = Rules::level($this->fields['current_level'] ?? '');
        $lastReview = Rules::date($this->fields['last_review_date'] ?? null);
        $nextReview = Rules::nextReview($lastReview);

        TemplateRenderer::getInstance()->display('@grcmanager/occupational_risk_form.html.twig', [
            'item'             => $this,
            'params'           => $options,
            'categories'       => self::categoryLabels(),
            'measures'         => ['' => Dropdown::EMPTY_VALUE] + self::measureLabels(),
            'statuses'         => self::statusLabels(),
            'severities'       => self::severityLabels(),
            'probabilities'    => self::probabilityLabels(),
            'residual_sev'     => [0 => __('Not rated yet', 'grcmanager')] + self::severityLabels(),
            'residual_prob'    => [0 => __('Not rated yet', 'grcmanager')] + self::probabilityLabels(),
            'can_locations'    => (bool) Location::canView(),
            'location_label'   => Location::getTypeName(1),
            'level_label'      => self::levelLabels()[$level],
            'level_style'      => Rules::levelStyle($level),
            'initial_score'    => (int) ($this->fields['initial_score'] ?? 0),
            'residual_score'   => (int) ($this->fields['residual_score'] ?? 0),
            'next_review'      => $nextReview === null ? '' : Html::convDate($nextReview),
            'review_overdue'   => Rules::reviewState($lastReview, CalibrationPlan::today()) === Rules::REVIEW_OVERDUE,
            'individual_only'  => !$this->isNewItem() && Rules::individualOnlyOnHighRisk(
                (string) ($this->fields['measure_type'] ?? ''),
                $level
            ),
            'nonconformities'  => NonconformingOutput::nonconformityChoices($ncId),
            'nc'               => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'    => $this->canCreateNonconformity(),
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Recherche, liste et tableau de bord
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Risk', 'grcmanager'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => self::SEARCH_LEVEL, 'table' => $table, 'field' => 'current_level',
            'name' => __('Current level', 'grcmanager'), 'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'work_unit', 'name' => __('Work unit', 'grcmanager'),
            'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'hazard_category', 'name' => __('Type of hazard', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'initial_score', 'name' => __('Initial score', 'grcmanager'),
            'datatype' => 'number', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'residual_score', 'name' => __('Residual score', 'grcmanager'),
            'datatype' => 'number', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'exposed_count',
            'name' => __('People exposed', 'grcmanager'), 'datatype' => 'number', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'action_due_date',
            'name' => __('Due date of the actions', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 11, 'table' => $table, 'field' => 'last_review_date',
            'name' => __('Last update', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 12, 'table' => $table, 'field' => 'exposure', 'name' => __('Exposure situation', 'grcmanager'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 13, 'table' => $table, 'field' => 'existing_measures',
            'name' => __('Measures in place', 'grcmanager'), 'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 14, 'table' => $table, 'field' => 'planned_actions',
            'name' => __('Actions planned', 'grcmanager'), 'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 15, 'table' => $table, 'field' => 'measure_type',
            'name' => __('Type of measure planned', 'grcmanager'), 'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 16, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_owner',
            'name' => __('Person in charge of the actions', 'grcmanager'), 'datatype' => 'dropdown',
            'right' => 'all', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 17, 'table' => 'glpi_locations', 'field' => 'completename', 'linkfield' => 'locations_id',
            'name' => Location::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 18, 'table' => Nonconformity::getTable(), 'field' => 'title',
            'linkfield' => 'nonconformities_id', 'name' => Nonconformity::getTypeName(1),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        if ($field === 'status') {
            $status = Rules::status($value);

            return self::badge(self::statusLabels()[$status], Rules::statusStyle($status));
        }
        if ($field === 'current_level') {
            $level = Rules::level($value);

            return self::badge(self::levelLabels()[$level], Rules::levelStyle($level));
        }
        if ($field === 'hazard_category') {
            return htmlescape(self::categoryLabels()[Rules::category($value)]);
        }
        if ($field === 'measure_type') {
            $measure = Rules::measure($value);

            return $measure === '' ? '' : htmlescape(self::measureLabels()[$measure]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Indicateurs du registre, entités de la session : risques par niveau actuel, actions en retard,
     * risques sans mise à jour depuis plus de 12 mois (ou jamais mis à jour). Rien sans le droit de
     * la page.
     *
     * @return array{levels: array<string, int>, actions_overdue: int, review_due: int, total: int}
     */
    public static function indicators(): array
    {
        $result = [
            'levels' => array_fill_keys(Rules::LEVELS, 0), 'actions_overdue' => 0, 'review_due' => 0, 'total' => 0,
        ];
        if (!self::canView()) {
            return $result;
        }
        $today = CalibrationPlan::today();
        foreach (Rules::LEVELS as $level) {
            $result['levels'][$level] = self::countWhere(['current_level' => $level]);
        }
        $result['total'] = array_sum($result['levels']);
        $result['actions_overdue'] = self::countWhere([
            'NOT'             => ['status' => Rules::STATUS_CONTROLLED],
            'action_due_date' => ['<', $today],
        ]);
        $result['review_due'] = self::countWhere([
            'OR' => [
                ['last_review_date' => null],
                ['last_review_date' => ['<', Rules::reviewLimit($today)]],
            ],
        ]);

        return $result;
    }

    /** @param array<string, mixed> $where */
    private static function countWhere(array $where): int
    {
        global $DB;

        $row = $DB->request([
            'COUNT' => 'total',
            'FROM'  => self::getTable(),
            'WHERE' => array_merge($where, EntityPerimeter::criteria(self::getTable())),
        ])->current();

        return (int) ($row['total'] ?? 0);
    }

    /** Adresse de la liste filtrée sur une option de recherche (« equals »). */
    public static function listUrl(int $field, string $value): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'criteria' => [['field' => $field, 'searchtype' => 'equals', 'value' => $value]],
            'reset'    => 'reset',
        ]);
    }

    /** Encadré de la liste : risques par niveau, actions en retard, mises à jour attendues. */
    public static function showOverview(): void
    {
        $indicators = self::indicators();
        $cards = [];
        foreach (Rules::LEVELS as $level) {
            $cards[] = [
                'label' => self::levelLabels()[$level],
                'count' => $indicators['levels'][$level],
                'style' => Rules::levelStyle($level),
                'url'   => self::listUrl(self::SEARCH_LEVEL, $level),
            ];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/occupational_risk_overview.html.twig', [
            'cards'           => $cards,
            'total'           => $indicators['total'],
            'actions_overdue' => $indicators['actions_overdue'],
            'review_due'      => $indicators['review_due'],
            'review_months'   => Rules::REVIEW_MONTHS,
            'add_url'         => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /**
     * Carte « Risques professionnels élevés ». Sans le droit de la rubrique, l'accès à ISO 45001 ou
     * la norme active, elle reste vide.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function highRisksCard(array $params = []): array
    {
        $count = self::canView() ? self::countWhere(['current_level' => Rules::LEVEL_HIGH]) : 0;

        return [
            'number' => $count,
            'url'    => self::canView() ? self::listUrl(self::SEARCH_LEVEL, Rules::LEVEL_HIGH) : '',
            'label'  => $params['label'] ?? __('High occupational risks', 'grcmanager'),
            'icon'   => 'ti ti-helmet',
        ];
    }
}
