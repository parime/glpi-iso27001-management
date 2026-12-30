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
use GlpiPlugin\Grcmanager\Compat\Base\EnvironmentalEmergencyBase;
use GlpiPlugin\Grcmanager\Install\EnvironmentalEmergencyTables;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as AspectRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalEmergencyRules as Rules;
use GlpiPlugin\Grcmanager\Traits\Iso14001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Html;
use Location;
use Log;

/**
 * Issue #1506 (lot 2) : situations d'urgence environnementales (ISO 14001, exigence 8.2), page de la
 * rubrique « Environnement (ISO 14001) ».
 *
 * Un scénario par fiche : aspect environnemental lié (en général un aspect en situation d'urgence),
 * lieu, ce qui peut arriver et ses conséquences, moyens d'intervention, actions pour maîtriser
 * l'événement et en limiter les conséquences, contacts à alerter, personne qui déclenche et coordonne
 * la réponse, scénario de crise du plan de continuité lié (module de continuité existant, lu avec ses
 * propres droits), exercices (périodicité, dernier exercice, résultat, retour d'expérience),
 * non-conformité liée ou créée, rattachée à ISO 14001. Le compte rendu d'exercice se joint dans
 * l'onglet Documents ; l'historique garde les exercices précédents.
 *
 * Sources publiques et choix par défaut : EnvironmentalEmergencyRules (directive Seveso III). Aucun
 * texte de norme n'est repris. Droits : ceux de la rubrique (SectionRights::ENVIRONMENT), l'accès à
 * ISO 14001 et la norme active (Iso14001ScopedTrait), les entités de la session.
 */
class EnvironmentalEmergency extends EnvironmentalEmergencyBase
{
    use Iso14001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::ENVIRONMENT;

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '8.2';

    public const ASPECT_FK = 'environmentalaspects_id';
    public const CRISIS_FK = 'crisisscenarios_id';

    /** Options de recherche des filtres. */
    public const SEARCH_NEXT = 3;
    public const SEARCH_RESULT = 4;

    public static function getTable($classname = null)
    {
        return EnvironmentalEmergencyTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Environmental emergency situation', 'Environmental emergency situations', $nb, 'grcmanager');
    }

