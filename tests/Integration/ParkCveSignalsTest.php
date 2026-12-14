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

use GlpiPlugin\Grcmanager\Install\ParkCveSourcesTables as Tables;
use GlpiPlugin\Grcmanager\Services\Cve\CveRecordRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkCveSources;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilityRules;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;

/**
 * Issue #1513 (couverture) : signaux qui priorisent les vulnérabilités du parc (catalogue CISA KEV)
 * et sources complémentaires de CVE (correctifs des distributions, enregistrements CVE du CNA),
 * sans aucun appel réseau : réponses fictives au format documenté posées comme les écrirait la
 * synchronisation, et passages qui ne doivent rien appeler (réglages désactivés, lectures récentes,
 * identifiants invalides). Catalogue KEV : https://www.cisa.gov/known-exploited-vulnerabilities-catalog
 * (champs dateAdded, dueDate, knownRansomwareCampaignUse lus par ParkVulnerabilityRules::parseKev()).
 */
final class ParkCveSignalsTest extends GrcmanagerIntegrationTestCase
{
    private function signal(string $cveId): ?array
    {
        global $DB;

        $row = $DB->request([
            'FROM'  => ParkVulnerabilitySync::SIGNALS_TABLE,
            'WHERE' => ['cve_id' => $cveId],
        ])->current();

        return is_array($row) ? $row : null;
    }

    public function testTheKevFlagFollowsTheCatalogue(): void
    {
        $kev = ParkVulnerabilityRules::parseKev([
            'vulnerabilities' => [
                ['cveID' => 'CVE-2099-15131', 'dateAdded' => '2099-01-10', 'dueDate' => '2099-01-31',
                    'knownRansomwareCampaignUse' => 'Known'],
                ['cveID' => 'CVE-2099-15132', 'dateAdded' => '2099-01-11', 'dueDate' => '2099-02-01',
                    'knownRansomwareCampaignUse' => 'Unknown'],
            ],
        ]);
        ParkVulnerabilitySync::storeKev($kev);

        $first = $this->signal('CVE-2099-15131');
        $this->assertSame(1, (int) $first['is_kev']);
        $this->assertSame('2099-01-31', (string) $first['kev_due_date']);
        $this->assertSame(1, (int) $first['kev_ransomware']);
        $this->assertSame(0, (int) $this->signal('CVE-2099-15132')['kev_ransomware']);

        // Le catalogue retire une CVE et change l'échéance de l'autre : aucune ligne en double.
        ParkVulnerabilitySync::storeKev(ParkVulnerabilityRules::parseKev(['vulnerabilities' => [
            ['cveID' => 'CVE-2099-15132', 'dateAdded' => '2099-01-11', 'dueDate' => '2099-03-01',
                'knownRansomwareCampaignUse' => 'Known'],
        ]]));
        $this->assertSame(0, (int) $this->signal('CVE-2099-15131')['is_kev'], 'retirée du catalogue');
        $second = $this->signal('CVE-2099-15132');
        $this->assertSame('2099-03-01', (string) $second['kev_due_date']);
        $this->assertSame(1, (int) $second['kev_ransomware']);
        $this->assertSame(
            1,
            countElementsInTable(ParkVulnerabilitySync::SIGNALS_TABLE, ['cve_id' => 'CVE-2099-15132'])
        );
    }

    public function testTheKevCatalogueIsNotReadAgainBeforeItsDelay(): void
    {
        \Config::setConfigurationValues('plugin:grcmanager', ['park_kev_fetched_at' => date('Y-m-d H:i:s')]);

        $this->assertFalse(ParkVulnerabilitySync::refreshKev(), 'lu il y a moins de 20 heures : aucun appel');
        $this->assertSame(date('Y-m-d'), substr(ParkVulnerabilitySync::lastKevRefresh(), 0, 10));
    }

    public function testSearchKeywordsDropVersionsAndArchitecture(): void
    {
        $this->assertSame(
            'Mozilla Firefox ESR',
            ParkVulnerabilitySync::searchKeywords('Mozilla Firefox ESR 115.6.0 (x64 fr)')
        );
        $this->assertSame('7-Zip', ParkVulnerabilitySync::searchKeywords('7-Zip 24.08 (x64)'));
        $this->assertSame([], ParkVulnerabilitySync::suggestCpes('  24.08  '), 'rien à chercher : aucun appel');
    }

