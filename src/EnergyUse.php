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
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\Compat\Base\EnergyUseBase;
use GlpiPlugin\Grcmanager\Install\EnergyTables;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyUseRules as Rules;
use GlpiPlugin\Grcmanager\Services\Energy\Iso50001ClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as AspectRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as NumberRules;
use GlpiPlugin\Grcmanager\Traits\Iso50001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Html;
use Location;
use Log;

/**
 * Issue #1812 : usages énergétiques et revue énergétique (ISO 50001:2018, exigence 6.3), page parente
 * de la rubrique « Énergie (ISO 50001) ».
 *
 * Un usage par fiche : énergie et famille d'usage, consommation annuelle estimée (kWh), significatif
 * ou non et pourquoi (choix de l'organisation, deux raisons proposées), variables pertinentes,
 * personnes dont le travail influe sur l'usage, pistes d'amélioration, dernière revue et périodicité
 * (prochaine revue recalculée à chaque enregistrement), lieu, responsable, non-conformité liée ou
 * créée, rattachée à ISO 50001. Les indicateurs (EnergyIndicator) et les plans d'action
 * (EnergyAction) citent l'usage qu'ils suivent.
 *
 * Aucun texte de norme n'est repris. Droits : ceux de la rubrique (SectionRights::ENERGY), l'accès à
 * ISO 50001 et la norme active (Iso50001ScopedTrait), les entités de la session.
 */
class EnergyUse extends EnergyUseBase
{
    use Iso50001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::ENERGY;

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '6.3';

    /** Clé étrangère de l'usage dans les indicateurs et les plans d'action. */
    public const FK = 'energyuses_id';

    /** Options de recherche des filtres. */
    public const SEARCH_SIGNIFICANT = 3;
    public const SEARCH_NEXT_REVIEW = 4;

    public static function getTable($classname = null)
    {
        return EnergyTables::USES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Use of energy', 'Uses of energy', $nb, 'grcmanager');
    }

