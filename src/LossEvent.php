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

use Change;
use CommonDBTM;
use CommonGLPI;
use CommonITILObject;
use CronTask;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\LossEventBase;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\LossEventTables;
use GlpiPlugin\Grcmanager\Services\Incident\PostMortem;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use GlpiPlugin\Grcmanager\Services\Risk\LossCriteriaConfig;
use GlpiPlugin\Grcmanager\Services\Risk\LossEventRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use Html;
use PluginGrcmanagerSecurityIncident;
use PluginGrcmanagerSecurityIncidentCost;
use Problem;
use Session;
use Ticket;

/**
 * Issue #1183 : base des événements de perte (pertes, quasi-accidents, gains), reliés à un risque
 * (rubrique « Analyses de risques », onglet « Événements de perte » des fiches du risque et de
 * l'incident),
 * du registre et aux tickets, problèmes, changements et incidents de sécurité de GLPI.
 *
 * Même droit que le registre des risques (registre sensible), dans les entités de la session.
 * L'historique des trois dernières années suggère la probabilité et l'impact de chaque risque
 * (LossEventRules) ; un risque dont la cotation actuelle est plus basse est signalé comme
 * sous-estimé, sur l'onglet « Événements de perte » de sa fiche, sur la page du registre et sur
 * une carte du tableau de bord. Un incident de sécurité résolu ou clos se reporte en un clic : le
 * formulaire reprend son titre, sa date, son risque, son ticket et le total de ses coûts. Rien
 * n'est modifié automatiquement sur la cotation du risque.
 *
 * Lot 2 : perte annuelle attendue (LossEventRules::history()) sur l'onglet de la fiche du risque,
 * enregistrée sur le risque (colonne triable et filtrable du registre, recalculée à chaque saisie
 * et chaque nuit) et totalisée par catégorie sur une carte du tableau de bord.
 */
class LossEvent extends LossEventBase
{
    // Issue #1481 : droit de la rubrique « Risques », comme le registre des risques.
    public const RIGHTNAME = SectionRights::RISK;

    /** Objets de GLPI qui documentent un événement : champ => classe. */
    public const LINK_FIELDS = [
        'tickets_id'                             => Ticket::class,
        'problems_id'                            => Problem::class,
        'changes_id'                             => Change::class,
        'plugin_grcmanager_securityincidents_id' => PluginGrcmanagerSecurityIncident::class,
    ];

    /** Tâche automatique quotidienne : perte annuelle attendue des risques. */
    public const CRON_NAME = 'lossexpectancy';

    /** Colonne « Perte annuelle attendue » du registre des risques (Risk::rawSearchOptions()). */
    public const ALE_SEARCH_OPTION = 26;

    /** Nombre maximal d'incidents proposés au report sur la page. */
    private const INCIDENTS_LIMIT = 30;

    public static function getTable($classname = null)
    {
        return LossEventTables::EVENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Loss event', 'Loss events', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-receipt-2';
    }

    /**
     * Natures d'événement et leurs libellés.
     *
     * @return array<string, string>
     */
    public static function getTypes(): array
    {
        return [
            Rules::TYPE_LOSS      => __('Loss', 'grcmanager'),
            Rules::TYPE_NEAR_MISS => __('Near miss', 'grcmanager'),
            Rules::TYPE_GAIN      => __('Gain', 'grcmanager'),
        ];
    }

    /**
     * Badge d'une nature d'événement.
     *
     * @return array{label: string, class: string, icon: string}
     */
    public static function typeStyle(string $type): array
    {
        $type = Rules::normalizeType($type);
        $label = self::getTypes()[$type];

        return match ($type) {
            Rules::TYPE_GAIN => [
                'label' => $label, 'class' => 'bg-green-subtle text-green-emphasis', 'icon' => 'ti-trending-up',
            ],
            Rules::TYPE_NEAR_MISS => [
                'label' => $label, 'class' => 'bg-orange-subtle text-orange-emphasis', 'icon' => 'ti-alert-triangle',
            ],
            default => [
                'label' => $label, 'class' => 'bg-red-subtle text-red-emphasis', 'icon' => 'ti-trending-down',
            ],
        };
    }

