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

use Computer;
use GlpiPlugin\Grcmanager\Install\SbomTables;
use GlpiPlugin\Grcmanager\ProductSbom;
use GlpiPlugin\Grcmanager\Services\Sbom\SbomParser;
use GlpiPlugin\Grcmanager\Services\Sbom\SoftwareMatchRules;
use GlpiPlugin\Grcmanager\Services\Sbom\VexRules;
use Item_SoftwareVersion;
use Software;
use SoftwareVersion;
use Supplier;

/**
 * Issue #1443 : SBOM et VEX reçus d'un fournisseur, rapprochés des logiciels du parc (fixtures
 * construites d'après les spécifications, tests/fixtures/supplier-sbom/README.md ; aucun appel réseau).
 */
final class SupplierSbomTest extends GrcmanagerIntegrationTestCase
{
    private static function fixture(string $name, string $suffix): string
    {
        $content = (string) file_get_contents(__DIR__ . '/../fixtures/supplier-sbom/' . $name);

        // Produit propre au test : un autre logiciel du même nom ne peut pas fausser le rapprochement.
        return str_replace(
            ['acme-erp@', 'Acme ERP<'],
            ['acme-erp-' . $suffix . '@', 'Acme ERP ' . $suffix . '<'],
            $content
        );
    }

    private static function supplier(string $name): int
    {
        $id = (int) (new Supplier())->add(['name' => $name, 'entities_id' => 0]);
        self::assertGreaterThan(0, $id);

        return $id;
    }

    /** @return array{0: int, 1: int} logiciel et version */
    private static function software(string $name, string $version, int $entity = 0): array
    {
        $software = (int) (new Software())->add(['name' => $name, 'entities_id' => $entity]);
        self::assertGreaterThan(0, $software);
        $versionId = (int) (new SoftwareVersion())->add([
            'softwares_id' => $software, 'name' => $version, 'entities_id' => $entity,
        ]);
        self::assertGreaterThan(0, $versionId);

        return [$software, $versionId];
    }

    public function testImportMatchesTheInventoryAndReimportReplaces(): void
    {
        $suffix = (string) random_int(1000, 9999);
        $supplier = self::supplier('PhpUnitDemo supplier ' . $suffix);
        [$software, $version] = self::software('Acme ERP ' . $suffix, '4.2');
        $computer = (int) (new Computer())->add(['name' => 'PhpUnitDemo pc ' . $suffix, 'entities_id' => 0]);
        (new Item_SoftwareVersion())->add([
            'itemtype' => Computer::class, 'items_id' => $computer, 'softwareversions_id' => $version,
            'entities_id' => 0,
        ]);
        $xml = self::fixture('acme-erp-4.2.cdx.xml', $suffix);

        $result = ProductSbom::importSupplierSbom($supplier, '', $xml, 'acme-erp.cdx.xml');
        $this->assertSame('', $result['error']);
        $this->assertSame(3, $result['components']);
        $this->assertSame(1, $result['vulnerabilities']);
        $this->assertSame(1, $result['statements'], 'The analysis of the file is a VEX statement');
        $this->assertSame(SoftwareMatchRules::STATUS_MATCHED, $result['match']);
        $this->assertFalse($result['replaced']);

        $sboms = ProductSbom::sboms($supplier, ProductSbom::OWNER_SUPPLIER);
        $this->assertCount(1, $sboms);
        $sbom = $sboms[0];
        $this->assertSame('4.2', $sbom['product_version'], 'Version read from the file');
        $this->assertSame($software, (int) $sbom['softwares_id']);
        $this->assertSame($version, (int) $sbom['softwareversions_id']);
        $this->assertSame(SoftwareMatchRules::METHOD_PURL, $sbom['match_method']);
        $this->assertSame('pkg:generic/example-supplier/acme-erp-' . $suffix, $sbom['product_key']);
        $this->assertSame(0, (int) $sbom['appliances_id']);
        $this->assertSame([], ProductSbom::sboms($supplier), 'Not shown on an application');

        $again = ProductSbom::importSupplierSbom($supplier, '', $xml, 'acme-erp.cdx.xml');
        $this->assertSame('', $again['error']);
        $this->assertTrue($again['replaced']);
        $this->assertCount(1, ProductSbom::sboms($supplier, ProductSbom::OWNER_SUPPLIER), 'No duplicate');
        $statements = ProductSbom::statements($supplier, ProductSbom::OWNER_SUPPLIER);
        $this->assertCount(1, $statements, 'No duplicate statement');
        $this->assertSame(
            0,
            countElementsInTable(SbomTables::COMPONENTS, ['plugin_grcmanager_sboms_id' => (int) $sbom['id']]),
            'The components of the replaced SBOM are deleted'
        );

        $data = ProductSbom::supplierTabData(self::load($supplier));
        $this->assertTrue($data['supplier_mode']);
        $this->assertSame(1, $data['sboms'][0]['software']['installations']);
        $this->assertTrue($data['sboms'][0]['software']['version_found']);
        $finding = $data['sboms'][0]['findings'][0];
        $this->assertSame('CVE-2021-44228', $finding['vulnerability_id']);
        $this->assertSame(VexRules::STATUS_NOT_AFFECTED, $finding['status']);

        // OpenVEX du fournisseur : la vulnérabilité est corrigée dans la version 4.2 (version du purl).
        $openVex = self::fixture('acme-erp-4.2.openvex.json', $suffix);
        $vex = ProductSbom::importSupplierVex($supplier, (string) $sbom['product_key'], '', $openVex);
        $this->assertSame(['error' => '', 'statements' => 1], $vex);
        $data = ProductSbom::supplierTabData(self::load($supplier));
        $this->assertSame(VexRules::STATUS_FIXED, $data['sboms'][0]['findings'][0]['status']);
        $this->assertSame(1, $data['sboms'][0]['indicators'][VexRules::STATUS_FIXED]);

        // CSAF VEX : déclaration sur un composant (CPE) et sur le produit entier, version 4.2.
        $csaf = ProductSbom::importSupplierVex($supplier, '', '', self::fixture('acme-erp-4.2.csaf-vex.json', $suffix));
        $this->assertSame(['error' => '', 'statements' => 2], $csaf);
        $statements = array_column(
            ProductSbom::statements($supplier, ProductSbom::OWNER_SUPPLIER),
            null,
            'vulnerability_id'
        );
        $this->assertSame('cpe:2.3:a:openssl:openssl:3.0.1:*:*:*:*:*:*:*', $statements['CVE-2022-0778']['component']);
        $this->assertSame('4.2', $statements['CVE-2022-0778']['product_version']);
        $this->assertSame('', $statements['CVE-2021-45046']['component']);
        $this->assertSame(SbomParser::FORMAT_CSAF, $statements['CVE-2021-45046']['source']);
        $this->assertSame('', $statements['CVE-2021-45046']['product_key'], 'All products of the supplier');

        $summary = ProductSbom::supplierSummary($supplier);
        $this->assertNotNull($summary);
        $this->assertSame(1, $summary['products']);
        $this->assertSame(0, $summary['unmatched']);
    }

