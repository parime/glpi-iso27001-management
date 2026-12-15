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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\ParkCveExclusion;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveExclusionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;

/**
 * Issue #1621 : exclusion d'une CVE du parc (faux positif) avec justification. Données fictives,
 * sans appel réseau.
 */
final class ParkCveExclusionTest extends GrcmanagerIntegrationTestCase
{
    use ForcesEnglishLanguage;

    private string $name;

    private string $excluded;

    private string $kept;

    private \Computer $computer;

    protected function setUp(): void
    {
        parent::setUp();
        $suffix = (string) random_int(10000, 99999);
        $this->name = 'PhpUnitDemo ExcludedViewer ' . $suffix;
        $this->excluded = 'CVE-2099-5' . $suffix;
        $this->kept = 'CVE-2099-4' . $suffix;
    }

    private function product(): int
    {
        global $DB;

        $softwareId = (int) (new \Software())->add(['name' => $this->name, 'entities_id' => 0]);
        $versionId = (int) (new \SoftwareVersion())->add([
            'name'         => '3.1',
            'softwares_id' => $softwareId,
            'entities_id'  => 0,
        ]);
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
        $this->computer = new \Computer();
        $this->computer->getFromDB($computerId);
        $cpe = 'cpe:2.3:a:phpunitdemo:excluded_viewer_' . random_int(1000, 9999) . ':3.1:*:*:*:*:*:*:*';
        $id = (int) ParkVulnerability::confirm($this->name, $cpe);
        ParkVulnerabilitySync::replaceParkCves($id, '3.1', [$this->excluded, $this->kept]);
        foreach ([$this->excluded, $this->kept] as $cve) {
            $DB->insert('glpi_plugin_grcmanager_cveenrichments', [
                'cve_id' => $cve, 'cvss_score' => 9.8, 'severity' => 'CRITICAL', 'fetch_status' => 'ok',
            ]);
        }

        return $id;
    }

    /**
     * @return list<string>
     */
    private function listed(array $rows): array
    {
        $ids = array_values(array_filter(
            array_column($rows, 'cve_id'),
            fn (string $cve): bool => in_array($cve, [$this->excluded, $this->kept], true)
        ));
        sort($ids);

        return $ids;
    }

    public function testExclusionIsJustifiedTracedAndReversible(): void
    {
        global $DB;

        $id = $this->product();
        $both = [$this->kept, $this->excluded];
        sort($both);
        $this->assertSame($both, $this->listed(ParkVulnerability::getVulnerabilityRows(false, [])));

        // Sans justification : refusée.
        $refused = ParkCveExclusion::create([
            'canonical_id' => $id, 'cve_id' => $this->excluded, 'reason' => Rules::REASON_PLATFORM, 'comment' => ' ',
        ]);
        $this->assertSame(0, $refused['id']);
        $this->assertSame(['comment'], $refused['errors']);

        $created = ParkCveExclusion::create([
            'canonical_id' => $id,
            'cve_id'       => strtolower($this->excluded),
            'reason'       => Rules::REASON_PLATFORM,
            'comment'      => 'The CVE only concerns the Linux edition; the fleet runs Windows.',
            'review_date'  => '',
        ]);
        $this->assertGreaterThan(0, $created['id']);
        $this->assertSame([], $created['errors']);
        $this->assertSame(
            ['duplicate'],
            ParkCveExclusion::create([
                'canonical_id' => $id,
                'cve_id'       => $this->excluded,
                'reason'       => Rules::REASON_VERSION,
                'comment'      => 'Again',
            ])['errors']
        );

        // Plus comptée : liste, onglet de l'actif, classement.
        $this->assertSame([$this->kept], $this->listed(ParkVulnerability::getVulnerabilityRows(false, [])));
        $this->assertSame([$this->kept], $this->listed(ParkVulnerability::getForItem($this->computer)));
        $ranking = array_values(array_filter(
            ParkVulnerability::getMachineRanking(1000)['rows'],
            fn (array $row): bool => $row['items_id'] === $this->computer->getID()
        ));
        $this->assertCount(1, $ranking);

        // Consultable avec le filtre : motif, justification, auteur, état.
        $listing = array_values(array_filter(
            ParkCveExclusion::listing(),
            static fn (array $row): bool => $row['id'] === $created['id']
        ));
        $this->assertCount(1, $listing);
        $this->assertSame($this->excluded, $listing[0]['cve_id']);
        $this->assertSame(Rules::STATUS_ACTIVE, $listing[0]['status']);
        $this->assertNotSame('', $listing[0]['author']);
        $this->assertSame('The CVE only concerns the Linux edition; the fleet runs Windows.', $listing[0]['comment']);

        // Tracée dans le journal d'audit.
        $this->assertSame(1, countElementsInTable(AuditLog::getTable(), [
            'action'   => 'create',
            'itemtype' => ParkCveExclusion::class,
            'items_id' => $created['id'],
        ]));

        // Réversible : la CVE compte de nouveau, la ligne reste dans l'historique.
        $this->assertTrue(ParkCveExclusion::cancel($created['id']));
        $this->assertFalse(ParkCveExclusion::cancel($created['id']), 'Déjà annulée.');
        $this->assertSame($both, $this->listed(ParkVulnerability::getVulnerabilityRows(false, [])));
        $this->assertSame(1, countElementsInTable(AuditLog::getTable(), [
            'action'   => 'update',
            'itemtype' => ParkCveExclusion::class,
            'items_id' => $created['id'],
        ]));
        $row = $DB->request(['FROM' => ParkCveExclusion::TABLE, 'WHERE' => ['id' => $created['id']]])->current();
        $this->assertNotNull($row['date_cancel']);
    }

