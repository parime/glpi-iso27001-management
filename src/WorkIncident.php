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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\WorkIncidentBase;
use GlpiPlugin\Grcmanager\Install\WorkIncidentTables;
use GlpiPlugin\Grcmanager\Services\Hse\WorkIncidentRules as Rules;
use GlpiPlugin\Grcmanager\Traits\Iso45001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Html;
use Location;
use Log;

/**
 * Issue #1508 (lot 2) : accidents du travail, incidents et presque-accidents (ISO 45001, exigence
 * 10.2), page de la rubrique « Santé et sécurité au travail (ISO 45001) ».
 *
 * Un événement par fiche : type (accident avec ou sans arrêt, de trajet, incident sans blessure,
 * presque-accident, situation dangereuse), date, unité de travail et lieu, risque du registre lié,
 * faits et mesures immédiates, analyse des causes, actions décidées, jours d'arrêt et référence de la
 * déclaration, responsable, statut, non-conformité liée ou créée, rattachée à ISO 45001.
 *
 * Aucune donnée de santé (RGPD, article 9) : ni nom de victime, ni nature de lésion, ni diagnostic ;
 * ces informations restent dans le dossier tenu par les ressources humaines et la santé au travail,
 * auquel la référence de la déclaration renvoie. Taux de fréquence et de gravité : WorkIncidentRules.
 *
 * Droits : celui de la rubrique (SectionRights::HSE), l'accès à ISO 45001 et la norme active
 * (Iso45001ScopedTrait), les entités de la session. Rien ne change automatiquement.
 */
class WorkIncident extends WorkIncidentBase
{
    use Iso45001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::HSE;

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '10.2';

    public const RISK_FK = 'plugin_grcmanager_occupationalrisks_id';

    /** Options de recherche des filtres (liste, cartes des indicateurs). */
    public const SEARCH_TYPE = 3;
    public const SEARCH_STATUS = 4;

    public static function getTable($classname = null)
    {
        return WorkIncidentTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Work accident or incident', 'Work accidents and incidents', $nb, 'grcmanager');
    }