    public function testAmbiguousAndManualLink(): void
    {
        $suffix = (string) random_int(1000, 9999);
        $supplier = self::supplier('PhpUnitDemo supplier ' . $suffix);
        $name = 'PhpUnitDemo viewer ' . $suffix;
        // Même nom dans deux entités : GLPI refuse deux logiciels du même nom dans une entité.
        $child = $this->createTestEntity(0, 'PHPU-1443-' . $suffix);
        $_SESSION['glpiactiveentities'][] = $child;
        $_SESSION['glpiactiveentities_string'] .= ",'" . $child . "'";
        [$first] = self::software($name, '1.0');
        [$second] = self::software($name, '1.0', $child);
        $sbom = (string) json_encode([
            'bomFormat' => 'CycloneDX', 'specVersion' => '1.6',
            'metadata' => ['component' => ['type' => 'application', 'name' => $name, 'version' => '9.0']],
            'components' => [['bom-ref' => 'c1', 'name' => 'phpunitdemo-lib', 'version' => '1.0']],
        ]);

        $result = ProductSbom::importSupplierSbom($supplier, '', $sbom, 'viewer.json');
        $this->assertSame(SoftwareMatchRules::STATUS_AMBIGUOUS, $result['match']);
        $row = ProductSbom::sboms($supplier, ProductSbom::OWNER_SUPPLIER)[0];
        $this->assertSame(0, (int) $row['softwares_id']);
        $data = ProductSbom::supplierTabData(self::load($supplier));
        $this->assertSame([$first, $second], array_keys($data['sboms'][0]['candidates']));

        $this->assertSame('software', ProductSbom::linkSoftware((int) $row['id'], 0));
        $this->assertSame('', ProductSbom::linkSoftware((int) $row['id'], $second));
        $row = ProductSbom::sboms($supplier, ProductSbom::OWNER_SUPPLIER)[0];
        $this->assertSame(SoftwareMatchRules::STATUS_MANUAL, $row['match_status']);
        $this->assertSame($second, (int) $row['softwares_id']);
        $this->assertSame(0, (int) $row['softwareversions_id'], 'Version 9.0 is not in the inventory');

        $again = ProductSbom::importSupplierSbom($supplier, '', $sbom, 'viewer.json');
        $this->assertSame(SoftwareMatchRules::STATUS_MANUAL, $again['match'], 'The choice made by hand is kept');
        $this->assertSame($second, (int) ProductSbom::sboms($supplier, ProductSbom::OWNER_SUPPLIER)[0]['softwares_id']);
    }

    public function testNotFoundAndErrors(): void
    {
        $suffix = (string) random_int(1000, 9999);
        $supplier = self::supplier('PhpUnitDemo supplier ' . $suffix);
        $sbom = (string) json_encode([
            'bomFormat' => 'CycloneDX', 'specVersion' => '1.5',
            'metadata' => ['component' => ['name' => 'PhpUnitDemo unknown ' . $suffix]],
            'components' => [],
        ]);
        $this->assertSame('version', ProductSbom::importSupplierSbom($supplier, '', $sbom, 'x.json')['error']);
        $result = ProductSbom::importSupplierSbom($supplier, '1.0', $sbom, 'x.json');
        $this->assertSame(SoftwareMatchRules::STATUS_NOT_FOUND, $result['match']);
        $this->assertSame(1, ProductSbom::supplierSummary($supplier)['unmatched']);
        $this->assertSame(
            SbomParser::ERROR_INVALID,
            ProductSbom::importSupplierSbom($supplier, '1.0', '<!DOCTYPE x><bom/>', 'x.xml')['error']
        );
        $this->assertSame(
            SbomParser::ERROR_NOT_VEX,
            ProductSbom::importSupplierVex($supplier, '', '', '{"a": 1}')['error']
        );
        $this->assertSame(
            [ProductSbom::OWNER_SUPPLIER, $supplier],
            ProductSbom::ownerOfSbom((int) ProductSbom::sboms($supplier, ProductSbom::OWNER_SUPPLIER)[0]['id'])
        );
        $this->assertSame([ProductSbom::OWNER_APPLIANCE, 0], ProductSbom::ownerOfSbom(0));
    }

    private static function load(int $suppliersId): Supplier
    {
        $supplier = new Supplier();
        self::assertTrue($supplier->getFromDB($suppliersId));

        return $supplier;
    }
}