    /** Les incidents de sécurité sont-ils actifs et lisibles par l'utilisateur ? */
    public static function canViewIncidents(): bool
    {
        return (bool) SecurityIncidentModuleConfig::load()['securityincident_enabled']
            && PluginGrcmanagerSecurityIncident::canView();
    }

    public function prepareInputForAdd($input)
    {
        // L'événement appartient à l'entité de son risque quand elle est dans la session.
        $risk = new Risk();
        $riskId = (int) ($input['plugin_grcmanager_risks_id'] ?? 0);
        $active = array_map('intval', $_SESSION['glpiactiveentities'] ?? []);
        if ($riskId > 0 && $risk->getFromDB($riskId) && in_array((int) $risk->fields['entities_id'], $active, true)) {
            $input['entities_id'] = (int) $risk->fields['entities_id'];
        }
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        // L'auteur de la saisie est la personne connectée, jamais une valeur envoyée.
        $input['users_id'] = (int) Session::getLoginUserID();
        $input['event_type'] ??= Rules::TYPE_LOSS;

        return $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate($input);
        unset($input['users_id']);

        return $this->checkInput($input, false);
    }

    public function post_addItem()
    {
        self::refreshAnnualLossExpectancy([(int) $this->fields['plugin_grcmanager_risks_id']]);
    }

    public function post_updateItem($history = true)
    {
        $riskIds = [(int) $this->fields['plugin_grcmanager_risks_id']];
        if (isset($this->oldvalues['plugin_grcmanager_risks_id'])) {
            $riskIds[] = (int) $this->oldvalues['plugin_grcmanager_risks_id'];
        }
        self::refreshAnnualLossExpectancy($riskIds);
    }

    public function post_purgeItem()
    {
        self::refreshAnnualLossExpectancy([(int) $this->fields['plugin_grcmanager_risks_id']]);
    }

