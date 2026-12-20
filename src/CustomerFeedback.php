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

use CommonDBTM;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\CustomerFeedbackBase;
use GlpiPlugin\Grcmanager\Install\CustomerFeedbackTables;
use GlpiPlugin\Grcmanager\Services\Quality\CustomerFeedbackRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\Traits\Iso9001ScopedTrait;
use Html;
use Log;
use Session;
use Ticket;
use TicketSatisfaction;

/**
 * Issue #1507 (lot 6) : satisfaction du client (ISO 9001, 9.1.2).
 *
 * Registre des retours clients, page de la rubrique « Qualité (ISO 9001) » : enquêtes de satisfaction
 * (période, questionnaires envoyés, répondants, note moyenne sur 5), réclamations, compliments et
 * suggestions, avec leur analyse, les actions décidées et, pour une réclamation, la date de réponse
 * au client. Une non-conformité se crée depuis un retour, rattachée à ISO 9001, ou s'y lie.
 *
 * Indicateurs au-dessus de la liste, sur une période de 3 à 24 mois : retours par type, note moyenne
 * des enquêtes (pondérée par les répondants), réclamations ouvertes ; et, sans système parallèle, les
 * enquêtes de satisfaction des tickets de GLPI (TicketSatisfaction) : envoyées, répondues, taux de
 * réponse, note moyenne ramenée sur 5, satisfaits et insatisfaits. Ces chiffres sont lus dans GLPI
 * (droit « Statistiques » de GLPI, entités de la session) ; le bouton « Enregistrer ces résultats »
 * ouvre une enquête préremplie, enregistrée seulement si l'utilisateur la valide.
 *
 * Droits : celui de la rubrique (SectionRights::QUALITY), l'accès à ISO 9001 et la norme active
 * (Iso9001ScopedTrait), les entités de la session. Rien ne change automatiquement.
 */
class CustomerFeedback extends CustomerFeedbackBase
{
    use Iso9001ScopedTrait;

    public const RIGHTNAME = SectionRights::QUALITY;

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '9.1.2';

    /** Droit de GLPI qui ouvre les statistiques, dont celles des enquêtes de satisfaction. */
    public const STATS_RIGHT = 'statistic';

    /** Options de recherche des filtres (liste, cartes des indicateurs). */
    public const SEARCH_STATUS = 3;
    public const SEARCH_TYPE = 4;

    public static function getTable($classname = null)
    {
        return CustomerFeedbackTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Customer feedback', 'Customer feedback', $nb, 'grcmanager');
    }

