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
use Config;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\ParkCveEntityTicketTables;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Cve\NvdCveEnrichmentService;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveEntityTicketRules as Rules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveExclusionRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveTicketRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilityRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use GlpiPlugin\Grcmanager\Services\Waiver\WaiverRules;
use Session;
use Throwable;
use Ticket;

/**
 * Issue #1963 : tickets des vulnérabilités du parc regroupés par CVE et par entité GLPI, troisième
 * regroupement au choix de l'administrateur (ParkCveTicket::getGrouping()), à côté du ticket par
 * logiciel (par défaut) et du ticket par CVE et logiciel (#1266).
 *
 * - Un seul ticket par couple (CVE, entité), tous logiciels confondus, créé dans l'entité des actifs :
 *   jamais un actif d'une autre entité (linkMachines() relit l'entité de chaque actif).
 * - Ticket ouvert : les nouveaux actifs vulnérables y sont ajoutés, avec un suivi. Actif corrigé : il reste
 *   lié, sans suivi ; quand il n'en reste plus aucun, un seul suivi invite à vérifier puis à clore. Le
 *   ticket n'est jamais fermé par le plugin.
 * - Ticket résolu ou clos : jamais rouvert ni complété. S'il reste des actifs vulnérables
 *   Rules::REOPEN_DELAY_DAYS jours après la résolution, la tâche planifiée crée un nouveau ticket qui
 *   cite le précédent ; à la main, tout de suite.
 * - Une CVE exclue dans l'entité (#1621) n'y donne aucun ticket ; une dérogation validée en cours qui
 *   couvre l'entité empêche la création automatique, pas la demande explicite d'une personne.
 * - Une détection de SentinelOne ou de Defender sur le même couple partage le même ticket (#1410).
 */
final class ParkCveEntityTicket
{
    public const TABLE = ParkCveEntityTicketTables::TICKETS;

    /** Couples en attente au dernier passage, faute de place sous le plafond. */
    private const PENDING_KEY = 'park_ticket_pending';

    private const TICKET_TEMPLATE = '@grcmanager/park_cve_ticket.html.twig';

    public static function isSelected(): bool
    {
        return ParkCveTicket::getGrouping() === ParkCveTicketRules::GROUPING_CVE_ENTITY;
    }

    /** Couples au-delà des seuils laissés pour les passages suivants par la tâche planifiée. */
    public static function pendingCount(): int
    {
        $values = Config::getConfigurationValues('plugin:grcmanager', [self::PENDING_KEY]);

        return max(0, (int) ($values[self::PENDING_KEY] ?? 0));
    }

    /** Message du plafond : journal de la tâche planifiée et réglages. */
    public static function pendingMessage(int $pending): string
    {
        return sprintf(
            _n(
                '%1$d ticket per CVE and entity is waiting: at most %2$d tickets are created per run, '
                    . 'most severe first.',
                '%1$d tickets per CVE and entity are waiting: at most %2$d tickets are created per run, '
                    . 'most severe first.',
                $pending,
                'grcmanager'
            ),
            $pending,
            ParkVulnerability::MAX_TICKETS_PER_RUN
        );
    }

    /**
     * Ticket ouvert de chaque couple, par Rules::key().
     *
     * @return array<string, int>
     */
    public static function openTickets(): array
    {
        $open = [];
        foreach (self::states() as $key => $state) {
            if ($state['ticket_state'] === Rules::TICKET_OPEN) {
                $open[$key] = $state['tickets_id'];
            }
        }

        return $open;
    }

    /**
     * CVE qui ont au moins un ticket par entité ouvert : les autres regroupements n'en créent pas un
     * second quand le réglage change.
     *
     * @return array<string, true>
     */
    public static function openCves(): array
    {
        $cves = [];
        foreach (self::states() as $state) {
            if ($state['ticket_state'] === Rules::TICKET_OPEN) {
                $cves[$state['cve_id']] = true;
            }
        }

        return $cves;
    }

