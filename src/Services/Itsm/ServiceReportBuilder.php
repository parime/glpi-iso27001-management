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

namespace GlpiPlugin\Grcmanager\Services\Itsm;

use Appliance;
use Change;
use CommonITILObject;
use Glpi\DBAL\QueryExpression;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\CustomerFeedback;
use GlpiPlugin\Grcmanager\Install\CustomerFeedbackTables;
use GlpiPlugin\Grcmanager\ServiceAgreement;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use GlpiPlugin\Grcmanager\Services\Quality\CustomerFeedbackRules;
use Session;
use SLA;
use SLM;
use Ticket;
use TicketSatisfaction;

/**
 * Issue #1901 : chiffres d'un rapport de service, lus dans GLPI pour les seules entités du client et une
 * période. Lecture seule, avec les droits de la personne connectée.
 *
 * Chaque partie dit si elle est connue (« known ») et sinon pourquoi (« reason ») : client sans entité,
 * entités ou objets que la personne ne peut pas lire. Un chiffre inconnu n'est jamais remplacé par zéro.
 */
final class ServiceReportBuilder
{
    public const VERSION = 1;

    public const REASON_CUSTOMER = 'customer';
    public const REASON_ENTITIES = 'entities';
    public const REASON_RIGHT = 'right';

    /** Priorité « Majeure » de GLPI (CommonITILObject::getPriorityName(6)). */
    private const MAJOR_PRIORITY = 6;

    /** Incidents majeurs cités un par un dans le rapport. */
    private const MAJOR_ROWS = 30;

    /** Type de SLA => [champ du SLA sur le ticket, échéance, date de réalisation]. */
    private const SLA_FIELDS = [
        SLM::TTR => ['slas_id_ttr', 'time_to_resolve', 'solvedate'],
        SLM::TTO => ['slas_id_tto', 'time_to_own', 'takeintoaccountdate'],
    ];

    /** @var list<int> */
    private array $entities = [];

    /** Pourquoi aucune donnée du client n'est lisible, vide sinon. */
    private string $blocked = '';

    private function __construct(private readonly string $start, private readonly string $end)
    {
    }

    /** @return array<string, mixed> */
    public static function build(ServiceAgreement $agreement, string $start, string $end): array
    {
        $builder = new self($start, $end);
        $perimeter = ServiceCustomerScope::perimeter($agreement->fields);
        if ($perimeter === null) {
            $builder->blocked = self::REASON_CUSTOMER;
        } else {
            $builder->entities = $perimeter['entities'];
            $builder->blocked = ServiceCustomerScope::sessionSees($perimeter['entities']) ? '' : self::REASON_ENTITIES;
        }

        return [
            'version'      => self::VERSION,
            'computed_at'  => date('Y-m-d H:i:s'),
            'customer'     => $agreement->customerSnapshot(),
            'entities'     => count($builder->entities),
            'excluded'     => $perimeter['excluded'] ?? 0,
            'tickets'      => $builder->tickets(),
            'services'     => $builder->services($agreement->linkedItems(Appliance::class)),
            'commitments'  => $builder->commitments($agreement->linkedItems(SLA::class)),
            'major'        => $builder->major(),
            'changes'      => $builder->changes(),
            'satisfaction' => $builder->satisfaction(),
            'feedback'     => $builder->feedback(),
        ];
    }

    /** @return array{known: bool, reason: string} */
    private function state(bool $allowed): array
    {
        $reason = $this->blocked !== '' ? $this->blocked : ($allowed ? '' : self::REASON_RIGHT);

        return ['known' => $reason === '', 'reason' => $reason];
    }

    private static function readsTickets(): bool
    {
        return (bool) Session::haveRight(Ticket::$rightname, Ticket::READALL);
    }

    /** @return list<array<mixed>> champ daté dans la période du rapport */
    private function during(string $field): array
    {
        return [[$field => ['>=', $this->start . ' 00:00:00']], [$field => ['<=', $this->end . ' 23:59:59']]];
    }

    /** @return array<mixed> tickets ou changements non supprimés des entités du client */
    private function base(): array
    {
        return ['is_deleted' => 0, 'entities_id' => $this->entities];
    }

    /** @return array<mixed> ouverts au plus tard à la fin de la période, pas encore résolus ce jour-là */
    private function openAtEnd(): array
    {
        $end = $this->end . ' 23:59:59';

        return $this->base() + ['date' => ['<=', $end], 'OR' => [['solvedate' => null], ['solvedate' => ['>', $end]]]];
    }

