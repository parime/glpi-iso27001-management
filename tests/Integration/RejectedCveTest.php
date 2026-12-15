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

use GlpiPlugin\Grcmanager\Install\ParkCveSourcesTables;
use GlpiPlugin\Grcmanager\Install\RejectedCveTables;
use GlpiPlugin\Grcmanager\ParkVulnerability;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use GlpiPlugin\Grcmanager\Services\Cve\RejectedCvePurge;

/**
 * Issue #1619 : CVE rejetées par NVD. Réponses fictives bâties sur la documentation de l'API CVE 2.0
 * (https://nvd.nist.gov/developers/vulnerabilities), sans appel réseau.
 */
final class RejectedCveTest extends GrcmanagerIntegrationTestCase
{
    private const CPE = 'cpe:2.3:a:phpunitdemo:rejectviewer:7.4:*:*:*:*:*:*:*';

    private const ENRICHMENTS = 'glpi_plugin_grcmanager_cveenrichments';

    private string $name;

    private string $live;

    private string $rejected;

    protected function setUp(): void
    {
        parent::setUp();
        $suffix = (string) random_int(10000, 99999);
        $this->name = 'PhpUnitDemo RejectViewer ' . $suffix;
        $this->live = 'CVE-2099-7' . $suffix;
        $this->rejected = 'CVE-2099-8' . $suffix;
    }

    private function installOn(int $machines): int
    {
        $software = new \Software();
        $softwareId = (int) $software->add(['name' => $this->name, 'entities_id' => 0]);
        $versionId = (int) (new \SoftwareVersion())->add([
            'name'         => '7.4.12',
            'softwares_id' => $softwareId,
            'entities_id'  => 0,
        ]);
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
        }

        return (int) ParkVulnerability::confirm($this->name, self::CPE);
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(string $cveId, string $status, string $description): array
    {
        return [
            'id'           => $cveId,
            'vulnStatus'   => $status,
            'published'    => '2099-01-01T10:00:00.000',
            'descriptions' => [['lang' => 'en', 'value' => $description]],
            'metrics'      => [],
            'references'   => [],
        ];
    }

