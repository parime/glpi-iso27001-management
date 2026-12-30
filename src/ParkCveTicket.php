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

use Config;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\ParkCveTicketCveTables;
use GlpiPlugin\Grcmanager\Services\Cve\NvdCveEnrichmentService;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveExclusionRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveTicketRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilityRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use Session;
use Ticket;

/**
 * Issue #1266, étapes 2 et 3 : tickets des vulnérabilités du parc regroupés par CVE (un ticket par CVE et
 * par produit du catalogue), au choix de l'administrateur. Mêmes seuils, même plafond par passage,
 * mêmes liaisons de machines (#702) et mêmes motifs de suivi que les tickets par logiciel
 * (ParkVulnerability), qui restent le regroupement par défaut. Les tickets déjà ouverts gardent
 * leurs suivis quel que soit le regroupement choisi ensuite.
 */
final class ParkCveTicket
{
    public const TABLE = ParkCveTicketCveTables::TICKETS;

    private const CONFIG_KEY = 'park_ticket_grouping';

    /** Regroupement des tickets automatiques : ParkCveTicketRules::GROUPING_*. */
    public static function getGrouping(): string
    {
        $values = Config::getConfigurationValues('plugin:grcmanager', [self::CONFIG_KEY]);

        return ParkCveTicketRules::grouping($values[self::CONFIG_KEY] ?? null);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function saveGrouping(array $input): void
    {
        if (!array_key_exists(self::CONFIG_KEY, $input)) {
            return;
        }
        Config::setConfigurationValues('plugin:grcmanager', [
            self::CONFIG_KEY => ParkCveTicketRules::grouping($input[self::CONFIG_KEY]),
        ]);
    }

    /**
     * Tickets par CVE suivis, par ParkCveTicketRules::pairKey(). Un ticket résolu, clos ou
     * supprimé n'est plus « ouvert » : le couple peut alors recevoir un nouveau ticket.
     *
     * @return array<string, array{
     *     id: int, canonical_id: int, cve_id: string, tickets_id: int, machines: int, is_kev: bool,
     *     resolved_notified: bool, origin: string, seen_by_sync: bool, open: bool
     * }>
     */
    public static function ticketsByPair(): array
    {
        global $DB;

        $table = self::TABLE;
        $done = array_merge(Ticket::getSolvedStatusArray(), Ticket::getClosedStatusArray());
        $tickets = [];
        foreach (
            $DB->request([
                'SELECT'    => ["$table.*", 'glpi_tickets.status AS ticket_status', 'glpi_tickets.is_deleted'],
                'FROM'      => $table,
                'LEFT JOIN' => ['glpi_tickets' => ['FKEY' => [$table => 'tickets_id', 'glpi_tickets' => 'id']]],
            ]) as $row
        ) {
            $canonicalId = (int) $row['plugin_grcmanager_canonicalproducts_id'];
            $tickets[ParkCveTicketRules::pairKey($canonicalId, (string) $row['cve_id'])] = [
                'id'                => (int) $row['id'],
                'canonical_id'      => $canonicalId,
                'cve_id'            => (string) $row['cve_id'],
                'tickets_id'        => (int) $row['tickets_id'],
                'machines'          => (int) $row['machines'],
                'is_kev'            => (bool) $row['is_kev'],
                'resolved_notified' => (bool) $row['resolved_notified'],
                'origin'            => ParkCveTicketRules::origin($row['origin'] ?? null),
                'seen_by_sync'      => (bool) ($row['seen_by_sync'] ?? true),
                'open'              => $row['ticket_status'] !== null && !$row['is_deleted']
                    && !in_array((int) $row['ticket_status'], $done, true),
            ];
        }

        return $tickets;
    }

    /**
     * Ticket par CVE ouvert, par ParkCveTicketRules::pairKey(), pour l'affichage.
     *
     * @return array<string, int>
     */
    public static function openTicketIds(): array
    {
        $ids = [];
        foreach (self::ticketsByPair() as $key => $ticket) {
            if ($ticket['open']) {
                $ids[$key] = $ticket['tickets_id'];
            }
        }

        return $ids;
    }

    /**
     * Ticket d'une CVE pour un produit du catalogue : la CVE (description, CVSS, EPSS, KEV, liens
     * de correctif), les versions qu'elle touche, l'échéance (#601) et les machines liées
     * (ParkVulnerability::getTicketItemLimit() au plus, de l'entité du ticket seulement, #702 et
     * #1794). Création uniquement : l'urgence est calculée une fois, le ticket n'est jamais fermé
     * automatiquement.
     *
     * @param array<string, mixed> $row Ligne de ParkVulnerability::getVulnerabilityRows().
     * @param array<string, mixed>|null $entityCriteria Null pour la tâche planifiée (tout le parc) ;
     *        la restriction de la session pour une demande d'un utilisateur.
     * @param string $origin ParkCveTicketRules::ORIGIN_* : un ticket demandé à la main n'est pas
     *        encore vu par la tâche planifiée.
     */
    public static function createTicket(
        array $row,
        ?array $entityCriteria = null,
        string $origin = ParkCveTicketRules::ORIGIN_AUTO
    ): int {
        $origin = ParkCveTicketRules::origin($origin);
        global $DB, $CFG_GLPI;

        $row = ParkRemediation::annotate([$row])[0];
        $canonicalId = (int) $row['canonical_id'];
        $cveId = (string) $row['cve_id'];
        $versions = array_values(array_unique(array_map('strval', $row['versions'])));
        sort($versions);
        // Issue #1621 : sans les machines des entités où la CVE est exclue.
        $machines = ParkCveExclusionRules::uncoveredMachines(
            ParkVulnerabilitySync::machinesFor(
                $canonicalId,
                $versions,
                $entityCriteria ?? [],
                ParkVulnerability::platformsOfRows([$row])
            ),
            $canonicalId,
            [$cveId],
            ParkCveExclusion::activeKeys()
        );
        $entities = array_count_values(array_column($machines, 'entities_id'));
        arsort($entities);
        if ($entityCriteria !== null) {
            $entities = array_filter(
                $entities,
                static fn (int $entityId): bool => Session::haveAccessToEntity($entityId),
                ARRAY_FILTER_USE_KEY
            );
            if ($entities === []) {
                return 0;
            }
        }
        $isKev = (bool) $row['is_kev'];
        $cvss = $row['cvss'] !== null ? (float) $row['cvss'] : null;
        $enrichment = NvdCveEnrichmentService::getForCve($cveId);
        $content = TemplateRenderer::getInstance()->render('@grcmanager/park_cve_ticket.html.twig', [
            'product'     => $row['product'],
            'versions'    => $versions,
            'machines'    => count($machines),
            // Issue #1794 : nombre maximal d'éléments liés, réglable.
            'max_items'   => ParkVulnerability::getTicketItemLimit(),
            'description' => (string) ($row['description'] ?? ''),
            'cves'        => [$row],
            'others'      => 0,
            'kev'         => $isKev ? 1 : 0,
            'links'       => array_slice($enrichment['patch_links'] ?? [], 0, 5),
            'park_url'    => rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/')
                . ParkVulnerability::getSearchURL(false),
            'due'         => ParkRemediation::earliestDue([$row]),
        ]);
        $details = ParkCveTicketRules::titleDetails($cvss, $isKev);
        $name = $details !== ''
            ? sprintf(
                __('%1$s (%2$s): %3$s, %4$d machine(s)', 'grcmanager'),
                $cveId,
                $details,
                $row['product'],
                count($machines)
            )
            : sprintf(__('%1$s: %2$s, %3$d machine(s)', 'grcmanager'), $cveId, $row['product'], count($machines));
        $ticketsId = (int) (new Ticket())->add([
            'name'        => $name,
            'content'     => $content,
            'entities_id' => (int) (array_key_first($entities) ?? 0),
            'type'        => Ticket::INCIDENT_TYPE,
            'urgency'     => ParkVulnerabilityRules::urgency($cvss, $isKev),
            'impact'      => 4,
        ]);
        if ($ticketsId <= 0) {
            return 0;
        }
        ParkVulnerability::linkMachines($ticketsId, $machines);
        $state = [
            'tickets_id'        => $ticketsId,
            'machines'          => count($machines),
            'is_kev'            => (int) $isKev,
            'resolved_notified' => 0,
            'origin'            => $origin,
            'seen_by_sync'      => (int) ($origin === ParkCveTicketRules::ORIGIN_AUTO),
            'date_creation'     => date('Y-m-d H:i:s'),
        ];
        $existing = self::ticketsByPair()[ParkCveTicketRules::pairKey($canonicalId, $cveId)] ?? null;
        if ($existing !== null) {
            $DB->update(self::TABLE, $state, ['id' => $existing['id']]);
        } else {
            $DB->insert(self::TABLE, [
                'plugin_grcmanager_canonicalproducts_id' => $canonicalId,
                'cve_id'                                 => $cveId,
            ] + $state);
        }

        return $ticketsId;
    }

    /**
     * Issue #1266, étape 3 : ticket à la demande pour une CVE et un produit du catalogue (bouton de
     * « Vérifier une CVE »). Dans l'ordre :
     * - le ticket par CVE ouvert du couple, s'il existe ;
     * - sinon le ticket par logiciel ouvert du produit s'il signale déjà la CVE (jamais deux tickets
     *   pour la même CVE) ;
     * - sinon un nouveau ticket par CVE, seulement si le couple figure dans les vulnérabilités du
     *   parc, limité aux machines et aux entités de l'utilisateur.
     * Un ticket ouvert que l'utilisateur ne peut pas lire n'est ni ouvert ni dupliqué : 0, comme un
     * couple absent du parc.
     */
    public static function ticketForPair(int $canonicalId, string $cveId): int
    {
        $cveId = strtoupper(trim($cveId));
        if ($canonicalId <= 0 || ParkCveTicketRules::checkIdentifiers($cveId, 1)['ids'] !== [$cveId]) {
            return 0;
        }
        $open = self::openTicketIds()[ParkCveTicketRules::pairKey($canonicalId, $cveId)] ?? 0;
        if ($open > 0) {
            return (new Ticket())->can($open, READ) ? $open : 0;
        }
        // Issue #1963 : un ticket par entité encore ouvert suit déjà la CVE.
        $byEntity = ParkCveEntityTicket::openTicketFor($cveId);
        if ($byEntity !== null) {
            return $byEntity;
        }
        $software = ParkVulnerability::openSoftwareTickets();
        $coverage = array_map(static fn (array $ticket): ?array => $ticket['reported'], $software);
        if (ParkCveTicketRules::coveredBySoftwareTicket($coverage, $canonicalId, $cveId)) {
            $ticketsId = $software[$canonicalId]['tickets_id'];

            return (new Ticket())->can($ticketsId, READ) ? $ticketsId : 0;
        }
        $criteria = ParkVulnerability::entityCriteria();
        foreach (ParkVulnerability::getVulnerabilityRows(false, $criteria) as $row) {
            if ($row['canonical_id'] === $canonicalId && $row['cve_id'] === $cveId) {
                return self::createTicket($row, $criteria, ParkCveTicketRules::ORIGIN_MANUAL);
            }
        }

        return 0;
    }

    /**
     * Passe de la tâche planifiée, après celle des tickets par logiciel : un suivi sur chaque ticket
     * par CVE ouvert quand la situation change (quel que soit le regroupement choisi), puis, si les
     * tickets sont regroupés par CVE, un ticket par couple au-delà des seuils ($limit au plus, les
     * plus graves d'abord). Tout le parc, sans restriction d'entité.
     *
     * @param list<array<string, mixed>> $rows Lignes de ParkVulnerability::getVulnerabilityRows(),
     *        les plus graves d'abord.
     * @param array{enabled: bool, kev: bool, cvss: float, epss: float} $thresholds
     * @param array<int, list<string>|null> $softwareTickets CVE signalées sur le ticket par logiciel
     *        ouvert, par produit du catalogue.
     * @return array{created: int, followups: int}
     */
    public static function processTickets(array $rows, array $thresholds, array $softwareTickets, int $limit): array
    {
        global $DB;

        $result = ['created' => 0, 'followups' => 0];
        $byPair = [];
        foreach ($rows as $row) {
            $byPair[ParkCveTicketRules::pairKey((int) $row['canonical_id'], (string) $row['cve_id'])] = $row;
        }
        $tickets = self::ticketsByPair();
        $excluded = ParkCveExclusion::activeKeys();
        foreach ($tickets as $key => $existing) {
            if (!$existing['open']) {
                continue;
            }
            $row = $byPair[$key] ?? null;
            if ($row === null) {
                // Un ticket demandé à la main n'est dit « résolu » qu'après que la tâche planifiée a
                // vu sa CVE au moins une fois (#1266, point 4 de la réponse du 6 décembre).
                if (
                    !$existing['resolved_notified']
                    && ParkCveTicketRules::resolvedNoticeDue($existing['origin'], $existing['seen_by_sync'])
                ) {
                    $result['followups'] += ParkVulnerability::addFollowup($existing['tickets_id'], ['resolved'], 0);
                    $DB->update(self::TABLE, ['machines' => 0, 'resolved_notified' => 1], ['id' => $existing['id']]);
                }
                continue;
            }
            // Issue #1621 : sans les machines des entités où la CVE est exclue.
            $found = ParkCveExclusionRules::uncoveredMachines(
                ParkVulnerabilitySync::machinesFor(
                    $existing['canonical_id'],
                    array_values(array_map('strval', $row['versions'])),
                    [],
                    ParkVulnerability::platformsOfRows([$row])
                ),
                (int) $existing['canonical_id'],
                [(string) $row['cve_id']],
                $excluded
            );
            $machines = count($found);
            $isKev = (bool) $row['is_kev'];
            $reasons = ParkVulnerabilityRules::followUps($existing['machines'], $existing['is_kev'], $machines, $isKev);
            $links = ParkVulnerability::linkMachines($existing['tickets_id'], $found);
            if ($links['added'] > 0) {
                $reasons[] = 'machines_linked';
            }
            if ($links['capped'] && array_intersect($reasons, ['machines_up', 'machines_linked']) !== []) {
                $reasons[] = 'items_capped';
            }
            if ($reasons !== []) {
                $result['followups'] += ParkVulnerability::addFollowup(
                    $existing['tickets_id'],
                    $reasons,
                    $machines,
                    $links['added']
                );
            }
            $DB->update(self::TABLE, [
                'machines'          => $machines,
                'is_kev'            => (int) $isKev,
                'resolved_notified' => 0,
                'seen_by_sync'      => 1,
            ], ['id' => $existing['id']]);
        }

        if (self::getGrouping() !== ParkCveTicketRules::GROUPING_CVE || $limit <= 0) {
            return $result;
        }
        // Issue #1963 : une CVE encore suivie par un ticket par entité n'en reçoit pas un second.
        $byEntity = ParkCveEntityTicket::openCves();
        $due = array_values(array_filter(
            $rows,
            static fn (array $r): bool => !isset($byEntity[$r['cve_id']]) && ParkVulnerabilityRules::ticketDue(
                $r['cvss'] !== null ? (float) $r['cvss'] : null,
                (bool) $r['is_kev'],
                $r['epss'] !== null ? (float) $r['epss'] : null,
                $thresholds
            )
        ));
        $open = [];
        foreach ($tickets as $key => $ticket) {
            if ($ticket['open']) {
                $open[$key] = $ticket['tickets_id'];
            }
        }
        foreach (ParkCveTicketRules::pairsToCreate($due, $open, $softwareTickets, $limit) as $row) {
            $result['created'] += self::createTicket($row) > 0 ? 1 : 0;
        }

        return $result;
    }
}