    /** @return array<string, mixed> */
    private function tickets(): array
    {
        $state = $this->state(self::readsTickets());
        if (!$state['known']) {
            return $state;
        }
        $table = Ticket::getTable();
        $opened = array_merge($this->base(), $this->during('date'));

        return $state + [
            'incidents'   => countElementsInTable($table, $opened + ['type' => Ticket::INCIDENT_TYPE]),
            'requests'    => countElementsInTable($table, $opened + ['type' => Ticket::DEMAND_TYPE]),
            'solved'      => countElementsInTable($table, array_merge($this->base(), $this->during('solvedate'))),
            'open_at_end' => countElementsInTable($table, $this->openAtEnd()),
        ];
    }

    /**
     * Services couverts : tickets du client reliés à l'application. La disponibilité n'est pas calculée
     * ici : « tracked » est faux tant qu'aucun suivi par service n'existe (issue #1900), et le rapport
     * affiche alors « non suivi ».
     *
     * @param list<array{id: int, items_id: int, target_rate: float|null}> $links
     * @return list<array<string, mixed>>
     */
    private function services(array $links): array
    {
        $state = $this->state(self::readsTickets());
        $rows = [];
        foreach ($links as $link) {
            $service = new Appliance();
            $tickets = !$state['known'] ? null : countElementsInTable(
                Ticket::getTable(),
                array_merge($this->base(), $this->during('date'), ['id' => new QuerySubQuery([
                    'SELECT' => 'tickets_id',
                    'FROM'   => 'glpi_items_tickets',
                    'WHERE'  => ['itemtype' => Appliance::class, 'items_id' => $link['items_id']],
                ])])
            );
            $rows[] = [
                'id'           => $link['items_id'],
                'name'         => $service->getFromDB($link['items_id']) ? (string) $service->fields['name'] : '',
                'tickets'      => $tickets,
                'availability' => ['tracked' => false],
            ];
        }

        return $rows;
    }

    /**
     * Engagements : tickets ouverts sur la période avec ce SLA, dans le délai, hors délai, en cours, ou
     * dont l'issue est inconnue (échéance ou date absente).
     *
     * @param list<array{id: int, items_id: int, target_rate: float|null}> $links
     * @return list<array<string, mixed>>
     */
    private function commitments(array $links): array
    {
        $state = $this->state(self::readsTickets());
        $rows = [];
        foreach ($links as $link) {
            $sla = new SLA();
            $exists = $sla->getFromDB($link['items_id']);
            $row = $state + [
                'id'     => $link['items_id'],
                'name'   => $exists ? (string) $sla->fields['name'] : '',
                'type'   => $exists ? (int) $sla->fields['type'] : null,
                'target' => $link['target_rate'],
                'rate'   => null,
                'result' => $link['target_rate'] === null ? Rules::RESULT_NO_TARGET : Rules::RESULT_UNKNOWN,
            ];
            if ($state['known'] && isset(self::SLA_FIELDS[$row['type']])) {
                $counts = $this->slaCounts($link['items_id'], $row['type']);
                $row = array_merge($row, $counts, [
                    'rate'   => Rules::rate($counts['met'], $counts['missed']),
                    'result' => Rules::result(
                        $counts['met'],
                        $counts['missed'],
                        $counts['unknown'],
                        $link['target_rate']
                    ),
                ]);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array{total: int, met: int, missed: int, running: int, unknown: int} */
    private function slaCounts(int $slaId, int $type): array
    {
        global $DB;

        [$slaField, $due, $done] = self::SLA_FIELDS[$type];
        $table = Ticket::getTable();
        $now = date('Y-m-d H:i:s');
        $deadline = new QueryExpression($DB::quoteName($table . '.' . $due));
        $tickets = array_merge($this->base(), $this->during('date'), [$slaField => $slaId]);
        $count = static fn (array ...$where): int => countElementsInTable($table, array_merge($tickets, ...$where));
        // Pas encore fait : ticket non résolu, sans date ; pour une prise en charge, sans délai enregistré.
        $pending = [[$done => null], ['status' => Ticket::getNotSolvedStatusArray()]];
        if ($type === SLM::TTO) {
            $pending[] = ['takeintoaccount_delay_stat' => 0];
        }
        $waiting = CommonITILObject::WAITING;

        $total = $count();
        $met = $count([[$done => ['<=', $deadline]]]);
        $missed = $count([[$done => ['>', $deadline]]])
            + $count($pending, [[$due => ['<', $now]], ['NOT' => ['status' => $waiting]]]);
        // Un ticket en attente suspend le délai, comme dans GLPI.
        $running = $count($pending, [['OR' => [['status' => $waiting], [$due => ['>=', $now]]]]]);

        return [
            'total'   => $total,
            'met'     => $met,
            'missed'  => $missed,
            'running' => $running,
            'unknown' => max(0, $total - $met - $missed - $running),
        ];
    }

    /** @return array<string, mixed> incidents de priorité majeure ouverts sur la période */
    private function major(): array
    {
        global $DB;

        $state = $this->state(self::readsTickets());
        if (!$state['known']) {
            return $state;
        }
        $where = array_merge($this->base(), $this->during('date'), [
            'type'     => Ticket::INCIDENT_TYPE,
            'priority' => self::MAJOR_PRIORITY,
        ]);
        $rows = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'date', 'solvedate'],
                'FROM'   => Ticket::getTable(),
                'WHERE'  => $where,
                'ORDER'  => ['date ASC', 'id ASC'],
                'LIMIT'  => self::MAJOR_ROWS,
            ]) as $row
        ) {
            $rows[] = [
                'id'     => (int) $row['id'],
                'name'   => (string) $row['name'],
                'opened' => (string) $row['date'],
                'solved' => $row['solvedate'] === null ? '' : (string) $row['solvedate'],
            ];
        }

