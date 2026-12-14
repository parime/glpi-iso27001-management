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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\CveRecordRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1339 : enregistrements fictifs (CVE-2099-*) au format CVE JSON 5
 * (https://github.com/CVEProject/cve-schema, schema/CVE_Record_Format.json : cveMetadata,
 * containers.cna.affected, containers.adp[].affected, versions, lessThan, lessThanOrEqual,
 * changes, defaultStatus), et réponse fictive de l'API NVD 2.0
 * (https://nvd.nist.gov/developers/vulnerabilities : vulnerabilities[].cve, configurations).
 */
final class CveRecordRulesTest extends TestCase
{
    private const RECORD = <<<'JSON'
{
  "dataType": "CVE_RECORD",
  "dataVersion": "5.1",
  "cveMetadata": {"cveId": "CVE-2099-2001", "state": "PUBLISHED", "assignerShortName": "democna"},
  "containers": {
    "cna": {
      "providerMetadata": {"orgId": "00000000-0000-0000-0000-000000000001", "shortName": "democna"},
      "affected": [
        {"vendor": "7-Zip", "product": "7-Zip", "defaultStatus": "unknown",
         "versions": [{"version": "24.08 (x64)", "status": "affected"}]},
        {"vendor": "Autre éditeur", "product": "Autre produit",
         "versions": [{"version": "0", "lessThan": "99", "status": "affected", "versionType": "semver"}]}
      ],
      "descriptions": [{"lang": "en", "value": "Fictitious vulnerability."}]
    },
    "adp": [
      {
        "providerMetadata": {"orgId": "00000000-0000-0000-0000-000000000002", "shortName": "CISA-ADP"},
        "affected": [
          {"vendor": "7-zip", "product": "7zip", "cpes": ["cpe:2.3:a:7-zip:7zip:*:*:*:*:*:*:*:*"],
           "defaultStatus": "unknown",
           "versions": [{"version": "0", "lessThan": "24.09", "status": "affected", "versionType": "custom"}]}
        ]
      },
      {
        "providerMetadata": {"orgId": "00000000-0000-0000-0000-000000000003", "shortName": "demo-ADP"},
        "affected": [
          {"vendor": "7-Zip", "product": "7-Zip",
           "versions": [{"version": "0", "lessThan": "99", "status": "affected", "versionType": "semver"}]}
        ]
      }
    ]
  }
}
JSON;

    public function testRecordUrlFollowsTheCvelistLayout(): void
    {
        $this->assertSame(
            'https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2099/2xxx/CVE-2099-2001.json',
            CveRecordRules::recordUrl('CVE-2099-2001')
        );
        $this->assertSame(
            'https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2099/12xxx/CVE-2099-12345.json',
            CveRecordRules::recordUrl('CVE-2099-12345')
        );
        $this->assertSame(
            'https://raw.githubusercontent.com/CVEProject/cvelistV5/main/cves/2099/0xxx/CVE-2099-0042.json',
            CveRecordRules::recordUrl('CVE-2099-0042')
        );
        $this->assertNull(CveRecordRules::recordUrl('../../CVE-2099-1'));
    }

    public function testProductKeyForPrefixUnescapesCpeNames(): void
    {
        $this->assertSame('notepadpp', CveRecordRules::productKeyForPrefix('cpe:2.3:a:notepad-plus-plus:notepad\+\+'));
        $this->assertSame('curl', CveRecordRules::productKeyForPrefix('cpe:2.3:a:haxx:curl'));
        $this->assertSame('', CveRecordRules::productKeyForPrefix('cpe:2.3:a:demo:demo'));
        $this->assertCount(11, CveRecordRules::PRODUCTS);
    }

    public function testMatchingProductsKeepsCnaThenCisaAdpOnly(): void
    {
        $matches = CveRecordRules::matchingProducts($this->record(), '7zip', 'CVE-2099-2001');
        $this->assertSame(['democna', 'CISA-ADP'], array_column($matches, 'provider'));
        $this->assertSame([], CveRecordRules::matchingProducts($this->record(), '7zip', 'CVE-2099-9999'));
        $rejected = $this->record();
        $rejected['cveMetadata']['state'] = 'REJECTED';
        $this->assertSame([], CveRecordRules::matchingProducts($rejected, '7zip', 'CVE-2099-2001'));
    }

    public function testEvaluateFallsBackToCisaAdpWhenTheCnaVersionIsFreeText(): void
    {
        $matches = CveRecordRules::matchingProducts($this->record(), '7zip', 'CVE-2099-2001');
        // « 24.08 (x64) » n'est pas un numéro : le CNA ne permet pas de conclure, CISA-ADP oui.
        $this->assertSame(
            ['status' => 'affected', 'provider' => 'CISA-ADP'],
            CveRecordRules::evaluate($matches, '24.08')
        );
        $this->assertSame(['status' => 'unknown', 'provider' => ''], CveRecordRules::evaluate($matches, '24.09'));
        $this->assertSame('unknown', CveRecordRules::evaluate($matches, '24.08 beta')['status']);
    }

    public function testStatusFollowsTheSchemaAlgorithm(): void
    {
        $product = [
            'defaultStatus' => 'unaffected',
            'versions'      => [
                ['version' => '1.0', 'status' => 'affected'],
                ['version' => '2.0', 'lessThan' => '2.*', 'status' => 'affected', 'versionType' => 'semver',
                    'changes' => [
                        ['at' => '2.5.1', 'status' => 'unaffected'],
                        ['at' => '2.3', 'status' => 'unaffected'],
                    ]],
                ['version' => '3.0', 'lessThanOrEqual' => '3.2', 'status' => 'affected', 'versionType' => 'semver'],
            ],
        ];
        $this->assertSame('affected', CveRecordRules::status($product, '1.0'));
        $this->assertSame('affected', CveRecordRules::status($product, '1.0.0'));
        $this->assertSame('unaffected', CveRecordRules::status($product, '1.1'));
        $this->assertSame('affected', CveRecordRules::status($product, '2.2.9'));
        // Changements re-triés : à partir de 2.3, la version n'est plus touchée.
        $this->assertSame('unaffected', CveRecordRules::status($product, '2.3'));
        $this->assertSame('affected', CveRecordRules::status($product, '3.2'));
        $this->assertSame('unaffected', CveRecordRules::status($product, '3.2.1'));
        $this->assertSame('unknown', CveRecordRules::status($this->single('1.0'), '1.1'));
        // Bornes en texte libre ou type git : inconnu, jamais deviné.
        $this->assertSame('unknown', CveRecordRules::status($this->single('< 8.8.2'), '8.8.1'));
        $this->assertSame('unknown', CveRecordRules::status($this->single('2.6.9 and earlier'), '2.6.8'));
        $this->assertSame('unknown', CveRecordRules::status(
            ['versions' => [
                ['version' => 'abc123', 'lessThan' => 'def456', 'status' => 'affected', 'versionType' => 'git'],
            ]],
            '1.0'
        ));
    }

    public function testCvesWithoutNvdRangesSkipsThoseNvdAlreadyDescribes(): void
    {
        $response = ['vulnerabilities' => [
            ['cve' => ['id' => 'CVE-2099-3001', 'vulnStatus' => 'Awaiting Analysis']],
            ['cve' => ['id' => 'CVE-2099-3002', 'vulnStatus' => 'Analyzed', 'configurations' => $this->configuration(
                'cpe:2.3:a:7-zip:7-zip:*:*:*:*:*:*:*:*'
            )]],
            ['cve' => ['id' => 'CVE-2099-3003', 'vulnStatus' => 'Analyzed', 'configurations' => $this->configuration(
                'cpe:2.3:a:demo:demo:*:*:*:*:*:*:*:*'
            )]],
            ['cve' => ['id' => 'CVE-2099-3004', 'vulnStatus' => 'Rejected']],
        ]];
        $this->assertSame(
            ['CVE-2099-3001', 'CVE-2099-3003'],
            array_keys(CveRecordRules::cvesWithoutNvdRanges($response, '7zip'))
        );
        $this->assertSame([], CveRecordRules::cvesWithoutNvdRanges(['message' => 'error'], '7zip'));
    }

    public function testCompareHandlesTrailingZerosAndWildcards(): void
    {
        $this->assertSame(0, CveRecordRules::compare('0.81', '0.81.0.0'));
        $this->assertSame(-1, CveRecordRules::compare('24.08', '24.09'));
        $this->assertSame(1, CveRecordRules::compare('2.10', '2.9'));
        $this->assertSame(-1, CveRecordRules::compare('1.9', '1.*'));
        $this->assertSame(-1, CveRecordRules::compare('99.0', '*'));
        $this->assertNull(CveRecordRules::compare('1.0-beta', '1.0'));
        $this->assertSame('notepad++', CveRecordRules::normalizeName('Notepad++'));
        $this->assertSame('wiresharkfoundation', CveRecordRules::normalizeName('Wireshark Foundation'));
    }

    /**
     * Issue #1492, enregistrement réel CVE-2026-125690 (CNA TeamViewer, CVSS 10, réduit à
     * cveMetadata et containers.cna.affected, tests/fixtures/cve-records/) : éditeur à part, un
     * produit par édition et par plateforme, correctif principal 15.84.7, ligne de maintenance
     * Windows 7 et 8 corrigée en 15.64.12, lignes 14.7 et 13.2 corrigées à part.
     */
    public function testTeamViewerEditionsAreMatchedByVendorAndProduct(): void
    {
        $matches = CveRecordRules::matchingProducts(
            $this->fixture('CVE-2026-125690'),
            'teamviewer',
            'CVE-2026-125690'
        );
        $names = array_map(static fn (array $m): string => (string) $m['product']['product'], $matches);
        // Les éditions du poste (client, hôte, assistance rapide, portable), lignes comprises.
        $this->assertContains('Full Client', $names);
        $this->assertContains('Host', $names);
        $this->assertContains('Quick Support', $names);
        $this->assertContains('Portable', $names);
        $this->assertContains('Full Client v15.64 (Windows 7 & 8)', $names);
        $this->assertContains('Host v13.2', $names);
        // Ni la réalité augmentée ni le kit de développement Android.
        $this->assertNotContains('Assist AR (Pilot)', $names);
        $this->assertNotContains('Android TeamViewerSDK', $names);
        $this->assertCount(23, $matches);
        // « Host » seul ne désigne TeamViewer qu'avec l'éditeur TeamViewer.
        $other = $this->fixture('CVE-2026-125690');
        $other['containers']['cna']['affected'] = [
            ['vendor' => 'Autre éditeur', 'product' => 'Host', 'defaultStatus' => 'unaffected',
                'versions' => [['version' => '0', 'lessThan' => '99', 'status' => 'affected']]],
        ];
        $this->assertSame([], CveRecordRules::matchingProducts($other, 'teamviewer', 'CVE-2026-125690'));
    }

    public function testEditionNameDropsLineVendorAndPlatformDetails(): void
    {
        $this->assertSame('fullclient', CveRecordRules::editionName('Full Client v15.64 (Windows 7 & 8)'));
        $this->assertSame('quicksupport', CveRecordRules::editionName('Quick Support v13.2'));
        $this->assertSame('host', CveRecordRules::editionName('TeamViewer Host', ['teamviewer']));
        $this->assertSame('teamviewer', CveRecordRules::editionName('TeamViewer', ['teamviewer']));
        $this->assertSame('fullclient', CveRecordRules::editionName('Full Client (Win7/8)'));
        $this->assertSame('7zip', CveRecordRules::editionName('7-Zip', ['7zip']));
    }

    public function testTeamViewerMaintenanceLineIsNotDeclaredAffected(): void
    {
        $matches = CveRecordRules::matchingProducts(
            $this->fixture('CVE-2026-125690'),
            'teamviewer',
            'CVE-2026-125690'
        );
        $affected = static fn (string $v): string => CveRecordRules::evaluate($matches, $v)['status'];
        // Branche principale : touchée jusqu'au correctif 15.84.7.
        $this->assertSame(CveRecordRules::AFFECTED, $affected('15.84.6'));
        $this->assertSame(CveRecordRules::AFFECTED, $affected('15.70.3'));
        $this->assertSame(CveRecordRules::UNAFFECTED, $affected('15.84.7'));
        $this->assertSame(CveRecordRules::UNAFFECTED, $affected('15.85.1'));
        // Ligne de maintenance Windows 7 et 8 : son propre correctif 15.64.12, pas le 15.84.7.
        $this->assertSame(CveRecordRules::AFFECTED, $affected('15.64.11'));
        $this->assertSame(CveRecordRules::UNAFFECTED, $affected('15.64.12'));
        $this->assertSame(CveRecordRules::UNAFFECTED, $affected('15.64.20'));
        // Lignes 14.7 et 13.2 (correctif Windows ; les numéros Linux et macOS sont écartés).
        $this->assertSame(CveRecordRules::AFFECTED, $affected('14.7.48882'));
        $this->assertSame(CveRecordRules::UNAFFECTED, $affected('14.7.48883'));
        $this->assertSame(CveRecordRules::AFFECTED, $affected('13.2.36232'));
        $this->assertSame(CveRecordRules::UNAFFECTED, $affected('13.2.36233'));
    }

    public function testLineFixesKeepTheLowestFixOfEachLine(): void
    {
        $products = array_map(
            static fn (array $m): array => $m['product'],
            CveRecordRules::matchingProducts($this->fixture('CVE-2026-125690'), 'teamviewer', 'CVE-2026-125690')
        );
        // Sans le tri par plateforme, la ligne 15.84 a quatre correctifs (Windows, Android, iOS) :
        // le plus bas est gardé.
        $this->assertSame('15.84.7', CveRecordRules::lineFixes($products)['15.84']);
        $this->assertSame('13.2.36233', CveRecordRules::lineFixes($products)['13.2']);
        $windows = CveRecordRules::windowsLines($products);
        $this->assertSame(
            ['13.2' => '13.2.36233', '14.7' => '14.7.48883', '15.64' => '15.64.12', '15.84' => '15.84.7'],
            CveRecordRules::lineFixes($windows)
        );
        // Les lignes réservées à Linux, macOS, Android ou iOS sont écartées.
        foreach ($windows as $product) {
            $this->assertContains('Windows', $product['platforms']);
        }
        // Sans ligne Windows, rien n'est écarté ; un produit sans plateforme est toujours gardé.
        $linux = [['platforms' => ['Linux'], 'versions' => []], ['versions' => []]];
        $this->assertSame($linux, CveRecordRules::windowsLines($linux));
        $mixed = [['platforms' => ['Windows'], 'versions' => []], ['versions' => []], ['platforms' => ['MacOS']]];
        $this->assertCount(2, CveRecordRules::windowsLines($mixed));
    }

    /**
     * Enregistrement réel plus ancien, CVE-2025-36537 : produits « Full Client » et
     * « Full Client (Win7/8) », ligne de maintenance corrigée en 15.64.5 face au correctif 15.67.
     */
    public function testOlderTeamViewerRecordWithMaintenanceLine(): void
    {
        $matches = CveRecordRules::matchingProducts(
            $this->fixture('CVE-2025-36537'),
            'teamviewer',
            'CVE-2025-36537'
        );
        $this->assertCount(4, $matches);
        $this->assertSame(CveRecordRules::AFFECTED, CveRecordRules::evaluate($matches, '15.66.1')['status']);
        $this->assertSame(CveRecordRules::AFFECTED, CveRecordRules::evaluate($matches, '15.64.4')['status']);
        $this->assertSame(CveRecordRules::UNAFFECTED, CveRecordRules::evaluate($matches, '15.64.5')['status']);
        $this->assertSame(CveRecordRules::UNAFFECTED, CveRecordRules::evaluate($matches, '15.67')['status']);
    }

    public function testRangeThatRestartsAfterTheFixStaysAffected(): void
    {
        // Régression déclarée par le CNA : corrigée en 1.2.5, de nouveau touchée de 1.2.8 à 1.3.0.
        $product = ['defaultStatus' => 'unaffected', 'versions' => [
            ['version' => '1.2.0', 'lessThan' => '1.2.5', 'status' => 'affected', 'versionType' => 'custom'],
            ['version' => '1.2.8', 'lessThan' => '1.3.0', 'status' => 'affected', 'versionType' => 'custom'],
        ]];
        $matches = [['provider' => 'democna', 'container' => 'cna', 'product' => $product]];
        $this->assertSame(CveRecordRules::AFFECTED, CveRecordRules::evaluate($matches, '1.2.9')['status']);
        $this->assertSame(CveRecordRules::UNAFFECTED, CveRecordRules::evaluate($matches, '1.2.6')['status']);
        $this->assertFalse(CveRecordRules::fixedOnItsOwnLine([$product], '1.2.9'));
    }

    public function testFetchPlanReadsNewRecordsAtOnceMostRecentFirst(): void
    {
        $cutoff = '2026-12-05 00:00:00';
        $rows = [
            ['cve' => 'CVE-2025-36537', 'key' => 'teamviewer', 'status' => '', 'fetched_at' => ''],
            ['cve' => 'CVE-2024-7479', 'key' => 'teamviewer', 'status' => 'ok', 'fetched_at' => '2026-11-01 10:00:00'],
            ['cve' => 'CVE-2026-125690', 'key' => 'teamviewer', 'status' => '', 'fetched_at' => ''],
            ['cve' => 'CVE-2026-9001', 'key' => 'curl', 'status' => '', 'fetched_at' => ''],
            ['cve' => 'CVE-2025-0065', 'key' => 'teamviewer', 'status' => 'error',
                'fetched_at' => '2026-12-10 10:00:00'],
            ['cve' => 'CVE-2024-1000', 'key' => 'curl', 'status' => 'ok', 'fetched_at' => '2026-12-10 10:00:00'],
            ['cve' => 'CVE-2023-1000', 'key' => 'curl', 'status' => 'none', 'fetched_at' => '2026-10-01 10:00:00'],
            ['cve' => 'not-a-cve', 'key' => 'curl', 'status' => '', 'fetched_at' => ''],
        ];
        // Budget de relecture de 1 : les trois nouvelles passent quand même, la plus récente
        // d'abord ; une seule relecture, celle en erreur (jamais lue avec succès).
        $this->assertSame(
            ['CVE-2026-125690', 'CVE-2026-9001', 'CVE-2025-36537', 'CVE-2025-0065'],
            array_column(CveRecordRules::fetchPlan($rows, $cutoff, 1), 'cve')
        );
        // Sans budget, seulement les nouvelles ; une lecture récente n'est jamais relue.
        $this->assertSame(
            ['CVE-2026-125690', 'CVE-2026-9001', 'CVE-2025-36537'],
            array_column(CveRecordRules::fetchPlan($rows, $cutoff, 0), 'cve')
        );
        $plan = CveRecordRules::fetchPlan($rows, $cutoff, 10);
        $this->assertSame(
            ['CVE-2025-0065', 'CVE-2023-1000', 'CVE-2024-7479'],
            array_column(array_slice($plan, 3), 'cve')
        );
        $this->assertNotContains('CVE-2024-1000', array_column($plan, 'cve'));
        // Garde-fou des nouvelles.
        $this->assertSame(['CVE-2026-125690'], array_column(CveRecordRules::fetchPlan($rows, $cutoff, 0, 1), 'cve'));
    }

    /**
     * Produit à une seule version touchée.
     *
     * @return array<mixed>
     */
    private function single(string $version): array
    {
        return ['versions' => [['version' => $version, 'status' => 'affected']]];
    }

    /**
     * `configurations` d'une CVE de NVD avec un seul critère CPE vulnérable.
     *
     * @return list<array<mixed>>
     */
    private function configuration(string $criteria): array
    {
        return [['nodes' => [['cpeMatch' => [
            ['vulnerable' => true, 'criteria' => $criteria, 'versionEndExcluding' => '24.09'],
        ]]]]];
    }

    /**
     * Issue #1492 : entrées inexploitables écartées du calcul des correctifs par ligne (statut
     * autre que « affected », plage git, borne absente), correctif lu dans `changes`, correctif
     * d'une seule composante sans ligne, plateformes mal formées ignorées.
     */
    public function testLineFixesSkipUnusableEntriesAndReadUnaffectedChanges(): void
    {
        $products = [[
            'platforms' => [42, '  ', 'Linux'],
            'versions'  => [
                ['version' => '2.4.0', 'lessThan' => '2.4.1', 'status' => 'unaffected'],
                ['version' => 'a1b2c3', 'lessThan' => 'd4e5f6', 'status' => 'affected', 'versionType' => 'git'],
                ['version' => '2.4.0', 'status' => 'affected'],
                'pas-une-entree',
                ['version' => '2.4.0', 'lessThanOrEqual' => '2.4.9', 'status' => 'affected',
                    'versionType' => 'custom', 'changes' => [
                        ['at' => '2.4.3', 'status' => 'unaffected'],
                        ['at' => '2.4.x', 'status' => 'unaffected'],
                        ['at' => '2.4.2', 'status' => 'affected'],
                        'pas-un-changement',
                    ]],
                ['version' => '0', 'lessThan' => '7', 'status' => 'affected', 'versionType' => 'custom'],
            ],
        ]];

        // Seul le changement vers « unaffected » au numéro simple compte ; « 7 » n'a pas de ligne.
        $this->assertSame(['2.4' => '2.4.3'], CveRecordRules::lineFixes($products));
        // Plateformes sans Windows (valeurs non textuelles ou vides ignorées) : rien n'est écarté.
        $this->assertSame($products, CveRecordRules::windowsLines($products));
        // Version installée qui n'est pas un numéro simple : pas de ligne, donc pas de correctif propre.
        $this->assertFalse(CveRecordRules::fixedOnItsOwnLine($products, '2.4.5-rc1'));
        // La plage touchée finit sur la même ligne que le correctif : la version reste à juger par status().
        $this->assertFalse(CveRecordRules::fixedOnItsOwnLine($products, '2.4.4'));
    }

    /**
     * Enregistrement réel réduit de tests/fixtures/cve-records/.
     *
     * @return array<mixed>
     */
    private function fixture(string $cveId): array
    {
        $raw = file_get_contents(__DIR__ . '/../../../fixtures/cve-records/' . $cveId . '.json');
        $this->assertIsString($raw);
        $decoded = json_decode($raw, true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    /**
     * @return array<mixed>
     */
    private function record(): array
    {
        $decoded = json_decode(self::RECORD, true);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