    /**
     * Recalcule la perte annuelle attendue enregistrée sur les risques donnés (tous si null), toutes
     * entités : vide sans perte réelle sur trois ans. Seule cette colonne change sur le risque.
     *
     * @param list<int>|null $riskIds
     *
     * @return int nombre de risques modifiés
     */
    public static function refreshAnnualLossExpectancy(?array $riskIds = null, ?string $today = null): int
    {
        global $DB;

        $risks = Risk::getTable();
        if (!$DB->tableExists(self::getTable()) || !$DB->fieldExists($risks, LossEventTables::ALE_FIELD)) {
            return 0;
        }
        if ($riskIds !== null) {
            $riskIds = array_values(array_unique(array_filter($riskIds, static fn(int $id): bool => $id > 0)));
            if ($riskIds === []) {
                return 0;
            }
        }
        $today ??= date('Y-m-d');
        $where = [['event_date' => ['>=', Rules::windowStart($today)]], ['event_date' => ['<=', $today]]];
        $where[] = $riskIds === null ? ['plugin_grcmanager_risks_id' => ['>', 0]]
            : ['plugin_grcmanager_risks_id' => $riskIds];
        $byRisk = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_risks_id', 'event_type', 'event_date', 'amount'],
                'FROM'   => self::getTable(),
                'WHERE'  => $where,
            ]) as $row
        ) {
            $byRisk[(int) $row['plugin_grcmanager_risks_id']][] = self::eventFacts($row);
        }
        // Risques concernés : ceux demandés, ou ceux qui ont une valeur ou un historique.
        $riskWhere = $riskIds !== null ? ['id' => $riskIds] : ['OR' => array_filter([
            ['NOT' => [LossEventTables::ALE_FIELD => null]],
            $byRisk !== [] ? ['id' => array_keys($byRisk)] : null,
        ])];
        $changed = 0;
        foreach (
            $DB->request([
                'SELECT' => ['id', LossEventTables::ALE_FIELD],
                'FROM'   => $risks,
                'WHERE'  => $riskWhere,
            ]) as $row
        ) {
            $ale = Rules::history($byRisk[(int) $row['id']] ?? [], $today)['ale'];
            $stored = $row[LossEventTables::ALE_FIELD];
            if (($stored === null) !== ($ale === null) || ($ale !== null && abs((float) $stored - $ale) >= 0.005)) {
                $DB->update($risks, [LossEventTables::ALE_FIELD => $ale], ['id' => (int) $row['id']]);
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return [
            'description' => __('Updates the annual loss expectancy of the risks (last three years)', 'grcmanager'),
        ];
    }

    public static function cronLossexpectancy(CronTask $task): int
    {
        $changed = self::refreshAnnualLossExpectancy();
        $task->addVolume($changed);

        return $changed > 0 ? 1 : 0;
    }

    /**
     * Contrôle des champs envoyés : titre, date et risque obligatoires, risque et objets liés
     * visibles par l'utilisateur. Refus avec un message, sans rien enregistrer.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = trim((string) ($input['name'] ?? ''));
            if ($input['name'] === '') {
                return self::refuse(__('Describe the event in a few words.', 'grcmanager'));
            }
        }
        if (array_key_exists('event_type', $input)) {
            $input['event_type'] = Rules::normalizeType($input['event_type']);
        }
        if ($isAdd || array_key_exists('event_date', $input)) {
            $input['event_date'] = Rules::normalizeDate($input['event_date'] ?? '');
            if ($input['event_date'] === '') {
                return self::refuse(__('Give the date of the event.', 'grcmanager'));
            }
        }
        if (array_key_exists('amount', $input)) {
            $input['amount'] = Rules::normalizeAmount($input['amount']);
        }
        if ($isAdd || array_key_exists('plugin_grcmanager_risks_id', $input)) {
            $input['plugin_grcmanager_risks_id'] = (int) ($input['plugin_grcmanager_risks_id'] ?? 0);
            $current = $isAdd ? 0 : (int) ($this->fields['plugin_grcmanager_risks_id'] ?? 0);
            if ($current > 0 && FormPreset::keepsLink(Risk::class, $input['plugin_grcmanager_risks_id'], $current)) {
                $input['plugin_grcmanager_risks_id'] = $current;
            } elseif (FormPreset::readableId(Risk::class, $input['plugin_grcmanager_risks_id']) === 0) {
                return self::refuse(__('Choose the risk of the register concerned by the event.', 'grcmanager'));
            }
        }
        foreach (self::LINK_FIELDS as $field => $itemtype) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $input[$field] = max(0, (int) $input[$field]);
            $current = $isAdd ? 0 : (int) ($this->fields[$field] ?? 0);
            if (FormPreset::keepsLink($itemtype, $input[$field], $current)) {
                $input[$field] = $current;
            } elseif ($input[$field] > 0 && !self::canSeeLinkedItem($itemtype, $input[$field])) {
                return self::refuse(__('A linked ticket, problem, change or incident cannot be found.', 'grcmanager'));
            }
        }

        return $input;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * L'objet lié existe-t-il et l'utilisateur peut-il le voir ?
     *
     * @param class-string $itemtype
     */
    private static function canSeeLinkedItem(string $itemtype, int $id): bool
    {
        if ($itemtype === PluginGrcmanagerSecurityIncident::class && !self::canViewIncidents()) {
            return false;
        }

        return FormPreset::readableId($itemtype, $id) > 0;
    }

    /**
     * Choix de risques : ceux des entités de la session.
     *
     * @return array<int, string>
     */
    public static function riskChoices(): array
    {
        global $DB;

        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title'],
                'FROM'   => Risk::getTable(),
                'WHERE'  => EntityPerimeter::criteria(Risk::getTable()),
                'ORDER'  => 'title',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['title'];
        }

        return $choices;
    }

    /**
     * Valeurs proposées par un incident de sécurité visible : titre, date, risque, ticket et total
     * de ses coûts (vide si l'incident est inconnu ou invisible).
     *
     * @return array<string, mixed>
     */
    public static function presetFromIncident(int $incidentId): array
    {
        if ($incidentId <= 0 || !self::canSeeLinkedItem(PluginGrcmanagerSecurityIncident::class, $incidentId)) {
            return [];
        }
        $incident = new PluginGrcmanagerSecurityIncident();
        $incident->getFromDB($incidentId);
        $tickets = SecurityIncidentTicket::getTicketIdsForIncident($incidentId);
        $ticketId = (int) ($tickets[0] ?? 0);

        return [
            'name'                                   => (string) $incident->fields['name'],
            'event_type'                             => Rules::TYPE_LOSS,
            'event_date'                             => Rules::normalizeDate((string) $incident->fields['date']),
            'amount'                                 => self::incidentCost($incidentId),
            'plugin_grcmanager_risks_id'             => (int) ($incident->fields['plugin_grcmanager_risks_id'] ?? 0),
            'plugin_grcmanager_securityincidents_id' => $incidentId,
            'tickets_id'                             => self::canSeeLinkedItem(Ticket::class, $ticketId)
                ? $ticketId : 0,
        ];
    }

    /** Total des coûts saisis sur un incident (temps, coût fixe, matériel). */
    public static function incidentCost(int $incidentId): float
    {
        return PostMortem::costTotal(
            (new PluginGrcmanagerSecurityIncidentCost())->find([
                'plugin_grcmanager_securityincidents_id' => $incidentId,
            ])
        );
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            $this->fields['event_type'] = Rules::TYPE_LOSS;
            $this->fields['event_date'] = date('Y-m-d');
            $preset = self::presetFromIncident((int) ($options['from_incident'] ?? 0));
            // Issue #1534 : risque reçu dans l'URL repris seulement s'il est lisible dans la session.
            FormPreset::forget($this, ['plugin_grcmanager_risks_id']);
            $riskId = FormPreset::readableId(Risk::class, (int) ($options['plugin_grcmanager_risks_id'] ?? 0));
            if ($riskId > 0) {
                $preset['plugin_grcmanager_risks_id'] = $riskId;
            }
            foreach ($preset as $field => $value) {
                $this->fields[$field] = $value;
            }
        }
        $risks = self::riskChoices();
        if (!isset($risks[(int) ($this->fields['plugin_grcmanager_risks_id'] ?? 0)])) {
            $this->fields['plugin_grcmanager_risks_id'] = 0;
        }

        TemplateRenderer::getInstance()->display('@grcmanager/loss_event_form.html.twig', [
            'item'           => $this,
            'params'         => $options,
            'types'          => self::getTypes(),
            'risks'          => $risks,
            'show_incidents' => self::canViewIncidents() && FormPreset::canChoose(
                PluginGrcmanagerSecurityIncident::class,
                (int) ($this->fields['plugin_grcmanager_securityincidents_id'] ?? 0)
            ),
            'incident_class' => PluginGrcmanagerSecurityIncident::class,
            'show_tickets'   => FormPreset::canChoose(Ticket::class, (int) ($this->fields['tickets_id'] ?? 0)),
            'show_problems'  => FormPreset::canChoose(Problem::class, (int) ($this->fields['problems_id'] ?? 0)),
            'show_changes'   => FormPreset::canChoose(Change::class, (int) ($this->fields['changes_id'] ?? 0)),
        ]);

        return true;
    }

    public function rawSearchOptions()
    {
        $tab = [];
        $tab[] = ['id' => 'common', 'name' => self::getTypeName(1)];
        $tab[] = [
            'id' => 1, 'table' => self::getTable(), 'field' => 'name', 'name' => __('Name'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = ['id' => 2, 'table' => self::getTable(), 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'];
        $tab[] = [
            'id' => 3, 'table' => self::getTable(), 'field' => 'event_type',
            'name' => __('Kind of event', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 4, 'table' => self::getTable(), 'field' => 'event_date',
            'name' => __('Date of the event', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 5, 'table' => self::getTable(), 'field' => 'amount', 'name' => __('Amount', 'grcmanager'),
            'datatype' => 'decimal',
        ];
        $tab[] = [
            'id' => 6, 'table' => Risk::getTable(), 'field' => 'title', 'name' => Risk::getTypeName(1),
            'datatype' => 'dropdown', 'linkfield' => 'plugin_grcmanager_risks_id', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 7, 'table' => 'glpi_tickets', 'field' => 'name', 'linkfield' => 'tickets_id',
            'name' => Ticket::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 8, 'table' => 'glpi_problems', 'field' => 'name', 'linkfield' => 'problems_id',
            'name' => Problem::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 9, 'table' => 'glpi_changes', 'field' => 'name', 'linkfield' => 'changes_id',
            'name' => Change::getTypeName(1), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 10, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
            'name' => __('Recorded by', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 11, 'table' => self::getTable(), 'field' => 'description', 'name' => __('Description'),
            'datatype' => 'text',
        ];
        foreach (EntityPerimeter::searchOptions(self::getTable()) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if ($field === 'event_type') {
            return htmlescape(self::getTypes()[Rules::normalizeType($values[$field] ?? '')]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if ($field === 'event_type') {
            return Dropdown::showFromArray($name, self::getTypes(), ['display' => false] + $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /**
     * Événements d'un risque, dans les entités de la session, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public static function eventsForRisk(int $riskId): array
    {
        global $DB;

        if ($riskId <= 0) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => array_merge(
                    ['plugin_grcmanager_risks_id' => $riskId],
                    EntityPerimeter::criteria(self::getTable())
                ),
                'ORDER' => ['event_date DESC', 'id DESC'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Événements des trois dernières années par risque (entités de la session). Repris par la
     * simulation de Monte-Carlo (RiskSimulation).
     *
     * @return array<int, list<array{type: string, date: string, amount: string}>>
     */
    public static function recentEventsByRisk(string $today): array
    {
        global $DB;

        $byRisk = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_risks_id', 'event_type', 'event_date', 'amount'],
                'FROM'   => self::getTable(),
                'WHERE'  => array_merge([
                    ['plugin_grcmanager_risks_id' => ['>', 0]],
                    ['event_date' => ['>=', Rules::windowStart($today)]],
                ], EntityPerimeter::criteria(self::getTable())),
            ]) as $row
        ) {
            $byRisk[(int) $row['plugin_grcmanager_risks_id']][] = self::eventFacts($row);
        }

        return $byRisk;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{type: string, date: string, amount: string}
     */
    private static function eventFacts(array $row): array
    {
        return [
            'type'   => (string) $row['event_type'],
            'date'   => (string) $row['event_date'],
            'amount' => (string) $row['amount'],
        ];
    }

    /**
     * Historique d'un risque, cotation suggérée et comparaison avec sa cotation actuelle.
     *
     * @param array<string, mixed>                                     $risk   ligne du risque
     * @param list<array{type: string, date: string, amount: string}> $events
     *
     * @return array<string, mixed>
     */
    public static function assessment(array $risk, array $events, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $size = RiskMatrixConfig::size();
        $probabilityKeys = RiskScale::probabilityKeys($size);
        $impactKeys = RiskScale::impactKeys($size);
        $criteria = LossCriteriaConfig::load();
        $summary = Rules::suggest(
            $events,
            $today,
            $probabilityKeys,
            $impactKeys,
            $criteria['frequency'],
            $criteria['amount']
        );
        $currentProbability = self::fold('probability', Rules::currentValue(
            (string) ($risk['residual_probability'] ?? ''),
            (string) ($risk['probability'] ?? '')
        ), $size);
        $currentImpact = self::fold('impact', Rules::currentValue(
            (string) ($risk['residual_impact'] ?? ''),
            (string) ($risk['impact'] ?? '')
        ), $size);

        return $summary + [
            'current_probability' => $currentProbability,
            'current_impact'      => $currentImpact,
            'underestimated'      => Rules::underestimatedAxes(
                $summary['probability'],
                $summary['impact'],
                $currentProbability,
                $currentImpact,
                $probabilityKeys,
                $impactKeys
            ),
            'amount_criteria_set' => Rules::boundsComplete($impactKeys, $criteria['amount']),
        ];
    }

    private static function fold(string $axis, string $value, int $size): string
    {
        return $value === '' ? '' : RiskScale::fold($axis, $value, $size);
    }

    /**
     * Risques des entités de la session que l'historique des pertes dit sous-estimés. Vide sans la
     * lecture du registre des risques.
     *
     * @return list<array<string, mixed>>
     */
    public static function underestimatedRisks(?string $today = null): array
    {
        global $DB;

        if (!Session::haveRight(self::RIGHTNAME, READ)) {
            return [];
        }
        $today ??= date('Y-m-d');
        $byRisk = self::recentEventsByRisk($today);
        if ($byRisk === []) {
            return [];
        }
        $list = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title', 'probability', 'impact', 'residual_probability', 'residual_impact'],
                'FROM'   => Risk::getTable(),
                'WHERE'  => array_merge(['id' => array_keys($byRisk)], EntityPerimeter::criteria(Risk::getTable())),
                'ORDER'  => 'title',
            ]) as $row
        ) {
            $assessment = self::assessment($row, $byRisk[(int) $row['id']], $today);
            if ($assessment['underestimated'] !== []) {
                $list[] = ['id' => (int) $row['id'], 'title' => (string) $row['title']] + $assessment;
            }
        }

        return $list;
    }

    /**
     * Incidents de sécurité résolus ou clos des trois dernières années, visibles, sans événement de
     * perte : à reporter dans la base (les plus récents d'abord).
     *
     * @return list<array<string, mixed>>
     */
    public static function incidentsToRecord(?string $today = null): array
    {
        global $DB;

        if (!Session::haveRight(self::RIGHTNAME, READ) || !self::canViewIncidents()) {
            return [];
        }
        $today ??= date('Y-m-d');
        $recorded = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_securityincidents_id'],
                'FROM'   => self::getTable(),
                'WHERE'  => [['plugin_grcmanager_securityincidents_id' => ['>', 0]]],
            ]) as $row
        ) {
            $recorded[(int) $row['plugin_grcmanager_securityincidents_id']] = true;
        }
        $table = PluginGrcmanagerSecurityIncident::getTable();
        $list = [];
        $incident = new PluginGrcmanagerSecurityIncident();
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => $table,
                'WHERE'  => array_merge([
                    'status'     => [CommonITILObject::SOLVED, CommonITILObject::CLOSED],
                    'is_deleted' => 0,
                    ['date' => ['>=', Rules::windowStart($today) . ' 00:00:00']],
                ], getEntitiesRestrictCriteria($table, '', '', true)),
                'ORDER'  => 'date DESC',
            ]) as $row
        ) {
            $id = (int) $row['id'];
            if (isset($recorded[$id]) || !$incident->getFromDB($id) || !$incident->can($incident->getID(), READ)) {
                continue;
            }
            $list[] = [
                'id'        => $id,
                'name'      => (string) $incident->fields['name'],
                'date_text' => (string) Html::convDate($incident->fields['date']),
                'url'       => PluginGrcmanagerSecurityIncident::getFormURLWithID($id),
                'cost_text' => Html::formatNumber(self::incidentCost($id)),
                'add_url'   => self::getFormURL() . '?from_incident=' . $id,
            ];
            if (count($list) >= self::INCIDENTS_LIMIT) {
                break;
            }
        }

        return $list;
    }

    /**
     * Libellés des axes sous-estimés.
     *
     * @param list<string> $axes
     *
     * @return list<string>
     */
    private static function axisLabels(array $axes): array
    {
        $labels = ['probability' => __('Likelihood', 'grcmanager'), 'impact' => __('Impact', 'grcmanager')];

        return array_values(array_map(static fn(string $axis): string => $labels[$axis] ?? $axis, $axes));
    }

    /**
     * Données d'affichage d'une évaluation (libellés des niveaux, montants formatés).
     *
     * @param array<string, mixed> $assessment
     *
     * @return array<string, mixed>
     */
    private static function assessmentView(array $assessment): array
    {
        $probabilities = Risk::getProbabilities();
        $impacts = Risk::getImpacts();
        $none = __('Not assessed', 'grcmanager');
        $probability = $assessment['probability'];
        $impact = $assessment['impact'];

        return [
            'losses'                => (int) $assessment['losses'],
            'near_misses'           => (int) $assessment['near_misses'],
            'gains'                 => (int) $assessment['gains'],
            'frequency_text'        => Html::formatNumber((float) $assessment['frequency']),
            'max_loss_text'         => Html::formatNumber((float) $assessment['max_loss']),
            'total_loss_text'       => Html::formatNumber((float) $assessment['total_loss']),
            'total_gain_text'       => Html::formatNumber((float) $assessment['total_gain']),
            'ale_text'              => $assessment['ale'] === null
                ? '' : Html::formatNumber((float) $assessment['ale']),
            'loss_frequency_text'   => Html::formatNumber((float) $assessment['loss_frequency']),
            'average_loss_text'     => Html::formatNumber((float) $assessment['average_loss']),
            'suggested_probability' => is_string($probability) ? ($probabilities[$probability] ?? $probability) : '',
            'suggested_impact'      => is_string($impact) ? ($impacts[$impact] ?? $impact) : '',
            'current_probability'   => $probabilities[(string) $assessment['current_probability']] ?? $none,
            'current_impact'        => $impacts[(string) $assessment['current_impact']] ?? $none,
            'underestimated'        => self::axisLabels($assessment['underestimated']),
            'amount_criteria_set'   => (bool) $assessment['amount_criteria_set'],
        ];
    }

    /**
     * Lignes d'événements pour un tableau.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private static function eventRows(array $rows): array
    {
        $list = [];
        foreach ($rows as $row) {
            $style = self::typeStyle((string) $row['event_type']);
            $list[] = [
                'name'        => (string) $row['name'],
                'url'         => self::getFormURLWithID((int) $row['id']),
                'date_text'   => (string) Html::convDate($row['event_date']),
                'amount_text' => (string) $row['event_type'] === Rules::TYPE_NEAR_MISS
                    ? '' : Html::formatNumber((float) $row['amount']),
                'type_label'  => $style['label'],
                'type_class'  => $style['class'],
                'type_icon'   => $style['icon'],
            ];
        }

        return $list;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!Session::haveRight(self::RIGHTNAME, READ) || !$item instanceof CommonDBTM || $item->isNewItem()) {
            return '';
        }
        if ($item instanceof Risk) {
            $count = $_SESSION['glpishow_count_on_tabs'] ? count(self::eventsForRisk($item->getID())) : 0;

            return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $count, null, self::getIcon());
        }
        if ($item instanceof PluginGrcmanagerSecurityIncident && self::canViewIncidents()) {
            return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), 0, null, self::getIcon());
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (
            !Session::haveRight(self::RIGHTNAME, READ) || !$item instanceof CommonDBTM || $item->isNewItem()
            || !$item->can($item->getID(), READ)
        ) {
            return false;
        }
        if ($item instanceof Risk) {
            $events = self::eventsForRisk($item->getID());
            $facts = array_values(array_map(self::eventFacts(...), $events));
            TemplateRenderer::getInstance()->display('@grcmanager/_loss_event_risk_tab.html.twig', [
                'rows'       => self::eventRows($events),
                'assessment' => self::assessmentView(self::assessment($item->fields, $facts)),
                'years'      => Rules::WINDOW_YEARS,
                'can_create' => self::canCreate(),
                'add_url'    => self::getFormURL() . '?plugin_grcmanager_risks_id=' . $item->getID(),
                'list_url'   => self::getSearchURL(),
                'config_url' => Session::haveRight(Installer::RIGHT_NAME, UPDATE)
                    ? ConfigTabs::anchorUrl('grc-loss-criteria-config') : '',
            ]);

            return true;
        }
        if ($item instanceof PluginGrcmanagerSecurityIncident && self::canViewIncidents()) {
            $rows = array_values((new self())->find(array_merge(
                ['plugin_grcmanager_securityincidents_id' => $item->getID()],
                EntityPerimeter::criteria(self::getTable())
            ), ['event_date DESC']));
            TemplateRenderer::getInstance()->display('@grcmanager/_loss_event_incident_tab.html.twig', [
                'rows'       => self::eventRows($rows),
                'cost_text'  => Html::formatNumber(self::incidentCost($item->getID())),
                'can_create' => self::canCreate(),
                'add_url'    => self::getFormURL() . '?from_incident=' . $item->getID(),
            ]);

            return true;
        }

        return false;
    }

    /**
     * Encadrés de la page du registre : risques sous-estimés et incidents à reporter.
     */
    public static function showOverview(): void
    {
        $underestimated = [];
        foreach (self::underestimatedRisks() as $risk) {
            $underestimated[] = [
                'title' => $risk['title'],
                'url'   => Risk::getFormURLWithID((int) $risk['id']),
            ] + self::assessmentView($risk);
        }
        TemplateRenderer::getInstance()->display('@grcmanager/loss_event_overview.html.twig', [
            'underestimated' => $underestimated,
            'incidents'      => self::incidentsToRecord(),
            'show_incidents' => self::canViewIncidents(),
            'can_create'     => self::canCreate(),
            'years'          => Rules::WINDOW_YEARS,
        ]);
    }

    /**
     * Perte annuelle attendue totale par catégorie de risque (entités de la session), calculée sur
     * l'historique comme sur la fiche du risque ; seules les catégories qui en ont une. Vide sans
     * la lecture du registre des risques.
     *
     * @return array<string, float> catégorie => total
     */
    public static function annualLossByCategory(?string $today = null): array
    {
        global $DB;

        if (!Session::haveRight(self::RIGHTNAME, READ)) {
            return [];
        }
        $today ??= date('Y-m-d');
        $byRisk = self::recentEventsByRisk($today);
        if ($byRisk === []) {
            return [];
        }
        $totals = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'category'],
                'FROM'   => Risk::getTable(),
                'WHERE'  => array_merge(['id' => array_keys($byRisk)], EntityPerimeter::criteria(Risk::getTable())),
            ]) as $row
        ) {
            $ale = Rules::history($byRisk[(int) $row['id']], $today)['ale'];
            if ($ale !== null) {
                $category = (string) $row['category'];
                $totals[$category] = round(($totals[$category] ?? 0.0) + $ale, 2);
            }
        }
        arsort($totals);

        return $totals;
    }

    /**
     * Carte du tableau de bord « Perte annuelle attendue par catégorie » : lien vers le registre
     * des risques filtré sur la catégorie, trié par perte annuelle attendue.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public static function annualLossByCategoryCard(array $params = []): array
    {
        $labels = Risk::getCategories();
        $data = [];
        foreach (self::annualLossByCategory() as $category => $total) {
            $data[] = [
                'label'  => $labels[$category] ?? $category,
                'number' => round($total),
                'url'    => Risk::getSearchURL() . '?' . http_build_query([
                    'criteria' => [
                        ['field' => 2, 'searchtype' => 'equals', 'value' => $category],
                        [
                            'link' => 'AND', 'field' => self::ALE_SEARCH_OPTION,
                            'searchtype' => 'contains', 'value' => '>0',
                        ],
                    ],
                    'sort'     => self::ALE_SEARCH_OPTION,
                    'order'    => 'DESC',
                    'reset'    => 'reset',
                ]),
            ];
        }

        return [
            'data'  => $data,
            'label' => $params['label'] ?? __('Annual loss expectancy by risk category', 'grcmanager'),
            'icon'  => 'ti ti-coin',
        ];
    }

    /**
     * Carte du tableau de bord « Risques sous-estimés d'après l'historique des pertes » (zéro sans
     * la lecture du registre des risques).
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public static function underestimatedCard(array $params = []): array
    {
        $risks = self::underestimatedRisks();

        return [
            'number' => count($risks),
            // Issue #1198 : la liste exacte des risques comptés, plutôt que la base des pertes.
            'url'    => Risk::listUrlForIds(array_column($risks, 'id')),
            'label'  => $params['label'] ?? __('Risks underestimated according to loss history', 'grcmanager'),
            'icon'   => 'ti ti-alert-triangle',
        ];
    }
}