        return $state + ['total' => countElementsInTable(Ticket::getTable(), $where), 'rows' => $rows];
    }

    /** @return array<string, mixed> */
    private function changes(): array
    {
        $state = $this->state((bool) Session::haveRight(Change::$rightname, Change::READALL));
        if (!$state['known']) {
            return $state;
        }
        $table = Change::getTable();

        return $state + [
            'opened'      => countElementsInTable($table, array_merge($this->base(), $this->during('date'))),
            'solved'      => countElementsInTable($table, array_merge($this->base(), $this->during('solvedate'))),
            'open_at_end' => countElementsInTable($table, $this->openAtEnd()),
        ];
    }

    /** @return array<string, mixed> enquêtes de satisfaction des tickets du client */
    private function satisfaction(): array
    {
        global $DB;

        $state = $this->state(
            self::readsTickets() && (bool) Session::haveRight(CustomerFeedback::STATS_RIGHT, READ)
        );
        if (!$state['known']) {
            return $state;
        }
        $surveys = TicketSatisfaction::getTable();
        $tickets = Ticket::getTable();
        $request = fn (array $select, string $date): array => $select + [
            'FROM'       => $surveys,
            'INNER JOIN' => [$tickets => ['ON' => [$surveys => 'tickets_id', $tickets => 'id']]],
            'WHERE'      => array_merge(
                [$tickets . '.is_deleted' => 0, $tickets . '.entities_id' => $this->entities],
                $this->during($surveys . '.' . $date)
            ),
        ];
        $sent = $DB->request($request(['COUNT' => 'total'], 'date_begin'))->current();
        $answered = $DB->request($request(['COUNT' => 'total'], 'date_answered'))->current();
        $average = $DB->request($request(
            ['SELECT' => ['AVG' => $surveys . '.satisfaction_scaled_to_5 AS average']],
            'date_answered'
        ))->current();

        return $state + [
            'sent'     => (int) ($sent['total'] ?? 0),
            'answered' => (int) ($answered['total'] ?? 0),
            'average'  => isset($average['average']) ? round((float) $average['average'], 2) : null,
        ];
    }

    /** @return array<string, mixed> retours du client enregistrés dans le registre ISO 9001 */
    private function feedback(): array
    {
        $state = $this->state((bool) CustomerFeedback::canView());
        if (!$state['known']) {
            return $state;
        }
        $table = CustomerFeedbackTables::TABLE;
        $received = array_merge(['entities_id' => $this->entities], [
            ['feedback_date' => ['>=', $this->start]], ['feedback_date' => ['<=', $this->end]],
        ]);
        $complaints = $received + ['feedback_type' => CustomerFeedbackRules::TYPE_COMPLAINT];

        return $state + [
            'total'           => countElementsInTable($table, $received),
            'complaints'      => countElementsInTable($table, $complaints),
            'open_complaints' => countElementsInTable(
                $table,
                $complaints + ['NOT' => ['status' => CustomerFeedbackRules::STATUS_CLOSED]]
            ),
        ];
    }
}