    /** Onglet de la rubrique et menu : le nom de la page, pas celui d'un événement. */
    public static function getMenuName()
    {
        return __('Accidents, incidents and near misses', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-first-aid-kit';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return [
            Rules::TYPE_LOST_TIME           => __('Accident with lost time', 'grcmanager'),
            Rules::TYPE_NO_LOST_TIME        => __('Accident without lost time', 'grcmanager'),
            Rules::TYPE_COMMUTING           => __('Commuting accident', 'grcmanager'),
            Rules::TYPE_INCIDENT            => __('Incident without injury', 'grcmanager'),
            Rules::TYPE_NEAR_MISS           => __('Near miss', 'grcmanager'),
            Rules::TYPE_DANGEROUS_SITUATION => __('Dangerous situation reported', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_REPORTED => __('Reported, to analyse', 'grcmanager'),
            Rules::STATUS_ANALYSED => __('Analysed, actions in progress', 'grcmanager'),
            Rules::STATUS_CLOSED   => __('Closed, treated', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function missingLabels(): array
    {
        return [
            Rules::MISSING_ANALYSIS => __('the analysis of the causes', 'grcmanager'),
            Rules::MISSING_ACTIONS  => __('the actions decided', 'grcmanager'),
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
            'status'     => self::statusLabels(),
            'event_type' => self::typeLabels(),
        ];
    }

    /**
     * Normalise et vérifie la saisie : objet, date, statut et ce qu'il exige, lieu, risque et
     * non-conformité lisibles ; jours d'arrêt réservés aux accidents avec arrêt.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::normalize($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Describe the event in a few words.', 'grcmanager'));
        }

        $merged = $input + ($isAdd ? [] : $this->fields);
        $error = self::ruleError($merged);
        if ($error !== '') {
            return self::refuse($error);
        }
        if ($this->linksUnreadable($input, 'locations_id', Location::class)) {
            return self::refuse(__('Choose a location you can view.', 'grcmanager'));
        }
        if ($this->linksUnreadable($input, self::RISK_FK, OccupationalRisk::class)) {
            return self::refuse(__('Choose an occupational risk you can view.', 'grcmanager'));
        }
        if ($this->linksUnreadable($input, 'nonconformities_id', Nonconformity::class)) {
            return self::refuse(__('Choose a nonconformity you can view.', 'grcmanager'));
        }
        if (array_key_exists('event_type', $input) || array_key_exists('lost_days', $input)) {
            $input['lost_days'] = Rules::lostDays((string) $merged['event_type'], $merged['lost_days'] ?? 0);
        }

        return $input;
    }

    /**
     * Valeurs reçues remises en forme (textes coupés, listes fermées, dates, nombres).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function normalize(array $input, bool $isAdd): array
    {
        foreach (['name', 'work_unit', 'declaration_reference'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        if ($isAdd || array_key_exists('event_type', $input)) {
            $input['event_type'] = Rules::type($input['event_type'] ?? '');
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = Rules::status($input['status'] ?? Rules::STATUS_REPORTED);
        }
        if ($isAdd || array_key_exists('event_date', $input)) {
            $date = Rules::date($input['event_date'] ?? null);
            $input['event_date'] = $date ?? ($isAdd ? CalibrationPlan::today() : null);
        }
        foreach (['lost_days', 'users_id_owner', 'locations_id', self::RISK_FK, 'nonconformities_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::count($input[$field]);
            }
        }

        return $input;
    }

    /**
     * Message d'erreur des règles (date, ce que le statut exige), vide si tout va.
     *
     * @param array<string, mixed> $merged valeurs après la saisie
     */
    private static function ruleError(array $merged): string
    {
        $error = Rules::error($merged, CalibrationPlan::today());
        if ($error !== '') {
            return $error === 'date_future'
                ? __('The date of the event cannot be in the future.', 'grcmanager')
                : __('Give the date of the event.', 'grcmanager');
        }
        $missing = Rules::missing((string) ($merged['status'] ?? Rules::STATUS_REPORTED), $merged);
        if ($missing === []) {
            return '';
        }
        $labels = array_map(static fn (string $key): string => self::missingLabels()[$key], $missing);

        return sprintf(__('To set this status, give %s.', 'grcmanager'), implode(', ', $labels));
    }

    // ------------------------------------------------------------------
    // Non-conformité et risque liés
    // ------------------------------------------------------------------

    /**
     * Crée la non-conformité de l'événement, rattachée à ISO 45001 (10.2), une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        if (!$this->canCreateNonconformity()) {
            return 0;
        }
        $type = Rules::type($this->fields['event_type'] ?? '');
        $lines = [
            sprintf(__('Event: %s', 'grcmanager'), self::typeLabels()[$type]),
            sprintf(__('Date of the event: %s', 'grcmanager'), Html::convDate((string) $this->fields['event_date'])),
        ];
        if ((string) $this->fields['work_unit'] !== '') {
            $lines[] = sprintf(__('Work unit: %s', 'grcmanager'), (string) $this->fields['work_unit']);
        }
        foreach (['description', 'analysis'] as $field) {
            if (trim((string) $this->fields[$field]) !== '') {
                $lines[] = trim((string) $this->fields[$field]);
            }
        }

        return $this->addLinkedNonconformity(
            sprintf(__('Work accident or incident: %s', 'grcmanager'), (string) $this->fields['name']),
            $lines,
            (int) $this->fields['users_id_owner']
        );
    }

    /**
     * Risques du registre lisibles par la session, pour la liste de la fiche (500 au plus), avec le
     * risque déjà lié.
     *
     * @return array<int, string>
     */
    public static function riskChoices(int $current = 0): array
    {
        global $DB;

        $choices = [0 => \Dropdown::EMPTY_VALUE];
        if (!OccupationalRisk::canView()) {
            return $choices;
        }
        $table = OccupationalRisk::getTable();
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'work_unit'],
                'FROM'   => $table,
                'WHERE'  => EntityPerimeter::criteria($table),
                'ORDER'  => ['work_unit ASC', 'name ASC'],
                'LIMIT'  => 500,
            ]) as $row
        ) {
            $choices[(int) $row['id']] = sprintf('%s (%s)', (string) $row['name'], (string) $row['work_unit']);
        }
        $readable = $current > 0 && !isset($choices[$current]) ? self::linkedRisk($current) : null;
        if ($readable !== null) {
            $choices[$current] = $readable['name'];
        }

        return $choices;
    }

