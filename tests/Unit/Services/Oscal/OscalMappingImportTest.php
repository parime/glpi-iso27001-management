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

namespace GlpiPlugin\Grcmanager\Tests\Services\Oscal;

use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkMappingCsv;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalDocumentReader;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalMappingImport;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1448 (lot 3) : import d'une table de correspondance OSCAL (Control Mapping Model) en JSON,
 * XML et YAML. Tables fictives de tests/fixtures/oscal (voir README.md).
 */
final class OscalMappingImportTest extends TestCase
{
    private const TARGETS = ['REQ-A', 'REQ-B', 'REQ-C', 'REQ-D', 'REQ-E', 'REQ-F'];

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/oscal/' . $name);
    }

    /**
     * @param list<array{line: int, source_code: string, target_code: string, relationship: string,
     *     comment: string}> $rows
     * @return list<string>
     */
    private static function pairs(array $rows): array
    {
        return array_map(
            static fn (array $row): string => $row['source_code'] . '>' . $row['target_code'] . ':'
                . $row['relationship'],
            $rows
        );
    }

    public function testJsonTableGivesOnePairPerSourceAndTargetWithTheRelationshipsOfThePlugin(): void
    {
        $result = OscalMappingImport::parse(
            self::fixture('fictitious_mapping.json'),
            'table.json',
            null,
            self::TARGETS,
            ['ctl-1' => 'CTL-1']
        );

        $this->assertSame('Fictitious correspondence table: Example Catalog to Example Regulation', $result['title']);
        $this->assertSame([
            'CTL-1>REQ-A:' . MappingRelationship::EQUIVALENT,
            'ctl-2>REQ-B:' . MappingRelationship::SOURCE_IN_TARGET,
            'ctl-2>REQ-C:' . MappingRelationship::SOURCE_IN_TARGET,
            'ctl-3>REQ-D:' . MappingRelationship::TARGET_IN_SOURCE,
            'ctl-4>REQ-E:' . MappingRelationship::PARTIAL,
        ], self::pairs($result['rows']));
        $this->assertSame('functional : Only the logging part overlaps.', $result['rows'][4]['comment']);
        $this->assertSame(2, $result['rows'][2]['line'], 'Numéro de l\'entrée « map » dans le document.');

        $errors = array_map(
            static fn (array $error): string => $error['line'] . ':' . $error['reason'] . ':' . $error['detail'],
            $result['errors']
        );
        $this->assertSame([
            '5:' . OscalMappingImport::ERROR_NO_RELATIONSHIP . ':',
            '6:' . OscalMappingImport::ERROR_NOT_CONTROL . ':statement ctl-1_smt.a',
            '7:' . FrameworkMappingCsv::ERROR_UNKNOWN_TARGET . ':req-unknown',
        ], $errors);
    }

    public function testXmlAndYamlTablesGiveTheSamePairsAsJson(): void
    {
        $expected = [
            'ctl-1>req-a:' . MappingRelationship::EQUIVALENT,
            'ctl-2>req-b:' . MappingRelationship::SOURCE_IN_TARGET,
            'ctl-2>req-c:' . MappingRelationship::SOURCE_IN_TARGET,
        ];
        foreach (['fictitious_mapping.xml', 'fictitious_mapping.yaml'] as $file) {
            $result = OscalMappingImport::parse(self::fixture($file), $file, null, null);
            $this->assertSame([], $result['errors'], $file);
            $this->assertSame($expected, self::pairs($result['rows']), $file);
        }
    }

    public function testRelationshipsOfAnotherNamespaceAndUnknownValuesAreRejected(): void
    {
        $document = json_decode(self::fixture('fictitious_mapping.json'), false, 512, JSON_THROW_ON_ERROR);
        $maps = $document->{'mapping-collection'}->mappings[0]->maps;
        $maps[0]->ns = 'https://vocabulary.example/relations';
        $maps[1]->relationship = 'overlaps-somewhat';
        $document->{'mapping-collection'}->mappings[0]->maps = [$maps[0], $maps[1]];

        $result = OscalMappingImport::parse((string) json_encode($document), 'table.json', null, null);

        $this->assertSame([], $result['rows']);
        $this->assertSame(
            [OscalMappingImport::ERROR_UNKNOWN_RELATIONSHIP, OscalMappingImport::ERROR_UNKNOWN_RELATIONSHIP],
            array_column($result['errors'], 'reason')
        );
        $this->assertSame('overlaps-somewhat', $result['errors'][1]['detail']);
    }

    public function testDocumentThatIsNotACorrespondenceTableIsRefused(): void
    {
        $result = OscalMappingImport::parse(self::fixture('fictitious_catalog.json'), 'catalog.json', null, null);

        $this->assertSame([], $result['rows']);
        $this->assertSame(OscalMappingImport::ERROR_NOT_MAPPING, $result['errors'][0]['reason']);
    }

    public function testTableNotCompliantWithTheOfficialSchemaIsRefusedAsAWhole(): void
    {
        $document = json_decode(self::fixture('fictitious_mapping.json'), false, 512, JSON_THROW_ON_ERROR);
        unset($document->{'mapping-collection'}->provenance);

        $result = OscalMappingImport::parse((string) json_encode($document), 'table.json', null, null);

        $this->assertSame([], $result['rows']);
        $this->assertCount(1, $result['errors']);
        $this->assertSame(OscalMappingImport::ERROR_SCHEMA, $result['errors'][0]['reason']);
        $this->assertStringContainsString('provenance', $result['errors'][0]['detail']);

        $xml = str_replace('<relationship>subset-of</relationship>', '', self::fixture('fictitious_mapping.xml'));
        $result = OscalMappingImport::parse($xml, 'table.xml', null, null);
        $this->assertSame(OscalMappingImport::ERROR_SCHEMA, $result['errors'][0]['reason']);
    }

    public function testXmlWithAnExternalEntityIsRefusedBeforeReading(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE m [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
            . '<mapping-collection xmlns="http://csrc.nist.gov/ns/oscal/1.0">&x;</mapping-collection>';

        $result = OscalMappingImport::parse($xml, 'table.xml', null, null);

        $this->assertSame([], $result['rows']);
        $this->assertSame(OscalDocumentReader::ERROR_XML_DOCTYPE, $result['errors'][0]['reason']);
    }

    public function testCsvFileIsNotTakenForAnOscalDocument(): void
    {
        $this->assertSame('', OscalDocumentReader::detect("source_code;target_code\nA.5.1;GV.PO-01\n", 'table.csv'));
        $this->assertSame(
            OscalDocumentReader::FORMAT_YAML,
            OscalDocumentReader::detect(self::fixture('fictitious_mapping.yaml'), 'table.yaml')
        );
    }
}
