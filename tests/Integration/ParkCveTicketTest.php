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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\ParkCveCheck;
use GlpiPlugin\Grcmanager\ParkCveTicket;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveTicketRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;

/**
 * Issue #1266, étapes 2 et 3 : tickets regroupés par CVE et « Vérifier une CVE », sans appel
 * réseau (les CVE et leurs scores sont posés directement, comme les écrirait la synchronisation).
 * Aucun libellé traduit n'est comparé : seuls les identifiants, les nombres et les liens.
 */
final class ParkCveTicketTest extends GrcmanagerIntegrationTestCase
{
    private const CPE = 'cpe:2.3:a:phpunitdemo:cvereader:3.0:*:*:*:*:*:*:*';

    private const OTHER_CPE = 'cpe:2.3:a:phpunitdemo:cvewriter:4.0:*:*:*:*:*:*:*';

    private const CHECK_CPE = 'cpe:2.3:a:phpunitdemo:cvechecker:5.0:*:*:*:*:*:*:*';

    private const ORIGIN_CPE = 'cpe:2.3:a:phpunitdemo:cveorigin:6.0:*:*:*:*:*:*:*';

    /**
     * @return list<int> Ordinateurs créés.
     */
    private function install(string $softwareName, string $version, int $machines): array
    {
        $software = new \Software();
        $softwareId = $software->getFromDBByCrit(['name' => $softwareName, 'entities_id' => 0])
            ? (int) $software->getID()
            : (int) $software->add(['name' => $softwareName, 'entities_id' => 0]);
        $versionId = (int) (new \SoftwareVersion())->add([
            'name'         => $version,
            'softwares_id' => $softwareId,
            'entities_id'  => 0,
        ]);
        $computers = [];
        for ($i = 0; $i < $machines; $i++) {
            $computerId = (int) (new \Computer())->add([
                'name'        => 'PC demo ' . random_int(1, 999999),
                'entities_id' => 0,
            ]);
            (new \Item_SoftwareVersion())->add([
                'items_id'            => $computerId,
                'itemtype'            => \Computer::class,
                'softwareversions_id' => $versionId,
                'entities_id'         => 0,
            ]);
            $computers[] = $computerId;
        }

        return $computers;
    }

    private function cve(float $cvss): string
    {
        global $DB;

        $cve = 'CVE-2099-' . random_int(100000, 999999);
        $DB->insert('glpi_plugin_grcmanager_cveenrichments', [
            'cve_id' => $cve, 'cvss_score' => $cvss, 'severity' => 'X', 'fetch_status' => 'ok',
        ]);

        return $cve;
    }

    /** Seuils : CVSS 10 seulement ; regroupement donné ; réglages rétablis ensuite. */
    private function withSettings(string $grouping, callable $test): void
    {
        $saved = ParkVulnerability::getTicketThresholds();
        $savedGrouping = ParkCveTicket::getGrouping();
        try {
            ParkVulnerability::saveTicketThresholds([
                'park_tickets_enabled'     => 1,
                'park_ticket_cvss'         => 10,
                'park_ticket_epss_percent' => 100,
            ]);
            ParkCveTicket::saveGrouping(['park_ticket_grouping' => $grouping]);
            $test();
        } finally {
            ParkCveTicket::saveGrouping(['park_ticket_grouping' => $savedGrouping]);
            ParkVulnerability::saveTicketThresholds([
                'park_tickets_enabled'     => $saved['enabled'] ? 1 : 0,
                'park_ticket_kev'          => $saved['kev'] ? 1 : 0,
                'park_ticket_cvss'         => $saved['cvss'],
                'park_ticket_epss_percent' => $saved['epss'] * 100,
            ]);
        }
    }

