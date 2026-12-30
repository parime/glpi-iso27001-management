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

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\LossEventTables;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings as Settings;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialExposureRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\LossEventRules;
use Html;
use Session;

/**
 * Issue #541 : estimation financière prospective d'un risque (facultative, désactivée par défaut,
 * activée dans Configuration > Plugins > GRC Manager, onglet « Risques »).
 *
 * - onglet « Estimation financière » de la fiche du risque : fréquence annuelle estimée et
 *   fourchette de perte par événement, avant et après traitement ; pertes annuelles estimées
 *   (FinancialExposureRules), comparées à la perte annuelle attendue d'après l'historique des pertes
 *   (issue #1183, LossEvent) et aux impacts financiers de l'analyse d'impact (BIA) des processus
 *   menacés ; coût et part de la réduction de chaque action du plan de traitement, et leur retour
 *   sur investissement ;
 * - exposition totale par catégorie de risque : cartes du tableau de bord et registre des risques
 *   en PDF.
 *
 * Les deux pertes annuelles estimées sont enregistrées sur le risque pour trier et filtrer le
 * registre ; la cotation qualitative (probabilité x impact) n'est jamais modifiée. Même droit que le
 * registre des risques, dans les entités de la session.
 */
class RiskFinancialEstimate extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::RISK;

    /** Colonnes du registre des risques (Risk::rawSearchOptions()). */
    public const ALE_SEARCH_OPTION = 27;
    public const RESIDUAL_ALE_SEARCH_OPTION = 28;

    /** Ancre du cadre de l'onglet (enregistrement, liens). */
    public const ANCHOR = 'grc-risk-financial-estimate';

    public static function getTypeName($nb = 0)
    {
        return __('Financial estimate', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-report-money';
    }

    public static function canView(): bool
    {
        return Settings::enabled() && (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Risk || $item->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(1), 0, $item::class, self::getIcon());
    }

    /**
     * ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici.
     */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Risk || $item->isNewItem() || !self::canView() || !$item->can($item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@grcmanager/_risk_financial_estimate_tab.html.twig',
            self::tabData($item)
        );

        return true;
    }

    /**
     * Variables du gabarit de l'onglet.
     *
     * @return array<string, mixed>
     */
    public static function tabData(Risk $risk): array
    {
        $fields = $risk->fields;
        $result = Rules::compute($fields);
        $canEdit = (bool) $risk->can($risk->getID(), UPDATE);
        $canSeeCosts = IsmsResources::canSeeAmounts();
        $actions = [];
        $shares = [];
        $costs = [];
        foreach (RiskTreatmentAction::getActionsForRisk($risk->getID()) as $action) {
            $cost = self::nullableFloat($action['cost'] ?? null);
            $share = self::nullableFloat($action['reduction_share'] ?? null);
            $shares[] = $share;
            // Issue #1865 : coût et retour sur investissement avec le droit « Budget du SMSI » seulement.
            if (!$canSeeCosts) {
                $cost = null;
            }
            if ($cost !== null) {
                $costs[] = $cost;
            }
            $return = Rules::actionReturn($cost, $result['avoided'], $share);
            $actions[] = [
                'id'          => (int) $action['id'],
                'description' => (string) ($action['description'] ?? ''),
                'status'      => RiskTreatmentAction::getStatuses()[(string) ($action['status'] ?? '')]
                    ?? (string) ($action['status'] ?? ''),
                'cost'        => self::inputValue($cost),
                'share'       => self::inputValue($share),
                'costed'      => $cost !== null,
            ] + self::returnView($cost, $return);
        }
        $planCost = $costs !== [] ? round(array_sum($costs), 2) : null;
        $history = self::nullableFloat($fields[LossEventTables::ALE_FIELD] ?? null);

        return [
            'anchor'        => self::ANCHOR,
            'risk_id'       => $risk->getID(),
            'can_edit'      => $canEdit,
            'can_see_costs' => $canSeeCosts,
            'can_edit_costs' => $canEdit && IsmsResources::canEditAmounts(),
            'form_action'   => self::formUrl(),
            'currency'      => Settings::currency(),
            'values'        => array_map(
                static fn(string $field): string => self::inputValue(self::nullableFloat($fields[$field] ?? null)),
                array_combine(Rules::inputFields(), Rules::inputFields())
            ),
            'estimated'     => $result['ale_before'] !== null,
            'residual'      => $result['ale_after'] !== null,
            'ale_before'    => Settings::format($result['ale_before']),
            'ale_after'     => Settings::format($result['ale_after']),
            'avoided'       => Settings::format($result['avoided']),
            'avoided_value' => $result['avoided'],
            'per_event_before' => Settings::format($result['per_event_before']),
            'per_event_after'  => Settings::format($result['per_event_after']),
            'frequency_before' => $result['before'] !== null
                ? Html::formatNumber($result['before']['frequency'], false, 2) : '',
            'frequency_after'  => $result['after'] !== null
                ? Html::formatNumber($result['after']['frequency'], false, 2) : '',
            'history'       => Settings::format($history),
            'history_years' => LossEventRules::WINDOW_YEARS,
            'history_higher' => $history !== null && $result['ale_after'] !== null && $history > $result['ale_after'],
            'bia'           => self::biaReference($risk->getID()),
            'actions'       => $actions,
            'shares_total'  => Html::formatNumber(array_sum(array_map(
                static fn(?float $share): float => $share ?? 0.0,
                $shares
            )), false, 0),
            'plan'          => $planCost !== null ? self::returnView($planCost, Rules::returnOn(
                $planCost,
                $result['avoided']
            )) + ['cost_text' => Settings::format($planCost)] : null,
            'plan_relevant' => Services\Risk\TreatmentPlanRules::isTreatmentPlanRelevant(
                (string) ($fields['treatment'] ?? '')
            ),
            'config_url'    => Session::haveRight(Installer::RIGHT_NAME, UPDATE)
                ? ConfigTabs::anchorUrl(Config\Block\FinancialEstimateBlock::ANCHOR) : '',
        ];
    }

    /**
     * Textes du retour sur investissement d'une action ou du plan.
     *
     * @param array{avoided: float|null, net: float|null, rosi: float|null, payback_months: float|null} $return
     *
     * @return array<string, mixed>
     */
    private static function returnView(?float $cost, array $return): array
    {
        $rosi = $return['rosi'];
        $months = $return['payback_months'];

        return [
            'cost_text'    => Settings::format($cost),
            'avoided_text' => Settings::format($return['avoided']),
            'net_text'     => Settings::format($return['net']),
            'rosi_text'    => $rosi !== null ? Html::formatNumber($rosi * 100, false, 0) : '',
            'rosi_class'   => $rosi === null ? '' : ($rosi >= 0 ? 'bg-green-lt' : 'bg-red-lt'),
            'payback_text' => $months === null ? '' : ($months <= 12
                ? sprintf(__('%s months', 'grcmanager'), Html::formatNumber($months, false, 1))
                : sprintf(__('%s years', 'grcmanager'), Html::formatNumber($months / 12, false, 1))),
        ];
    }

    /**
     * Impacts financiers (niveau qualitatif) de l'analyse d'impact des processus menacés par le
     * risque, lisibles par la personne : repère pour fixer la fourchette de perte.
     *
     * @return list<array{name: string, url: string, level: string, class: string}>
     */
    public static function biaReference(int $riskId): array
    {
        if (!BusinessProcessRisk::canSeeLinks()) {
            return [];
        }
        $labels = BusinessImpact::getLevelLabels();
        $classes = BusinessImpact::getLevelClasses();
        $process = new BusinessProcess();
        $rows = [];
        foreach ((new BusinessProcessRisk())->find(['plugin_grcmanager_risks_id' => $riskId]) as $link) {
            $processId = (int) $link['plugin_grcmanager_businessprocesses_id'];
            if (!$process->getFromDB($processId) || !$process->can($process->getID(), READ)) {
                continue;
            }
            $level = 0;
            foreach (BusinessImpact::getRows($processId) as $impact) {
                $level = max($level, (int) $impact['financial']);
            }
            $rows[] = [
                'name'  => (string) $process->fields['name'],
                'url'   => $process->getLinkURL(),
                'level' => $labels[$level] ?? (string) $level,
                'class' => $classes[$level] ?? 'bg-secondary-lt',
            ];
        }

        return $rows;
    }

    public static function formUrl(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/riskfinancialestimate.form.php';
    }

    private static function nullableFloat(mixed $value): ?float
    {
        return $value === null || $value === '' || !is_numeric($value) ? null : (float) $value;
    }

    /**
     * Valeur d'un champ de saisie (type number : point décimal, sans zéros inutiles).
     */
    private static function inputValue(?float $value): string
    {
        if ($value === null) {
            return '';
        }
        $text = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    /**
     * Risk::prepareInputForAdd() et prepareInputForUpdate() : les pertes annuelles estimées ne
     * viennent jamais de la requête ; elles sont recalculées dès qu'une valeur saisie change.
     * Estimation incohérente : enregistrement refusé avec un message.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $fields valeurs actuelles du risque
     *
     * @return array<string, mixed>|false
     */
    public static function prepareRiskInput(array $input, array $fields): array|false
    {
        foreach (Rules::COMPUTED_FIELDS as $field) {
            unset($input[$field]);
        }
        $sent = array_intersect(Rules::inputFields(), array_keys($input));
        if ($sent === []) {
            return $input;
        }
        $merged = [];
        foreach (Rules::inputFields() as $field) {
            $merged[$field] = array_key_exists($field, $input) ? $input[$field] : ($fields[$field] ?? null);
        }
        $normalized = Rules::normalize($merged);
        if ($normalized['errors'] !== []) {
            foreach ($normalized['errors'] as $error) {
                Session::addMessageAfterRedirect(htmlescape(self::errorMessage($error)), false, ERROR);
            }

            return false;
        }
        foreach ($normalized['values'] as $field => $value) {
            $input[$field] = $value;
        }
        $result = Rules::compute($normalized['values']);
        $input['financial_ale'] = $result['ale_before'];
        $input['financial_residual_ale'] = $result['ale_after'];

        return $input;
    }

    public static function errorMessage(string $code): string
    {
        return match ($code) {
            Rules::ERROR_INVALID => __('The financial estimate contains a value that is not a number.', 'grcmanager'),
            Rules::ERROR_NEGATIVE => __('Frequencies, amounts and costs cannot be negative.', 'grcmanager'),
            Rules::ERROR_TOO_LARGE => __('A value of the financial estimate is too large.', 'grcmanager'),
            Rules::ERROR_INCOMPLETE => __(
                'Give at least the annual frequency and the most likely loss per event before treatment.',
                'grcmanager'
            ),
            Rules::ERROR_ORDER => __(
                'Before treatment, the minimum loss cannot exceed the most likely loss, nor the most likely '
                    . 'loss the maximum loss.',
                'grcmanager'
            ),
            Rules::ERROR_RESIDUAL_ORDER => __(
                'After treatment, the minimum loss cannot exceed the most likely loss, nor the most likely '
                    . 'loss the maximum loss.',
                'grcmanager'
            ),
            Rules::ERROR_RESIDUAL_WITHOUT_ESTIMATE => __(
                'Estimate the risk before treatment first: the values after treatment are compared with it.',
                'grcmanager'
            ),
            Rules::ERROR_SHARES_OVER_100 => __(
                'The shares of the reduction given to the actions of a risk cannot exceed 100% in total.',
                'grcmanager'
            ),
            Rules::ERROR_SHARE_RANGE => __('A share of the reduction is a percentage between 0 and 100.', 'grcmanager'),
            default => __('The financial estimate could not be saved.', 'grcmanager'),
        };
    }

    /**
     * Enregistre l'onglet : estimation du risque, puis coût et part de chaque action de son plan.
     * L'appelant a vérifié le droit de modifier le risque.
     *
     * @param array<string, mixed> $post
     */
    public static function save(Risk $risk, array $post): bool
    {
        $riskId = $risk->getID();
        // Actions : vérifiées toutes avant d'écrire quoi que ce soit.
        $updates = [];
        $shares = [];
        $costs = is_array($post['action_cost'] ?? null) ? $post['action_cost'] : [];
        $shareInput = is_array($post['action_share'] ?? null) ? $post['action_share'] : [];
        foreach (RiskTreatmentAction::getActionsForRisk($riskId) as $action) {
            $id = (int) $action['id'];
            if (!array_key_exists($id, $costs) && !array_key_exists($id, $shareInput)) {
                $shares[] = self::nullableFloat($action['reduction_share'] ?? null);
                continue;
            }
            // Issue #1865 : sans le droit « Budget du SMSI », le coût enregistré ne change pas.
            if (!IsmsResources::canEditAmounts()) {
                $costs[$id] = $action['cost'] ?? null;
            }
            [$cost, $costError] = Rules::parseNumber($costs[$id] ?? null, Rules::AMOUNT_MAX);
            [$share, $shareError] = Rules::parseShare($shareInput[$id] ?? null);
            foreach ([$costError, $shareError] as $error) {
                if ($error !== null) {
                    Session::addMessageAfterRedirect(htmlescape(self::errorMessage($error)), false, ERROR);

                    return false;
                }
            }
            $shares[] = $share;
            $updates[$id] = ['cost' => $cost === null ? null : round($cost, 2), 'reduction_share' => $share];
        }
        if (!Rules::sharesWithinTotal($shares)) {
            Session::addMessageAfterRedirect(
                htmlescape(self::errorMessage(Rules::ERROR_SHARES_OVER_100)),
                false,
                ERROR
            );

            return false;
        }

        $input = ['id' => $riskId];
        foreach (Rules::inputFields() as $field) {
            if (array_key_exists($field, $post)) {
                $input[$field] = $post[$field];
            }
        }
        if (count($input) > 1 && !$risk->update($input)) {
            return false;
        }
        $action = new RiskTreatmentAction();
        foreach ($updates as $id => $values) {
            if (!$action->getFromDB($id)) {
                continue;
            }
            $current = [
                'cost'            => self::nullableFloat($action->fields['cost'] ?? null),
                'reduction_share' => self::nullableFloat($action->fields['reduction_share'] ?? null),
            ];
            if ($current !== $values) {
                $action->update(['id' => $id] + $values);
            }
        }
        Session::addMessageAfterRedirect(htmlescape(__('Financial estimate saved.', 'grcmanager')));

        return true;
    }

    /**
     * Exposition totale par catégorie de risque (entités de la session) : risques estimés, pertes
     * annuelles estimées avant et après traitement (un risque sans estimation après traitement
     * compte pour sa valeur avant traitement) et perte évitée. Vide sans la lecture du registre des
     * risques ou si l'estimation est désactivée.
     *
     * @return array<string, array{count: int, before: float, after: float, avoided: float}>
     */
    public static function exposureByCategory(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $table = Risk::getTable();
        $totals = [];
        foreach (
            $DB->request([
                'SELECT' => ['category', 'financial_ale', 'financial_residual_ale'],
                'FROM'   => $table,
                'WHERE'  => array_merge(
                    [['NOT' => ['financial_ale' => null]], ['NOT' => ['status' => 'closed']]],
                    EntityPerimeter::criteria($table)
                ),
            ]) as $row
        ) {
            $category = (string) $row['category'];
            $before = (float) $row['financial_ale'];
            $after = $row['financial_residual_ale'] === null ? $before : (float) $row['financial_residual_ale'];
            $totals[$category] ??= ['count' => 0, 'before' => 0.0, 'after' => 0.0, 'avoided' => 0.0];
            $totals[$category]['count']++;
            $totals[$category]['before'] = round($totals[$category]['before'] + $before, 2);
            $totals[$category]['after'] = round($totals[$category]['after'] + $after, 2);
            $totals[$category]['avoided'] = round($totals[$category]['avoided'] + $before - $after, 2);
        }
        uasort($totals, static fn(array $a, array $b): int => $b['before'] <=> $a['before']);

        return $totals;
    }

    /**
     * Lignes lisibles de l'exposition par catégorie et total, pour le PDF du registre ; null si
     * l'estimation est désactivée ou sans droit.
     *
     * @return array{rows: list<array<string, mixed>>, total: array<string, mixed>, currency: string}|null
     */
    public static function reportData(): ?array
    {
        if (!self::canView()) {
            return null;
        }
        $labels = Risk::getCategories();
        $rows = [];
        $sum = ['count' => 0, 'before' => 0.0, 'after' => 0.0, 'avoided' => 0.0];
        foreach (self::exposureByCategory() as $category => $total) {
            $rows[] = ['category' => $labels[$category] ?? $category] + self::totalView($total);
            foreach ($sum as $key => $value) {
                $sum[$key] = $value + $total[$key];
            }
        }

        return ['rows' => $rows, 'total' => self::totalView($sum), 'currency' => Settings::currency()];
    }

    /**
     * @param array{count: int|float, before: float, after: float, avoided: float} $total
     *
     * @return array<string, mixed>
     */
    private static function totalView(array $total): array
    {
        return [
            'count'   => (int) $total['count'],
            'before'  => Settings::format(round($total['before'], 2)),
            'after'   => Settings::format(round($total['after'], 2)),
            'avoided' => Settings::format(round($total['avoided'], 2)),
        ];
    }

    /**
     * Carte « Exposition financière estimée par catégorie, avant traitement ».
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public static function exposureBeforeCard(array $params = []): array
    {
        return self::exposureCard(
            'before',
            self::ALE_SEARCH_OPTION,
            $params['label'] ?? __('Estimated annual exposure by risk category, before treatment', 'grcmanager')
        );
    }

    /**
     * Carte « Exposition financière estimée par catégorie, après traitement ».
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public static function exposureAfterCard(array $params = []): array
    {
        return self::exposureCard(
            'after',
            self::RESIDUAL_ALE_SEARCH_OPTION,
            $params['label'] ?? __('Estimated annual exposure by risk category, after treatment', 'grcmanager')
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function exposureCard(string $key, int $searchOption, string $label): array
    {
        $labels = Risk::getCategories();
        $data = [];
        foreach (self::exposureByCategory() as $category => $total) {
            $data[] = [
                'label'  => $labels[$category] ?? $category,
                'number' => round($total[$key]),
                'url'    => Risk::getSearchURL() . '?' . http_build_query([
                    'criteria' => [
                        ['field' => 2, 'searchtype' => 'equals', 'value' => $category],
                        [
                            'link' => 'AND', 'field' => self::ALE_SEARCH_OPTION,
                            'searchtype' => 'contains', 'value' => '>0',
                        ],
                    ],
                    'sort'     => $searchOption,
                    'order'    => 'DESC',
                    'reset'    => 'reset',
                ]),
            ];
        }

        return [
            'data'  => $data,
            'label' => $label,
            'icon'  => 'ti ti-report-money',
        ];
    }

    /**
     * Colonnes « Perte annuelle estimée » du registre des risques, avant et après traitement (si
     * l'estimation est activée).
     *
     * @return list<array<string, mixed>>
     */
    public static function searchOptions(string $table): array
    {
        if (!Settings::enabled()) {
            return [];
        }

        return [
            [
                'id'            => self::ALE_SEARCH_OPTION,
                'table'         => $table,
                'field'         => 'financial_ale',
                'name'          => __('Estimated annual loss before treatment', 'grcmanager'),
                'datatype'      => 'decimal',
                'massiveaction' => false,
            ],
            [
                'id'            => self::RESIDUAL_ALE_SEARCH_OPTION,
                'table'         => $table,
                'field'         => 'financial_residual_ale',
                'name'          => __('Estimated annual loss after treatment', 'grcmanager'),
                'datatype'      => 'decimal',
                'massiveaction' => false,
            ],
        ];
    }
}