    /** Onglet de la rubrique et menu : le nom de la page, pas celui d'un retour. */
    public static function getMenuName()
    {
        return __('Customer satisfaction', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-mood-happy';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return [
            Rules::TYPE_SURVEY     => __('Satisfaction survey', 'grcmanager'),
            Rules::TYPE_COMPLAINT  => __('Complaint', 'grcmanager'),
            Rules::TYPE_COMPLIMENT => __('Compliment', 'grcmanager'),
            Rules::TYPE_SUGGESTION => __('Suggestion', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_NEW      => __('To analyse', 'grcmanager'),
            Rules::STATUS_ANALYSED => __('Analysed, actions in progress', 'grcmanager'),
            Rules::STATUS_CLOSED   => __('Closed, treated', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function originLabels(): array
    {
        return [
            Rules::ORIGIN_MANUAL  => __('Entered manually', 'grcmanager'),
            Rules::ORIGIN_TICKETS => __('Satisfaction surveys of GLPI tickets', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function missingLabels(): array
    {
        return [
            Rules::MISSING_ANALYSIS      => __('the analysis and the actions decided', 'grcmanager'),
            Rules::MISSING_RESPONSE_DATE => __('the date of the answer to the customer', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    public function prepareInputForAdd($input)
    {
        $input = $this->checkInput(is_array($input) ? $input : [], true);
        if ($input === false) {
            return false;
        }
        $input['users_id'] = (int) Session::getLoginUserID();

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        $input = is_array($input) ? $input : [];
        // Saisi par et origine ne changent pas après la création.
        unset($input['users_id'], $input['origin']);

        return $this->checkInput($input, false);
    }

    /**
     * Normalise et vérifie la saisie : objet, dates, nombres, note, statut et ce qu'il exige, ticket et
     * non-conformité lisibles.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $validScore = true;
        if (array_key_exists('score', $input)) {
            $input['score'] = Rules::score($input['score'], $validScore);
        }
        if (!$validScore) {
            return self::refuse(sprintf(
                __('The average score must be between 0 and %d.', 'grcmanager'),
                Rules::MAX_SCORE
            ));
        }
        $input = self::normalize($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Give a subject to the feedback.', 'grcmanager'));
        }

        $merged = $input + ($isAdd ? [] : $this->fields);
        $error = self::ruleError($isAdd ? Rules::STATUS_NEW : (string) ($this->fields['status'] ?? ''), $merged);
        if ($error !== '') {
            return self::refuse($error);
        }

        $ticketId = (int) ($input['tickets_id'] ?? 0);
        if (
            $ticketId > 0 && $ticketId !== (int) ($this->fields['tickets_id'] ?? 0)
            && FormPreset::readableId(Ticket::class, $ticketId) === 0
        ) {
            return self::refuse(__('Choose a ticket you can view.', 'grcmanager'));
        }
        $ncId = (int) ($input['nonconformities_id'] ?? 0);
        if (
            $ncId > 0 && $ncId !== (int) ($this->fields['nonconformities_id'] ?? 0)
            && FormPreset::readableId(Nonconformity::class, $ncId) === 0
        ) {
            return self::refuse(__('Choose a nonconformity you can view.', 'grcmanager'));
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
        foreach (['name', 'customer'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        if ($isAdd || array_key_exists('feedback_type', $input)) {
            $input['feedback_type'] = Rules::type($input['feedback_type'] ?? Rules::TYPE_COMPLAINT);
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = Rules::status($input['status'] ?? Rules::STATUS_NEW);
        }
        if ($isAdd) {
            $input['origin'] = Rules::origin($input['origin'] ?? Rules::ORIGIN_MANUAL);
        }
        foreach (['feedback_date', 'period_start', 'response_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        if ($isAdd && ($input['feedback_date'] ?? null) === null) {
            $input['feedback_date'] = CalibrationPlan::today();
        }
        foreach (['surveys_sent', 'respondents'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::count($input[$field]);
            }
        }
        foreach (['users_id_owner', 'nonconformities_id', 'tickets_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = max(0, (int) $input[$field]);
            }
        }

        return $input;
    }

    /**
     * Message d'erreur des règles (dates, nombres, passage de statut, ce qui manque), vide si tout va.
     *
     * @param array<string, mixed> $merged valeurs après la saisie
     */
    private static function ruleError(string $oldStatus, array $merged): string
    {
        $error = Rules::error($merged, CalibrationPlan::today());
        if ($error !== '') {
            return match ($error) {
                'feedback_future'          => __('The date of the feedback cannot be in the future.', 'grcmanager'),
                'response_future'          => __('The date of the answer cannot be in the future.', 'grcmanager'),
                'period_after_feedback'    => __(
                    'The period covered cannot start after the date of the feedback.',
                    'grcmanager'
                ),
                'response_before_feedback' => __('The answer cannot precede the feedback.', 'grcmanager'),
                default                    => __(
                    'There cannot be more respondents than questionnaires sent.',
                    'grcmanager'
                ),
            };
        }
        $newStatus = (string) ($merged['status'] ?? Rules::STATUS_NEW);
        if (!Rules::canTransition($oldStatus, $newStatus)) {
            return __('A closed feedback is reopened as analysed, not as to analyse.', 'grcmanager');
        }
        $missing = Rules::missing($newStatus, $merged);
        if ($missing === []) {
            return '';
        }
        $labels = array_map(static fn (string $key): string => self::missingLabels()[$key], $missing);

        return sprintf(__('To set this status, give %s.', 'grcmanager'), implode(', ', $labels));
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    // ------------------------------------------------------------------
    // Non-conformité liée
    // ------------------------------------------------------------------

    /** La session peut-elle créer la non-conformité de ce retour (une seule fois) ? */
    public function canCreateNonconformity(): bool
    {
        return !$this->isNewItem()
            && (int) ($this->fields['nonconformities_id'] ?? 0) === 0
            && (bool) $this->can((int) $this->getID(), UPDATE)
            && (bool) Nonconformity::canCreate()
            && StandardRights::has(StandardRules::ISO9001);
    }

    /**
     * Crée la non-conformité du retour, rattachée à ISO 9001, une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        if (!$this->canCreateNonconformity()) {
            return 0;
        }
        $type = Rules::type($this->fields['feedback_type'] ?? '');
        $lines = [sprintf(__('Customer feedback: %s', 'grcmanager'), self::typeLabels()[$type])];
        if ((string) $this->fields['customer'] !== '') {
            $lines[] = sprintf(__('Customer: %s', 'grcmanager'), (string) $this->fields['customer']);
        }
        $lines[] = sprintf(
            __('Received on %s.', 'grcmanager'),
            Html::convDate((string) $this->fields['feedback_date'])
        );
        if (trim((string) $this->fields['description']) !== '') {
            $lines[] = trim((string) $this->fields['description']);
        }
        $ncId = (int) (new Nonconformity())->add([
            'title'                 => mb_substr(sprintf(
                __('Customer feedback: %s', 'grcmanager'),
                (string) $this->fields['name']
            ), 0, 255),
            'description'           => implode("\n", $lines),
            'entities_id'           => (int) $this->fields['entities_id'],
            'requirement_reference' => self::CLAUSE,
            'severity'              => 'minor',
            'users_id'              => (int) $this->fields['users_id_owner'],
        ]);
        if ($ncId <= 0) {
            return 0;
        }
        ItemStandard::set(Nonconformity::class, $ncId, [StandardRules::ISO9001]);
        $this->update(['id' => (int) $this->getID(), 'nonconformities_id' => $ncId]);

        return $ncId;
    }

    /** @return array{name: string, url: string}|null */
    public static function linkedTicket(int $ticketId): ?array
    {
        if (FormPreset::readableId(Ticket::class, $ticketId) === 0) {
            return null;
        }
        $ticket = new Ticket();
        $ticket->getFromDB($ticketId);

        return [
            'name' => sprintf('%s (%d)', (string) $ticket->fields['name'], $ticketId),
            'url'  => Ticket::getFormURLWithID($ticketId),
        ];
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
        $fromTickets = false;
        if ($this->isNewItem()) {
            // Liens et origine repris de l'adresse seulement s'ils sont vérifiés (ci-dessous).
            FormPreset::forget($this, ['nonconformities_id', 'tickets_id', 'origin']);
            // Aucune note par défaut (une note 0 n'est pas une absence de note).
            $this->fields['score'] = null;
            $this->fields['feedback_date'] = CalibrationPlan::today();
            $this->fields['status'] = Rules::STATUS_NEW;
            $this->fields['origin'] = Rules::ORIGIN_MANUAL;
            $this->fields['feedback_type'] = Rules::type($this->fields['feedback_type'] ?? '');
            if (array_key_exists('from_tickets', $options)) {
                $preset = self::presetFromTickets(Rules::months($options['from_tickets']));
                $fromTickets = $preset !== [];
                foreach ($preset as $field => $value) {
                    $this->fields[$field] = $value;
                }
            }
        }
        $ncId = (int) ($this->fields['nonconformities_id'] ?? 0);
        $score = $this->fields['score'] ?? null;

        TemplateRenderer::getInstance()->display('@grcmanager/customer_feedback_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'types'           => self::typeLabels(),
            'statuses'        => self::statusLabels(),
            'origin_label'    => self::originLabels()[Rules::origin($this->fields['origin'] ?? '')],
            'from_tickets'    => $fromTickets,
            'score'           => $score === null || $score === '' ? '' : (string) $score,
            'ticket'          => self::linkedTicket((int) ($this->fields['tickets_id'] ?? 0)),
            'can_tickets'     => (bool) Ticket::canView(),
            'nonconformities' => NonconformingOutput::nonconformityChoices($ncId),
            'nc'              => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'   => $this->canCreateNonconformity(),
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Enquêtes de satisfaction des tickets de GLPI
    // ------------------------------------------------------------------

    /** La session lit-elle les statistiques de GLPI, dont celles des enquêtes de satisfaction ? */
    public static function canViewTicketSurveys(): bool
    {
        return self::canView() && (bool) Session::haveRight(self::STATS_RIGHT, READ);
    }

    /**
     * Indicateurs des enquêtes de satisfaction des tickets de GLPI lancées depuis le début de la période
     * (tickets non supprimés des entités de la session) : envoyées, répondues, taux de réponse, note
     * moyenne ramenée sur 5 par GLPI, satisfaits (4 et plus), insatisfaits (2 et moins). Rien sans le
     * droit « Statistiques » de GLPI.
     *
     * @return array{available: bool, start: string, sent: int, answered: int, rate: int|null,
     *     average: float|null, satisfied: int, dissatisfied: int, satisfied_rate: int|null}
     */
    public static function ticketIndicators(int $months): array
    {
        $start = Rules::periodStart(CalibrationPlan::today(), $months);
        $result = [
            'available' => false, 'start' => $start, 'sent' => 0, 'answered' => 0, 'rate' => null,
            'average' => null, 'satisfied' => 0, 'dissatisfied' => 0, 'satisfied_rate' => null,
        ];
        if (!self::canViewTicketSurveys()) {
            return $result;
        }
        $answered = ['NOT' => [TicketSatisfaction::getTable() . '.date_answered' => null]];
        $scaled = TicketSatisfaction::getTable() . '.satisfaction_scaled_to_5';
        $result['available'] = true;
        $result['sent'] = self::countTicketSurveys($start, []);
        $result['answered'] = self::countTicketSurveys($start, [$answered]);
        $result['satisfied'] = self::countTicketSurveys(
            $start,
            [$answered, [$scaled => ['>=', Rules::SATISFIED_FROM]]]
        );
        $result['dissatisfied'] = self::countTicketSurveys($start, [
            $answered,
            [$scaled => ['<=', Rules::DISSATISFIED_UP_TO]],
        ]);
        $result['rate'] = Rules::rate($result['answered'], $result['sent']);
        $result['satisfied_rate'] = Rules::rate($result['satisfied'], $result['answered']);
        $result['average'] = self::averageTicketScore($start, $answered);

        return $result;
    }

    /**
     * Requête commune : enquêtes des tickets lancées depuis le début de la période, tickets non
     * supprimés des entités de la session.
     *
     * @param list<array<mixed>> $extra
     * @return array<string, mixed>
     */
    private static function ticketSurveyCriteria(string $start, array $extra): array
    {
        $surveys = TicketSatisfaction::getTable();
        $tickets = Ticket::getTable();

        return [
            'FROM'       => $surveys,
            'INNER JOIN' => [
                $tickets => ['ON' => [$surveys => 'tickets_id', $tickets => 'id']],
            ],
            'WHERE'      => array_merge(
                [
                    $tickets . '.is_deleted' => 0,
                    [$surveys . '.date_begin' => ['>=', $start . ' 00:00:00']],
                ],
                EntityPerimeter::criteria($tickets),
                $extra
            ),
        ];
    }

    /** @param list<array<mixed>> $extra */
    private static function countTicketSurveys(string $start, array $extra): int
    {
        global $DB;

        $row = $DB->request(['COUNT' => 'total'] + self::ticketSurveyCriteria($start, $extra))->current();

        return (int) ($row['total'] ?? 0);
    }

    /** @param array<mixed> $answered */
    private static function averageTicketScore(string $start, array $answered): ?float
    {
        global $DB;

        $row = $DB->request(
            ['SELECT' => ['AVG' => TicketSatisfaction::getTable() . '.satisfaction_scaled_to_5 AS average']]
                + self::ticketSurveyCriteria($start, [$answered])
        )->current();
        $average = $row['average'] ?? null;

        return $average === null ? null : round((float) $average, 2);
    }

    /**
     * Enquête nouvelle préremplie avec les résultats des enquêtes des tickets de GLPI de la période.
     * Rien n'est enregistré ; vide sans le droit « Statistiques » ou sans réponse.
     *
     * @return array<string, mixed>
     */
    public static function presetFromTickets(int $months): array
    {
        $indicators = self::ticketIndicators($months);
        if (!$indicators['available'] || $indicators['answered'] === 0) {
            return [];
        }

        return [
            'name'          => mb_substr(sprintf(
                __('GLPI ticket satisfaction surveys, last %d months', 'grcmanager'),
                $months
            ), 0, 255),
            'feedback_type' => Rules::TYPE_SURVEY,
            'origin'        => Rules::ORIGIN_TICKETS,
            'customer'      => __('Service desk requesters', 'grcmanager'),
            'period_start'  => $indicators['start'],
            'feedback_date' => CalibrationPlan::today(),
            'surveys_sent'  => $indicators['sent'],
            'respondents'   => $indicators['answered'],
            'score'         => $indicators['average'],
            'description'   => implode("\n", [
                sprintf(__('Satisfied answers (4 or more out of 5): %d', 'grcmanager'), $indicators['satisfied']),
                sprintf(
                    __('Dissatisfied answers (2 or less out of 5): %d', 'grcmanager'),
                    $indicators['dissatisfied']
                ),
            ]),
        ];
    }

    /** Adresse de l'enquête nouvelle préremplie depuis les enquêtes des tickets ($months mois). */
    public static function fromTicketsUrl(int $months): string
    {
        return self::getFormURL() . '?from_tickets=' . Rules::months($months);
    }

    // ------------------------------------------------------------------
    // Recherche, liste et tableau de bord
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Subject'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => self::SEARCH_TYPE, 'table' => $table, 'field' => 'feedback_type',
            'name' => __('Type of feedback', 'grcmanager'), 'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'feedback_date',
            'name' => __('Date of the feedback', 'grcmanager'), 'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'customer', 'name' => __('Customer or segment', 'grcmanager'),
            'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'score', 'name' => __('Average score out of 5', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['contains'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'respondents', 'name' => __('Respondents', 'grcmanager'),
            'datatype' => 'number', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'surveys_sent', 'name' => __('Questionnaires sent', 'grcmanager'),
            'datatype' => 'number', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'response_date',
            'name' => __('Date of the answer to the customer', 'grcmanager'), 'datatype' => 'date',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 11, 'table' => Nonconformity::getTable(), 'field' => 'title',
            'linkfield' => 'nonconformities_id', 'name' => Nonconformity::getTypeName(1),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 12, 'table' => $table, 'field' => 'description', 'name' => __('Description'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 13, 'table' => $table, 'field' => 'analysis',
            'name' => __('Analysis and actions decided', 'grcmanager'), 'datatype' => 'text',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 14, 'table' => $table, 'field' => 'origin', 'name' => __('Origin', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 15, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_owner',
            'name' => __('Person in charge of the follow-up', 'grcmanager'), 'datatype' => 'dropdown',
            'right' => 'all',
            'massiveaction' => false,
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
        if ($field === 'feedback_type') {
            $type = Rules::type($value);

            return self::badge(self::typeLabels()[$type], Rules::typeStyle($type));
        }
        if ($field === 'origin') {
            return htmlescape(self::originLabels()[Rules::origin($value)]);
        }
        if ($field === 'score') {
            $score = Rules::score($value);

            return $score === null
                ? ''
                : self::badge(
                    sprintf('%s / %d', Html::formatNumber($score), Rules::MAX_SCORE),
                    Rules::scoreStyle($score)
                );
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $choices = match ($field) {
            'status'        => self::statusLabels(),
            'feedback_type' => self::typeLabels(),
            'origin'        => self::originLabels(),
            default         => null,
        };
        if ($choices === null) {
            return parent::getSpecificValueToSelect($field, $name, $values, $options);
        }
        $value = is_array($values) ? ($values[$field] ?? '') : $values;

        return Dropdown::showFromArray($name, $choices, ['display' => false, 'value' => $value] + $options);
    }

    /** @param array{color: string, icon: string} $style */
    private static function badge(string $label, array $style): string
    {
        return TemplateRenderer::getInstance()->render('@grcmanager/_badge.html.twig', [
            'label' => $label,
            'class' => sprintf('bg-%1$s-subtle text-%1$s-emphasis', $style['color']),
            'icon'  => $style['icon'],
        ]);
    }

    /**
     * Indicateurs du registre depuis le début de la période, entités de la session : nombre de retours
     * par type, note moyenne des enquêtes pondérée par les répondants ; et, toutes dates confondues,
     * retours à analyser et réclamations non closes. Rien sans le droit de la page.
     *
     * @return array{types: array<string, int>, average: float|null, to_analyse: int, open_complaints: int}
     */
    public static function registerIndicators(int $months): array
    {
        global $DB;

        $result = [
            'types' => array_fill_keys(Rules::TYPES, 0), 'average' => null, 'to_analyse' => 0,
            'open_complaints' => 0,
        ];
        if (!self::canView()) {
            return $result;
        }
        $table = self::getTable();
        $start = Rules::periodStart(CalibrationPlan::today(), $months);
        $surveys = [];
        foreach (
            $DB->request([
                'SELECT' => ['feedback_type', 'score', 'respondents', 'status'],
                'FROM'   => $table,
                'WHERE'  => array_merge([['feedback_date' => ['>=', $start]]], EntityPerimeter::criteria($table)),
            ]) as $row
        ) {
            $type = Rules::type($row['feedback_type']);
            $result['types'][$type]++;
            if ($type === Rules::TYPE_SURVEY) {
                $surveys[] = ['score' => Rules::score($row['score']), 'respondents' => (int) $row['respondents']];
            }
        }
        $result['average'] = Rules::weightedAverage($surveys);
        $result['to_analyse'] = self::countWhere(['status' => Rules::STATUS_NEW]);
        $result['open_complaints'] = self::countWhere([
            'feedback_type' => Rules::TYPE_COMPLAINT,
            'NOT'           => ['status' => Rules::STATUS_CLOSED],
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

    /**
     * Adresse de la liste filtrée (critères : option de recherche, valeur, 'equals' par défaut ou
     * 'notequals'), ou de toute la liste.
     *
     * @param list<array{field: int, value: string, searchtype?: string}> $criteria
     */
    public static function listUrl(array $criteria = []): string
    {
        if ($criteria === []) {
            return self::getSearchURL();
        }
        $built = [];
        foreach ($criteria as $index => $criterion) {
            $built[] = [
                'link'       => $index === 0 ? '' : 'AND',
                'field'      => $criterion['field'],
                'searchtype' => $criterion['searchtype'] ?? 'equals',
                'value'      => $criterion['value'],
            ];
        }

        return self::getSearchURL() . '?' . http_build_query(['criteria' => $built, 'reset' => 'reset']);
    }

    /** Encadré de la liste : période, indicateurs du registre, enquêtes des tickets de GLPI. */
    public static function showOverview(mixed $months = null): void
    {
        $months = Rules::months($months);
        $register = self::registerIndicators($months);
        $cards = [];
        foreach (Rules::TYPES as $type) {
            $cards[] = [
                'label' => self::typeLabels()[$type],
                'count' => $register['types'][$type],
                'style' => Rules::typeStyle($type),
                'url'   => self::listUrl([['field' => self::SEARCH_TYPE, 'value' => $type]]),
            ];
        }
        $tickets = self::ticketIndicators($months);

        TemplateRenderer::getInstance()->display('@grcmanager/customer_feedback_overview.html.twig', [
            'months'          => $months,
            'periods'         => Rules::PERIODS,
            'start'           => Html::convDate(Rules::periodStart(CalibrationPlan::today(), $months)),
            'action'          => self::getSearchURL(),
            'cards'           => $cards,
            'average'         => $register['average'],
            'average_style'   => Rules::scoreStyle($register['average']),
            'to_analyse'      => $register['to_analyse'],
            'to_analyse_url'  => self::listUrl([['field' => self::SEARCH_STATUS, 'value' => Rules::STATUS_NEW]]),
            'complaints'      => $register['open_complaints'],
            'complaints_url'  => self::listUrl([
                ['field' => self::SEARCH_TYPE, 'value' => Rules::TYPE_COMPLAINT],
                ['field' => self::SEARCH_STATUS, 'value' => Rules::STATUS_CLOSED, 'searchtype' => 'notequals'],
            ]),
            'max_score'       => Rules::MAX_SCORE,
            'tickets'         => $tickets,
            'tickets_style'   => Rules::scoreStyle($tickets['average']),
            'can_stats'       => self::canViewTicketSurveys(),
            'record_url'      => self::canCreate() && $tickets['answered'] > 0 ? self::fromTicketsUrl($months) : '',
            'add_url'         => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /**
     * Carte « Retours clients à analyser ». Sans le droit de la rubrique, l'accès à ISO 9001 ou la
     * norme active, elle reste vide.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function toAnalyseCard(array $params = []): array
    {
        $count = self::canView() ? self::countWhere(['status' => Rules::STATUS_NEW]) : 0;

        return [
            'number' => $count,
            'url'    => self::canView()
                ? self::listUrl([['field' => self::SEARCH_STATUS, 'value' => Rules::STATUS_NEW]])
                : '',
            'label'  => $params['label'] ?? __('Customer feedback to analyse', 'grcmanager'),
            'icon'   => 'ti ti-mood-happy',
        ];
    }

    // ------------------------------------------------------------------
    // Purge
    // ------------------------------------------------------------------

    /**
     * Hooks::ITEM_PURGE sur Ticket (hook.php) : un ticket supprimé définitivement n'est plus lié ; le
     * retour reste au registre.
     */
    public static function forgetTicket(CommonDBTM $item): void
    {
        global $DB;

        if (!$item instanceof Ticket || !$DB->tableExists(self::getTable())) {
            return;
        }
        $DB->update(self::getTable(), ['tickets_id' => 0], ['tickets_id' => (int) $item->getID()]);
    }
}