    /** @return array{name: string, url: string}|null */
    public static function linkedRisk(int $id): ?array
    {
        if (FormPreset::readableId(OccupationalRisk::class, $id) === 0) {
            return null;
        }
        $risk = new OccupationalRisk();
        $risk->getFromDB($id);

        return ['name' => (string) $risk->fields['name'], 'url' => OccupationalRisk::getFormURLWithID($id)];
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
            $this->fields['status'] = Rules::STATUS_REPORTED;
            $this->fields['event_type'] = Rules::type($this->fields['event_type'] ?? '');
            $this->fields['event_date'] = CalibrationPlan::today();
        }
        $ncId = (int) ($this->fields['nonconformities_id'] ?? 0);
        $riskId = (int) ($this->fields[self::RISK_FK] ?? 0);

        TemplateRenderer::getInstance()->display('@grcmanager/work_incident_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'types'           => self::typeLabels(),
            'statuses'        => self::statusLabels(),
            'risk_fk'         => self::RISK_FK,
            'risks'           => self::riskChoices($riskId),
            'risk'            => self::linkedRisk($riskId),
            'can_locations'   => (bool) Location::canView(),
            'location_label'  => Location::getTypeName(1),
            'nonconformities' => NonconformingOutput::nonconformityChoices($ncId),
            'nc'              => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'   => $this->canCreateNonconformity(),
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
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Event', 'grcmanager'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => self::SEARCH_TYPE, 'table' => $table, 'field' => 'event_type',
            'name' => __('Type of event', 'grcmanager'), 'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'event_date', 'name' => __('Date of the event', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'work_unit', 'name' => __('Work unit', 'grcmanager'),
            'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'lost_days', 'name' => __('Days lost', 'grcmanager'),
            'datatype' => 'number', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'declaration_reference',
            'name' => __('Declaration reference', 'grcmanager'), 'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'analysis', 'name' => __('Analysis of the causes', 'grcmanager'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'actions', 'name' => __('Actions decided', 'grcmanager'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 11, 'table' => OccupationalRisk::getTable(), 'field' => 'name', 'linkfield' => self::RISK_FK,
            'name' => OccupationalRisk::getTypeName(1), 'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 12, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_owner',
            'name' => __('Person in charge of the follow-up', 'grcmanager'), 'datatype' => 'dropdown',
            'right' => 'all', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 13, 'table' => 'glpi_locations', 'field' => 'completename', 'linkfield' => 'locations_id',
            'name' => Location::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 14, 'table' => Nonconformity::getTable(), 'field' => 'title',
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
        if ($field === 'event_type') {
            $type = Rules::type($value);

            return self::badge(self::typeLabels()[$type], Rules::typeStyle($type));
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Indicateurs depuis le début de la période, entités de la session : événements par type,
     * accidents avec arrêt, jours d'arrêt, taux de fréquence et de gravité si les heures travaillées
     * sont données ; et, toutes dates confondues, événements à analyser. Rien sans le droit de la page.
     *
     * @return array{types: array<string, int>, lost_time: int, lost_days: int, frequency: float|null,
     *     severity: float|null, to_analyse: int}
     */
    public static function indicators(int $months, int $hours): array
    {
        global $DB;

        $result = [
            'types' => array_fill_keys(Rules::TYPES, 0), 'lost_time' => 0, 'lost_days' => 0, 'frequency' => null,
            'severity' => null, 'to_analyse' => 0,
        ];
        if (!self::canView()) {
            return $result;
        }
        $table = self::getTable();
        $start = Rules::periodStart(CalibrationPlan::today(), $months);
        foreach (
            $DB->request([
                'SELECT' => ['event_type', 'lost_days'],
                'FROM'   => $table,
                'WHERE'  => array_merge([['event_date' => ['>=', $start]]], EntityPerimeter::criteria($table)),
            ]) as $row
        ) {
            $type = Rules::type($row['event_type']);
            $result['types'][$type]++;
            if ($type === Rules::TYPE_LOST_TIME) {
                $result['lost_time']++;
                $result['lost_days'] += (int) $row['lost_days'];
            }
        }
        $result['frequency'] = Rules::frequencyRate($result['lost_time'], $hours);
        $result['severity'] = Rules::severityRate($result['lost_days'], $hours);
        $row = $DB->request([
            'COUNT' => 'total',
            'FROM'  => $table,
            'WHERE' => array_merge(['status' => Rules::STATUS_REPORTED], EntityPerimeter::criteria($table)),
        ])->current();
        $result['to_analyse'] = (int) ($row['total'] ?? 0);

        return $result;
    }

    /** Adresse de la liste filtrée sur une option de recherche (« equals »). */
    public static function listUrl(int $field, string $value): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'criteria' => [['field' => $field, 'searchtype' => 'equals', 'value' => $value]],
            'reset'    => 'reset',
        ]);
    }

    /** Encadré de la liste : période, heures travaillées, événements par type, taux. */
    public static function showOverview(mixed $months = null, mixed $hours = null): void
    {
        $months = Rules::months($months);
        $hours = Rules::hours($hours);
        $indicators = self::indicators($months, $hours);
        $cards = [];
        foreach (Rules::TYPES as $type) {
            $cards[] = [
                'label' => self::typeLabels()[$type],
                'count' => $indicators['types'][$type],
                'style' => Rules::typeStyle($type),
                'url'   => self::listUrl(self::SEARCH_TYPE, $type),
            ];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/work_incident_overview.html.twig', [
            'months'         => $months,
            'periods'        => Rules::PERIODS,
            'hours'          => $hours > 0 ? $hours : '',
            'start'          => Html::convDate(Rules::periodStart(CalibrationPlan::today(), $months)),
            'action'         => self::getSearchURL(),
            'cards'          => $cards,
            'lost_time'      => $indicators['lost_time'],
            'lost_days'      => $indicators['lost_days'],
            'frequency'      => $indicators['frequency'],
            'severity'       => $indicators['severity'],
            'to_analyse'     => $indicators['to_analyse'],
            'to_analyse_url' => self::listUrl(self::SEARCH_STATUS, Rules::STATUS_REPORTED),
            'add_url'        => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /**
     * Carte « Accidents et incidents à analyser ». Sans le droit de la rubrique, l'accès à ISO 45001
     * ou la norme active, elle reste vide.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function toAnalyseCard(array $params = []): array
    {
        $count = self::canView() ? self::indicators(Rules::DEFAULT_PERIOD, 0)['to_analyse'] : 0;

        return [
            'number' => $count,
            'url'    => self::canView() ? self::listUrl(self::SEARCH_STATUS, Rules::STATUS_REPORTED) : '',
            'label'  => $params['label'] ?? __('Work accidents and incidents to analyse', 'grcmanager'),
            'icon'   => 'ti ti-first-aid-kit',
        ];
    }

    // ------------------------------------------------------------------
    // Purge
    // ------------------------------------------------------------------

    /**
     * Hooks::ITEM_PURGE sur un risque professionnel : l'événement reste au registre, sans lien.
     */
    public static function forgetRisk(OccupationalRisk $risk): void
    {
        global $DB;

        $DB->update(self::getTable(), [self::RISK_FK => 0], [self::RISK_FK => (int) $risk->getID()]);
    }
}