    private function cveTicketOf(int $canonicalId, string $cveId): int
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => ParkCveTicket::TABLE,
            'WHERE' => ['plugin_grcmanager_canonicalproducts_id' => $canonicalId, 'cve_id' => $cveId],
        ])->current();

        return (int) ($row['tickets_id'] ?? 0);
    }

    private function softwareTicketOf(int $canonicalId): int
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => ParkVulnerabilitySync::TICKETS_TABLE,
            'WHERE' => ['plugin_grcmanager_canonicalproducts_id' => $canonicalId],
        ])->current();

        return (int) ($row['tickets_id'] ?? 0);
    }

    private function countWhere(string $table, array $where): int
    {
        global $DB;

        return count($DB->request(['FROM' => $table, 'WHERE' => $where]));
    }

    private function followups(int $ticketsId): int
    {
        return $this->countWhere('glpi_itilfollowups', ['itemtype' => \Ticket::class, 'items_id' => $ticketsId]);
    }

    public function testGroupingIsSavedAndUnknownValueFallsBack(): void
    {
        $this->withSettings(ParkCveTicketRules::GROUPING_CVE, function (): void {
            $this->assertSame(ParkCveTicketRules::GROUPING_CVE, ParkCveTicket::getGrouping());
            ParkCveTicket::saveGrouping(['park_ticket_grouping' => 'everything']);
            $this->assertSame(ParkCveTicketRules::GROUPING_SOFTWARE, ParkCveTicket::getGrouping());
            // Un envoi d'un autre formulaire (sans la clé) ne change rien.
            ParkCveTicket::saveGrouping(['park_ticket_grouping' => 'cve']);
            ParkCveTicket::saveGrouping([]);
            $this->assertSame(ParkCveTicketRules::GROUPING_CVE, ParkCveTicket::getGrouping());
        });
    }

    /**
     * Un ticket par CVE au-delà des seuils, lié aux machines de la CVE ; ni ticket par logiciel ni
     * ticket pour la CVE sous les seuils ; suivis quand des machines s'ajoutent ou que la CVE
     * disparaît du parc ; un second ticket pour une seconde CVE.
     */
    public function testOneTicketPerCveFollowsTheFleet(): void
    {
        $this->withSettings(ParkCveTicketRules::GROUPING_CVE, function (): void {
            $name = 'PhpUnitDemo CveReader ' . random_int(1000, 9999);
            $computers = $this->install($name, '3.0', 2);
            $id = (int) ParkVulnerability::confirm($name, self::CPE);
            $critical = $this->cve(10.0);
            $low = $this->cve(4.3);
            ParkVulnerabilitySync::replaceParkCves($id, '3.0', [$critical, $low]);

            ParkVulnerability::processTickets();
            $ticketsId = $this->cveTicketOf($id, $critical);
            $this->assertGreaterThan(0, $ticketsId);
            $this->assertSame(0, $this->cveTicketOf($id, $low), 'Sous les seuils : pas de ticket.');
            $this->assertSame(0, $this->softwareTicketOf($id), 'Regroupement par CVE : pas de ticket par logiciel.');
            $ticket = new \Ticket();
            $this->assertTrue($ticket->getFromDB($ticketsId));
            $this->assertStringContainsString($critical, (string) $ticket->fields['name']);
            $this->assertStringContainsString('CVSS 10.0', (string) $ticket->fields['name']);
            foreach ($computers as $computerId) {
                $this->assertSame(1, $this->countWhere('glpi_items_tickets', [
                    'tickets_id' => $ticketsId, 'itemtype' => \Computer::class, 'items_id' => $computerId,
                ]));
            }
            $this->assertSame($ticketsId, ParkCveTicket::openTicketIds()[ParkCveTicketRules::pairKey($id, $critical)]);

            // Passe suivante sans changement : ni ticket ni suivi.
            ParkVulnerability::processTickets();
            $this->assertSame(
                1,
                $this->countWhere(ParkCveTicket::TABLE, ['plugin_grcmanager_canonicalproducts_id' => $id])
            );
            $this->assertSame(0, $this->followups($ticketsId));

            // Une machine de plus : un suivi, la machine liée, toujours le même ticket.
            $added = $this->install($name, '3.0', 1);
            ParkVulnerability::processTickets();
            $this->assertSame($ticketsId, $this->cveTicketOf($id, $critical));
            $this->assertSame(1, $this->followups($ticketsId));
            $this->assertSame(1, $this->countWhere('glpi_items_tickets', [
                'tickets_id' => $ticketsId, 'itemtype' => \Computer::class, 'items_id' => $added[0],
            ]));

            // Une seconde CVE au-delà des seuils : son propre ticket.
            $second = $this->cve(10.0);
            ParkVulnerabilitySync::replaceParkCves($id, '3.0', [$critical, $low, $second]);
            ParkVulnerability::processTickets();
            $secondTicket = $this->cveTicketOf($id, $second);
            $this->assertGreaterThan(0, $secondTicket);
            $this->assertNotSame($ticketsId, $secondTicket);

            // La première CVE disparaît du parc : un suivi, une seule fois.
            ParkVulnerabilitySync::replaceParkCves($id, '3.0', [$low, $second]);
            ParkVulnerability::processTickets();
            $this->assertSame(2, $this->followups($ticketsId));
            ParkVulnerability::processTickets();
            $this->assertSame(2, $this->followups($ticketsId));
            $this->assertSame(0, $this->followups($secondTicket));
        });
    }

    /**
     * Passage du regroupement par logiciel au regroupement par CVE : le ticket par logiciel encore
     * ouvert garde ses suivis et ses CVE ne reçoivent pas de second ticket ; une nouvelle CVE va
     * dans son suivi (#1266, étape 1). Au retour par logiciel, le ticket par CVE garde ses suivis.
     */
    public function testSwitchingGroupingNeverDuplicatesAnOpenTicket(): void
    {
        $this->withSettings(ParkCveTicketRules::GROUPING_SOFTWARE, function (): void {
            $name = 'PhpUnitDemo CveWriter ' . random_int(1000, 9999);
            $this->install($name, '4.0', 1);
            $id = (int) ParkVulnerability::confirm($name, self::OTHER_CPE);
            $first = $this->cve(10.0);
            ParkVulnerabilitySync::replaceParkCves($id, '4.0', [$first]);
            ParkVulnerability::processTickets();
            $softwareTicket = $this->softwareTicketOf($id);
            $this->assertGreaterThan(0, $softwareTicket);
            $this->assertSame(0, $this->cveTicketOf($id, $first));

            ParkCveTicket::saveGrouping(['park_ticket_grouping' => ParkCveTicketRules::GROUPING_CVE]);
            $later = $this->cve(10.0);
            ParkVulnerabilitySync::replaceParkCves($id, '4.0', [$first, $later]);
            ParkVulnerability::processTickets();
            $this->assertSame(0, $this->cveTicketOf($id, $first), 'Déjà dans le ticket par logiciel.');
            $this->assertSame(0, $this->cveTicketOf($id, $later), 'Signalée par un suivi du ticket par logiciel.');
            $this->assertSame(1, $this->followups($softwareTicket));

            // Le ticket par logiciel est résolu : les CVE reçoivent alors leur ticket.
            $ticket = new \Ticket();
            $this->assertTrue($ticket->update(['id' => $softwareTicket, 'status' => \CommonITILObject::SOLVED]));
            ParkVulnerability::processTickets();
            $this->assertGreaterThan(0, $this->cveTicketOf($id, $first));
            $this->assertGreaterThan(0, $this->cveTicketOf($id, $later));
            $this->assertSame($softwareTicket, $this->softwareTicketOf($id), 'Pas de nouveau ticket par logiciel.');

            // Retour par logiciel : ses CVE ont toutes un ticket par CVE ouvert, donc pas de nouveau
            // ticket par logiciel ; les tickets par CVE gardent leurs suivis.
            ParkCveTicket::saveGrouping(['park_ticket_grouping' => ParkCveTicketRules::GROUPING_SOFTWARE]);
            $cveTicket = $this->cveTicketOf($id, $first);
            $this->install($name, '4.0', 1);
            ParkVulnerability::processTickets();
            $this->assertSame($softwareTicket, $this->softwareTicketOf($id), 'Pas de ticket en double.');
            $this->assertSame(1, $this->followups($cveTicket), 'Machine de plus : suivi du ticket par CVE.');

            // Une nouvelle CVE sans ticket : le regroupement par logiciel reprend.
            $third = $this->cve(10.0);
            ParkVulnerabilitySync::replaceParkCves($id, '4.0', [$first, $later, $third]);
            ParkVulnerability::processTickets();
            $this->assertNotSame($softwareTicket, $this->softwareTicketOf($id));
            $this->assertSame(0, $this->cveTicketOf($id, $third));
        });
    }

    /**
     * Étape 3 : ticket à la demande pour un couple du parc, même sous les seuils et quel que soit le
     * regroupement ; jamais de doublon (le ticket par CVE ouvert, ou le ticket par logiciel qui
     * signale déjà la CVE) ; rien pour un couple absent du parc ou un identifiant mal formé.
     */
    public function testTicketForPairOnDemandNeverDuplicates(): void
    {
        $this->withSettings(ParkCveTicketRules::GROUPING_SOFTWARE, function (): void {
            $name = 'PhpUnitDemo CveChecker ' . random_int(1000, 9999);
            $computers = $this->install($name, '5.0', 2);
            $id = (int) ParkVulnerability::confirm($name, self::CHECK_CPE);
            $low = $this->cve(5.0);
            $other = $this->cve(6.0);
            ParkVulnerabilitySync::replaceParkCves($id, '5.0', [$low]);

            $this->assertSame(0, ParkCveTicket::ticketForPair($id, $other), 'CVE absente du parc.');
            $this->assertSame(0, ParkCveTicket::ticketForPair($id, 'CVE-99-1'), 'Identifiant mal formé.');
            $this->assertSame(0, ParkCveTicket::ticketForPair(0, $low));

            $ticketsId = ParkCveTicket::ticketForPair($id, strtolower($low));
            $this->assertGreaterThan(0, $ticketsId, 'Sous les seuils, mais demandé.');
            $this->assertSame($ticketsId, $this->cveTicketOf($id, $low));
            $this->assertSame(0, $this->softwareTicketOf($id));
            foreach ($computers as $computerId) {
                $this->assertSame(1, $this->countWhere('glpi_items_tickets', [
                    'tickets_id' => $ticketsId, 'itemtype' => \Computer::class, 'items_id' => $computerId,
                ]));
            }
            $this->assertSame($ticketsId, ParkCveTicket::ticketForPair($id, $low), 'Pas de doublon.');
            $this->assertSame(
                1,
                $this->countWhere(ParkCveTicket::TABLE, ['plugin_grcmanager_canonicalproducts_id' => $id])
            );

            // La tâche planifiée suit ensuite ce ticket comme les autres : une machine de plus.
            $this->install($name, '5.0', 1);
            ParkVulnerability::processTickets();
            $this->assertSame(1, $this->followups($ticketsId));

            // Une CVE déjà signalée par le ticket par logiciel ouvert : ce ticket, pas un second.
            ParkVulnerabilitySync::replaceParkCves($id, '5.0', [$low, $other]);
            $softwareTicket = ParkVulnerability::ticketForProduct($id);
            $this->assertGreaterThan(0, $softwareTicket);
            $this->assertSame($softwareTicket, ParkCveTicket::ticketForPair($id, $other));
            $this->assertSame(0, $this->cveTicketOf($id, $other));
        });
    }

    /**
     * Étape 3, point 4 de la réponse du 6 décembre : un ticket demandé à la main (« manual ») ne
     * reçoit le suivi « plus aucune machine vulnérable » qu'une fois sa CVE vue par la tâche
     * planifiée ; un ticket de la tâche planifiée (« auto ») le reçoit comme avant.
     */
    public function testManualTicketIsResolvedOnlyAfterTheSyncSawItsCve(): void
    {
        $this->withSettings(ParkCveTicketRules::GROUPING_SOFTWARE, function (): void {
            $name = 'PhpUnitDemo CveOrigin ' . random_int(1000, 9999);
            $this->install($name, '6.0', 1);
            $id = (int) ParkVulnerability::confirm($name, self::ORIGIN_CPE);
            $cve = $this->cve(5.0);
            ParkVulnerabilitySync::replaceParkCves($id, '6.0', [$cve]);

            $ticketsId = ParkCveTicket::ticketForPair($id, $cve);
            $this->assertGreaterThan(0, $ticketsId);
            $state = ParkCveTicket::ticketsByPair()[ParkCveTicketRules::pairKey($id, $cve)];
            $this->assertSame(ParkCveTicketRules::ORIGIN_MANUAL, $state['origin']);
            $this->assertFalse($state['seen_by_sync']);

            // La CVE disparaît avant tout passage de la tâche planifiée : pas de suivi « résolue ».
            ParkVulnerabilitySync::replaceParkCves($id, '6.0', []);
            ParkVulnerability::processTickets();
            $this->assertSame(0, $this->followups($ticketsId));
            $state = ParkCveTicket::ticketsByPair()[ParkCveTicketRules::pairKey($id, $cve)];
            $this->assertFalse($state['resolved_notified']);

            // Elle revient et la tâche planifiée la voit : toujours aucun suivi (rien n'a changé).
            ParkVulnerabilitySync::replaceParkCves($id, '6.0', [$cve]);
            ParkVulnerability::processTickets();
            $this->assertSame(0, $this->followups($ticketsId));
            $this->assertTrue(ParkCveTicket::ticketsByPair()[ParkCveTicketRules::pairKey($id, $cve)]['seen_by_sync']);

            // Elle disparaît de nouveau : le suivi « résolue », une seule fois.
            ParkVulnerabilitySync::replaceParkCves($id, '6.0', []);
            ParkVulnerability::processTickets();
            $this->assertSame(1, $this->followups($ticketsId));
            ParkVulnerability::processTickets();
            $this->assertSame(1, $this->followups($ticketsId));
            $this->assertSame(
                ParkCveTicketRules::ORIGIN_MANUAL,
                ParkCveTicket::ticketsByPair()[ParkCveTicketRules::pairKey($id, $cve)]['origin'],
                'L\'origine ne change pas au suivi.'
            );
        });
    }

    /**
     * Étape 3 : « Vérifier une CVE » rend la fiche, les signaux, les produits du parc touchés et
     * leur ticket ; un identifiant inconnu n'a ni produit ni actif ; aucun appel réseau sans $fetch.
     */
    public function testCheckReportsTheFleetAndItsTicket(): void
    {
        global $DB;

        $this->withSettings(ParkCveTicketRules::GROUPING_SOFTWARE, function () use ($DB): void {
            $name = 'PhpUnitDemo CveChecker ' . random_int(1000, 9999);
            $this->install($name, '5.0', 3);
            $id = (int) ParkVulnerability::confirm($name, self::CHECK_CPE);
            $cve = $this->cve(9.1);
            $DB->update(
                'glpi_plugin_grcmanager_cveenrichments',
                ['description' => 'Fictitious flaw for the tests.'],
                ['cve_id' => $cve]
            );
            $DB->insert(ParkVulnerabilitySync::SIGNALS_TABLE, [
                'cve_id' => $cve, 'is_kev' => 1, 'epss' => 0.42, 'epss_percentile' => 0.9,
            ]);
            ParkVulnerabilitySync::replaceParkCves($id, '5.0', [$cve]);
            $unknown = 'CVE-2099-' . random_int(100000, 999999);

            $check = ParkCveCheck::run("$cve, nonsense $unknown");
            $this->assertSame(['NONSENSE'], $check['invalid']);
            $this->assertFalse($check['truncated']);
            $this->assertCount(2, $check['results']);
            [$found, $missing] = $check['results'];
            $this->assertSame($cve, $found['cve_id']);
            $this->assertTrue($found['known']);
            $this->assertSame(9.1, $found['cvss']);
            $this->assertSame('Fictitious flaw for the tests.', $found['description']);
            $this->assertTrue($found['is_kev']);
            $this->assertSame(0.42, $found['epss']);
            $this->assertCount(1, $found['products']);
            $this->assertSame($id, $found['products'][0]['canonical_id']);
            $this->assertSame(3, $found['products'][0]['machines']);
            $this->assertSame(['5.0'], $found['products'][0]['versions']);
            $this->assertSame(0, $found['products'][0]['tickets_id']);
            $this->assertSame([], $found['assets']);

            $this->assertSame($unknown, $missing['cve_id']);
            $this->assertFalse($missing['known']);
            $this->assertSame('missing', $missing['status'], 'Pas de lecture NVD sans $fetch.');
            $this->assertSame([], $missing['products']);
            $this->assertSame([], $missing['assets']);

            $ticketsId = ParkCveTicket::ticketForPair($id, $cve);
            $this->assertGreaterThan(0, $ticketsId);
            $again = ParkCveCheck::run($cve)['results'][0];
            $this->assertSame($ticketsId, $again['products'][0]['tickets_id']);

            $many = ParkCveCheck::run(implode(' ', array_map(
                static fn (int $n): string => sprintf('CVE-2099-%06d', $n),
                range(1, ParkCveTicketRules::MAX_CHECK + 2)
            )));
            $this->assertTrue($many['truncated']);
            $this->assertCount(ParkCveTicketRules::MAX_CHECK, $many['results']);
        });
    }
}
