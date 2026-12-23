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
use GlpiPlugin\Grcmanager\Compat\Base\EnvironmentalAspectBase;
use GlpiPlugin\Grcmanager\Install\EnvironmentalAspectTables;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as Rules;
use GlpiPlugin\Grcmanager\Traits\Iso14001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Location;
use Log;

/**
 * Issue #1506 (lot 1) : registre des aspects et impacts environnementaux (ISO 14001, exigence 6.1.2),
 * page de la rubrique « Environnement (ISO 14001) ».
 *
 * Un aspect par fiche : activité, produit ou service (et lieu de GLPI au besoin), famille d'aspect,
 * impact, aspect direct ou indirect, condition de fonctionnement (normale, anormale ou urgence),
 * cotation gravité x fréquence, obligation de conformité liée (registre des obligations, partagé entre
 * les normes) et attente des parties intéressées, moyens de maîtrise et leur efficacité, actions
 * prévues avec échéance et responsable, dernière revue, non-conformité liée ou créée, rattachée à
 * ISO 14001. La significativité est calculée (EnvironmentalAspectRules, critères publics d'EMAS) ;
 * aucun texte de norme n'est repris.
 *
 * Droits : celui de la rubrique (SectionRights::ENVIRONMENT), l'accès à ISO 14001 et la norme active
 * (Iso14001ScopedTrait), les entités de la session. Le statut est choisi par l'utilisateur ; seuls le
 * score et la significativité sont recalculés.
 */
class EnvironmentalAspect extends EnvironmentalAspectBase
{
    use Iso14001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::ENVIRONMENT;

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '6.1.2';

    /** Options de recherche des filtres (liste, cartes des indicateurs). */
    public const SEARCH_SIGNIFICANT = 3;
    public const SEARCH_STATUS = 4;
    public const SEARCH_SITUATION = 7;

    public static function getTable($classname = null)
    {
        return EnvironmentalAspectTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Environmental aspect', 'Environmental aspects', $nb, 'grcmanager');
    }