    /** Onglet de la rubrique et menu : le nom de la page. */
    public static function getMenuName()
    {
        return __('Significant energy uses', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-bolt';
    }

    /** Entrée de la rubrique « Énergie » (src/Navigation/Section/EnergySection.php). */
    public static function getMenuContent()
    {
        return Menu::withSubPages(self::class, parent::getMenuContent());
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function energyLabels(): array
    {
        return [
            Rules::ENERGY_ELECTRICITY => __('Electricity', 'grcmanager'),
            Rules::ENERGY_GAS         => __('Natural gas', 'grcmanager'),
            Rules::ENERGY_FUEL        => __('Fuel oil and other fuels', 'grcmanager'),
            Rules::ENERGY_HEAT        => __('Heating or cooling network', 'grcmanager'),
            Rules::ENERGY_RENEWABLE   => __('Renewable energy produced on site', 'grcmanager'),
            Rules::ENERGY_OTHER       => __('Other', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function useLabels(): array
    {
        return [
            Rules::USE_IT             => __('IT: server rooms, data centre, equipment', 'grcmanager'),
            Rules::USE_HVAC           => __('Heating, ventilation and air conditioning', 'grcmanager'),
            Rules::USE_LIGHTING       => __('Lighting', 'grcmanager'),
            Rules::USE_PROCESS        => __('Production process and machines', 'grcmanager'),
            Rules::USE_COMPRESSED_AIR => __('Compressed air, pumps and motors', 'grcmanager'),
            Rules::USE_TRANSPORT      => __('Vehicles and transport', 'grcmanager'),
            Rules::USE_BUILDING       => __('Other building uses', 'grcmanager'),
            Rules::USE_OTHER          => __('Other', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            Rules::REASON_NONE        => Dropdown::EMPTY_VALUE,
            Rules::REASON_CONSUMPTION => __('High share of the consumption', 'grcmanager'),
            Rules::REASON_POTENTIAL   => __('Strong potential for improvement', 'grcmanager'),
            Rules::REASON_BOTH        => __('Both', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            Rules::STATE_NOT_SIGNIFICANT => __('Not significant', 'grcmanager'),
            Rules::STATE_NEVER_REVIEWED  => __('Significant, never reviewed', 'grcmanager'),
            Rules::STATE_REVIEW_OVERDUE  => __('Significant, review overdue', 'grcmanager'),
            Rules::STATE_REVIEWED        => __('Significant, reviewed', 'grcmanager'),
        ];
    }

    /**
     * Libellés de la colonne is_significant : PHP range les clés '1' et '0' en entiers.
     *
     * @return array<int, string>
     */
    public static function significanceLabels(): array
    {
        return [1 => __('Significant', 'grcmanager'), 0 => __('Not significant', 'grcmanager')];
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    protected static function fixedFields(): array
    {
        return ['users_id'];
    }

    protected static function selectChoices(): array
    {
        return [
            'energy_type'         => self::energyLabels(),
            'use_category'        => self::useLabels(),
            'significance_reason' => self::reasonLabels(),
            'is_significant'      => self::significanceLabels(),
        ];
    }

    /**
     * Normalise et vérifie la saisie, puis recalcule la prochaine revue.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::cleanInput($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Name the energy use.', 'grcmanager'));
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        $errors = [
            Rules::ERROR_NEGATIVE                   => __('The consumption cannot be negative.', 'grcmanager'),
            Rules::ERROR_OUT_OF_RANGE               => __('This value is too large.', 'grcmanager'),
            Rules::ERROR_REVIEW_FUTURE              => __(
                'The date of the last review cannot be in the future.',
                'grcmanager'
            ),
            Rules::ERROR_SIGNIFICANT_WITHOUT_REASON => __(
                'Say why this energy use is significant.',
                'grcmanager'
            ),
        ];
        $error = Rules::error($merged, CalibrationPlan::today());
        $message = $error !== '' ? $errors[$error] : $this->unreadableLinkMessage($input, [
            'locations_id'       => [Location::class, __('Choose a location you can view.', 'grcmanager')],
            'nonconformities_id' => [Nonconformity::class, __('Choose a nonconformity you can view.', 'grcmanager')],
        ]);
        if ($message !== '') {
            return self::refuse($message);
        }
        $input['next_review_date'] = Rules::nextReview(
            NumberRules::date($merged['last_review_date'] ?? null),
            Rules::reviewMonths($merged['review_months'] ?? null)
        );

        return $input;
    }

    /**
     * Saisie remise en forme : textes coupés, listes fermées, nombre, périodicité, date, identifiants.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function cleanInput(array $input, bool $isAdd): array
    {
        if (array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
        }
        $closed = [
            'energy_type'         => Rules::energy(...),
            'use_category'        => Rules::useCategory(...),
            'significance_reason' => Rules::reason(...),
            'review_months'       => Rules::reviewMonths(...),
        ];
        foreach ($closed as $field => $normalise) {
            if ($isAdd || array_key_exists($field, $input)) {
                $input[$field] = $normalise($input[$field] ?? null);
            }
        }
        if ($isAdd || array_key_exists('is_significant', $input)) {
            $input['is_significant'] = (int) (bool) ($input['is_significant'] ?? 0);
        }
        if (array_key_exists('annual_consumption', $input)) {
            $input['annual_consumption'] = NumberRules::number($input['annual_consumption']);
        }
        if (array_key_exists('last_review_date', $input)) {
            $input['last_review_date'] = NumberRules::date($input['last_review_date']);
        }
        $links = ['users_id_owner', 'locations_id', 'nonconformities_id'];
        foreach (array_intersect($links, array_keys($input)) as $field) {
            $input[$field] = AspectRules::id($input[$field]);
        }
        // Calculée à chaque enregistrement, jamais saisie.
        unset($input['next_review_date']);

        return $input;
    }

    /**
     * Usage supprimé : les indicateurs, les plans d'action et les relevés qui le citaient ne le citent
     * plus (les relevés restent, sans usage).
     */
    public function cleanDBonPurge()
    {
        global $DB;

        foreach ([EnergyTables::INDICATORS, EnergyTables::ACTIONS, EnergyTables::CONSUMPTIONS] as $table) {
            $DB->update($table, [self::FK => 0], [self::FK => (int) $this->getID()]);
        }
    }

    // ------------------------------------------------------------------
    // Objets liés (usages, indicateurs) et non-conformité
    // ------------------------------------------------------------------

    /**
     * Fiches de $itemtype que la session peut lire (entités), avec celle déjà liée.
     *
     * @param class-string<EnergyUse|EnergyIndicator> $itemtype
     * @return array<int, string>
     */
    public static function linkChoices(string $itemtype, int $current = 0): array
    {
        global $DB;

        $choices = [0 => Dropdown::EMPTY_VALUE];
        if (!$itemtype::canView()) {
            return $choices;
        }
        $table = $itemtype::getTable();
        $criteria = [
            'SELECT' => ['id', 'name'],
            'FROM'   => $table,
            'WHERE'  => EntityPerimeter::criteria($table),
            'ORDER'  => ['name ASC'],
            'LIMIT'  => 500,
        ];
        foreach ($DB->request($criteria) as $row) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }
        $linked = self::linked($itemtype, $current);
        if ($linked !== null) {
            $choices[$current] = $linked['name'];
        }

        return $choices;
    }

    /**
     * Nom et adresse d'une fiche liée que la session peut lire, null sinon.
     *
     * @param class-string<EnergyUse|EnergyIndicator> $itemtype
     * @return array{name: string, url: string}|null
     */
    public static function linked(string $itemtype, int $id): ?array
    {
        if (FormPreset::readableId($itemtype, $id) === 0) {
            return null;
        }
        $item = new $itemtype();
        $item->getFromDB($id);

        return ['name' => (string) $item->fields['name'], 'url' => $itemtype::getFormURLWithID($id)];
    }

    /**
     * Crée la non-conformité de l'usage (revue non faite, usage significatif non maîtrisé), rattachée
     * à ISO 50001 (6.3), une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        if (!$this->canCreateNonconformity()) {
            return 0;
        }
        $fields = $this->fields;
        $state = Rules::state($fields, CalibrationPlan::today());
        $lines = [
            sprintf(__('State: %s', 'grcmanager'), self::stateLabels()[$state]),
            sprintf(__('Energy: %s', 'grcmanager'), self::energyLabels()[Rules::energy($fields['energy_type'] ?? '')]),
        ];

        return $this->addLinkedNonconformity(
            sprintf(__('Energy use: %s', 'grcmanager'), (string) $fields['name']),
            $lines,
            (int) $fields['users_id_owner']
        );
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
            FormPreset::forget($this, ['nonconformities_id']);
            $this->fields = array_merge($this->fields, self::cleanInput($this->fields, true));
        }
        $fields = $this->fields;
        $state = Rules::state($fields, CalibrationPlan::today());
        $ncId = (int) ($fields['nonconformities_id'] ?? 0);
        $next = NumberRules::date($fields['next_review_date'] ?? null);
        $consumption = NumberRules::number($fields['annual_consumption'] ?? null);
        $isNew = $this->isNewItem();
        $query = [self::FK => (int) $this->getID()];

        TemplateRenderer::getInstance()->display('@grcmanager/energy_use_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'use_label'       => self::getTypeName(1),
            'energies'        => self::energyLabels(),
            'uses'            => self::useLabels(),
            'reasons'         => self::reasonLabels(),
            'max_months'      => Rules::MAX_REVIEW_MONTHS,
            'state_label'     => self::stateLabels()[$state],
            'state_style'     => Rules::stateStyle($state),
            'next_review'     => $next === null ? '' : Html::convDate($next),
            'consumption_tj'  => $consumption === null
                ? ''
                : EnvironmentalIndicator::formatNumber(Iso50001ClauseCatalog::kwhToTj($consumption)),
            'can_locations'   => (bool) Location::canView(),
            'location_label'  => Location::getTypeName(1),
            'nonconformities' => NonconformingOutput::nonconformityChoices($ncId),
            'nc'              => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'   => $this->canCreateNonconformity(),
            'indicator_url'   => !$isNew && EnergyIndicator::canCreate()
                ? EnergyIndicator::getFormURL() . '?' . http_build_query($query)
                : '',
            'action_url'      => !$isNew && EnergyAction::canCreate()
                ? EnergyAction::getFormURL() . '?' . http_build_query($query)
                : '',
            // Lot 3 : relevés de consommation de l'usage.
            'reading_url'     => !$isNew && EnergyConsumption::canCreate()
                ? EnergyConsumption::getFormURL() . '?' . http_build_query($query)
                : '',
            'recent_kwh'      => !$isNew && EnergyConsumption::canView()
                ? EnvironmentalIndicator::formatNumber(EnergyConsumption::recentKwh([self::FK => (int) $this->getID()]))
                : '',
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Recherche, liste et indicateurs
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $decimal = ['massiveaction' => false];

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            self::columnOption(1, 'name', self::getTypeName(1), 'itemlink'),
            self::columnOption(2, 'id', __('ID'), 'number'),
            self::columnOption(
                self::SEARCH_SIGNIFICANT,
                'is_significant',
                __('Significance', 'grcmanager'),
                'specific'
            ),
            self::columnOption(self::SEARCH_NEXT_REVIEW, 'next_review_date', __('Next review', 'grcmanager'), 'date'),
            self::columnOption(5, 'energy_type', __('Energy', 'grcmanager'), 'specific'),
            self::columnOption(6, 'use_category', __('Type of use', 'grcmanager'), 'specific'),
            self::columnOption(
                7,
                'annual_consumption',
                __('Estimated annual consumption (kWh)', 'grcmanager'),
                'decimal',
                $decimal
            ),
            self::columnOption(8, 'significance_reason', __('Why significant', 'grcmanager'), 'specific'),
            self::columnOption(9, 'last_review_date', __('Last review', 'grcmanager'), 'date'),
            self::columnOption(10, 'relevant_variables', __('Relevant variables', 'grcmanager'), 'text'),
            ...self::followUpOptions(11, __('Responsible for the energy use', 'grcmanager')),
        ];
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        if ($field === 'is_significant') {
            $significant = (int) $value === 1;

            return self::badge(
                self::significanceLabels()[$significant ? 1 : 0],
                Rules::stateStyle($significant ? Rules::STATE_REVIEWED : Rules::STATE_NOT_SIGNIFICANT)
            );
        }
        $labels = match ($field) {
            'energy_type'         => [self::energyLabels(), Rules::energy($value)],
            'use_category'        => [self::useLabels(), Rules::useCategory($value)],
            'significance_reason' => [self::reasonLabels(), Rules::reason($value)],
            default               => null,
        };
        if ($labels !== null) {
            return htmlescape($labels[0][$labels[1]]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Compteurs, entités de la session : usages, significatifs, significatifs jamais revus ou en
     * retard, significatifs sans indicateur, consommation annuelle estimée des usages significatifs
     * (kWh). Rien sans le droit.
     *
     * @return array{total: int, significant: int, review_due: int, uncovered: int, significant_kwh: float}
     */
    public static function indicators(): array
    {
        if (!self::canView()) {
            return ['total' => 0, 'significant' => 0, 'review_due' => 0, 'uncovered' => 0, 'significant_kwh' => 0.0];
        }
        $table = self::getTable();
        $indicators = EnergyTables::INDICATORS;

        return [
            'total'           => self::countIn([]),
            'significant'     => self::countIn(['is_significant' => 1]),
            'review_due'      => self::countIn([
                'is_significant' => 1,
                'OR'             => [
                    ['next_review_date' => null],
                    ['next_review_date' => ['<', CalibrationPlan::today()]],
                ],
            ]),
            'uncovered'       => self::countIn([
                'is_significant' => 1,
                'NOT'            => [
                    'id' => new QuerySubQuery([
                        'SELECT' => self::FK,
                        'FROM'   => $indicators,
                        'WHERE'  => EntityPerimeter::criteria($indicators),
                    ]),
                ],
            ]),
            'significant_kwh' => self::sumIn($table, ['is_significant' => 1]),
        ];
    }

    /** @param array<int|string, mixed> $where */
    private static function countIn(array $where): int
    {
        global $DB;

        $table = self::getTable();
        $row = $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => $table,
            'WHERE' => array_merge($where, EntityPerimeter::criteria($table)),
        ])->current();

        return (int) ($row['cpt'] ?? 0);
    }

    /** @param array<int|string, mixed> $where */
    private static function sumIn(string $table, array $where): float
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['SUM' => 'annual_consumption AS total'],
            'FROM'   => $table,
            'WHERE'  => array_merge($where, EntityPerimeter::criteria($table)),
        ])->current();

        return (float) ($row['total'] ?? 0);
    }

    /** Liste filtrée sur une option de recherche. */
    public static function filteredUrl(int $option, string $value): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'reset'    => 'reset',
            'criteria' => [['field' => $option, 'searchtype' => 'equals', 'value' => $value]],
        ]);
    }

    /** Encadré de la liste : usages significatifs, revues à faire, usages sans indicateur. */
    public static function showOverview(): void
    {
        $counts = self::indicators();

        TemplateRenderer::getInstance()->display('@grcmanager/energy_use_overview.html.twig', [
            'counts'          => $counts,
            'significant_kwh' => EnvironmentalIndicator::formatNumber($counts['significant_kwh']),
            'significant_url' => self::filteredUrl(self::SEARCH_SIGNIFICANT, '1'),
            'requirements_url' => Iso50001Requirements::url(),
            'add_url'         => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /**
     * Carte « Usages énergétiques significatifs ». Vide sans le droit de la rubrique, l'accès à
     * ISO 50001 ou la norme active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function significantCard(array $params = []): array
    {
        $visible = self::canView();

        return [
            'number' => $visible ? self::indicators()['significant'] : 0,
            'url'    => $visible ? self::filteredUrl(self::SEARCH_SIGNIFICANT, '1') : '',
            'label'  => $params['label'] ?? __('Significant energy uses', 'grcmanager'),
            'icon'   => 'ti ti-bolt',
        ];
    }
}