    private function parkCves(int $canonicalId): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'FROM'  => ParkCveSourcesTables::PARK_CVES,
                'WHERE' => ['plugin_grcmanager_canonicalproducts_id' => $canonicalId],
            ]) as $row
        ) {
            $ids[] = (string) $row['cve_id'];
        }
        sort($ids);

        return $ids;
    }

    public function testRejectedEntriesOfTheResponseAreIgnored(): void
    {
        $id = $this->installOn(1);
        $this->assertTrue(ParkVulnerabilitySync::storeVersionResponse($id, '7.4.12', [
            'resultsPerPage'  => 2,
            'startIndex'      => 0,
            'totalResults'    => 2,
            'format'          => 'NVD_CVE',
            'version'         => '2.0',
            'vulnerabilities' => [
                ['cve' => $this->entry($this->live, 'Analyzed', 'Buffer overflow in a demo viewer.')],
                ['cve' => $this->entry(
                    $this->rejected,
                    'Rejected',
                    '** REJECT ** DO NOT USE THIS CANDIDATE NUMBER.'
                )],
            ],
        ]));

        $this->assertSame([$this->live], $this->parkCves($id));
        $this->assertSame(0, countElementsInTable(self::ENRICHMENTS, ['cve_id' => $this->rejected]));
        $this->assertSame(1, countElementsInTable(self::ENRICHMENTS, ['cve_id' => $this->live]));
        $this->assertSame(1, countElementsInTable(ParkVulnerabilitySync::CHECKS_TABLE, [
            'plugin_grcmanager_canonicalproducts_id' => $id,
            'version'                                => '7.4.12',
            'cve_count'                              => 1,
        ]));
        $this->assertSame(
            [$this->live],
            array_values(array_filter(
                array_column(ParkVulnerability::getVulnerabilityRows(false, []), 'cve_id'),
                fn (string $cve): bool => in_array($cve, [$this->live, $this->rejected], true)
            ))
        );
    }

    public function testStoredRejectedCvesArePurgedWithTheirLinksAndTicketsAreKept(): void
    {
        global $DB;

        $id = $this->installOn(2);
        // État d'avant le correctif : la CVE rejetée est en cache et dans le parc, avec ses signaux.
        ParkVulnerabilitySync::replaceParkCves($id, '7.4.12', [$this->live, $this->rejected]);
        $DB->insert(self::ENRICHMENTS, [
            'cve_id' => $this->live, 'cvss_score' => 7.5, 'fetch_status' => 'ok',
            'description' => 'Buffer overflow in a demo viewer.',
        ]);
        $DB->insert(self::ENRICHMENTS, [
            'cve_id' => $this->rejected, 'cvss_score' => null, 'fetch_status' => 'ok',
            'description' => 'Rejected reason: this candidate is a duplicate.',
        ]);
        ParkVulnerabilitySync::storeEpss([$this->rejected => ['epss' => 0.5, 'percentile' => 0.9]], date('Y-m-d'));
        $DB->insert(ParkCveSourcesTables::DISMISSALS, [
            'plugin_grcmanager_canonicalproducts_id' => $id,
            'version'                                => '7.4.13',
            'cve_id'                                 => $this->rejected,
            'origin'                                 => 'nvd',
            'reasons'                                => '[]',
        ]);
        // Ticket GLPI ouvert pour le logiciel : il ne doit pas être supprimé.
        $ticketsId = (int) (new \Ticket())->add([
            'name'        => 'Vulnerabilities ' . $this->name,
            'content'     => $this->rejected,
            'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $ticketsId);
        $DB->insert(ParkVulnerabilitySync::TICKETS_TABLE, [
            'plugin_grcmanager_canonicalproducts_id' => $id,
            'tickets_id'                             => $ticketsId,
            'machines'                               => 2,
        ]);
        // Incident de sécurité qui cite la CVE rejetée : son rattachement est gardé.
        $DB->insert(ParkVulnerabilitySync::INCIDENT_CVES_TABLE, [
            'plugin_grcmanager_securityincidents_id' => 999999,
            'cve_id'                                 => $this->rejected,
        ]);

        $this->assertContains($this->rejected, RejectedCvePurge::storedRejectedIds());
        $this->assertNotContains($this->live, RejectedCvePurge::storedRejectedIds());

        RejectedCveTables::migrate(new \Migration('1.0.0'));

        $this->assertSame([$this->live], $this->parkCves($id));
        $this->assertSame(0, countElementsInTable(ParkCveSourcesTables::DISMISSALS, ['cve_id' => $this->rejected]));
        $this->assertSame(0, countElementsInTable(ParkVulnerabilitySync::SIGNALS_TABLE, ['cve_id' => $this->rejected]));
        $this->assertSame(1, countElementsInTable(self::ENRICHMENTS, [
            'cve_id'       => $this->rejected,
            'fetch_status' => 'not_found',
        ]), 'Cache remplacé par « not_found » pour l\'incident qui la cite.');
        $this->assertSame(1, countElementsInTable(ParkVulnerabilitySync::INCIDENT_CVES_TABLE, [
            'cve_id' => $this->rejected,
        ]));
        $this->assertSame(1, countElementsInTable('glpi_tickets', ['id' => $ticketsId, 'is_deleted' => 0]));
        $this->assertSame(1, countElementsInTable(ParkVulnerabilitySync::TICKETS_TABLE, ['tickets_id' => $ticketsId]));

        // Rejouable : rien de plus à purger, rien ne change.
        $this->assertSame(0, RejectedCvePurge::purgeStored());
        $this->assertSame([$this->live], $this->parkCves($id));
    }
}