    /**
     * Ticket par entité encore ouvert d'une CVE dans les entités actives de la personne, pour les demandes
     * des autres regroupements : null s'il n'y en a pas, 0 si aucun ne lui est lisible.
     */
    public static function openTicketFor(string $cveId): ?int
    {
        $found = null;
        foreach (self::states() as $state) {
            if (
                $state['cve_id'] !== $cveId
                || $state['ticket_state'] !== Rules::TICKET_OPEN
                || !Session::haveAccessToEntity($state['entities_id'])
            ) {
                continue;
            }
            if ((new Ticket())->can($state['tickets_id'], READ)) {
                return $state['tickets_id'];
            }
            $found = 0;
        }

        return $found;
    }

    /**
     * Ajoute à chaque ligne `entity_tickets` : les tickets ouverts de sa CVE dans les entités actives de la
     * session, seulement ceux que la personne peut lire.
     *
     * @param list<array<string, mixed>> $rows Lignes avec `cve_id`.
     * @return list<array<string, mixed>>
     */
    public static function withTickets(array $rows): array
    {
        $byCve = [];
        $wanted = array_fill_keys(array_map('strval', array_column($rows, 'cve_id')), true);
        foreach ($wanted === [] ? [] : self::states() as $state) {
            if (
                isset($wanted[$state['cve_id']])
                && $state['ticket_state'] === Rules::TICKET_OPEN
                && Session::haveAccessToEntity($state['entities_id'])
                && (new Ticket())->can($state['tickets_id'], READ)
            ) {
                $byCve[$state['cve_id']][] = [
                    'id'     => $state['tickets_id'],
                    'entity' => (string) Dropdown::getDropdownName('glpi_entities', $state['entities_id']),
                ];
            }
        }

        return array_map(
            static fn (array $row): array => ['entity_tickets' => $byCve[(string) $row['cve_id']] ?? []] + $row,
            $rows
        );
    }

    /**
     * Passe de la tâche planifiée, après celles des autres regroupements : les tickets ouverts sont suivis
     * quel que soit le réglage ; la création demande ce regroupement, les seuils, et $limit tickets au
     * plus, les plus graves d'abord. Le reste est compté dans `pending` et repris au passage suivant.
     *
     * @param list<array<string, mixed>> $rows Lignes de ParkVulnerability::getVulnerabilityRows(), tout le
     *        parc, les plus graves d'abord.
     * @param array{enabled: bool, kev: bool, cvss: float, epss: float} $thresholds
     * @return array{created: int, followups: int, pending: int}
     */
    public static function processTickets(array $rows, array $thresholds, int $limit): array
    {
        $result = ['created' => 0, 'followups' => 0, 'pending' => 0];
        $selected = self::isSelected();
        $states = self::states();
        $open = [];
        $openCves = [];
        foreach ($states as $key => $state) {
            if ($state['ticket_state'] === Rules::TICKET_OPEN) {
                $open[$key] = $state['tickets_id'];
                $openCves[$state['cve_id']] = true;
            }
        }
        if ($selected || $open !== []) {
            $relevant = array_values(array_filter(
                $rows,
                static fn (array $row): bool => isset($openCves[(string) $row['cve_id']])
                    || ($selected && self::isDue($row, $thresholds))
            ));
            $groups = self::groupsOf($relevant, $open, self::otherTickets());
            foreach ($open as $key => $ticketsId) {
                if (!isset($groups[$key])) {
                    $result['followups'] += self::noticeGone($states[$key]);
                }
            }
            $waived = $selected ? self::waivedEntities(array_column($relevant, 'cve_id')) : [];
            foreach ($groups as $key => $group) {
                if (!isset($open[$key])) {
                    $state = $states[$key] ?? null;
                    if (
                        !$selected
                        || !self::isDue($group['rows'][0], $thresholds)
                        || isset($waived[$group['cve_id']][$group['entities_id']])
                        || ($state !== null && !self::mayReplace($state))
                    ) {
                        continue;
                    }
                    if ($result['created'] >= $limit) {
                        $result['pending']++;
                        continue;
                    }
                }
                $done = self::apply($group, ParkCveTicketRules::ORIGIN_AUTO);
                $result['created'] += $done['created'] ? 1 : 0;
                $result['followups'] += $done['followups'];
            }
        }
        if ($result['pending'] !== self::pendingCount()) {
            Config::setConfigurationValues('plugin:grcmanager', [self::PENDING_KEY => $result['pending']]);
        }

        return $result;
    }

