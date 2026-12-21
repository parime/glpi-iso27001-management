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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Sbom;

use GlpiPlugin\Grcmanager\Services\Sbom\SbomParser;
use GlpiPlugin\Grcmanager\Services\Sbom\VexRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1443 : documents reçus des fournisseurs (fixtures construites d'après les spécifications,
 * voir tests/fixtures/supplier-sbom/README.md).
 */
final class SupplierSbomParserTest extends TestCase
{
    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../../fixtures/supplier-sbom/' . $name);
    }

    public function testReadsCycloneDxXmlLikeJson(): void
    {
        $result = SbomParser::parseSbom(self::fixture('acme-erp-4.2.cdx.xml'));

        $this->assertSame('', $result['error']);
        $this->assertSame(SbomParser::FORMAT_CYCLONEDX, $result['format']);
        $this->assertSame('1.6', $result['spec_version']);
        $this->assertSame([
            'name'     => 'Acme ERP',
            'version'  => '4.2',
            'purl'     => 'pkg:generic/example-supplier/acme-erp@4.2',
            'cpe'      => '',
            'supplier' => 'Example Supplier',
        ], $result['product']);
        $this->assertSame(
            ['org.apache.logging.log4j/log4j-core', 'openssl', 'zlib'],
            array_column($result['components'], 'name'),
            'Nested components are read'
        );
        $this->assertSame('Apache-2.0', $result['components'][0]['licenses']);
        $this->assertSame('Apache-2.0', $result['components'][1]['licenses'], 'A licence expression is read');
        $this->assertSame('cpe:2.3:a:openssl:openssl:3.0.1:*:*:*:*:*:*:*', $result['components'][1]['cpe']);

        $this->assertCount(1, $result['vulnerabilities']);
        $vulnerability = $result['vulnerabilities'][0];
        $this->assertSame('CVE-2021-44228', $vulnerability['id']);
        $this->assertSame(['pkg:maven/org.apache.logging.log4j/log4j-core@2.14.1'], $vulnerability['components']);
        $this->assertSame(10.0, $vulnerability['cvss']);
        $this->assertSame(VexRules::STATUS_NOT_AFFECTED, $vulnerability['status']);
        $this->assertSame('vulnerable_code_not_in_execute_path', $vulnerability['justification']);

        $vex = SbomParser::parseVex(self::fixture('acme-erp-4.2.cdx.xml'));
        $this->assertSame('', $vex['error'], 'A CycloneDX XML file with analyses is also a VEX document');
    }

    public function testRefusesXmlEntitiesAndForeignXml(): void
    {
        $xxe = '<?xml version="1.0"?><!DOCTYPE bom [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            . '<bom xmlns="http://cyclonedx.org/schema/bom/1.6"><components><component type="library">'
            . '<name>&x;</name></component></components></bom>';
        $this->assertSame(SbomParser::ERROR_INVALID, SbomParser::parseSbom($xxe)['error']);
        $this->assertSame(SbomParser::ERROR_INVALID, SbomParser::parseSbom('<bom><unclosed></bom>')['error']);
        $this->assertSame(
            SbomParser::ERROR_NOT_SBOM,
            SbomParser::parseSbom('<?xml version="1.0"?><bom xmlns="http://example.com/other"/>')['error']
        );
        $this->assertSame(
            SbomParser::ERROR_NOT_VEX,
            SbomParser::parseVex('<?xml version="1.0"?><html><body/></html>')['error']
        );
    }

    public function testTooManyXmlComponentsAreRefused(): void
    {
        $xml = '<bom xmlns="http://cyclonedx.org/schema/bom/1.5"><components>'
            . str_repeat('<component type="library"><name>x</name></component>', SbomParser::MAX_COMPONENTS + 1)
            . '</components></bom>';
        $this->assertSame(SbomParser::ERROR_TOO_MANY, SbomParser::parseSbom($xml)['error']);
    }

    public function testReadsTheProductDescribedBySpdx(): void
    {
        $result = SbomParser::parseSbom(self::fixture('acme-erp-4.2.spdx.json'));

        $this->assertSame('', $result['error']);
        $this->assertSame('2.3', $result['spec_version']);
        $this->assertSame('Acme ERP', $result['product']['name']);
        $this->assertSame('4.2', $result['product']['version']);
        $this->assertSame('pkg:generic/example-supplier/acme-erp@4.2', $result['product']['purl']);
        $this->assertSame('Example Supplier', $result['product']['supplier']);
        $this->assertSame(
            ['log4j-core'],
            array_column($result['components'], 'name'),
            'The product is not a component'
        );
    }

    public function testReadsCsafVex(): void
    {
        $result = SbomParser::parseVex(self::fixture('acme-erp-4.2.csaf-vex.json'));

        $this->assertSame('', $result['error']);
        $this->assertSame(SbomParser::FORMAT_CSAF, $result['format']);
        $this->assertSame('2.0', $result['spec_version']);
        $this->assertSame('Acme ERP 4.2 - log4j and OpenSSL', $result['name']);
        $this->assertCount(2, $result['vulnerabilities']);

        [$component, $product] = $result['vulnerabilities'];
        $this->assertSame('CVE-2022-0778', $component['id']);
        $this->assertSame(VexRules::STATUS_NOT_AFFECTED, $component['status']);
        $this->assertSame(
            ['cpe:2.3:a:openssl:openssl:3.0.1:*:*:*:*:*:*:*'],
            $component['components'],
            'A relationship points to the component it references'
        );
        $this->assertSame('vulnerable_code_not_in_execute_path', $component['justification']);
        $this->assertSame('Acme ERP never parses certificates supplied by users.', $component['detail']);
        $this->assertSame('4.2', $component['version'], 'Version of the product the component belongs to');

        $this->assertSame('CVE-2021-45046', $product['id']);
        $this->assertSame(VexRules::STATUS_UNDER_INVESTIGATION, $product['status']);
        $this->assertSame([], $product['components'], 'A product of the tree is the whole product');
        $this->assertSame('4.2', $product['version'], 'Version of the product_version branch');
        $this->assertSame(9.0, $product['cvss']);
    }

    public function testCsafWithoutVexStatusIsRefused(): void
    {
        $document = [
            'document'        => ['category' => 'csaf_vex', 'csaf_version' => '2.0'],
            'product_tree'    => ['full_product_names' => [['name' => 'A', 'product_id' => 'P1']]],
            'vulnerabilities' => [['cve' => 'CVE-2024-0001', 'product_status' => ['recommended' => ['P1']]]],
        ];
        $this->assertSame(SbomParser::ERROR_NOT_VEX, SbomParser::parseVex((string) json_encode($document))['error']);
        $document['document']['category'] = 'csaf_security_advisory';
        $this->assertSame(SbomParser::ERROR_NOT_VEX, SbomParser::parseVex((string) json_encode($document))['error']);
    }

    public function testCsafProductGroupsAndIdsAreFollowed(): void
    {
        $document = [
            'document'        => ['category' => 'csaf_vex', 'csaf_version' => '2.0'],
            'product_tree'    => [
                'full_product_names' => [
                    [
                        'name'                          => 'Lib A',
                        'product_id'                    => 'P1',
                        'product_identification_helper' => ['purl' => 'pkg:npm/a@1.0'],
                    ],
                ],
                'product_groups'     => [['group_id' => 'G1', 'product_ids' => ['P1']]],
            ],
            'vulnerabilities' => [[
                'ids'            => [['system_name' => 'GitHub', 'text' => 'GHSA-aaaa-bbbb-cccc']],
                'product_status' => ['known_not_affected' => ['P1']],
                'flags'          => [['label' => 'component_not_present', 'group_ids' => ['G1']]],
            ]],
        ];
        $result = SbomParser::parseVex((string) json_encode($document));

        $this->assertSame('', $result['error']);
        $this->assertSame('GHSA-aaaa-bbbb-cccc', $result['vulnerabilities'][0]['id']);
        $this->assertSame('component_not_present', $result['vulnerabilities'][0]['justification']);
        $this->assertSame('1.0', $result['vulnerabilities'][0]['version'], 'Version read in the purl');
    }

    public function testOpenVexGivesTheProductVersion(): void
    {
        $result = SbomParser::parseVex(self::fixture('acme-erp-4.2.openvex.json'));

        $this->assertSame('', $result['error']);
        $this->assertSame('4.2', $result['vulnerabilities'][0]['version']);
        $this->assertSame(
            ['pkg:maven/org.apache.logging.log4j/log4j-core@2.14.1'],
            $result['vulnerabilities'][0]['components']
        );
        $this->assertSame(VexRules::STATUS_FIXED, $result['vulnerabilities'][0]['status']);
    }

    public function testPurlVersion(): void
    {
        $this->assertSame('4.2', SbomParser::purlVersion('pkg:generic/acme/erp@4.2?arch=x86#sub'));
        $this->assertSame('1.0+b', SbomParser::purlVersion('pkg:npm/%40scope/a@1.0%2Bb'));
        $this->assertSame('', SbomParser::purlVersion('pkg:npm/a'));
        $this->assertSame('', SbomParser::purlVersion('cpe:2.3:a:x:y:1'));
    }

    /** Issue #1679 : date du document lue dans les quatre formats, ramenée en UTC. */
    public function testReadsTheDocumentDate(): void
    {
        $jan15 = '2026-01-15 10:00:00';
        $this->assertSame($jan15, SbomParser::parseSbom(self::fixture('acme-erp-4.2.cdx.xml'))['date']);
        $this->assertSame($jan15, SbomParser::parseSbom(self::fixture('acme-erp-4.2.spdx.json'))['date']);
        $this->assertSame(
            '2026-01-20 10:00:00',
            SbomParser::parseVex(self::fixture('acme-erp-4.2.openvex.json'))['date']
        );
        $this->assertSame(
            '2026-01-20 10:00:00',
            SbomParser::parseVex(self::fixture('acme-erp-4.2.csaf-vex.json'))['date'],
            'CSAF current_release_date'
        );

        $this->assertSame('2026-01-31 23:00:00', SbomParser::documentDate('2026-02-01T00:00:00+01:00'));
        $this->assertSame('2026-02-01 00:00:00', SbomParser::documentDate('2026-02-01t00:00:00.123z'));
        $this->assertSame('', SbomParser::documentDate('2026-02-01'), 'A date-time is required');
        $this->assertSame('', SbomParser::documentDate('yesterday'));
        $this->assertSame('', SbomParser::documentDate(1767225600));
        $this->assertSame('', SbomParser::documentDate(null));
        $openVex = json_decode(self::fixture('acme-erp-4.2.openvex.json'), true);
        $openVex['last_updated'] = '2026-03-01T12:00:00Z';
        $this->assertSame(
            '2026-03-01 12:00:00',
            SbomParser::parseVex((string) json_encode($openVex))['date'],
            'OpenVEX: last_updated before timestamp'
        );
    }

    /** Issue #1679 : un VEX reçu à part l'emporte sur l'analyse d'un SBOM, puis la date du document. */
    public function testVexPrecedence(): void
    {
        $sbom = VexRules::ORIGIN_SBOM;
        $vex = VexRules::ORIGIN_VEX;
        $manual = VexRules::ORIGIN_MANUAL;
        $jan = '2026-01-15 10:00:00';
        $feb = '2026-02-01 00:00:00';

        $this->assertFalse(VexRules::replaces($vex, $jan, $sbom, $feb), 'SBOM analysis never replaces a VEX');
        $this->assertFalse(VexRules::replaces($manual, $jan, $sbom, $feb));
        $this->assertTrue(VexRules::replaces($sbom, $feb, $vex, $jan), 'A VEX replaces an SBOM analysis');
        $this->assertTrue(VexRules::replaces($vex, $feb, $manual, $jan), 'Typed in the tab: always');
        $this->assertTrue(VexRules::replaces($vex, $jan, $vex, $feb));
        $this->assertFalse(VexRules::replaces($vex, $feb, $vex, $jan), 'An older document is kept aside');
        $this->assertTrue(VexRules::replaces($vex, $feb, $vex, $feb), 'Same date: the last import wins');
        $this->assertTrue(VexRules::replaces($vex, $feb, $vex, ''), 'Without a date: the last import wins');
        $this->assertTrue(VexRules::replaces($vex, '', $vex, $jan));
        $this->assertFalse(VexRules::replaces($manual, $feb, $vex, $jan));
        $this->assertTrue(VexRules::replaces($manual, $jan, $vex, $feb), 'A newer VEX replaces a typed one');
        $this->assertTrue(VexRules::replaces($sbom, $feb, $sbom, ''));
        $this->assertFalse(VexRules::replaces($sbom, $feb, $sbom, $jan));
    }
}
