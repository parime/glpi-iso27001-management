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
use GlpiPlugin\Grcmanager\Compat\Csrf;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\MaturityCampaignTables;
use GlpiPlugin\Grcmanager\Services\Control\ControlAutoTestRules;
use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionSettings;
use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalSettings;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentEffectivenessRules;
use Session;

/**
 * Issue #1444 : cotation résiduelle proposée d'après les mesures liées au risque (statut, dernier
 * test d'efficacité, maturité, tests automatiques) et les actions terminées de son plan, et alerte
 * quand une mesure
 * liée est en échec alors que le risque était jugé acceptable (clauses 6.1.3 et 8.3).
 *
 * Une proposition, jamais un changement automatique : la formule (ResidualSuggestionRules) est
 * expliquée mesure par mesure dans l'onglet « Risque résiduel proposé » de la fiche du risque ; le
 * propriétaire du risque (ou, sans propriétaire, toute personne qui peut modifier le risque)
 * l'accepte d'un clic. L'acceptation passe par Risk::update(), donc par la validation des
 * modifications de cotation (#885) quand elle est active ; sinon rien ne change.
 *
 * Droits : lecture du registre des risques et de ce risque (entité) ; les mesures prises en compte
 * sont celles de la SoA qui s'applique à l'entité du risque.
 */
