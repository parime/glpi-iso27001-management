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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Export;

use DOMDocument;
use GlpiPlugin\Grcmanager\Services\Export\OdsWriter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Issue #1494 : classeur OpenDocument du registre au format CNIL. Données fictives.
 */
final class OdsWriterTest extends TestCase
{
    public function testSheetNamesAreCleanedBoundedAndUnique(): void
    {
        $this->assertSame('T-001 Paie Service', OdsWriter::sheetName("T-001 [Paie]: Service?"));
        $this->assertSame('Sheet', OdsWriter::sheetName(" / * ' "));
        $this->assertSame(OdsWriter::SHEET_NAME_MAX, mb_strlen(OdsWriter::sheetName(str_repeat('é', 40))));
        $this->assertSame('Paie (2)', OdsWriter::uniqueName('Paie', ['paie']));
        $this->assertSame('Paie (3)', OdsWriter::uniqueName('Paie', ['Paie', 'Paie (2)']));
        $long = str_repeat('a', 31);
        $this->assertSame(31, mb_strlen(OdsWriter::uniqueName($long, [$long])));

        $writer = new OdsWriter('Registre');
        $this->assertSame('Liste', $writer->addSheet('Liste', []));
        $this->assertSame('liste (2)', $writer->addSheet('liste', []));
    }

    public function testContentIsWellFormedTextOnlyAndNeutralised(): void
    {
        $writer = new OdsWriter('Registre <fictif>');
        $writer->addSheet('Liste', [['Titre', null], [], ["=CMD()\nligne 2", 'A & B', "\x01ok"]], [0]);
        $xml = $writer->contentXml();

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml, LIBXML_NONET));
        $this->assertStringNotContainsString('table:formula', $xml);
        $this->assertStringContainsString('<text:p>&apos;=CMD()</text:p><text:p>ligne 2</text:p>', $xml);
        $this->assertStringContainsString('A &amp; B', $xml);
        $this->assertStringContainsString('<text:p>ok</text:p>', $xml);
        $this->assertStringContainsString('table:style-name="grcBold"><text:p>Titre', $xml);
        $tableNs = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
        $this->assertSame(1, $dom->getElementsByTagNameNS($tableNs, 'table')->length);

        // Classeur sans feuille : une feuille vide reste lisible.
        $empty = new DOMDocument();
        $this->assertTrue($empty->loadXML((new OdsWriter('Vide'))->contentXml(), LIBXML_NONET));
    }

    public function testArchiveStartsWithTheStoredMimeType(): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('PHP zip extension missing.');
        }
        $writer = new OdsWriter('Registre');
        $writer->addSheet('Liste', [['Paie']]);
        $bytes = $writer->render(sys_get_temp_dir());

        $this->assertSame('PK', substr($bytes, 0, 2));
        $this->assertSame('mimetype' . OdsWriter::MIME, substr($bytes, 30, 8 + strlen(OdsWriter::MIME)));
        $parts = $writer->parts();
        $this->assertSame(['mimetype', 'META-INF/manifest.xml', 'meta.xml', 'content.xml'], array_keys($parts));
        foreach (['META-INF/manifest.xml', 'meta.xml'] as $part) {
            $this->assertTrue((new DOMDocument())->loadXML($parts[$part], LIBXML_NONET), $part);
        }
        $this->assertStringContainsString('<dc:title>Registre</dc:title>', $parts['meta.xml']);
    }
}
