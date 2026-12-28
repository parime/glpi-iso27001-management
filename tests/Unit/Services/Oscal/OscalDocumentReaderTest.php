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

use GlpiPlugin\Grcmanager\Services\Oscal\OscalBuilder;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalCatalogImport;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalDocumentReader;
use GlpiPlugin\Grcmanager\Services\Oscal\OscalProfileImport;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1432 : lecture des catalogues et profils OSCAL en JSON, XML et YAML. Exemples officiels du
 * NIST (tests/fixtures/oscal, usnistgov/oscal-content, voir README.md) et données fictives.
 */
final class OscalDocumentReaderTest extends TestCase
{
    private const NS = 'http://csrc.nist.gov/ns/oscal/1.0';

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/oscal/' . $name);
    }

    public function testFormatIsRecognisedFromTheContent(): void
    {
        self::assertSame('json', OscalDocumentReader::detect("\xEF\xBB\xBF  {\"catalog\": {}}"));
        self::assertSame('xml', OscalDocumentReader::detect("<?xml version=\"1.0\"?>\n<catalog/>", 'catalog.json'));
        self::assertSame('yaml', OscalDocumentReader::detect("---\n# comment\ncatalog:\n  uuid: x\n", 'catalog.txt'));
        self::assertSame('yaml', OscalDocumentReader::detect(self::fixture('basic_select_with_id_profile.yaml')));
        // Un CSV n'est pas un document OSCAL, sauf si l'extension le dit.
        self::assertSame('', OscalDocumentReader::detect("code;title\nA;B\n", 'framework.csv'));
        self::assertSame('yaml', OscalDocumentReader::detect("code;title\n", 'catalog.yml'));
        self::assertTrue(OscalCatalogImport::looksLikeOscal(self::fixture('fictitious_catalog.xml')));
        self::assertFalse(OscalCatalogImport::looksLikeOscal("code,title,theme\nGRP-01,Title,Theme\n"));
    }

    /**
     * Même catalogue dans les trois formats officiels : mêmes exigences, à l'identique.
     */
    public function testCatalogGivesTheSameRowsInTheThreeFormats(): void
    {
        foreach (['fictitious_catalog', 'NIST_SP-800-53_rev5_catalog_excerpt'] as $name) {
            $json = OscalCatalogImport::parse(self::fixture($name . '.json'), []);
            self::assertSame([], $json['errors'], $name);
            self::assertNotEmpty($json['rows'], $name);
            foreach (['xml', 'yaml'] as $format) {
                $other = OscalCatalogImport::parse(self::fixture($name . '.' . $format), [], $name . '.' . $format);
                self::assertSame([], $other['errors'], $name . '.' . $format);
                self::assertSame($json['rows'], $other['rows'], $name . '.' . $format);
                self::assertSame($json['title'], $other['title'], $name . '.' . $format);
                self::assertSame($json['version'], $other['version'], $name . '.' . $format);
            }
        }
        $rows = array_column(
            OscalCatalogImport::parse(self::fixture('NIST_SP-800-53_rev5_catalog_excerpt.xml'), [])['rows'],
            null,
            'oscal_id'
        );
        self::assertSame(['ac-9', 'ac-9.1', 'ac-12', 'ac-12.2'], array_keys($rows));
        self::assertSame('ac-9', $rows['ac-9.1']['oscal_parent']);
        // Issue #1873 : paramètre inséré dans le texte, remplacé par son libellé (aucune valeur fixée).
        self::assertStringNotContainsString('{{', $rows['ac-12']['description']);
        self::assertStringContainsString('[conditions or trigger events]', $rows['ac-12']['description']);
    }

    /**
     * Profils officiels du NIST en XML et YAML : même lecture qu'en JSON.
     */
    public function testOfficialProfilesInXmlAndYaml(): void
    {
        foreach (['basic_select_with_id_profile', 'NIST_SP-800-53_rev5_LOW-baseline_profile'] as $name) {
            $json = OscalProfileImport::parse(self::fixture($name . '.json'));
            self::assertSame([], $json['errors'], $name);
            foreach (['xml', 'yaml'] as $format) {
                self::assertSame(
                    $json,
                    OscalProfileImport::parse(self::fixture($name . '.' . $format), $name . '.' . $format),
                    $name . '.' . $format
                );
            }
        }
    }

    /**
     * Charge XXE : une entité externe qui lirait un fichier local est refusée avant toute lecture, et
     * rien du fichier n'apparaît dans le résultat.
     */
    public function testXxePayloadIsRefused(): void
    {
        $secret = tempnam(sys_get_temp_dir(), 'grc-oscal-xxe');
        self::assertIsString($secret);
        file_put_contents($secret, 'XXE-MARKER-1432');
        try {
            $payloads = [
                '<?xml version="1.0"?><!DOCTYPE catalog [<!ENTITY xxe SYSTEM "file://' . $secret . '">]>'
                    . '<catalog xmlns="' . self::NS . '" uuid="x"><metadata><title>&xxe;</title></metadata></catalog>',
                // Paramètre d'entité externe (DTD distante) et expansion d'entités internes.
                '<?xml version="1.0"?><!DOCTYPE catalog [<!ENTITY % ext SYSTEM "http://127.0.0.1:1/x.dtd"> %ext;]>'
                    . '<catalog xmlns="' . self::NS . '"/>',
                '<?xml version="1.0"?><!DOCTYPE c [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;">]>'
                    . '<catalog xmlns="' . self::NS . '">&b;</catalog>',
            ];
            foreach ($payloads as $payload) {
                $read = OscalDocumentReader::read($payload);
                self::assertSame(OscalDocumentReader::ERROR_XML_DOCTYPE, $read['error']);
                self::assertNull($read['document']);
                $parsed = OscalCatalogImport::parse($payload, [], 'catalog.xml');
                self::assertSame([OscalDocumentReader::ERROR_XML_DOCTYPE], array_column($parsed['errors'], 'reason'));
                self::assertStringNotContainsString('XXE-MARKER-1432', (string) json_encode($parsed));
                $profile = OscalProfileImport::parse($payload, 'profile.xml');
                self::assertSame([OscalDocumentReader::ERROR_XML_DOCTYPE], array_column($profile['errors'], 'reason'));
            }
        } finally {
            unlink($secret);
        }
    }

    public function testInvalidXmlAndForeignNamespace(): void
    {
        self::assertSame(
            [OscalDocumentReader::ERROR_INVALID_XML],
            array_column(OscalCatalogImport::parse('<catalog><unclosed>', [])['errors'], 'reason')
        );
        self::assertSame(
            [OscalCatalogImport::ERROR_NOT_CATALOG],
            array_column(OscalCatalogImport::parse('<catalog xmlns="urn:other"/>', [])['errors'], 'reason')
        );
        self::assertSame(
            [OscalCatalogImport::ERROR_IS_PROFILE],
            array_column(
                OscalCatalogImport::parse(self::fixture('basic_select_with_id_profile.xml'), [])['errors'],
                'reason'
            )
        );
    }

    /**
     * Un XML non conforme au schéma XSD officiel ne donne aucune ligne.
     */
    public function testXmlIsValidatedAgainstTheOfficialXsd(): void
    {
        $invalid = str_replace('<title>Fictitious control s1.1.2</title>', '', self::fixture('fictitious_catalog.xml'));
        $parsed = OscalCatalogImport::parse($invalid, []);
        self::assertSame([], $parsed['rows']);
        self::assertNotEmpty($parsed['errors']);
        self::assertSame([OscalCatalogImport::ERROR_SCHEMA], array_unique(array_column($parsed['errors'], 'reason')));

        $profile = str_replace(
            '<with-id>s1.1.1</with-id>',
            '<with-id>1 bad id</with-id>',
            self::fixture('basic_select_with_id_profile.xml')
        );
        self::assertSame(
            [OscalProfileImport::ERROR_SCHEMA],
            array_unique(array_column(OscalProfileImport::parse($profile)['errors'], 'reason'))
        );
    }

    /**
     * Le YAML est validé contre le même schéma JSON que le JSON ; ni objet PHP ni alias démultipliés.
     */
    public function testYamlValidationAndSafety(): void
    {
        $invalid = str_replace(
            'title: Fictitious control s1.1.2',
            'name: s1.1.2',
            self::fixture('fictitious_catalog.yaml')
        );
        self::assertSame(
            [OscalCatalogImport::ERROR_SCHEMA],
            array_unique(array_column(OscalCatalogImport::parse($invalid, [])['errors'], 'reason'))
        );
        self::assertSame(
            [OscalDocumentReader::ERROR_INVALID_YAML],
            array_column(OscalCatalogImport::parse("catalog:\n  uuid: [unclosed\n", [], 'c.yaml')['errors'], 'reason')
        );
        self::assertSame(
            [OscalDocumentReader::ERROR_INVALID_YAML],
            array_column(
                OscalCatalogImport::parse("catalog: !php/object 'O:8:\"stdClass\":0:{}'\n", [], 'c.yaml')['errors'],
                'reason'
            )
        );
        // Alias imbriqués : des milliards de nœuds une fois développés (refusés par symfony/yaml, et
        // au-delà de OscalDocumentReader::MAX_NODES sinon).
        $bomb = "a: &a [x, x, x, x, x, x, x, x, x, x]\n";
        foreach (range('b', 'j') as $index => $name) {
            $previous = chr(ord('a') + $index);
            $bomb .= $name . ': &' . $name . ' [' . implode(', ', array_fill(0, 10, '*' . $previous)) . "]\n";
        }
        $parsed = OscalCatalogImport::parse("catalog:\n  uuid: x\n" . $bomb, [], 'c.yaml');
        self::assertSame([], $parsed['rows']);
        self::assertContains(
            $parsed['errors'][0]['reason'] ?? '',
            [OscalDocumentReader::ERROR_INVALID_YAML, OscalCatalogImport::ERROR_TOO_DEEP]
        );
    }

    /**
     * Une date YAML sans guillemets redevient le texte d'une date OSCAL : le document reste valide.
     */
    public function testUnquotedYamlDateStaysValid(): void
    {
        $yaml = str_replace(
            "last-modified: '2026-12-08T09:30:00Z'",
            'last-modified: 2026-12-08T09:30:00Z',
            self::fixture('fictitious_catalog.yaml')
        );
        self::assertStringContainsString('last-modified: 2026-12-08T09:30:00Z', $yaml);
        $read = OscalDocumentReader::read($yaml);
        self::assertSame([], $read['schema']);
        self::assertSame(OscalBuilder::MODEL_CATALOG, $read['model']);
        self::assertSame('2026-12-08T09:30:00+00:00', $read['document']?->catalog->metadata->{'last-modified'});
    }
}
