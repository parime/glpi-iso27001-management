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
     * @return array<mixed>
     */
    private function record(): array
    {
        $decoded = json_decode(self::RECORD, true);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