    /**
     * Tickets d'une CVE à la demande (liste des vulnérabilités, « Vérifier une CVE »), dans les entités
     * actives de la personne : le ticket ouvert de chaque entité est complété, sinon il est créé, même sous
     * les seuils et sans attendre le délai après une résolution. Mêmes exclusions et même plafond que la
     * tâche planifiée. Un ticket ouvert que la personne ne peut pas lire n'est ni modifié ni signalé par
     * son numéro (`hidden`).
     *
     * @return array{created: list<int>, open: list<int>, hidden: int, pending: int}
     */
    public static function ticketsForCve(string $cveId): array
    {
        $result = ['created' => [], 'open' => [], 'hidden' => 0, 'pending' => 0];
        $cveId = strtoupper(trim($cveId));
        if (ParkCveTicketRules::checkIdentifiers($cveId, 1)['ids'] !== [$cveId]) {
            return $result;
        }
        $rows = array_values(array_filter(
            ParkVulnerability::getVulnerabilityRows(false, []),
            static fn (array $row): bool => $row['cve_id'] === $cveId
        ));
        $open = self::openTickets();
        $others = self::otherTickets();
        $existing = [];
        $groups = self::groupsOf($rows, $open, $others, $existing);
        foreach ($groups as $key => $group) {
            if (!Session::haveAccessToEntity($group['entities_id'])) {
                continue;
            }
            if (isset($open[$key])) {
                $existing[$open[$key]] = $group['entities_id'];
                if ((new Ticket())->can($open[$key], UPDATE)) {
                    self::apply($group, ParkCveTicketRules::ORIGIN_MANUAL);
                }
                continue;
            }
            $input = ['entities_id' => $group['entities_id']];
            if (!(new Ticket())->can(-1, CREATE, $input)) {
                continue;
            }
            if (count($result['created']) >= ParkVulnerability::MAX_TICKETS_PER_RUN) {
                $result['pending']++;
                continue;
            }
            $done = self::apply($group, ParkCveTicketRules::ORIGIN_MANUAL);
            if ($done['created']) {
                $result['created'][] = $done['tickets_id'];
            } elseif ($done['tickets_id'] > 0) {
                $existing[$done['tickets_id']] = $group['entities_id'];
            }
        }
        foreach ($existing as $ticketsId => $entityId) {
            if (!Session::haveAccessToEntity($entityId)) {
                continue;
            }
            if ((new Ticket())->can($ticketsId, READ)) {
                $result['open'][] = $ticketsId;
            } else {
                $result['hidden']++;
            }
        }

        return $result;
    }

    /**
     * Messages affichés après une demande à la main.
     *
     * @param array{created: list<int>, open: list<int>, hidden: int, pending: int} $result
     * @return list<array{text: string, error: bool}>
     */
    public static function resultMessages(array $result): array
    {
        $messages = [];
        $created = count($result['created']);
        if ($created > 0) {
            $messages[] = ['error' => false, 'text' => sprintf(
                _n('%1$d ticket created: %2$s.', '%1$d tickets created: %2$s.', $created, 'grcmanager'),
                $created,
                self::numbers($result['created'])
            )];
        }
        $open = count($result['open']);
        if ($open > 0) {
            $messages[] = ['error' => false, 'text' => sprintf(
                _n(
                    '%1$d ticket already open, no duplicate created: %2$s.',
                    '%1$d tickets already open, no duplicate created: %2$s.',
                    $open,
                    'grcmanager'
                ),
                $open,
                self::numbers($result['open'])
            )];
        }
        if ($result['hidden'] > 0) {
            $messages[] = ['error' => false, 'text' => __(
                'A ticket is already open for this vulnerability, but you are not allowed to read it.',
                'grcmanager'
            )];
        }
        if ($result['pending'] > 0) {
            $messages[] = ['error' => false, 'text' => sprintf(
                _n(
                    'At most %1$d tickets are created at a time: %2$d entity is still waiting, '
                        . 'start again to continue.',
                    'At most %1$d tickets are created at a time: %2$d entities are still waiting, '
                        . 'start again to continue.',
                    $result['pending'],
                    'grcmanager'
                ),
                ParkVulnerability::MAX_TICKETS_PER_RUN,
                $result['pending']
            )];
        }
        if ($messages === []) {
            $messages[] = ['error' => true, 'text' => __('Vulnerability not found.', 'grcmanager')];
        }

        return $messages;
    }

