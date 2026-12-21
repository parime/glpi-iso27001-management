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

use GlpiPlugin\Grcmanager\Config\Block\FrameworkMappingBlock;
use GlpiPlugin\Grcmanager\CustomFramework;
use GlpiPlugin\Grcmanager\FrameworkMapping;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkSync;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalDocumentReader;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalMappingImport;

/**
 * Issue #1448 (lot 3) : table de correspondance OSCAL entre un référentiel importé d'un catalogue
 * OSCAL (extrait officiel du NIST SP 800-53) et le NIST CSF intégré. Les mesures sont reconnues par
 * leur identifiant OSCAL (« ac-9.1 » pour « AC-09(01) »). Table fictive.
 */
final class FrameworkMappingOscalTest extends GrcmanagerIntegrationTestCase
{
    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/fixtures/oscal/' . $name);
    }

    private static function mapping(): string
    {
        $map = static fn (string $uuid, string $relationship, string $source, string $target): array => [
            'uuid'         => $uuid,
            'relationship' => $relationship,
            'sources'      => [['type' => 'control', 'id-ref' => $source]],
            'targets'      => [['type' => 'control', 'id-ref' => $target]],
        ];

        return (string) json_encode(['mapping-collection' => [
            'uuid'       => '6f1c2d3e-4a5b-4c6d-8e7f-000000002448',
            'metadata'   => [
                'title'         => 'PHPUnit table OSCAL fictive',
                'last-modified' => '2026-12-21T00:00:00Z',
                'version'       => '1',
                'oscal-version' => '1.2.3',
            ],
            'provenance' => [
                'method'              => 'human',
                'matching-rationale'  => 'semantic',
                'status'              => 'draft',
                'mapping-description' => 'Données fictives.',
            ],
            'mappings'   => [[
                'uuid'            => '6f1c2d3e-4a5b-4c6d-8e7f-000000002449',
                'source-resource' => ['type' => 'catalog', 'href' => 'https://catalog.example/sp800-53.json'],
                'target-resource' => ['type' => 'catalog', 'href' => 'https://catalog.example/csf.json'],
                'maps'            => [
                    $map('6f1c2d3e-4a5b-4c6d-8e7f-000000002450', 'subset-of', 'ac-9.1', 'pr.aa-01'),
                    $map('6f1c2d3e-4a5b-4c6d-8e7f-000000002451', 'equivalent-to', 'ac-12', 'PR.AA-02'),
                    $map('6f1c2d3e-4a5b-4c6d-8e7f-000000002452', 'intersects-with', 'ac-99', 'PR.AA-03'),
                ],
            ]],
        ]]);
    }

    public function testOscalTableIsImportedWithTheCodesOfTheCatalogImportedFromOscal(): void
    {
        $id = (int) (new CustomFramework())->add(['name' => 'PHPUnit extrait SP 800-53', 'version' => '1']);
        $this->assertGreaterThan(0, $id);
        $catalog = OscalCatalogImport::parse(
            self::fixture('NIST_SP-800-53_rev5_catalog_excerpt.json'),
            CustomFramework::annexACodes()
        );
        $this->assertSame([], $catalog['errors']);
        CustomFramework::applyPlan(
            $id,
            CustomFrameworkSync::plan(CustomFramework::getExistingForSync($id), $catalog['rows'])
        );
        CustomFrameworkCatalog::reset();
        $source = CustomFrameworkCatalog::key($id);

        $aliases = FrameworkCodes::oscalIds($source);
        $this->assertSame('AC-09(01)', $aliases['ac-9.1'] ?? null);
        $this->assertSame([], FrameworkCodes::oscalIds(FrameworkSelection::NIST_CSF));

        $parsed = OscalMappingImport::parse(
            self::mapping(),
            'table.json',
            FrameworkCodes::codes($source),
            FrameworkCodes::codes(FrameworkSelection::NIST_CSF),
            $aliases,
            []
        );
        $this->assertSame('PHPUnit table OSCAL fictive', $parsed['title']);
        $this->assertSame(['3:unknown_source:ac-99'], array_map(
            static fn (array $error): string => $error['line'] . ':' . $error['reason'] . ':' . $error['detail'],
            $parsed['errors']
        ));

        $mapping = FrameworkMapping::create([
            'name'             => 'PHPUnit OSCAL SP 800-53 vers CSF',
            'source_framework' => $source,
            'target_framework' => FrameworkSelection::NIST_CSF,
            'source_reference' => $parsed['title'],
            'licence'          => 'Données fictives',
            'comment'          => '',
        ], $parsed['rows']);
        $this->assertGreaterThan(0, $mapping);
        $this->assertSame([
            ['AC-09(01)', 'PR.AA-01', MappingRelationship::SOURCE_IN_TARGET],
            ['AC-12', 'PR.AA-02', MappingRelationship::EQUIVALENT],
        ], array_map(
            static fn (array $entry): array => [$entry['source_code'], $entry['target_code'], $entry['relationship']],
            FrameworkMapping::getEntries($mapping)
        ));
        $this->assertTrue(FrameworkMapping::delete($mapping));
        $this->assertTrue((new CustomFramework())->delete(['id' => $id], true));
    }

    public function testEveryOscalRejectionHasAMessage(): void
    {
        foreach (
            [
                OscalMappingImport::ERROR_NOT_MAPPING,
                OscalMappingImport::ERROR_SCHEMA,
                OscalMappingImport::ERROR_NO_RELATIONSHIP,
                OscalMappingImport::ERROR_UNKNOWN_RELATIONSHIP,
                OscalMappingImport::ERROR_NOT_CONTROL,
                OscalCatalogImport::ERROR_INVALID_JSON,
                OscalCatalogImport::ERROR_TOO_DEEP,
                OscalDocumentReader::ERROR_INVALID_XML,
                OscalDocumentReader::ERROR_INVALID_YAML,
                OscalDocumentReader::ERROR_XML_DOCTYPE,
            ] as $reason
        ) {
            $this->assertNotSame($reason, FrameworkMappingBlock::errorLabel($reason, 'X'), $reason);
        }
    }
}