    /** Onglet de la rubrique et menu : le nom de la page. */
    public static function getMenuName()
    {
        return __('Environmental aspects and impacts', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-leaf';
    }

    /** Entrée de la rubrique « Environnement » (src/Navigation/Section/EnvironmentSection.php). */
    public static function getMenuContent()
    {
        return Menu::withSubPages(self::class, parent::getMenuContent());
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /**
     * Familles d'aspects, d'après l'annexe I, point 4.1, du règlement EMAS (CE) n° 1221/2009 :
     * https://eur-lex.europa.eu/legal-content/FR/TXT/?uri=CELEX:02009R1221-20190109
     *
     * @return array<string, string>
     */
    public static function categoryLabels(): array
    {
        return [
            Rules::CATEGORY_AIR       => __('Emissions to air', 'grcmanager'),
            Rules::CATEGORY_WATER     => __('Releases to water (including groundwater)', 'grcmanager'),
            Rules::CATEGORY_WASTE     => __('Waste (production, sorting, disposal)', 'grcmanager'),
            Rules::CATEGORY_LAND      => __('Use and contamination of land', 'grcmanager'),
            Rules::CATEGORY_ENERGY    => __('Energy use', 'grcmanager'),
            Rules::CATEGORY_RESOURCES => __('Natural resources and raw materials (including water)', 'grcmanager'),
            Rules::CATEGORY_MATERIALS => __('Additives, auxiliaries and semi-finished goods', 'grcmanager'),
            Rules::CATEGORY_NUISANCE  => __('Local nuisances (noise, vibration, odour, dust, visual)', 'grcmanager'),
            Rules::CATEGORY_TRANSPORT => __('Transport of goods and business travel', 'grcmanager'),
            Rules::CATEGORY_OTHER     => __('Other', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function situationLabels(): array
    {
        return [
            Rules::SITUATION_NORMAL    => __('Normal operation', 'grcmanager'),
            Rules::SITUATION_ABNORMAL  => __('Abnormal operation (start-up, shutdown, maintenance)', 'grcmanager'),
            Rules::SITUATION_EMERGENCY => __('Emergency situation (accident, spill, fire)', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function scopeLabels(): array
    {
        return [
            Rules::SCOPE_DIRECT   => __('Direct (under your control)', 'grcmanager'),
            Rules::SCOPE_INDIRECT => __('Indirect (influence on suppliers, customers, users)', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function controlLabels(): array
    {
        return [
            Rules::CONTROL_NONE      => __('No control in place', 'grcmanager'),
            Rules::CONTROL_PARTIAL   => __('Partly controlled', 'grcmanager'),
            Rules::CONTROL_EFFECTIVE => __('Effectively controlled', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_IDENTIFIED => __('Identified, to assess', 'grcmanager'),
            Rules::STATUS_ACTIONS    => __('Actions in progress', 'grcmanager'),
            Rules::STATUS_CONTROLLED => __('Controlled', 'grcmanager'),
        ];
    }

    /**
     * Libellés de la colonne is_significant (0 ou 1) : PHP range les clés '1' et '0' en entiers.
     *
     * @return array<int, string>
     */
    public static function significanceLabels(): array
    {
        return [1 => __('Significant', 'grcmanager'), 0 => __('Not significant', 'grcmanager')];
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            Rules::REASON_SCORE       => sprintf(
                __('severity x frequency of %d or more', 'grcmanager'),
                Rules::SIGNIFICANT_FROM
            ),
            Rules::REASON_LEGAL       => __('a linked compliance obligation', 'grcmanager'),
            Rules::REASON_STAKEHOLDER => __('a concern of interested parties', 'grcmanager'),
            Rules::REASON_EMERGENCY   => __('a serious emergency situation', 'grcmanager'),
        ];
    }

    /** @return array<int, string> */
    public static function severityScale(): array
    {
        return [
            1 => __('1 - Negligible, quickly reversible', 'grcmanager'),
            2 => __('2 - Limited, local and reversible', 'grcmanager'),
            3 => __('3 - Serious, lasting or beyond the site', 'grcmanager'),
            4 => __('4 - Major, irreversible or fragile environment', 'grcmanager'),
        ];
    }

    /** @return array<int, string> */
    public static function frequencyScale(): array
    {
        return [
            1 => __('1 - Exceptional', 'grcmanager'),
            2 => __('2 - Occasional (a few times a year)', 'grcmanager'),
            3 => __('3 - Frequent (monthly or weekly)', 'grcmanager'),
            4 => __('4 - Continuous or daily', 'grcmanager'),
        ];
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
            'status'          => self::statusLabels(),
            'aspect_category' => self::categoryLabels(),
            'situation'       => self::situationLabels(),
            'aspect_scope'    => self::scopeLabels(),
            'control_level'   => self::controlLabels(),
            'is_significant'  => self::significanceLabels(),
        ];
    }

    /**
     * Normalise et vérifie la saisie, puis recalcule le score et la significativité.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::cleanInput($input, $isAdd);
        foreach (
            [
                'name'     => __('Describe the environmental aspect.', 'grcmanager'),
                'activity' => __('Give the activity, product or service concerned.', 'grcmanager'),
            ] as $field => $message
        ) {
            if (($isAdd || array_key_exists($field, $input)) && ($input[$field] ?? '') === '') {
                return self::refuse($message);
            }
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        $message = self::inputError($merged) ?: $this->unreadableLinkMessage($input, [
            'locations_id'             => [Location::class, __('Choose a location you can view.', 'grcmanager')],
            'complianceobligations_id' => [
                ComplianceObligation::class,
                __('Choose a compliance obligation you can view.', 'grcmanager'),
            ],
            'nonconformities_id'       => [
                Nonconformity::class,
                __('Choose a nonconformity you can view.', 'grcmanager'),
            ],
        ]);
        if ($message !== '') {
            return self::refuse($message);
        }

        return array_merge($input, Rules::computed($merged));
    }

    /**
     * Saisie remise en forme : textes coupés, listes fermées, échelle, dates, identifiants.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function cleanInput(array $input, bool $isAdd): array
    {
        $closed = [
            'aspect_category' => Rules::category(...),
            'situation'       => Rules::situation(...),
            'aspect_scope'    => Rules::scope(...),
            'control_level'   => Rules::control(...),
            'status'          => Rules::status(...),
            'severity'        => Rules::scale(...),
            'frequency'       => Rules::scale(...),
        ];
        foreach ($closed as $field => $normalise) {
            if ($isAdd || array_key_exists($field, $input)) {
                $input[$field] = $normalise($input[$field] ?? null);
            }
        }
        foreach (['name', 'activity'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        foreach (['action_due_date', 'last_review_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        foreach (['users_id_owner', 'locations_id', 'complianceobligations_id', 'nonconformities_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::id($input[$field]);
            }
        }
        if (array_key_exists('stakeholder_concern', $input)) {
            $input['stakeholder_concern'] = (int) (bool) $input['stakeholder_concern'];
        }
        // Calculés à chaque enregistrement, jamais saisis.
        unset($input['score'], $input['is_significant']);

        return $input;
    }

    /**
     * Message d'erreur (date de revue future, ce que le statut exige), vide si tout va.
     *
     * @param array<string, mixed> $merged valeurs après la saisie
     */
    private static function inputError(array $merged): string
    {
        if (Rules::reviewInFuture($merged['last_review_date'] ?? null, CalibrationPlan::today())) {
            return __('The date of the last review cannot be in the future.', 'grcmanager');
        }
        $needed = [
            Rules::MISSING_ACTIONS   => __('the actions planned', 'grcmanager'),
            Rules::MISSING_DUE_DATE  => __('the due date of the actions', 'grcmanager'),
            Rules::MISSING_CONTROLS  => __('the controls in place', 'grcmanager'),
            Rules::MISSING_EFFECTIVE => __('an effective control', 'grcmanager'),
        ];
        $missing = array_map(static fn (string $key): string => $needed[$key], Rules::missing($merged));

        if ($missing === []) {
            return '';
        }

        return sprintf(__('To set this status, give %s.', 'grcmanager'), implode(', ', $missing));
    }

    // ------------------------------------------------------------------
    // Liens supprimés
    // ------------------------------------------------------------------

    /**
     * Issue #1506 (lots 2 et 3) : un aspect supprimé n'est plus cité par les situations d'urgence ni
     * par les indicateurs environnementaux.
     */
    public function cleanDBonPurge()
    {
        EnvironmentalEmergency::forgetAspect($this);
        EnvironmentalIndicator::forgetAspect($this);
    }

    /**
     * Obligation de conformité supprimée : les aspects qui la citaient ne la citent plus et leur
     * significativité est recalculée.
     */
    public static function forgetObligation(int $obligationId): void
    {
        global $DB;

        $table = self::getTable();
        $rows = iterator_to_array(
            $DB->request(['FROM' => $table, 'WHERE' => ['complianceobligations_id' => $obligationId]])
        );
        foreach ($rows as $row) {
            $row['complianceobligations_id'] = 0;
            $DB->update($table, ['complianceobligations_id' => 0] + Rules::computed($row), ['id' => (int) $row['id']]);
        }
    }

    // ------------------------------------------------------------------
    // Non-conformité liée
    // ------------------------------------------------------------------

    /**
     * Crée la non-conformité de l'aspect (maîtrise insuffisante, exigence légale non tenue), rattachée
     * à ISO 14001, une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        if (!$this->canCreateNonconformity()) {
            return 0;
        }
        $fields = $this->fields;
        $lines = [sprintf(__('Activity, product or service: %s', 'grcmanager'), (string) $fields['activity'])];
        $reasons = Rules::reasons($fields);
        if ($reasons !== []) {
            $lines[] = sprintf(
                __('Significant because of: %s', 'grcmanager'),
                implode(', ', array_map(static fn (string $r): string => self::reasonLabels()[$r], $reasons))
            );
        }
        $lines[] = sprintf(
            __('Control: %s', 'grcmanager'),
            self::controlLabels()[Rules::control($fields['control_level'] ?? '')]
        );
        $texts = [
            'impact'            => __('Impact: %s', 'grcmanager'),
            'existing_controls' => __('Controls in place: %s', 'grcmanager'),
        ];
        foreach ($texts as $field => $format) {
            $text = trim((string) ($fields[$field] ?? ''));
            if ($text !== '') {
                $lines[] = sprintf($format, $text);
            }
        }

        return $this->addLinkedNonconformity(
            sprintf(__('Environmental aspect: %s', 'grcmanager'), (string) $fields['name']),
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
            // Liens repris de l'adresse seulement s'ils sont lisibles (contrôlés à l'enregistrement).
            FormPreset::forget($this, ['nonconformities_id', 'complianceobligations_id']);
            $this->fields = array_merge($this->fields, self::cleanInput($this->fields, true));
        }
        $fields = $this->fields;
        $ncId = (int) ($fields['nonconformities_id'] ?? 0);
        $significant = (int) ($fields['is_significant'] ?? 0) === 1;
        $obligationId = (int) ($fields['complianceobligations_id'] ?? 0);

        TemplateRenderer::getInstance()->display('@grcmanager/environmental_aspect_form.html.twig', [
            'item'               => $this,
            'aspect_label'       => self::getTypeName(1),
            'params'             => $options,
            'categories'         => self::categoryLabels(),
            'situations'         => self::situationLabels(),
            'scopes'             => self::scopeLabels(),
            'controls'           => self::controlLabels(),
            'statuses'           => self::statusLabels(),
            'severities'         => self::severityScale(),
            'frequencies'        => self::frequencyScale(),
            'significant_from'   => Rules::SIGNIFICANT_FROM,
            'can_locations'      => (bool) Location::canView(),
            'location_label'     => Location::getTypeName(1),
            'obligations'        => [0 => Dropdown::EMPTY_VALUE] + LogCoverage::obligationChoices()
                + ($obligationId > 0 ? [$obligationId => sprintf('#%d', $obligationId)] : []),
            'obligation_url'     => $obligationId > 0 ? ComplianceObligation::getFormURLWithID($obligationId) : '',
            'obligations_url'    => ComplianceObligation::canView() ? ComplianceObligation::getSearchURL() : '',
            'significant'        => $significant,
            'significance_label' => self::significanceLabels()[$significant ? 1 : 0],
            'significance_style' => Rules::significanceStyle($significant),
            'reasons'            => array_map(
                static fn (string $r): string => self::reasonLabels()[$r],
                Rules::reasons($fields)
            ),
            'score'              => (int) ($fields['score'] ?? 0),
            'needs_action'       => !$this->isNewItem() && Rules::needsAction($fields),
            'nonconformities'    => NonconformingOutput::nonconformityChoices($ncId),
            'nc'                 => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'      => $this->canCreateNonconformity(),
            // Lot 2 : préparer la réponse à une situation d'urgence depuis l'aspect.
            'emergency_url'      => !$this->isNewItem()
                && Rules::situation($fields['situation'] ?? '') === Rules::SITUATION_EMERGENCY
                && EnvironmentalEmergency::canCreate()
                ? EnvironmentalEmergency::getFormURL() . '?' . http_build_query([
                    EnvironmentalEmergency::ASPECT_FK => (int) $this->getID(),
                ])
                : '',
            // Lot 3 : suivre un aspect significatif avec un indicateur.
            'indicator_url'      => !$this->isNewItem() && (int) ($fields['is_significant'] ?? 0) === 1
                && EnvironmentalIndicator::canCreate()
                ? EnvironmentalIndicator::getFormURL() . '?' . http_build_query([
                    EnvironmentalIndicator::ASPECT_FK => (int) $this->getID(),
                ])
                : '',
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Recherche, liste et indicateurs
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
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
            self::columnOption(self::SEARCH_STATUS, 'status', __('Status'), 'specific'),
            self::columnOption(5, 'activity', __('Activity, product or service', 'grcmanager'), 'string'),
            self::columnOption(6, 'aspect_category', __('Type of aspect', 'grcmanager'), 'specific'),
            self::columnOption(
                self::SEARCH_SITUATION,
                'situation',
                __('Operating condition', 'grcmanager'),
                'specific'
            ),
            self::columnOption(8, 'aspect_scope', __('Direct or indirect', 'grcmanager'), 'specific'),
            self::columnOption(9, 'score', __('Score (severity x frequency)', 'grcmanager'), 'number'),
            self::columnOption(10, 'control_level', __('Control', 'grcmanager'), 'specific'),
            self::columnOption(11, 'action_due_date', __('Due date of the actions', 'grcmanager'), 'date'),
            self::columnOption(12, 'last_review_date', __('Last review', 'grcmanager'), 'date'),
            self::columnOption(13, 'impact', __('Environmental impact', 'grcmanager'), 'text'),
            self::columnOption(14, 'existing_controls', __('Controls in place', 'grcmanager'), 'text'),
            self::columnOption(15, 'planned_actions', __('Actions planned', 'grcmanager'), 'text'),
            self::columnOption(16, 'stakeholder_concern', __('Concern of interested parties', 'grcmanager'), 'bool'),
            [
                'id' => 21, 'table' => ComplianceObligation::getTable(), 'field' => 'title',
                'linkfield' => 'complianceobligations_id', 'name' => ComplianceObligation::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            ...self::followUpOptions(17, __('Person in charge of the actions', 'grcmanager')),
        ];
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $plain = [
            'aspect_category' => [Rules::category(...), self::categoryLabels()],
            'aspect_scope'    => [Rules::scope(...), self::scopeLabels()],
            'control_level'   => [Rules::control(...), self::controlLabels()],
        ];
        if (isset($plain[$field])) {
            [$normalize, $labels] = $plain[$field];

            return htmlescape($labels[$normalize(is_array($values) ? ($values[$field] ?? '') : $values)]);
        }

        return self::badgeValue($field, $values, [
            'is_significant' => [
                static fn (mixed $v): string => (int) $v === 1 ? '1' : '0',
                self::significanceLabels(),
                static fn (string $v): array => Rules::significanceStyle($v === '1'),
            ],
            'status'         => [Rules::status(...), self::statusLabels(), Rules::statusStyle(...)],
            'situation'      => [Rules::situation(...), self::situationLabels(), Rules::situationStyle(...)],
        ]) ?? parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Indicateurs du registre, entités de la session : aspects significatifs, significatifs sans
     * maîtrise efficace ni action prévue, situations d'urgence, actions en retard. Rien sans le droit
     * de la page.
     *
     * @return array{total: int, significant: int, needs_action: int, emergency: int, actions_overdue: int}
     */
    public static function indicators(): array
    {
        $keys = ['total', 'significant', 'needs_action', 'emergency', 'actions_overdue'];
        if (!self::canView()) {
            return array_fill_keys($keys, 0);
        }
        $criteria = [
            'total'           => [],
            'significant'     => ['is_significant' => 1],
            'needs_action'    => [
                'is_significant' => 1,
                'NOT'            => ['control_level' => Rules::CONTROL_EFFECTIVE],
                'OR'             => [['planned_actions' => null], ['planned_actions' => '']],
            ],
            'emergency'       => ['situation' => Rules::SITUATION_EMERGENCY],
            'actions_overdue' => [
                'NOT'             => ['status' => Rules::STATUS_CONTROLLED],
                'action_due_date' => ['<', CalibrationPlan::today()],
            ],
        ];

        return array_map(self::countMatching(...), $criteria);
    }

    /** @param array<int|string, mixed> $where */
    private static function countMatching(array $where): int
    {
        global $DB;

        $table = self::getTable();
        $result = $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => $table,
            'WHERE' => array_merge($where, EntityPerimeter::criteria($table)),
        ])->current();

        return (int) ($result['cpt'] ?? 0);
    }

    /** Liste filtrée sur une option de recherche. */
    public static function filteredUrl(int $option, string $value): string
    {
        $query = [
            'reset'    => 'reset',
            'criteria' => [['field' => $option, 'searchtype' => 'equals', 'value' => $value]],
        ];

        return self::getSearchURL() . '?' . http_build_query($query);
    }

    /** Encadré de la liste : aspects significatifs, à traiter, situations d'urgence, actions en retard. */
    public static function showOverview(): void
    {
        $counts = self::indicators();

        TemplateRenderer::getInstance()->display('@grcmanager/environmental_aspect_overview.html.twig', [
            'counts'          => $counts,
            'significant_url' => self::filteredUrl(self::SEARCH_SIGNIFICANT, '1'),
            'emergency_url'   => self::filteredUrl(self::SEARCH_SITUATION, Rules::SITUATION_EMERGENCY),
            'add_url'         => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /**
     * Carte « Aspects environnementaux significatifs ». Sans le droit de la rubrique, l'accès à
     * ISO 14001 ou la norme active, elle reste vide.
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
            'label'  => $params['label'] ?? __('Significant environmental aspects', 'grcmanager'),
            'icon'   => 'ti ti-leaf',
        ];
    }
}