    /** @param list<int> $ids */
    private static function numbers(array $ids): string
    {
        return implode(', ', array_map(static fn (int $id): string => '#' . $id, $ids));
    }

    /**
     * @param array<string, mixed> $row
     * @param array{enabled: bool, kev: bool, cvss: float, epss: float} $thresholds
     */
    private static function isDue(array $row, array $thresholds): bool
    {
        return ParkVulnerabilityRules::ticketDue(
            $row['cvss'] !== null ? (float) $row['cvss'] : null,
            (bool) $row['is_kev'],
            $row['epss'] !== null ? (float) $row['epss'] : null,
            $thresholds
        );
    }

    /** @param array{ticket_state: string, solved_at: ?string, ...} $state */
    private static function mayReplace(array $state): bool
    {
        return Rules::mayReplace($state['ticket_state'], $state['solved_at'], date('Y-m-d H:i:s'));
    }

    /**
     * Couples suivis et état de leur ticket, par Rules::key().
     *
     * @param int $id Une seule ligne (relue sous verrou), 0 pour toutes.
     * @return array<string, array{id: int, cve_id: string, entities_id: int, tickets_id: int, machines: int,
     *     is_kev: bool, resolved_notified: bool, origin: string, seen_by_sync: bool, ticket_state: string,
     *     solved_at: ?string}>
     */
    public static function states(int $id = 0): array
    {
        global $DB;

        $table = self::TABLE;
        if (!$DB->tableExists($table)) {
            return [];
        }
        $done = array_map('intval', array_values(array_merge(
            Ticket::getSolvedStatusArray(),
            Ticket::getClosedStatusArray()
        )));
        $criteria = [
            'SELECT'    => [
                "$table.*",
                'glpi_tickets.status AS ticket_status',
                'glpi_tickets.is_deleted AS ticket_deleted',
                'glpi_tickets.solvedate',
                'glpi_tickets.closedate',
            ],
            'FROM'      => $table,
            'LEFT JOIN' => ['glpi_tickets' => ['FKEY' => [$table => 'tickets_id', 'glpi_tickets' => 'id']]],
        ];
        if ($id > 0) {
            $criteria['WHERE'] = ["$table.id" => $id];
        }
        $states = [];
        foreach ($DB->request($criteria) as $row) {
            $solvedAt = $row['solvedate'] ?? $row['closedate'] ?? null;
            $states[Rules::key((string) $row['cve_id'], (int) $row['entities_id'])] = [
                'id'                => (int) $row['id'],
                'cve_id'            => (string) $row['cve_id'],
                'entities_id'       => (int) $row['entities_id'],
                'tickets_id'        => (int) $row['tickets_id'],
                'machines'          => (int) $row['machines'],
                'is_kev'            => (bool) $row['is_kev'],
                'resolved_notified' => (bool) $row['resolved_notified'],
                'origin'            => ParkCveTicketRules::origin($row['origin']),
                'seen_by_sync'      => (bool) $row['seen_by_sync'],
                'ticket_state'      => Rules::ticketState(
                    $row['ticket_status'] !== null ? (int) $row['ticket_status'] : null,
                    (bool) $row['ticket_deleted'],
                    $done
                ),
                'solved_at'         => $solvedAt !== null ? (string) $solvedAt : null,
            ];
        }

        return $states;
    }