    public static function getMenuName()
    {
        return __('Emergency preparedness and response', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-urgent';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function resultLabels(): array
    {
        return [
            Rules::RESULT_SUCCESS => __('Response worked as planned', 'grcmanager'),
            Rules::RESULT_PARTIAL => __('Response partly worked', 'grcmanager'),
            Rules::RESULT_FAILED  => __('Response did not work', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            Rules::STATE_NEVER   => __('Never exercised', 'grcmanager'),
            Rules::STATE_OVERDUE => __('Exercise overdue', 'grcmanager'),
            Rules::STATE_SOON    => __('Exercise due within 30 days', 'grcmanager'),
            Rules::STATE_OK      => __('Exercised on time', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function readinessLabels(): array
    {
        return [
            Rules::READY_MEANS   => __('the response equipment and resources', 'grcmanager'),
            Rules::READY_ACTIONS => __('the response actions', 'grcmanager'),
            Rules::READY_LEAD    => __('the person who triggers and coordinates the response', 'grcmanager'),
            Rules::READY_ALERT   => __('the authorities and services to alert', 'grcmanager'),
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
        return ['last_exercise_result' => ['' => Dropdown::EMPTY_VALUE] + self::resultLabels()];
    }

    /**
     * Normalise et vérifie la saisie, puis recalcule la date du prochain exercice.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::cleanInput($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Name the emergency situation.', 'grcmanager'));
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        $errors = [
            Rules::ERROR_EXERCISE_FUTURE     => __('The date of the exercise cannot be in the future.', 'grcmanager'),
            Rules::ERROR_RESULT_WITHOUT_DATE => __('Give the date of the exercise with its result.', 'grcmanager'),
            Rules::ERROR_DATE_WITHOUT_RESULT => __('Give the result of the exercise with its date.', 'grcmanager'),
            Rules::ERROR_LESSONS_MISSING     => __(
                'Write the lessons learned: the response did not fully work.',
                'grcmanager'
            ),
        ];
        $error = Rules::error($merged, CalibrationPlan::today());
        $message = $error !== '' ? $errors[$error] : $this->unreadableLinkMessage($input, [
            self::ASPECT_FK      => [
                EnvironmentalAspect::class,
                __('Choose an environmental aspect you can view.', 'grcmanager'),
            ],
            self::CRISIS_FK      => [CrisisScenario::class, __('Choose a crisis scenario you can view.', 'grcmanager')],
            'locations_id'       => [Location::class, __('Choose a location you can view.', 'grcmanager')],
            'nonconformities_id' => [Nonconformity::class, __('Choose a nonconformity you can view.', 'grcmanager')],
        ]);
        if ($message !== '') {
            return self::refuse($message);
        }
        $input['next_exercise_date'] = Rules::nextExercise(
            Rules::date($merged['last_exercise_date'] ?? null),
            Rules::months($merged['exercise_months'] ?? null)
        );

        return $input;
    }

    /**
     * Saisie remise en forme : nom coupé, résultat, périodicité, dates, identifiants.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function cleanInput(array $input, bool $isAdd): array
    {
        if (array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
        }
        if ($isAdd || array_key_exists('exercise_months', $input)) {
            $input['exercise_months'] = Rules::months($input['exercise_months'] ?? null);
        }
        if (array_key_exists('last_exercise_result', $input)) {
            $input['last_exercise_result'] = Rules::result($input['last_exercise_result']);
        }
        if (array_key_exists('last_exercise_date', $input)) {
            $input['last_exercise_date'] = Rules::date($input['last_exercise_date']);
        }
        $links = [self::ASPECT_FK, self::CRISIS_FK, 'locations_id', 'users_id_owner', 'nonconformities_id'];
        foreach (array_intersect($links, array_keys($input)) as $field) {
            $input[$field] = AspectRules::id($input[$field]);
        }
        // Calculée à chaque enregistrement, jamais saisie.
        unset($input['next_exercise_date']);

        return $input;
    }

    // ------------------------------------------------------------------
    // Objets liés
    // ------------------------------------------------------------------

    /**
     * Choix d'un objet lisible du registre $itemtype (entités de la session), avec l'objet déjà lié.
     *
     * @param class-string<\CommonDBTM> $itemtype registre lié (Issue #1812 : aussi ceux de l'énergie)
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
     * Nom et adresse d'un objet lié que la session peut lire, null sinon.
     *
     * @param class-string<\CommonDBTM> $itemtype registre lié (Issue #1812 : aussi ceux de l'énergie)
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

    /** Aspect supprimé : les situations d'urgence qui le citaient ne le citent plus. */
    public static function forgetAspect(EnvironmentalAspect $aspect): void
    {
        global $DB;

        $DB->update(self::getTable(), [self::ASPECT_FK => 0], [self::ASPECT_FK => (int) $aspect->getID()]);
    }

    // ------------------------------------------------------------------
    // Non-conformité liée
    // ------------------------------------------------------------------

    /**
     * Crée la non-conformité de la situation d'urgence (exercice raté, moyen manquant), rattachée à
     * ISO 14001 (8.2), une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        if (!$this->canCreateNonconformity()) {
            return 0;
        }
        $fields = $this->fields;
        $lines = [];
        $result = Rules::result($fields['last_exercise_result'] ?? '');
        if ($result !== Rules::RESULT_NONE) {
            $lines[] = sprintf(
                __('Last exercise: %1$s, %2$s', 'grcmanager'),
                Html::convDate((string) $fields['last_exercise_date']),
                self::resultLabels()[$result]
            );
        }
        $lessons = trim((string) ($fields['lessons_learned'] ?? ''));
        if ($lessons !== '') {
            $lines[] = sprintf(__('Lessons learned: %s', 'grcmanager'), $lessons);
        }
        $empty = Rules::notReady($fields);
        if ($empty !== []) {
            $lines[] = sprintf(
                __('Not described yet: %s', 'grcmanager'),
                implode(', ', array_map(static fn (string $k): string => self::readinessLabels()[$k], $empty))
            );
        }

        return $this->addLinkedNonconformity(
            sprintf(__('Environmental emergency: %s', 'grcmanager'), (string) $fields['name']),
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
            // Aspect repris de l'adresse (bouton de la fiche de l'aspect) seulement s'il est lisible.
            FormPreset::forget($this, ['nonconformities_id', self::CRISIS_FK]);
            $aspectId = FormPreset::readableId(EnvironmentalAspect::class, (int) ($options[self::ASPECT_FK] ?? 0));
            $this->fields[self::ASPECT_FK] = $aspectId;
            $this->fields['exercise_months'] = Rules::DEFAULT_MONTHS;
            if ($aspectId > 0) {
                $aspect = new EnvironmentalAspect();
                $aspect->getFromDB($aspectId);
                $this->fields['name'] = (string) $aspect->fields['name'];
                $this->fields['locations_id'] = (int) $aspect->fields['locations_id'];
            }
        }
        $fields = $this->fields;
        $state = Rules::exerciseState(
            $fields['last_exercise_date'] ?? null,
            $fields['exercise_months'] ?? null,
            CalibrationPlan::today()
        );
        $aspectId = (int) ($fields[self::ASPECT_FK] ?? 0);
        $crisisId = (int) ($fields[self::CRISIS_FK] ?? 0);
        $ncId = (int) ($fields['nonconformities_id'] ?? 0);
        $next = Rules::date($fields['next_exercise_date'] ?? null);

        TemplateRenderer::getInstance()->display('@grcmanager/environmental_emergency_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'aspect_fk'       => self::ASPECT_FK,
            'crisis_fk'       => self::CRISIS_FK,
            'aspect_label'    => EnvironmentalAspect::getTypeName(1),
            'aspects'         => self::linkChoices(EnvironmentalAspect::class, $aspectId),
            'aspect'          => self::linked(EnvironmentalAspect::class, $aspectId),
            'crises'          => self::linkChoices(CrisisScenario::class, $crisisId),
            'crisis'          => self::linked(CrisisScenario::class, $crisisId),
            'can_crises'      => (bool) CrisisScenario::canView(),
            'results'         => ['' => Dropdown::EMPTY_VALUE] + self::resultLabels(),
            'max_months'      => Rules::MAX_MONTHS,
            'state_label'     => self::stateLabels()[$state],
            'state_style'     => Rules::stateStyle($state),
            'next_exercise'   => $next === null ? '' : Html::convDate($next),
            'not_ready'       => $this->isNewItem() ? [] : array_map(
                static fn (string $k): string => self::readinessLabels()[$k],
                Rules::notReady($fields)
            ),
            'can_locations'   => (bool) Location::canView(),
            'location_label'  => Location::getTypeName(1),
            'nonconformities' => NonconformingOutput::nonconformityChoices($ncId),
            'nc'              => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'   => $this->canCreateNonconformity(),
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
            self::columnOption(1, 'name', __('Emergency situation', 'grcmanager'), 'itemlink'),
            self::columnOption(2, 'id', __('ID'), 'number'),
            self::columnOption(self::SEARCH_NEXT, 'next_exercise_date', __('Next exercise', 'grcmanager'), 'date'),
            self::columnOption(
                self::SEARCH_RESULT,
                'last_exercise_result',
                __('Result of the last exercise', 'grcmanager'),
                'specific'
            ),
            self::columnOption(5, 'last_exercise_date', __('Last exercise', 'grcmanager'), 'date'),
            self::columnOption(6, 'exercise_months', __('Exercise every (months)', 'grcmanager'), 'number'),
            self::columnOption(7, 'scenario', __('What can happen', 'grcmanager'), 'text'),
            self::columnOption(8, 'response_means', __('Response equipment and resources', 'grcmanager'), 'text'),
            self::columnOption(9, 'response_actions', __('Response actions', 'grcmanager'), 'text'),
            self::columnOption(10, 'alert_contacts', __('Authorities and services to alert', 'grcmanager'), 'text'),
            self::columnOption(11, 'lessons_learned', __('Lessons learned', 'grcmanager'), 'text'),
            [
                'id' => 12, 'table' => EnvironmentalAspect::getTable(), 'field' => 'name',
                'linkfield' => self::ASPECT_FK, 'name' => EnvironmentalAspect::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            ...self::followUpOptions(13, __('Triggers and coordinates the response', 'grcmanager')),
        ];
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if ($field === 'last_exercise_result') {
            $result = Rules::result(is_array($values) ? ($values[$field] ?? '') : $values);

            return $result === Rules::RESULT_NONE
                ? ''
                : self::badge(self::resultLabels()[$result], Rules::resultStyle($result));
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Indicateurs, entités de la session : scénarios, jamais exercés, exercice en retard, fiches
     * incomplètes, aspects significatifs en situation d'urgence sans scénario. Rien sans le droit.
     *
     * @return array{total: int, never: int, overdue: int, not_ready: int, uncovered: int}
     */
    public static function indicators(): array
    {
        $keys = ['total', 'never', 'overdue', 'not_ready', 'uncovered'];
        if (!self::canView()) {
            return array_fill_keys($keys, 0);
        }
        $table = self::getTable();
        $blank = static fn (string $field): array => ['OR' => [[$field => null], [$field => '']]];
        $counts = [
            'total'     => self::countIn($table, []),
            'never'     => self::countIn($table, ['last_exercise_date' => null]),
            'overdue'   => self::countIn($table, ['next_exercise_date' => ['<', CalibrationPlan::today()]]),
            'not_ready' => self::countIn($table, [
                'OR' => [
                    $blank('response_means'), $blank('response_actions'), $blank('alert_contacts'),
                    ['users_id_owner' => 0],
                ],
            ]),
        ];
        $aspects = EnvironmentalAspect::getTable();
        $counts['uncovered'] = EnvironmentalAspect::canView() ? self::countIn($aspects, [
            'situation'      => AspectRules::SITUATION_EMERGENCY,
            'is_significant' => 1,
            'NOT'            => [
                'id' => new QuerySubQuery([
                    'SELECT' => self::ASPECT_FK,
                    'FROM'   => $table,
                    'WHERE'  => EntityPerimeter::criteria($table),
                ]),
            ],
        ]) : 0;

        return $counts;
    }

    /** @param array<int|string, mixed> $where */
    private static function countIn(string $table, array $where): int
    {
        global $DB;

        $row = $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => $table,
            'WHERE' => array_merge($where, EntityPerimeter::criteria($table)),
        ])->current();

        return (int) ($row['cpt'] ?? 0);
    }

    /** Encadré de la liste : exercices jamais faits ou en retard, fiches incomplètes, aspects sans scénario. */
    public static function showOverview(): void
    {
        $counts = self::indicators();

        TemplateRenderer::getInstance()->display('@grcmanager/environmental_emergency_overview.html.twig', [
            'counts'      => $counts,
            'due_url'     => self::dueUrl(),
            'aspects_url' => EnvironmentalAspect::filteredUrl(
                EnvironmentalAspect::SEARCH_SITUATION,
                AspectRules::SITUATION_EMERGENCY
            ),
            'add_url'     => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /** Liste des scénarios jamais exercés (pas de prochain exercice) ou en retard. */
    public static function dueUrl(): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'reset'    => 'reset',
            // Un seul groupe, qui se combine en bloc avec les autres filtres de la liste.
            'criteria' => [['link' => 'AND', 'criteria' => [
                ['field' => self::SEARCH_NEXT, 'searchtype' => 'contains', 'value' => 'NULL'],
                [
                    'link'  => 'OR', 'field' => self::SEARCH_NEXT, 'searchtype' => 'lessthan',
                    'value' => CalibrationPlan::today(),
                ],
            ]]],
        ]);
    }

    /**
     * Carte « Exercices d'urgence environnementale en retard » : jamais exercés ou en retard. Vide sans
     * le droit de la rubrique, l'accès à ISO 14001 ou la norme active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function exercisesDueCard(array $params = []): array
    {
        $counts = self::indicators();

        return [
            'number' => $counts['never'] + $counts['overdue'],
            'url'    => self::canView() ? self::dueUrl() : '',
            'label'  => $params['label'] ?? __('Environmental emergency exercises due', 'grcmanager'),
            'icon'   => 'ti ti-urgent',
        ];
    }
}