class RiskResidualSuggestion extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return __('Suggested residual risk', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-wand';
    }

    public static function canView(): bool
    {
        return (bool) Risk::canView();
    }

    /** Page qui reçoit l'acceptation. */
    public static function getActionURL(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/riskresidualsuggestion.form.php';
    }

    /** Adresse de l'onglet de la fiche du risque. */
    public static function tabURL(int $riskId): string
    {
        return Risk::getFormURLWithID($riskId) . '&forcetab=' . rawurlencode(self::class . '$1');
    }

    // ------------------------------------------------------------------------------------------
    // Calcul.
    // ------------------------------------------------------------------------------------------

    /**
     * Mesures liées applicables au risque, dans la SoA qui s'applique à son entité, avec leur
     * dernier test retenu, leur maturité et leurs tests automatiques (issue #2012).
     *
     * @return list<array{id: int, code: string, status: string, test: ?string, maturity: ?int,
     *     auto_tests: array{passed: int, total: int, share: float}|null}>
     */
    public static function linkedControls(int $riskId, int $entityId): array
    {
        return self::linkedControlsOf([['id' => $riskId, 'entities_id' => $entityId]])[$riskId] ?? [];
    }

    /**
     * Issue 2042 : linkedControls() de plusieurs risques, lus ensemble.
     *
     * @param array<int, array<string, mixed>> $risks lignes des risques (id et entities_id)
     * @return array<int, list<array<string, mixed>>> risque => mesures liées
     */
    public static function linkedControlsOf(array $risks): array
    {
        global $DB;

        $entities = [];
        foreach ($risks as $risk) {
            $entities[(int) ($risk['id'] ?? 0)] = (int) ($risk['entities_id'] ?? 0);
        }
        $linked = array_fill_keys(array_keys($entities), []);
        $controls = [];
        foreach (array_chunk(array_keys($entities), 1000) as $riskIds) {
            foreach (
                $DB->request([
                    'SELECT'     => [
                        'links.plugin_grcmanager_risks_id', 'controls.id', 'controls.code',
                        'controls.implementation_status', 'controls.entities_id',
                    ],
                    'FROM'       => 'glpi_plugin_grcmanager_controls_risks AS links',
                    'INNER JOIN' => [
                        Control::getTable() . ' AS controls' => [
                            'FKEY' => ['links' => 'plugin_grcmanager_controls_id', 'controls' => 'id'],
                        ],
                    ],
                    'WHERE'      => [
                        'links.plugin_grcmanager_risks_id' => $riskIds,
                        ['NOT' => ['controls.applicability' => 'no']],
                    ],
                    'ORDER'      => 'controls.code ASC',
                ]) as $row
            ) {
                $riskId = (int) $row['plugin_grcmanager_risks_id'];
                // Seulement les mesures de la SoA qui s'applique à l'entité du risque.
                if ((int) $row['entities_id'] !== EntityPerimeter::soaEntity($entities[$riskId])) {
                    continue;
                }
                $id = (int) $row['id'];
                $controls[$id] = $id;
                $linked[$riskId][$id] = [
                    'id'       => $id,
                    'code'     => (string) $row['code'],
                    'status'   => (string) $row['implementation_status'],
                    'test'     => null,
                    'maturity' => null,
                    'auto_tests' => null,
                ];
            }
        }
        if ($controls === []) {
            return $linked;
        }
        $autoTests = self::autoTests(array_values($controls));
        $results = self::retainedTests(array_values($controls));
        $maturity = self::maturityLevels(array_values(array_unique(
            array_intersect_key($entities, array_filter($linked))
        )));
        foreach ($linked as $riskId => $rows) {
            $entityId = $entities[$riskId];
            foreach ($rows as $id => $control) {
                $rows[$id]['auto_tests'] = $autoTests[$id] ?? null;
                $rows[$id]['test'] = $results[$id] ?? null;
                $rows[$id]['maturity'] = $maturity[$entityId][$control['code']] ?? null;
            }
            $linked[$riskId] = array_values($rows);
        }

        return $linked;
    }

    /**
     * Dernier test retenu de chaque mesure (ResidualSuggestionRules::retainedTestResult()).
     *
     * @param list<int> $controlIds
     * @return array<int, string> mesure => résultat
     */
    public static function retainedTests(array $controlIds): array
    {
        global $DB;

        if ($controlIds === []) {
            return [];
        }
        $tests = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_controls_id', 'result', 'review_status'],
                'FROM'   => ControlTest::getTable(),
                'WHERE'  => ['plugin_grcmanager_controls_id' => $controlIds],
                'ORDER'  => ['test_date DESC', 'id DESC'],
            ]) as $row
        ) {
            $tests[(int) $row['plugin_grcmanager_controls_id']][] = [
                'result'        => (string) $row['result'],
                'review_status' => (string) ($row['review_status'] ?? ''),
            ];
        }
        $results = [];
        foreach ($tests as $controlId => $list) {
            $result = Rules::retainedTestResult($list);
            if ($result !== null) {
                $results[$controlId] = $result;
            }
        }

        return $results;
    }

    /**
     * Issue #2012 : tests automatiques actifs de chaque mesure, réussis à leur dernier relevé récent.
     *
     * @param list<int> $controlIds
     * @return array<int, array{passed: int, total: int, share: float}>
     */
    private static function autoTests(array $controlIds): array
    {
        global $DB;

        $tests = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_controls_id', 'is_active', 'last_result', 'last_check_date'],
                'FROM'   => ControlAutoTest::getTable(),
                'WHERE'  => ['plugin_grcmanager_controls_id' => $controlIds, 'is_active' => 1],
            ]) as $row
        ) {
            $tests[(int) $row['plugin_grcmanager_controls_id']][] = $row;
        }

        return array_filter(array_map(
            static fn (array $rows): ?array => ControlAutoTestRules::passingShare($rows, date('Y-m-d')),
            $tests
        ));
    }

    /**
     * Niveau actuel des mesures dans la campagne de maturité la plus récente de l'entité du risque
     * qui les évalue (#603).
     *
     * @param list<int> $entityIds
     * @return array<int, array<string, int>> entité => code => niveau de 0 à 5
     */
    private static function maturityLevels(array $entityIds): array
    {
        global $DB;

        if (!$DB->tableExists(MaturityCampaignTables::ASSESSMENTS)) {
            return [];
        }
        $levels = [];
        foreach (
            $DB->request([
                'SELECT'     => ['campaigns.entities_id', 'assessments.code', 'assessments.current_level'],
                'FROM'       => MaturityCampaignTables::ASSESSMENTS . ' AS assessments',
                'INNER JOIN' => [
                    MaturityCampaignTables::CAMPAIGNS . ' AS campaigns' => [
                        'FKEY' => ['assessments' => 'plugin_grcmanager_maturitycampaigns_id', 'campaigns' => 'id'],
                    ],
                ],
                'WHERE'      => [
                    'campaigns.entities_id' => $entityIds,
                    ['NOT' => ['assessments.current_level' => null]],
                ],
                'ORDER'      => ['campaigns.campaign_date DESC', 'campaigns.id DESC'],
            ]) as $row
        ) {
            $levels[(int) $row['entities_id']][(string) $row['code']] ??= (int) $row['current_level'];
        }

        return $levels;
    }

    /**
     * Proposition pour un risque : mesures et leur effet, actions, couverture, cotation proposée,
     * alerte.
     *
     * @param array<string, mixed>                     $risk     ligne du risque
     * @param list<array<string, mixed>>|null          $controls mesures (linkedControls()), lues si null
     * @param list<array<string, mixed>>|null          $actions  actions du plan, lues si null
     *
     * @return array{
     *     controls: list<array{id: int, code: string, status: string, test: ?string, maturity: ?int,
     *         auto_tests: array{passed: int, total: int, share: float}|null,
     *         effect: float, limited_by: string, failing: bool}>,
     *     actions_total: int,
     *     actions_done: int,
     *     coverage: float|null,
     *     suggestion: array{probability: string, impact: string, steps: int, level: string}|null,
     *     differs: bool,
     *     failing: int,
     *     acceptable: bool,
     *     alert: bool
     * }
     */
    public static function compute(array $risk, ?array $controls = null, ?array $actions = null): array
    {
        $riskId = (int) ($risk['id'] ?? 0);
        $controls ??= self::linkedControls($riskId, (int) ($risk['entities_id'] ?? 0));
        $actions ??= $riskId > 0 ? RiskTreatmentAction::getActionsForRisk($riskId) : [];
        $progress = TreatmentEffectivenessRules::planProgress(array_values(array_map(
            static fn (array $action): string => (string) ($action['status'] ?? ''),
            $actions
        )));

        $effects = [];
        $failing = 0;
        foreach ($controls as $index => $control) {
            $effect = Rules::controlEffect(
                (string) $control['status'],
                $control['test'] ?? null,
                isset($control['maturity']) ? (int) $control['maturity'] : null,
                isset($control['auto_tests']['share']) ? (float) $control['auto_tests']['share'] : null
            );
            $controls[$index] += $effect + ['auto_tests' => null];
            $effects[] = $effect['effect'];
            $failing += $effect['failing'] ? 1 : 0;
        }
        $coverage = Rules::coverage($effects, $progress['total'], $progress['done']);

        $suggestion = null;
        if ($coverage !== null) {
            $size = RiskMatrixConfig::size();
            $suggestion = Rules::suggest(
                (string) ($risk['probability'] ?? ''),
                (string) ($risk['impact'] ?? ''),
                (string) ($risk['residual_impact'] ?? ''),
                $coverage,
                ResidualSuggestionSettings::maxSteps(),
                RiskScale::probabilityKeys($size),
                RiskScale::impactKeys($size)
            );
            if ($suggestion !== null) {
                $suggestion['level'] = RiskMatrixConfig::scoring()->level(
                    $suggestion['probability'],
                    $suggestion['impact']
                );
            }
        }
        $acceptable = Rules::isJudgedAcceptable(
            (string) ($risk['treatment'] ?? ''),
            RiskAppetite::positionForRisk($risk)
        );

        return [
            'controls'      => array_values($controls),
            'actions_total' => $progress['total'],
            'actions_done'  => $progress['done'],
            'coverage'      => $coverage,
            'suggestion'    => $suggestion,
            'differs'       => $suggestion !== null && (
                $suggestion['probability'] !== (string) ($risk['residual_probability'] ?? '')
                || $suggestion['impact'] !== (string) ($risk['residual_impact'] ?? '')
            ),
            'failing'       => $failing,
            'acceptable'    => $acceptable,
            'alert'         => $acceptable && $failing > 0,
        ];
    }

    // ------------------------------------------------------------------------------------------
    // Acceptation.
    // ------------------------------------------------------------------------------------------

    /**
     * Le propriétaire du risque accepte la proposition ; sans propriétaire, toute personne qui
     * peut modifier le risque. Toujours avec le droit de modifier ce risque (entité).
     */
    public static function canAccept(Risk $risk): bool
    {
        $owner = (int) ($risk->fields['users_id'] ?? 0);

        return !$risk->isNewItem()
            && $risk->can($risk->getID(), UPDATE)
            && ($owner === 0 || $owner === (int) Session::getLoginUserID());
    }

    /**
     * Applique la proposition affichée ($probability, $impact) si elle est toujours celle que la
     * formule donne. Passe par Risk::update() : validation des modifications de cotation (#885),
     * niveau résiduel, appétence et historique de GLPI comme une saisie ordinaire.
     *
     * @return string 'applied', 'requested' (envoyée en validation), 'changed' (la proposition a
     *                changé depuis l'affichage), 'denied' ou 'failed'
     */
    public static function accept(Risk $risk, string $probability, string $impact): string
    {
        if (!self::canAccept($risk) || !ResidualSuggestionSettings::isEnabled()) {
            return 'denied';
        }
        $suggestion = self::compute($risk->fields)['suggestion'];
        if ($suggestion === null || $suggestion['probability'] !== $probability || $suggestion['impact'] !== $impact) {
            return 'changed';
        }
        $updated = $risk->update([
            'id'                    => $risk->getID(),
            'residual_probability'  => $probability,
            'residual_impact'       => $impact,
            '_rating_change_reason' => __(
                'Suggested residual risk accepted (linked controls and treatment plan).',
                'grcmanager'
            ),
        ]);
        if (!$updated) {
            return 'failed';
        }
        $risk->getFromDB($risk->getID());
        if (
            (string) $risk->fields['residual_probability'] === $probability
            && (string) $risk->fields['residual_impact'] === $impact
        ) {
            return 'applied';
        }

        return RiskRatingRequest::pendingForRisk($risk->getID()) !== null ? 'requested' : 'failed';
    }

    // ------------------------------------------------------------------------------------------
    // Alertes.
    // ------------------------------------------------------------------------------------------

    /**
     * Risques jugés acceptables, dans les entités de la session, dont une mesure liée est en échec
     * (dernier test retenu inefficace). Vide sans la lecture du registre des risques.
     *
     * @return list<int>
     */
    public static function alertingRiskIds(): array
    {
        global $DB;

        if (!Session::haveRight(Risk::$rightname, READ)) {
            return [];
        }
        $failingControls = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_controls_id'],
                'DISTINCT' => true,
                'FROM'   => ControlTest::getTable(),
                'WHERE'  => ['result' => Rules::FAILED_RESULT],
            ]) as $row
        ) {
            $failingControls[] = (int) $row['plugin_grcmanager_controls_id'];
        }
        $failingControls = array_keys(array_filter(
            self::retainedTests($failingControls),
            static fn (string $result): bool => $result === Rules::FAILED_RESULT
        ));
        if ($failingControls === []) {
            return [];
        }
        $riskIds = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_risks_id'],
                'DISTINCT' => true,
                'FROM'   => 'glpi_plugin_grcmanager_controls_risks',
                'WHERE'  => ['plugin_grcmanager_controls_id' => $failingControls],
            ]) as $row
        ) {
            $riskIds[] = (int) $row['plugin_grcmanager_risks_id'];
        }
        if ($riskIds === []) {
            return [];
        }
        $ids = [];
        foreach (
            $DB->request([
                'FROM'  => Risk::getTable(),
                'WHERE' => array_merge(['id' => $riskIds], EntityPerimeter::criteria(Risk::getTable())),
            ]) as $row
        ) {
            if (Rules::isJudgedAcceptable((string) ($row['treatment'] ?? ''), RiskAppetite::positionForRisk($row))) {
                $ids[] = (int) $row['id'];
            }
        }
        sort($ids);

        return $ids;
    }

    /**
     * Carte du tableau de bord « Risques jugés acceptables avec une mesure en échec ».
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function failingControlCard(array $params = []): array
    {
        $ids = self::alertingRiskIds();

        return [
            'number' => count($ids),
            'url'    => Risk::listUrlForIds($ids),
            'label'  => $params['label'] ?? __('Acceptable risks with a failing control', 'grcmanager'),
            'icon'   => 'ti ti-shield-x',
        ];
    }

    /**
     * Après l'enregistrement d'un test inefficace : signale les risques liés jugés acceptables, à
     * revoir (message seulement, rien n'est modifié).
     */
    public static function warnAfterFailedTest(int $controlId): void
    {
        if (!Session::haveRight(Risk::$rightname, READ)) {
            return;
        }
        $risks = [];
        foreach (Control::getLinkedRisks($controlId) as $riskId => $title) {
            $risk = new Risk();
            if (
                $risk->getFromDB((int) $riskId)
                && Rules::isJudgedAcceptable(
                    (string) $risk->fields['treatment'],
                    RiskAppetite::positionForRisk($risk->fields)
                )
            ) {
                $risks[] = (string) $title;
            }
        }
        if ($risks === []) {
            return;
        }
        $titles = implode(', ', array_map(static fn (string $title): string => '"' . $title . '"', $risks));
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            _n(
                'This control is now failing while it protects a risk judged acceptable: review %s '
                    . '(tab "Suggested residual risk").',
                'This control is now failing while it protects risks judged acceptable: review %s '
                    . '(tab "Suggested residual risk").',
                count($risks),
                'grcmanager'
            ),
            $titles
        )), false, WARNING);
    }

    // ------------------------------------------------------------------------------------------
    // Affichage.
    // ------------------------------------------------------------------------------------------

    /**
     * Badge et explication du signal qui limite l'effet d'une mesure.
     *
     * @param array<string, mixed> $control
     */
    private static function limitLabel(array $control): string
    {
        return match ($control['limited_by']) {
            Rules::LIMIT_TEST     => __('Limited by its latest test', 'grcmanager'),
            Rules::LIMIT_MATURITY => __('Limited by its maturity', 'grcmanager'),
            Rules::LIMIT_AUTO_TEST => __('Limited by its automated tests', 'grcmanager'),
            default               => __('Limited by its implementation status', 'grcmanager'),
        };
    }

    /**
     * Variables des gabarits (fiche du risque et onglet).
     *
     * @return array<string, mixed>
     */
    public static function present(Risk $risk): array
    {
        $result = self::compute($risk->fields);
        $probabilities = Risk::getProbabilities();
        $impacts = Risk::getImpacts();
        $statuses = Control::getImplementationStatuses();
        $tests = ControlTest::getResults();
        $controls = [];
        foreach ($result['controls'] as $control) {
            $controls[] = [
                'code'     => $control['code'],
                'title'    => Control::getControlTitle($control['code']),
                'url'      => Control::getFormURLWithID($control['id']),
                'status'   => $statuses[$control['status']] ?? $control['status'],
                'test'     => $control['test'] === null ? null : $tests[$control['test']] ?? null,
                'maturity' => $control['maturity'],
                'auto_tests' => $control['auto_tests'],
                'effect'   => (int) round($control['effect'] * 100),
                'limit'    => self::limitLabel($control),
                'failing'  => $control['failing'],
            ];
        }
        $suggestion = $result['suggestion'];

        return [
            'enabled'       => ResidualSuggestionSettings::isEnabled(),
            'max_steps'     => ResidualSuggestionSettings::maxSteps(),
            'controls'      => $controls,
            'actions_total' => $result['actions_total'],
            'actions_done'  => $result['actions_done'],
            'coverage'      => $result['coverage'] === null ? null : (int) round($result['coverage'] * 100),
            'suggestion'    => $suggestion === null ? null : [
                'probability'       => $suggestion['probability'],
                'impact'            => $suggestion['impact'],
                'probability_label' => $probabilities[$suggestion['probability']] ?? $suggestion['probability'],
                'impact_label'      => $impacts[$suggestion['impact']] ?? $suggestion['impact'],
                'steps'             => $suggestion['steps'],
                'badge'             => Risk::riskLevelBadgeData($suggestion['level']),
            ],
            'current'       => (string) ($risk->fields['residual_level'] ?? '') === '' ? null
                : Risk::riskLevelBadgeData((string) $risk->fields['residual_level']),
            'initial_probability' => $probabilities[(string) ($risk->fields['probability'] ?? '')] ?? '',
            'differs'       => $result['differs'],
            'failing'       => $result['failing'],
            'alert'         => $result['alert'],
            'can_accept'    => $result['differs'] && self::canAccept($risk),
            'has_owner'     => (int) ($risk->fields['users_id'] ?? 0) > 0,
            'approval'      => RatingApprovalSettings::isEnabled(),
            'pending'       => RatingApprovalSettings::isEnabled()
                && RiskRatingRequest::pendingForRisk($risk->getID()) !== null,
            'tab_url'       => self::tabURL($risk->getID()),
            'risk_id'       => $risk->getID(),
        ];
    }

    /**
     * Variables de la fiche du risque (_risk_residual_suggestion_fields.html.twig) : résumé de la
     * proposition et alerte, sous la cotation.
     *
     * @return array{residual_suggestion: array<string, mixed>|null}
     */
    public static function formData(Risk $risk, bool $isNew): array
    {
        if ($isNew || !self::canView()) {
            return ['residual_suggestion' => null];
        }

        return ['residual_suggestion' => self::present($risk)];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Risk || $item->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), 0, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Risk || $item->isNewItem() || !self::canView() || !$item->can($item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/_risk_residual_suggestion_tab.html.twig', [
            'rs'         => self::present($item),
            'action'     => self::getActionURL(),
            'csrf_token' => Csrf::token(),
        ]);

        return true;
    }
}