    /**
     * Tickets ouverts des autres regroupements : par produit (CVE signalées, null : toutes) et par produit
     * et CVE, avec l'entité de chaque ticket.
     *
     * @return array{software: array<int, array{tickets_id: int, reported: list<string>|null}>,
     *     pairs: array<string, int>, entities: array<int, int>}
     */
    private static function otherTickets(): array
    {
        global $DB;

        $software = ParkVulnerability::openSoftwareTickets();
        $pairs = ParkCveTicket::openTicketIds();
        $ids = array_values(array_unique([...array_column($software, 'tickets_id'), ...array_values($pairs)]));
        $entities = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'entities_id'],
                    'FROM'   => Ticket::getTable(),
                    'WHERE'  => ['id' => $chunk],
                ]) as $row
            ) {
                $entities[(int) $row['id']] = (int) $row['entities_id'];
            }
        }

        return ['software' => $software, 'pairs' => $pairs, 'entities' => $entities];
    }

    /**
     * Couples (CVE, entité) des lignes données. L'entité est celle de l'actif lui-même.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<string, int> $open
     * @param array{software: array<int, array{tickets_id: int, reported: list<string>|null}>,
     *     pairs: array<string, int>, entities: array<int, int>} $others
     * @param array<int, int> $covering Reçoit les tickets d'un autre regroupement qui suivent déjà la CVE
     *        dans une entité touchée (ticket => entité).
     * @return array<string, array{cve_id: string, entities_id: int, rows: list<array<string, mixed>>,
     *     lists: list<list<array{itemtype: string, items_id: int, entities_id: int}>>}>
     */
    private static function groupsOf(array $rows, array $open, array $others, array &$covering = []): array
    {
        if ($rows === []) {
            return [];
        }
        $memo = [];
        $entities = [];
        foreach ($rows as $i => $row) {
            $rows[$i]['by_entity'] = self::byEntity($row, $memo, $entities);
        }

        return Rules::groups(
            $rows,
            ParkCveExclusion::activeKeys(),
            $open,
            static function (int $canonicalId, string $cveId, int $entityId) use ($others, &$covering): bool {
                $tickets = [$others['pairs'][ParkCveTicketRules::pairKey($canonicalId, $cveId)] ?? 0];
                $software = $others['software'][$canonicalId] ?? null;
                if (
                    $software !== null
                    && ParkCveTicketRules::coveredBySoftwareTicket(
                        [$canonicalId => $software['reported']],
                        $canonicalId,
                        $cveId
                    )
                ) {
                    $tickets[] = $software['tickets_id'];
                }
                foreach ($tickets as $ticketsId) {
                    if ($ticketsId > 0 && ($others['entities'][$ticketsId] ?? -1) === $entityId) {
                        $covering[$ticketsId] = $entityId;

                        return true;
                    }
                }

                return false;
            }
        );
    }

    /**
     * Versions et machines touchées par une ligne, par entité. Les machines d'une version sont lues une
     * seule fois par passage ($memo) : les CVE d'un même logiciel les partagent.
     *
     * @param array<string, mixed> $row
     * @param array<string, array<int, list<array{itemtype: string, items_id: int, entities_id: int}>>> $memo
     * @param array<string, array<int, int>> $entities Entité des actifs déjà lus, par type.
     * @return array<int, array{versions: list<string>,
     *     lists: list<list<array{itemtype: string, items_id: int, entities_id: int}>>}>
     */
    private static function byEntity(array $row, array &$memo, array &$entities): array
    {
        $canonicalId = (int) $row['canonical_id'];
        $platforms = ParkVulnerability::platformsOfRows([$row]);
        $byEntity = [];
        foreach (array_unique(array_map('strval', $row['versions'])) as $version) {
            $key = $canonicalId . "\0" . $version . "\0" . implode(',', $platforms);
            if (!isset($memo[$key])) {
                $memo[$key] = [];
                $machines = ParkVulnerabilitySync::machinesFor($canonicalId, [$version], [], $platforms);
                foreach (self::inOwnEntity($machines, $entities) as $machine) {
                    $memo[$key][$machine['entities_id']][] = $machine;
                }
            }
            foreach ($memo[$key] as $entityId => $machines) {
                $byEntity[$entityId]['versions'][] = $version;
                $byEntity[$entityId]['lists'][] = $machines;
            }
        }

        return $byEntity;
    }

    /**
     * Machines avec l'entité de leur fiche : celle de l'installation du logiciel peut être en retard. Un
     * type sans entité et une fiche disparue sont écartés.
     *
     * @param list<array{itemtype: string, items_id: int, entities_id: int}> $machines
     * @param array<string, array<int, int>> $entities
     * @return list<array{itemtype: string, items_id: int, entities_id: int}>
     */
    private static function inOwnEntity(array $machines, array &$entities): array
    {
        global $DB;

        $missing = [];
        foreach ($machines as $machine) {
            if (!isset($entities[$machine['itemtype']][$machine['items_id']])) {
                $missing[$machine['itemtype']][$machine['items_id']] = $machine['items_id'];
            }
        }
        foreach ($missing as $itemtype => $ids) {
            $item = getItemForItemtype($itemtype);
            if (!$item instanceof CommonDBTM || !$item->isEntityAssign()) {
                continue;
            }
            foreach (array_chunk(array_values($ids), 1000) as $chunk) {
                foreach (
                    $DB->request([
                        'SELECT' => ['id', 'entities_id'],
                        'FROM'   => $item::getTable(),
                        'WHERE'  => ['id' => $chunk],
                    ]) as $row
                ) {
                    $entities[$itemtype][(int) $row['id']] = (int) $row['entities_id'];
                }
            }
        }
        $own = [];
        foreach ($machines as $machine) {
            $entityId = $entities[$machine['itemtype']][$machine['items_id']] ?? null;
            if ($entityId !== null) {
                $own[] = ['entities_id' => $entityId] + $machine;
            }
        }

        return $own;
    }

    /**
     * Entités où une dérogation validée et en cours couvre la CVE (sous-entités comprises si elle est
     * récursive). Sans la session : la tâche planifiée voit tout le parc.
     *
     * @param array<int, string> $cveIds
     * @return array<string, array<int, int>>
     */
    private static function waivedEntities(array $cveIds): array
    {
        global $DB;

        $cveIds = array_values(array_unique(array_map('strval', $cveIds)));
        $waivers = Waiver::getTable();
        $links = ParkRemediation::WAIVER_CVES_TABLE;
        $waived = [];
        foreach (array_chunk($cveIds, 1000) as $chunk) {
            foreach (
                $DB->request([
                    'SELECT'     => ["$links.cve_id", "$waivers.entities_id", "$waivers.is_recursive"],
                    'FROM'       => $links,
                    'INNER JOIN' => [
                        $waivers => ['FKEY' => [$links => 'plugin_grcmanager_waivers_id', $waivers => 'id']],
                    ],
                    'WHERE'      => [
                        "$links.cve_id"       => $chunk,
                        "$waivers.status"     => WaiverRules::STATUS_APPROVED,
                        "$waivers.is_deleted" => 0,
                        "$waivers.date_end"   => ['>=', date('Y-m-d')],
                    ],
                ]) as $row
            ) {
                $entityId = (int) $row['entities_id'];
                $recursive = (bool) $row['is_recursive'];
                $cveId = (string) $row['cve_id'];
                $waived[$cveId] = ($waived[$cveId] ?? []) + ParkCveExclusionRules::coveredEntities(
                    $entityId,
                    $recursive,
                    $recursive ? array_map('intval', array_values(getSonsOf('glpi_entities', $entityId))) : []
                );
            }
        }

        return $waived;
    }

    /**
     * Ligne du couple, réservée si elle n'existe pas : la clé unique refuse un doublon écrit au même
     * instant par une autre exécution, dont la ligne est alors reprise.
     */
    private static function rowId(string $cveId, int $entityId): int
    {
        global $DB;

        $where = ['cve_id' => $cveId, 'entities_id' => $entityId];
        $find = static fn (): int => (int) ($DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::TABLE,
            'WHERE'  => $where,
        ])->current()['id'] ?? 0);
        $id = $find();
        if ($id > 0) {
            return $id;
        }
        try {
            $DB->insert(self::TABLE, $where + ['tickets_id' => 0, 'date_creation' => date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            $id = $find();
            if ($id === 0) {
                throw $e;
            }

            return $id;
        }

        return $find();
    }

    /**
     * Crée ou complète le ticket d'un couple, sous le verrou de sa ligne : deux exécutions simultanées
     * (tâche planifiée et demande à la main comprises) ne donnent qu'un ticket et qu'un suivi.
     *
     * @param array{cve_id: string, entities_id: int, rows: list<array<string, mixed>>,
     *     lists: list<list<array{itemtype: string, items_id: int, entities_id: int}>>} $group
     * @return array{tickets_id: int, created: bool, followups: int}
     */
    private static function apply(array $group, string $origin): array
    {
        $id = self::rowId($group['cve_id'], $group['entities_id']);

        return SourceLock::run(
            self::TABLE,
            $id,
            static fn (): ?array => self::applyLocked($id, $group, $origin)
        ) ?? ['tickets_id' => 0, 'created' => false, 'followups' => 0];
    }

    /**
     * @param array{cve_id: string, entities_id: int, rows: list<array<string, mixed>>,
     *     lists: list<list<array{itemtype: string, items_id: int, entities_id: int}>>} $group
     * @return array{tickets_id: int, created: bool, followups: int}|null Null : création refusée par GLPI.
     */
    private static function applyLocked(int $id, array $group, string $origin): ?array
    {
        global $DB;

        $state = array_values(self::states($id))[0] ?? null;
        if ($state === null) {
            return null;
        }
        $machines = Rules::machines($group['lists']);
        $isKev = in_array(true, array_map('boolval', array_column($group['rows'], 'is_kev')), true);
        $automatic = $origin === ParkCveTicketRules::ORIGIN_AUTO;
        $created = false;
        if ($state['ticket_state'] !== Rules::TICKET_OPEN) {
            if ($automatic && !self::mayReplace($state)) {
                return ['tickets_id' => 0, 'created' => false, 'followups' => 0];
            }
            // Un ticket automatique de SentinelOne ou Defender suit déjà le couple : il est repris.
            $ticketsId = EndpointVulnerability::openAutoTicket($group['cve_id'], $group['entities_id']);
            if ($ticketsId === 0) {
                $previous = $state['ticket_state'] === Rules::TICKET_DONE ? $state['tickets_id'] : 0;
                $ticketsId = self::createTicket($group, $machines, $isKev, $previous);
                $created = true;
            }
            if ($ticketsId <= 0) {
                return null;
            }
            $state = [
                'tickets_id'        => $ticketsId,
                'machines'          => count($machines),
                'is_kev'            => $isKev,
                'origin'            => $origin,
                'seen_by_sync'      => $automatic,
            ] + $state;
            $DB->update(self::TABLE, [
                'tickets_id'    => $ticketsId,
                'origin'        => $origin,
                'date_creation' => date('Y-m-d H:i:s'),
            ], ['id' => $id]);
        }
        $links = ParkVulnerability::linkMachines($state['tickets_id'], $machines);
        $followups = 0;
        if (!$created) {
            $reasons = ParkVulnerabilityRules::followUps(
                $state['machines'],
                $state['is_kev'],
                count($machines),
                $isKev
            );
            if ($links['added'] > 0) {
                $reasons[] = 'machines_linked';
            }
            if ($links['capped'] && array_intersect($reasons, ['machines_up', 'machines_linked']) !== []) {
                $reasons[] = 'items_capped';
            }
            if ($reasons !== []) {
                $followups = ParkVulnerability::addFollowup(
                    $state['tickets_id'],
                    $reasons,
                    count($machines),
                    $links['added']
                );
            }
        }
        $DB->update(self::TABLE, [
            'machines'          => count($machines),
            'is_kev'            => (int) $isKev,
            'resolved_notified' => 0,
            'seen_by_sync'      => (int) ($automatic || $state['seen_by_sync']),
        ], ['id' => $id]);

        return ['tickets_id' => $state['tickets_id'], 'created' => $created, 'followups' => $followups];
    }

    /**
     * @param array{cve_id: string, entities_id: int, rows: list<array<string, mixed>>, ...} $group
     * @param list<array{itemtype: string, items_id: int, entities_id: int}> $machines
     * @param int $previous Ticket résolu ou clos du même couple, 0 sinon.
     */
    private static function createTicket(array $group, array $machines, bool $isKev, int $previous): int
    {
        global $CFG_GLPI;

        $rows = ParkRemediation::annotate($group['rows']);
        $first = $rows[0];
        $cvss = $first['cvss'] !== null ? (float) $first['cvss'] : null;
        $products = Rules::products($rows);
        $productNames = implode(', ', array_unique(array_column($products, 'name')));
        $enrichment = NvdCveEnrichmentService::getForCve($group['cve_id']);
        $details = ParkCveTicketRules::titleDetails($cvss, $isKev);
        $name = $details !== ''
            ? sprintf(
                __('%1$s (%2$s): %3$s, %4$d machine(s)', 'grcmanager'),
                $group['cve_id'],
                $details,
                $productNames,
                count($machines)
            )
            : sprintf(
                __('%1$s: %2$s, %3$d machine(s)', 'grcmanager'),
                $group['cve_id'],
                $productNames,
                count($machines)
            );
        $ticketsId = (int) (new Ticket())->add([
            'name'        => mb_substr($name, 0, 255),
            'content'     => TemplateRenderer::getInstance()->render(self::TICKET_TEMPLATE, [
                'products'        => $products,
                'entity'          => (string) Dropdown::getDropdownName('glpi_entities', $group['entities_id']),
                'previous_ticket' => $previous,
                'machines'        => count($machines),
                'max_items'       => ParkVulnerability::getTicketItemLimit(),
                'description'     => (string) ($first['description'] ?? ''),
                'cves'            => [$first],
                'others'          => 0,
                'kev'             => $isKev ? 1 : 0,
                'links'           => array_slice($enrichment['patch_links'] ?? [], 0, 5),
                'park_url'        => rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
                    . ParkVulnerability::getSearchURL(false),
                'due'             => ParkRemediation::earliestDue($rows),
            ]),
            'entities_id' => $group['entities_id'],
            'type'        => Ticket::INCIDENT_TYPE,
            'urgency'     => ParkVulnerabilityRules::urgency($cvss, $isKev),
            'impact'      => 4,
        ]);
        if ($ticketsId > 0) {
            AuditLog::record('add', Ticket::class, $ticketsId, 0, 'success', [
                'source'      => 'park_cve_entity',
                'cve'         => $group['cve_id'],
                'entities_id' => $group['entities_id'],
            ]);
        }

        return $ticketsId;
    }

    /**
     * Plus aucune machine vulnérable dans l'entité : un seul suivi, le ticket reste ouvert. Rien tant que
     * SentinelOne ou Defender signale encore la CVE sur un ordinateur de ce ticket.
     *
     * @param array{id: int, tickets_id: int, ...} $state
     */
    private static function noticeGone(array $state): int
    {
        if (EndpointVulnerability::hasOpenLines($state['tickets_id'])) {
            return 0;
        }

        return SourceLock::run(self::TABLE, $state['id'], static function () use ($state): int {
            global $DB;

            $current = array_values(self::states($state['id']))[0] ?? null;
            if (
                $current === null
                || $current['ticket_state'] !== Rules::TICKET_OPEN
                || $current['resolved_notified']
                || !ParkCveTicketRules::resolvedNoticeDue($current['origin'], $current['seen_by_sync'])
            ) {
                return 0;
            }
            $excluded = Rules::isExcludedIn(
                ParkCveExclusion::activeKeys(),
                $current['cve_id'],
                $current['entities_id']
            );
            $DB->update(self::TABLE, ['machines' => 0, 'resolved_notified' => 1], ['id' => $current['id']]);

            return ParkVulnerability::addFollowup($current['tickets_id'], [$excluded ? 'excluded' : 'resolved'], 0);
        }) ?? 0;
    }
}