    public function testExclusionStopsActingOnItsReviewDate(): void
    {
        global $DB;

        $id = $this->product();
        $created = ParkCveExclusion::create([
            'canonical_id' => $id,
            'cve_id'       => $this->excluded,
            'reason'       => Rules::REASON_BACKPORT,
            'comment'      => 'Fixed by the vendor build installed on every machine.',
            'review_date'  => date('Y-m-d', strtotime('+30 days')),
        ]);
        $this->assertGreaterThan(0, $created['id']);
        $this->assertSame([$this->kept], $this->listed(ParkVulnerability::getVulnerabilityRows(false, [])));

        // Date de réexamen atteinte : l'exclusion n'agit plus, la CVE revient.
        $DB->update(ParkCveExclusion::TABLE, ['review_date' => date('Y-m-d')], ['id' => $created['id']]);
        $both = [$this->kept, $this->excluded];
        sort($both);
        $this->assertSame($both, $this->listed(ParkVulnerability::getVulnerabilityRows(false, [])));
        $status = array_values(array_filter(
            ParkCveExclusion::listing(),
            static fn (array $row): bool => $row['id'] === $created['id']
        ))[0]['status'];
        $this->assertSame(Rules::STATUS_TO_REVIEW, $status);
    }

    public function testExcludedCveGivesNoAutomaticTicket(): void
    {
        $saved = ParkVulnerability::getTicketThresholds();
        try {
            ParkVulnerability::saveTicketThresholds([
                'park_tickets_enabled'     => 1,
                'park_ticket_cvss'         => 9,
                'park_ticket_epss_percent' => 100,
            ]);
            $id = $this->product();
            foreach ([$this->excluded, $this->kept] as $cve) {
                ParkCveExclusion::create([
                    'canonical_id' => $id,
                    'cve_id'       => $cve,
                    'reason'       => Rules::REASON_ABSENT,
                    'comment'      => 'Plugin of the software not installed.',
                ]);
            }
            ParkVulnerability::processTickets();
            $this->assertSame(0, countElementsInTable(ParkVulnerabilitySync::TICKETS_TABLE, [
                'plugin_grcmanager_canonicalproducts_id' => $id,
            ]), 'Toutes les CVE du logiciel exclues : aucun ticket.');
        } finally {
            ParkVulnerability::saveTicketThresholds([
                'park_tickets_enabled'     => $saved['enabled'] ? 1 : 0,
                'park_ticket_kev'          => $saved['kev'] ? 1 : 0,
                'park_ticket_cvss'         => $saved['cvss'],
                'park_ticket_epss_percent' => $saved['epss'] * 100,
            ]);
        }
    }
}
