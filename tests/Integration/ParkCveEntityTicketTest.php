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

use GlpiPlugin\Grcmanager\EndpointVulnerability;
use GlpiPlugin\Grcmanager\ParkCveEntityTicket;
use GlpiPlugin\Grcmanager\ParkCveExclusion;
use GlpiPlugin\Grcmanager\ParkCveTicket;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveEntityTicketRules as Rules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveExclusionRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveTicketRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use GlpiPlugin\Grcmanager\Services\Waiver\WaiverRules;
use GlpiPlugin\Grcmanager\Waiver;

/**
 * Issue #1963 : un ticket par CVE et par entité. Données fictives, sans appel réseau ; aucun libellé
 * traduit n'est comparé.
 */
final class ParkCveEntityTicketTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $a = 0;

    private int $b = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $this->a = $this->createTestEntity(0, 'Entite demo A ' . random_int(1000, 9999));
        $this->b = $this->createTestEntity(0, 'Entite demo B ' . random_int(1000, 9999));
        // Seuil CVSS 10 ; les réglages sont rétablis par l'annulation de la transaction.
        ParkVulnerability::saveTicketThresholds([
            'park_tickets_enabled'     => 1,
            'park_ticket_cvss'         => 10,
            'park_ticket_epss_percent' => 100,
        ]);
        $this->group(ParkCveTicketRules::GROUPING_CVE_ENTITY);
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    private function group(string $grouping): void
    {
        ParkCveTicket::saveGrouping(['park_ticket_grouping' => $grouping]);
    }

    /** Produit surveillé fictif : nom du logiciel, identifiant au catalogue. */
    private function product(): array
    {
        $name = 'PhpUnitDemo EntityTool ' . random_int(100000, 999999);
        $cpe = 'cpe:2.3:a:phpunitdemo:entity_tool_' . random_int(100000, 999999) . ':1.0:*:*:*:*:*:*:*';

        return [$name, (int) ParkVulnerability::confirm($name, $cpe)];
    }

    /** @param int|null $linkEntity Entité portée par l'installation, si elle diffère de celle de l'ordinateur. */
    private function install(string $name, int $entityId, ?int $linkEntity = null): int
    {
        $software = new \Software();
        $softwareId = $software->getFromDBByCrit(['name' => $name])
            ? (int) $software->getID()
            : (int) $software->add(['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
        $version = new \SoftwareVersion();
        $versionId = $version->getFromDBByCrit(['softwares_id' => $softwareId, 'name' => '1.0'])
            ? (int) $version->getID()
            : (int) $version->add(['name' => '1.0', 'softwares_id' => $softwareId, 'entities_id' => 0]);
        $computerId = (int) (new \Computer())->add([
            'name'        => 'PC demo ' . random_int(1, 999999),
            'entities_id' => $entityId,
        ]);
        (new \Item_SoftwareVersion())->add([
            'items_id'            => $computerId,
            'itemtype'            => \Computer::class,
            'softwareversions_id' => $versionId,
            'entities_id'         => $linkEntity ?? $entityId,
        ]);

        return $computerId;
    }

    private function cve(float $cvss = 10.0): string
    {
        global $DB;

        $cve = 'CVE-2099-' . random_int(1000000, 9999999);
        $DB->insert('glpi_plugin_grcmanager_cveenrichments', [
            'cve_id' => $cve, 'cvss_score' => $cvss, 'severity' => 'X', 'fetch_status' => 'ok',
        ]);

        return $cve;
    }

    private function ticketOf(string $cveId, int $entityId): int
    {
        return ParkCveEntityTicket::openTickets()[Rules::key($cveId, $entityId)] ?? 0;
    }

    /** @return list<int> Ordinateurs liés, triés. */
    private function linked(int $ticketsId): array
    {
        global $DB;

        $ids = [];
        foreach ($DB->request(['FROM' => 'glpi_items_tickets', 'WHERE' => ['tickets_id' => $ticketsId]]) as $row) {
            $ids[] = (int) $row['items_id'];
        }
        sort($ids);

        return $ids;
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

    private function ticketsNamed(string $cveId): int
    {
        return $this->countWhere('glpi_tickets', ['name' => ['LIKE', $cveId . '%']]);
    }

    /** Résout le ticket à la date donnée, sans passer par les règles de GLPI. */
    private function solve(int $ticketsId, string $date, int $status = \CommonITILObject::SOLVED): void
    {
        global $DB;

        $DB->update('glpi_tickets', ['status' => $status, 'solvedate' => $date], ['id' => $ticketsId]);
    }

    public function testDefaultGroupingCreatesNoTicketPerEntity(): void
    {
        $this->group('');
        $this->assertSame(ParkCveTicketRules::GROUPING_SOFTWARE, ParkCveTicket::getGrouping());
        [$name, $id] = $this->product();
        $this->install($name, $this->a);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        ParkVulnerability::processTickets();
        $this->assertSame(0, $this->countWhere(ParkCveEntityTicket::TABLE, ['cve_id' => $cve]));
        $this->assertCount(1, array_intersect_key(ParkVulnerability::openSoftwareTickets(), [$id => true]));
    }

    /**
     * Deux logiciels touchés, deux entités : un ticket par entité, avec ses seuls ordinateurs. Passage
     * suivant sans changement : rien. Nouvel ordinateur : ajouté au ticket ouvert de son entité.
     */
    public function testOneTicketPerCveAndEntityIsCompletedLater(): void
    {
        [$first, $firstId] = $this->product();
        [$second, $secondId] = $this->product();
        $a1 = $this->install($first, $this->a);
        $a2 = $this->install($second, $this->a);
        $b1 = $this->install($first, $this->b);
        $cve = $this->cve();
        $low = $this->cve(5.0);
        ParkVulnerabilitySync::replaceParkCves($firstId, '1.0', [$cve, $low]);
        ParkVulnerabilitySync::replaceParkCves($secondId, '1.0', [$cve]);

        ParkVulnerability::processTickets();
        $inA = $this->ticketOf($cve, $this->a);
        $inB = $this->ticketOf($cve, $this->b);
        $this->assertGreaterThan(0, $inA);
        $this->assertGreaterThan(0, $inB);
        $this->assertNotSame($inA, $inB);
        $this->assertSame([$a1, $a2], $this->linked($inA), 'Deux logiciels, un seul ticket.');
        $this->assertSame([$b1], $this->linked($inB));
        $ticket = new \Ticket();
        $this->assertTrue($ticket->getFromDB($inA));
        $this->assertSame($this->a, (int) $ticket->fields['entities_id']);
        $this->assertTrue($ticket->getFromDB($inB));
        $this->assertSame($this->b, (int) $ticket->fields['entities_id']);
        $this->assertSame(0, $this->ticketsNamed($low), 'Sous les seuils.');
        $this->assertArrayNotHasKey($firstId, ParkVulnerability::openSoftwareTickets());

        ParkVulnerability::processTickets();
        $this->assertSame(2, $this->ticketsNamed($cve));
        $this->assertSame(0, $this->followups($inA));

        $a3 = $this->install($first, $this->a);
        ParkVulnerability::processTickets();
        $this->assertSame(2, $this->ticketsNamed($cve), 'Aucun doublon.');
        $this->assertSame([$a1, $a2, $a3], $this->linked($inA));
        $this->assertSame(1, $this->followups($inA));
        $this->assertSame(0, $this->followups($inB));
    }

    /** L'entité est celle de la fiche de l'ordinateur, pas celle, en retard, de l'installation. */
    public function testTheEntityIsTheOneOfTheMachine(): void
    {
        [$name, $id] = $this->product();
        $moved = $this->install($name, $this->b, $this->a);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        ParkVulnerability::processTickets();
        $this->assertSame(0, $this->ticketOf($cve, $this->a));
        $this->assertSame([$moved], $this->linked($this->ticketOf($cve, $this->b)));
    }

    /** Actif corrigé : aucun suivi ; plus aucun actif : un seul suivi, et le ticket reste ouvert. */
    public function testFixedMachinesNeverCloseTheTicket(): void
    {
        global $DB;

        [$name, $id] = $this->product();
        $fixed = $this->install($name, $this->a);
        $last = $this->install($name, $this->a);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        ParkVulnerability::processTickets();
        $ticketsId = $this->ticketOf($cve, $this->a);

        $DB->delete('glpi_items_softwareversions', ['itemtype' => \Computer::class, 'items_id' => $fixed]);
        ParkVulnerability::processTickets();
        $this->assertSame(0, $this->followups($ticketsId));
        $this->assertSame([$fixed, $last], $this->linked($ticketsId), 'Le lien est conservé.');

        $DB->delete('glpi_items_softwareversions', ['itemtype' => \Computer::class, 'items_id' => $last]);
        ParkVulnerability::processTickets();
        ParkVulnerability::processTickets();
        $this->assertSame(1, $this->followups($ticketsId));
        $this->assertSame($ticketsId, $this->ticketOf($cve, $this->a), 'Toujours ouvert.');
    }

    /**
     * Ticket résolu ou clos : jamais complété ; nouveau ticket seulement après le délai s'il reste des
     * actifs vulnérables, ou tout de suite à la main.
     */
    public function testASolvedTicketIsReplacedAfterTheDelay(): void
    {
        [$name, $id] = $this->product();
        $computer = $this->install($name, $this->a);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        ParkVulnerability::processTickets();
        $first = $this->ticketOf($cve, $this->a);

        $this->solve($first, date('Y-m-d H:i:s', strtotime('-1 day')));
        $added = $this->install($name, $this->a);
        ParkVulnerability::processTickets();
        $this->assertSame(1, $this->ticketsNamed($cve), 'Délai non écoulé.');
        $this->assertSame([$computer], $this->linked($first));

        $days = Rules::REOPEN_DELAY_DAYS + 1;
        $this->solve($first, date('Y-m-d H:i:s', strtotime("-$days days")), \CommonITILObject::CLOSED);
        ParkVulnerability::processTickets();
        $second = $this->ticketOf($cve, $this->a);
        $this->assertNotSame($first, $second);
        $this->assertSame([$computer, $added], $this->linked($second));
        $this->assertSame([$computer], $this->linked($first), 'Ticket clos inchangé.');
        $ticket = new \Ticket();
        $this->assertTrue($ticket->getFromDB($second));
        $this->assertStringContainsString('#' . $first, (string) $ticket->fields['content']);

        // À la main : sans attendre le délai.
        $this->solve($second, date('Y-m-d H:i:s'));
        $result = ParkCveEntityTicket::ticketsForCve($cve);
        $this->assertCount(1, $result['created']);
        $this->assertSame($result['created'][0], $this->ticketOf($cve, $this->a));
    }

    /** Plafond : les plus graves d'abord, le reste est compté puis repris au passage suivant. */
    public function testTheCapPostponesTheRest(): void
    {
        [$name, $id] = $this->product();
        $this->install($name, $this->a);
        $this->install($name, $this->b);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        $rows = array_values(array_filter(
            ParkVulnerability::getVulnerabilityRows(false, []),
            static fn (array $row): bool => $row['cve_id'] === $cve
        ));
        $thresholds = ParkVulnerability::getTicketThresholds();

        $first = ParkCveEntityTicket::processTickets($rows, $thresholds, 1);
        $this->assertSame(['created' => 1, 'followups' => 0, 'pending' => 1], $first);
        $this->assertSame(1, ParkCveEntityTicket::pendingCount());
        $second = ParkCveEntityTicket::processTickets($rows, $thresholds, 1);
        $this->assertSame(['created' => 1, 'followups' => 0, 'pending' => 0], $second);
        $this->assertSame(0, ParkCveEntityTicket::pendingCount());
        $this->assertSame(2, $this->ticketsNamed($cve));
    }

    /** Exclusion de l'entité A : pas de ticket dans A, un dans B ; exclue ensuite dans B : un suivi. */
    public function testExclusionsAreRespectedPerEntity(): void
    {
        [$name, $id] = $this->product();
        $this->install($name, $this->a);
        $this->install($name, $this->b);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        $this->exclude($id, $cve, $this->a);
        ParkVulnerability::processTickets();
        $this->assertSame(0, $this->ticketOf($cve, $this->a));
        $inB = $this->ticketOf($cve, $this->b);
        $this->assertGreaterThan(0, $inB);
        $result = ParkCveEntityTicket::ticketsForCve($cve);
        $this->assertSame([], $result['created'], 'Ni à la main.');
        $this->assertSame([$inB], $result['open']);

        $this->exclude($id, $cve, $this->b);
        ParkVulnerability::processTickets();
        ParkVulnerability::processTickets();
        $this->assertSame(1, $this->followups($inB));
        $this->assertSame($inB, $this->ticketOf($cve, $this->b), 'Toujours ouvert.');
    }

    private function exclude(int $canonicalId, string $cveId, int $entityId): void
    {
        global $DB;

        $DB->insert(ParkCveExclusion::TABLE, [
            'plugin_grcmanager_canonicalproducts_id' => $canonicalId,
            'entities_id'   => $entityId,
            'is_recursive'  => 0,
            'cve_id'        => $cveId,
            'reason'        => ParkCveExclusionRules::REASON_VERSION,
            'comment'       => 'Exclusion fictive',
            'users_id'      => 2,
            'date_creation' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Dérogation validée en cours : pas de ticket automatique dans son entité, possible à la main. */
    public function testAnApprovedWaiverPreventsTheAutomaticTicket(): void
    {
        global $DB;

        [$name, $id] = $this->product();
        $this->install($name, $this->a);
        $this->install($name, $this->b);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        $waiverId = (int) (new Waiver())->add([
            'name'        => 'Dérogation fictive',
            'entities_id' => $this->a,
            'date_end'    => date('Y-m-d', strtotime('+30 days')),
            'cve_ids'     => $cve,
        ]);
        $this->assertGreaterThan(0, $waiverId);
        $DB->update(
            Waiver::getTable(),
            ['status' => WaiverRules::STATUS_APPROVED, 'is_recursive' => 0],
            ['id' => $waiverId]
        );
        ParkVulnerability::processTickets();
        $this->assertSame(0, $this->ticketOf($cve, $this->a));
        $this->assertGreaterThan(0, $this->ticketOf($cve, $this->b));

        $this->assertCount(1, ParkCveEntityTicket::ticketsForCve($cve)['created']);
        $this->assertGreaterThan(0, $this->ticketOf($cve, $this->a));
    }

    /** Une personne limitée à A ne crée, ne complète et ne voit que le ticket de A, même sous les seuils. */
    public function testOnDemandTicketsStayInTheEntitiesOfTheUser(): void
    {
        [$name, $id] = $this->product();
        $computer = $this->install($name, $this->a);
        $this->install($name, $this->b);
        $cve = $this->cve(5.0);
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        $this->assertSame(
            ['created' => [], 'open' => [], 'hidden' => 0, 'pending' => 0],
            ParkCveEntityTicket::ticketsForCve('CVE-99-1')
        );

        $all = $_SESSION['glpiactiveentities'];
        $_SESSION['glpiactiveentities'] = [$this->a];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->a]);
        $result = ParkCveEntityTicket::ticketsForCve(strtolower($cve));
        $this->assertCount(1, $result['created']);
        $this->assertSame([$computer], $this->linked($result['created'][0]));
        $this->assertSame(0, $this->ticketOf($cve, $this->b));
        $again = ParkCveEntityTicket::ticketsForCve($cve);
        $this->assertSame([], $again['created']);
        $this->assertSame($result['created'], $again['open']);

        $_SESSION['glpiactiveentities'] = $all;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($all);
        $inB = ParkCveEntityTicket::ticketsForCve($cve)['created'];
        $this->assertCount(1, $inB);
        $this->assertCount(2, ParkCveEntityTicket::withTickets([['cve_id' => $cve]])[0]['entity_tickets']);
        $_SESSION['glpiactiveentities'] = [$this->a];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->a]);
        $this->assertSame(
            $result['created'],
            array_column(ParkCveEntityTicket::withTickets([['cve_id' => $cve]])[0]['entity_tickets'], 'id')
        );
    }

    /** Changement de regroupement : un ticket ouvert couvre déjà la CVE, dans un sens comme dans l'autre. */
    public function testSwitchingGroupingNeverDuplicates(): void
    {
        $this->group(ParkCveTicketRules::GROUPING_SOFTWARE);
        [$name, $id] = $this->product();
        $this->install($name, $this->a);
        $this->install($name, $this->a);
        $this->install($name, $this->b);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        ParkVulnerability::processTickets();
        $software = ParkVulnerability::openSoftwareTickets()[$id]['tickets_id'];

        $this->group(ParkCveTicketRules::GROUPING_CVE_ENTITY);
        ParkVulnerability::processTickets();
        $this->assertSame(0, $this->ticketOf($cve, $this->a), 'Déjà suivie par le ticket du logiciel, dans A.');
        $this->assertGreaterThan(0, $this->ticketOf($cve, $this->b), 'Le ticket du logiciel ne couvre pas B.');

        $this->solve($software, date('Y-m-d H:i:s'));
        $this->group(ParkCveTicketRules::GROUPING_SOFTWARE);
        ParkVulnerability::processTickets();
        $this->assertArrayNotHasKey($id, ParkVulnerability::openSoftwareTickets());
        $this->group(ParkCveTicketRules::GROUPING_CVE);
        ParkVulnerability::processTickets();
        $this->assertArrayNotHasKey(ParkCveTicketRules::pairKey($id, $cve), ParkCveTicket::openTicketIds());
    }

    /**
     * Ligne déjà réservée par une exécution interrompue ou simultanée : elle est reprise, et la clé
     * unique refuse une seconde ligne pour le même couple.
     */
    public function testAReservedPairIsReusedAndUnique(): void
    {
        global $DB;

        [$name, $id] = $this->product();
        $this->install($name, $this->a);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        $pair = ['cve_id' => $cve, 'entities_id' => $this->a];
        $DB->insert(ParkCveEntityTicket::TABLE, $pair);
        ParkVulnerability::processTickets();
        $this->assertSame(1, $this->ticketsNamed($cve));
        $this->assertSame(1, $this->countWhere(ParkCveEntityTicket::TABLE, $pair));
        $this->expectException(\Throwable::class);
        $DB->insert(ParkCveEntityTicket::TABLE, $pair);
    }

    /**
     * Même couple signalé par la veille et par un outil de sécurité : un seul ticket, dans les deux
     * ordres, et pas de suivi « plus aucune machine » tant que l'outil signale la CVE.
     */
    public function testTheSecurityToolsShareTheTicket(): void
    {
        global $DB;

        [$name, $id] = $this->product();
        $watched = $this->install($name, $this->a);
        $detected = (int) (new \Computer())->add([
            'name' => 'PC demo ' . random_int(1, 999999), 'entities_id' => $this->a,
        ]);
        $cve = $this->cve();
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        ParkVulnerability::processTickets();
        $ticketsId = $this->ticketOf($cve, $this->a);
        $DB->insert(EndpointVulnerability::TABLE, [
            'entities_id'     => $this->a,
            'computers_id'    => $detected,
            'cve_id'          => $cve,
            'sources'         => 'sentinelone',
            'score'           => 10,
            'date_first_seen' => date('Y-m-d'),
            'date_start'      => date('Y-m-d'),
            'date_last_seen'  => date('Y-m-d'),
        ]);
        EndpointVulnerability::processTickets(10);
        $this->assertSame(1, $this->ticketsNamed($cve));
        $this->assertSame([$watched, $detected], $this->linked($ticketsId));

        $followups = $this->followups($ticketsId);
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', []);
        ParkVulnerability::processTickets();
        $this->assertSame($followups, $this->followups($ticketsId));

        // Dans l'autre ordre : le ticket de l'outil est repris par la veille.
        $DB->delete(ParkCveEntityTicket::TABLE, ['cve_id' => $cve]);
        ParkVulnerabilitySync::replaceParkCves($id, '1.0', [$cve]);
        ParkVulnerability::processTickets();
        $this->assertSame($ticketsId, $this->ticketOf($cve, $this->a));
        $this->assertSame(1, $this->ticketsNamed($cve));
    }
}
