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

use GlpiPlugin\Grcmanager\Services\Export\OdsReader;
use GlpiPlugin\Grcmanager\Services\Export\OdsWriter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Issue #1494 : lecture d'un classeur ODS envoyé (registre au format CNIL) : aller-retour avec
 * l'export, et refus des fichiers dangereux (autre type, DOCTYPE et entités, bombe de
 * décompression, feuilles démesurées). Données fictives.
 */
final class OdsReaderTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('PHP zip extension missing.');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    private function file(string $bytes): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc-ods-test-');
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return $path;
    }

    /**
     * @param array<string, string> $entries
     */
    private function zip(array $entries): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc-zip-test-');
        $this->files[] = $path;
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    private static function content(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><office:document-content'
            . ' xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
            . ' xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"'
            . ' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"><office:body><office:spreadsheet>'
            . $body . '</office:spreadsheet></office:body></office:document-content>';
    }

    public function testExportedWorkbookIsReadBack(): void
    {
        $writer = new OdsWriter('Registre');
        $writer->addSheet('Liste', [['Nom', null, 'Paie'], [], ["=SOMME(A1)\nligne 2", 'A & B']]);
        $writer->addSheet('Vide', []);
        $result = OdsReader::read($this->file($writer->render(sys_get_temp_dir())));

        $this->assertSame('', $result['error']);
        $this->assertSame(['Liste', 'Vide'], array_keys($result['sheets']));
        $this->assertSame([['Nom', '', 'Paie'], [], ["=SOMME(A1)\nligne 2", 'A & B']], $result['sheets']['Liste']);
        $this->assertSame([], $result['sheets']['Vide']);
    }

    public function testOtherFilesAreRefused(): void
    {
        $this->assertSame(OdsReader::ERROR_SIZE, OdsReader::read($this->file(''))['error']);
        $this->assertSame(OdsReader::ERROR_SIZE, OdsReader::read('/nonexistent/file.ods')['error']);
        $this->assertSame(OdsReader::ERROR_TYPE, OdsReader::read($this->file('nom;ref'))['error']);
        $text = $this->zip([
            'mimetype'    => 'application/vnd.oasis.opendocument.text',
            'content.xml' => self::content(''),
        ]);
        $this->assertSame(OdsReader::ERROR_TYPE, OdsReader::read($text)['error']);
        $noContent = $this->zip(['mimetype' => OdsWriter::MIME]);
        $this->assertSame(OdsReader::ERROR_ARCHIVE, OdsReader::read($noContent)['error']);
        $this->assertSame(OdsReader::ERROR_ARCHIVE, OdsReader::read($this->file("PK\x03\x04garbage"))['error']);
    }

    public function testDecompressionBombIsRefused(): void
    {
        $bomb = $this->zip([
            'mimetype'    => OdsWriter::MIME,
            'content.xml' => self::content(str_repeat(' ', OdsReader::MAX_CONTENT_BYTES)),
        ]);
        $this->assertLessThan(OdsReader::MAX_FILE_BYTES, (int) filesize($bomb));
        $this->assertSame(OdsReader::ERROR_ARCHIVE, OdsReader::read($bomb)['error']);
    }

    public function testDoctypeAndEntitiesAreRefused(): void
    {
        $xxe = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]>'
            . '<x xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0">&e;</x>';
        $this->assertSame(OdsReader::ERROR_XML, OdsReader::parseContent($xxe)['error']);
        $this->assertSame(OdsReader::ERROR_XML, OdsReader::parseContent('<x><y></x>')['error']);
        $this->assertSame(OdsReader::ERROR_XML, OdsReader::parseContent('')['error']);
        $zip = $this->zip(['mimetype' => OdsWriter::MIME, 'content.xml' => $xxe]);
        $this->assertSame(OdsReader::ERROR_XML, OdsReader::read($zip)['error']);
    }

    public function testRepetitionsAreCappedAndOversizedSheetsRefused(): void
    {
        $body = '<table:table table:name="F"><table:table-row>'
            . '<table:table-cell table:number-columns-repeated="16384"><text:p>x</text:p></table:table-cell>'
            . '</table:table-row><table:table-row table:number-rows-repeated="1048576">'
            . '<table:table-cell/></table:table-row>'
            . '<table:table-row><table:table-cell><text:p>a<text:s text:c="3"/>b<text:tab/>c</text:p>'
            . '<text:p>d<text:line-break/>e</text:p></table:table-cell></table:table-row></table:table>';
        $result = OdsReader::parseContent(self::content($body));
        $this->assertSame('', $result['error']);
        $rows = $result['sheets']['F'];
        $this->assertCount(OdsReader::MAX_COLUMNS, $rows[0]);
        $this->assertCount(3, $rows);
        $this->assertSame(["a   b c\nd\ne"], $rows[2]);

        $tooMany = '<table:table table:name="G"><table:table-row table:number-rows-repeated="1048576">'
            . '<table:table-cell><text:p>x</text:p></table:table-cell></table:table-row></table:table>';
        $this->assertSame(OdsReader::ERROR_LIMITS, OdsReader::parseContent(self::content($tooMany))['error']);
        $sheets = str_repeat('<table:table/>', OdsReader::MAX_SHEETS + 1);
        $this->assertSame(OdsReader::ERROR_LIMITS, OdsReader::parseContent(self::content($sheets))['error']);
    }
}