    public function testASearchResultReplacesThePreviousOneWithoutDuplicates(): void
    {
        global $DB;

        $DB->delete(Tables::CVE_RECORDS, ['product_key' => 'putty']);
        $cve = static fn (string $id): array => ['id' => $id, 'vulnStatus' => 'Awaiting Analysis', 'descriptions' => [
            ['lang' => 'en', 'value' => 'PHPU-1513 fictitious vulnerability.'],
        ]];
        ParkCveSources::storeSearchResult('putty', ['CVE-2099-15133' => $cve('CVE-2099-15133'),
            'CVE-2099-15134' => $cve('CVE-2099-15134')]);
        ParkCveSources::storeCveRecord('CVE-2099-15133', 'putty', 'ok', '[]');

        // NVD décrit désormais CVE-2099-15134 (plages de versions) : elle quitte la liste ; la CVE
        // déjà lue garde son enregistrement.
        ParkCveSources::storeSearchResult('putty', [
            'CVE-2099-15133' => $cve('CVE-2099-15133'),
            'CVE-2099-15135' => $cve('CVE-2099-15135'),
        ]);
        $rows = [];
        $request = ['FROM' => Tables::CVE_RECORDS, 'WHERE' => ['product_key' => 'putty'], 'ORDER' => 'cve_id'];
        foreach ($DB->request($request) as $row) {
            $rows[(string) $row['cve_id']] = (string) $row['status'];
        }
        $this->assertSame(['CVE-2099-15133' => 'ok', 'CVE-2099-15135' => ''], $rows);
        $this->assertFalse(ParkCveSources::searchProduct('phpu-1513-unknown'));
    }

    public function testNothingIsReadWhenNothingIsDueOrIdentifiersAreInvalid(): void
    {
        global $DB;

        // Toutes les recherches sont récentes et aucun enregistrement n'est à lire.
        $DB->delete(Tables::CVE_RECORDS, ['id' => ['>', 0]]);
        $now = date('Y-m-d H:i:s');
        $values = [];
        foreach (array_keys(CveRecordRules::PRODUCTS) as $key) {
            $values['park_cna_search_' . $key] = $now;
        }
        \Config::setConfigurationValues('plugin:grcmanager', $values);
        $this->assertSame(0, ParkCveSources::refreshCveRecords(5));
        $this->assertSame(0, ParkCveSources::refreshDistroFixes(0));

        // Sources désactivées : seul le rapprochement local a lieu.
        ParkCveSources::saveSettings(['distro' => false, 'cna' => false]);
        $this->assertSame(['distro' => false, 'cna' => false], ParkCveSources::settings());
        $this->assertSame(0, ParkCveSources::run(10, false));

        // Identifiant ou distribution invalide : refus sans appel, état « erreur » gardé.
        $this->assertSame('error', ParkCveSources::fetchDistroRecord('CVE-2099-15136', 'phpu-1513-distro'));
        $this->assertSame('error', ParkCveSources::fetchDistroRecord('not-a-cve', 'debian'));
        $DB->insert(Tables::CVE_RECORDS, ['cve_id' => 'PHPU-1513', 'product_key' => '7zip', 'status' => '']);
        $this->assertSame('error', ParkCveSources::fetchCveRecord('PHPU-1513', '7zip'));
        $this->assertSame('error', (string) $DB->request([
            'FROM' => Tables::CVE_RECORDS, 'WHERE' => ['cve_id' => 'PHPU-1513'],
        ])->current()['status']);

        $status = ParkCveSources::status();
        $this->assertFalse($status['distro']);
        $this->assertSame(0, $status['cna_records']);
        $this->assertSame(array_column(CveRecordRules::PRODUCTS, 'label'), $status['products']);
    }

    public function testDistroFixesOfACveAreReplacedNotAccumulated(): void
    {
        global $DB;

        $entry = static fn (string $package, string $fixed): array => [
            'ecosystem' => 'Debian:12', 'package' => $package, 'fixed' => $fixed,
            'events' => [[['introduced' => '0'], ['fixed' => $fixed]]], 'versions' => [], 'binaries' => [],
        ];
        ParkCveSources::storeDistroEntries('CVE-2099-15137', 'debian', [
            $entry('phpu1513lib', '1.0-2'),
            $entry('phpu1513lib', '1.0-3'),
            $entry(str_repeat('x', 101), '1.0'),
        ]);
        $fixes = static fn (): array => array_column(iterator_to_array($DB->request([
            'FROM' => Tables::DISTRO_FIXES, 'WHERE' => ['cve_id' => 'CVE-2099-15137'],
        ]), false), 'fixed_version', 'package');
        $this->assertSame(['phpu1513lib' => '1.0-2'], $fixes(), 'premier correctif gardé, nom trop long ignoré');

        ParkCveSources::storeDistroEntries('CVE-2099-15137', 'debian', [$entry('phpu1513lib', '1.0-4')]);
        $this->assertSame(['phpu1513lib' => '1.0-4'], $fixes());
        // Une liste Ubuntu ne touche pas aux correctifs Debian.
        ParkCveSources::storeDistroEntries('CVE-2099-15137', 'ubuntu', []);
        $this->assertSame(['phpu1513lib' => '1.0-4'], $fixes());
    }
}
